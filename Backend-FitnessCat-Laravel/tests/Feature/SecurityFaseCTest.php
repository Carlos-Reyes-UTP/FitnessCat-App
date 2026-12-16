<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFaseCTest extends TestCase
{
    use DatabaseTransactions;

    public function test_propietario_opera_individualmente_en_todas_sus_sedes_y_admin_u_operador_solo_en_su_sede(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Base',
            'correo' => 'dueno.base@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym MultiSede',
            'organizacion_identificador' => 'gym-multisede-c',
            'sede_codigo' => 'CEN',
            'sede_nombre' => 'Sede Central',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');

        // 1. Propietario crea Sede Norte y tiene acceso a TODAS las sedes del gimnasio
        $sedeNorteId = $this->withToken($tokenPropietario)->postJson('/api/sedes', [
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');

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

        $loteId = $this->withToken($tokenPropietario)->postJson("/api/productos/{$prodId}/lotes", [
            'codigo' => 'LOT-MULTI',
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'producto_id' => $prodId,
            'lote_id' => $loteId,
            'tipo' => 'apertura',
            'variacion' => 5,
            'clave_solicitud' => 'INV-MULTI-NOR',
        ])->assertCreated();

        $turnoCentralId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeCentralId,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        $turnoNorteId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeNorteId,
            'apertura_centimos' => 2000,
        ])->assertCreated()->json('id');

        // Sin stock en Sede Central -> 422
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeCentralId,
            'turno_caja_id' => $turnoCentralId,
            'clave_solicitud' => 'VTA-SIN-STOCK-CEN',
            'items' => [
                ['producto_id' => $prodId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertStatus(422);

        // Turno de Sede Central usado en venta de Sede Norte -> 404
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoCentralId,
            'clave_solicitud' => 'VTA-TURNO-CRUZADO',
            'items' => [
                ['producto_id' => $prodId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertStatus(404);

        // En Sede Norte con su turno y stock propios sí vende correctamente
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoNorteId,
            'clave_solicitud' => 'VTA-OK-NOR',
            'items' => [
                ['producto_id' => $prodId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertCreated();

        // 3. Administrador asignado SOLO a Sede Central ve reportes de Central, pero recibe 403 sobre Sede Norte
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Admin Solo Central',
            'correo' => 'admin.solocentral@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
            'rol' => 'administrador',
            'sede_ids' => [$sedeCentralId],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.solocentral@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $meAdmin = $this->withToken($tokenAdmin)->getJson('/api/auth/me')->assertOk();
        $this->assertCount(1, $meAdmin->json('organizaciones.0.sedes'));
        $this->assertSame($sedeCentralId, $meAdmin->json('organizaciones.0.sedes.0.id'));

        $this->withToken($tokenAdmin)->getJson("/api/reportes/ventas?sede_id={$sedeCentralId}")->assertOk();
        $this->withToken($tokenAdmin)->getJson("/api/reportes/ventas?sede_id={$sedeNorteId}")->assertStatus(403);

        // 4. Operador asignado SOLO a Sede Central no puede incluir Sede Norte ni siquiera en sede_ids de membresías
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
            'nombre' => 'Operador Solo Central',
            'correo' => 'op.solocentral@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'rol' => 'operador',
            'sede_ids' => [$sedeCentralId],
        ])->assertCreated();

        $this->app['auth']->forgetGuards();
        $tokenOperador = $this->postJson('/api/auth/login', [
            'correo' => 'op.solocentral@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $meOp = $this->withToken($tokenOperador)->getJson('/api/auth/me')->assertOk();
        $this->assertCount(1, $meOp->json('organizaciones.0.sedes'));
        $this->assertSame($sedeCentralId, $meOp->json('organizaciones.0.sedes.0.id'));

        $this->withToken($tokenOperador)->postJson('/api/membresias', [
            'sede_id' => $sedeCentralId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'sede_ids' => [$sedeCentralId, $sedeNorteId],
            'clave_solicitud' => 'MEM-OP-CRUZADA',
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson('/api/membresias', [
            'sede_id' => $sedeCentralId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'sede_ids' => [$sedeCentralId],
            'clave_solicitud' => 'MEM-OP-OK',
        ])->assertCreated();
    }

    public function test_integridad_cruzada_en_pagos_ventas_y_reportes(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Propietario Integridad',
            'correo' => 'prop.int@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Integridad',
            'organizacion_identificador' => 'gym-int-sec',
            'sede_codigo' => 'S01',
            'sede_nombre' => 'Sede 1',
        ])->assertCreated();

        $token = $registro->json('token');
        $sede1Id = $registro->json('organizaciones.0.sedes.0.id');

        $sede2Id = $this->withToken($token)->postJson('/api/sedes', [
            'codigo' => 'S02',
            'nombre' => 'Sede 2',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');

        $prod1Id = $this->withToken($token)->postJson('/api/productos', [
            'sku' => 'INT-P1',
            'nombre' => 'Prod 1',
            'precio_centimos' => 1000,
        ])->assertCreated()->json('id');

        $prod2Id = $this->withToken($token)->postJson('/api/productos', [
            'sku' => 'INT-P2',
            'nombre' => 'Prod 2',
            'precio_centimos' => 2000,
        ])->assertCreated()->json('id');

        $loteP1Id = $this->withToken($token)->postJson("/api/productos/{$prod1Id}/lotes", [
            'codigo' => 'LP1',
        ])->assertCreated()->json('id');

        $loteP2Id = $this->withToken($token)->postJson("/api/productos/{$prod2Id}/lotes", [
            'codigo' => 'LP2',
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sede2Id,
            'producto_id' => $prod1Id,
            'lote_id' => $loteP1Id,
            'tipo' => 'apertura',
            'variacion' => 5,
            'clave_solicitud' => 'INV-INT-S2',
        ])->assertCreated();

        $turnoS1Id = $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sede1Id,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        $turnoS2Id = $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sede2Id,
            'apertura_centimos' => 1000,
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sede2Id,
            'turno_caja_id' => $turnoS2Id,
            'clave_solicitud' => 'VTA-LOTE-CRUZADO',
            'items' => [
                ['producto_id' => $prod1Id, 'lote_id' => $loteP2Id, 'cantidad' => 1],
            ],
        ])->assertStatus(422);

        $ventaS2Id = $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sede2Id,
            'turno_caja_id' => $turnoS2Id,
            'clave_solicitud' => 'VTA-S2-OK',
            'items' => [
                ['producto_id' => $prod1Id, 'lote_id' => $loteP1Id, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sede1Id,
            'turno_caja_id' => $turnoS1Id,
            'venta_id' => $ventaS2Id,
            'importe_centimos' => 1000,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-SEDE-CRUZADA',
        ])->assertStatus(422);

        $this->withToken($token)->getJson('/api/reportes/ventas?sede_id=999999')->assertStatus(422);
    }
}
