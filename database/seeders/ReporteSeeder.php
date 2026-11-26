<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReporteSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->command === null) {
            throw new RuntimeException('ReporteSeeder debe ejecutarse desde Artisan.');
        }

        $aplicativos = DB::table('Aplicativo')->select('AplicativoId', 'Nombre', 'Estado')->orderBy('AplicativoId')->get();
        $modulos = DB::table('Modulo')->select('ModuloId', 'AplicativoId', 'Nombre', 'Estado')->orderBy('AplicativoId')->orderBy('ModuloId')->get();
        $usuarios = DB::table('users')->select('username', 'name', 'is_actived')->orderBy('username')->get();

        $this->command->info('Aplicativos');
        $this->command->table(
            ['Código', 'Nombre', 'Estado'],
            $aplicativos->map(fn ($row) => (array) $row)->all(),
        );
        $this->command->line('Total aplicativos: '.$aplicativos->count());

        $this->command->info('Módulos');
        $this->command->table(
            ['Código', 'Aplicativo', 'Nombre', 'Estado'],
            $modulos->map(fn ($row) => (array) $row)->all(),
        );
        $this->command->line('Total módulos: '.$modulos->count());

        $this->command->info('Usuarios del panel');
        $this->command->table(
            ['Usuario', 'Nombre', 'Estado'],
            $usuarios->map(fn ($row) => [$row->username, $row->name, $row->is_actived ? 'A' : 'I'])->all(),
        );
        $this->command->line('Total usuarios: '.$usuarios->count());
    }
}
