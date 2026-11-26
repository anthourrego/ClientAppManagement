<?php

namespace App\Http\Controllers;

use App\Support\RelatedRecords;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AsignacionController extends Controller
{
    public function index(Request $request): Response
    {
        $assignments = DB::table('AplicativoCliente as ac')
            ->join('Cliente as c', 'c.ClienteId', '=', 'ac.ClienteId')
            ->join('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->select('ac.AplicativoClienteId', 'ac.ClienteId', 'ac.AplicativoId', 'ac.Proveedor', 'ac.Usuario', 'ac.BaseDatos', 'ac.DriverDB', 'ac.HostDB', 'ac.Estado', 'ac.NumUsuLic', 'ac.IcodeWubook', 'c.Nombre as ClienteNombre', 'a.Nombre as AplicativoNombre')
            ->orderBy('c.Nombre')->orderBy('a.Nombre')->orderBy('ac.AplicativoClienteId')->paginate(15);

        return Inertia::render('Asignaciones/Index', [
            'name' => $request->user()->name,
            'assignments' => $assignments,
            'clientes' => DB::table('Cliente')->where('Estado', 'A')->select('ClienteId', 'Nit', 'Nombre')->orderBy('Nombre')->get(),
            'aplicativos' => DB::table('Aplicativo')->where('Estado', 'A')->select('AplicativoId', 'Nombre')->orderBy('Nombre')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rules = $this->rules();
        $rules['ClienteId'] = ['required', 'integer', Rule::exists('Cliente', 'ClienteId')->where('Estado', 'A')];
        $rules['AplicativoId'] = [
            'required', 'string', 'max:15',
            Rule::exists('Aplicativo', 'AplicativoId')->where('Estado', 'A'),
        ];
        $data = $request->validate($rules, $this->messages());
        if (DB::table('AplicativoCliente')->where('ClienteId', $data['ClienteId'])->where('AplicativoId', $data['AplicativoId'])->exists()) {
            throw ValidationException::withMessages(['AplicativoId' => 'El aplicativo ya está asignado a este cliente.']);
        }
        $data = $this->prepareSecrets($data);
        $data['FechaRegistro'] = DB::raw('CURRENT_TIMESTAMP');
        $this->save(fn () => DB::table('AplicativoCliente')->insert($data));

        return redirect()->route('asignaciones.index')->with('success', 'Aplicativo asignado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        abort_unless(DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->exists(), 404);
        $data = $this->prepareSecrets($request->validate($this->rules(), $this->messages()));
        abort_if($this->save(fn () => DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->update($data)) === 0, 404);

        return redirect()->route('asignaciones.index')->with('success', 'Asignación actualizada correctamente.');
    }

    public function modules(Request $request, int $id): Response
    {
        $assignment = DB::table('AplicativoCliente as ac')
            ->join('Cliente as c', 'c.ClienteId', '=', 'ac.ClienteId')
            ->join('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->where('ac.AplicativoClienteId', $id)
            ->select('ac.AplicativoClienteId', 'ac.AplicativoId', 'c.Nombre as ClienteNombre', 'a.Nombre as AplicativoNombre')
            ->first();
        abort_unless($assignment, 404);
        $modules = DB::table('Modulo as m')
            ->leftJoin('ModuloAcceso as ma', function ($join) use ($id): void {
                $join->on('ma.ModuloId', '=', 'm.ModuloId')->where('ma.AplicativoClienteId', '=', $id);
            })
            ->where('m.AplicativoId', $assignment->AplicativoId)
            ->select('m.Id', 'm.ModuloId', 'm.Nombre', 'm.Estado', 'ma.ModuloAccesoId')
            ->orderBy('m.Nombre')->orderBy('m.Id')->get();

        return Inertia::render('Asignaciones/Modulos', [
            'name' => $request->user()->name,
            'assignment' => $assignment,
            'modules' => $modules,
        ]);
    }

    public function destroy(int $id): RedirectResponse
    {
        RelatedRecords::delete(function () use ($id): void {
            DB::transaction(function () use ($id): void {
                $assignment = DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->lockForUpdate()->first();
                abort_unless($assignment, 404);
                $user = DB::table('Usuario')->where('AplicativoClienteId', $id)->lockForUpdate()->select('UsuarioId')->first();
                if ($user) {
                    throw ValidationException::withMessages(['eliminar' => 'No se puede eliminar porque tiene usuarios relacionados.']);
                }
                DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->delete();
            });
        });

        return redirect()->route('asignaciones.index')->with('success', 'Asignación eliminada correctamente.');
    }

    public function updateModule(Request $request, int $id, int $moduleId): RedirectResponse
    {
        $data = $request->validate(['activo' => ['required', 'boolean']]);
        DB::transaction(function () use ($id, $moduleId, $data): void {
            $module = DB::table('Modulo')->where('Id', $moduleId)->lockForUpdate()->first();
            $assignment = DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->first();
            abort_unless($assignment && $module, 404);
            if (! DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->where('AplicativoId', $module->AplicativoId)->exists()) {
                throw ValidationException::withMessages(['modulo' => 'El módulo no pertenece al aplicativo de esta asignación.']);
            }
            if ($data['activo'] && $module->Estado !== 'A') {
                throw ValidationException::withMessages(['modulo' => 'No se puede activar un módulo inactivo.']);
            }
            $access = DB::table('ModuloAcceso')->where('AplicativoClienteId', $id)->where('ModuloId', $module->ModuloId);
            if ($data['activo']) {
                if (! $access->exists()) {
                    DB::table('ModuloAcceso')->insert(['AplicativoClienteId' => $id, 'ModuloId' => $module->ModuloId]);
                }
            } else {
                $access->delete();
            }
        });

        return redirect()->route('asignaciones.modulos', $id)->with('success', 'Acceso actualizado correctamente.');
    }

    private function rules(): array
    {
        return [
            'Proveedor' => ['nullable', 'string', 'max:80'],
            'Usuario' => ['nullable', 'string', 'max:50'],
            'Clave' => ['nullable', 'string', 'max:50'],
            'BaseDatos' => ['nullable', 'string', 'max:80'],
            'DriverDB' => ['nullable', 'string', 'max:30'],
            'HostDB' => ['nullable', 'string', 'max:30'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'NumUsuLic' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'ClaveAPI' => ['nullable', 'string', 'max:200'],
            'IcodeWubook' => ['nullable', 'integer', 'min:-2147483648', 'max:2147483647'],
        ];
    }

    private function prepareSecrets(array $data): array
    {
        if (! isset($data['Clave']) || $data['Clave'] === '') {
            unset($data['Clave']);
        }
        if (! isset($data['ClaveAPI']) || $data['ClaveAPI'] === '') {
            unset($data['ClaveAPI']);
        } else {
            $data['ClaveAPI'] = md5($data['ClaveAPI']);
        }

        return $data;
    }

    private function save(\Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (QueryException $exception) {
            Log::error('No se pudo guardar la asignación.', [
                'sqlstate' => $exception->errorInfo[0] ?? null,
                'driver_code' => $exception->errorInfo[1] ?? null,
            ]);
            throw ValidationException::withMessages(['asignacion' => 'No se pudo guardar la asignación. Verifica los datos o consulta los registros del servidor.']);
        }
    }

    private function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'min' => 'El campo :attribute no cumple el mínimo permitido.',
            'max' => 'El campo :attribute supera el límite permitido.',
            'exists' => 'El elemento seleccionado no existe o está inactivo.',
            'unique' => 'El aplicativo ya está asignado a este cliente.',
            'in' => 'El estado no es válido.',
        ];
    }
}
