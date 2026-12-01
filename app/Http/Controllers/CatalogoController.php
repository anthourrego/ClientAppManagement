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
        $aplicativo = $modulos ? $this->filteredApplication($request) : null;
        $filter = $this->filterParameters($request, $aplicativo);
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');
        $query = $modulos
            ? DB::table('Modulo as m')->leftJoin('Aplicativo as a', 'a.AplicativoId', '=', 'm.AplicativoId')
                ->select('m.Id', 'm.ModuloId', 'm.AplicativoId', 'm.Nombre', 'm.Estado', 'a.Nombre as AplicativoNombre', 'a.AplicativoId as SelectedAplicativoId')
                ->when($aplicativo, fn ($query) => $query->where('m.AplicativoId', $aplicativo->AplicativoId))
                ->orderBy('m.Nombre')->orderBy('m.Id')
            : DB::table('Aplicativo as a')->select('a.Id', 'a.AplicativoId', 'a.Nombre', 'a.Estado')
                ->selectSub(
                    DB::table('Modulo as m')->selectRaw('count(*)')->whereColumn('m.AplicativoId', 'a.AplicativoId'),
                    'ModulosCount'
                )->orderBy('a.Nombre')->orderBy('a.Id');

        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search).'%';
            $code = $modulos ? 'm.ModuloId' : 'a.AplicativoId';
            $name = $modulos ? 'm.Nombre' : 'a.Nombre';
            $query->where(fn ($query) => $query->whereRaw("$code LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("$name LIKE ? ESCAPE '!'", [$pattern]));
        }

        return Inertia::render('Catalogos/Index', [
            'name' => $request->user()->name,
            'catalogo' => $catalogo,
            'items' => $query->paginate(15)->appends([...$filter, 'q' => $search]),
            'search' => $search,
            'aplicativoFiltrado' => $aplicativo,
            'desdeAplicativos' => isset($filter['origen']),
            'aplicativos' => $modulos
                ? DB::table('Aplicativo')->select('AplicativoId', 'Nombre', 'Estado')->orderBy('Nombre')->get()
                : [],
        ]);
    }

    public function store(Request $request, string $catalogo): RedirectResponse
    {
        $modulos = $catalogo === 'modulos';
        $aplicativo = $modulos ? $this->filteredApplication($request) : null;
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

        return redirect()->route($catalogo.'.index', $this->filterParameters($request, $aplicativo))->with('success', 'Registro creado correctamente.');
    }

    public function update(Request $request, int $id, string $catalogo): RedirectResponse
    {
        $modulos = $catalogo === 'modulos';
        $aplicativo = $modulos ? $this->filteredApplication($request) : null;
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

        return redirect()->route($catalogo.'.index', $this->filterParameters($request, $aplicativo))->with('success', 'Registro actualizado correctamente.');
    }

    public function destroy(Request $request, int $id, string $catalogo): RedirectResponse
    {
        $aplicativo = $catalogo === 'modulos' ? $this->filteredApplication($request) : null;
        $table = $catalogo === 'modulos' ? 'Modulo' : 'Aplicativo';
        RelatedRecords::delete(function () use ($table, $id): void {
            abort_if(DB::table($table)->where('Id', $id)->delete() === 0, 404);
        });

        return redirect()->route($catalogo.'.index', $this->filterParameters($request, $aplicativo))->with('success', 'Registro eliminado correctamente.');
    }

    private function filterParameters(Request $request, ?object $aplicativo): array
    {
        if (! $aplicativo) {
            return [];
        }

        $filter = ['aplicativo' => $aplicativo->AplicativoId];
        if (($request->query()['origen'] ?? null) === 'aplicativos') {
            $filter['origen'] = 'aplicativos';
        }

        return $filter;
    }

    private function filteredApplication(Request $request): ?object
    {
        $parameters = $request->query();
        if (! array_key_exists('aplicativo', $parameters)) {
            return null;
        }

        $code = $parameters['aplicativo'];
        abort_unless(is_string($code) && $code !== '' && mb_strlen($code) <= 15, 404);

        $aplicativo = DB::table('Aplicativo')->select('AplicativoId', 'Nombre', 'Estado')->where('AplicativoId', $code)->first();
        abort_unless($aplicativo, 404);

        return $aplicativo;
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
