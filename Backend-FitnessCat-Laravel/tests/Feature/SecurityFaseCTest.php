<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFaseCTest extends TestCase
{
    use DatabaseTransactions;

    public function test_propietario_opera_individualmente_por_sede_y_admin_u_operador_solo_en_su_sede(): void
    {
        $ofertaProNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Base',
            'correo' => 'dueno.base@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym MultiSede',
            'organizacion_identificador' => 'gym-multisede-c',
            'sede_codigo' => 'CEN',
            'sede_nombre' => 'Sede Central',
            'oferta_id' => $ofertaProNube->id,
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');
        $pvCentralId = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        // 1. Propietario crea Sede Norte y tiene acceso a TODAS las sedes del gimnasio
        $sedeNorte = $this->withToken($tokenPropietario)->postJson('/api/sedes', [
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated();
        $sedeNorteId = $sedeNorte->json('id');
        $almacenNorteId = $sedeNorte->json('almacenes.0.id');
        $pvNorteId = $sedeNorte->json('puntos_venta.0.id');

        $sedesProp = $this->withToken($tokenPropietario)->getJson('/api/sedes')->assertOk()->json('data');
        $this->assertCount(2, $sedesProp);

        $meProp = $this->withToken($tokenPropietario)->getJson('/api/auth/me')->assertOk();
        $this->assertCount(2, $meProp->json('organizaciones.0.sedes'));

        // 2. Cada acción del propietario es individual por sede (stock y caja no se mezclan)
        $prodId = $this->withToken($tokenPropietario)->postJson('/api/productos', [
            'sku' => 'AGUA-MULTI',
            'nombre' => 'Agua Mineral',
            'precio_centimos' => 400,
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->putJson("/api/puntos-venta/{$pvCentralId}/productos", [
            'producto_ids' => [$prodId],
        ])->assertOk();
        $this->withToken($tokenPropietario)->putJson("/api/puntos-venta/{$pvNorteId}/productos", [
            'producto_ids' => [$prodId],
        ])->assertOk();

        // Stock únicamente en Sede Norte
        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'almacen_id' => $almacenNorteId,
            'producto_id' => $prodId,
            'tipo' => 'apertura',
            'variacion' => 5,
            'clave_solicitud' => 'INV-MULTI-NOR',
        ])->assertCreated();

        $turnoCentralId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeCentralId,
            'punto_venta_id' => $pvCentralId,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        $turnoNorteId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeNorteId,
            'punto_venta_id' => $pvNorteId,
            'apertura_centimos' => 2000,
        ])->assertCreated()->json('id');

        // Sin stock en Sede Central -> 422
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeCentralId,
            'turno_caja_id' => $turnoCentralId,
            'clave_solicitud' => 'VTA-SIN-STOCK-CEN',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertStatus(422);

        // Turno de Sede Central usado en venta de Sede Norte -> 404
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoCentralId,
            'clave_solicitud' => 'VTA-TURNO-CRUZADO',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertStatus(404);

        // En Sede Norte con su turno y stock propios sí vende correctamente
        $ventaNorteId = $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoNorteId,
            'clave_solicitud' => 'VTA-OK-NOR',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        // Pago en Sede Central intentando pagar venta de Sede Norte -> 422
        $this->withToken($tokenPropietario)->postJson('/api/pagos', [
            'sede_id' => $sedeCentralId,
            'turno_caja_id' => $turnoCentralId,
            'venta_id' => $ventaNorteId,
            'importe_centimos' => 400,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-SEDE-CRUZADA',
        ])->assertStatus(422);

        $roles = collect($this->withToken($tokenPropietario)->getJson('/api/roles')->assertOk()->json('data'));
        $rolAdmin = $roles->firstWhere('nombre', 'Administrador');
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');

        // 3. Administrador asignado SOLO a Sede Central ve reportes de Central, pero recibe 403 sobre Sede Norte
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Admin Solo Central',
            'correo' => 'admin.solocentral@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
            'asignaciones' => [
                ['rol_id' => $rolAdmin['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.solocentral@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAdmin)->getJson("/api/reportes/ventas?sede_id={$sedeCentralId}")->assertOk();
        $this->withToken($tokenAdmin)->getJson("/api/reportes/ventas?sede_id={$sedeNorteId}")->assertStatus(403);

        // 4. Recepcionista en Sede Central no puede incluir Sede Norte en sede_ids de membresías
        $this->app['auth']->forgetGuards();
        $socioId = $this->withToken($tokenPropietario)->postJson('/api/socios', [
            'numero_socio' => 'SOC-OP-SEDE',
            'nombre_completo' => 'Socio Operador',
        ])->assertCreated()->json('id');

        $planId = $this->withToken($tokenPropietario)->postJson('/api/planes', [
            'nombre' => 'Mensual',
            'duracion' => 1,
            'unidad' => 'mes',
            'precio_centimos' => 8000,
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Recep Solo Central',
            'correo' => 'op.solocentral@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeCentralId],
            ],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $tokenRecep = $this->postJson('/api/auth/login', [
            'correo' => 'op.solocentral@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenRecep)->postJson('/api/membresias', [
            'sede_id' => $sedeCentralId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'sede_ids' => [$sedeCentralId, $sedeNorteId],
            'clave_solicitud' => 'MEM-OP-CRUZADA',
        ])->assertStatus(403);

        $this->withToken($tokenRecep)->postJson('/api/membresias', [
            'sede_id' => $sedeCentralId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'sede_ids' => [$sedeCentralId],
            'clave_solicitud' => 'MEM-OP-OK',
        ])->assertCreated();
    }
}
