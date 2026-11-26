<?php

namespace App\Http\Controllers;

use App\Support\RelatedRecords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClienteController extends Controller
{
    private const VALIDATION_MESSAGES = [
        'required' => 'El campo :attribute es obligatorio.',
        'string' => 'El campo :attribute debe ser texto.',
        'min' => 'El campo :attribute debe tener al menos :min caracteres.',
        'max' => 'El campo :attribute no puede superar :max caracteres.',
        'Nit.unique' => 'Este NIT ya está registrado.',
        'in' => 'El campo :attribute no tiene un valor válido.',
    ];

    public function index(Request $request): Response
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');

        $clients = DB::table('Cliente')
            ->select('ClienteId', 'Nit', 'Nombre', 'Estado', 'Imagen')
            ->when($search !== '', function ($query) use ($search): void {
                $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search).'%';
                $query->where(function ($query) use ($pattern): void {
                    $query->whereRaw("Nit LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("Nombre LIKE ? ESCAPE '!'", [$pattern]);
                });
            })
            ->orderBy('Nombre')->orderBy('ClienteId')->paginate(15);

        return Inertia::render('Clientes/Index', [
            'name' => $request->user()->name,
            'clients' => $clients,
            'search' => $search,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'Nit' => ['required', 'string', 'min:5', 'max:15', Rule::unique('Cliente', 'Nit')],
            'Nombre' => ['required', 'string', 'min:3', 'max:100'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'Imagen' => ['nullable', 'string', 'max:190'],
        ], self::VALIDATION_MESSAGES);

        DB::table('Cliente')->insert($data);

        return redirect()->route('clientes.index')->with('success', 'Cliente creado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        abort_unless(DB::table('Cliente')->where('ClienteId', $id)->exists(), 404);
        $data = $request->validate([
            'Nombre' => ['required', 'string', 'min:3', 'max:100'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'Imagen' => ['nullable', 'string', 'max:190'],
        ], self::VALIDATION_MESSAGES);

        abort_if(DB::table('Cliente')->where('ClienteId', $id)->update($data) === 0, 404);

        return redirect()->route('clientes.index')->with('success', 'Cliente actualizado correctamente.');
    }

    public function destroy(int $id): RedirectResponse
    {
        RelatedRecords::delete(function () use ($id): void {
            abort_if(DB::table('Cliente')->where('ClienteId', $id)->delete() === 0, 404);
        });

        return redirect()->route('clientes.index')->with('success', 'Cliente eliminado correctamente.');
    }
}
