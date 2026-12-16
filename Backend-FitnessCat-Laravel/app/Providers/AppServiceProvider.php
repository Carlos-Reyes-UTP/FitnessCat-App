<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Política de contraseñas robustas aplicada de forma uniforme en registros, altas y cambios de clave.
        Password::defaults(static fn (): Password => Password::min(8)
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols());

        // Mitiga ataques de fuerza bruta por cuenta (correo + IP) y password spraying por IP.
        RateLimiter::for('auth-login', function (Request $request): array {
            $correoInput = $request->input('correo');
            $correo = is_string($correoInput) ? strtolower(trim($correoInput)) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by($correo.'|'.$ip),
                Limit::perMinute(20)->by('login-ip|'.$ip),
            ];
        });

        // Limita registro masivo de organizaciones y abuso de CPU en hashing bcrypt.
        RateLimiter::for('auth-register', function (Request $request): Limit {
            return Limit::perMinute(5)->by('register|'.$request->ip());
        });

        // Protege el cambio de contraseña contra intentos repetidos de adivinar la clave actual.
        RateLimiter::for('auth-password', function (Request $request): Limit {
            $key = (string) ($request->user()?->id ?? $request->ip());

            return Limit::perMinute(5)->by('password|'.$key);
        });
    }
}
