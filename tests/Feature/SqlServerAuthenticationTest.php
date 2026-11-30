<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class SqlServerAuthenticationTest extends TestCase
{
    public function test_sql_server_translates_user_columns_and_preserves_account_data(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }
        if (! Schema::hasColumn('users', 'estado')) {
            $this->markTestSkipped('La prueba requiere users con el esquema anterior.');
        }
        if (DB::table('users')->whereIn('id', [-1, 0])->orWhereIn('usuario', ['test_activo', 'test_inactivo'])->exists()) {
            $this->markTestSkipped('Los identificadores o usuarios de prueba ya están ocupados.');
        }

        DB::beginTransaction();
        try {
            DB::unprepared("
                SET IDENTITY_INSERT dbo.users ON;
                INSERT INTO dbo.users (id, usuario, clave, estado, name, ultimo_login)
                VALUES (0, 'test_activo', 'hash-activo', 'A', 'Activo', '20250102 12:00:00'),
                       (-1, 'test_inactivo', 'hash-inactivo', 'I', 'Inactivo', NULL);
                SET IDENTITY_INSERT dbo.users OFF;
            ");
            $migration = require database_path('migrations/2026_11_26_200531_translate_panel_user_columns.php');

            $migration->up();

            $this->assertDatabaseHas('users', ['id' => 0, 'username' => 'test_activo', 'password' => 'hash-activo', 'is_actived' => true]);
            $this->assertDatabaseHas('users', ['id' => -1, 'username' => 'test_inactivo', 'password' => 'hash-inactivo', 'is_actived' => false]);
            $this->assertNotNull(DB::table('users')->where('id', 0)->value('last_login_at'));
        } finally {
            DB::rollBack();
        }
    }

    public function test_sql_server_removes_legacy_function_when_present_or_absent(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }
        DB::beginTransaction();
        try {
            DB::unprepared("IF OBJECT_ID(N'dbo.EdadDecimal', N'FN') IS NOT NULL DROP FUNCTION dbo.EdadDecimal");
            DB::unprepared('CREATE FUNCTION dbo.EdadDecimal() RETURNS int AS BEGIN RETURN 1; END');
            $migration = require database_path('migrations/2026_11_26_195840_remove_edad_decimal_function.php');

            $this->assertNotNull(DB::selectOne("SELECT OBJECT_ID('dbo.EdadDecimal', 'FN') AS id")->id);
            $migration->up();
            $migration->up();

            $this->assertNull(DB::selectOne("SELECT OBJECT_ID('dbo.EdadDecimal', 'FN') AS id")->id);
        } finally {
            DB::rollBack();
        }
    }

    public function test_sql_server_migrates_segur_ids_and_password_hashes(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }
        if (! Schema::hasColumn('users', 'usuario') || DB::table('Segur')->exists() || DB::table('users')->exists()) {
            $this->markTestSkipped('La prueba requiere Segur y users vacías con el esquema anterior.');
        }

        DB::beginTransaction();
        try {
            DB::unprepared("
                SET IDENTITY_INSERT dbo.Segur ON;
                INSERT INTO dbo.Segur (id, usuario, clave, estado, name)
                VALUES (0, 'test_migracion', 'hash-prueba', 'A', 'Prueba');
                SET IDENTITY_INSERT dbo.Segur OFF;
            ");
            $migration = require database_path('migrations/2026_11_26_194704_migrate_segur_users_to_users_table.php');

            $migration->up();

            $this->assertDatabaseHas('users', ['id' => 0, 'usuario' => 'test_migracion', 'clave' => 'hash-prueba', 'estado' => 'A']);
            $this->assertDatabaseHas('Segur', ['id' => 0, 'usuario' => 'test_migracion']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_initial_schema_rejects_an_existing_sql_server_database(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }

        $migration = require database_path('migrations/2026_11_26_000000_create_legacy_schema.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('La migración inicial solo admite una base vacía.');
        $migration->up();
    }

    public function test_sql_server_catalog_seeding_is_repeatable_with_rollback(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }

        DB::beginTransaction();
        try {
            $users = DB::table('users')->count();
            $this->seed(DatabaseSeeder::class);
            $appCount = DB::table('Aplicativo')->count();
            $moduleCount = DB::table('Modulo')->count();
            $this->seed(DatabaseSeeder::class);

            $this->assertSame($appCount, DB::table('Aplicativo')->count());
            $this->assertSame($moduleCount, DB::table('Modulo')->count());
            $this->assertSame($users, DB::table('users')->count());
            $this->assertDatabaseHas('Modulo', ['ModuloId' => 'SGAPP', 'AplicativoId' => 'SGAV']);
            $this->assertDatabaseHas('Modulo', ['ModuloId' => 'SARLAFT', 'AplicativoId' => 'GESTION_EMP']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_sql_server_catalog_and_assignment_workflow_with_rollback(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        DB::beginTransaction();
        try {
            $suffix = bin2hex(random_bytes(5));
            $user = new User;
            $user->username = 't'.$suffix;
            $user->name = 'Usuario de prueba';
            $user->password = password_hash('contraseña temporal', PASSWORD_DEFAULT);
            $user->is_actived = true;
            $user->save();
            $this->post('/login', ['usuario' => $user->username, 'clave' => 'contraseña temporal'])->assertRedirect('/');
            $this->get('/usuarios')->assertOk()->assertInertia(fn ($page) => $page->component('Usuarios/Index'));
            DB::table('Cliente')->insert(['Nit' => 'N'.$suffix, 'Nombre' => 'Cliente prueba', 'Estado' => 'A']);
            $clientId = DB::table('Cliente')->where('Nit', 'N'.$suffix)->value('ClienteId');
            $app = 'A'.$suffix;
            $secondApp = 'B'.$suffix;
            $module = 'M'.$suffix;
            $this->post('/aplicativos', ['AplicativoId' => $app, 'Nombre' => 'Aplicativo prueba', 'Estado' => 'A'])->assertRedirect('/aplicativos');
            $this->post('/aplicativos', ['AplicativoId' => $secondApp, 'Nombre' => 'Segundo aplicativo', 'Estado' => 'A'])->assertRedirect('/aplicativos');
            $this->post('/modulos', ['ModuloId' => $module, 'AplicativoId' => strtolower($app), 'Nombre' => 'Modulo prueba', 'Estado' => 'A'])->assertRedirect('/modulos');
            $connection = ['Proveedor' => 'Prosof', 'Usuario' => 'usuario', 'Clave' => 'ejemplo', 'BaseDatos' => 'base', 'DriverDB' => 'sqlsrv', 'HostDB' => 'servidor', 'NumUsuLic' => 1];
            $this->post('/asignaciones', [...$connection, 'ClienteId' => $clientId, 'AplicativoId' => [$app, $secondApp], 'Estado' => 'A', 'ClaveAPI' => 'ejemplo-api'])->assertRedirect('/asignaciones')->assertSessionHasNoErrors();
            $assignmentId = DB::table('AplicativoCliente')->where('ClienteId', $clientId)->where('AplicativoId', $app)->value('AplicativoClienteId');
            $secondAssignmentId = DB::table('AplicativoCliente')->where('ClienteId', $clientId)->where('AplicativoId', $secondApp)->value('AplicativoClienteId');
            $this->assertDatabaseHas('AplicativoCliente', [...$connection, 'AplicativoClienteId' => $secondAssignmentId, 'ClienteId' => $clientId, 'AplicativoId' => $secondApp, 'ClaveAPI' => md5('ejemplo-api')]);
            $moduleId = DB::table('Modulo')->where('ModuloId', $module)->value('Id');
            $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => $assignmentId, 'ModuloId' => $module]);
            $this->get('/asignaciones/'.$assignmentId.'/modulos')->assertOk()->assertInertia(fn ($page) => $page->has('modules', 1));
            $this->get('/reportes')->assertOk()->assertInertia(fn ($page) => $page->component('Reportes/Index'));
            $this->post('/asignaciones/'.$assignmentId.'/modulos/'.$moduleId, ['activo' => true])->assertRedirect();
            $this->assertDatabaseHas('ModuloAcceso', ['AplicativoClienteId' => $assignmentId, 'ModuloId' => $module]);
            $this->patch('/modulos/'.$moduleId, ['AplicativoId' => $app, 'Nombre' => 'Modulo prueba', 'Estado' => 'A'])->assertRedirect('/modulos');
            $appId = DB::table('Aplicativo')->where('AplicativoId', $app)->value('Id');
            $this->delete('/clientes/'.$clientId)->assertSessionHasErrors('eliminar');
            $this->delete('/aplicativos/'.$appId)->assertSessionHasErrors('eliminar');
            $this->delete('/modulos/'.$moduleId)->assertSessionHasErrors('eliminar');
            $this->delete('/asignaciones/'.$assignmentId)->assertSessionHasErrors('eliminar');
            $this->post('/asignaciones/'.$assignmentId.'/modulos/'.$moduleId, ['activo' => false])->assertRedirect();
            $legacyUserId = DB::table('Usuario')->insertGetId(['CodigoUsuario' => 'TEST', 'Cedula' => 'TEST', 'AplicativoClienteId' => $assignmentId], 'UsuarioId');
            $this->delete('/asignaciones/'.$assignmentId)->assertSessionHasErrors('eliminar');
            $this->patch('/asignaciones/'.$assignmentId, [...$connection, 'Estado' => 'I', 'Clave' => '', 'ClaveAPI' => ''])->assertRedirect();
            $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => $assignmentId, 'Clave' => 'ejemplo', 'ClaveAPI' => md5('ejemplo-api')]);
            DB::table('Usuario')->where('UsuarioId', $legacyUserId)->delete();
            $this->delete('/asignaciones/'.$assignmentId)->assertRedirect('/asignaciones');
            $this->delete('/asignaciones/'.$secondAssignmentId)->assertRedirect('/asignaciones');
            $this->delete('/modulos/'.$moduleId)->assertRedirect('/modulos');
            $this->delete('/aplicativos/'.$appId)->assertRedirect('/aplicativos');
            $secondAppId = DB::table('Aplicativo')->where('AplicativoId', $secondApp)->value('Id');
            $this->delete('/aplicativos/'.$secondAppId)->assertRedirect('/aplicativos');
            $this->delete('/clientes/'.$clientId)->assertRedirect('/clientes');
        } finally {
            DB::rollBack();
        }
    }

    public function test_sql_server_client_management_with_rollback(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }
        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }

        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        DB::beginTransaction();
        try {
            $user = new User;
            $user->username = 't'.bin2hex(random_bytes(6));
            $user->name = 'Usuario de prueba';
            $user->password = password_hash('contraseña temporal', PASSWORD_DEFAULT);
            $user->is_actived = true;
            $user->save();
            $this->post('/login', ['usuario' => $user->username, 'clave' => 'contraseña temporal'])->assertRedirect('/');
            $nit = 'T%'.bin2hex(random_bytes(6));
            $this->post('/clientes', ['Nit' => $nit, 'Nombre' => 'Cliente de prueba', 'Estado' => 'A'])->assertRedirect('/clientes');
            $client = DB::table('Cliente')->where('Nit', $nit)->first();
            $this->assertNotNull($client);
            $this->get('/clientes?q='.rawurlencode($nit))->assertOk()->assertInertia(fn ($page) => $page->where('clients.total', 1));
            $this->patch('/clientes/'.$client->ClienteId, ['Nombre' => 'Cliente actualizado', 'Estado' => 'I', 'Imagen' => null])->assertRedirect('/clientes');
            $this->patch('/clientes/'.$client->ClienteId, ['Nombre' => 'Cliente actualizado', 'Estado' => 'I', 'Imagen' => null])->assertRedirect('/clientes');
            $this->assertDatabaseHas('Cliente', ['ClienteId' => $client->ClienteId, 'Nit' => $nit, 'Estado' => 'I']);
        } finally {
            DB::rollBack();
        }
    }

    public function test_sql_server_login_and_session_with_rollback(): void
    {
        if (env('PANEL_SQLSERVER_TEST') !== '1') {
            $this->markTestSkipped('Se requiere una base SQL Server de pruebas autorizada.');
        }

        if (DB::connection()->getDriverName() !== 'sqlsrv' || DB::connection()->getDatabaseName() !== 'GESTION_CONF_PROSOF2') {
            $this->fail('Esta prueba solo puede ejecutarse contra GESTION_CONF_PROSOF2.');
        }

        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        DB::beginTransaction();
        try {
            $user = new User;
            $user->username = 't'.bin2hex(random_bytes(6));
            $user->name = 'Usuario de prueba';
            $user->password = password_hash('contraseña temporal', PASSWORD_DEFAULT);
            $user->is_actived = true;
            $user->save();
            $this->post('/login', ['usuario' => $user->username, 'clave' => 'contraseña temporal'])->assertRedirect('/');
            $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Dashboard')->where('name', 'Usuario de prueba'));
            $this->post('/logout')->assertRedirect('/login');
            $this->assertGuest();
        } finally {
            DB::rollBack();
        }
    }
}
