<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Fase3InventarioCajaVentasTest extends TestCase
{
    use DatabaseTransactions;

    public function test_flujo_productos_almacen_inventario_caja_ventas_pagos_y_devoluciones(): void
    {
        // 1. Setup organización (prueba gratuita Plus)
        $registro = $this->postJson('/api/auth/register-organizacion', [
            'nombre' => 'Luis Caja',
            'correo' => 'luis.fase3@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'organizacion_nombre' => 'Gym Fase 3',
            'organizacion_identificador' => 'gym-fase-3',
        ])->assertCreated();

        $token = $registro->json('token');
        $sedeId = $registro->json('organizaciones.0.sedes.0.id');
        $almacenId = $registro->json('organizaciones.0.sedes.0.almacenes.0.id');
        $puntoVentaId = $registro->json('organizaciones.0.sedes.0.puntos_venta.0.id');

        // 2. Crear categoría, producto y habilitarlo en el punto de venta
        $categoriaId = $this->withToken($token)
            ->postJson('/api/categorias', ['nombre' => 'Bebidas'])
            ->assertCreated()
            ->json('id');

        $productoId = $this->withToken($token)
            ->postJson('/api/productos', [
                'sku' => 'AG500-T',
                'nombre' => 'Agua 500 ml',
                'categoria_id' => $categoriaId,
                'precio_centimos' => 300,
            ])
            ->assertCreated()
            ->json('id');

        $this->withToken($token)
            ->putJson("/api/puntos-venta/{$puntoVentaId}/productos", [
                'producto_ids' => [$productoId],
            ])
            ->assertOk();

        // 3. Apertura de inventario (+10 unidades en almacén Principal con fecha_vencimiento opcional)
        $this->withToken($token)
            ->postJson('/api/inventario/movimientos', [
                'sede_id' => $sedeId,
                'almacen_id' => $almacenId,
                'producto_id' => $productoId,
                'tipo' => 'apertura',
                'variacion' => 10,
                'minimo' => 3,
                'fecha_vencimiento' => '2028-02-01',
                'clave_solicitud' => 'INV-TEST-001',
            ])
            ->assertCreated()
            ->assertJsonPath('existencia.cantidad', 10);

        // 4. Abrir turno de caja en el punto de venta
        $turnoId = $this->withToken($token)
            ->postJson('/api/caja/turnos/abrir', [
                'sede_id' => $sedeId,
                'punto_venta_id' => $puntoVentaId,
                'apertura_centimos' => 10000,
            ])
            ->assertCreated()
            ->json('id');

        // 5. Registrar venta de 2 unidades con pago incluido
        $venta = $this->withToken($token)
            ->postJson('/api/ventas', [
                'sede_id' => $sedeId,
                'turno_caja_id' => $turnoId,
                'punto_venta_id' => $puntoVentaId,
                'clave_solicitud' => 'VTA-TEST-001',
                'items' => [
                    [
                        'producto_id' => $productoId,
                        'cantidad' => 2,
                    ],
                ],
                'pago' => [
                    'metodo' => 'efectivo',
                    'importe_centimos' => 600,
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('total_centimos', 600);

        $ventaId = $venta->json('id');
        $pagoId = $venta->json('pagos.0.id');

        // Verificar que el stock bajó a 8
        $this->withToken($token)
            ->getJson("/api/inventario/existencias?sede_id={$sedeId}&producto_id={$productoId}")
            ->assertOk()
            ->assertJsonPath('data.0.cantidad', 8);

        // 6. Anular venta (revierte stock a 10) y registrar devolución del pago
        $this->withToken($token)
            ->patchJson("/api/ventas/{$ventaId}/anular")
            ->assertOk();

        $this->withToken($token)
            ->getJson("/api/inventario/existencias?sede_id={$sedeId}&producto_id={$productoId}")
            ->assertOk()
            ->assertJsonPath('data.0.cantidad', 10);

        $this->withToken($token)
            ->postJson('/api/devoluciones', [
                'turno_caja_id' => $turnoId,
                'pago_id' => $pagoId,
                'motivo' => 'Devolución total',
                'clave_solicitud' => 'DEV-TEST-001',
            ])
            ->assertCreated()
            ->assertJsonPath('pago_id', $pagoId);

        // 7. Cerrar turno de caja
        $this->withToken($token)
            ->postJson("/api/caja/turnos/{$turnoId}/cerrar", [
                'conteo_centimos' => 10000,
            ])
            ->assertOk()
            ->assertJsonPath('resumen.total_pagos_centimos', 600)
            ->assertJsonPath('resumen.total_devoluciones_centimos', 600);
    }
}
