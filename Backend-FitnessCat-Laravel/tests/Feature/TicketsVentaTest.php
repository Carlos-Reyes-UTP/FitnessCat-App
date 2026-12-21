<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketsVentaTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private object $punto;

    private array $datos;

    protected function setUp(): void
    {
        parent::setUp();
        $org = $this->registrarPropietario('tickets');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->post('/productos', ['nombre' => 'Kit original', 'sku' => 'KIT', 'precio' => '90.00'])->assertSessionHas('exito');
        $producto = DB::table('productos')->where('organizacion_id', $org->id)->value('id');
        $this->post('/inventario/movimientos', ['almacen_id' => $this->punto->almacen_id, 'producto_id' => $producto,
            'tipo' => 'ingreso', 'cantidad' => 5])->assertSessionHas('exito');
        $turno = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id,
            'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 10000])->assertCreated()->json('id');
        $this->datos = ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $turno,
            'items' => [['producto_id' => $producto, 'cantidad' => 1]]];
    }

    public function test_reintentar_reimprimir_y_anular_conserva_numero_y_datos_originales(): void
    {
        $datos = $this->datos + ['clave_solicitud' => 'mixto', 'pagos' => [
            ['metodo' => 'Efectivo', 'importe_centimos' => 4000],
            ['metodo' => 'Yape', 'importe_centimos' => 5000, 'referencia' => 'YP-123'],
        ]];
        $this->freezeTime();
        $numero = sprintf('T%03d-00000001', $this->punto->id);
        $venta = $this->postJson('/api/ventas', $datos)->assertCreated()->assertJsonPath('numero_ticket', $numero)
            ->assertJsonMissingPath('cabecera_ticket')->json();
        $this->postJson('/api/ventas', $datos)->assertOk()->assertJsonPath('numero_ticket', $numero);
        $id = $venta['id'];
        $this->assertDatabaseHas('bitacora_auditoria', ['accion' => 'venta.registro', 'entidad_id' => $id, 'detalles->numero_ticket' => $numero]);
        $hora = now('America/Lima')->format('d/m/Y H:i');
        $this->get("/ventas/$id")->assertOk()->assertSee(route('ventas.ticket', $id))->assertSee($hora);
        $this->get("/ventas/$id/ticket")->assertOk()->assertSee($hora);
        $this->get('/ventas')->assertOk()->assertSee($hora);
        $this->get('/pagos')->assertOk()->assertSee($hora);
        $this->get("/ventas/$id/ticket")->assertOk()->assertSee('80mm')->assertSee($numero)->assertSee('PAGADA')
            ->assertSee('S/ 40.00')->assertSee('S/ 50.00')->assertSee('YP-123')->assertSee('Sin valor fiscal');
        DB::table('productos')->where('id', $datos['items'][0]['producto_id'])->update(['nombre' => 'Otro nombre']);
        DB::table('organizaciones')->where('id', $this->punto->organizacion_id)->update(['nombre' => 'Nuevo nombre']);
        $this->postJson('/api/devoluciones', ['turno_caja_id' => $datos['turno_caja_id'],
            'pago_id' => collect($venta['pagos'])->firstWhere('metodo', 'Yape')['id'],
            'importe_centimos' => 1251, 'motivo' => 'Ajuste'])->assertCreated();
        $this->get('/devoluciones')->assertOk()->assertSee($hora);
        $this->get("/ventas/$id/ticket?papel=58&copia=1")->assertOk()->assertSee('58mm')->assertSee('COPIA')
            ->assertSee('Kit original')->assertSee('Gym tickets')->assertDontSee('Otro nombre')->assertSee('DEVOLUCIÓN PARCIAL')
            ->assertSee('S/ 77.49')->assertSee($numero);
        $this->patch("/ventas/$id/anular")->assertSessionHas('exito');
        $this->get("/ventas/$id/ticket")->assertOk()->assertSee('ANULADA')->assertSee('Devolución pendiente')->assertSee($numero);
        $this->post('/pos/vender', $this->datos + ['metodo' => 'Efectivo'])->assertSessionHas('exito');
        $segundo = sprintf('T%03d-00000002', $this->punto->id);
        $this->get('/ventas?ticket='.strtolower($numero))->assertSee($numero)->assertDontSee($segundo);
        $this->get('/ventas')->assertSee($segundo);
        $this->assertDatabaseHas('series_tickets', ['punto_venta_id' => $this->punto->id, 'ultimo' => 2]);
    }

    public function test_un_fallo_de_stock_no_gasta_correlativo_ni_se_acepta_un_numero_del_cliente(): void
    {
        $datos = $this->datos + ['clave_solicitud' => 'misma', 'serie_ticket' => 'FALSA', 'correlativo_ticket' => 100];
        $datos['items'][0]['cantidad'] = 6;
        $this->postJson('/api/ventas', $datos)->assertUnprocessable();
        $this->assertDatabaseMissing('series_tickets', ['punto_venta_id' => $this->punto->id]);
        $datos['items'][0]['cantidad'] = 1;
        $id = $this->postJson('/api/ventas', $datos)->assertCreated()->assertJsonPath('correlativo_ticket', 1)
            ->assertJsonPath('serie_ticket', sprintf('T%03d', $this->punto->id))->json('id');
        $this->get("/ventas/$id/ticket")->assertOk()->assertSee('PENDIENTE DE COBRO');
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');
        DB::table('ventas')->where('id', $id)->update(['correlativo_ticket' => 42]);
    }

    public function test_cada_punto_mantiene_su_serie_y_su_contador(): void
    {
        $primera = $this->postJson('/api/ventas', $this->datos)->assertCreated()->json();
        $this->postJson("/api/caja/turnos/{$this->datos['turno_caja_id']}/cerrar", ['conteo_centimos' => 10000])->assertOk();
        $punto = (array) $this->punto;
        unset($punto['id']);
        $punto['nombre'] = 'Segundo punto';
        $otro = DB::table('puntos_venta')->insertGetId($punto);
        DB::table('punto_venta_productos')->insert([
            'organizacion_id' => $this->punto->organizacion_id, 'sede_id' => $this->punto->sede_id,
            'punto_venta_id' => $otro, 'producto_id' => $this->datos['items'][0]['producto_id'],
        ]);
        $this->datos['turno_caja_id'] = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id,
            'punto_venta_id' => $otro, 'apertura_centimos' => 0])->assertCreated()->json('id');
        $this->postJson('/api/ventas', $this->datos)->assertCreated()->assertJsonPath('numero_ticket', sprintf('T%03d-00000001', $otro));
        $this->getJson('/api/ventas?ticket='.$primera['numero_ticket'])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $primera['id']);
        $this->getJson('/api/ventas?ticket=malformado')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_ticket_de_otra_organizacion_no_se_puede_imprimir(): void
    {
        $id = $this->postJson('/api/ventas', $this->datos)->assertCreated()->json('id');
        auth()->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        auth()->forgetGuards();
        $this->registrarPropietario('otro-ticket');
        $this->get("/ventas/$id/ticket?copia=1")->assertNotFound();
    }
}
