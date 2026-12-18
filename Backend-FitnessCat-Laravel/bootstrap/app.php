<?php

use App\Http\Middleware\CabecerasSeguridad;
use App\Http\Middleware\ContextoOrganizacion;
use App\Http\Middleware\VerificarFuncionPlan;
use App\Http\Middleware\VerificarModalidad;
use App\Http\Middleware\VerificarPermiso;
use App\Http\Middleware\VerificarVersionSesion;
use App\Http\Middleware\VerificarVigenciaLicencia;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(CabecerasSeguridad::class);
        $middleware->web(append: [VerificarVersionSesion::class]);

        $middleware->alias([
            'organizacion' => ContextoOrganizacion::class,
            'permiso' => VerificarPermiso::class,
            'funcion' => VerificarFuncionPlan::class,
            'modalidad' => VerificarModalidad::class,
            'licencia.vigente' => VerificarVigenciaLicencia::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['documento_prueba', 'token', 'contrasena', 'contrasena_confirmation', 'contrasena_actual', 'contrasena_nueva', 'contrasena_nueva_confirmation']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
