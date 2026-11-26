<?php

namespace App\Http\Controllers;

use App\Support\RelatedRecords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CatalogoController extends Controller
{
    public function index(Request $request, string $catalogo): Response
    {
        $modulos = $catalogo === 'modulos';
        $query = $modulos
            ? DB::table('Modulo as m')->leftJoin('Aplicativo as a', 'a.AplicativoId', '=', 'm.AplicativoId')
                ->select('m.Id', 'm.ModuloId', 'm.AplicativoId', 'm.Nombre', 'm.Estado', 'a.Nombre as AplicativoNombre', 'a.AplicativoId as SelectedAplicativoId')
                ->orderBy('m.Nombre')->orderBy('m.Id')
            : DB::table('Aplicativo')->select('Id', 'AplicativoId', 'Nombre', 'Estado')->orderBy('Nombre')->orderBy('Id');

        return Inertia::render('Catalogos/Index', [
            'name' => $request->user()->name,
            'catalogo' => $catalogo,
            'items' => $query->paginate(15),
            'aplicativos' => $modulos
                ? DB::table('Aplicativo')->select('AplicativoId', 'Nombre', 'Estado')->orderBy('Nombre')->get()
                : [],
        ]);
    }

    public function store(Request $request, string $catalogo): RedirectResponse
    {
        $modulos = $catalogo === 'modulos';
        $code = $modulos ? 'ModuloId' : 'AplicativoId';
        $table = $modulos ? 'Modulo' : 'Aplicativo';
        $rules = [
            $code => ['required', 'string', 'min:3', 'max:15', Rule::unique($table, $code)],
            'Nombre' => ['required', 'string', 'min:2', 'max:100'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
        ];
        if ($modulos) {
            $rules['AplicativoId'] = ['required', 'string', 'max:15', Rule::exists('Aplicativo', 'AplicativoId')->where('Estado', 'A')];
        }
        $data = $request->validate($rules, $this->messages());
        DB::table($table)->insert($data);

        return redirect()->route($catalogo.'.index')->with('success', 'Registro creado correctamente.');
    }

    public function update(Request $request, int $id, string $catalogo): RedirectResponse
    {
        $modulos = $catalogo === 'modulos';
        $table = $modulos ? 'Modulo' : 'Aplicativo';
        $rules = [
            'Nombre' => ['required', 'string', 'min:2', 'max:100'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
        ];
        if ($modulos) {
            $rules['AplicativoId'] = ['required', 'string', 'max:15', Rule::exists('Aplicativo', 'AplicativoId')];
        }
        $data = $request->validate($rules, $this->messages());

        DB::transaction(function () use ($id, $table, $modulos, $data): void {
            $item = DB::table($table)->where('Id', $id)->lockForUpdate()->first();
            abort_unless($item, 404);
            $sameApplication = $modulos && DB::table('Modulo')->where('Id', $id)->where('AplicativoId', $data['AplicativoId'])->exists();
            if ($modulos && ! $sameApplication) {
                if (! DB::table('Aplicativo')->where('AplicativoId', $data['AplicativoId'])->where('Estado', 'A')->exists()) {
                    throw ValidationException::withMessages(['AplicativoId' => 'El nuevo aplicativo debe estar activo.']);
                }
                if (DB::table('ModuloAcceso')->where('ModuloId', $item->ModuloId)->exists()) {
                    throw ValidationException::withMessages(['AplicativoId' => 'No se puede cambiar el aplicativo mientras el módulo tenga accesos asignados.']);
                }
            }
            DB::table($table)->where('Id', $id)->update($data);
        });

        return redirect()->route($catalogo.'.index')->with('success', 'Registro actualizado correctamente.');
    }

    public function destroy(int $id, string $catalogo): RedirectResponse
    {
        $table = $catalogo === 'modulos' ? 'Modulo' : 'Aplicativo';
        RelatedRecords::delete(function () use ($table, $id): void {
            abort_if(DB::table($table)->where('Id', $id)->delete() === 0, 404);
        });

        return redirect()->route($catalogo.'.index')->with('success', 'Registro eliminado correctamente.');
    }

    private function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'unique' => 'El código ya está registrado.',
            'exists' => 'El aplicativo seleccionado no existe o no está activo.',
            'in' => 'El estado no es válido.',
        ];
    }
}
