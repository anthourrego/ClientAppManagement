<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ModuloSeeder;
use Database\Seeders\ReporteSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CatalogoSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('Aplicativo', function (Blueprint $table): void {
            $table->increments('Id');
            $table->string('AplicativoId', 15)->unique();
            $table->string('Nombre', 100)->nullable();
            $table->char('Estado')->nullable();
        });
        Schema::create('Modulo', function (Blueprint $table): void {
            $table->increments('Id');
            $table->string('ModuloId', 15)->unique();
            $table->string('AplicativoId', 15);
            $table->string('Nombre', 100)->nullable();
            $table->char('Estado')->nullable();
            $table->foreign('AplicativoId')->references('AplicativoId')->on('Aplicativo');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->increments('id');
            $table->string('username')->unique();
            $table->string('name');
            $table->text('password');
            $table->boolean('is_actived');
        });
    }

    public function test_catalog_seeding_is_repeatable_and_preserves_existing_changes_and_users(): void
    {
        DB::table('users')->insert(['username' => 'operador', 'name' => 'Operador', 'password' => 'hash-prueba', 'is_actived' => true]);
        $this->seed(DatabaseSeeder::class);
        DB::table('Aplicativo')->where('AplicativoId', 'CLUB_APP')->update(['Nombre' => 'Nombre personalizado', 'Estado' => 'I']);
        DB::table('Modulo')->where('ModuloId', 'GASTO')->update(['Nombre' => 'Módulo personalizado', 'Estado' => 'I']);

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('Aplicativo', 18);
        $this->assertDatabaseCount('Modulo', 26);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('Aplicativo', ['AplicativoId' => 'WebClub', 'Nombre' => 'Cocora A&B']);
        $this->assertDatabaseHas('Aplicativo', ['AplicativoId' => 'CELUWEB', 'Nombre' => 'CELUWEB']);
        $this->assertDatabaseHas('Aplicativo', ['AplicativoId' => 'PRODUCTSCANNER', 'Nombre' => 'Scanner de Productos']);
        $this->assertDatabaseHas('Aplicativo', ['AplicativoId' => 'REGENCORD', 'Nombre' => 'REGENCORD']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'WebClub', 'AplicativoId' => 'WebClub', 'Nombre' => 'Cocora A&B']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'CELUWEB', 'AplicativoId' => 'CELUWEB', 'Nombre' => 'CELUWEB']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'PRODUCTSCANNER', 'AplicativoId' => 'PRODUCTSCANNER', 'Nombre' => 'Escaner de Productos']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'REGENCORD', 'AplicativoId' => 'REGENCORD', 'Nombre' => 'REGENCORD']);
        $this->assertDatabaseHas('Aplicativo', ['AplicativoId' => 'CLUB_APP', 'Nombre' => 'Nombre personalizado', 'Estado' => 'I']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'GASTO', 'AplicativoId' => 'GESTION_EMP', 'Nombre' => 'Módulo personalizado', 'Estado' => 'I']);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'SGAPP', 'AplicativoId' => 'SGAV', 'Estado' => 'A']);
        $this->assertDatabaseHas('users', ['username' => 'operador', 'password' => 'hash-prueba']);
    }

    public function test_conflicting_module_parent_aborts_and_rolls_back_both_catalogs(): void
    {
        DB::table('Aplicativo')->insert(['AplicativoId' => 'OTRO', 'Nombre' => 'Otro', 'Estado' => 'A']);
        DB::table('Modulo')->insert(['ModuloId' => 'GASTO', 'AplicativoId' => 'OTRO', 'Nombre' => 'Existente', 'Estado' => 'I']);

        try {
            Artisan::call('db:seed', ['--class' => DatabaseSeeder::class, '--no-interaction' => true]);
            $this->fail('El seeder debió rechazar el conflicto.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('El módulo GASTO ya pertenece a otro aplicativo', $exception->getMessage());
        }

        $this->assertDatabaseCount('Aplicativo', 1);
        $this->assertDatabaseCount('Modulo', 1);
        $this->assertDatabaseHas('Modulo', ['ModuloId' => 'GASTO', 'AplicativoId' => 'OTRO', 'Nombre' => 'Existente']);
    }

    public function test_module_seeder_rejects_missing_parent_without_inserting_modules(): void
    {
        try {
            Artisan::call('db:seed', ['--class' => ModuloSeeder::class, '--no-interaction' => true]);
            $this->fail('El seeder debió rechazar el aplicativo faltante.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('El aplicativo CLUB_APP no existe', $exception->getMessage());
        }

        $this->assertDatabaseCount('Modulo', 0);
    }

    public function test_report_is_read_only_and_does_not_display_passwords(): void
    {
        DB::table('Aplicativo')->insert(['AplicativoId' => 'PRUEBA', 'Nombre' => 'Aplicativo de prueba', 'Estado' => 'A']);
        DB::table('Modulo')->insert(['ModuloId' => 'MODULO', 'AplicativoId' => 'PRUEBA', 'Nombre' => 'Módulo de prueba', 'Estado' => 'A']);
        DB::table('users')->insert(['username' => 'operador', 'name' => 'Operador', 'password' => 'hash-privado-de-prueba', 'is_actived' => true]);

        $this->assertSame(0, Artisan::call('db:seed', ['--class' => ReporteSeeder::class, '--no-interaction' => true]));
        $output = Artisan::output();

        $this->assertStringContainsString('Aplicativo de prueba', $output);
        $this->assertStringContainsString('Módulo de prueba', $output);
        $this->assertStringContainsString('operador', $output);
        $this->assertStringContainsString('Total aplicativos: 1', $output);
        $this->assertStringContainsString('Total módulos: 1', $output);
        $this->assertStringContainsString('Total usuarios: 1', $output);
        $this->assertStringNotContainsString('hash-privado-de-prueba', $output);
        $this->assertDatabaseCount('Aplicativo', 1);
        $this->assertDatabaseCount('Modulo', 1);
        $this->assertDatabaseCount('users', 1);
    }
}
