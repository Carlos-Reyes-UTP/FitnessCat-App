<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WebFase5Test extends TestCase
{
    use DatabaseTransactions;

    private function registrarPropietario(string $nivel = 'profesional', string $sufijo = 'f5'): Organizacion
    {
        $oferta = OfertaComercial::where('modalidad', 'nube')->where('nivel', $nivel)->firstOrFail();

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

    public function test_existencias_lista_filtra_y_registra_apertura_ingreso_merma_y_ajuste(): void
    {
        $org = $this->registrarPropietario('profesional', 'f5a');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/categorias', ['nombre' => 'Suplementos'])->assertRedirect();
        $cat = Categoria::where('organizacion_id', $org->id)->where('nombre', 'Suplementos')->firstOrFail();

        $this->post('/productos', [
            'sku' => 'PROT-500',
            'nombre' => 'Proteína Whey',
            'categoria_id' => $cat->id,
            'precio' => '120.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'PROT-500')->firstOrFail();

        $this->get('/inventario')->assertOk();
        $this->get('/inventario/movimientos/nuevo')->assertOk();

        // Apertura (+10, mínimo 5)
        $this->post('/inventario/movimientos', [
            'tipo' => 'apertura',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 10,
            'minimo' => 5,
            'fecha_vencimiento' => '2028-05-01',
        ])->assertRedirect('/inventario')->assertSessionHas('exito');

        $existencia = Existencia::where('organizacion_id', $org->id)
            ->where('almacen_id', $almacen->id)
            ->where('producto_id', $prod->id)
            ->firstOrFail();
        $this->assertSame(10, $existencia->cantidad);
        $this->assertSame(5, $existencia->minimo);

        // Ingreso (+4 -> 14)
        $this->post('/inventario/movimientos', [
            'tipo' => 'ingreso',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 4,
        ])->assertRedirect('/inventario')->assertSessionHas('exito');
        $this->assertSame(14, $existencia->fresh()->cantidad);

        // Merma (-10 -> 4, bajo mínimo)
        $this->post('/inventario/movimientos', [
            'tipo' => 'merma',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 10,
            'nota' => 'Envases dañados',
        ])->assertRedirect('/inventario')->assertSessionHas('exito');
        $this->assertSame(4, $existencia->fresh()->cantidad);

        $this->get('/inventario?bajo_minimo=1')
            ->assertOk()
            ->assertSee('Proteína Whey')
            ->assertSee('Bajo stock');

        $this->get('/inventario?q=PROT-500')
            ->assertOk()
            ->assertSee('Proteína Whey');

        // Ajuste sin nota debe fallar validación
        $this->from('/inventario/movimientos/nuevo')
            ->post('/inventario/movimientos', [
                'tipo' => 'ajuste',
                'sentido' => 'salida',
                'almacen_id' => $almacen->id,
                'producto_id' => $prod->id,
                'cantidad' => 1,
                'nota' => '',
            ])
            ->assertRedirect('/inventario/movimientos/nuevo')
            ->assertSessionHasErrors('nota');
        $this->assertSame(4, $existencia->fresh()->cantidad);

        // Ajuste con nota (+3 -> 7)
        $this->post('/inventario/movimientos', [
            'tipo' => 'ajuste',
            'sentido' => 'entrada',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 3,
            'nota' => 'Conteo físico',
        ])->assertRedirect('/inventario')->assertSessionHas('exito');
        $this->assertSame(7, $existencia->fresh()->cantidad);

        // Salida mayor al stock disponible debe rechazarse con mensaje claro
        $this->from('/inventario/movimientos/nuevo')
            ->post('/inventario/movimientos', [
                'tipo' => 'merma',
                'almacen_id' => $almacen->id,
                'producto_id' => $prod->id,
                'cantidad' => 50,
            ])
            ->assertRedirect('/inventario/movimientos/nuevo')
            ->assertSessionHas('error');
        $this->assertSame(7, $existencia->fresh()->cantidad);
    }

    public function test_bitacora_movimientos_filtra_por_tipo_y_enlaza_a_venta_origen(): void
    {
        $org = $this->registrarPropietario('profesional', 'f5b');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();
        $pv = PuntoVenta::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'AG-POS',
            'nombre' => 'Agua POS',
            'precio' => '4.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'AG-POS')->firstOrFail();

        $this->post('/inventario/movimientos', [
            'tipo' => 'apertura',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 10,
            'minimo' => 2,
        ])->assertRedirect('/inventario');

        $this->post('/caja/abrir', [
            'sede_id' => $sede->id,
            'punto_venta_id' => $pv->id,
            'apertura' => '50.00',
        ])->assertRedirect();

        $turno = TurnoCaja::where('organizacion_id', $org->id)->whereNull('cerrado_en')->firstOrFail();

        $this->post('/pos/vender', [
            'turno_caja_id' => $turno->id,
            'metodo' => 'Efectivo',
            'items' => [
                ['producto_id' => $prod->id, 'cantidad' => 2],
            ],
        ])->assertRedirect()->assertSessionHas('exito');

        $venta = Venta::where('organizacion_id', $org->id)->firstOrFail();
        $this->assertSame(8, Existencia::where('producto_id', $prod->id)->value('cantidad'));

        $this->get('/inventario/movimientos')
            ->assertOk()
            ->assertSee("Ticket #{$venta->id}")
            ->assertSee(route('ventas.show', $venta->id));

        $this->get('/inventario/movimientos?tipo=venta')
            ->assertOk()
            ->assertSee("Ticket #{$venta->id}");

        $this->get('/inventario/movimientos?tipo=apertura')
            ->assertOk()
            ->assertSee('Apertura')
            ->assertDontSee("Ticket #{$venta->id}");
    }

    public function test_plan_basico_permite_existencias_y_registro_pero_bloquea_movimientos_detallados_y_bajo_minimo(): void
    {
        $org = $this->registrarPropietario('basico', 'f5bas');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'BAS-01',
            'nombre' => 'Toalla Gym',
            'precio' => '15.00',
        ])->assertRedirect();

        $prod = Producto::where('organizacion_id', $org->id)->where('sku', 'BAS-01')->firstOrFail();

        $this->get('/inventario')->assertOk();
        $this->get('/inventario/movimientos/nuevo')->assertOk();

        $this->post('/inventario/movimientos', [
            'tipo' => 'apertura',
            'almacen_id' => $almacen->id,
            'producto_id' => $prod->id,
            'cantidad' => 5,
        ])->assertRedirect('/inventario')->assertSessionHas('exito');

        $this->get('/inventario/movimientos')
            ->assertStatus(403)
            ->assertSee('Mejora tu licencia');

        $this->get('/inventario?bajo_minimo=1')
            ->assertStatus(403)
            ->assertSee('Mejora tu licencia');
    }

    public function test_permisos_solo_lectura_y_aislamiento_multitenant(): void
    {
        $otraOrg = Organizacion::create([
            'nombre' => 'Gym Externo',
            'identificador' => 'gym-externo-f5',
            'moneda' => 'PEN',
        ]);
        $otraSede = Sede::create([
            'organizacion_id' => $otraOrg->id,
            'codigo' => 'EXT',
            'nombre' => 'Sede Externa',
            'zona_horaria' => 'America/Lima',
        ]);
        $otroAlmacen = Almacen::where('organizacion_id', $otraOrg->id)
            ->where('sede_id', $otraSede->id)
            ->firstOrFail();
        $otroProd = Producto::create([
            'organizacion_id' => $otraOrg->id,
            'sku' => 'SEC-999',
            'nombre' => 'Producto Secreto Otra Org',
            'precio_centimos' => 1000,
        ]);
        Existencia::create([
            'organizacion_id' => $otraOrg->id,
            'sede_id' => $otraSede->id,
            'almacen_id' => $otroAlmacen->id,
            'producto_id' => $otroProd->id,
            'cantidad' => 99,
            'minimo' => 5,
        ]);

        $org = $this->registrarPropietario('profesional', 'f5sec');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $almacen = Almacen::where('organizacion_id', $org->id)->where('sede_id', $sede->id)->firstOrFail();
        $rolVendedor = Rol::where('organizacion_id', $org->id)->where('nombre', 'Vendedor')->firstOrFail();

        $this->post('/productos', [
            'sku' => 'PROPIO-01',
            'nombre' => 'Agua Propia',
            'precio' => '3.00',
        ])->assertRedirect();
        $prodPropio = Producto::where('organizacion_id', $org->id)->where('sku', 'PROPIO-01')->firstOrFail();

        $this->post('/inventario/movimientos', [
            'tipo' => 'apertura',
            'almacen_id' => $almacen->id,
            'producto_id' => $prodPropio->id,
            'cantidad' => 12,
        ])->assertRedirect('/inventario');

        $this->post('/personal', [
            'nombre' => 'Carlos Vendedor',
            'correo' => 'vendedor.f5@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rolVendedor->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $this->post('/logout')->assertRedirect('/login');

        $this->post('/login', [
            'correo' => 'vendedor.f5@fitnesscat.local',
            'contrasena' => 'Secreto123!',
        ])->assertRedirect('/dashboard');

        $this->get('/inventario')
            ->assertOk()
            ->assertSee('Agua Propia')
            ->assertDontSee('Producto Secreto Otra Org');

        $this->get('/inventario/movimientos/nuevo')->assertStatus(403);

        $this->post('/inventario/movimientos', [
            'tipo' => 'ingreso',
            'almacen_id' => $almacen->id,
            'producto_id' => $prodPropio->id,
            'cantidad' => 2,
        ])->assertStatus(403);
    }
}
