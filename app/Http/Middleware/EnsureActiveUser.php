<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user()?->fresh();
        $signature = $request->session()->get('auth_signature');

        if (! $user || ! $user->is_actived || ! is_string($signature) ||
            ! hash_equals($signature, hash_hmac('sha256', $user->password, config('app.key')))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['usuario' => 'La sesión ya no es válida.']);
        }

        Auth::setUser($user);

        return $next($request);
    }
}
