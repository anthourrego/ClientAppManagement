<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ImportacionBaseDatos;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ImportacionBaseDatosTest extends TestCase
{
    private function databases(): array
    {
        config(['database.connections.import_source' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        $source = DB::connection('import_source');
        $destination = DB::connection();
        foreach ([$source, $destination] as $connection) {
            $connection->statement("ATTACH DATABASE ':memory:' AS dbo");
            $connection->unprepared(<<<'SQL'
                CREATE TABLE dbo.Aplicativo (Id INTEGER PRIMARY KEY AUTOINCREMENT, AplicativoId TEXT NOT NULL UNIQUE, Nombre TEXT, Estado TEXT);
                CREATE TABLE dbo.Cliente (ClienteId INTEGER PRIMARY KEY AUTOINCREMENT, Nit TEXT UNIQUE, Nombre TEXT, Estado TEXT, Imagen TEXT);
                CREATE TABLE dbo.Modulo (Id INTEGER PRIMARY KEY AUTOINCREMENT, ModuloId TEXT NOT NULL UNIQUE, AplicativoId TEXT NOT NULL, Nombre TEXT, Estado TEXT);
                CREATE TABLE dbo.AplicativoCliente (AplicativoClienteId INTEGER PRIMARY KEY AUTOINCREMENT, ClienteId INTEGER NOT NULL, AplicativoId TEXT NOT NULL, Proveedor TEXT, Usuario TEXT, Clave TEXT, BaseDatos TEXT, DriverDB TEXT, Estado TEXT, FechaRegistro TEXT, HostDB TEXT, NumUsuLic INTEGER, ClaveAPI TEXT, IcodeWubook INTEGER, UNIQUE (ClienteId, AplicativoId));
                CREATE TABLE dbo.ModuloAcceso (ModuloAccesoId INTEGER PRIMARY KEY AUTOINCREMENT, AplicativoClienteId INTEGER NOT NULL, ModuloId TEXT NOT NULL, UNIQUE (AplicativoClienteId, ModuloId));
                CREATE TABLE dbo.Ingreso (IngresoId INTEGER PRIMARY KEY AUTOINCREMENT, ClienteId INTEGER NOT NULL, AplicativoId TEXT NOT NULL, IpLocal TEXT, IpServidor TEXT, FechaIni TEXT, FechaFin TEXT, Estado TEXT, intUsuarioId INTEGER, strUsuarioId TEXT);
                CREATE TABLE dbo.Usuario (UsuarioId INTEGER PRIMARY KEY AUTOINCREMENT, CodigoUsuario TEXT NOT NULL, Cedula TEXT NOT NULL, AplicativoClienteId INTEGER, Nombre TEXT);
            SQL);
        }

        return [$source, $destination];
    }

    private function sourceData(Connection $source): void
    {
        $source->table('dbo.Aplicativo')->insert([
            ['Id' => 10, 'AplicativoId' => 'APP', 'Nombre' => 'Origen', 'Estado' => 'A'],
            ['Id' => 11, 'AplicativoId' => 'NEW', 'Nombre' => 'Nuevo', 'Estado' => 'A'],
        ]);
        $source->table('dbo.Cliente')->insert(['ClienteId' => 12, 'Nit' => '123', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        $source->table('dbo.Modulo')->insert(['Id' => 13, 'ModuloId' => 'MOD', 'AplicativoId' => 'APP', 'Nombre' => 'Origen', 'Estado' => 'A']);
        $source->table('dbo.AplicativoCliente')->insert(['AplicativoClienteId' => 14, 'ClienteId' => 12, 'AplicativoId' => 'APP', 'Clave' => 'clave-heredada', 'FechaRegistro' => '2026-01-02 12:30:00']);
        $source->table('dbo.ModuloAcceso')->insert(['ModuloAccesoId' => 15, 'AplicativoClienteId' => 14, 'ModuloId' => 'MOD']);
        $source->table('dbo.Ingreso')->insert(['IngresoId' => 16, 'ClienteId' => 12, 'AplicativoId' => 'APP']);
        $source->table('dbo.Usuario')->insert(['UsuarioId' => 17, 'CodigoUsuario' => 'usuario', 'Cedula' => '123', 'AplicativoClienteId' => 14]);
    }

    private function allowDuplicateSourceNits(Connection $source): void
    {
        $source->statement('DROP TABLE dbo.Cliente');
        $source->statement('CREATE TABLE dbo.Cliente (ClienteId INTEGER PRIMARY KEY AUTOINCREMENT, Nit TEXT, Nombre TEXT, Estado TEXT, Imagen TEXT)');
    }

    public function test_preview_identifies_repeated_nits_within_source_including_nulls(): void
    {
        [$source, $destination] = $this->databases();
        $this->allowDuplicateSourceNits($source);
        $source->table('dbo.Cliente')->insert([
            ['ClienteId' => 1, 'Nit' => '123', 'Nombre' => 'Primero'],
            ['ClienteId' => 2, 'Nit' => '123', 'Nombre' => 'Segundo'],
            ['ClienteId' => 3, 'Nit' => null, 'Nombre' => 'Tercero'],
            ['ClienteId' => 4, 'Nit' => null, 'Nombre' => 'Cuarto'],
            ['ClienteId' => 5, 'Nit' => '999', 'Nombre' => 'Único'],
        ]);

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);

        $this->assertSame(4, $preview['duplicados_origen']['total']);
        $this->assertSame(2, $preview['duplicados_origen']['grupos']);
        $this->assertSame([
            ['ClienteId' => 1, 'Nit' => '123', 'Nombre' => 'Primero', 'cantidad' => 2],
            ['ClienteId' => 2, 'Nit' => '123', 'Nombre' => 'Segundo', 'cantidad' => 2],
            ['ClienteId' => 3, 'Nit' => null, 'Nombre' => 'Tercero', 'cantidad' => 2],
            ['ClienteId' => 4, 'Nit' => null, 'Nombre' => 'Cuarto', 'cantidad' => 2],
        ], $preview['duplicados_origen']['registros']);
        $this->assertSame(0, $preview['duplicados_clientes']['total']);
        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
    }

    public function test_import_rechecks_source_duplicates_and_leaves_destination_unchanged(): void
    {
        [$source, $destination] = $this->databases();
        $this->allowDuplicateSourceNits($source);
        $this->sourceData($source);
        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);
        $this->assertSame(0, $preview['duplicados_origen']['total']);
        $source->table('dbo.Cliente')->insert(['ClienteId' => 20, 'Nit' => '123']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un conflicto de NIT en el origen.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('origen contiene NIT repetidos', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
    }

    public function test_preview_counts_all_source_duplicates_but_limits_details(): void
    {
        [$source, $destination] = $this->databases();
        $this->allowDuplicateSourceNits($source);
        for ($id = 1; $id <= 105; $id++) {
            $source->table('dbo.Cliente')->insert(['ClienteId' => $id, 'Nit' => '123']);
        }

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);

        $this->assertSame(105, $preview['duplicados_origen']['total']);
        $this->assertSame(1, $preview['duplicados_origen']['grupos']);
        $this->assertCount(100, $preview['duplicados_origen']['registros']);
    }

    public function test_preview_reports_client_id_and_nit_conflicts_without_writing(): void
    {
        [$source, $destination] = $this->databases();
        $source->table('dbo.Cliente')->insert([
            ['ClienteId' => 1, 'Nit' => '100', 'Nombre' => 'Origen uno'],
            ['ClienteId' => 2, 'Nit' => '200', 'Nombre' => 'Origen dos'],
            ['ClienteId' => 3, 'Nit' => null, 'Nombre' => 'Origen sin NIT'],
            ['ClienteId' => 4, 'Nit' => '400', 'Nombre' => 'Sin conflicto'],
        ]);
        $destination->table('dbo.Cliente')->insert([
            ['ClienteId' => 1, 'Nit' => 'distinto', 'Nombre' => 'Destino ID'],
            ['ClienteId' => 9, 'Nit' => '200', 'Nombre' => 'Destino NIT'],
            ['ClienteId' => 10, 'Nit' => null, 'Nombre' => 'Destino sin NIT'],
        ]);

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);

        $this->assertSame(4, $preview['tablas']['Cliente']);
        $this->assertSame(3, $preview['duplicados_clientes']['total']);
        $this->assertSame(2, $preview['duplicados_clientes']['nits']);
        $this->assertSame([
            ['origen_id' => 1, 'origen_nit' => '100', 'origen_nombre' => 'Origen uno', 'destino_id' => 1, 'destino_nit' => 'distinto', 'destino_nombre' => 'Destino ID', 'coincide_id' => 1, 'coincide_nit' => 0],
            ['origen_id' => 2, 'origen_nit' => '200', 'origen_nombre' => 'Origen dos', 'destino_id' => 9, 'destino_nit' => '200', 'destino_nombre' => 'Destino NIT', 'coincide_id' => 0, 'coincide_nit' => 1],
            ['origen_id' => 3, 'origen_nit' => null, 'origen_nombre' => 'Origen sin NIT', 'destino_id' => 10, 'destino_nit' => null, 'destino_nombre' => 'Destino sin NIT', 'coincide_id' => 0, 'coincide_nit' => 1],
        ], $preview['duplicados_clientes']['registros']);
        $this->assertSame(3, $destination->table('dbo.Cliente')->count());
    }

    public function test_preview_has_no_conflicts_for_distinct_clients(): void
    {
        [$source, $destination] = $this->databases();
        $source->table('dbo.Cliente')->insert(['ClienteId' => 1, 'Nit' => '100']);
        $destination->table('dbo.Cliente')->insert(['ClienteId' => 2, 'Nit' => '200']);

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);

        $this->assertSame(['total' => 0, 'grupos' => 0, 'registros' => []], $preview['duplicados_origen']);
        $this->assertSame(['total' => 0, 'nits' => 0, 'registros' => []], $preview['duplicados_clientes']);
    }

    public function test_preview_counts_all_conflicts_and_limits_details(): void
    {
        [$source, $destination] = $this->databases();
        for ($id = 1; $id <= 105; $id++) {
            $source->table('dbo.Cliente')->insert(['ClienteId' => $id, 'Nit' => (string) $id]);
            $destination->table('dbo.Cliente')->insert(['ClienteId' => $id, 'Nit' => (string) $id]);
        }

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);

        $this->assertSame(105, $preview['duplicados_clientes']['total']);
        $this->assertSame(105, $preview['duplicados_clientes']['nits']);
        $this->assertCount(100, $preview['duplicados_clientes']['registros']);
        $this->assertSame(1, $preview['duplicados_clientes']['registros'][0]['coincide_id']);
        $this->assertSame(1, $preview['duplicados_clientes']['registros'][0]['coincide_nit']);
    }

    public function test_imports_related_business_data_and_preserves_existing_catalogs(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $destination->table('dbo.Aplicativo')->insert(['AplicativoId' => 'APP', 'Nombre' => 'Destino', 'Estado' => 'I']);
        $destination->table('dbo.Modulo')->insert(['ModuloId' => 'MOD', 'AplicativoId' => 'APP', 'Nombre' => 'Destino', 'Estado' => 'I']);

        $result = app(ImportacionBaseDatos::class)->import($source, $destination);

        $this->assertSame(['importados' => 1, 'conservados' => 1], $result['Aplicativo']);
        $this->assertSame(['importados' => 0, 'conservados' => 1], $result['Modulo']);
        $this->assertSame('Destino', $destination->table('dbo.Aplicativo')->where('AplicativoId', 'APP')->value('Nombre'));
        $this->assertSame('Destino', $destination->table('dbo.Modulo')->where('ModuloId', 'MOD')->value('Nombre'));
        $this->assertSame(1, $destination->table('dbo.Aplicativo')->where('AplicativoId', 'NEW')->count());
        $this->assertSame('clave-heredada', $destination->table('dbo.AplicativoCliente')->where('AplicativoClienteId', 14)->value('Clave'));
        $this->assertSame(12, $destination->table('dbo.AplicativoCliente')->where('AplicativoClienteId', 14)->value('ClienteId'));
        $this->assertSame(14, $destination->table('dbo.ModuloAcceso')->where('ModuloAccesoId', 15)->value('AplicativoClienteId'));
        $this->assertSame(12, $destination->table('dbo.Ingreso')->where('IngresoId', 16)->value('ClienteId'));
        $this->assertSame(14, $destination->table('dbo.Usuario')->where('UsuarioId', 17)->value('AplicativoClienteId'));
        $this->assertSame(2, $source->table('dbo.Aplicativo')->count());
    }

    public function test_conflict_in_later_table_rolls_back_all_imported_data(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        for ($id = 17; $id <= 116; $id++) {
            $source->table('dbo.Ingreso')->insert(['IngresoId' => $id, 'ClienteId' => 12, 'AplicativoId' => 'APP']);
        }
        $source->table('dbo.Ingreso')->where('IngresoId', 116)->update(['intUsuarioId' => 500]);
        $destination->statement('CREATE UNIQUE INDEX dbo.ingreso_usuario_unico ON Ingreso (intUsuarioId)');
        $destination->table('dbo.Ingreso')->insert(['IngresoId' => 116, 'ClienteId' => 99, 'AplicativoId' => 'OTHER', 'intUsuarioId' => 500]);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un conflicto en Ingreso.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Ingreso', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
        $this->assertSame(0, $destination->table('dbo.AplicativoCliente')->count());
        $this->assertSame(1, $destination->table('dbo.Ingreso')->count());
        $this->assertSame(99, $destination->table('dbo.Ingreso')->where('IngresoId', 116)->value('ClienteId'));
    }

    public function test_import_reassigns_occupied_ids_and_preserves_related_records(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $source->table('dbo.Cliente')->insert(['ClienteId' => 13, 'Nit' => '456', 'Nombre' => 'Sin conflicto']);
        $source->table('dbo.Ingreso')->where('IngresoId', 16)->update(['intUsuarioId' => 17]);
        $destination->table('dbo.Cliente')->insert(['ClienteId' => 12, 'Nit' => '999', 'Nombre' => 'Existente']);
        $destination->table('dbo.AplicativoCliente')->insert(['AplicativoClienteId' => 14, 'ClienteId' => 12, 'AplicativoId' => 'OLD']);
        $destination->table('dbo.ModuloAcceso')->insert(['ModuloAccesoId' => 15, 'AplicativoClienteId' => 14, 'ModuloId' => 'OLD']);
        $destination->table('dbo.Ingreso')->insert(['IngresoId' => 16, 'ClienteId' => 12, 'AplicativoId' => 'OLD']);
        $destination->table('dbo.Usuario')->insert(['UsuarioId' => 17, 'CodigoUsuario' => 'old', 'Cedula' => '999', 'AplicativoClienteId' => 14]);

        $preview = app(ImportacionBaseDatos::class)->inspect($source, $destination);
        $this->assertSame(1, $preview['duplicados_clientes']['total']);
        $this->assertSame(0, $preview['duplicados_clientes']['nits']);
        app(ImportacionBaseDatos::class)->import($source, $destination);

        $this->assertSame('Existente', $destination->table('dbo.Cliente')->where('ClienteId', 12)->value('Nombre'));
        $this->assertSame('Sin conflicto', $destination->table('dbo.Cliente')->where('ClienteId', 13)->value('Nombre'));
        $this->assertSame('Cliente', $destination->table('dbo.Cliente')->where('ClienteId', 14)->value('Nombre'));
        $this->assertSame(14, $destination->table('dbo.AplicativoCliente')->where('AplicativoClienteId', 15)->value('ClienteId'));
        $this->assertSame(15, $destination->table('dbo.ModuloAcceso')->where('ModuloAccesoId', 16)->value('AplicativoClienteId'));
        $this->assertSame(14, $destination->table('dbo.Ingreso')->where('IngresoId', 17)->value('ClienteId'));
        $this->assertSame(17, $destination->table('dbo.Ingreso')->where('IngresoId', 17)->value('intUsuarioId'));
        $this->assertSame(15, $destination->table('dbo.Usuario')->where('UsuarioId', 18)->value('AplicativoClienteId'));
        $this->assertSame(14, $destination->table('dbo.Usuario')->where('UsuarioId', 17)->value('AplicativoClienteId'));
    }

    public function test_missing_source_parent_cancels_import_instead_of_linking_to_destination(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $source->table('dbo.Usuario')->where('UsuarioId', 17)->update(['AplicativoClienteId' => 99]);
        $destination->table('dbo.AplicativoCliente')->insert(['AplicativoClienteId' => 99, 'ClienteId' => 50, 'AplicativoId' => 'OLD']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un error de referencia de origen.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('AplicativoClienteId al ID 99 que no existe en el origen', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
        $this->assertSame(1, $destination->table('dbo.AplicativoCliente')->count());
        $this->assertSame(0, $destination->table('dbo.Usuario')->count());
    }

    public function test_exhausted_identity_range_cancels_import_without_changes(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $source->table('dbo.Cliente')->insert(['ClienteId' => 2147483647, 'Nit' => '456']);
        $destination->table('dbo.Cliente')->insert(['ClienteId' => 12, 'Nit' => '999']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un error de identificadores agotados.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('se alcanzó el límite de enteros', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(1, $destination->table('dbo.Cliente')->count());
    }

    public function test_incompatible_existing_module_cancels_the_import(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $destination->table('dbo.Modulo')->insert(['ModuloId' => 'MOD', 'AplicativoId' => 'OTHER']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un conflicto en el módulo.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('aplicativo diferente', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
    }

    public function test_duplicate_client_nit_cancels_the_import_even_with_a_different_id(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $destination->table('dbo.Cliente')->insert(['ClienteId' => 99, 'Nit' => '123']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un conflicto de NIT.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('NIT', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(1, $destination->table('dbo.Cliente')->count());
    }

    public function test_client_constraint_error_identifies_the_failing_record_and_rolls_back(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $source->table('dbo.Cliente')->insert(['ClienteId' => 20, 'Nit' => '456', 'Nombre' => 'Cliente']);
        $destination->table('dbo.Cliente')->insert(['ClienteId' => 20, 'Nit' => '999', 'Nombre' => 'Existente']);
        $destination->statement('CREATE UNIQUE INDEX dbo.cliente_nombre_unico ON Cliente (Nombre)');

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un error de integridad del cliente.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['conexion'][0];
            $this->assertStringContainsString('cliente con ID 20', $message);
            $this->assertStringContainsString('restricción de integridad', $message);
            $this->assertStringContainsString('No se guardaron cambios', $message);
            $this->assertStringNotContainsString('UNIQUE constraint failed', $message);
        }

        $this->assertSame(0, $destination->table('dbo.Aplicativo')->count());
        $this->assertSame(1, $destination->table('dbo.Cliente')->count());
        $this->assertSame('Existente', $destination->table('dbo.Cliente')->where('ClienteId', 20)->value('Nombre'));
    }

    public function test_duplicate_assignment_relationship_cancels_the_import_even_with_a_different_id(): void
    {
        [$source, $destination] = $this->databases();
        $this->sourceData($source);
        $destination->table('dbo.AplicativoCliente')->insert(['AplicativoClienteId' => 99, 'ClienteId' => 12, 'AplicativoId' => 'APP']);

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un conflicto de asignación.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('relaciones', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
        $this->assertSame(1, $destination->table('dbo.AplicativoCliente')->count());
    }

    public function test_incompatible_structure_is_rejected_before_import(): void
    {
        [$source, $destination] = $this->databases();
        $source->statement('ALTER TABLE dbo.Cliente ADD COLUMN extra TEXT');

        try {
            app(ImportacionBaseDatos::class)->import($source, $destination);
            $this->fail('Se esperaba un error de estructura.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Cliente', $exception->errors()['conexion'][0]);
        }

        $this->assertSame(0, $destination->table('dbo.Cliente')->count());
    }

    public function test_guests_cannot_open_or_run_imports(): void
    {
        $this->get('/importaciones')->assertRedirect('/login');
        $this->post('/importaciones/probar')->assertRedirect('/login');
        $this->post('/importaciones')->assertRedirect('/login');
    }

    public function test_invalid_connection_input_is_rejected_without_exposing_password(): void
    {
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->text('password');
            $table->boolean('is_actived');
            $table->string('name');
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        $user = User::factory()->create(['username' => 'admin', 'password' => password_hash('clave de prueba', PASSWORD_DEFAULT)]);
        $this->post('/login', ['usuario' => $user->username, 'clave' => 'clave de prueba'])->assertRedirect('/');

        $this->postJson('/importaciones/probar', ['HostDB' => 'host;inject', 'BaseDatos' => 'base', 'Usuario' => 'test', 'password' => 'secreto-prueba'])
            ->assertUnprocessable()->assertJsonValidationErrors(['HostDB'])->assertDontSee('secreto-prueba');
    }

    public function test_import_endpoint_increases_php_execution_limit(): void
    {
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->text('password');
            $table->boolean('is_actived');
            $table->string('name');
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        $user = User::factory()->create(['username' => 'admin', 'password' => password_hash('clave de prueba', PASSWORD_DEFAULT)]);
        $this->post('/login', ['usuario' => $user->username, 'clave' => 'clave de prueba'])->assertRedirect('/');
        $originalLimit = (int) ini_get('max_execution_time');
        ini_set('max_execution_time', '30');

        try {
            $this->postJson('/importaciones', [])->assertUnprocessable();
            $this->assertSame(300, (int) ini_get('max_execution_time'));
        } finally {
            ini_set('max_execution_time', (string) $originalLimit);
        }
    }

    public function test_preview_endpoint_returns_client_conflicts_without_exposing_password(): void
    {
        if (! in_array('sqlsrv', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('El controlador PDO SQL Server no está disponible.');
        }
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username');
            $table->text('password');
            $table->boolean('is_actived');
            $table->string('name');
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        $user = User::factory()->create(['username' => 'admin', 'password' => password_hash('clave de prueba', PASSWORD_DEFAULT)]);
        $this->post('/login', ['usuario' => $user->username, 'clave' => 'clave de prueba'])->assertRedirect('/');

        $source = \Mockery::mock(Connection::class);
        $source->shouldReceive('getPdo')->once();
        $source->shouldReceive('disconnect')->once();
        $destination = \Mockery::mock(Connection::class);
        $destination->shouldReceive('getDriverName')->once()->andReturn('sqlsrv');
        DB::shouldReceive('connection')->twice()->andReturn($destination);
        $this->mock(ConnectionFactory::class)->shouldReceive('make')->once()->andReturn($source);
        $this->mock(ImportacionBaseDatos::class)->shouldReceive('inspect')->once()
            ->with($source, $destination)->andReturn([
                'tablas' => ['Cliente' => 1],
                'duplicados_origen' => ['total' => 2, 'grupos' => 1, 'registros' => [['ClienteId' => 1, 'Nit' => '123']]],
                'duplicados_clientes' => ['total' => 1, 'nits' => 1, 'registros' => [['origen_id' => 1, 'destino_id' => 2]]],
            ]);

        $this->postJson('/importaciones/probar', ['HostDB' => 'servidor', 'BaseDatos' => 'base', 'Usuario' => 'test', 'password' => 'secreto-prueba'])
            ->assertOk()->assertJsonPath('tablas.Cliente', 1)
            ->assertJsonPath('duplicados_origen.total', 2)
            ->assertJsonPath('duplicados_clientes.total', 1)
            ->assertJsonPath('duplicados_clientes.nits', 1)
            ->assertJsonPath('duplicados_clientes.registros.0.destino_id', 2)
            ->assertDontSee('secreto-prueba');
    }

    public function test_sql_server_inspection_matches_the_actual_business_schemas_without_writing(): void
    {
        if (env('PANEL_SQLSERVER_IMPORT_INSPECT') !== '1') {
            $this->markTestSkipped('Se requiere una conexión SQL Server autorizada para inspección.');
        }
        $destination = DB::connection();
        if ($destination->getDriverName() !== 'sqlsrv' || $destination->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('La inspección solo se ejecuta contra GESTION_CONF_PROSOF2.');
        }
        $config = config('database.connections.sqlsrv');
        $config['database'] = 'GESTION_CONF_PROSOF';
        $config['url'] = null;
        $source = app(ConnectionFactory::class)->make($config);

        try {
            $counts = app(ImportacionBaseDatos::class)->inspect($source, $destination);
            $this->assertArrayHasKey('Ingreso', $counts['tablas']);
            $this->assertGreaterThan(0, $counts['tablas']['Ingreso']);

            try {
                app(ImportacionBaseDatos::class)->inspect($destination, $destination);
                $this->fail('No debe admitirse la misma base como origen y destino.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('diferente', $exception->errors()['conexion'][0]);
            }
        } finally {
            $source->disconnect();
        }
    }
}
