<?php

namespace Tests\Feature;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Inventario\Services\InventarioService;
use App\Modules\Ventas\Models\PuntoVentaProducto;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Tests\TestCase;

class Phase5InventoryHubTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_productos_operational_table_displays_live_stock_badges_filters_and_categorias_drawer(): void
    {
        $org = $this->registrarPropietario('p5-table');

        $this->post('/categorias', ['nombre' => 'Suplementos'])
            ->assertRedirect()
            ->assertSessionHas('exito');
        $cat = Categoria::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'PROT-01',
            'nombre' => 'Proteina Whey',
            'categoria_id' => $cat->id,
            'precio' => '145.00',
            'stock_inicial' => 10,
            'minimo' => 2,
            'clave_solicitud' => 'p5-tbl-1',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $this->post('/productos', [
            'sku' => 'AGUA-01',
            'nombre' => 'Agua Mineral',
            'categoria_id' => $cat->id,
            'precio' => '4.00',
            'stock_inicial' => 2,
            'minimo' => 3,
            'clave_solicitud' => 'p5-tbl-2',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $this->post('/productos', [
            'sku' => 'GUAN-01',
            'nombre' => 'Guantes Gym',
            'precio' => '45.00',
            'clave_solicitud' => 'p5-tbl-3',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $this->get('/productos')
            ->assertOk()
            ->assertSee('Productos y stock')
            ->assertSee('Categorías (1)')
            ->assertSee('Suplementos')
            ->assertSee('10 unid.')
            ->assertSee('OK')
            ->assertSee('2 unid.')
            ->assertSee('Bajo')
            ->assertSee('0 unid.')
            ->assertSee('Agotado');

        $this->get('/productos?estado=bajo')
            ->assertOk()
            ->assertSee('Agua Mineral')
            ->assertDontSee('Proteina Whey')
            ->assertDontSee('Guantes Gym');

        $this->get('/productos?estado=agotado')
            ->assertOk()
            ->assertSee('Guantes Gym')
            ->assertDontSee('Proteina Whey')
            ->assertDontSee('Agua Mineral');
    }

    public function test_atomic_product_creation_with_opening_stock_and_unit_cost(): void
    {
        $org = $this->registrarPropietario('p5-atomic');
        $almacen = Almacen::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'WHEY-2LB',
            'nombre' => 'Proteina Isolate',
            'precio' => '180.00',
            'stock_inicial' => 12,
            'costo_unitario' => '85.50',
            'minimo' => 3,
            'almacen_id' => $almacen->id,
            'clave_solicitud' => 'p5-atomic-001',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $producto = Producto::where('organizacion_id', $org->id)->where('sku', 'WHEY-2LB')->firstOrFail();
        $this->assertSame(18000, (int) $producto->precio_centimos);
        $this->assertTrue(PuntoVentaProducto::where('organizacion_id', $org->id)->where('producto_id', $producto->id)->exists());

        $existencia = Existencia::where('organizacion_id', $org->id)->where('producto_id', $producto->id)->firstOrFail();
        $this->assertSame(12, (int) $existencia->cantidad);
        $this->assertSame(3, (int) $existencia->minimo);
        $this->assertSame(8550, (int) DB::table('existencias')->where('id', $existencia->id)->value('costo_promedio_centimos'));

        $mov = MovimientoInventario::where('organizacion_id', $org->id)->where('producto_id', $producto->id)->firstOrFail();
        $this->assertSame('apertura', $mov->tipo);
        $this->assertSame(12, (int) $mov->variacion);
        $this->assertSame('p5-atomic-001:stock', $mov->clave_solicitud);
    }

    public function test_idempotent_retry_with_same_clave_solicitud_does_not_duplicate_product_or_stock(): void
    {
        $org = $this->registrarPropietario('p5-idemp');
        $almacen = Almacen::where('organizacion_id', $org->id)->firstOrFail();

        $payload = [
            'sku' => 'BARRA-01',
            'nombre' => 'Barra Proteica',
            'precio' => '12.00',
            'stock_inicial' => 8,
            'costo_unitario' => '6.00',
            'minimo' => 2,
            'almacen_id' => $almacen->id,
            'clave_solicitud' => 'p5-idemp-fixed',
        ];

        $this->post('/productos', $payload)->assertRedirect('/productos')->assertSessionHas('exito');
        $this->post('/productos', $payload)->assertRedirect('/productos')->assertSessionHas('exito');

        $this->assertSame(1, Producto::where('organizacion_id', $org->id)->count());
        $this->assertSame(8, (int) Existencia::where('organizacion_id', $org->id)->sum('cantidad'));
        $this->assertSame(1, MovimientoInventario::where('organizacion_id', $org->id)->count());
    }

    public function test_opening_stock_failure_rolls_back_entire_transaction(): void
    {
        $org = $this->registrarPropietario('p5-rollback');
        $almacen = Almacen::where('organizacion_id', $org->id)->firstOrFail();

        $this->mock(InventarioService::class, static function ($mock): void {
            $mock->shouldReceive('registrarMovimientoManual')
                ->once()
                ->andThrow(new InvalidArgumentException('Fallo simulado al registrar stock inicial.'));
        });

        $this->from('/productos')->post('/productos', [
            'sku' => 'FAIL-01',
            'nombre' => 'Producto Fallido',
            'precio' => '50.00',
            'stock_inicial' => 5,
            'almacen_id' => $almacen->id,
            'clave_solicitud' => 'p5-rollback-001',
        ])->assertRedirect('/productos')->assertSessionHas('error');

        $this->assertSame(0, Producto::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, PuntoVentaProducto::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, Existencia::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, MovimientoInventario::where('organizacion_id', $org->id)->count());
        $this->assertSame(0, DB::table('solicitudes_idempotentes')->where('organizacion_id', $org->id)->where('operacion', 'producto.alta')->count());
    }

    public function test_inline_stock_movement_and_compras_drawer_and_backward_routes(): void
    {
        $org = $this->registrarPropietario('p5-inline');
        $almacen = Almacen::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/productos', [
            'sku' => 'SHAKER-01',
            'nombre' => 'Shaker 700ml',
            'precio' => '25.00',
            'clave_solicitud' => 'p5-inline-prod',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $producto = Producto::where('organizacion_id', $org->id)->where('sku', 'SHAKER-01')->firstOrFail();

        $this->post('/inventario/movimientos', [
            'volver' => 'productos',
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'tipo' => 'ingreso',
            'cantidad' => 5,
            'clave_solicitud' => 'p5-inline-mov-1',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $this->assertSame(5, (int) Existencia::where('organizacion_id', $org->id)->where('producto_id', $producto->id)->value('cantidad'));

        $this->post('/inventario/movimientos', [
            'volver' => 'productos',
            'almacen_id' => $almacen->id,
            'producto_id' => $producto->id,
            'tipo' => 'ajuste',
            'sentido' => 'salida',
            'cantidad' => 2,
            'nota' => 'Conteo fisico',
            'clave_solicitud' => 'p5-inline-mov-2',
        ])->assertRedirect('/productos')->assertSessionHas('exito');

        $this->assertSame(3, (int) Existencia::where('organizacion_id', $org->id)->where('producto_id', $producto->id)->value('cantidad'));

        $this->get('/compras')
            ->assertOk()
            ->assertSee('Proveedores (0)')
            ->assertSee('Registrar compra de hoy');

        $this->get('/inventario')->assertOk();
        $this->get('/categorias')->assertOk();
        $this->get('/inventario/movimientos/nuevo')->assertOk();
    }
}
