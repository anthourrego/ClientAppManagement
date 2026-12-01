<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ImportacionBaseDatos
{
    private const TABLES = [
        'Aplicativo' => ['key' => 'AplicativoId', 'identity' => 'Id', 'columns' => ['Id', 'AplicativoId', 'Nombre', 'Estado']],
        'Cliente' => ['key' => 'ClienteId', 'identity' => 'ClienteId', 'columns' => ['ClienteId', 'Nit', 'Nombre', 'Estado', 'Imagen']],
        'Modulo' => ['key' => 'ModuloId', 'identity' => 'Id', 'columns' => ['Id', 'ModuloId', 'AplicativoId', 'Nombre', 'Estado']],
        'AplicativoCliente' => ['key' => 'AplicativoClienteId', 'identity' => 'AplicativoClienteId', 'columns' => ['AplicativoClienteId', 'ClienteId', 'AplicativoId', 'Proveedor', 'Usuario', 'Clave', 'BaseDatos', 'DriverDB', 'Estado', 'FechaRegistro', 'HostDB', 'NumUsuLic', 'ClaveAPI', 'IcodeWubook']],
        'ModuloAcceso' => ['key' => 'ModuloAccesoId', 'identity' => 'ModuloAccesoId', 'columns' => ['ModuloAccesoId', 'AplicativoClienteId', 'ModuloId']],
        'Ingreso' => ['key' => 'IngresoId', 'identity' => 'IngresoId', 'columns' => ['IngresoId', 'ClienteId', 'AplicativoId', 'IpLocal', 'IpServidor', 'FechaIni', 'FechaFin', 'Estado', 'intUsuarioId', 'strUsuarioId']],
        'Usuario' => ['key' => 'UsuarioId', 'identity' => 'UsuarioId', 'columns' => ['UsuarioId', 'CodigoUsuario', 'Cedula', 'AplicativoClienteId', 'Nombre']],
    ];

    /**
     * @return array{tablas: array<string, int>, duplicados_origen: array{total: int, grupos: int, registros: list<array<string, mixed>>}, duplicados_clientes: array{total: int, nits: int, registros: list<array<string, mixed>>}}
     */
    public function inspect(Connection $source, Connection $destination): array
    {
        $this->validateDatabases($source, $destination);

        $counts = [];
        foreach (self::TABLES as $table => $definition) {
            $counts[$table] = $source->table('dbo.'.$table)->count();
        }

        return [
            'tablas' => $counts,
            'duplicados_origen' => $this->sourceClientDuplicates($source),
            'duplicados_clientes' => $this->clientConflicts($source, $destination),
        ];
    }

    private function duplicateClientNits(Connection $source): Builder
    {
        return $source->table('dbo.Cliente')->select('Nit')
            ->selectRaw('COUNT(*) AS cantidad')->groupBy('Nit')->havingRaw('COUNT(*) > 1');
    }

    /**
     * @return array{total: int, grupos: int, registros: list<array<string, mixed>>}
     */
    private function sourceClientDuplicates(Connection $source): array
    {
        $totals = $source->query()->fromSub($this->duplicateClientNits($source), 'duplicados')
            ->selectRaw('COUNT(*) AS grupos, COALESCE(SUM(cantidad), 0) AS total')->first();

        $records = $source->table('dbo.Cliente as cliente')
            ->joinSub($this->duplicateClientNits($source), 'duplicados', function ($join): void {
                $join->on('cliente.Nit', '=', 'duplicados.Nit')
                    ->orWhere(function ($query): void {
                        $query->whereNull('cliente.Nit')->whereNull('duplicados.Nit');
                    });
            })
            ->select('cliente.ClienteId', 'cliente.Nit', 'cliente.Nombre', 'duplicados.cantidad')
            ->orderBy('cliente.ClienteId')->limit(100)->get();

        return [
            'total' => (int) $totals->total,
            'grupos' => (int) $totals->grupos,
            'registros' => $records->map(fn ($record) => (array) $record)->all(),
        ];
    }

    /**
     * @return array{total: int, nits: int, registros: list<array<string, mixed>>}
     */
    private function clientConflicts(Connection $source, Connection $destination): array
    {
        $result = ['total' => 0, 'nits' => 0, 'registros' => []];
        $source->table('dbo.Cliente')->select('ClienteId', 'Nit', 'Nombre')
            ->chunkById(100, function ($clients) use ($destination, &$result): void {
                $selects = [];
                $bindings = [];
                foreach ($clients as $client) {
                    $selects[] = 'SELECT CAST(? AS int) AS origen_id, CAST(? AS nvarchar(15)) AS origen_nit, CAST(? AS nvarchar(100)) AS origen_nombre';
                    array_push($bindings, $client->ClienteId, $client->Nit, $client->Nombre);
                }

                $matches = $destination->query()
                    ->fromRaw('('.implode(' UNION ALL ', $selects).') AS origen', $bindings)
                    ->join('dbo.Cliente as destino', function ($join): void {
                        $join->on('destino.ClienteId', '=', 'origen.origen_id')
                            ->orOn('destino.Nit', '=', 'origen.origen_nit')
                            ->orWhere(function ($query): void {
                                $query->whereNull('destino.Nit')->whereNull('origen.origen_nit');
                            });
                    })
                    ->select('origen.origen_id', 'origen.origen_nit', 'origen.origen_nombre', 'destino.ClienteId as destino_id', 'destino.Nit as destino_nit', 'destino.Nombre as destino_nombre')
                    ->selectRaw('CASE WHEN destino.ClienteId = origen.origen_id THEN 1 ELSE 0 END AS coincide_id')
                    ->selectRaw('CASE WHEN destino.Nit = origen.origen_nit OR (destino.Nit IS NULL AND origen.origen_nit IS NULL) THEN 1 ELSE 0 END AS coincide_nit')
                    ->orderBy('origen.origen_id')->orderBy('destino.ClienteId')->get();

                foreach ($matches as $match) {
                    $result['total']++;
                    $result['nits'] += (int) $match->coincide_nit;
                    if (count($result['registros']) < 100) {
                        $result['registros'][] = (array) $match;
                    }
                }
            }, 'ClienteId');

        return $result;
    }

    /**
     * @return array<string, array{importados: int, conservados: int}>
     */
    public function import(Connection $source, Connection $destination): array
    {
        $this->validateDatabases($source, $destination);

        if ($source->getDriverName() === 'sqlsrv') {
            $source->statement('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
            $destination->statement('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        }

        try {
            return $destination->transaction(function () use ($source, $destination): array {
                return $source->transaction(function () use ($source, $destination): array {
                    if ($source->getDriverName() === 'sqlsrv') {
                        foreach (array_keys(self::TABLES) as $table) {
                            $source->select("SELECT COUNT_BIG(*) AS total FROM [dbo].[$table] WITH (TABLOCK, HOLDLOCK)");
                        }
                        foreach (array_keys(self::TABLES) as $table) {
                            $destination->select("SELECT COUNT_BIG(*) AS total FROM [dbo].[$table] WITH (TABLOCKX, HOLDLOCK)");
                        }
                    }

                    $this->validateDatabases($source, $destination);
                    if ($this->sourceClientDuplicates($source)['total'] > 0) {
                        throw ValidationException::withMessages(['conexion' => 'La tabla Cliente del origen contiene NIT repetidos. Resuélvelos antes de importar. No se guardaron cambios.']);
                    }
                    $results = [];
                    $idMaps = ['Cliente' => [], 'AplicativoCliente' => []];
                    foreach (self::TABLES as $table => $definition) {
                        Log::info('Iniciando importación de tabla.', ['tabla' => $table]);
                        $results[$table] = $this->copyTable($source, $destination, $table, $definition, $idMaps);
                        Log::info('Tabla procesada durante la importación.', ['tabla' => $table, 'importados' => $results[$table]['importados']]);
                    }

                    return $results;
                });
            });
        } finally {
            if ($source->getDriverName() === 'sqlsrv') {
                $source->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
                $destination->statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            }
        }
    }

    private function validateDatabases(Connection $source, Connection $destination): void
    {
        if ($source->getDriverName() !== $destination->getDriverName()) {
            throw ValidationException::withMessages(['conexion' => 'El origen y el destino deben utilizar el mismo motor de base de datos.']);
        }

        if ($source->getDriverName() === 'sqlsrv') {
            $sourceIdentity = $source->selectOne("SELECT CAST(SERVERPROPERTY('ServerName') AS nvarchar(128)) AS server_name, DB_NAME() AS database_name");
            $destinationIdentity = $destination->selectOne("SELECT CAST(SERVERPROPERTY('ServerName') AS nvarchar(128)) AS server_name, DB_NAME() AS database_name");
            if (! $sourceIdentity->server_name || ! $destinationIdentity->server_name) {
                throw ValidationException::withMessages(['conexion' => 'No se pudo identificar el servidor de origen o destino.']);
            }
            if (strcasecmp($sourceIdentity->server_name, $destinationIdentity->server_name) === 0
                && strcasecmp($sourceIdentity->database_name, $destinationIdentity->database_name) === 0) {
                throw ValidationException::withMessages(['conexion' => 'La base de origen debe ser diferente de la base de destino.']);
            }
        }

        foreach (self::TABLES as $table => $definition) {
            $sourceColumns = $source->getSchemaBuilder()->getColumns('dbo.'.$table);
            $destinationColumns = $destination->getSchemaBuilder()->getColumns('dbo.'.$table);
            $normalize = static function (array $columns): array {
                $result = [];
                foreach ($columns as $column) {
                    $result[$column['name']] = [
                        $column['type'], $column['nullable'], $column['auto_increment'], $column['collation'] ?? null,
                    ];
                }
                ksort($result);

                return $result;
            };
            $expected = $definition['columns'];
            sort($expected);
            $actual = array_column($sourceColumns, 'name');
            sort($actual);
            if ($actual !== $expected || $normalize($sourceColumns) !== $normalize($destinationColumns)) {
                throw ValidationException::withMessages(['conexion' => "La estructura de la tabla $table no coincide entre el origen y el destino."]);
            }
        }
    }

    /**
     * @param  array{key: string, identity: string, columns: list<string>}  $definition
     * @param  array<string, array<int, int>>  $idMaps
     * @return array{importados: int, conservados: int}
     */
    private function copyTable(Connection $source, Connection $destination, string $table, array $definition, array &$idMaps): array
    {
        $catalog = in_array($table, ['Aplicativo', 'Modulo'], true);
        $result = ['importados' => 0, 'conservados' => 0];
        $identityEnabled = false;
        $previousDirectQuery = null;
        $nextId = $catalog ? 0 : max(
            (int) $source->table('dbo.'.$table)->max($definition['key']),
            (int) $destination->table('dbo.'.$table)->max($definition['key']),
            0,
        );

        try {
            if (! $catalog && $destination->getDriverName() === 'sqlsrv') {
                $previousDirectQuery = $destination->getPdo()->getAttribute(\PDO::SQLSRV_ATTR_DIRECT_QUERY);
                $destination->getPdo()->setAttribute(\PDO::SQLSRV_ATTR_DIRECT_QUERY, true);
                $destination->unprepared("SET IDENTITY_INSERT [dbo].[$table] ON");
                $identityEnabled = true;
            }

            $source->table('dbo.'.$table)->select($definition['columns'])
                ->orderBy($definition['key'])
                ->chunkById(100, function ($records) use ($destination, $table, $definition, $catalog, &$result, &$idMaps, &$nextId): void {
                    $rows = [];
                    $originalIds = [];
                    $existingIds = $catalog ? [] : $destination->table('dbo.'.$table)
                        ->whereIn($definition['key'], $records->pluck($definition['key'])->all())
                        ->pluck($definition['key'])->mapWithKeys(fn ($id) => [(int) $id => true])->all();
                    foreach ($records as $record) {
                        $row = (array) $record;
                        if ($catalog) {
                            $existing = $destination->table('dbo.'.$table)->where($definition['key'], $row[$definition['key']])->first();
                            if ($existing) {
                                if ($table === 'Modulo' && ! $destination->table('dbo.Modulo')
                                    ->where('ModuloId', $row['ModuloId'])->where('AplicativoId', $row['AplicativoId'])->exists()) {
                                    throw ValidationException::withMessages(['conexion' => 'Hay un módulo existente asociado a un aplicativo diferente. Revisa los catálogos antes de importar.']);
                                }
                                $result['conservados']++;

                                continue;
                            }
                            unset($row[$definition['identity']]);
                        } else {
                            $originalId = (int) $row[$definition['key']];
                            if (isset($existingIds[$originalId])) {
                                if ($nextId >= 2147483647) {
                                    throw ValidationException::withMessages(['conexion' => "No se puede asignar un identificador superior en la tabla $table: se alcanzó el límite de enteros. No se guardaron cambios."]);
                                }
                                $row[$definition['key']] = ++$nextId;
                            }
                            $originalIds[(int) $row[$definition['key']]] = $originalId;
                            if (array_key_exists($table, $idMaps)) {
                                $idMaps[$table][$originalId] = (int) $row[$definition['key']];
                            }
                            $references = match ($table) {
                                'AplicativoCliente', 'Ingreso' => ['ClienteId' => 'Cliente'],
                                'ModuloAcceso', 'Usuario' => ['AplicativoClienteId' => 'AplicativoCliente'],
                                default => [],
                            };
                            foreach ($references as $column => $parentTable) {
                                if ($row[$column] === null && $table === 'Usuario') {
                                    continue;
                                }
                                $parentId = (int) $row[$column];
                                if (! array_key_exists($parentId, $idMaps[$parentTable])) {
                                    throw ValidationException::withMessages(['conexion' => "La tabla $table contiene una referencia $column al ID $parentId que no existe en el origen. No se guardaron cambios."]);
                                }
                                $row[$column] = $idMaps[$parentTable][$parentId];
                            }
                        }
                        foreach (['FechaRegistro', 'FechaIni', 'FechaFin'] as $dateColumn) {
                            if (isset($row[$dateColumn])) {
                                $row[$dateColumn] = str_replace('-', '', $row[$dateColumn]);
                            }
                        }
                        $rows[] = $row;
                    }
                    if ($rows !== []) {
                        if (! $catalog) {
                            $this->checkConflicts($destination, $table, $rows);
                        }
                        if ($table === 'Cliente') {
                            foreach ($rows as $row) {
                                try {
                                    $destination->table('dbo.Cliente')->insert($row);
                                } catch (QueryException $exception) {
                                    $originalId = $originalIds[(int) $row['ClienteId']];
                                    $sqlState = $exception->errorInfo[0] ?? null;
                                    $driverCode = $exception->errorInfo[1] ?? null;
                                    Log::warning('Falló la importación de un cliente.', [
                                        'cliente_id' => $originalId,
                                        'sqlstate' => $sqlState,
                                        'codigo' => is_numeric($driverCode) ? (int) $driverCode : null,
                                    ]);
                                    $reason = match ((int) $driverCode) {
                                        2601, 2627 => 'una restricción de unicidad',
                                        547 => 'una restricción de relación o validación',
                                        544 => 'la configuración de identidad de SQL Server',
                                        515 => 'un campo obligatorio vacío',
                                        8152, 2628 => 'un valor que excede la longitud permitida',
                                        default => $sqlState === '23000' ? 'una restricción de integridad' : 'un error de base de datos',
                                    };
                                    throw ValidationException::withMessages([
                                        'conexion' => "No se pudo importar el cliente con ID $originalId en el origen por $reason. Revisa este registro y las restricciones del destino. No se guardaron cambios.",
                                    ]);
                                }
                            }
                        } else {
                            $destination->table('dbo.'.$table)->insert($rows);
                        }
                        $result['importados'] += count($rows);
                    }
                }, $definition['key']);
        } catch (QueryException $exception) {
            Log::warning('Falló la importación de una tabla.', ['tabla' => $table, 'sqlstate' => $exception->errorInfo[0] ?? null]);
            throw ValidationException::withMessages(['conexion' => "No se pudo importar la tabla $table. Revisa los registros duplicados, las relaciones y los permisos. No se guardaron cambios."]);
        } finally {
            try {
                if ($identityEnabled) {
                    $destination->unprepared("SET IDENTITY_INSERT [dbo].[$table] OFF");
                }
            } finally {
                if ($previousDirectQuery !== null) {
                    $destination->getPdo()->setAttribute(\PDO::SQLSRV_ATTR_DIRECT_QUERY, $previousDirectQuery);
                }
            }
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function checkConflicts(Connection $destination, string $table, array $rows): void
    {
        if ($table === 'Cliente') {
            $nits = array_column($rows, 'Nit');
            $query = $destination->table('dbo.Cliente')->where(function ($query) use ($nits): void {
                $query->whereIn('Nit', array_values(array_filter($nits, static fn ($nit) => $nit !== null)));
                if (in_array(null, $nits, true)) {
                    $query->orWhereNull('Nit');
                }
            });
            if ($query->exists()) {
                throw ValidationException::withMessages(['conexion' => 'La tabla Cliente contiene NIT que ya existen en el destino. No se guardaron cambios.']);
            }
        }

        $columns = match ($table) {
            'AplicativoCliente' => ['ClienteId', 'AplicativoId'],
            'ModuloAcceso' => ['AplicativoClienteId', 'ModuloId'],
            default => null,
        };
        if ($columns !== null) {
            $query = $destination->table('dbo.'.$table)->where(function ($query) use ($rows, $columns): void {
                foreach ($rows as $row) {
                    $query->orWhere(fn ($pair) => $pair->where($columns[0], $row[$columns[0]])->where($columns[1], $row[$columns[1]]));
                }
            });
            if ($query->exists()) {
                throw ValidationException::withMessages(['conexion' => "La tabla $table contiene relaciones que ya existen en el destino. No se guardaron cambios."]);
            }
        }
    }
}
