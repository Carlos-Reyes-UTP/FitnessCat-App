<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WebIdempotencyTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_reintentos_no_duplican_stock_venta_ni_cobro(): void
    {
        $org = $this->registrarPropietario('reintento');
        $pv = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->post('/productos', ['nombre' => 'Agua', 'sku' => 'AGUA', 'precio' => '2.50'])->assertSessionHas('exito');
        $id = DB::table('productos')->where('organizacion_id', $org->id)->value('id');
        $mov = ['almacen_id' => $pv->almacen_id, 'producto_id' => $id, 'tipo' => 'ingreso', 'cantidad' => 10, 'clave_solicitud' => 'mov-1'];
        $this->post('/inventario/movimientos', $mov)->assertSessionHas('exito');
        $this->post('/inventario/movimientos', $mov)->assertSessionHas('exito');
        $this->post('/inventario/movimientos', array_replace($mov, ['cantidad' => 4]))->assertSessionHasErrors('clave_solicitud');
        $this->assertSame(10, DB::table('existencias')->where('producto_id', $id)->value('cantidad'));
        $this->post('/caja/abrir', ['sede_id' => $pv->sede_id, 'punto_venta_id' => $pv->id, 'apertura' => '5.00'])->assertSessionHas('exito');
        $turno = DB::table('turnos_caja')->where('organizacion_id', $org->id)->value('id');
        $this->getJson("/buscar/productos?turno_caja_id={$turno}&sku=AGUA")->assertOk()->assertJsonPath('data.0.stock', 10);
        $venta = ['turno_caja_id' => $turno, 'metodo' => 'Efectivo', 'items' => [['producto_id' => $id, 'cantidad' => 2]], 'clave_solicitud' => 'venta-1'];
        $fallida = $venta;
        $fallida['items'][0]['cantidad'] = 20;
        $this->post('/pos/vender', $fallida)->assertSessionHas('error');
        $this->assertDatabaseMissing('solicitudes_idempotentes', ['organizacion_id' => $org->id, 'clave' => 'venta-1']);
        $this->post('/pos/vender', $venta)->assertSessionHas('exito');
        $ventaId = DB::table('ventas')->where('organizacion_id', $org->id)->value('id');
        $this->post('/pos/vender', $venta)
            ->assertRedirect("/pos?turno_id={$turno}")
            ->assertSessionHas('ultima_venta.id', $ventaId);
        $this->assertSame(1, DB::table('ventas')->where('organizacion_id', $org->id)->count());
        $this->assertSame(8, DB::table('existencias')->where('producto_id', $id)->value('cantidad'));
        $this->assertSame(1, DB::table('pagos')->where('venta_id', $ventaId)->count());
        DB::table('pagos')->where('venta_id', $ventaId)->delete();
        $pago = ['turno_caja_id' => $turno, 'metodo' => 'Efectivo', 'documento' => "venta:{$ventaId}", 'clave_solicitud' => 'pago-1'];
        $this->post('/pagos', $pago)->assertSessionHas('exito');
        $this->post('/pagos', $pago)->assertSessionHas('exito');
        $this->post('/pagos', array_replace($pago, ['metodo' => 'Tarjeta']))->assertSessionHasErrors('clave_solicitud');
        $this->assertSame(1, DB::table('pagos')->where('venta_id', $ventaId)->count());
        $this->assertSame(500, DB::table('pagos')->where('venta_id', $ventaId)->value('importe_centimos'));
    }
}
