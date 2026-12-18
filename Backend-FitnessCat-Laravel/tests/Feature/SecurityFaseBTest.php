<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFaseBTest extends TestCase
{
    use DatabaseTransactions, LeeInvitaciones;

    public function test_desactivar_personal_sin_otras_organizaciones_revoca_tokens_sanctum(): void
    {
        $registro = $this->registrarApiVerificado([
            'nombre' => 'Dueño Revocacion',
            'correo' => 'dueno.rev@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Revocacion',
            'organizacion_identificador' => 'gym-rev-sec',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $rolRecep = collect($this->withToken($tokenPropietario)->getJson('/api/roles')->assertOk()->json('data'))
            ->firstWhere('nombre', 'Recepcionista');

        $operadorPersonalId = $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Operador Unico',
            'correo' => 'op.rev@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeId],
            ],
        ])->assertCreated()->json('id');

        $tokenOperador = $this->postJson('/api/auth/login', [
            'correo' => 'op.rev@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenOperador)->getJson('/api/auth/me')->assertOk();

        // Propietario desactiva al empleado
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPropietario)
            ->patchJson("/api/personal/{$operadorPersonalId}/estado", ['activo' => false])
            ->assertOk();

        // Su token Sanctum queda revocado inmediatamente incluso en /api/auth/me
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenOperador)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_desactivar_personal_mantiene_tokens_si_conserva_otra_organizacion_activa(): void
    {
        $org1 = $this->registrarApiVerificado([
            'nombre' => 'Dueño Uno',
            'correo' => 'dueno1.multi@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Multi 1',
            'organizacion_identificador' => 'gym-multi-1',
        ])->assertCreated();

        $org2 = $this->registrarApiVerificado([
            'nombre' => 'Dueño Dos',
            'correo' => 'dueno2.multi@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Multi 2',
            'organizacion_identificador' => 'gym-multi-2',
        ])->assertCreated();

        $tokenDue1 = $org1->json('token');
        $org1Id = $org1->json('organizaciones.0.organizacion.id');
        $sede1Id = $org1->json('organizaciones.0.sedes.0.id');

        $tokenDue2 = $org2->json('token');
        $org2Id = $org2->json('organizaciones.0.organizacion.id');
        $sede2Id = $org2->json('organizaciones.0.sedes.0.id');

        $rolRecep1 = collect($this->withToken($tokenDue1)->getJson('/api/roles')->assertOk()->json('data'))
            ->firstWhere('nombre', 'Recepcionista');

        $opOrg1Id = $this->withToken($tokenDue1)->postJson('/api/personal', [
            'nombre' => 'Op Compartido',
            'correo' => 'op.multi@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolRecep1['id'], 'sede_id' => $sede1Id],
            ],
        ])->assertCreated()->json('id');

        $this->app['auth']->forgetGuards();
        $rolRecep2 = collect($this->withToken($tokenDue2)->getJson('/api/roles')->assertOk()->json('data'))
            ->firstWhere('nombre', 'Recepcionista');

        $this->withToken($tokenDue2)->postJson('/api/personal/invitaciones', [
            'correo' => 'op.multi@fitnesscat.local',
            'asignaciones' => [
                ['rol_id' => $rolRecep2['id'], 'sede_id' => $sede2Id],
            ],
        ])->assertCreated();

        $this->postJson('/api/invitaciones/aceptar', [
            'token' => $this->token('op.multi@fitnesscat.local'),
            'contrasena_actual' => 'Operador9!',
        ])->assertOk();

        $tokenOp = $this->postJson('/api/auth/login', [
            'correo' => 'op.multi@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        // Desactivar en Org 1
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenDue1)
            ->patchJson("/api/personal/{$opOrg1Id}/estado", ['activo' => false])
            ->assertOk();

        // Sigue autenticado en /me y con acceso en Org 2, pero bloqueado en Org 1
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenOp)->getJson('/api/auth/me')->assertOk();
        $this->withToken($tokenOp)->withHeader('X-Organizacion-Id', (string) $org2Id)->getJson('/api/sedes')->assertOk();
        $this->withToken($tokenOp)->withHeader('X-Organizacion-Id', (string) $org1Id)->getJson('/api/sedes')->assertStatus(403);
    }

    public function test_sobrescribir_precios_requiere_permiso_precios_cambiar(): void
    {
        $registro = $this->registrarApiVerificado([
            'nombre' => 'Dueño Precios',
            'correo' => 'dueno.precios@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Precios',
            'organizacion_identificador' => 'gym-precios-sec',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $almacenId = $registro->json('organizaciones.0.sedes.0.almacenes.0.id');
        $puntoVentaId = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        $socioId = $this->withToken($tokenPropietario)->postJson('/api/socios', [
            'numero_socio' => 'SOC-PRC-01',
            'nombre_completo' => 'Cliente Precios',
        ])->assertCreated()->json('id');

        $planId = $this->withToken($tokenPropietario)->postJson('/api/planes', [
            'nombre' => 'Plan Mensual',
            'duracion' => 1,
            'unidad' => 'mes',
            'precio_centimos' => 10000,
        ])->assertCreated()->json('id');

        $productoId = $this->withToken($tokenPropietario)->postJson('/api/productos', [
            'sku' => 'SKU-PRC-01',
            'nombre' => 'Proteína',
            'precio_centimos' => 5000,
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->putJson("/api/puntos-venta/{$puntoVentaId}/productos", [
            'producto_ids' => [$productoId],
        ])->assertOk();

        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeId,
            'almacen_id' => $almacenId,
            'producto_id' => $productoId,
            'tipo' => 'apertura',
            'variacion' => 20,
            'clave_solicitud' => 'INV-PRC-01',
        ])->assertCreated();

        $turnoId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $puntoVentaId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        $roles = collect($this->withToken($tokenPropietario)->getJson('/api/roles')->assertOk()->json('data'));
        $rolRecep = $roles->firstWhere('nombre', 'Recepcionista');
        $rolVendedor = $roles->firstWhere('nombre', 'Vendedor');
        $rolAdmin = $roles->firstWhere('nombre', 'Administrador');

        // Empleado con roles Recepcionista + Vendedor (NO tiene `precios.cambiar`)
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Vendedor Recep',
            'correo' => 'vendedor.precios@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'asignaciones' => [
                ['rol_id' => $rolRecep['id'], 'sede_id' => $sedeId],
                ['rol_id' => $rolVendedor['id'], 'sede_id' => $sedeId],
            ],
        ])->assertCreated();

        // Administrador de sede (SÍ tiene `precios.cambiar` según matriz v4)
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Admin Precios',
            'correo' => 'admin.precios@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
            'asignaciones' => [
                ['rol_id' => $rolAdmin['id'], 'sede_id' => $sedeId],
            ],
        ])->assertCreated();

        $tokenVendedor = $this->postJson('/api/auth/login', [
            'correo' => 'vendedor.precios@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.precios@fitnesscat.local',
            'contrasena' => 'AdminGym9!',
        ])->assertOk()->json('token');

        // 1. Vendedor/Recepcionista NO puede sobrescribir precios (403)
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenVendedor)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-OP-OVERRIDE',
            'items' => [
                ['producto_id' => $productoId, 'cantidad' => 1, 'precio_unitario_centimos' => 1],
            ],
        ])->assertStatus(403);

        $this->withToken($tokenVendedor)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'precio_centimos' => 0,
            'clave_solicitud' => 'MEM-OP-OVERRIDE',
        ])->assertStatus(403);

        // Pero SÍ puede vender y registrar membresías con el precio oficial de catálogo
        $this->withToken($tokenVendedor)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-OP-CATALOGO',
            'items' => [
                ['producto_id' => $productoId, 'cantidad' => 1],
            ],
        ])->assertCreated()->assertJsonPath('total_centimos', 5000);

        $this->withToken($tokenVendedor)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'clave_solicitud' => 'MEM-OP-CATALOGO',
        ])->assertCreated()->assertJsonPath('precio_centimos', 10000);

        // 2. Administrador (posee `precios.cambiar`) y Propietario SÍ pueden sobrescribir precios
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAdmin)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-ADM-OVERRIDE',
            'items' => [
                ['producto_id' => $productoId, 'cantidad' => 1, 'precio_unitario_centimos' => 4500],
            ],
        ])->assertCreated()->assertJsonPath('total_centimos', 4500);

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPropietario)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'precio_centimos' => 8500,
            'clave_solicitud' => 'MEM-PROP-OVERRIDE',
        ])->assertCreated()->assertJsonPath('precio_centimos', 8500);
    }
}
