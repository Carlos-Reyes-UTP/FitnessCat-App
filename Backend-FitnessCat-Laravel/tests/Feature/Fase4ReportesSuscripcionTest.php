<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Fase4ReportesSuscripcionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_reportes_y_suscripcion_saas(): void
    {
        // 1. Ofertas comerciales cargadas del SQL inicial
        $ofertas = $this->getJson('/api/ofertas-comerciales')->assertOk();
        $ofertaLocal = collect($ofertas->json())->firstWhere('modalidad', 'local');
        $this->assertNotNull($ofertaLocal);

        // 2. Setup organización
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Elena Dueña',
            'correo' => 'elena.fase4@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Fase 4',
            'organizacion_identificador' => 'gym-fase-4',
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        // 3. Dashboard resumen y reporte de ventas
        $this->withToken($token)
            ->getJson('/api/dashboard/resumen')
            ->assertOk()
            ->assertJsonStructure([
                'fecha',
                'socios_activos',
                'membresias_vigentes',
                'accesos_hoy' => ['permitidos', 'rechazados'],
                'turnos_abiertos',
                'ventas_hoy' => ['cantidad', 'total_centimos'],
                'productos_bajo_minimo',
            ]);

        $this->withToken($token)
            ->getJson('/api/reportes/ventas')
            ->assertOk()
            ->assertJsonStructure([
                'rango' => ['desde', 'hasta'],
                'ingresos_totales_centimos',
                'total_transacciones',
                'por_categoria',
                'top_productos',
                'tendencia_diaria',
            ]);

        // La emisión y el registro de pagos requieren autorización de la central.
        config(['fitnesscat.modalidad' => 'nube', 'fitnesscat.administradores' => [$registro->json('usuario.id')]]);

        // 4. Crear contrato local, registrar periodo y emitir licencia local
        $contratoId = $this->withToken($token)
            ->postJson('/api/suscripcion/contratos', [
                'modalidad' => 'local',
                'sede_id' => $sedeId,
                'oferta_inicial_id' => $ofertaLocal['id'],
            ])
            ->assertCreated()
            ->json('id');

        $this->withToken($token)
            ->postJson("/api/suscripcion/contratos/{$contratoId}/periodos", [
                'oferta_id' => $ofertaLocal['id'],
                'fecha_inicio' => '2027-06-01',
                'fin_exclusivo' => '2027-07-01',
                'dia_facturacion' => 1,
                'comprobante' => 'COMP-TEST-001',
            ])
            ->assertCreated();

        $this->withToken($token)
            ->postJson("/api/suscripcion/contratos/{$contratoId}/licencia-local", [
                'identificador_instalacion' => 'PC-FASE4-01',
                'numero_version' => 1,
            ])
            ->assertCreated()
            ->assertJsonPath('identificador_instalacion', 'PC-FASE4-01');

        $this->withToken($token)
            ->getJson('/api/suscripcion/contratos')
            ->assertOk()
            ->assertJsonPath('data.0.licencia_local.identificador_instalacion', 'PC-FASE4-01');
    }
}
