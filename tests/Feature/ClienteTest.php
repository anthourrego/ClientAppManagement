<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClienteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username')->unique();
            $table->text('password');
            $table->boolean('is_actived');
            $table->string('name');
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        Schema::create('Cliente', function (Blueprint $table): void {
            $table->increments('ClienteId');
            $table->string('Nit', 15)->nullable()->unique();
            $table->string('Nombre', 100)->nullable();
            $table->char('Estado', 1)->nullable();
            $table->string('Imagen', 190)->nullable();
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

    public function test_clients_require_authentication(): void
    {
        $this->get('/clientes')->assertRedirect('/login');
        $this->post('/clientes', [])->assertRedirect('/login');
        $this->patch('/clientes/1', [])->assertRedirect('/login');
    }

    public function test_create_update_and_change_status_without_changing_nit(): void
    {
        $this->login();
        $this->post('/clientes', ['Nit' => '12345678', 'Nombre' => 'Cliente Uno', 'Estado' => 'A', 'Imagen' => '/imagen.png'])
            ->assertRedirect('/clientes');
        $client = DB::table('Cliente')->where('Nit', '12345678')->first();
        $this->assertNotNull($client);
        $this->patch('/clientes/'.$client->ClienteId, ['Nit' => '99999999', 'Nombre' => 'Cliente Editado', 'Estado' => 'I', 'Imagen' => null])
            ->assertRedirect('/clientes');
        $this->assertDatabaseHas('Cliente', ['ClienteId' => $client->ClienteId, 'Nit' => '12345678', 'Nombre' => 'Cliente Editado', 'Estado' => 'I', 'Imagen' => null]);
    }

    public function test_invalid_data_and_duplicate_nit_are_rejected(): void
    {
        $this->login();
        DB::table('Cliente')->insert(['Nit' => '12345678', 'Nombre' => 'Original', 'Estado' => 'A']);
        $this->post('/clientes', ['Nit' => '12345678', 'Nombre' => 'Otro cliente', 'Estado' => 'A'])
            ->assertSessionHasErrors(['Nit' => 'Este NIT ya está registrado.']);
        $this->post('/clientes', ['Nit' => '12', 'Nombre' => '', 'Estado' => 'X'])->assertSessionHasErrors(['Nit', 'Nombre', 'Estado']);
        $this->patch('/clientes/999', ['Nombre' => 'Cliente', 'Estado' => 'A'])->assertNotFound();
        $this->assertSame(1, DB::table('Cliente')->count());
    }

    public function test_search_treats_wildcards_as_literals_and_paginates(): void
    {
        $this->login();
        for ($i = 1; $i <= 16; $i++) {
            DB::table('Cliente')->insert(['Nit' => sprintf('123%05d', $i), 'Nombre' => 'Cliente '.$i, 'Estado' => 'A']);
        }
        DB::table('Cliente')->insert(['Nit' => 'ABC%12', 'Nombre' => 'Especial', 'Estado' => 'I']);
        $this->get('/clientes')->assertOk()->assertInertia(fn ($page) => $page->component('Clientes/Index')->where('clients.total', 17)->has('clients.data', 15));
        $this->get('/clientes?q=%25')->assertOk()->assertInertia(fn ($page) => $page->where('clients.total', 1)->where('clients.data.0.Nit', 'ABC%12'));
        $this->get('/clientes?page=2')->assertOk()->assertInertia(fn ($page) => $page->has('clients.data', 2));
    }
}
