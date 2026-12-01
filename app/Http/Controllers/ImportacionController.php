<?php

namespace App\Http\Controllers;

use App\Support\ImportacionBaseDatos;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PDOException;

class ImportacionController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Importaciones/Index', ['name' => $request->user()->name]);
    }

    public function test(Request $request, ConnectionFactory $factory, ImportacionBaseDatos $importer): JsonResponse
    {
        return $this->run($request, $factory, fn ($source, $destination) => $importer->inspect($source, $destination));
    }

    public function store(Request $request, ConnectionFactory $factory, ImportacionBaseDatos $importer): JsonResponse
    {
        ini_set('max_execution_time', '300');
        $executionLimit = (int) ini_get('max_execution_time');
        if ($executionLimit !== 0 && $executionLimit < 300) {
            Log::warning('El límite de PHP es insuficiente para importar.', ['max_execution_time' => $executionLimit]);
            throw ValidationException::withMessages(['conexion' => 'No se pudo ampliar el tiempo de ejecución para la importación. Revisa la configuración de PHP.']);
        }

        return $this->run($request, $factory, fn ($source, $destination) => [
            'tablas' => $importer->import($source, $destination),
        ]);
    }

    private function run(Request $request, ConnectionFactory $factory, callable $operation): JsonResponse
    {
        $data = $request->validate([
            'HostDB' => ['required', 'string', 'max:255', 'regex:/\A(?:[a-zA-Z0-9._-]+(?:\\\\[a-zA-Z0-9._-]+)?|\[[a-fA-F0-9:]+\])(?:[,:][0-9]{1,5})?\z/'],
            'BaseDatos' => ['required', 'string', 'max:128', 'regex:/\A[\pL\pN _.-]+\z/u'],
            'Usuario' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'HostDB.regex' => 'Ingresa un servidor o instancia de SQL Server válido.',
            'BaseDatos.regex' => 'El nombre de la base de datos contiene caracteres no válidos.',
        ]);

        preg_match('/\A(?<host>[a-zA-Z0-9._-]+(?:\\\\[a-zA-Z0-9._-]+)?|\[[a-fA-F0-9:]+\])(?:[,:](?<port>[0-9]{1,5}))?\z/', $data['HostDB'], $server);
        if (isset($server['port']) && ((int) $server['port'] < 1 || (int) $server['port'] > 65535)) {
            throw ValidationException::withMessages(['HostDB' => 'El puerto de conexión no es válido.']);
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || ! in_array('sqlsrv', \PDO::getAvailableDrivers(), true)) {
            throw ValidationException::withMessages(['conexion' => 'La importación requiere SQL Server y el controlador PDO SQL Server en el servidor.']);
        }

        $config = [
            'driver' => 'sqlsrv',
            'host' => $server['host'],
            'database' => $data['BaseDatos'],
            'username' => $data['Usuario'],
            'password' => $data['password'],
            'prefix' => '',
            'login_timeout' => 5,
            'encrypt' => config('database.connections.sqlsrv.encrypt'),
            'trust_server_certificate' => config('database.connections.sqlsrv.trust_server_certificate'),
        ];
        if (isset($server['port'])) {
            $config['port'] = (int) $server['port'];
        }

        $source = null;
        try {
            $source = $factory->make($config);
            $source->getPdo();
            $result = $operation($source, DB::connection());
        } catch (QueryException|PDOException $exception) {
            Log::warning('Falló la conexión o validación de la base de origen.', [
                'sqlstate' => preg_match('/\A[A-Z0-9]{5}\z/', (string) $exception->getCode()) ? $exception->getCode() : null,
            ]);
            throw ValidationException::withMessages(['conexion' => 'No se pudo completar la operación. Verifica la conexión, los permisos y la estructura de las bases.']);
        } finally {
            $source?->disconnect();
        }

        return response()->json($result)->header('Cache-Control', 'no-store');
    }
}
