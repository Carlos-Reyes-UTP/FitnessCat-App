<?php

namespace App\Providers;

use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Ventas\Services\BitacoraService;
use App\Support\Menu;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Directivas Blade (@permiso, @funcion) y datos compartidos del layout.
     * Solo afectan la experiencia de usuario; la seguridad real vive en los middleware de ruta.
     */
    private function registrarVistas(): void
    {
        Blade::if('permiso', static function (string ...$codigos): bool {
            $personal = request()->attributes->get('personal_actual');

            return $personal !== null && $personal->tieneAlgunPermiso($codigos);
        });

        Blade::if('funcion', static function (string $funcion): bool {
            $organizacionId = request()->attributes->get('organizacion_actual_id');

            return $organizacionId !== null
                && app(PlanComercialService::class)->tieneFuncion((int) $organizacionId, $funcion);
        });

        View::composer(['partials.sidebar', 'partials.paleta-busqueda'], static function ($view): void {
            $menu = app(Menu::class);
            $personal = request()->attributes->get('personal_actual');
            $organizacionId = request()->attributes->get('organizacion_actual_id');

            $view->with('menu', $menu->construir());
            $view->with('destinos', $menu->destinos());
            $view->with('puedeBuscarSocios', $personal !== null
                && $personal->tieneAlgunPermiso(['socios.registrar', 'socios.asignados'])
                && $organizacionId !== null
                && app(PlanComercialService::class)->tieneFuncion((int) $organizacionId, 'socios'));
        });
    }

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una sola instancia por request: el menú y el buscador comparten el filtrado.
        $this->app->singleton(Menu::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('administrar-plataforma', static fn ($usuario): bool => config('fitnesscat.modalidad') === 'nube'
            && in_array((int) $usuario->id, config('fitnesscat.administradores', []), true)
        );
        BitacoraService::escuchar();
        $this->registrarVistas();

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
