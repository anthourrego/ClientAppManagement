<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Dashboard', [
            'name' => $request->user()->name,
            'counts' => [
                'clientes' => DB::table('Cliente')->count(),
                'aplicativos' => DB::table('Aplicativo')->count(),
                'modulos' => DB::table('Modulo')->count(),
                'asignaciones' => DB::table('AplicativoCliente')->count(),
            ],
        ]);
    }
}
