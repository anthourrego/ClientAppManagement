<?php

namespace App\Http\Controllers;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioPanelController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = trim($validated['q'] ?? '');

        return Inertia::render('Usuarios/Index', [
            'name' => $request->user()->name,
            'currentId' => $request->user()->id,
            'search' => $search,
            'users' => User::query()->select('id', 'username', 'name', 'email', 'is_actived', 'last_login_at')
                ->when($search !== '', function ($query) use ($search): void {
                    $pattern = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search).'%';
                    $query->where(fn ($query) => $query->whereRaw("username LIKE ? ESCAPE '!'", [$pattern])
                        ->orWhereRaw("name LIKE ? ESCAPE '!'", [$pattern]));
                })
                ->orderBy('username')->paginate(15)->appends(['q' => $search])
                ->through(fn (User $user): array => [
                    'id' => $user->id,
                    'usuario' => $user->username,
                    'name' => $user->name,
                    'email' => $user->email,
                    'estado' => $user->is_actived ? 'A' : 'I',
                    'ultimo_login' => $user->last_login_at,
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'usuario' => ['required', 'string', 'min:3', 'max:15', 'regex:/\A[A-Za-z0-9_.-]+\z/D', Rule::unique('users', 'username')],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'clave' => $this->passwordRules(true),
        ], $this->messages());
        $user = new User;
        $user->username = $data['usuario'];
        $user->name = $data['name'];
        $user->email = $data['email'] ?? null;
        $user->is_actived = $data['estado'] === 'A';
        $user->password = password_hash($data['clave'], PASSWORD_DEFAULT);
        $user->save();

        return redirect()->route('usuarios.index')->with('success', 'Usuario creado correctamente.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
            'estado' => ['required', 'string', Rule::in(['A', 'I'])],
            'clave' => $this->passwordRules(false),
        ], $this->messages());
        DB::transaction(function () use ($id, $data): void {
            $active = User::query()->where('is_actived', true)->lockForUpdate()->get(['id']);
            $user = User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($user->is_actived && $data['estado'] === 'I' && $active->count() <= 1) {
                throw ValidationException::withMessages(['estado' => 'Debe permanecer al menos un usuario activo.']);
            }
            if (array_key_exists('name', $data)) {
                $user->name = $data['name'];
            }
            if (array_key_exists('email', $data)) {
                $user->email = $data['email'];
            }
            $user->is_actived = $data['estado'] === 'A';
            if (isset($data['clave']) && $data['clave'] !== '') {
                $user->password = password_hash($data['clave'], PASSWORD_DEFAULT);
            }
            $user->save();
        });

        return redirect()->route('usuarios.index')->with('success', 'Usuario actualizado correctamente.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        if ((int) $request->user()->id === $id) {
            throw ValidationException::withMessages(['eliminar' => 'No puedes eliminar tu propio usuario.']);
        }
        DB::transaction(function () use ($id): void {
            $active = User::query()->where('is_actived', true)->lockForUpdate()->get(['id']);
            $user = User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($user->is_actived && $active->count() <= 1) {
                throw ValidationException::withMessages(['eliminar' => 'Debe permanecer al menos un usuario activo.']);
            }
            $user->delete();
        });

        return redirect()->route('usuarios.index')->with('success', 'Usuario eliminado correctamente.');
    }

    private function passwordRules(bool $required): array
    {
        return [
            $required ? 'required' : 'nullable',
            'string',
            'min:12',
            'confirmed',
            function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && strlen($value) > 72) {
                    $fail('La contraseña no puede superar 72 bytes.');
                }
            },
        ];
    }

    private function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'usuario.regex' => 'El usuario solo admite letras ASCII, números, punto, guion y guion bajo.',
            'usuario.unique' => 'El usuario ya existe.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'in' => 'El estado no es válido.',
            'confirmed' => 'La confirmación de contraseña no coincide.',
        ];
    }
}
