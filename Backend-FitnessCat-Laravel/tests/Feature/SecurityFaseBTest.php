<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\PersonalSede;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityFaseBTest extends TestCase
{
    use DatabaseTransactions;

    public function test_desactivar_personal_sin_otras_organizaciones_revoca_tokens_sanctum(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Revocacion',
            'correo' => 'dueno.rev@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Revocacion',
            'organizacion_identificador' => 'gym-rev-sec',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        $operadorPersonalId = $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Operador Unico',
            'correo' => 'op.rev@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'rol' => 'operador',
            'sede_ids' => [$sedeId],
        ])->assertCreated()->json('id');

        $tokenOperador = $this->postJson('/api/auth/login', [
            'correo' => 'op.rev@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenOperador)->getJson('/api/auth/me')->assertOk();

        // Propietario desactiva al operador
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
        $org1 = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Uno',
            'correo' => 'dueno1.multi@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Multi 1',
            'organizacion_identificador' => 'gym-multi-1',
        ])->assertCreated();

        $org2 = $this->postJson('/api/auth/register-organizacion', [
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

        // Mismo operador pertenece a Org 1 y Org 2
        $opOrg1Id = $this->withToken($tokenDue1)->postJson('/api/personal', [
            'nombre' => 'Op Compartido',
            'correo' => 'op.multi@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'rol' => 'operador',
            'sede_ids' => [$sede1Id],
        ])->assertCreated()->json('id');

        $this->app['auth']->forgetGuards();
        $this->withToken($tokenDue2)->postJson('/api/personal', [
            'nombre' => 'Op Compartido',
            'correo' => 'op.multi@fitnesscat.local',
            'rol' => 'operador',
            'sede_ids' => [$sede2Id],
        ])->assertCreated();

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

    public function test_solo_propietario_puede_sobrescribir_precios_en_ventas_y_membresias(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Precios',
            'correo' => 'dueno.precios@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Precios',
            'organizacion_identificador' => 'gym-precios-sec',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $organizacionId = $registro->json('organizaciones.0.organizacion.id');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        // Setup socio, plan, producto, lote, stock y turno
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

        $loteId = $this->withToken($tokenPropietario)->postJson("/api/productos/{$productoId}/lotes", [
            'codigo' => 'LOT-PRC-01',
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeId,
            'producto_id' => $productoId,
            'lote_id' => $loteId,
            'tipo' => 'apertura',
            'variacion' => 20,
            'clave_solicitud' => 'INV-PRC-01',
        ])->assertCreated();

        $turnoId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        // Crear operador y administrador SaaS
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Op Precios',
            'correo' => 'op.precios@fitnesscat.local',
            'contrasena' => 'Operador9!',
            'rol' => 'operador',
            'sede_ids' => [$sedeId],
        ])->assertCreated();

        $adminUsuario = Usuario::create([
            'nombre' => 'Admin Precios',
            'correo' => 'admin.precios@fitnesscat.local',
            'contrasena' => 'AdminSaaS9!',
        ]);
        $adminPersonal = Personal::create([
            'organizacion_id' => $organizacionId,
            'usuario_id' => $adminUsuario->id,
            'rol' => 'administrador',
        ]);
        PersonalSede::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'personal_id' => $adminPersonal->id,
        ]);

        $tokenOperador = $this->postJson('/api/auth/login', [
            'correo' => 'op.precios@fitnesscat.local',
            'contrasena' => 'Operador9!',
        ])->assertOk()->json('token');

        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.precios@fitnesscat.local',
            'contrasena' => 'AdminSaaS9!',
        ])->assertOk()->json('token');

        // 1. Operador NO puede sobrescribir precios en ventas ni membresías
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenOperador)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-OP-OVERRIDE',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1, 'precio_unitario_centimos' => 1],
            ],
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'precio_centimos' => 0,
            'clave_solicitud' => 'MEM-OP-OVERRIDE',
        ])->assertStatus(403);

        // Operador SÍ puede vender y registrar membresía usando el precio de catálogo
        $this->withToken($tokenOperador)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-OP-CATALOGO',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertCreated()->assertJsonPath('total_centimos', 5000);

        $this->withToken($tokenOperador)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'clave_solicitud' => 'MEM-OP-CATALOGO',
        ])->assertCreated()->assertJsonPath('precio_centimos', 10000);

        // 2. Administrador SaaS tampoco puede sobrescribir precios del gimnasio
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenAdmin)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-ADM-OVERRIDE',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1, 'precio_unitario_centimos' => 100],
            ],
        ])->assertStatus(403);

        $this->withToken($tokenAdmin)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'precio_centimos' => 100,
            'clave_solicitud' => 'MEM-ADM-OVERRIDE',
        ])->assertStatus(403);

        // 3. Propietario SÍ puede sobrescribir precios en ventas y membresías
        $this->app['auth']->forgetGuards();
        $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-PROP-OVERRIDE',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1, 'precio_unitario_centimos' => 4200],
            ],
        ])->assertCreated()->assertJsonPath('total_centimos', 4200);

        $this->withToken($tokenPropietario)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'precio_centimos' => 8500,
            'clave_solicitud' => 'MEM-PROP-OVERRIDE',
        ])->assertCreated()->assertJsonPath('precio_centimos', 8500);
    }
}
