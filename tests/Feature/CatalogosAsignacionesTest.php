<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CatalogosAsignacionesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        Schema::create('users', function (Blueprint $t): void {
            $t->increments('id');
            $t->string('username');
            $t->text('password');
            $t->boolean('is_actived');
            $t->string('name');
            $t->dateTime('last_login_at')->nullable();
            $t->timestamps();
        });
        Schema::create('Cliente', function (Blueprint $t): void {
            $t->increments('ClienteId');
            $t->string('Nit')->nullable();
            $t->string('Nombre')->nullable();
            $t->char('Estado')->nullable();
        });
        Schema::create('Aplicativo', function (Blueprint $t): void {
            $t->increments('Id');
            $t->string('AplicativoId')->unique();
            $t->string('Nombre')->nullable();
            $t->char('Estado')->nullable();
        });
        Schema::create('Modulo', function (Blueprint $t): void {
            $t->increments('Id');
            $t->string('ModuloId')->unique();
            $t->string('AplicativoId');
            $t->string('Nombre')->nullable();
            $t->char('Estado')->nullable();
        });
        Schema::create('AplicativoCliente', function (Blueprint $t): void {
            $t->increments('AplicativoClienteId');
            $t->integer('ClienteId');
            $t->string('AplicativoId');
            $t->string('Proveedor')->nullable();
            $t->string('Usuario')->nullable();
            $t->string('Clave')->nullable();
            $t->string('BaseDatos')->nullable();
            $t->string('DriverDB')->nullable();
            $t->string('Estado')->nullable();
            $t->dateTime('FechaRegistro')->nullable();
            $t->string('HostDB')->nullable();
            $t->integer('NumUsuLic')->nullable();
            $t->string('ClaveAPI')->nullable();
            $t->integer('IcodeWubook')->nullable();
            $t->unique(['ClienteId', 'AplicativoId']);
        });
        Schema::create('ModuloAcceso', function (Blueprint $t): void {
            $t->increments('ModuloAccesoId');
            $t->integer('AplicativoClienteId');
            $t->string('ModuloId');
            $t->unique(['AplicativoClienteId', 'ModuloId']);
        });
        Schema::create('Ingreso', function (Blueprint $t): void {
            $t->increments('IngresoId');
            $t->integer('ClienteId');
            $t->string('AplicativoId');
            $t->string('IpLocal')->nullable();
            $t->string('IpServidor')->nullable();
            $t->dateTime('FechaIni')->nullable();
            $t->dateTime('FechaFin')->nullable();
            $t->string('Estado')->nullable();
            $t->integer('intUsuarioId')->nullable();
            $t->string('strUsuarioId')->nullable();
        });
    }

    private function login(): void
    {
        $user = new User;
        $user->username = 'admin';
        $user->password = password_hash('clave de prueba', PASSWORD_DEFAULT);
        $user->is_actived = true;
        $user->name = 'Administrador';
        $user->save();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba'])->assertRedirect('/');
    }

    private function connectionData(): array
    {
        return [
            'Proveedor' => 'Prosof',
            'Usuario' => 'usuario',
            'Clave' => 'secreto-prueba',
            'BaseDatos' => 'base',
            'DriverDB' => 'sqlsrv',
            'HostDB' => 'servidor',
            'NumUsuLic' => 1,
        ];
    }

    public function test_guest_cannot_manage_catalogs_or_assignments(): void
    {
        foreach (['/aplicativos', '/modulos', '/asignaciones'] as $path) {
            $this->get($path)->assertRedirect('/login');
            $this->post($path, [])->assertRedirect('/login');
        }
        $this->get('/clientes/1/ultima-conexion')->assertRedirect('/login');
        $this->get('/asignaciones/1/ingresos')->assertRedirect('/login');
        $this->post('/asignaciones/probar-conexion')->assertRedirect('/login');
    }

    public function test_assignment_ingresos_are_scoped_and_active_sessions_require_both_conditions(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        DB::table('Ingreso')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'activa', 'Estado' => 'A', 'FechaIni' => '2026-01-03 10:00:00', 'FechaFin' => null],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'cerrada', 'Estado' => 'A', 'FechaIni' => '2026-01-02 10:00:00', 'FechaFin' => '2026-01-02 11:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'inactiva', 'Estado' => 'I', 'FechaIni' => '2026-01-01 10:00:00', 'FechaFin' => null],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'otro cliente', 'Estado' => 'A', 'FechaIni' => null, 'FechaFin' => null],
            ['ClienteId' => 1, 'AplicativoId' => 'APP2', 'strUsuarioId' => 'otro aplicativo', 'Estado' => 'A', 'FechaIni' => null, 'FechaFin' => null],
        ]);

        $this->getJson('/asignaciones/1/ingresos')
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertJsonPath('ingresos.total', 1)->assertJsonPath('ingresos.data.0.strUsuarioId', 'activa');
        $this->getJson('/asignaciones/1/ingresos?vista=historial')
            ->assertOk()->assertJsonPath('ingresos.total', 3)
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'activa')
            ->assertJsonPath('ingresos.data.1.strUsuarioId', 'cerrada')
            ->assertJsonPath('ingresos.data.2.strUsuarioId', 'inactiva');
    }

    public function test_assignment_list_counts_only_active_sessions_for_each_client_and_application(): void
    {
        $this->login();
        DB::table('Cliente')->insert([
            ['ClienteId' => 1, 'Nombre' => 'Cliente uno', 'Estado' => 'A'],
            ['ClienteId' => 2, 'Nombre' => 'Cliente dos', 'Estado' => 'A'],
        ]);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Aplicativo uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Aplicativo dos', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP2'],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1'],
        ]);
        DB::table('Ingreso')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'FechaFin' => null],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'FechaFin' => null],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'FechaFin' => '2026-01-01 12:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'M', 'FechaFin' => null],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'FechaFin' => null],
        ]);

        $this->get('/asignaciones')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.data.0.AplicativoClienteId', 3)->where('assignments.data.0.SesionesActivas', 1)
            ->where('assignments.data.1.AplicativoClienteId', 2)->where('assignments.data.1.SesionesActivas', 0)
            ->where('assignments.data.2.AplicativoClienteId', 1)->where('assignments.data.2.SesionesActivas', 2));
    }

    public function test_ingresos_can_filter_normal_and_incorrect_closures_by_date_and_assignment(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        DB::table('Ingreso')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'normal', 'Estado' => 'F', 'FechaIni' => '2026-01-03 10:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'incorrecto', 'Estado' => 'M', 'FechaIni' => '2026-01-03 11:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'fuera de fecha', 'Estado' => 'M', 'FechaIni' => '2026-01-04 11:00:00'],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'otro cliente', 'Estado' => 'F', 'FechaIni' => '2026-01-03 11:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP2', 'strUsuarioId' => 'otro aplicativo', 'Estado' => 'M', 'FechaIni' => '2026-01-03 11:00:00'],
        ]);

        $this->getJson('/asignaciones/1/ingresos?vista=finalizadas&desde=2026-01-03&hasta=2026-01-03')
            ->assertOk()->assertJsonPath('ingresos.total', 1)->assertJsonPath('ingresos.data.0.strUsuarioId', 'normal');
        $this->getJson('/asignaciones/1/ingresos?vista=incorrectas&desde=2026-01-03&hasta=2026-01-03')
            ->assertOk()->assertJsonPath('ingresos.total', 1)->assertJsonPath('ingresos.data.0.strUsuarioId', 'incorrecto');
    }

    public function test_assignment_ingresos_page_preserves_assignment_filters_and_return_page(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['ClienteId' => 1, 'Nombre' => 'Cliente uno', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Aplicativo uno', 'Estado' => 'A']);
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);

        $this->get('/asignaciones/1/ingresos?cliente=1&estado=A&pagina_asignaciones=2')
            ->assertOk()->assertInertia(fn ($page) => $page->component('Asignaciones/Ingresos')
            ->where('assignment.ClienteNombre', 'Cliente uno')
            ->where('assignment.AplicativoNombre', 'Aplicativo uno')
            ->where('filters.cliente', '1')->where('filters.estado', 'A')
            ->where('paginaAsignaciones', '2'));
        $this->get('/asignaciones/999/ingresos')->assertNotFound();
    }

    public function test_assignment_ingresos_paginate_and_reject_invalid_requests(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        for ($i = 1; $i <= 16; $i++) {
            DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'usuario'.$i, 'Estado' => 'A', 'FechaIni' => '2026-01-03 12:00:00']);
        }

        $this->getJson('/asignaciones/1/ingresos?vista=historial&page=2')
            ->assertOk()->assertJsonPath('ingresos.total', 16)->assertJsonCount(1, 'ingresos.data')
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'usuario1');
        $this->getJson('/asignaciones/1/ingresos?vista=historial&desde=2026-01-03&hasta=2026-01-03&page=2')
            ->assertOk()->assertJsonPath('ingresos.total', 16)->assertJsonCount(1, 'ingresos.data')
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'usuario1');
        $this->getJson('/asignaciones/999/ingresos')->assertNotFound();
        $this->getJson('/asignaciones/1/ingresos?vista=invalida')->assertUnprocessable()->assertJsonValidationErrors('vista');
        $this->getJson('/asignaciones/1/ingresos?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
    }

    public function test_ingresos_search_combines_assignment_status_and_date_filters_before_pagination(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'ana_%', 'Estado' => 'F', 'FechaIni' => '2026-01-03 10:00:00']);
        for ($i = 0; $i < 16; $i++) {
            DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'otro', 'Estado' => 'F', 'FechaIni' => '2026-01-03 11:00:00']);
        }
        DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'ana_%', 'Estado' => 'M', 'FechaIni' => '2026-01-03 10:00:00']);
        DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'ana_%', 'Estado' => 'F', 'FechaIni' => '2026-01-04 10:00:00']);
        DB::table('Ingreso')->insert(['ClienteId' => 2, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'ana_%', 'Estado' => 'F', 'FechaIni' => '2026-01-03 10:00:00']);
        DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP2', 'strUsuarioId' => 'ana_%', 'Estado' => 'F', 'FechaIni' => '2026-01-03 10:00:00']);

        $this->getJson('/asignaciones/1/ingresos?'.http_build_query(['q' => 'ana_%', 'vista' => 'finalizadas', 'desde' => '2026-01-03', 'hasta' => '2026-01-03']))
            ->assertOk()->assertJsonPath('ingresos.total', 1)->assertJsonPath('ingresos.data.0.strUsuarioId', 'ana_%');
        $this->getJson('/asignaciones/1/ingresos?'.http_build_query(['q' => '%', 'vista' => 'finalizadas', 'desde' => '2026-01-03', 'hasta' => '2026-01-03']))
            ->assertOk()->assertJsonPath('ingresos.total', 1);
        $this->getJson('/asignaciones/1/ingresos?q='.str_repeat('a', 101))
            ->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_ingresos_search_finds_numeric_user_and_both_ip_columns(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        DB::table('Ingreso')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'intUsuarioId' => 12345, 'Estado' => 'A', 'IpLocal' => '192.168.10.1', 'IpServidor' => '10.20.30.40']);

        foreach (['234', '192.168', '20.30'] as $search) {
            $this->getJson('/asignaciones/1/ingresos?'.http_build_query(['q' => $search]))
                ->assertOk()->assertJsonPath('ingresos.total', 1)->assertJsonPath('ingresos.data.0.intUsuarioId', 12345);
        }
    }

    public function test_ingresos_filter_by_inclusive_start_or_end_dates(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        DB::table('Ingreso')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'limite inferior', 'Estado' => 'F', 'FechaIni' => '2026-01-02 00:00:00', 'FechaFin' => '2026-01-04 23:59:59'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'limite superior', 'Estado' => 'F', 'FechaIni' => '2026-01-03 23:59:59', 'FechaFin' => '2026-01-05 00:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'fuera', 'Estado' => 'F', 'FechaIni' => '2026-01-04 00:00:00', 'FechaFin' => '2026-01-06 00:00:00'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'activa', 'Estado' => 'A', 'FechaIni' => '2026-01-03 12:00:00', 'FechaFin' => null],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1', 'strUsuarioId' => 'otro cliente', 'Estado' => 'F', 'FechaIni' => '2026-01-02 12:00:00', 'FechaFin' => '2026-01-04 12:00:00'],
        ]);

        $this->getJson('/asignaciones/1/ingresos?vista=historial&tipo_fecha=inicio&desde=2026-01-02&hasta=2026-01-03')
            ->assertOk()->assertJsonPath('ingresos.total', 3)
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'limite superior')
            ->assertJsonPath('ingresos.data.2.strUsuarioId', 'limite inferior');
        $this->getJson('/asignaciones/1/ingresos?vista=historial&tipo_fecha=cierre&desde=2026-01-04&hasta=2026-01-05')
            ->assertOk()->assertJsonPath('ingresos.total', 2)
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'limite superior')
            ->assertJsonPath('ingresos.data.1.strUsuarioId', 'limite inferior');
        $this->getJson('/asignaciones/1/ingresos?tipo_fecha=cierre&desde=2026-01-04')
            ->assertOk()->assertJsonPath('ingresos.total', 0);
        $this->getJson('/asignaciones/1/ingresos?vista=historial&hasta=2026-01-02')
            ->assertOk()->assertJsonPath('ingresos.total', 1)
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'limite inferior');
        $this->getJson('/asignaciones/1/ingresos?vista=historial&desde=2026-01-04')
            ->assertOk()->assertJsonPath('ingresos.total', 1)
            ->assertJsonPath('ingresos.data.0.strUsuarioId', 'fuera');
    }

    public function test_ingresos_reject_invalid_date_filters(): void
    {
        $this->login();
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1']);

        $this->getJson('/asignaciones/1/ingresos?tipo_fecha=otro')
            ->assertUnprocessable()->assertJsonPath('errors.tipo_fecha.0', 'Selecciona un tipo de fecha válido.');
        $this->getJson('/asignaciones/1/ingresos?desde=2026-02-30')
            ->assertUnprocessable()->assertJsonPath('errors.desde.0', 'La fecha desde no es válida.');
        $this->getJson('/asignaciones/1/ingresos?hasta=no-es-fecha')
            ->assertUnprocessable()->assertJsonPath('errors.hasta.0', 'La fecha hasta no es válida.');
        $this->getJson('/asignaciones/1/ingresos?desde=2026-01-05&hasta=2026-01-04')
            ->assertUnprocessable()->assertJsonPath('errors.hasta.0', 'La fecha hasta debe ser igual o posterior a la fecha desde.');
    }

    #[DataProvider('connectionDrivers')]
    public function test_connection_can_be_tested_without_saving_an_assignment(string $driver, string $host, string $expectedHost, int $port): void
    {
        if ($driver === 'sqlsrv' && ! in_array('sqlsrv', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('El controlador PDO SQL Server no está disponible.');
        }
        $this->login();
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->once();
        $connection->shouldReceive('disconnect')->once();
        $this->mock(ConnectionFactory::class)->shouldReceive('make')->once()
            ->with(Mockery::on(fn ($config) => $config['driver'] === $driver
                && $config['host'] === $expectedHost && $config['port'] === $port
                && $config['database'] === 'base' && $config['username'] === 'usuario'
                && $config['password'] === 'secreto-prueba'
                && ($driver === 'mysql'
                    ? $config['options'][\PDO::ATTR_TIMEOUT] === 5 && $config['use_db_after_connecting'] === false
                    : $config['login_timeout'] === 5
                        && $config['encrypt'] === config('database.connections.sqlsrv.encrypt')
                        && $config['trust_server_certificate'] === config('database.connections.sqlsrv.trust_server_certificate'))))
            ->andReturn($connection);

        $this->postJson('/asignaciones/probar-conexion', [...$this->connectionData(), 'DriverDB' => $driver, 'HostDB' => $host])
            ->assertOk()->assertExactJson(['message' => 'Conexión exitosa.']);

        $this->assertDatabaseCount('AplicativoCliente', 0);
    }

    public static function connectionDrivers(): array
    {
        return [
            'MySQL' => ['mysql', 'servidor:3307', 'servidor', 3307],
            'SQL Server' => ['sqlsrv', 'servidor,1433', 'servidor', 1433],
            'instancia SQL Server' => ['sqlsrv', 'servidor\\INSTANCIA,1433', 'servidor\\INSTANCIA', 1433],
        ];
    }

    public function test_connection_uses_the_matching_clients_saved_password_without_returning_it(): void
    {
        $this->login();
        $sourceId = DB::table('AplicativoCliente')->insertGetId([
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'ClienteId' => 1, 'AplicativoId' => 'APP1',
        ], 'AplicativoClienteId');
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->once();
        $connection->shouldReceive('disconnect')->once();
        $this->mock(ConnectionFactory::class)->shouldReceive('make')->once()
            ->with(Mockery::on(fn ($config) => $config['password'] === 'secreto-prueba'))
            ->andReturn($connection);

        $this->postJson('/asignaciones/probar-conexion', [
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'Clave' => '', 'ClienteId' => 1, 'OrigenId' => $sourceId,
        ])->assertOk()->assertExactJson(['message' => 'Conexión exitosa.'])->assertDontSee('secreto-prueba');

        $this->assertDatabaseCount('AplicativoCliente', 1);
    }

    #[DataProvider('changedConnectionFields')]
    public function test_saved_password_is_not_used_for_a_different_client_or_connection(string $field, mixed $value): void
    {
        $this->login();
        $sourceId = DB::table('AplicativoCliente')->insertGetId([
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'ClienteId' => 1, 'AplicativoId' => 'APP1',
        ], 'AplicativoClienteId');
        $this->mock(ConnectionFactory::class)->shouldNotReceive('make');

        $this->postJson('/asignaciones/probar-conexion', [
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'Clave' => '', 'ClienteId' => 1, 'OrigenId' => $sourceId, $field => $value,
        ])->assertUnprocessable()->assertJsonValidationErrors(['Clave'])
            ->assertJsonPath('errors.Clave.0', 'Ingresa la contraseña para probar esta conexión.');
    }

    public function test_new_password_can_be_used_after_changing_the_saved_connection(): void
    {
        $this->login();
        $sourceId = DB::table('AplicativoCliente')->insertGetId([
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'ClienteId' => 1, 'AplicativoId' => 'APP1',
        ], 'AplicativoClienteId');
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->once();
        $connection->shouldReceive('disconnect')->once();
        $this->mock(ConnectionFactory::class)->shouldReceive('make')->once()
            ->with(Mockery::on(fn ($config) => $config['password'] === 'nueva-clave' && $config['host'] === 'otro-servidor'))
            ->andReturn($connection);

        $this->postJson('/asignaciones/probar-conexion', [
            ...$this->connectionData(), 'DriverDB' => 'mysql', 'HostDB' => 'otro-servidor',
            'Clave' => 'nueva-clave', 'ClienteId' => 1, 'OrigenId' => $sourceId,
        ])->assertOk()->assertExactJson(['message' => 'Conexión exitosa.']);

        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => $sourceId, 'Clave' => 'secreto-prueba']);
    }

    public static function changedConnectionFields(): array
    {
        return [
            'cliente' => ['ClienteId', 2],
            'servidor' => ['HostDB', 'otro-servidor'],
            'base de datos' => ['BaseDatos', 'otra_base'],
            'usuario' => ['Usuario', 'otro'],
            'controlador' => ['DriverDB', 'sqlsrv'],
            'origen inexistente' => ['OrigenId', 999],
        ];
    }

    #[DataProvider('invalidConnectionFields')]
    public function test_invalid_connection_values_are_rejected_before_connecting(string $field, string $value): void
    {
        $this->login();
        $this->mock(ConnectionFactory::class)->shouldNotReceive('make');

        $this->postJson('/asignaciones/probar-conexion', [...$this->connectionData(), 'DriverDB' => 'mysql', $field => $value])
            ->assertUnprocessable()->assertJsonValidationErrors([$field]);
    }

    public static function invalidConnectionFields(): array
    {
        return [
            'controlador' => ['DriverDB', 'sqlite'],
            'inyección en servidor' => ['HostDB', 'servidor;port=80'],
            'puerto inválido' => ['HostDB', 'servidor:65536'],
            'inyección en base' => ['BaseDatos', 'base;host=otro'],
            'base con acento grave' => ['BaseDatos', 'base`'],
        ];
    }

    public function test_connection_failure_does_not_expose_driver_error_or_credentials(): void
    {
        $this->login();
        $connection = Mockery::mock(Connection::class);
        $connection->shouldReceive('getPdo')->once()->andThrow(new \PDOException('Error con secreto-prueba y servidor privado'));
        $this->mock(ConnectionFactory::class)->shouldReceive('make')->once()->andReturn($connection);
        Log::shouldReceive('warning')->once()->with('Falló la prueba de conexión a la base de datos.', ['driver' => 'mysql', 'sqlstate' => null]);

        $this->postJson('/asignaciones/probar-conexion', [...$this->connectionData(), 'DriverDB' => 'mysql'])
            ->assertUnprocessable()->assertJsonPath('errors.conexion.0', 'No se pudo conectar. Verifica los datos, las credenciales y el acceso al servidor.')
            ->assertDontSee('secreto-prueba')->assertDontSee('servidor privado');
    }

    public function test_connection_tests_are_rate_limited(): void
    {
        $this->login();
        $this->mock(ConnectionFactory::class)->shouldNotReceive('make');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/asignaciones/probar-conexion', [])->assertUnprocessable();
        }
        $this->postJson('/asignaciones/probar-conexion', [])->assertTooManyRequests();
    }

    public function test_missing_connection_fields_return_readable_messages(): void
    {
        $this->login();
        $this->mock(ConnectionFactory::class)->shouldNotReceive('make');

        $this->postJson('/asignaciones/probar-conexion', ['DriverDB' => 'mysql'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.HostDB.0', 'El campo servidor de base de datos es obligatorio.')
            ->assertJsonPath('errors.BaseDatos.0', 'El campo base de datos es obligatorio.')
            ->assertJsonPath('errors.Usuario.0', 'El campo usuario de base de datos es obligatorio.');
    }

    public function test_catalogs_validate_codes_and_module_parent(): void
    {
        $this->login();
        $this->post('/aplicativos', ['AplicativoId' => 'APP1', 'Nombre' => 'Aplicativo uno', 'Estado' => 'A'])->assertRedirect('/aplicativos');
        $this->post('/aplicativos', ['AplicativoId' => 'APP1', 'Nombre' => 'Otro', 'Estado' => 'A'])->assertSessionHasErrors('AplicativoId');
        $app = DB::table('Aplicativo')->where('AplicativoId', 'APP1')->first();
        $this->patch('/aplicativos/'.$app->Id, ['Nombre' => 'Actualizado', 'Estado' => 'A'])->assertRedirect('/aplicativos');
        $this->post('/modulos', ['ModuloId' => 'MOD1', 'AplicativoId' => 'MISSING', 'Nombre' => 'Ventas', 'Estado' => 'A'])->assertSessionHasErrors('AplicativoId');
        $this->post('/modulos', ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Ventas', 'Estado' => 'A'])->assertRedirect('/modulos');
        $module = DB::table('Modulo')->where('ModuloId', 'MOD1')->first();
        $this->patch('/modulos/'.$module->Id, ['AplicativoId' => 'APP1', 'Nombre' => 'Ventas nuevas', 'Estado' => 'I'])->assertRedirect('/modulos');
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Estado' => 'I']);
        $this->get('/modulos')->assertOk()->assertInertia(fn ($page) => $page->component('Catalogos/Index')->has('items.data', 1));
    }

    public function test_applications_show_counts_of_all_their_modules(): void
    {
        $this->login();
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['AplicativoId' => 'APP3', 'Nombre' => 'Tres', 'Estado' => 'I'],
        ]);
        DB::table('Modulo')->insert([
            ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Activo', 'Estado' => 'A'],
            ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP1', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
            ['ModuloId' => 'MOD3', 'AplicativoId' => 'APP2', 'Nombre' => 'Otro', 'Estado' => 'A'],
        ]);

        $this->get('/aplicativos')->assertOk()->assertInertia(fn ($page) => $page
            ->where('items.data.0.AplicativoId', 'APP2')->where('items.data.0.ModulosCount', 1)
            ->where('items.data.1.AplicativoId', 'APP3')->where('items.data.1.ModulosCount', 0)
            ->where('items.data.2.AplicativoId', 'APP1')->where('items.data.2.ModulosCount', 2));
    }

    public function test_catalog_search_filters_before_pagination_and_combines_with_application_filter(): void
    {
        $this->login();
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Comercial', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Otro', 'Estado' => 'A'],
        ]);
        for ($i = 1; $i <= 16; $i++) {
            DB::table('Modulo')->insert(['ModuloId' => sprintf('VEN%02d', $i), 'AplicativoId' => 'APP1', 'Nombre' => sprintf('Ventas %02d', $i), 'Estado' => 'A']);
        }
        DB::table('Modulo')->insert(['ModuloId' => 'VEN99', 'AplicativoId' => 'APP2', 'Nombre' => 'Ventas otro', 'Estado' => 'A']);

        $this->get('/aplicativos?q=APP1')->assertOk()->assertInertia(fn ($page) => $page
            ->where('search', 'APP1')->where('items.total', 1)->where('items.data.0.Nombre', 'Comercial'));
        $this->get('/modulos?aplicativo=APP1&origen=aplicativos&q=VEN&page=2')->assertOk()->assertInertia(fn ($page) => $page
            ->where('search', 'VEN')->where('desdeAplicativos', true)->where('items.total', 16)
            ->where('items.data.0.ModuloId', 'VEN16')
            ->where('items.prev_page_url', fn ($url) => str_contains($url, 'q=VEN') && str_contains($url, 'aplicativo=APP1')));
        $this->get('/modulos?q=%25')->assertOk()->assertInertia(fn ($page) => $page->where('items.total', 0));
    }

    public function test_modules_can_be_filtered_by_application_across_pages(): void
    {
        $this->login();
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'I'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['AplicativoId' => 'EMPTY', 'Nombre' => 'Sin módulos', 'Estado' => 'A'],
        ]);
        for ($i = 1; $i <= 16; $i++) {
            DB::table('Modulo')->insert(['ModuloId' => sprintf('MOD%02d', $i), 'AplicativoId' => 'APP1', 'Nombre' => sprintf('Módulo %02d', $i), 'Estado' => $i === 16 ? 'I' : 'A']);
        }
        DB::table('Modulo')->insert(['ModuloId' => 'OTHER', 'AplicativoId' => 'APP2', 'Nombre' => 'Otro', 'Estado' => 'A']);

        $this->get('/modulos?aplicativo=APP1')->assertOk()->assertInertia(fn ($page) => $page
            ->where('items.next_page_url', fn ($url) => str_contains($url, 'aplicativo=APP1') && str_contains($url, 'page=2')));
        $this->get('/modulos?aplicativo=APP1&page=2')->assertOk()->assertInertia(fn ($page) => $page
            ->where('aplicativoFiltrado.AplicativoId', 'APP1')
            ->where('aplicativoFiltrado.Estado', 'I')
            ->where('items.total', 16)->where('items.current_page', 2)
            ->has('items.data', 1)->where('items.data.0.ModuloId', 'MOD16')->where('items.data.0.Estado', 'I'));
        $this->get('/modulos?aplicativo=EMPTY')->assertOk()->assertInertia(fn ($page) => $page
            ->where('items.total', 0)->has('items.data', 0));
        $this->get('/modulos')->assertOk()->assertInertia(fn ($page) => $page
            ->where('aplicativoFiltrado', null)->where('items.total', 17));
    }

    public function test_invalid_application_filter_is_rejected_before_a_catalog_mutation(): void
    {
        $this->login();

        $this->get('/modulos?aplicativo=MISSING')->assertNotFound();
        $this->get('/modulos?aplicativo[]=APP1')->assertNotFound();
        $this->post('/modulos?aplicativo=MISSING', ['ModuloId' => 'MOD1', 'AplicativoId' => 'MISSING', 'Nombre' => 'Ventas', 'Estado' => 'A'])->assertNotFound();
        $this->assertDatabaseCount('Modulo', 0);
    }

    public function test_application_origin_is_preserved_in_filtered_module_navigation(): void
    {
        $this->login();
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A']);
        for ($i = 1; $i <= 16; $i++) {
            DB::table('Modulo')->insert(['ModuloId' => sprintf('MOD%02d', $i), 'AplicativoId' => 'APP1', 'Nombre' => sprintf('Módulo %02d', $i), 'Estado' => 'A']);
        }

        $this->get('/modulos?aplicativo=APP1&origen=aplicativos')->assertOk()->assertInertia(fn ($page) => $page
            ->where('desdeAplicativos', true)
            ->where('items.next_page_url', fn ($url) => str_contains($url, 'origen=aplicativos') && str_contains($url, 'page=2')));
        $this->get('/modulos?aplicativo=APP1')->assertOk()->assertInertia(fn ($page) => $page->where('desdeAplicativos', false));
        $this->get('/modulos?origen=aplicativos')->assertOk()->assertInertia(fn ($page) => $page->where('desdeAplicativos', false));
        $this->post('/modulos?aplicativo=APP1&origen=aplicativos', ['ModuloId' => 'NEW', 'AplicativoId' => 'APP1', 'Nombre' => 'Nuevo', 'Estado' => 'A'])
            ->assertRedirect('/modulos?aplicativo=APP1&origen=aplicativos');
        $this->patch('/modulos/1?aplicativo=APP1&origen=aplicativos', ['AplicativoId' => 'APP1', 'Nombre' => 'Actualizado', 'Estado' => 'A'])
            ->assertRedirect('/modulos?aplicativo=APP1&origen=aplicativos');
        $this->delete('/modulos/1?aplicativo=APP1&origen=aplicativos')
            ->assertRedirect('/modulos?aplicativo=APP1&origen=aplicativos');
    }

    public function test_module_management_preserves_the_application_filter(): void
    {
        $this->login();
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['AplicativoId' => 'APP3', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
        ]);

        $this->post('/modulos?aplicativo=APP1', ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Ventas', 'Estado' => 'A'])
            ->assertRedirect('/modulos?aplicativo=APP1');
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1']);

        $this->post('/modulos?aplicativo=APP3', ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP3', 'Nombre' => 'Compras', 'Estado' => 'A'])
            ->assertSessionHasErrors('AplicativoId');
        $this->assertDatabaseMissing('Modulo', ['ModuloId' => 'MOD2']);
        $this->patch('/modulos/1?aplicativo=APP1', ['AplicativoId' => 'APP3', 'Nombre' => 'Ventas', 'Estado' => 'A'])
            ->assertSessionHasErrors('AplicativoId');
        $this->patch('/modulos/1?aplicativo=APP1', ['AplicativoId' => 'APP2', 'Nombre' => 'Ventas', 'Estado' => 'A'])
            ->assertRedirect('/modulos?aplicativo=APP1');
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP2']);
        $this->get('/modulos?aplicativo=APP1')->assertOk()->assertInertia(fn ($page) => $page->where('items.total', 0));

        $this->delete('/modulos/1?aplicativo=APP1')->assertRedirect('/modulos?aplicativo=APP1');
        $this->assertDatabaseMissing('Modulo', ['ModuloId' => 'MOD1']);
    }

    public function test_assignment_secrets_are_hidden_preserved_and_module_matches_app(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'], ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A']]);
        DB::table('Modulo')->insert([['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'], ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A']]);
        $data = [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'ClaveAPI' => 'api-prueba'];
        $this->post('/asignaciones', $data)->assertRedirect('/asignaciones');
        $this->post('/asignaciones', $data)->assertSessionHasErrors('AplicativoId');
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'Clave' => 'secreto-prueba', 'ClaveAPI' => md5('api-prueba')]);
        $this->get('/asignaciones')->assertOk()->assertDontSee('secreto-prueba')->assertDontSee(md5('api-prueba'))
            ->assertInertia(fn ($page) => $page->where('assignments.data.0.TieneClave', 1)->missing('assignments.data.0.Clave'));
        $this->patch('/asignaciones/1', [...$this->connectionData(), 'Estado' => 'I', 'Clave' => '', 'ClaveAPI' => ''])->assertRedirect('/asignaciones');
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'I', 'Clave' => 'secreto-prueba', 'ClaveAPI' => md5('api-prueba')]);
        $this->post('/asignaciones/1/modulos/2', ['activo' => true])->assertSessionHasErrors('modulo');
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 1, 'ModuloId' => 'MOD1']);
        $this->post('/asignaciones/1/modulos/1', ['activo' => true])->assertRedirect('/asignaciones/1/modulos');
        $this->get('/reportes')->assertOk()->assertInertia(fn ($page) => $page->component('Reportes/Index')->where('aplicativos.0.total', 1)->where('aplicativos.0.activos', 0)->where('clientes.0.total', 1));
        $this->patch('/modulos/1', ['AplicativoId' => 'APP2', 'Nombre' => 'Uno', 'Estado' => 'A'])->assertSessionHasErrors('AplicativoId');
        $this->post('/asignaciones/1/modulos/1', ['activo' => false])->assertRedirect('/asignaciones/1/modulos');
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }

    public function test_new_assignments_enable_only_an_application_with_exactly_one_active_module(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'EMPTY', 'Nombre' => 'Sin módulos', 'Estado' => 'A'],
            ['AplicativoId' => 'SINGLE', 'Nombre' => 'Un módulo', 'Estado' => 'A'],
            ['AplicativoId' => 'INACTIVE', 'Nombre' => 'Un módulo inactivo', 'Estado' => 'A'],
            ['AplicativoId' => 'MULTIPLE', 'Nombre' => 'Varios módulos', 'Estado' => 'A'],
            ['AplicativoId' => 'MULTIACTIVE', 'Nombre' => 'Varios activos', 'Estado' => 'A'],
        ]);
        DB::table('Modulo')->insert([
            ['ModuloId' => 'ONLY', 'AplicativoId' => 'SINGLE', 'Nombre' => 'Activo', 'Estado' => 'A'],
            ['ModuloId' => 'DISABLED', 'AplicativoId' => 'INACTIVE', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
            ['ModuloId' => 'FIRST', 'AplicativoId' => 'MULTIPLE', 'Nombre' => 'Activo', 'Estado' => 'A'],
            ['ModuloId' => 'SECOND', 'AplicativoId' => 'MULTIPLE', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
            ['ModuloId' => 'THIRD', 'AplicativoId' => 'MULTIACTIVE', 'Nombre' => 'Activo uno', 'Estado' => 'A'],
            ['ModuloId' => 'FOURTH', 'AplicativoId' => 'MULTIACTIVE', 'Nombre' => 'Activo dos', 'Estado' => 'A'],
        ]);

        foreach (['EMPTY', 'SINGLE', 'INACTIVE', 'MULTIPLE', 'MULTIACTIVE'] as $application) {
            $this->post('/asignaciones', [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => $application, 'Estado' => 'A'])
                ->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('AplicativoCliente', 5);
        $this->assertDatabaseCount('ModuloAcceso', 1);
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 2, 'ModuloId' => 'ONLY']);
        $this->get('/asignaciones?aplicativo=SINGLE')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.data.0.AplicativoId', 'SINGLE')
            ->where('assignments.data.0.ModulosTotal', 1)
            ->where('assignments.data.0.ModulosHabilitados', 1));

        $this->post('/asignaciones/2/modulos/1', ['activo' => false])->assertRedirect('/asignaciones/2/modulos');
        $this->patch('/asignaciones/2', [...$this->connectionData(), 'Estado' => 'A', 'Clave' => ''])
            ->assertRedirect('/asignaciones');
        $this->assertDatabaseCount('ModuloAcceso', 0);
        $this->post('/asignaciones/4/modulos/3', ['activo' => true])->assertRedirect('/asignaciones/4/modulos');
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 4, 'ModuloId' => 'FIRST']);
    }

    public function test_multiple_applications_share_configuration_and_follow_module_access_rules(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
        ]);
        DB::table('Modulo')->insert([
            ['ModuloId' => 'ONLY', 'AplicativoId' => 'APP1', 'Nombre' => 'Único', 'Estado' => 'A'],
            ['ModuloId' => 'FIRST', 'AplicativoId' => 'APP2', 'Nombre' => 'Primero', 'Estado' => 'A'],
            ['ModuloId' => 'SECOND', 'AplicativoId' => 'APP2', 'Nombre' => 'Segundo', 'Estado' => 'A'],
        ]);

        $this->post('/asignaciones?cliente=1', [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => ['APP1', 'APP2'], 'Estado' => 'A', 'ClaveAPI' => 'api-prueba', 'IcodeWubook' => 42])
            ->assertRedirect('/asignaciones?cliente=1')->assertSessionHasNoErrors();

        foreach (['APP1', 'APP2'] as $application) {
            $this->assertDatabaseHas('AplicativoCliente', [
                ...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => $application, 'Estado' => 'A',
                'ClaveAPI' => md5('api-prueba'), 'IcodeWubook' => 42,
            ]);
        }
        $this->assertDatabaseCount('AplicativoCliente', 2);
        $this->assertDatabaseCount('ModuloAcceso', 1);
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 1, 'ModuloId' => 'ONLY']);
    }

    public function test_multiple_application_selection_rejects_existing_inactive_and_duplicate_applications(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['AplicativoId' => 'APP3', 'Nombre' => 'Tres', 'Estado' => 'A'],
            ['AplicativoId' => 'APP4', 'Nombre' => null, 'Estado' => 'A'],
            ['AplicativoId' => 'OFF', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
        ]);
        DB::table('AplicativoCliente')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP3', 'Estado' => 'A'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP4', 'Estado' => 'A'],
        ]);
        $data = [...$this->connectionData(), 'ClienteId' => 1, 'Estado' => 'A'];

        $this->post('/asignaciones', [...$data, 'AplicativoId' => []])->assertSessionHasErrors('AplicativoId');
        $this->post('/asignaciones', [...$data, 'AplicativoId' => ['APP2', 'OFF']])->assertSessionHasErrors('AplicativoId.1');
        $this->post('/asignaciones', [...$data, 'AplicativoId' => ['APP2', 'app2']])->assertSessionHasErrors('AplicativoId.0');
        $this->post('/asignaciones', [...$data, 'AplicativoId' => ['APP2', 'APP1', 'APP3']])
            ->assertSessionHasErrors(['AplicativoId' => 'Ya están asignados a este cliente: Uno, Tres.']);
        $this->post('/asignaciones', [...$data, 'AplicativoId' => ['APP2', 'APP4']])
            ->assertSessionHasErrors(['AplicativoId' => 'Ya están asignados a este cliente: APP4.']);
        $this->assertDatabaseCount('AplicativoCliente', 3);
        $this->assertDatabaseMissing('AplicativoCliente', ['ClienteId' => 1, 'AplicativoId' => 'APP2']);
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }

    public function test_latest_connection_is_scoped_to_the_client_and_excludes_secrets(): void
    {
        $this->login();
        DB::table('Cliente')->insert([
            ['ClienteId' => 1, 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['ClienteId' => 2, 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['ClienteId' => 3, 'Nombre' => 'Sin asignaciones', 'Estado' => 'A'],
            ['ClienteId' => 4, 'Nombre' => 'Inactivo', 'Estado' => 'I'],
        ]);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Anterior', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Último', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert([
            [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP1', 'ClaveAPI' => 'api-anterior'],
            [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP2', 'HostDB' => 'ultimo-servidor', 'ClaveAPI' => 'api-secreta'],
            [...$this->connectionData(), 'ClienteId' => 2, 'AplicativoId' => 'APP1', 'HostDB' => 'otro-cliente', 'ClaveAPI' => 'otra-api'],
        ]);

        $this->getJson('/clientes/1/ultima-conexion')->assertOk()->assertExactJson(['connection' => [
            'AplicativoClienteId' => 2, 'Proveedor' => 'Prosof', 'Usuario' => 'usuario', 'BaseDatos' => 'base',
            'DriverDB' => 'sqlsrv', 'HostDB' => 'ultimo-servidor', 'AplicativoNombre' => 'Último',
            'AplicativoId' => 'APP2', 'TieneClave' => 1,
        ]])->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/clientes/3/ultima-conexion')->assertOk()->assertExactJson(['connection' => null]);
        $this->getJson('/clientes/4/ultima-conexion')->assertNotFound();
        $this->getJson('/clientes/999/ultima-conexion')->assertNotFound();
    }

    public function test_new_assignments_can_reuse_or_replace_the_client_connection_password(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['ClienteId' => 1, 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
            ['AplicativoId' => 'APP3', 'Nombre' => 'Tres', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert([...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A']);
        $data = [...$this->connectionData(), 'ClienteId' => 1, 'Estado' => 'A', 'ClaveOrigenId' => 1];

        $this->post('/asignaciones', [...$data, 'Clave' => '', 'AplicativoId' => ['APP2']])->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'AplicativoId' => 'APP2', 'Clave' => 'secreto-prueba']);
        $this->post('/asignaciones', [...$data, 'Clave' => 'nueva-clave', 'AplicativoId' => ['APP3']])->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'AplicativoId' => 'APP3', 'Clave' => 'nueva-clave']);
    }

    public function test_password_reuse_rejects_another_clients_or_missing_password(): void
    {
        $this->login();
        DB::table('Cliente')->insert([
            ['ClienteId' => 1, 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['ClienteId' => 2, 'Nombre' => 'Dos', 'Estado' => 'A'],
        ]);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert([
            [...$this->connectionData(), 'ClienteId' => 2, 'AplicativoId' => 'APP1'],
            [...$this->connectionData(), 'Clave' => null, 'ClienteId' => 1, 'AplicativoId' => 'APP1'],
        ]);
        $data = [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => ['APP2'], 'Estado' => 'A', 'Clave' => ''];

        $this->post('/asignaciones', [...$data, 'ClaveOrigenId' => 1])->assertSessionHasErrors('ClaveOrigenId');
        $this->post('/asignaciones', [...$data, 'ClaveOrigenId' => 2])->assertSessionHasErrors('Clave');
        $this->post('/asignaciones', [...$data, 'ClienteId' => [1], 'ClaveOrigenId' => 2])->assertSessionHasErrors('ClienteId');
        $this->post('/asignaciones', $data)->assertSessionHasErrors('Clave');
        $this->assertDatabaseCount('AplicativoCliente', 2);
    }

    public function test_assignment_is_rolled_back_when_automatic_module_access_fails(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
        ]);
        DB::table('Modulo')->insert(['ModuloId' => 'ONLY', 'AplicativoId' => 'APP2', 'Nombre' => 'Activo', 'Estado' => 'A']);
        DB::unprepared("CREATE TRIGGER reject_module_access BEFORE INSERT ON ModuloAcceso BEGIN SELECT RAISE(FAIL, 'Error de prueba'); END");

        $this->post('/asignaciones', [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => ['APP1', 'APP2'], 'Estado' => 'A'])
            ->assertSessionHasErrors('asignacion');
        $this->assertDatabaseCount('AplicativoCliente', 0);
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }

    public function test_assignment_requires_connection_and_license_fields_but_not_optional_integrations(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A']);
        $required = ['Proveedor', 'Usuario', 'Clave', 'BaseDatos', 'DriverDB', 'HostDB', 'NumUsuLic'];

        $this->post('/asignaciones', ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A'])
            ->assertSessionHasErrors($required)->assertSessionDoesntHaveErrors(['ClaveAPI', 'IcodeWubook']);
        $this->assertDatabaseCount('AplicativoCliente', 0);

        $this->post('/asignaciones', [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A'])
            ->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Proveedor' => 'Prosof', 'ClaveAPI' => null, 'IcodeWubook' => null]);

        $this->patch('/asignaciones/1', ['Estado' => 'I'])->assertSessionHasErrors(['Proveedor', 'Usuario', 'BaseDatos', 'DriverDB', 'HostDB', 'NumUsuLic'])
            ->assertSessionDoesntHaveErrors('Clave');
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'A']);
    }

    public function test_editing_an_assignment_without_a_stored_password_requires_one(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A']);
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'Clave' => null]);

        $this->get('/asignaciones')->assertOk()->assertInertia(fn ($page) => $page->where('assignments.data.0.TieneClave', 0));
        $this->patch('/asignaciones/1', [...$this->connectionData(), 'Estado' => 'I', 'Clave' => ''])
            ->assertSessionHasErrors('Clave');
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'A', 'Clave' => null]);
        $this->patch('/asignaciones/1', [...$this->connectionData(), 'Estado' => 'I'])
            ->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'I', 'Clave' => 'secreto-prueba']);
    }

    public function test_assignment_filters_and_module_counts_match_the_selected_client(): void
    {
        $this->login();
        DB::table('Cliente')->insert([
            ['Nit' => 'ABC%12', 'Nombre' => 'Cliente Uno', 'Estado' => 'A'],
            ['Nit' => 'ABCX12', 'Nombre' => 'Cliente Dos', 'Estado' => 'A'],
        ]);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'I'],
        ]);
        DB::table('Modulo')->insert([
            ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Activo', 'Estado' => 'A'],
            ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP1', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
            ['ModuloId' => 'MOD3', 'AplicativoId' => 'APP2', 'Nombre' => 'Otro', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert([
            ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A'],
            ['ClienteId' => 1, 'AplicativoId' => 'APP2', 'Estado' => 'I'],
            ['ClienteId' => 2, 'AplicativoId' => 'APP1', 'Estado' => 'A'],
        ]);
        DB::table('ModuloAcceso')->insert([
            ['AplicativoClienteId' => 1, 'ModuloId' => 'MOD2'],
            ['AplicativoClienteId' => 3, 'ModuloId' => 'MOD1'],
        ]);

        $this->get('/asignaciones?q=%25&aplicativo=APP1&estado=A')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.total', 1)->where('assignments.data.0.ClienteNit', 'ABC%12')
            ->where('assignments.data.0.ModulosTotal', 2)->where('assignments.data.0.ModulosHabilitados', 1));
        $this->get('/asignaciones?q=Cliente+Dos')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.total', 1)->where('assignments.data.0.ClienteNit', 'ABCX12'));
        $this->get('/asignaciones?cliente=1&aplicativo=APP2&estado=I')->assertOk()->assertInertia(fn ($page) => $page
            ->where('clienteFiltrado.ClienteId', 1)->where('assignments.total', 1)
            ->where('assignments.data.0.ModulosTotal', 1)->where('assignments.data.0.ModulosHabilitados', 0)
            ->where('aplicativosFiltro.0.Estado', 'I'));
        $this->get('/asignaciones?cliente=999')->assertNotFound();
        $this->get('/asignaciones?estado=X')->assertSessionHasErrors('estado');
    }

    public function test_assignment_filters_survive_pagination_and_module_updates(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        for ($i = 1; $i <= 16; $i++) {
            $code = sprintf('APP%02d', $i);
            DB::table('Aplicativo')->insert(['AplicativoId' => $code, 'Nombre' => $code, 'Estado' => 'A']);
            DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => $code, 'Estado' => 'A']);
        }
        DB::table('Modulo')->insert(['ModuloId' => 'MOD1', 'AplicativoId' => 'APP01', 'Nombre' => 'Ventas', 'Estado' => 'A']);

        $this->get('/asignaciones?cliente=1&estado=A')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.total', 16)
            ->where('assignments.next_page_url', fn ($url) => str_contains($url, 'cliente=1') && str_contains($url, 'estado=A') && str_contains($url, 'page=2')));
        $this->get('/asignaciones?cliente=1&estado=A&page=2')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.current_page', 2)->has('assignments.data', 1));
        $this->get('/asignaciones/1/modulos?cliente=1&estado=A')->assertOk()->assertInertia(fn ($page) => $page
            ->where('filters.cliente', '1')->where('filters.estado', 'A')->where('modules.0.ModuloAccesoId', null));
        $this->post('/asignaciones/1/modulos/1?cliente=1&estado=A', ['activo' => true])
            ->assertRedirect('/asignaciones/1/modulos?cliente=1&estado=A');
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 1, 'ModuloId' => 'MOD1']);
        $this->patch('/asignaciones/1?cliente=1&estado=A', [...$this->connectionData(), 'Estado' => 'I'])
            ->assertRedirect('/asignaciones?cliente=1&estado=A');
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'I']);
    }

    public function test_new_assignment_keeps_customer_context_and_inactive_module_cannot_be_enabled(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A']);
        DB::table('Modulo')->insert(['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Ventas', 'Estado' => 'I']);

        $this->post('/asignaciones?cliente=1', [...$this->connectionData(), 'ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A'])
            ->assertRedirect('/asignaciones?cliente=1');
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'AplicativoId' => 'APP1']);
        $this->post('/asignaciones/1/modulos/1?cliente=1', ['activo' => true])
            ->assertSessionHasErrors(['modulo' => 'No se puede activar un módulo inactivo.']);
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }

    public function test_deleting_an_assignment_preserves_filters(): void
    {
        $this->login();
        Schema::create('Usuario', function (Blueprint $table): void {
            $table->increments('UsuarioId');
            $table->integer('AplicativoClienteId')->nullable();
        });
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert(['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A']);
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A']);

        $this->get('/asignaciones?cliente=1')->assertOk()->assertInertia(fn ($page) => $page
            ->where('assignments.data.0.ModulosTotal', 0)->where('assignments.data.0.ModulosHabilitados', 0));
        $this->delete('/asignaciones/1?cliente=1')->assertRedirect('/asignaciones?cliente=1');
        $this->assertDatabaseMissing('AplicativoCliente', ['AplicativoClienteId' => 1]);
    }

    public function test_modal_loads_only_modules_for_the_selected_assignment_and_updates_access(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([
            ['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'],
            ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A'],
        ]);
        DB::table('AplicativoCliente')->insert(['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'Clave' => 'secreto']);
        DB::table('Modulo')->insert([
            ['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Ventas', 'Estado' => 'A'],
            ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP1', 'Nombre' => 'Inactivo', 'Estado' => 'I'],
            ['ModuloId' => 'MOD3', 'AplicativoId' => 'APP2', 'Nombre' => 'Otro', 'Estado' => 'A'],
        ]);

        $this->getJson('/asignaciones/1/modulos')->assertOk()->assertJsonCount(2, 'modules')
            ->assertJsonPath('assignment.AplicativoId', 'APP1')->assertJsonMissingPath('assignment.Clave');
        $this->postJson('/asignaciones/1/modulos/1', ['activo' => true])->assertOk()
            ->assertJsonCount(2, 'modules')->assertJsonPath('modules.1.ModuloId', 'MOD1')
            ->assertJsonPath('modules.1.ModuloAccesoId', 1);
        $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => 1, 'ModuloId' => 'MOD1']);
        $this->postJson('/asignaciones/1/modulos/1', ['activo' => false])->assertOk()
            ->assertJsonPath('modules.1.ModuloAccesoId', null);
        $this->assertDatabaseMissing('ModuloAcceso', ['AplicativoClienteId' => 1, 'ModuloId' => 'MOD1']);
        $this->postJson('/asignaciones/1/modulos/2', ['activo' => true])->assertUnprocessable()
            ->assertJsonValidationErrors('modulo');
        $this->postJson('/asignaciones/1/modulos/3', ['activo' => true])->assertUnprocessable()
            ->assertJsonValidationErrors('modulo');
        $this->getJson('/asignaciones/999/modulos')->assertNotFound();
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }

    public function test_modal_requests_require_authentication(): void
    {
        $this->getJson('/asignaciones/1/modulos')->assertUnauthorized();
        $this->postJson('/asignaciones/1/modulos/1', ['activo' => true])->assertUnauthorized();
    }
}
