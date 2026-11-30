<?php

namespace App\Http\Controllers;

use App\Support\RelatedRecords;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AsignacionController extends Controller
{
    private const HAS_PASSWORD_SQL = "CASE WHEN NULLIF(LTRIM(RTRIM(ac.Clave)), '') IS NOT NULL THEN 1 ELSE 0 END AS TieneClave";

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $cliente = isset($filters['cliente'])
            ? DB::table('Cliente')->select('ClienteId', 'Nombre', 'Nit', 'Estado')->where('ClienteId', $filters['cliente'])->first()
            : null;
        abort_if(isset($filters['cliente']) && ! $cliente, 404);
        $assignments = DB::table('AplicativoCliente as ac')
            ->join('Cliente as c', 'c.ClienteId', '=', 'ac.ClienteId')
            ->join('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->select('ac.AplicativoClienteId', 'ac.ClienteId', 'ac.AplicativoId', 'ac.Proveedor', 'ac.Usuario', 'ac.BaseDatos', 'ac.DriverDB', 'ac.HostDB', 'ac.Estado', 'ac.NumUsuLic', 'ac.IcodeWubook', 'c.Nombre as ClienteNombre', 'c.Nit as ClienteNit', 'a.Nombre as AplicativoNombre')
            ->selectRaw(self::HAS_PASSWORD_SQL)
            ->selectSub(DB::table('Modulo as m')->selectRaw('count(*)')->whereColumn('m.AplicativoId', 'ac.AplicativoId'), 'ModulosTotal')
            ->selectSub(DB::table('ModuloAcceso as ma')->join('Modulo as m', 'm.ModuloId', '=', 'ma.ModuloId')
                ->selectRaw('count(*)')->whereColumn('ma.AplicativoClienteId', 'ac.AplicativoClienteId')
                ->whereColumn('m.AplicativoId', 'ac.AplicativoId'), 'ModulosHabilitados')
            ->when(isset($filters['cliente']), fn ($query) => $query->where('ac.ClienteId', $filters['cliente']))
            ->when(isset($filters['aplicativo']), fn ($query) => $query->where('ac.AplicativoId', $filters['aplicativo']))
            ->when(isset($filters['estado']), fn ($query) => $query->where('ac.Estado', $filters['estado']))
            ->when(isset($filters['q']), function ($query) use ($filters): void {
                $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $filters['q']).'%';
                $query->where(fn ($query) => $query->whereRaw("c.Nombre LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("c.Nit LIKE ? ESCAPE '!'", [$pattern]));
            })
            ->orderBy('c.Nombre')->orderBy('a.Nombre')->orderBy('ac.AplicativoClienteId')->paginate(15)->appends($filters);

        return Inertia::render('Asignaciones/Index', [
            'name' => $request->user()->name,
            'assignments' => $assignments,
            'filters' => $filters,
            'clienteFiltrado' => $cliente,
            'clientes' => DB::table('Cliente')->where('Estado', 'A')->select('ClienteId', 'Nit', 'Nombre')->orderBy('Nombre')->get(),
            'aplicativos' => DB::table('Aplicativo')->where('Estado', 'A')->select('AplicativoId', 'Nombre')->orderBy('Nombre')->get(),
            'aplicativosFiltro' => DB::table('Aplicativo')->select('AplicativoId', 'Nombre', 'Estado')->orderBy('Nombre')->get(),
        ]);
    }

    public function latestConnection(int $id): JsonResponse
    {
        abort_unless(DB::table('Cliente')->where('ClienteId', $id)->where('Estado', 'A')->exists(), 404);
        $connection = DB::table('AplicativoCliente as ac')
            ->leftJoin('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->where('ac.ClienteId', $id)
            ->orderByDesc('ac.AplicativoClienteId')
            ->select('ac.AplicativoClienteId', 'ac.Proveedor', 'ac.Usuario', 'ac.BaseDatos', 'ac.DriverDB', 'ac.HostDB', 'a.Nombre as AplicativoNombre', 'ac.AplicativoId')
            ->selectRaw(self::HAS_PASSWORD_SQL)
            ->first();

        return response()->json(['connection' => $connection])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $filters = $this->filters($request);
        if (is_string($request->input('AplicativoId'))) {
            $request->merge(['AplicativoId' => [$request->input('AplicativoId')]]);
        }
        $rules = $this->rules($request->filled('ClaveOrigenId'));
        $rules['ClienteId'] = ['required', 'integer', Rule::exists('Cliente', 'ClienteId')->where('Estado', 'A')];
        $rules['ClaveOrigenId'] = ['nullable', 'integer', Rule::exists('AplicativoCliente', 'AplicativoClienteId')->where('ClienteId', $request->integer('ClienteId', strict: true))];
        $rules['AplicativoId'] = ['required', 'array', 'min:1'];
        $rules['AplicativoId.*'] = [
            'required', 'string', 'max:15', 'distinct:ignore_case',
            Rule::exists('Aplicativo', 'AplicativoId')->where('Estado', 'A'),
        ];
        $data = $request->validate($rules, [
            ...$this->messages(),
            'AplicativoId.required' => 'Selecciona al menos un aplicativo.',
            'AplicativoId.array' => 'La selección de aplicativos no es válida.',
            'AplicativoId.min' => 'Selecciona al menos un aplicativo.',
            'AplicativoId.*.distinct' => 'No puedes seleccionar un aplicativo más de una vez.',
            'AplicativoId.*.exists' => 'Uno de los aplicativos seleccionados no existe o está inactivo.',
            'ClaveOrigenId.exists' => 'La contraseña anterior ya no está disponible. Ingresa una nueva contraseña.',
        ]);
        $applications = $data['AplicativoId'];
        $existing = DB::table('AplicativoCliente')
            ->leftJoin('Aplicativo', 'Aplicativo.AplicativoId', '=', 'AplicativoCliente.AplicativoId')
            ->where('AplicativoCliente.ClienteId', $data['ClienteId'])
            ->whereIn('AplicativoCliente.AplicativoId', $applications)
            ->orderBy('AplicativoCliente.AplicativoId')
            ->get(['AplicativoCliente.AplicativoId', 'Aplicativo.Nombre'])
            ->map(fn ($application) => filled($application->Nombre) ? $application->Nombre : $application->AplicativoId);
        if ($existing->isNotEmpty()) {
            throw ValidationException::withMessages(['AplicativoId' => 'Ya están asignados a este cliente: '.$existing->join(', ').'.']);
        }
        $passwordSourceId = $data['ClaveOrigenId'] ?? null;
        unset($data['AplicativoId'], $data['ClaveOrigenId']);
        $data = $this->prepareSecrets($data);
        $data['FechaRegistro'] = DB::raw('CURRENT_TIMESTAMP');
        sort($applications, SORT_STRING);
        $this->save(fn () => DB::transaction(function () use ($data, $applications, $passwordSourceId): void {
            if (! isset($data['Clave']) && $passwordSourceId !== null) {
                $source = DB::table('AplicativoCliente')->where('AplicativoClienteId', $passwordSourceId)
                    ->where('ClienteId', $data['ClienteId'])->lockForUpdate()->first(['Clave']);
                if (! $source || blank($source->Clave)) {
                    throw ValidationException::withMessages(['Clave' => 'La contraseña anterior ya no está disponible. Ingresa una nueva contraseña.']);
                }
                $data['Clave'] = $source->Clave;
            }
            foreach ($applications as $application) {
                $modules = DB::table('Modulo')->where('AplicativoId', $application)
                    ->limit(2)->lockForUpdate()->get(['ModuloId', 'Estado']);
                $assignmentId = DB::table('AplicativoCliente')->insertGetId([...$data, 'AplicativoId' => $application], 'AplicativoClienteId');

                if ($modules->count() === 1 && $modules[0]->Estado === 'A') {
                    DB::table('ModuloAcceso')->insert([
                        'AplicativoClienteId' => $assignmentId,
                        'ModuloId' => $modules[0]->ModuloId,
                    ]);
                }
            }
        }));

        return redirect()->route('asignaciones.index', $filters)->with('success', count($applications) === 1 ? 'Aplicativo asignado correctamente.' : 'Aplicativos asignados correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $filters = $this->filters($request);
        $assignment = DB::table('AplicativoCliente as ac')->where('ac.AplicativoClienteId', $id)->selectRaw(self::HAS_PASSWORD_SQL)->first();
        abort_unless($assignment, 404);
        $data = $this->prepareSecrets($request->validate($this->rules((bool) $assignment->TieneClave), $this->messages()));
        abort_if($this->save(fn () => DB::table('AplicativoCliente')->where('AplicativoClienteId', $id)->update($data)) === 0, 404);

        return redirect()->route('asignaciones.index', $filters)->with('success', 'Asignación actualizada correctamente.');
    }

    public function modules(Request $request, int $id): Response|JsonResponse
    {
        $filters = $this->filters($request);
        $assignment = DB::table('AplicativoCliente as ac')
            ->join('Cliente as c', 'c.ClienteId', '=', 'ac.ClienteId')
            ->join('Aplicativo as a', 'a.AplicativoId', '=', 'ac.AplicativoId')
            ->where('ac.AplicativoClienteId', $id)
            ->select('ac.AplicativoClienteId', 'ac.AplicativoId', 'c.Nombre as ClienteNombre', 'a.Nombre as AplicativoNombre')
            ->first();
        abort_unless($assignment, 404);
        $modules = $this->assignmentModules($id, $assignment->AplicativoId);

        if ($request->expectsJson()) {
            return response()->json(['assignment' => $assignment, 'modules' => $modules]);
        }

        return Inertia::render('Asignaciones/Modulos', [
            'name' => $request->user()->name,
            'assignment' => $assignment,
            'modules' => $modules,
            'filters' => $filters,
        ]);
    }

    private function assignmentModules(int $id, string $applicationId): Collection
    {
        return DB::table('Modulo as m')
            ->leftJoin('ModuloAcceso as ma', function ($join) use ($id): void {
                $join->on('ma.ModuloId', '=', 'm.ModuloId')->where('ma.AplicativoClienteId', '=', $id);
            })
            ->where('m.AplicativoId', $applicationId)
            ->select('m.Id', 'm.ModuloId', 'm.Nombre', 'm.Estado', 'ma.ModuloAccesoId')
            ->orderBy('m.Nombre')->orderBy('m.Id')->get();

    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $filters = $this->filters($request);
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

        return redirect()->route('asignaciones.index', $filters)->with('success', 'Asignación eliminada correctamente.');
    }

    public function updateModule(Request $request, int $id, int $moduleId): RedirectResponse|JsonResponse
    {
        $filters = $this->filters($request);
        $data = $request->validate(['activo' => ['required', 'boolean']]);
        $applicationId = DB::transaction(function () use ($id, $moduleId, $data): string {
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

            return $assignment->AplicativoId;
        });

        if ($request->expectsJson()) {
            return response()->json(['modules' => $this->assignmentModules($id, $applicationId)]);
        }

        return redirect()->route('asignaciones.modulos', ['id' => $id, ...$filters])->with('success', 'Acceso actualizado correctamente.');
    }

    private function filters(Request $request): array
    {
        $filters = Validator::make($request->query(), [
            'q' => ['nullable', 'string', 'max:100'],
            'cliente' => ['nullable', 'integer', 'min:1'],
            'aplicativo' => ['nullable', 'string', 'max:15'],
            'estado' => ['nullable', Rule::in(['A', 'I'])],
        ])->validate();

        if (isset($filters['q'])) {
            $filters['q'] = trim($filters['q']);
        }

        return array_filter($filters, fn ($value) => $value !== null && $value !== '');
    }

    private function rules(bool $hasPassword = false): array
    {
        return [
            'Proveedor' => ['required', 'string', 'max:80'],
            'Usuario' => ['required', 'string', 'max:50'],
            'Clave' => [$hasPassword ? 'nullable' : 'required', 'string', 'max:50'],
            'BaseDatos' => ['required', 'string', 'max:80'],
            'DriverDB' => ['required', 'string', 'max:30'],
            'HostDB' => ['required', 'string', 'max:30'],
            'Estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'NumUsuLic' => ['required', 'integer', 'min:1', 'max:2147483647'],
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
