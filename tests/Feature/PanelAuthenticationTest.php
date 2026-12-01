<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class PanelAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:MDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDAwMDA=']);
        $this->withoutVite();
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username', 15)->unique();
            $table->text('password');
            $table->boolean('is_actived');
            $table->string('name');
            $table->string('email')->nullable();
            $table->dateTime('last_login_at')->nullable();
            $table->timestamps();
        });
        foreach (['Cliente', 'Aplicativo', 'Modulo', 'AplicativoCliente'] as $table) {
            Schema::create($table, fn (Blueprint $blueprint) => $blueprint->increments('id'));
        }
    }

    private function user(bool $isActived = true): User
    {
        $user = new User;
        $user->username = 'admin';
        $user->password = password_hash('clave de prueba', PASSWORD_DEFAULT);
        $user->is_actived = $isActived;
        $user->name = 'Administrador';
        $user->save();

        return $user;
    }

    public function test_guests_cannot_access_dashboard(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_user_search_matches_name_or_username_and_treats_wildcards_as_text(): void
    {
        $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba'])->assertRedirect('/');
        User::factory()->create(['username' => 'operador', 'name' => 'Marina López', 'is_actived' => true]);
        User::factory()->create(['username' => 'otro', 'name' => 'Otro usuario', 'is_actived' => true]);

        $this->get('/usuarios?q=operador')->assertOk()->assertInertia(fn ($page) => $page
            ->where('search', 'operador')->where('users.total', 1)->where('users.data.0.name', 'Marina López'));
        $this->get('/usuarios?q=Marina')->assertOk()->assertInertia(fn ($page) => $page
            ->where('users.total', 1)->where('users.data.0.usuario', 'operador'));
        $this->get('/usuarios?q=%25')->assertOk()->assertInertia(fn ($page) => $page->where('users.total', 0));
    }

    public function test_legacy_password_login_dashboard_and_logout(): void
    {
        $user = $this->user();
        DB::table('Cliente')->insert(['id' => 1]);
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba'])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->component('Dashboard')->where('counts.clientes', 1));
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/')->assertRedirect('/login');
    }

    public function test_wrong_password_and_inactive_user_are_rejected(): void
    {
        $this->user(false);
        $this->from('/login')->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba'])
            ->assertSessionHasErrors('usuario');
        DB::table('users')->update(['is_actived' => true]);
        $this->from('/login')->post('/login', ['usuario' => 'admin', 'clave' => 'incorrecta'])
            ->assertSessionHasErrors('usuario');
        $this->assertGuest();
    }

    public function test_disabling_user_or_changing_password_invalidates_session(): void
    {
        $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);
        DB::table('users')->update(['is_actived' => false]);
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();

        DB::table('users')->update(['is_actived' => true]);
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);
        DB::table('users')->update(['password' => password_hash('otra contraseña', PASSWORD_DEFAULT)]);
        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_new_administrator_can_log_in(): void
    {
        $this->artisan('panel:create-user')
            ->expectsQuestion('Usuario', 'nuevo')
            ->expectsQuestion('Nombre', 'Nueva Persona')
            ->expectsQuestion('Contraseña (mínimo 12 caracteres)', 'clave larga segura')
            ->expectsQuestion('Confirmar contraseña', 'clave larga segura')
            ->assertSuccessful();

        $this->post('/login', ['usuario' => 'nuevo', 'clave' => 'clave larga segura'])->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_existing_segur_accounts_are_copied_and_can_log_in_without_changing_their_password(): void
    {
        Schema::drop('users');
        $usersMigration = require database_path('migrations/2026_11_26_194130_create_users_and_password_reset_tokens_tables.php');
        $usersMigration->up();
        Schema::create('Segur', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('usuario', 15)->unique();
            $table->text('clave');
            $table->char('estado', 1);
            $table->string('name');
            $table->dateTime('ultimo_login')->nullable();
            $table->timestamps();
        });
        $hash = password_hash('clave de prueba', PASSWORD_DEFAULT);
        $records = [
            ['id' => 42, 'usuario' => 'admin', 'clave' => $hash, 'estado' => 'A', 'name' => 'Administrador', 'ultimo_login' => '2025-01-02 12:00:00', 'created_at' => '2025-01-01 12:00:00', 'updated_at' => '2025-01-02 12:00:00'],
            ['id' => 81, 'usuario' => 'inactivo', 'clave' => $hash, 'estado' => 'I', 'name' => 'Inactivo', 'ultimo_login' => null, 'created_at' => '2025-01-01 12:00:00', 'updated_at' => '2025-01-01 12:00:00'],
        ];
        DB::table('Segur')->insert($records);
        $migration = require database_path('migrations/2026_11_26_194704_migrate_segur_users_to_users_table.php');

        $migration->up();
        $translateMigration = require database_path('migrations/2026_11_26_200531_translate_panel_user_columns.php');
        $translateMigration->up();
        $emailMigration = require database_path('migrations/2026_11_27_150932_add_email_to_users_table.php');
        $emailMigration->up();

        foreach ($records as $record) {
            $this->assertDatabaseHas('Segur', $record);
            $this->assertDatabaseHas('users', [
                'id' => $record['id'],
                'username' => $record['usuario'],
                'password' => $record['clave'],
                'is_actived' => $record['estado'] === 'A',
                'name' => $record['name'],
                'last_login_at' => $record['ultimo_login'],
                'created_at' => $record['created_at'],
                'updated_at' => $record['updated_at'],
            ]);
        }
        $this->post('/login', ['usuario' => 'inactivo', 'clave' => 'clave de prueba'])->assertSessionHasErrors('usuario');
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba'])->assertRedirect('/');
        $this->assertAuthenticatedAs(User::query()->findOrFail(42));
        $this->get('/')->assertOk();
        $this->assertGreaterThan(81, User::factory()->create()->id);
    }

    public function test_segur_migration_rejects_a_populated_destination(): void
    {
        $this->user();
        $migration = require database_path('migrations/2026_11_26_194704_migrate_segur_users_to_users_table.php');

        try {
            $migration->up();
            $this->fail('La migración debió rechazar la tabla users ocupada.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('users debe estar vacía', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['username' => 'admin']);
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['usuario' => 'admin', 'clave' => 'incorrecta']);
        }

        $this->post('/login', ['usuario' => 'admin', 'clave' => 'incorrecta'])->assertStatus(429);
    }

    public function test_panel_user_administration_protects_last_active_user(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);
        $this->get('/usuarios')->assertOk()->assertInertia(fn ($page) => $page->component('Usuarios/Index')->has('users.data', 1)->where('users.data.0.usuario', 'admin')->where('users.data.0.estado', 'A')->missing('users.data.0.password'));
        $this->patch('/usuarios/'.$user->id, ['name' => 'Administrador', 'estado' => 'I'])->assertSessionHasErrors('estado');
        $this->delete('/usuarios/'.$user->id)->assertSessionHasErrors('eliminar');
        $this->post('/usuarios', ['usuario' => 'nuevo', 'name' => 'Otro administrador', 'estado' => 'A', 'clave' => 'contraseña segura', 'clave_confirmation' => 'contraseña segura'])->assertRedirect('/usuarios');
        $this->post('/usuarios', ['usuario' => 'nuevo', 'name' => 'Otro administrador', 'estado' => 'A', 'clave' => 'contraseña segura', 'clave_confirmation' => 'contraseña segura'])->assertSessionHasErrors('usuario');
        $other = User::query()->where('username', 'nuevo')->firstOrFail();
        $this->assertTrue(password_verify('contraseña segura', $other->password));
        $this->patch('/usuarios/'.$other->id, ['name' => 'Otro administrador', 'estado' => 'I'])->assertRedirect('/usuarios');
        $this->assertDatabaseHas('users', ['id' => $other->id, 'is_actived' => false]);
        $this->get('/usuarios')->assertOk()->assertInertia(fn ($page) => $page->where('users.data.1.usuario', 'nuevo')->where('users.data.1.estado', 'I')->missing('users.data.1.password'));
        $this->delete('/usuarios/'.$other->id)->assertRedirect('/usuarios');
        $this->assertDatabaseMissing('users', ['id' => $other->id]);
    }

    public function test_panel_user_password_validation_does_not_flash_secrets(): void
    {
        $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);
        $response = $this->post('/usuarios', ['usuario' => 'nuevo', 'name' => 'Otro usuario', 'estado' => 'A', 'clave' => 'contraseña secreta', 'clave_confirmation' => 'incorrecta']);
        $response->assertSessionHasErrors('clave');
        $response->assertSessionMissing('_old_input.clave');
        $response->assertSessionMissing('_old_input.clave_confirmation');
    }

    public function test_authenticated_user_can_edit_only_their_own_profile(): void
    {
        $user = $this->user();
        $other = User::factory()->create(['username' => 'otro', 'name' => 'Otra persona']);
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('auth.user.username', 'admin')
            ->where('auth.user.name', 'Administrador')
        );
        $this->from('/')->patch('/perfil', [
            'name' => 'Nombre actualizado',
            'id' => $other->id,
            'is_actived' => false,
        ])->assertRedirect('/');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'username' => 'admin', 'name' => 'Nombre actualizado', 'is_actived' => true]);
        $this->assertDatabaseHas('users', ['id' => $other->id, 'username' => 'otro', 'name' => 'Otra persona', 'is_actived' => true]);
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
            ->where('auth.user.username', 'admin')
            ->where('auth.user.name', 'Nombre actualizado')
        );
    }

    public function test_profile_rejects_username_changes(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->from('/')->patch('/perfil', ['username' => 'admin_nuevo', 'name' => 'Nombre actualizado'])
            ->assertSessionHasErrors(['username' => 'El nombre de usuario no se puede modificar.']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'username' => 'admin', 'name' => 'Administrador']);
    }

    public function test_authenticated_user_can_change_password_without_losing_their_session(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->from('/')->put('/perfil/password', [
            'current_password' => 'clave de prueba',
            'clave' => 'una nueva clave segura',
            'clave_confirmation' => 'una nueva clave segura',
        ])->assertRedirect('/');

        $this->assertTrue(password_verify('una nueva clave segura', $user->fresh()->password));
        $this->get('/')->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_authenticated_user_must_provide_their_current_password_and_secrets_are_not_flashed(): void
    {
        $user = $this->user();
        $passwordHash = $user->password;
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->from('/')->put('/perfil/password', [
            'current_password' => 'incorrecta',
            'clave' => 'una nueva clave segura',
            'clave_confirmation' => 'una nueva clave segura',
        ])->assertSessionHasErrors(['current_password' => 'La contraseña actual no es correcta.'])
            ->assertSessionMissing('_old_input.current_password')
            ->assertSessionMissing('_old_input.clave')
            ->assertSessionMissing('_old_input.clave_confirmation');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'password' => $passwordHash]);
    }

    public function test_user_can_update_and_clear_their_profile_email(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->from('/')->patch('/perfil', ['username' => 'admin', 'name' => 'Administrador', 'email' => 'admin@example.com'])->assertRedirect('/');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'admin@example.com']);
        $this->get('/')->assertInertia(fn ($page) => $page->where('auth.user.email', 'admin@example.com'));

        $this->from('/')->patch('/perfil', ['username' => 'admin', 'name' => 'Administrador', 'email' => ''])->assertRedirect('/');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => null]);
    }

    public function test_admin_can_create_update_and_clear_user_email(): void
    {
        $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->post('/usuarios', [
            'usuario' => 'nuevo', 'name' => 'Otro usuario', 'email' => 'nuevo@example.com',
            'estado' => 'A', 'clave' => 'contraseña segura', 'clave_confirmation' => 'contraseña segura',
        ])->assertRedirect('/usuarios');
        $user = User::query()->where('username', 'nuevo')->firstOrFail();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'nuevo@example.com']);
        $this->get('/usuarios')->assertInertia(fn ($page) => $page->where('users.data.1.email', 'nuevo@example.com'));

        $this->patch('/usuarios/'.$user->id, ['estado' => 'A', 'email' => 'cambiado@example.com'])->assertRedirect('/usuarios');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'cambiado@example.com']);
        $this->patch('/usuarios/'.$user->id, ['estado' => 'A', 'email' => ''])->assertRedirect('/usuarios');
        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => null]);
    }

    public function test_profile_and_user_forms_reject_invalid_emails(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->from('/')->patch('/perfil', ['username' => 'admin', 'name' => 'Administrador', 'email' => 'no-valido'])
            ->assertSessionHasErrors(['email' => 'Ingresa un correo electrónico válido.']);
        $this->post('/usuarios', [
            'usuario' => 'nuevo', 'name' => 'Otro usuario', 'email' => 'no-valido',
            'estado' => 'A', 'clave' => 'contraseña segura', 'clave_confirmation' => 'contraseña segura',
        ])->assertSessionHasErrors(['email' => 'Ingresa un correo electrónico válido.']);
        $this->patch('/usuarios/'.$user->id, ['estado' => 'A', 'email' => 'no-valido'])
            ->assertSessionHasErrors(['email' => 'Ingresa un correo electrónico válido.']);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => null]);
        $this->assertDatabaseMissing('users', ['username' => 'nuevo']);
    }

    public function test_user_can_be_deactivated_without_changing_other_details(): void
    {
        $this->user();
        $other = User::factory()->create(['name' => 'Otro administrador']);
        $other->email = 'otro@example.com';
        $other->save();
        $password = $other->password;
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->patch('/usuarios/'.$other->id, ['estado' => 'I'])->assertRedirect('/usuarios');

        $this->assertDatabaseHas('users', ['id' => $other->id, 'name' => 'Otro administrador', 'email' => 'otro@example.com', 'password' => $password, 'is_actived' => false]);
    }

    public function test_quick_deactivation_cannot_disable_the_last_active_user(): void
    {
        $user = $this->user();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->patch('/usuarios/'.$user->id, ['estado' => 'I'])->assertSessionHasErrors('estado');

        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_actived' => true]);
    }

    public function test_quick_deactivation_of_own_user_invalidates_the_session(): void
    {
        $user = $this->user();
        User::factory()->create();
        $this->post('/login', ['usuario' => 'admin', 'clave' => 'clave de prueba']);

        $this->patch('/usuarios/'.$user->id, ['estado' => 'I'])->assertRedirect('/usuarios');
        $this->get('/usuarios')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'is_actived' => false]);
    }
}
