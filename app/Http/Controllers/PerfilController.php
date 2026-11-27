<?php

namespace App\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfilController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:15', 'regex:/\A[A-Za-z0-9_.-]+\z/D', Rule::unique('users', 'username')->ignore($user)],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['sometimes', 'nullable', 'string', 'email', 'max:255'],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'max' => 'El campo :attribute no puede superar :max caracteres.',
            'username.regex' => 'El usuario solo admite letras ASCII, números, punto, guion y guion bajo.',
            'username.unique' => 'El usuario ya existe.',
            'email.email' => 'Ingresa un correo electrónico válido.',
        ]);

        $user->username = $data['username'];
        $user->name = $data['name'];
        if (array_key_exists('email', $data)) {
            $user->email = $data['email'];
        }
        $user->save();

        return back()->with('success', 'Perfil actualizado correctamente.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'clave' => [
                'required',
                'string',
                'min:12',
                'confirmed',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('La contraseña no puede superar 72 bytes.');
                    }
                },
            ],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres.',
            'confirmed' => 'La confirmación de contraseña no coincide.',
            'current_password' => 'La contraseña actual no es correcta.',
        ]);

        $user = $request->user();
        $user->password = password_hash($data['clave'], PASSWORD_DEFAULT);
        $user->save();
        $request->session()->put('auth_signature', hash_hmac('sha256', $user->password, config('app.key')));

        return back()->with('success', 'Contraseña actualizada correctamente.');
    }
}
