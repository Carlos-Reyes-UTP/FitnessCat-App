<?php

namespace Tests\Feature;

use App\Models\Personal;
use App\Models\PersonalSede;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityAutorizacionSedesRolesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_jerarquia_saas_administrador_gestiona_propietario_y_propietario_no_escala(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Owner Gym',
            'correo' => 'owner.roles@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Roles',
            'organizacion_identificador' => 'gym-roles-sec',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $organizacionId = $registro->json('organizaciones.0.organizacion.id');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $propietarioPersonalId = $registro->json('organizaciones.0.personal_id');

        // Crear un administrador SaaS directamente en BD para la organización
        $adminUsuario = Usuario::create([
            'nombre' => 'Admin SaaS',
            'correo' => 'admin.saas@fitnesscat.local',
            'contrasena' => 'AdminSaaS123!',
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

        // Propietario NO puede crear administrador ni otro propietario
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Falso Admin',
            'correo' => 'falso.admin@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'rol' => 'administrador',
            'sede_ids' => [$sedeId],
        ])->assertStatus(403);

        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Otro Propietario',
            'correo' => 'otro.prop@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'rol' => 'propietario',
            'sede_ids' => [$sedeId],
        ])->assertStatus(403);

        // Propietario SÍ puede crear un operador, pero NO puede promoverlo a administrador/propietario
        $operadorId = $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Op Uno',
            'correo' => 'op.roles@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'rol' => 'operador',
            'sede_ids' => [$sedeId],
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->putJson("/api/personal/{$operadorId}", [
            'rol' => 'administrador',
        ])->assertStatus(403);

        // Propietario NO puede modificar ni desactivar a un administrador SaaS
        $this->withToken($tokenPropietario)->putJson("/api/personal/{$adminPersonal->id}", [
            'rol' => 'operador',
        ])->assertStatus(403);

        $this->withToken($tokenPropietario)->patchJson("/api/personal/{$adminPersonal->id}/estado", [
            'activo' => false,
        ])->assertStatus(403);

        // Administrador SaaS SÍ puede crear, modificar y desactivar propietarios
        $tokenAdmin = $this->postJson('/api/auth/login', [
            'correo' => 'admin.saas@fitnesscat.local',
            'contrasena' => 'AdminSaaS123!',
        ])->assertOk()->json('token');

        $this->app['auth']->forgetGuards();

        $nuevoPropId = $this->withToken($tokenAdmin)->postJson('/api/personal', [
            'nombre' => 'Nuevo Propietario',
            'correo' => 'nuevo.prop@fitnesscat.local',
            'contrasena' => 'Clave1234!',
            'rol' => 'propietario',
            'sede_ids' => [$sedeId],
        ])->assertCreated()->json('id');

        $this->withToken($tokenAdmin)->patchJson("/api/personal/{$nuevoPropId}/estado", [
            'activo' => false,
        ])->assertOk();

        $this->withToken($tokenAdmin)->patchJson("/api/personal/{$propietarioPersonalId}/estado", [
            'activo' => false,
        ])->assertOk();
    }

    public function test_operador_solo_opera_y_consulta_en_su_sede_asignada(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Propietario Sedes',
            'correo' => 'prop.sedes@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym MultiSede',
            'organizacion_identificador' => 'gym-multisede-sec',
            'sede_codigo' => 'CEN',
            'sede_nombre' => 'Sede Central',
        ])->assertCreated();

        $tokenPropietario = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');

        $sedeNorteId = $this->withToken($tokenPropietario)->postJson('/api/sedes', [
            'codigo' => 'NOR',
            'nombre' => 'Sede Norte',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');

        // Preparar socio, producto, lote, stock y turno/venta en Sede Norte
        $socioId = $this->withToken($tokenPropietario)->postJson('/api/socios', [
            'numero_socio' => 'SOC-SEDE-01',
            'nombre_completo' => 'Socio Prueba',
        ])->assertCreated()->json('id');

        $productoId = $this->withToken($tokenPropietario)->postJson('/api/productos', [
            'sku' => 'SKU-SEDE-01',
            'nombre' => 'Bebida Test',
            'precio_centimos' => 500,
        ])->assertCreated()->json('id');

        $loteId = $this->withToken($tokenPropietario)->postJson("/api/productos/{$productoId}/lotes", [
            'codigo' => 'LOT-SEDE-01',
        ])->assertCreated()->json('id');

        $this->withToken($tokenPropietario)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'producto_id' => $productoId,
            'lote_id' => $loteId,
            'tipo' => 'apertura',
            'variacion' => 10,
            'clave_solicitud' => 'INV-NORTE-01',
        ])->assertCreated();

        $turnoNorteId = $this->withToken($tokenPropietario)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeNorteId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        $ventaNorteId = $this->withToken($tokenPropietario)->postJson('/api/ventas', [
            'sede_id' => $sedeNorteId,
            'turno_caja_id' => $turnoNorteId,
            'clave_solicitud' => 'VTA-NORTE-01',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        // Crear operador asignado SOLO a Sede Central
        $this->withToken($tokenPropietario)->postJson('/api/personal', [
            'nombre' => 'Operador Central',
            'correo' => 'op.central@fitnesscat.local',
            'contrasena' => 'Operador123!',
            'rol' => 'operador',
            'sede_ids' => [$sedeCentralId],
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
            'apertura_centimos' => 1000,
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson("/api/caja/turnos/{$turnoNorteId}/cerrar", [
            'conteo_centimos' => 5000,
        ])->assertStatus(403);

        $this->withToken($tokenOperador)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeNorteId,
            'producto_id' => $productoId,
            'lote_id' => $loteId,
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

        // 5. Reutilizar clave_solicitud de Sede Norte enviando sedeCentralId también se bloquea con 403
        $this->withToken($tokenOperador)->postJson('/api/ventas', [
            'sede_id' => $sedeCentralId,
            'turno_caja_id' => $turnoNorteId,
            'clave_solicitud' => 'VTA-NORTE-01',
            'items' => [
                ['producto_id' => $productoId, 'lote_id' => $loteId, 'cantidad' => 1],
            ],
        ])->assertStatus(403);
    }
}
