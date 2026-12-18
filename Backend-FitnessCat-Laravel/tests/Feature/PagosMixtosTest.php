<?php

namespace Tests\Feature;

use App\Modules\Dashboard\Services\ReporteVentasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PagosMixtosTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private object $punto;

    private int $turno;

    private int $producto;

    private array $pagos = [
        ['metodo' => 'Efectivo', 'importe_centimos' => 4000],
        ['metodo' => 'Yape', 'importe_centimos' => 5000, 'referencia' => 'YP-123'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $org = $this->registrarPropietario('mixto');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->post('/productos', ['nombre' => 'Kit', 'sku' => 'KIT', 'precio' => '90.00'])->assertSessionHas('exito');
        $this->producto = DB::table('productos')->where('organizacion_id', $org->id)->value('id');
        $this->post('/inventario/movimientos', ['almacen_id' => $this->punto->almacen_id, 'producto_id' => $this->producto,
            'tipo' => 'ingreso', 'cantidad' => 5])->assertSessionHas('exito');
        $this->turno = $this->abrir();
    }

    private function abrir(): int
    {
        return $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id,
            'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 10000])->assertCreated()->json('id');
    }

    private function venta(): array
    {
        return ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $this->turno, 'clave_solicitud' => 'venta-mixta',
            'items' => [['producto_id' => $this->producto, 'cantidad' => 1]]];
    }

    public function test_venta_mixta_reintento_y_reembolso_parcial_en_otro_turno(): void
    {
        $datos = $this->venta() + ['pagos' => $this->pagos];
        $venta = $this->postJson('/api/ventas', $datos)->assertCreated()->assertJsonCount(2, 'pagos')->json();
        $this->postJson('/api/ventas', $datos)->assertOk()->assertJsonPath('id', $venta['id']);
        $datos['pagos'][1]['referencia'] = 'otra';
        $this->postJson('/api/ventas', $datos)->assertUnprocessable();
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 4]);
        $this->assertSame(2, DB::table('pagos')->where('venta_id', $venta['id'])->count());
        $yape = collect($venta['pagos'])->firstWhere('metodo', 'Yape');
        $this->assertSame('YP-123', $yape['referencia']);
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 14000])->assertOk()
            ->assertJsonPath('resumen.neto_por_medio_centimos.efectivo', 4000)
            ->assertJsonPath('resumen.neto_por_medio_centimos.yape', 5000);
        $nuevo = $this->abrir();
        $dev = ['turno_caja_id' => $nuevo, 'pago_id' => $yape['id'], 'motivo' => 'Ajuste', 'importe_centimos' => 1251, 'clave_solicitud' => 'dev'];
        $this->postJson('/api/devoluciones', $dev + ['metodo' => 'Efectivo'])->assertUnprocessable();
        $this->postJson('/api/devoluciones', $dev)->assertCreated()->assertJsonPath('importe_centimos', 1251);
        $this->postJson('/api/devoluciones', $dev)->assertOk();
        $hoy = now('America/Lima')->toDateString();
        $reporte = app(ReporteVentasService::class)
            ->generarReporte($this->punto->organizacion_id, null, null, $hoy, $hoy, true, 'Yape');
        $this->assertSame(['yape' => 3749], $reporte['neto_por_medio_centimos']);
        $this->assertSame(1, $reporte['total_transacciones']);
        $this->assertDatabaseHas('bitacora_auditoria', ['turno_caja_id' => $nuevo, 'accion' => 'pago.devolucion',
            'detalles->importe_centimos' => '1251', 'detalles->metodo' => 'Yape']);
        $this->postJson("/api/caja/turnos/$nuevo/cerrar", ['conteo_centimos' => 10000])->assertOk()
            ->assertJsonPath('resumen.neto_por_medio_centimos.yape', -1251)->assertJsonPath('resumen.diferencia_centimos', 0);
    }

    public function test_rechaza_importes_inexactos_medios_repetidos_y_formatos_ambiguos_sin_afectar_stock(): void
    {
        foreach ([4999, 5001, 0, -1, 5000.1] as $monto) {
            $partes = $this->pagos;
            $partes[1]['importe_centimos'] = $monto;
            $this->postJson('/api/ventas', $this->venta() + ['pagos' => $partes])->assertUnprocessable();
        }
        $this->postJson('/api/ventas', $this->venta() + ['pagos' => $this->pagos, 'pago' => $this->pagos[0]])->assertUnprocessable();
        $this->pagos[1]['metodo'] = ' efectivo ';
        $this->postJson('/api/ventas', $this->venta() + ['pagos' => $this->pagos])->assertUnprocessable();
        $this->assertDatabaseMissing('ventas', ['turno_caja_id' => $this->turno]);
        $this->assertDatabaseMissing('pagos', ['turno_caja_id' => $this->turno]);
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 5]);
    }

    public function test_cobro_posterior_devuelve_el_grupo_y_bloquea_otro_cobro(): void
    {
        $venta = $this->postJson('/api/ventas', $this->venta())->assertCreated()->json('id');
        $datos = ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $this->turno, 'venta_id' => $venta, 'pagos' => $this->pagos];
        $pago = $this->postJson('/api/pagos', $datos + ['clave_solicitud' => 'c1'])->assertCreated()->assertJsonCount(2, 'pagos')
            ->assertJsonPath('importe_centimos', 9000)->json('pagos.0.id');
        $this->postJson('/api/pagos', $datos + ['clave_solicitud' => 'c1'])->assertOk()->assertJsonPath('pagos.0.id', $pago);
        $this->postJson('/api/pagos', $datos + ['clave_solicitud' => 'c2'])->assertUnprocessable();
    }

    public function test_membresia_mixta_y_bloqueo_de_recobro_con_saldo_parcial(): void
    {
        $socio = $this->postJson('/api/socios', ['numero_socio' => 'M01', 'nombre_completo' => 'Ana',
            'fecha_alta' => today()->toDateString()])->assertCreated()->json('id');
        $plan = $this->postJson('/api/planes', ['nombre' => 'Mensual', 'duracion' => 30, 'unidad' => 'dia',
            'precio_centimos' => 9000])->assertCreated()->json('id');
        $id = $this->postJson('/api/membresias', ['socio_id' => $socio, 'plan_id' => $plan, 'sede_id' => $this->punto->sede_id,
            'fecha_inicio' => today()->toDateString()])->assertCreated()->json('id');
        $datos = ['turno_caja_id' => $this->turno, 'documento' => "membresia:$id", 'pagos' => $this->pagos];
        $this->post('/pagos', $datos)->assertSessionHas('exito');
        $pagos = DB::table('pagos')->where('membresia_id', $id)->pluck('id', 'metodo');
        $this->assertCount(2, $pagos);
        foreach ($pagos as $medio => $pago) {
            $this->post('/devoluciones', ['turno_caja_id' => $this->turno, 'pago_id' => $pago, 'motivo' => 'Cambio',
                'importe' => $medio === 'Yape' ? '49.99' : '40'])->assertSessionHas('exito');
        }
        $this->post('/pagos', $datos)->assertSessionHas('error');
        $this->assertSame(2, DB::table('pagos')->where('membresia_id', $id)->count());
    }

    public function test_pos_anulacion_y_cierre_exigen_agotar_cada_saldo(): void
    {
        $this->get('/pos')->assertOk()->assertSee('Dividir pago');
        $this->post('/pos/vender', $this->venta() + ['pagos' => $this->pagos])->assertSessionHas('exito');
        $venta = DB::table('ventas')->where('turno_caja_id', $this->turno)->value('id');
        $this->get("/ventas/$venta")->assertOk()->assertSee('YP-123');
        $this->patch("/ventas/$venta/anular")->assertSessionHas('exito');
        $ids = DB::table('pagos')->where('venta_id', $venta)->pluck('id', 'metodo');
        $datos = ['turno_caja_id' => $this->turno, 'motivo' => 'Anulación'];
        $this->post('/devoluciones', $datos + ['pago_id' => $ids['Yape']])->assertSessionHas('exito');
        $datos['pago_id'] = $ids['Efectivo'];
        $this->post('/devoluciones', $datos + ['importe' => '10.01'])->assertSessionHas('exito');
        $this->get('/devoluciones')->assertOk()->assertSee('29.99');
        $this->get('/pagos')->assertOk()->assertSee('29.99');
        $this->postJson('/api/devoluciones', $datos + ['importe_centimos' => 3000])->assertUnprocessable();
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 12999])->assertUnprocessable();
        $this->post('/devoluciones', $datos)->assertSessionHas('exito');
        $this->postJson('/api/devoluciones', $datos)->assertUnprocessable();
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 10000])->assertOk()
            ->assertJsonPath('resumen.total_devoluciones_centimos', 9000)->assertJsonPath('resumen.diferencia_centimos', 0);
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 5]);
    }
}
