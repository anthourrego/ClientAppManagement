<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReporteController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $apps = DB::table('AplicativoCliente as ac')
            ->join('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->select('a.AplicativoId', 'a.Nombre')
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN ac.Estado = 'A' THEN 1 ELSE 0 END) as activos")
            ->groupBy('a.AplicativoId', 'a.Nombre')->orderByDesc('total')->orderBy('a.AplicativoId')->limit(10)->get();

        $clients = DB::table('AplicativoCliente as ac')
            ->join('Cliente as c', 'c.ClienteId', '=', 'ac.ClienteId')
            ->select('c.ClienteId', 'c.Nit', 'c.Nombre')
            ->selectRaw("COUNT(*) as total, SUM(CASE WHEN ac.Estado = 'A' THEN 1 ELSE 0 END) as activos")
            ->groupBy('c.ClienteId', 'c.Nit', 'c.Nombre')->orderByDesc('total')->orderBy('c.ClienteId')->limit(10)->get();

        return Inertia::render('Reportes/Index', [
            'name' => $request->user()->name,
            'aplicativos' => $apps,
            'clientes' => $clients,
        ]);
    }
}
