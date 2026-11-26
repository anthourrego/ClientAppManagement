<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'usuario' => ['required', 'string', 'max:15'],
            'clave' => ['required', 'string', 'max:1024'],
        ]);

        $user = User::query()->where('username', $credentials['usuario'])->first();
        if (! $user || ! $user->is_actived || ! password_verify($credentials['clave'], $user->password)) {
            throw ValidationException::withMessages(['usuario' => 'Usuario o contraseña incorrectos.']);
        }

        $user->last_login_at = now();
        $user->save();
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_signature', hash_hmac('sha256', $user->password, config('app.key')));

        return redirect()->intended('/');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
