<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use RuntimeException;
use Tests\TestCase;

class LegacyMigrationTest extends TestCase
{
    public function test_laravel_creates_its_standard_migration_repository(): void
    {
        $this->artisan('migrate:install')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('migrations'));
        $this->assertFalse(Schema::hasTable('panel_migrations'));
    }

    public function test_initial_schema_rejects_non_sql_server_connections(): void
    {
        $migration = require database_path('migrations/2026_11_26_000000_create_legacy_schema.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('El esquema inicial requiere SQL Server.');
        $migration->up();
    }

    public function test_initial_schema_cannot_be_rolled_back_automatically(): void
    {
        $migration = require database_path('migrations/2026_11_26_000000_create_legacy_schema.php');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no se revierte automáticamente');
        $migration->down();
    }

    public function test_user_column_migration_rejects_unexpected_legacy_statuses_without_changes(): void
    {
        $usersMigration = require database_path('migrations/2026_11_26_194130_create_users_and_password_reset_tokens_tables.php');
        $usersMigration->up();
        DB::table('users')->insert(['usuario' => 'example', 'clave' => 'hash', 'estado' => 'X', 'name' => 'Example']);
        $migration = require database_path('migrations/2026_11_26_200531_translate_panel_user_columns.php');

        try {
            $migration->up();
            $this->fail('La migración debió rechazar el estado desconocido.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('estados distintos de A e I', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', ['usuario' => 'example', 'clave' => 'hash', 'estado' => 'X']);
        $this->assertFalse(Schema::hasColumn('users', 'is_actived'));
    }

    public function test_email_migration_preserves_existing_users_and_accepts_email_addresses(): void
    {
        $usersMigration = require database_path('migrations/2026_11_26_194130_create_users_and_password_reset_tokens_tables.php');
        $usersMigration->up();
        DB::table('users')->insert([
            ['usuario' => 'primero', 'clave' => 'hash1', 'estado' => 'A', 'name' => 'Primero'],
            ['usuario' => 'segundo', 'clave' => 'hash2', 'estado' => 'A', 'name' => 'Segundo'],
        ]);
        $migration = require database_path('migrations/2026_11_27_150932_add_email_to_users_table.php');

        $migration->up();

        $this->assertDatabaseHas('users', ['usuario' => 'primero', 'clave' => 'hash1', 'email' => null]);
        $this->assertDatabaseHas('users', ['usuario' => 'segundo', 'clave' => 'hash2', 'email' => null]);
        DB::table('users')->where('usuario', 'primero')->update(['email' => 'primero@example.com']);
        $this->assertDatabaseHas('users', ['usuario' => 'primero', 'email' => 'primero@example.com']);
    }

    public function test_standard_tables_support_laravel_database_services_and_panel_authentication(): void
    {
        foreach ([
            '2026_11_26_194130_create_users_and_password_reset_tokens_tables',
            '2026_11_26_194131_create_sessions_table',
            '2026_11_26_194132_create_cache_table',
            '2026_11_26_194133_create_jobs_table',
            '2026_11_26_194134_create_job_batches_table',
            '2026_11_26_194135_create_failed_jobs_table',
            '2026_11_26_200531_translate_panel_user_columns',
        ] as $name) {
            $migration = require database_path("migrations/{$name}.php");
            $migration->up();
        }

        $panelUser = User::factory()->create(['username' => 'example']);
        DB::table('password_reset_tokens')->insert(['email' => 'example@example.com', 'token' => 'token']);
        $this->actingAs($panelUser);
        $session = Session::driver('database');
        $session->start();
        $session->put('example', 'value');
        $session->save();
        Cache::store('database')->put('example', 'value', 60);
        $lock = Cache::store('database')->lock('example-lock', 60);
        $this->assertTrue($lock->get());
        Queue::connection('database')->pushRaw('{"job":"example"}');
        $batch = Bus::batch([])->name('example')->dispatch();
        app('queue.failer')->log('database', 'default', '{"uuid":"example-uuid"}', new RuntimeException('example'));

        $this->assertDatabaseHas('users', ['username' => 'example']);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'example@example.com']);
        $this->assertDatabaseHas('sessions', ['id' => $session->getId(), 'user_id' => $panelUser->id]);
        $this->assertSame('value', Cache::store('database')->get('example'));
        $this->assertDatabaseHas('cache_locks', ['owner' => $lock->owner()]);
        $this->assertDatabaseHas('jobs', ['queue' => 'default']);
        $this->assertDatabaseHas('job_batches', ['id' => $batch->id, 'name' => 'example']);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => 'example-uuid']);
        $this->assertInstanceOf(User::class, auth()->user());
    }
}
