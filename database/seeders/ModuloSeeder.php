<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ModuloSeeder extends Seeder
{
    public function run(): void
    {
        $modulos = [
            ['CLUB_APP', 'CLUB_APP', 'Club APP'],
            ['DESPACHO_FIVE', 'DESPACHO_FIVE', 'Despacho Five'],
            ['FIDE_WEB', 'FIDE_WEB', 'Fidelización Web'],
            ['FUERZAVENTAS', 'FUERZAVENTAS', 'Fuerza de Ventas'],
            ['GASTO', 'GESTION_EMP', 'Gastos'],
            ['GASTOSAPP', 'GESTION_EMP', 'Gastos APP'],
            ['GEST_DOCUMENTAL', 'GESTION_EMP', 'Gestión Documental'],
            ['HOTEL_FIVE', 'HOTEL_FIVE', 'Hotel Five'],
            ['INVE_WEB', 'INVE_WEB', 'Inventarios Web'],
            ['PEDIDOS_WEB', 'PEDIDOS_WEB', 'Pedidos Web'],
            ['RESIDENTE', 'RESIDENTE', 'Módulo Administrativo Cocora Residente'],
            ['RRHH', 'GESTION_EMP', 'Recurso Humano'],
            ['SGAPP', 'SGAV', 'Sistema de Gestión Alojamiento Vehicular APP'],
            ['SGAV', 'SGAV', 'Sistema de Gestión Alojamiento Vehicular'],
            ['SGCALIDAD', 'GESTION_EMP', 'Sistema de Gestión de Calidad'],
            ['SGSST', 'GESTION_EMP', 'Sistema de Gestión de Seguridad y Salud en el Trabajo'],
            ['WOMS', 'WOMS', 'WOMS'],
            ['CLUBAPP', 'CLUBAPP', 'Club'],
            ['WebClub', 'WebClub', 'Cocora A&B'],
            ['AUTOGEST', 'GESTION_EMP', 'Autogestión'],
            ['FLOWTRACK', 'FLOWTRACK', 'FLOWTRACK'],
            ['SARLAFT', 'GESTION_EMP', 'Sistema de Administración del Riesgo de Lavado de Activos y de la Financiación Terrorista'],
            ['TemparioAPP', 'TemparioAPP', 'Tempario App'],
            ['PRODUCTSCANNER', 'PRODUCTSCANNER', 'Escaner de Productos'],
            ['REGENCORD', 'REGENCORD', 'REGENCORD'],
            ['CELUWEB', 'CELUWEB', 'CELUWEB'],
        ];

        DB::transaction(function () use ($modulos): void {
            foreach ($modulos as [$id, $aplicativoId, $nombre]) {
                $existente = DB::table('Modulo')->where('ModuloId', $id);
                if ($existente->exists()) {
                    if (! $existente->where('AplicativoId', $aplicativoId)->exists()) {
                        throw new RuntimeException("El módulo {$id} ya pertenece a otro aplicativo; revise el conflicto antes de ejecutar el seeder.");
                    }

                    continue;
                }

                if (! DB::table('Aplicativo')->where('AplicativoId', $aplicativoId)->exists()) {
                    throw new RuntimeException("El aplicativo {$aplicativoId} no existe; ejecute primero AplicativoSeeder.");
                }

                DB::table('Modulo')->insert([
                    'ModuloId' => $id,
                    'AplicativoId' => $aplicativoId,
                    'Nombre' => $nombre,
                    'Estado' => 'A',
                ]);
            }
        });
    }
}
