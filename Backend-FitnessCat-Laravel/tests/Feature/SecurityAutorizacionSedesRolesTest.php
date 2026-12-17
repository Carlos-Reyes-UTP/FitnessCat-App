<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityAutorizacionSedesRolesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_jerarquia_rbac_impide_escalada_de_privilegios_y_protege_al_propietario(): void
    {
        $ofertaProNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Gym',
            'correo' => 'owner.roles@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Roles',
            'organizacion_identificador' => 'gym-roles-sec',
            'oferta_id' => $ofertaProNube->id,
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');
        $propietarioPersonalId = $registro->json('organizaciones.0.personal_id');

        $sedeNorteId = $this->withToken($tokenPropietario)->postJson('/api/sedes', [
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');

        $roles = collect($this->withToken($tokenPropietario)->getJson('/api/roles')->assertOk()->json('data'));
        $rolPropietario = $roles->firstWhere('nombre', 'Propietario');
        $rolAdmin = $roles->firstWhere('nombre', 'Administrador');
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');

        // 1. Propietario crea un Administrador en Sede Central
        $adminPersonalId = $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Admin Central',
            'correo' => 'admin.gym@fitnesscat.local',
            'contrasena' => 'AdminGym123!',
            'asignaciones' => [
                ['rol_id' => $rolAdmin['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertCreated()->json('id');

        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.gym@fitnesscat.local',
            'contrasena' => 'AdminGym123!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();

        // 2. Administrador NO tiene roles.gestionar ni suscripcion.gestionar -> 403 en acciones de Propietario
        $this->withToken($tokenAdmin)->putJson('/api/organizacion', ['nombre' => 'Hackeado'])->assertStatus(403);
        $this->withToken($tokenAdmin)->postJson('/api/sedes', [
            'codigo' => 'SUR',
            'nombre' => 'Sede Sur',
            'zona_horaria' => 'America/Lima',
        ])->assertStatus(403);
        $this->withToken($tokenAdmin)->getJson('/api/suscripcion/contratos')->assertStatus(403);

        // 3. Administrador NO puede asignar el rol Propietario (escalada de privilegios) ni roles globales
        $this->withToken($tokenAdmin)->postJson('/api/personal', [
            'nombre' => 'Falso Propietario',
            'correo' => 'falso.prop@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'asignaciones' => [
                ['rol_id' => $rolPropietario['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertStatus(403);

        // 4. Administrador NO puede modificar ni desactivar al Propietario ni asignar personal en Sede Norte
        $this->withToken($tokenAdmin)->putJson("/api/personal/{$propietarioPersonalId}", [
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertStatus(403);

        $this->withToken($tokenAdmin)->patchJson("/api/personal/{$propietarioPersonalId}/estado", [
            'activo' => false,
        ])->assertStatus(403);

        $this->withToken($tokenAdmin)->postJson('/api/personal', [
            'nombre' => 'Op Norte',
            'correo' => 'op.norte@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeNorteId],
            ],
        ])->assertStatus(403);

        // 5. Administrador SÍ puede crear/desactivar Recepcionista y editar su sede asignada (Central)
        $operadorId = $this->withToken($tokenAdmin)->postJson('/api/personal', [
            'nombre' => 'Recep Central',
            'correo' => 'op.roles@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertCreated()->json('id');

        $this->withToken($tokenAdmin)->putJson("/api/sedes/{$sedeCentralId}", [
            'nombre' => 'Sede Central Renovada',
        ])->assertOk();

        $this->withToken($tokenAdmin)->putJson("/api/sedes/{$sedeNorteId}", [
            'nombre' => 'Sede Norte Intrusa',
        ])->assertStatus(403);

        $this->withToken($tokenAdmin)->patchJson("/api/personal/{$operadorId}/estado", [
            'activo' => false,
        ])->assertOk();

        // 6. Propietario SÍ puede desactivar al Administrador
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPropietario)->patchJson("/api/personal/{$adminPersonalId}/estado", [
            'activo' => false,
        ])->assertOk();
    }

    public function test_operador_solo_opera_y_consulta_en_su_sede_asignada(): void
    {
        $ofertaProNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Propietario Sedes',
            'correo' => 'prop.sedes@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym MultiSede',
            'organizacion_identificador' => 'gym-multisede-sec',
            'sede_codigo' => 'CEN',
            'sede_nombre' => 'Sede Central',
            'oferta_id' => $ofertaProNube->id,
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');

        $sedeNorte = $this->withToken($tokenPropietario)->postJson('/api/sedes', [
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated();
        $sedeNorteId = $sedeNorte->json('id');
        $almacenNorteId = $sedeNorte->json('almacenes.0.id');
        $pvNorteId = $sedeNorte->json('puntos_venta.0.id');

        $socioId = $this->withToken($tokenPropietario)->postJson('/api/socios', [
            'numero_socio' => 'SOC-SEDE-01',
            'nombre_completo' => 'Socio Prueba',
        ])->assertCreated()->json('id');

        $productoId = $this->withToken($tokenPropietario)->postJson('/api/productos', [
            'sku' => 'SKU-SEDE-01',
            'nombre' => 'Bebida Test',
            'precio_centimos' => 500,
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->putJson("/api/puntos-venta/{$pvNorteId}/productos", [
            'producto_ids' => [$productoId],
        ])->assertOk();

        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'almacen_id' => $almacenNorteId,
            'producto_id' => $productoId,
            'tipo' => 'apertura',
            'variacion' => 10,
            'clave_solicitud' => 'INV-NORTE-01',
        ])->assertCreated();

        $turnoNorteId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeNorteId,
            'punto_venta_id' => $pvNorteId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        $ventaNorteId = $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoNorteId,
            'clave_solicitud' => 'VTA-NORTE-01',
            'items' => [
                ['producto_id' => $productoId, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        $roles = collect($this->withToken($tokenPropietario)->getJson('/api/roles')->assertOk()->json('data'));
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');
        $rolVendedor = $roles->firstWhere('nombre', 'Vendedor');
        $rolInventario = $roles->firstWhere('nombre', 'Encargado de inventario');

        // Crear empleado asignado SOLO a Sede Central (con roles combinados en esa sede)
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Operador Central',
            'correo' => 'op.central@fitnesscat.local',
            'contrasena' => 'Operador123!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeCentralId],
                ['rol_id' => $rolVendedor['id'], 'sede_id' => $sedeCentralId],
                ['rol_id' => $rolInventario['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertCreated();

        $tokenOperador = $this->postJson('/api/auth/login', [
            'correo' => 'op.central@fitnesscat.local',
            'contrasena' => 'Operador123!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();

        // 1. Solo ve su sede asignada en /api/sedes
        $sedesOp = $this->withToken($tokenOperador)->getJson('/api/sedes')->assertOk()->json('data');
        $this->assertCount(1, $sedesOp);
        $this->assertSame($sedeCentralId, $sedesOp[0]['id']);

        // 2. Puede operar en Sede Central
        $this->withToken($tokenOperador)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeCentralId,
            'apertura_centimos' => 2000,
        ])->assertCreated();

        $this->withToken($tokenOperador)->postJson('/api/accesos/registrar', [
            'sede_id' => $sedeCentralId,
            'socio_id' => $socioId,
            'clave_solicitud' => 'ACC-CEN-01',
        ])->assertCreated();

        // 3. NO puede operar ni consultar en Sede Norte (403)
        $this->withToken($tokenOperador)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeNorteId,
            'punto_venta_id' => $pvNorteId,
            'apertura_centimos' => 1000,
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson("/api/caja/turnos/{$turnoNorteId}/cerrar", [
            'conteo_centimos' => 5000,
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'almacen_id' => $almacenNorteId,
            'producto_id' => $productoId,
            'tipo' => 'ingreso',
            'variacion' => 5,
            'clave_solicitud' => 'INV-OP-NORTE',
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson('/api/accesos/registrar', [
            'sede_id' => $sedeNorteId,
            'socio_id' => $socioId,
            'clave_solicitud' => 'ACC-OP-NORTE',
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->getJson("/api/ventas/{$ventaNorteId}")->assertStatus(403);
        $this->withToken($tokenOperador)->patchJson("/api/ventas/{$ventaNorteId}/anular")->assertStatus(403);
        $this->withToken($tokenOperador)->getJson("/api/dashboard/resumen?sede_id={$sedeNorteId}")->assertStatus(403);

        // 4. Listado de ventas sin filtro no expone ventas de Sede Norte
        $ventasOp = $this->withToken($tokenOperador)->getJson('/api/ventas')->assertOk()->json('data');
        $this->assertCount(0, $ventasOp);
    }
}
