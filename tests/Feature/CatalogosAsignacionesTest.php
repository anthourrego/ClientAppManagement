<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    public function test_guest_cannot_manage_catalogs_or_assignments(): void
    {
        foreach (['/aplicativos', '/modulos', '/asignaciones'] as $path) {
            $this->get($path)->assertRedirect('/login');
            $this->post($path, [])->assertRedirect('/login');
        }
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

    public function test_assignment_secrets_are_hidden_preserved_and_module_matches_app(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '123456', 'Nombre' => 'Cliente', 'Estado' => 'A']);
        DB::table('Aplicativo')->insert([['AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'], ['AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A']]);
        DB::table('Modulo')->insert([['ModuloId' => 'MOD1', 'AplicativoId' => 'APP1', 'Nombre' => 'Uno', 'Estado' => 'A'], ['ModuloId' => 'MOD2', 'AplicativoId' => 'APP2', 'Nombre' => 'Dos', 'Estado' => 'A']]);
        $data = ['ClienteId' => 1, 'AplicativoId' => 'APP1', 'Estado' => 'A', 'Clave' => 'secreto-prueba', 'ClaveAPI' => 'api-prueba'];
        $this->post('/asignaciones', $data)->assertRedirect('/asignaciones');
        $this->post('/asignaciones', $data)->assertSessionHasErrors('AplicativoId');
        $this->assertDatabaseHas('AplicativoCliente', ['ClienteId' => 1, 'Clave' => 'secreto-prueba', 'ClaveAPI' => md5('api-prueba')]);
        $this->get('/asignaciones')->assertOk()->assertDontSee('secreto-prueba')->assertDontSee(md5('api-prueba'));
        $this->patch('/asignaciones/1', ['Estado' => 'I', 'Clave' => '', 'ClaveAPI' => ''])->assertRedirect('/asignaciones');
        $this->assertDatabaseHas('AplicativoCliente', ['AplicativoClienteId' => 1, 'Estado' => 'I', 'Clave' => 'secreto-prueba', 'ClaveAPI' => md5('api-prueba')]);
        $this->post('/asignaciones/1/modulos/2', ['activo' => true])->assertSessionHasErrors('modulo');
        $this->assertDatabaseCount('ModuloAcceso', 0);
        $this->post('/asignaciones/1/modulos/1', ['activo' => true])->assertRedirect('/asignaciones/1/modulos');
        $this->get('/reportes')->assertOk()->assertInertia(fn ($page) => $page->component('Reportes/Index')->where('aplicativos.0.total', 1)->where('aplicativos.0.activos', 0)->where('clientes.0.total', 1));
        $this->patch('/modulos/1', ['AplicativoId' => 'APP2', 'Nombre' => 'Uno', 'Estado' => 'A'])->assertSessionHasErrors('AplicativoId');
        $this->post('/asignaciones/1/modulos/1', ['activo' => false])->assertRedirect('/asignaciones/1/modulos');
        $this->assertDatabaseCount('ModuloAcceso', 0);
    }
}
