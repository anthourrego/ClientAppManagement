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
