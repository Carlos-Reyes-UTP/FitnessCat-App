<?php

use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\InvitacionController;
use App\Http\Controllers\OperacionesCajaController;
use App\Http\Controllers\PoliticaMembresiasController;
use App\Http\Controllers\PromocionController;
use App\Http\Controllers\RecuperacionController;
use App\Http\Controllers\Web\AccesoWebController;
use App\Http\Controllers\Web\AlmacenWebController;
use App\Http\Controllers\Web\AreaWebController;
use App\Http\Controllers\Web\AuthWebController;
use App\Http\Controllers\Web\BusquedaWebController;
use App\Http\Controllers\Web\CategoriaWebController;
use App\Http\Controllers\Web\DashboardWebController;
use App\Http\Controllers\Web\ImportacionSociosController;
use App\Http\Controllers\Web\InventarioWebController;
use App\Http\Controllers\Web\LicenciaWebController;
use App\Http\Controllers\Web\MembresiaWebController;
use App\Http\Controllers\Web\OfertasWebController;
use App\Http\Controllers\Web\OrganizacionWebController;
use App\Http\Controllers\Web\PagoWebController;
use App\Http\Controllers\Web\PerfilWebController;
use App\Http\Controllers\Web\PersonalWebController;
use App\Http\Controllers\Web\PlanWebController;
use App\Http\Controllers\Web\PlataformaController;
use App\Http\Controllers\Web\PosWebController;
use App\Http\Controllers\Web\ProductoWebController;
use App\Http\Controllers\Web\PuntoVentaWebController;
use App\Http\Controllers\Web\RegistroOrganizacionWebController;
use App\Http\Controllers\Web\ReporteWebController;
use App\Http\Controllers\Web\RolWebController;
use App\Http\Controllers\Web\SedeWebController;
use App\Http\Controllers\Web\SocioWebController;
use App\Http\Controllers\Web\SuscripcionWebController;
use App\Http\Controllers\Web\TurnoCajaWebController;
use App\Http\Controllers\Web\VentaWebController;
use App\Http\Middleware\VerificarPersonalActivo;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');
Route::view('/invitacion', 'personal.consulta')->name('invitaciones.consulta');
Route::view('/recuperar-contrasena', 'auth.recuperar')->name('password.request');
Route::post('/recuperar-contrasena', [RecuperacionController::class, 'solicitar'])
    ->middleware('throttle:recuperacion')->name('password.email');
Route::view('/restablecer-contrasena', 'auth.restablecer')->name('password.reset');

Route::get('/planes-saas', [OfertasWebController::class, 'index'])->name('planes.saas');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthWebController::class, 'mostrarLogin'])->name('login');
    Route::post('/login', [AuthWebController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('login.post');

    Route::redirect('/registro', '/planes-saas', 303)->name('registro');
    Route::view('/registro/pendiente', 'auth.registro-pendiente')->name('registro.pendiente');
    Route::view('/registro/verificar', 'auth.verificar-propietario')->name('registro.verificar');
    Route::post('/registro/verificar', [RegistroOrganizacionWebController::class, 'verificar'])
        ->middleware('throttle:verificar-propietario')->name('registro.confirmar');
    Route::post('/registro/reenviar', [RegistroOrganizacionWebController::class, 'reenviar'])
        ->middleware('throttle:reenviar-propietario')->name('registro.reenviar');

});

Route::post('/logout', [AuthWebController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', VerificarPersonalActivo::class])->group(function () {
    Route::get('/organizaciones/seleccionar', [AuthWebController::class, 'seleccionarOrganizacion'])
        ->name('organizaciones.seleccionar');
    Route::post('/organizaciones/seleccionar', [AuthWebController::class, 'guardarOrganizacion'])
        ->name('organizaciones.guardar');
});

Route::middleware(['auth', VerificarPersonalActivo::class, 'organizacion', 'licencia.vigente'])->group(function () {
    Route::middleware('funcion:inventario')->controller(CompraController::class)->group(function () {
        Route::get('/compras', 'index')->name('compras.index');
        Route::post('/compras', 'store')->name('compras.store');
        Route::post('/proveedores', 'proveedor')->name('proveedores.store');
        Route::put('/proveedores/{id}', 'proveedor')->whereNumber('id')->name('proveedores.update');
    });
    Route::controller(AsistenciaController::class)->prefix('asistencia')->group(function () {
        Route::get('/', 'index')->name('asistencia.index');
        Route::match(['post', 'delete'], '/terminal', 'terminal')->name('asistencia.terminal');
        Route::post('/horarios', 'horarios')->name('asistencia.horarios');
        Route::post('/marcar', 'marcar')->name('asistencia.marcar');
        Route::post('/{id}/justificar', 'justificar')->whereNumber('id')->name('asistencia.justificar');
        Route::delete('/horarios/{id}', 'cancelar')->whereNumber('id')->name('asistencia.cancelar');
    });

    Route::middleware('permiso:personal.gestionar')->controller(AsistenciaController::class)->prefix('horarios')->group(function () {
        Route::get('/', 'horariosIndex')->name('horarios.index');
        Route::post('/copiar-semana', 'copiarSemana')->name('horarios.copiar-semana');
        Route::post('/fijos', 'guardarFijo')->name('horarios.fijos.store');
        Route::delete('/fijos/{personalId}', 'eliminarFijo')->whereNumber('personalId')->name('horarios.fijos.destroy');
        Route::post('/fijos/excluir', 'excluirDiaFijo')->name('horarios.fijos.excluir');
        Route::post('/fijos/restaurar', 'restaurarDiaFijo')->name('horarios.fijos.restaurar');
        Route::post('/plantillas', 'guardarPlantilla')->name('horarios.plantillas.store');
        Route::put('/plantillas/{id}', 'guardarPlantilla')->whereNumber('id')->name('horarios.plantillas.update');
        Route::delete('/plantillas/{id}', 'eliminarPlantilla')->whereNumber('id')->name('horarios.plantillas.destroy');
    });

    Route::get('/buscar/productos', [BusquedaWebController::class, 'productos'])->middleware('throttle:120,1')->name('buscar.productos');
    Route::get('/buscar/socios', [BusquedaWebController::class, 'socios'])->middleware('throttle:120,1')->name('buscar.socios');

    Route::post('/sedes/seleccionar', [AuthWebController::class, 'seleccionarSede'])->name('sedes.seleccionar');

    Route::get('/perfil', [PerfilWebController::class, 'mostrar'])->name('perfil');
    Route::put('/perfil', [PerfilWebController::class, 'actualizar'])->name('perfil.actualizar');
    Route::post('/perfil/cambiar-contrasena', [PerfilWebController::class, 'cambiarContrasena'])
        ->middleware('throttle:auth-password')
        ->name('perfil.contrasena');

    Route::get('/dashboard', [DashboardWebController::class, 'index'])->name('dashboard');
    Route::post('/dashboard/checkin-rapido', [DashboardWebController::class, 'checkinRapido'])
        ->middleware(['permiso:accesos.registrar', 'funcion:acceso'])
        ->name('dashboard.checkin');

    // Fase 2 · Organización, sedes y equipo (RBAC)
    Route::middleware('permiso:roles.gestionar')->group(function () {
        Route::get('/organizacion', [OrganizacionWebController::class, 'index'])->name('organizacion.index');
        Route::put('/organizacion', [OrganizacionWebController::class, 'update'])->name('organizacion.update');
    });

    Route::middleware('permiso:roles.gestionar,personal.gestionar')->group(function () {
        Route::get('/sedes', [SedeWebController::class, 'index'])->name('sedes.index');
        Route::post('/sedes', [SedeWebController::class, 'store'])
            ->middleware('permiso:roles.gestionar')
            ->name('sedes.store');
        Route::put('/sedes/{id}', [SedeWebController::class, 'update'])->name('sedes.update');

        Route::middleware('funcion:gestion_areas')->group(function () {
            Route::get('/areas', [AreaWebController::class, 'index'])->name('areas.index');
            Route::post('/areas', [AreaWebController::class, 'store'])->name('areas.store');
            Route::put('/areas/{id}', [AreaWebController::class, 'update'])->name('areas.update');
        });

        Route::get('/personal', [PersonalWebController::class, 'index'])->name('personal.index');
        Route::post('/personal/invitaciones', [InvitacionController::class, 'store'])->middleware('throttle:20,1')->name('invitaciones.store');
        Route::post('/personal/invitaciones/{id}/reenviar', [InvitacionController::class, 'reenviar'])->whereNumber('id')->middleware('throttle:20,1')->name('invitaciones.reenviar');
        Route::delete('/personal/invitaciones/{id}', [InvitacionController::class, 'cancelar'])->whereNumber('id')->name('invitaciones.cancelar');
        Route::post('/personal', [PersonalWebController::class, 'store'])->name('personal.store');
        Route::put('/personal/{id}', [PersonalWebController::class, 'update'])->name('personal.update');
        Route::patch('/personal/{id}/estado', [PersonalWebController::class, 'cambiarEstado'])->name('personal.estado');
    });

    Route::middleware('permiso:roles.gestionar')->group(function () {
        Route::get('/roles', [RolWebController::class, 'index'])->name('roles.index');
        Route::middleware('funcion:permisos_personalizados')->group(function () {
            Route::post('/roles', [RolWebController::class, 'store'])->name('roles.store');
            Route::put('/roles/{id}', [RolWebController::class, 'update'])->name('roles.update');
            Route::put('/roles/{id}/permisos', [RolWebController::class, 'sincronizarPermisos'])->name('roles.permisos');
            Route::delete('/roles/{id}', [RolWebController::class, 'destroy'])->name('roles.destroy');
        });
    });

    Route::middleware('permiso:personal.gestionar,roles.gestionar,precios.cambiar')->group(function () {
        Route::get('/puntos-venta', [PuntoVentaWebController::class, 'index'])->name('puntos-venta.index');
        Route::post('/puntos-venta', [PuntoVentaWebController::class, 'store'])->name('puntos-venta.store');
        Route::put('/puntos-venta/{id}', [PuntoVentaWebController::class, 'update'])->name('puntos-venta.update');
        Route::patch('/puntos-venta/{id}/estado', [PuntoVentaWebController::class, 'cambiarEstado'])->name('puntos-venta.estado');
    });

    Route::middleware('permiso:inventario.ver,inventario.ingresar')->group(function () {
        Route::get('/almacenes', [AlmacenWebController::class, 'index'])->name('almacenes.index');
        Route::post('/almacenes', [AlmacenWebController::class, 'store'])
            ->middleware(['permiso:inventario.ingresar', 'funcion:multiples_almacenes'])
            ->name('almacenes.store');
        Route::put('/almacenes/{id}', [AlmacenWebController::class, 'update'])
            ->middleware('permiso:inventario.ingresar')
            ->name('almacenes.update');
    });

    // Fase 3 · Socios, Planes (Tarifas del gimnasio), Membresías y Control de Acceso QR
    Route::middleware('funcion:membresias')->group(function () {
        Route::get('/planes', [PlanWebController::class, 'index'])->name('planes.index');
        Route::middleware('permiso:precios.cambiar')->group(function () {
            Route::put('/membresias/politica', [PoliticaMembresiasController::class, 'update'])->name('membresias.politica');
            Route::post('/promociones', [PromocionController::class, 'store'])->name('promociones.store');
            Route::delete('/promociones/{id}', [PromocionController::class, 'retirar'])->name('promociones.retirar');
            Route::post('/planes', [PlanWebController::class, 'store'])->name('planes.store');
            Route::put('/planes/{id}', [PlanWebController::class, 'update'])->name('planes.update');
            Route::patch('/planes/{id}/estado', [PlanWebController::class, 'cambiarEstado'])->name('planes.estado');
        });

        Route::middleware('permiso:membresias.renovar,membresias.cobrar,socios.asignados')->group(function () {
            Route::get('/membresias', [MembresiaWebController::class, 'index'])->name('membresias.index');
            Route::post('/membresias', [MembresiaWebController::class, 'store'])
                ->middleware('permiso:membresias.renovar')
                ->name('membresias.store');
            Route::patch('/membresias/{id}/cancelar', [MembresiaWebController::class, 'cancelar'])
                ->middleware('permiso:membresias.renovar')
                ->name('membresias.cancelar');
            Route::post('/membresias/{id}/pausas', [MembresiaWebController::class, 'pausar'])
                ->middleware('permiso:membresias.renovar')
                ->name('membresias.pausar');
        });
    });

    Route::middleware(['funcion:socios', 'permiso:socios.registrar,socios.asignados'])->group(function () {
        Route::get('/socios', [SocioWebController::class, 'index'])->name('socios.index');
        Route::get('/socios/buscar', [SocioWebController::class, 'buscar'])
            ->middleware('throttle:60,1')
            ->name('socios.buscar');
        Route::middleware(['permiso:personal.gestionar', 'permiso:socios.registrar', 'funcion:membresias'])
            ->controller(ImportacionSociosController::class)->group(function () {
                Route::get('/socios/importar/plantilla', 'plantilla')->name('socios.plantilla');
                Route::match(['get', 'post'], '/socios/importar', 'importar')->name('socios.importar');
                Route::post('/socios/importar/confirmar', 'importar')->name('socios.confirmar');
            });
        Route::get('/socios/{id}', [SocioWebController::class, 'show'])->whereNumber('id')->name('socios.show');
        Route::get('/socios/{id}/qr', [SocioWebController::class, 'qr'])->name('socios.qr');

        Route::middleware('permiso:socios.registrar')->group(function () {
            Route::post('/socios', [SocioWebController::class, 'store'])->name('socios.store');
            Route::put('/socios/{id}', [SocioWebController::class, 'update'])->name('socios.update');
            Route::patch('/socios/{id}/estado', [SocioWebController::class, 'cambiarEstado'])->name('socios.estado');
        });
    });

    Route::middleware(['funcion:acceso', 'permiso:accesos.registrar'])->group(function () {
        Route::get('/acceso', [AccesoWebController::class, 'index'])->name('acceso.index');
        Route::post('/acceso/registrar', [AccesoWebController::class, 'registrar'])->name('acceso.registrar');
        Route::get('/accesos', [AccesoWebController::class, 'historial'])->name('accesos.index');
    });

    // Fase 4 · Catálogo, Caja, POS, Ventas, Pagos y Devoluciones
    Route::middleware('funcion:ventas')->group(function () {
        Route::middleware('permiso:precios.cambiar,inventario.ingresar')->group(function () {
            Route::get('/categorias', [CategoriaWebController::class, 'index'])->name('categorias.index');
            Route::post('/categorias', [CategoriaWebController::class, 'store'])->name('categorias.store');
            Route::put('/categorias/{id}', [CategoriaWebController::class, 'update'])->name('categorias.update');

            Route::get('/productos', [ProductoWebController::class, 'index'])->name('productos.index');
            Route::post('/productos', [ProductoWebController::class, 'store'])->name('productos.store');
            Route::put('/productos/{id}', [ProductoWebController::class, 'update'])->name('productos.update');
            Route::patch('/productos/{id}/estado', [ProductoWebController::class, 'cambiarEstado'])->name('productos.estado');
        });

        Route::middleware('permiso:ventas.crear')->group(function () {
            Route::get('/pos', [PosWebController::class, 'index'])->name('pos.index');
            Route::post('/pos/vender', [PosWebController::class, 'vender'])->name('pos.vender');
        });

        Route::middleware('permiso:ventas.crear,ventas.cobrar,ingresos.ver')->group(function () {
            Route::get('/ventas', [VentaWebController::class, 'index'])->name('ventas.index');
            Route::get('/ventas/{id}/ticket', [VentaWebController::class, 'ticket'])->name('ventas.ticket');
            Route::get('/ventas/{id}', [VentaWebController::class, 'show'])->name('ventas.show');
            Route::patch('/ventas/{id}/anular', [VentaWebController::class, 'anular'])
                ->middleware('permiso:ventas.anular')
                ->name('ventas.anular');
        });
    });

    Route::middleware(['funcion:cierre_caja', 'permiso:caja.operar,ingresos.ver'])->group(function () {
        Route::post('/caja/{id}/movimientos', [OperacionesCajaController::class, 'movimiento'])->middleware('permiso:caja.operar')->name('caja.movimiento');
        Route::post('/caja/{id}/aprobar', [OperacionesCajaController::class, 'aprobar'])->middleware('permiso:ingresos.ver')->name('caja.aprobar');
        Route::get('/auditoria', [OperacionesCajaController::class, 'auditoria'])->middleware('permiso:ingresos.ver')->name('caja.auditoria');
        Route::get('/caja', [TurnoCajaWebController::class, 'index'])->name('caja.index');
        Route::get('/caja/alertas', [TurnoCajaWebController::class, 'alertas'])->name('caja.alertas');
        Route::post('/caja/abrir', [TurnoCajaWebController::class, 'abrir'])
            ->middleware('permiso:caja.operar')
            ->name('caja.abrir');
        Route::post('/caja/{id}/cerrar', [TurnoCajaWebController::class, 'cerrar'])
            ->middleware('permiso:caja.operar')
            ->name('caja.cerrar');
    });

    Route::middleware('funcion:pagos')->group(function () {
        Route::get('/pagos', [PagoWebController::class, 'index'])
            ->middleware('permiso:membresias.cobrar,ventas.cobrar,ingresos.ver')
            ->name('pagos.index');
        Route::post('/pagos', [PagoWebController::class, 'store'])
            ->middleware('permiso:membresias.cobrar,ventas.cobrar')
            ->name('pagos.store');

        Route::get('/devoluciones', [PagoWebController::class, 'devoluciones'])
            ->middleware('permiso:ventas.anular,ventas.cobrar,membresias.cobrar,ingresos.ver')
            ->name('devoluciones.index');
        Route::post('/devoluciones', [PagoWebController::class, 'registrarDevolucion'])
            ->middleware('permiso:ventas.anular')
            ->name('devoluciones.store');
    });

    // Fase 5 · Inventario
    Route::middleware('funcion:inventario')->group(function () {
        Route::middleware('permiso:inventario.ver,inventario.ingresar')->group(function () {
            Route::get('/inventario', [InventarioWebController::class, 'index'])->name('inventario.index');
            Route::get('/inventario/movimientos', [InventarioWebController::class, 'movimientos'])
                ->middleware('funcion:movimientos_detallados')
                ->name('inventario.movimientos');
        });

        Route::middleware('permiso:inventario.ingresar')->group(function () {
            Route::get('/inventario/movimientos/nuevo', [InventarioWebController::class, 'crearMovimiento'])
                ->name('inventario.movimientos.crear');
            Route::post('/inventario/movimientos', [InventarioWebController::class, 'guardarMovimiento'])
                ->name('inventario.movimientos.store');
        });
    });

    // Fase 6 · Reportes y suscripción
    Route::middleware(['funcion:ventas', 'permiso:ingresos.ver'])->group(function () {
        Route::get('/reportes/ventas', [ReporteWebController::class, 'ventas'])->name('reportes.ventas');
        Route::get('/reportes/ventas/exportar', [ReporteWebController::class, 'exportarVentasCsv'])
            ->middleware('funcion:exportacion')
            ->name('reportes.ventas.exportar');
    });

    Route::middleware(['modalidad:local', 'permiso:suscripcion.gestionar'])->group(function () {
        Route::get('/licencia', [LicenciaWebController::class, 'index'])->name('licencia.index');
        Route::post('/licencia', [LicenciaWebController::class, 'activar'])->name('licencia.activar');
    });

    Route::middleware(['modalidad:nube', 'permiso:suscripcion.gestionar'])->group(function () {
        Route::get('/suscripcion', [SuscripcionWebController::class, 'index'])->name('suscripcion.index');
        Route::post('/suscripcion/contratos', [SuscripcionWebController::class, 'crearContrato'])->name('suscripcion.contratos.store');
        Route::patch('/suscripcion/contratos/{id}/cancelar', [SuscripcionWebController::class, 'cancelarContrato'])->name('suscripcion.contratos.cancelar');
        Route::get('/suscripcion/{id}/periodos', [SuscripcionWebController::class, 'periodos'])->name('suscripcion.periodos');
        Route::post('/suscripcion/{id}/periodos', [SuscripcionWebController::class, 'registrarPeriodo'])->name('suscripcion.periodos.store');
        Route::get('/suscripcion/{id}/licencia', [SuscripcionWebController::class, 'licenciaLocal'])->name('suscripcion.licencia');
        Route::post('/suscripcion/{id}/licencia', [SuscripcionWebController::class, 'emitirLicenciaLocal'])->name('suscripcion.licencia.emitir');
        Route::get('/suscripcion/{id}/licencia/descargar', [SuscripcionWebController::class, 'descargarLicenciaLocal'])->name('suscripcion.licencia.descargar');
    });
});

Route::middleware(['auth', 'modalidad:nube', 'can:administrar-plataforma'])
    ->prefix('plataforma')->name('plataforma.')
    ->controller(PlataformaController::class)
    ->group(function () {
        Route::get('/', 'index')->name('index');
        Route::patch('/{organizacion}', 'estado')->name('estado');
        Route::post('/{organizacion}/contratos', 'contrato')->name('contrato');
        Route::patch('/{organizacion}/{contrato}/renovar', 'renovar')->name('renovar');
        Route::match(['post', 'delete'], '/{organizacion}/{contrato}/cambio-plan', 'cambio')->name('cambio');
        Route::post('/{organizacion}/{contrato}/periodos', 'periodo')->name('periodo');
        Route::post('/{organizacion}/{contrato}/licencia', 'emitir')->name('emitir');
        Route::delete('/{organizacion}/{contrato}/licencia', 'revocar')->name('revocar');
        Route::post('/ofertas/{oferta}/revision', 'revision')->name('revision');
    });
