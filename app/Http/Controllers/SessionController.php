<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function create()
    {
        return redirect()->route('home', ['login' => 1]);
    }

    public function store(LoginRequest $request)
    {
        $data = $request->validated();
        $key = 'login:'.$data['username'].'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw $this->loginError('Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($key).' segundos.');
        }

        $user = User::where('username', $data['username'])->first();
        $valid = Hash::check($data['password'], $user?->password ?? Hash::make(Str::random(32)));
        if (! $user || ! $valid || ! $user->active) {
            RateLimiter::hit($key, 60);
            throw $this->loginError('Usuario o contraseña incorrectos.');
        }

        RateLimiter::clear($key);
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route($user->canAccessMarketing() ? 'marketing.dashboard' : 'dashboard'));
    }

    private function loginError(string $message): ValidationException
    {
        return ValidationException::withMessages(['username' => $message])
            ->redirectTo(route('home', ['login' => 1]));
    }

    public function destroy(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
