<?php

use App\Http\Controllers\Api\AccesoController;
use App\Http\Controllers\Api\AlmacenController;
use App\Http\Controllers\Api\AreaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoriaController;
use App\Http\Controllers\Api\DashboardReporteController;
use App\Http\Controllers\Api\InventarioController;
use App\Http\Controllers\Api\MembresiaController;
use App\Http\Controllers\Api\OrganizacionController;
use App\Http\Controllers\Api\PagoController;
use App\Http\Controllers\Api\PersonalController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ProductoController;
use App\Http\Controllers\Api\PuntoVentaController;
use App\Http\Controllers\Api\RolController;
use App\Http\Controllers\Api\SedeController;
use App\Http\Controllers\Api\SocioController;
use App\Http\Controllers\Api\SuscripcionController;
use App\Http\Controllers\Api\TurnoCajaController;
use App\Http\Controllers\Api\VentaController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\InvitacionController;
use App\Http\Controllers\OperacionesCajaController;
use App\Http\Controllers\PoliticaMembresiasController;
use App\Http\Controllers\PromocionController;
use App\Http\Controllers\RecuperacionController;
use App\Http\Controllers\Web\RegistroOrganizacionWebController;
use Illuminate\Support\Facades\Route;

Route::post('/invitaciones/consultar', [InvitacionController::class, 'consultar'])->middleware('throttle:30,1');
Route::post('/invitaciones/aceptar', [InvitacionController::class, 'aceptar'])->middleware('throttle:invitacion');
Route::post('/invitaciones/rechazar', [InvitacionController::class, 'rechazar'])->middleware('throttle:invitacion');

Route::get('/ofertas-comerciales', [SuscripcionController::class, 'ofertas']);

Route::prefix('auth')->group(function () {
    Route::post('/verificar-propietario', [AuthController::class, 'verificarPropietario'])->middleware('throttle:verificar-propietario');
    Route::post('/reenviar-verificacion', [RegistroOrganizacionWebController::class, 'reenviar'])->middleware('throttle:reenviar-propietario');
    Route::post('/recuperar-contrasena', [RecuperacionController::class, 'solicitar'])->middleware('throttle:recuperacion');
    Route::post('/restablecer-contrasena', [RecuperacionController::class, 'restablecer'])->middleware('throttle:restablecer');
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

Route::middleware(['auth:sanctum', 'organizacion', 'licencia.vigente'])->group(function () {
    Route::middleware('funcion:inventario')->controller(CompraController::class)->group(function () {
        Route::get('/compras', 'index');
        Route::post('/compras', 'store');
        Route::post('/proveedores', 'proveedor');
        Route::put('/proveedores/{id}', 'proveedor')->whereNumber('id');
    });
    Route::controller(AsistenciaController::class)->prefix('asistencia')->group(function () {
        Route::get('/', 'index');
        Route::match(['post', 'delete'], '/terminal', 'terminal');
        Route::post('/horarios', 'horarios');
        Route::get('/plantillas', 'horariosIndex');
        Route::post('/plantillas', 'guardarPlantilla');
        Route::put('/plantillas/{id}', 'guardarPlantilla')->whereNumber('id');
        Route::delete('/plantillas/{id}', 'eliminarPlantilla')->whereNumber('id');
        Route::post('/marcar', 'marcar');
        Route::post('/{id}/justificar', 'justificar')->whereNumber('id');
        Route::delete('/horarios/{id}', 'cancelar')->whereNumber('id');
    });

    // Organización, Sedes, Áreas, Almacenes y Puntos de Venta
    Route::get('/organizacion', [OrganizacionController::class, 'show']);
    Route::put('/organizacion', [OrganizacionController::class, 'update'])
        ->middleware('permiso:roles.gestionar');

    Route::get('/sedes', [SedeController::class, 'index']);
    Route::post('/sedes', [SedeController::class, 'store'])
        ->middleware('permiso:roles.gestionar');
    Route::put('/sedes/{id}', [SedeController::class, 'update'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');

    Route::get('/areas', [AreaController::class, 'index']);
    Route::post('/areas', [AreaController::class, 'store'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::put('/areas/{id}', [AreaController::class, 'update'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');

    Route::get('/almacenes', [AlmacenController::class, 'index'])
        ->middleware('permiso:inventario.ver,inventario.ingresar');
    Route::post('/almacenes', [AlmacenController::class, 'store'])
        ->middleware('permiso:inventario.ingresar');
    Route::put('/almacenes/{id}', [AlmacenController::class, 'update'])
        ->middleware('permiso:inventario.ingresar');

    Route::get('/puntos-venta', [PuntoVentaController::class, 'index']);
    Route::post('/puntos-venta', [PuntoVentaController::class, 'store'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::put('/puntos-venta/{id}', [PuntoVentaController::class, 'update'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::patch('/puntos-venta/{id}/estado', [PuntoVentaController::class, 'cambiarEstado'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::put('/puntos-venta/{id}/productos', [PuntoVentaController::class, 'sincronizarProductos'])
        ->middleware('permiso:precios.cambiar,inventario.ingresar,personal.gestionar');

    // Roles, Permisos y Personal (RBAC v4)
    Route::get('/permisos', [RolController::class, 'permisos']);
    Route::get('/roles', [RolController::class, 'index']);
    Route::post('/roles', [RolController::class, 'store'])
        ->middleware(['permiso:roles.gestionar', 'funcion:permisos_personalizados']);
    Route::put('/roles/{id}', [RolController::class, 'update'])
        ->middleware(['permiso:roles.gestionar', 'funcion:permisos_personalizados']);
    Route::put('/roles/{id}/permisos', [RolController::class, 'sincronizarPermisos'])
        ->middleware(['permiso:roles.gestionar', 'funcion:permisos_personalizados']);
    Route::delete('/roles/{id}', [RolController::class, 'destroy'])
        ->middleware(['permiso:roles.gestionar', 'funcion:permisos_personalizados']);

    Route::prefix('personal/invitaciones')->middleware('permiso:personal.gestionar,roles.gestionar')->group(function () {
        Route::get('/', [InvitacionController::class, 'index']);
        Route::post('/', [InvitacionController::class, 'store'])->middleware('throttle:20,1');
        Route::post('/{id}/reenviar', [InvitacionController::class, 'reenviar'])->whereNumber('id')->middleware('throttle:20,1');
        Route::delete('/{id}', [InvitacionController::class, 'cancelar'])->whereNumber('id');
    });
    Route::get('/personal', [PersonalController::class, 'index'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::post('/personal', [PersonalController::class, 'store'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::put('/personal/{id}', [PersonalController::class, 'update'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');
    Route::patch('/personal/{id}/estado', [PersonalController::class, 'cambiarEstado'])
        ->middleware('permiso:personal.gestionar,roles.gestionar');

    // Socios y QR
    Route::get('/socios', [SocioController::class, 'index'])
        ->middleware(['permiso:socios.registrar,socios.asignados', 'funcion:socios']);
    Route::post('/socios', [SocioController::class, 'store'])
        ->middleware(['permiso:socios.registrar', 'funcion:socios']);
    Route::get('/socios/{id}', [SocioController::class, 'show'])
        ->middleware(['permiso:socios.registrar,socios.asignados', 'funcion:socios']);
    Route::put('/socios/{id}', [SocioController::class, 'update'])
        ->middleware(['permiso:socios.registrar', 'funcion:socios']);
    Route::patch('/socios/{id}/estado', [SocioController::class, 'cambiarEstado'])
        ->middleware(['permiso:socios.registrar', 'funcion:socios']);
    Route::get('/socios/{id}/qr', [SocioController::class, 'qr'])
        ->middleware(['permiso:socios.registrar,socios.asignados', 'funcion:socios']);

    // Planes y Membresías
    Route::middleware(['funcion:membresias', 'permiso:precios.cambiar'])->group(function () {
        Route::get('/membresias/politica', [PoliticaMembresiasController::class, 'show']);
        Route::put('/membresias/politica', [PoliticaMembresiasController::class, 'update']);
    });
    Route::middleware('funcion:membresias')->controller(PromocionController::class)->group(function () {
        Route::get('/promociones', 'index');
        Route::post('/promociones', 'store')->middleware('permiso:precios.cambiar');
        Route::delete('/promociones/{id}', 'retirar')->middleware('permiso:precios.cambiar');
    });
    Route::get('/planes', [PlanController::class, 'index'])
        ->middleware('funcion:membresias');
    Route::post('/planes', [PlanController::class, 'store'])
        ->middleware(['permiso:precios.cambiar', 'funcion:membresias']);
    Route::put('/planes/{id}', [PlanController::class, 'update'])
        ->middleware(['permiso:precios.cambiar', 'funcion:membresias']);
    Route::patch('/planes/{id}/estado', [PlanController::class, 'cambiarEstado'])
        ->middleware(['permiso:precios.cambiar', 'funcion:membresias']);

    Route::get('/membresias', [MembresiaController::class, 'index'])
        ->middleware(['permiso:membresias.renovar,membresias.cobrar,socios.asignados', 'funcion:membresias']);
    Route::post('/membresias', [MembresiaController::class, 'store'])
        ->middleware(['permiso:membresias.renovar', 'funcion:membresias']);
    Route::get('/membresias/{id}', [MembresiaController::class, 'show'])
        ->middleware(['permiso:membresias.renovar,membresias.cobrar,socios.asignados', 'funcion:membresias']);
    Route::patch('/membresias/{id}/cancelar', [MembresiaController::class, 'cancelar'])
        ->middleware(['permiso:membresias.renovar', 'funcion:membresias']);
    Route::post('/membresias/{id}/pausas', [MembresiaController::class, 'pausar'])
        ->middleware(['permiso:membresias.renovar', 'funcion:membresias']);

    // Control de acceso
    Route::get('/accesos', [AccesoController::class, 'index'])
        ->middleware(['permiso:accesos.registrar', 'funcion:acceso']);
    Route::get('/accesos/aforo', [AccesoController::class, 'aforo'])
        ->middleware(['permiso:accesos.registrar', 'funcion:acceso']);
    Route::post('/accesos/registrar', [AccesoController::class, 'registrar'])
        ->middleware(['permiso:accesos.registrar', 'funcion:acceso']);

    // Categorías, Productos e Inventario por Almacén
    Route::get('/categorias', [CategoriaController::class, 'index'])
        ->middleware('funcion:ventas');
    Route::post('/categorias', [CategoriaController::class, 'store'])
        ->middleware(['permiso:precios.cambiar,inventario.ingresar', 'funcion:ventas']);
    Route::put('/categorias/{id}', [CategoriaController::class, 'update'])
        ->middleware(['permiso:precios.cambiar,inventario.ingresar', 'funcion:ventas']);

    Route::get('/productos', [ProductoController::class, 'index'])
        ->middleware('funcion:ventas');
    Route::post('/productos', [ProductoController::class, 'store'])
        ->middleware(['permiso:precios.cambiar,inventario.ingresar', 'funcion:ventas']);
    Route::put('/productos/{id}', [ProductoController::class, 'update'])
        ->middleware(['permiso:precios.cambiar,inventario.ingresar', 'funcion:ventas']);
    Route::patch('/productos/{id}/estado', [ProductoController::class, 'cambiarEstado'])
        ->middleware(['permiso:precios.cambiar,inventario.ingresar', 'funcion:ventas']);

    Route::get('/inventario/existencias', [InventarioController::class, 'existencias'])
        ->middleware(['permiso:inventario.ver,inventario.ingresar', 'funcion:inventario']);
    Route::get('/inventario/movimientos', [InventarioController::class, 'movimientos'])
        ->middleware(['permiso:inventario.ver,inventario.ingresar', 'funcion:movimientos_detallados']);
    Route::post('/inventario/movimientos', [InventarioController::class, 'registrarMovimiento'])
        ->middleware(['permiso:inventario.ingresar', 'funcion:inventario']);

    // Caja, Ventas, Pagos y Devoluciones
    Route::post('/caja/turnos/{id}/movimientos', [OperacionesCajaController::class, 'movimiento'])->middleware(['permiso:caja.operar', 'funcion:cierre_caja']);
    Route::post('/caja/turnos/{id}/aprobar', [OperacionesCajaController::class, 'aprobar'])->middleware(['permiso:ingresos.ver', 'funcion:cierre_caja']);
    Route::get('/auditoria', [OperacionesCajaController::class, 'auditoria'])->middleware(['permiso:ingresos.ver', 'funcion:cierre_caja']);
    Route::get('/caja/turnos', [TurnoCajaController::class, 'index'])
        ->middleware(['permiso:caja.operar,ingresos.ver', 'funcion:cierre_caja']);
    Route::post('/caja/turnos/abrir', [TurnoCajaController::class, 'abrir'])
        ->middleware(['permiso:caja.operar', 'funcion:cierre_caja']);
    Route::post('/caja/turnos/{id}/cerrar', [TurnoCajaController::class, 'cerrar'])
        ->middleware(['permiso:caja.operar', 'funcion:cierre_caja']);

    Route::get('/ventas', [VentaController::class, 'index'])
        ->middleware(['permiso:ventas.crear,ventas.cobrar,ingresos.ver', 'funcion:ventas']);
    Route::post('/ventas', [VentaController::class, 'store'])
        ->middleware(['permiso:ventas.crear', 'funcion:ventas']);
    Route::get('/ventas/{id}', [VentaController::class, 'show'])
        ->middleware(['permiso:ventas.crear,ventas.cobrar,ingresos.ver', 'funcion:ventas']);
    Route::patch('/ventas/{id}/anular', [VentaController::class, 'anular'])
        ->middleware(['permiso:ventas.anular', 'funcion:ventas']);

    Route::get('/pagos', [PagoController::class, 'index'])
        ->middleware(['permiso:membresias.cobrar,ventas.cobrar,ingresos.ver', 'funcion:pagos']);
    Route::post('/pagos', [PagoController::class, 'store'])
        ->middleware(['permiso:membresias.cobrar,ventas.cobrar', 'funcion:pagos']);
    Route::get('/devoluciones', [PagoController::class, 'devoluciones'])
        ->middleware(['permiso:ventas.anular,ventas.cobrar,membresias.cobrar,ingresos.ver', 'funcion:pagos']);
    Route::post('/devoluciones', [PagoController::class, 'registrarDevolucion'])
        ->middleware(['permiso:ventas.anular', 'funcion:pagos']);

    // Dashboard y Reportes
    Route::get('/dashboard/resumen', [DashboardReporteController::class, 'resumen']);
    Route::get('/reportes/ventas', [DashboardReporteController::class, 'reporteVentas'])
        ->middleware(['permiso:ingresos.ver', 'funcion:ventas']);

    // Suscripción y Licencias SaaS
    Route::get('/suscripcion/contratos', [SuscripcionController::class, 'contratos'])
        ->middleware('permiso:suscripcion.gestionar');
    Route::post('/suscripcion/contratos', [SuscripcionController::class, 'crearContrato'])
        ->middleware('permiso:suscripcion.gestionar');
    Route::match(['post', 'delete'], '/suscripcion/contratos/{id}/cambio-plan', [SuscripcionController::class, 'cambioPlan'])
        ->middleware('permiso:suscripcion.gestionar');
    Route::post('/suscripcion/contratos/{id}/periodos', [SuscripcionController::class, 'registrarPeriodo'])
        ->middleware('permiso:suscripcion.gestionar');
    Route::patch('/suscripcion/contratos/{id}/cancelar', [SuscripcionController::class, 'cancelarContrato'])
        ->middleware('permiso:suscripcion.gestionar');
    Route::post('/suscripcion/contratos/{id}/licencia-local', [SuscripcionController::class, 'emitirLicenciaLocal'])
        ->middleware('permiso:suscripcion.gestionar');
});
