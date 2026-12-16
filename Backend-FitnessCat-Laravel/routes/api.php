<?php

use App\Http\Controllers\Api\AccesoController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardReporteController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\MembresiaController;
use App\Http\Controllers\Api\OrganizacionController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\PersonalController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\SedeController;
use App\Http\Controllers\Api\SocioController;
use App\Http\Controllers\Api\SuscripcionController;
use App\Http\Controllers\Api\TurnoCajaController;
use App\Http\Controllers\Api\VentaController;
use Illuminate\Support\Facades\Route;

Route::get('/ofertas-comerciales', [SuscripcionController::class, 'ofertas']);

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login');
    Route::post('/register-organizacion', [AuthController::class, 'registerOrganizacion'])
        ->middleware('throttle:auth-register');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);
        Route::put('/perfil', [AuthController::class, 'actualizarPerfil']);
        Route::post('/perfil/cambiar-contrasena', [AuthController::class, 'cambiarContrasena'])
            ->middleware('throttle:auth-password');
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('organizacion')->group(function () {
        Route::get('/organizacion', [OrganizacionController::class, 'show']);
        Route::get('/sedes', [SedeController::class, 'index']);

        // Socios y QR
        Route::get('/socios', [SocioController::class, 'index']);
        Route::post('/socios', [SocioController::class, 'store']);
        Route::get('/socios/{id}', [SocioController::class, 'show']);
        Route::put('/socios/{id}', [SocioController::class, 'update']);
        Route::patch('/socios/{id}/estado', [SocioController::class, 'cambiarEstado']);
        Route::get('/socios/{id}/qr', [SocioController::class, 'qr']);

        // Planes (lectura para operadores)
        Route::get('/planes', [PlanController::class, 'index']);

        // Membresías
        Route::get('/membresias', [MembresiaController::class, 'index']);
        Route::post('/membresias', [MembresiaController::class, 'store']);
        Route::get('/membresias/{id}', [MembresiaController::class, 'show']);
        Route::patch('/membresias/{id}/cancelar', [MembresiaController::class, 'cancelar']);

        // Control de acceso
        Route::get('/accesos', [AccesoController::class, 'index']);
        Route::post('/accesos/registrar', [AccesoController::class, 'registrar']);

        // Catálogo e Inventario
        Route::get('/productos', [ProductoController::class, 'index']);
        Route::get('/inventario/existencias', [InventarioController::class, 'existencias']);
        Route::get('/inventario/movimientos', [InventarioController::class, 'movimientos']);
        Route::post('/inventario/movimientos', [InventarioController::class, 'registrarMovimiento']);

        // Caja, Ventas, Pagos y Devoluciones
        Route::get('/caja/turnos', [TurnoCajaController::class, 'index']);
        Route::post('/caja/turnos/abrir', [TurnoCajaController::class, 'abrir']);
        Route::post('/caja/turnos/{id}/cerrar', [TurnoCajaController::class, 'cerrar']);

        Route::get('/ventas', [VentaController::class, 'index']);
        Route::post('/ventas', [VentaController::class, 'store']);
        Route::get('/ventas/{id}', [VentaController::class, 'show']);
        Route::patch('/ventas/{id}/anular', [VentaController::class, 'anular']);

        Route::get('/pagos', [PagoController::class, 'index']);
        Route::post('/pagos', [PagoController::class, 'store']);
        Route::get('/devoluciones', [PagoController::class, 'devoluciones']);
        Route::post('/devoluciones', [PagoController::class, 'registrarDevolucion']);

        // Dashboard operativo
        Route::get('/dashboard/resumen', [DashboardReporteController::class, 'resumen']);
    });

    // Acciones exclusivas del propietario del gimnasio (identidad, expansión de sedes y suscripción)
    Route::middleware('organizacion:propietario')->group(function () {
        Route::put('/organizacion', [OrganizacionController::class, 'update']);

        Route::post('/sedes', [SedeController::class, 'store']);

        // Suscripción y Licencias SaaS
        Route::get('/suscripcion/contratos', [SuscripcionController::class, 'contratos']);
        Route::post('/suscripcion/contratos', [SuscripcionController::class, 'crearContrato']);
        Route::post('/suscripcion/contratos/{id}/periodos', [SuscripcionController::class, 'registrarPeriodo']);
        Route::post('/suscripcion/contratos/{id}/licencia-local', [SuscripcionController::class, 'emitirLicenciaLocal']);
    });

    // Gestión gerencial (propietario sobre todo el gimnasio; administrador sobre sus sedes y operadores)
    Route::middleware('organizacion:propietario,administrador')->group(function () {
        Route::put('/sedes/{id}', [SedeController::class, 'update']);

        Route::get('/personal', [PersonalController::class, 'index']);
        Route::post('/personal', [PersonalController::class, 'store']);
        Route::put('/personal/{id}', [PersonalController::class, 'update']);
        Route::patch('/personal/{id}/estado', [PersonalController::class, 'cambiarEstado']);

        Route::post('/planes', [PlanController::class, 'store']);
        Route::put('/planes/{id}', [PlanController::class, 'update']);
        Route::patch('/planes/{id}/estado', [PlanController::class, 'cambiarEstado']);

        Route::post('/productos', [ProductoController::class, 'store']);
        Route::put('/productos/{id}', [ProductoController::class, 'update']);
        Route::patch('/productos/{id}/estado', [ProductoController::class, 'cambiarEstado']);
        Route::post('/productos/{id}/lotes', [ProductoController::class, 'crearLote']);

        // Reportes gerenciales
        Route::get('/reportes/ventas', [DashboardReporteController::class, 'reporteVentas']);
    });
});
