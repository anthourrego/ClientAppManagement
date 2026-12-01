<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AplicativoSeeder extends Seeder
{
    public function run(): void
    {
        $aplicativos = [
            ['CLUB_APP', 'Club APP'],
            ['DESPACHO_FIVE', 'Despacho Five'],
            ['FIDE_WEB', 'Fidelización Web'],
            ['FUERZAVENTAS', 'Fuerza de Ventas'],
            ['GESTION_EMP', 'Gestión Empresarial'],
            ['HOTEL_FIVE', 'Hotel Five'],
            ['INVE_WEB', 'Inventarios Web'],
            ['PEDIDOS_WEB', 'Pedidos Web'],
            ['RESIDENTE', 'Cocora Residente'],
            ['SGAV', 'Sistema de Gestión Alojamiento Vehicular'],
            ['WOMS', 'Work Order Management Software'],
            ['CLUBAPP', 'Club Web App'],
            ['WebClub', 'Cocora A&B'],
            ['FLOWTRACK', 'Seguimiento del flujo de producción'],
            ['TemparioAPP', 'Tempario App'],
            ['CELUWEB', 'CELUWEB'],
            ['PRODUCTSCANNER', 'Scanner de Productos'],
            ['REGENCORD', 'REGENCORD'],
        ];

        DB::transaction(function () use ($aplicativos): void {
            foreach ($aplicativos as [$id, $nombre]) {
                if (! DB::table('Aplicativo')->where('AplicativoId', $id)->exists()) {
                    DB::table('Aplicativo')->insert(['AplicativoId' => $id, 'Nombre' => $nombre, 'Estado' => 'A']);
                }
            }
        });
    }
}
