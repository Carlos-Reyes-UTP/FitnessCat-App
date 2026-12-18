<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\OfertaComercial;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Fase2SociosMembresiasAccesoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_socios_planes_membresias_qr_y_control_de_acceso(): void
    {
        $ofertaProNube = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        // 1. Crear organización con sede Central y sede Norte
        $registro = $this->registrarApiVerificado([
            'nombre' => 'Ana Admin',
            'correo' => 'ana.fase2@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Fase 2',
            'organizacion_identificador' => 'gym-fase-2',
            'sede_codigo' => 'CEN',
            'sede_nombre' => 'Sede Central',
            'oferta_id' => $ofertaProNube->id,
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeCentralId = $registro->json('organizaciones.0.sedes.0.id');

        $sedeNorteId = $this->withToken($token)
            ->postJson('/api/sedes', [
                'codigo' => 'NOR',
                'nombre' => 'Sede Norte',
                'zona_horaria' => 'America/Lima',
            ])
            ->assertCreated()
            ->json('id');

        // 2. Crear socio y generar su QR
        $socio = $this->withToken($token)
            ->postJson('/api/socios', [
                'numero_socio' => 'SOC-001',
                'nombre_completo' => 'Lucía Vega',
                'correo' => 'lucia@example.local',
            ])
            ->assertCreated();

        $socioId = $socio->json('id');

        $qrResponse = $this->withToken($token)->get("/api/socios/{$socioId}/qr");
        $qrResponse->assertOk();
        $this->assertStringContainsString('image/png', (string) $qrResponse->headers->get('Content-Type'));

        // 3. Crear plan mensual (S/ 80.00 = 8000 céntimos)
        $plan = $this->withToken($token)
            ->postJson('/api/planes', [
                'nombre' => 'Mensualidad Full',
                'duracion' => 1,
                'unidad' => 'mes',
                'precio_centimos' => 8000,
            ])
            ->assertCreated();

        $planId = $plan->json('id');

        // 4. Registrar membresía solo para Sede Central (idempotente)
        $membresia = $this->withToken($token)
            ->postJson('/api/membresias', [
                'sede_id' => $sedeCentralId,
                'socio_id' => $socioId,
                'plan_id' => $planId,
                'clave_solicitud' => 'MEM-TEST-001',
                'sede_ids' => [$sedeCentralId],
            ])
            ->assertCreated()
            ->assertJsonPath('precio_centimos', 8000);

        $membresiaId = $membresia->json('id');
        $this->abonarParaIngreso($membresiaId);

        // Reintento idempotente con la misma clave_solicitud devuelve la misma membresía
        $this->withToken($token)
            ->postJson('/api/membresias', [
                'sede_id' => $sedeCentralId,
                'socio_id' => $socioId,
                'plan_id' => $planId,
                'clave_solicitud' => 'MEM-TEST-001',
            ])
            ->assertOk()
            ->assertJsonPath('id', $membresiaId);

        // 5. Acceso permitido en Sede Central y rechazado en Sede Norte
        $this->withToken($token)
            ->postJson('/api/accesos/registrar', [
                'sede_id' => $sedeCentralId,
                'socio_id' => $socioId,
                'clave_solicitud' => 'ACC-TEST-001',
            ])
            ->assertCreated()
            ->assertJsonPath('resultado', 'permitido')
            ->assertJsonPath('membresia_id', $membresiaId);

        $this->withToken($token)
            ->postJson('/api/accesos/registrar', [
                'sede_id' => $sedeNorteId,
                'socio_id' => $socioId,
                'clave_solicitud' => 'ACC-TEST-002',
            ])
            ->assertCreated()
            ->assertJsonPath('resultado', 'rechazado')
            ->assertJsonPath('motivo', 'Sede no incluida');

        // 6. Cancelar membresía y verificar acceso rechazado por falta de membresía vigente
        $this->withToken($token)
            ->patchJson("/api/membresias/{$membresiaId}/cancelar")
            ->assertOk();

        $this->withToken($token)
            ->postJson('/api/accesos/registrar', [
                'sede_id' => $sedeCentralId,
                'socio_id' => $socioId,
                'clave_solicitud' => 'ACC-TEST-003',
            ])
            ->assertCreated()
            ->assertJsonPath('resultado', 'rechazado')
            ->assertJsonPath('motivo', 'Sin membresía vigente');
    }
}
