<?php

namespace Tests\Feature;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WebFase4Test extends TestCase
{
    use DatabaseTransactions;

    private function registrarPropietario(string $sufijo = 'f4'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'profesional')->firstOrFail();

        $this->registrarWebVerificado([
            'nombre' => "Owner {$sufijo}",
            'correo' => "owner.{$sufijo}@fitnesscat.local",
            'contrasena' => 'Secreto123!',
            'contrasena_confirmation' => 'Secreto123!',
            'organizacion_nombre' => "Gym {$sufijo}",
            'organizacion_identificador' => "gym-{$sufijo}",
            'sede_nombre' => 'Sede Centro',
            'sede_codigo' => 'CEN',
            'oferta_id' => $oferta->id,
        ])->assertRedirect('/dashboard');

        return Organizacion::where('identificador', "gym-{$sufijo}")->firstOrFail();
    }

    public function test_categorias_y_productos_se_crean_y_actualizan(): void
    {
        $org = $this->registrarPropietario('cat');

        $this->get('/categorias')->assertOk();
        $this->post('/categorias', ['nombre' => 'Bebidas'])->assertRedirect()->assertSessionHas('exito');
        $cat = Categoria::where('organizacion_id', $org->id)->where('nombre', 'Bebidas')->firstOrFail();

        $this->put("/categorias/{$cat->id}", ['nombre' => 'Bebidas Frías'])->assertRedirect()->assertSessionHas('exito');
        $this->assertSame('Bebidas Frías', $cat->fresh()->nombre);

        $this->get('/productos')->assertOk();
        $this->post('/productos', [
            'sku' => 'AG500',
            'nombre' => 'Agua 500 ml',
            'categoria_id' => $cat->id,
            'precio' => '3.50',
        ])->assertRedirect()->assertSessionHas('exito');

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'AG500')->firstOrFail();
        $this->assertSame(350, $prod->precio_centimos);

        $this->patch("/productos/{$prod->id}/estado")->assertRedirect()->assertSessionHas('exito');
        $this->assertNotNull($prod->fresh()->retirado_en);
    }

    public function test_caja_pos_ventas_pagos_y_devoluciones_funcionan(): void
    {
        $org = $this->registrarPropietario('pos');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();
        $pv = PuntoVenta::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'PR1',
            'nombre' => 'Proteína',
            'precio' => '25.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'PR1')->firstOrFail();

        Existencia::create([
            'organizacion_id' => $org->id,
            'sede_id' => $sede->id,
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 10,
            'minimo' => 2,
        ]);

        // Sin turno abierto, /pos muestra aviso
        $this->get('/pos')->assertOk()->assertSee('No hay turno de caja abierto');

        // Abrir turno de caja
        $this->post('/caja/abrir', [
            'sede_id' => $sede->id,
            'punto_venta_id' => $pv->id,
            'apertura' => '100.00',
        ])->assertRedirect()->assertSessionHas('exito');

        $turno = TurnoCaja::where('organizacion_id', $org->id)->whereNull('cerrado_en')->firstOrFail();

        $this->get('/pos')->assertOk()->assertSee('Ticket de venta');

        // Vender 2 unidades
        $res = $this->post('/pos/vender', [
            'turno_caja_id' => $turno->id,
            'metodo' => 'Efectivo',
            'items' => [
                ['producto_id' => $prod->id, 'cantidad' => 2],
            ],
        ]);
        $res->assertRedirect();
        $this->assertNull(session('error'), (string) session('error'));
        $res->assertSessionHasNoErrors()->assertSessionHas('exito');

        $venta = Venta::where('organizacion_id', $org->id)->firstOrFail();
        $this->assertSame(5000, $venta->total_centimos);
        $this->assertSame(8, Existencia::where('producto_id', $prod->id)->value('cantidad'));

        $this->get('/ventas')->assertOk()->assertSee("Ticket #{$venta->id}");
        $this->get("/ventas/{$venta->id}")->assertOk()->assertSee('Proteína');
        $this->get('/pagos')->assertOk()->assertSee("Venta #{$venta->id}");

        $pago = Pago::where('organizacion_id', $org->id)->where('venta_id', $venta->id)->firstOrFail();

        // Devolución sobre el pago
        $this->get('/devoluciones')->assertOk();
        $this->post('/devoluciones', [
            'turno_caja_id' => $turno->id,
            'pago_id' => $pago->id,
            'motivo' => 'Cambio de opinión',
        ])->assertRedirect()->assertSessionHas('exito');

        // Anular venta revierte el stock a 10
        $this->patch("/ventas/{$venta->id}/anular")->assertRedirect()->assertSessionHas('exito');
        $this->assertSame(10, Existencia::where('producto_id', $prod->id)->value('cantidad'));

        // Cerrar turno
        $this->post("/caja/{$turno->id}/cerrar", [
            'conteo' => '150.00', 'observacion' => 'Sobrante tras devolución',
        ])->assertRedirect()->assertSessionHas('exito');

        $this->assertNotNull($turno->fresh()->cerrado_en);
    }
}
