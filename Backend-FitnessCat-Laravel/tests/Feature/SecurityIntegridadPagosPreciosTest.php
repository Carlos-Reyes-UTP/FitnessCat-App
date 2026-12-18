<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SecurityIntegridadPagosPreciosTest extends TestCase
{
    use DatabaseTransactions;

    public function test_pagos_exigen_importe_exacto_unico_y_rechazan_documentos_anulados_o_retirados(): void
    {
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Pagos',
            'correo' => 'dueno.pagos.int@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Pagos Integridad',
            'organizacion_identificador' => 'gym-pagos-int',
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $almacenId = $registro->json('organizaciones.0.sedes.0.almacenes.0.id');
        $puntoVentaId = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        $socioId = $this->withToken($token)->postJson('/api/socios', [
            'numero_socio' => 'SOC-PAG-01',
            'nombre_completo' => 'Socio Pagos',
        ])->assertCreated()->json('id');

        $planId = $this->withToken($token)->postJson('/api/planes', [
            'nombre' => 'Plan Mensual',
            'duracion' => 1,
            'unidad' => 'mes',
            'precio_centimos' => 8000,
        ])->assertCreated()->json('id');

        $prodId = $this->withToken($token)->postJson('/api/productos', [
            'sku' => 'SKU-PAG-01',
            'nombre' => 'Botella Agua',
            'precio_centimos' => 1000,
        ])->assertCreated()->json('id');

        $this->withToken($token)->putJson("/api/puntos-venta/{$puntoVentaId}/productos", [
            'producto_ids' => [$prodId],
        ])->assertOk();

        $this->withToken($token)->postJson('/api/inventario/movimientos', [
            'sede_id' => $sedeId,
            'almacen_id' => $almacenId,
            'producto_id' => $prodId,
            'tipo' => 'apertura',
            'variacion' => 10,
            'clave_solicitud' => 'INV-PAG-01',
        ])->assertCreated();

        $turnoId = $this->withToken($token)->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $sedeId,
            'punto_venta_id' => $puntoVentaId,
            'apertura_centimos' => 5000,
        ])->assertCreated()->json('id');

        // 1. Venta con pago embebido parcial o superior al total -> 422
        $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-PARCIAL',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 2],
            ],
            'pago' => ['metodo' => 'efectivo', 'importe_centimos' => 500],
        ])->assertStatus(422);

        $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-EXCESO',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 2],
            ],
            'pago' => ['metodo' => 'efectivo', 'importe_centimos' => 2500],
        ])->assertStatus(422);

        // 2. Venta sin pago embebido -> pago posterior exige importe exacto y único
        $ventaId = $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-SIN-PAGO',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'venta_id' => $ventaId,
            'importe_centimos' => 400,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-VTA-PARCIAL',
        ])->assertStatus(422);

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'venta_id' => $ventaId,
            'importe_centimos' => 1000,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-VTA-OK',
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'venta_id' => $ventaId,
            'importe_centimos' => 1000,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-VTA-DUP',
        ])->assertStatus(422);

        // 3. Venta anulada no puede ser pagada
        $ventaAnularId = $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-A-ANULAR',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertCreated()->json('id');

        $this->withToken($token)->patchJson("/api/ventas/{$ventaAnularId}/anular")->assertOk();

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'venta_id' => $ventaAnularId,
            'importe_centimos' => 1000,
            'metodo' => 'efectivo',
            'clave_solicitud' => 'PAG-VTA-ANULADA',
        ])->assertStatus(422);

        // 4. Membresía exige pago único exacto y bloquea membresía cancelada
        $membresiaId = $this->withToken($token)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'clave_solicitud' => 'MEM-PAG-01',
        ])->assertCreated()->json('id');

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'membresia_id' => $membresiaId,
            'importe_centimos' => 4000,
            'metodo' => 'yape',
            'clave_solicitud' => 'PAG-MEM-PARCIAL',
        ])->assertStatus(422);

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'membresia_id' => $membresiaId,
            'importe_centimos' => 8000,
            'metodo' => 'yape',
            'clave_solicitud' => 'PAG-MEM-OK',
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'membresia_id' => $membresiaId,
            'importe_centimos' => 8000,
            'metodo' => 'yape',
            'clave_solicitud' => 'PAG-MEM-DUP',
        ])->assertStatus(422);

        $membresiaCanceladaId = $this->withToken($token)->postJson('/api/membresias', [
            'sede_id' => $sedeId,
            'socio_id' => $socioId,
            'plan_id' => $planId,
            'clave_solicitud' => 'MEM-PAG-CANC',
        ])->assertCreated()->json('id');

        $this->withToken($token)->patchJson("/api/membresias/{$membresiaCanceladaId}/cancelar")->assertOk();

        $this->withToken($token)->postJson('/api/pagos', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'membresia_id' => $membresiaCanceladaId,
            'importe_centimos' => 8000,
            'metodo' => 'yape',
            'clave_solicitud' => 'PAG-MEM-CANC',
        ])->assertStatus(422);

        // 5. Producto retirado no puede venderse -> 422
        $this->withToken($token)->patchJson("/api/productos/{$prodId}/estado", ['activo' => false])->assertOk();

        $this->withToken($token)->postJson('/api/ventas', [
            'sede_id' => $sedeId,
            'turno_caja_id' => $turnoId,
            'clave_solicitud' => 'VTA-PROD-RETIRADO',
            'items' => [
                ['producto_id' => $prodId, 'cantidad' => 1],
            ],
        ])->assertStatus(422);
    }

    public function test_suscripcion_ignora_precios_enviados_por_cliente_y_usa_oferta_oficial(): void
    {
        $ofertas = $this->getJson('/api/ofertas-comerciales')->assertOk()->json();
        $ofertaLocal = collect($ofertas)->firstWhere('modalidad', 'local');
        $this->assertNotNull($ofertaLocal);

        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Dueño Suscripcion',
            'correo' => 'dueno.susc.precio@fitnesscat.local',
            'contrasena' => 'ClaveSegura9!',
            'organizacion_nombre' => 'Gym Susc Precio',
            'organizacion_identificador' => 'gym-susc-precio',
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');

        // La emisión y el registro de pagos requieren autorización de la central.
        config(['fitnesscat.modalidad' => 'nube', 'fitnesscat.administradores' => [$registro->json('usuario.id')]]);

        $contratoId = $this->withToken($token)->postJson('/api/suscripcion/contratos', [
            'modalidad' => 'local',
            'sede_id' => $sedeId,
            'oferta_inicial_id' => $ofertaLocal['id'],
        ])->assertCreated()->json('id');

        $periodo = $this->withToken($token)->postJson("/api/suscripcion/contratos/{$contratoId}/periodos", [
            'oferta_id' => $ofertaLocal['id'],
            'fecha_inicio' => '2027-08-01',
            'fin_exclusivo' => '2027-09-01',
            'dia_facturacion' => 1,
            'alta_centimos' => 0,
            'cuota_centimos' => 1,
            'comprobante' => 'COMP-PRECIO-001',
        ])->assertCreated();

        $periodo->assertJsonPath('alta_centimos', $ofertaLocal['alta_centimos'])
            ->assertJsonPath('cuota_centimos', $ofertaLocal['mensualidad_centimos']);
    }
}
