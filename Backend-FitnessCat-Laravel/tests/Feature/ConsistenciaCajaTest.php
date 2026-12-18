<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConsistenciaCajaTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private object $punto;

    private int $turno;

    private int $producto;

    protected function setUp(): void
    {
        parent::setUp();
        $org = $this->registrarPropietario('consistencia');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $org->id)->first();
        $this->post('/productos', ['nombre' => 'Agua', 'sku' => 'AGUA', 'precio' => '2.50'])->assertSessionHas('exito');
        $this->producto = DB::table('productos')->where('organizacion_id', $org->id)->value('id');
        $this->post('/inventario/movimientos', ['almacen_id' => $this->punto->almacen_id, 'producto_id' => $this->producto, 'tipo' => 'ingreso', 'cantidad' => 10])->assertSessionHas('exito');
        $this->turno = $this->abrir();
    }

    private function abrir(): int
    {
        $this->post('/caja/abrir', ['sede_id' => $this->punto->sede_id, 'punto_venta_id' => $this->punto->id, 'apertura' => '5.00'])->assertSessionHas('exito');

        return DB::table('turnos_caja')->where('punto_venta_id', $this->punto->id)->whereNull('cerrado_en')->value('id');
    }

    private function venta(string $metodo = 'Efectivo'): int
    {
        $this->post('/pos/vender', ['turno_caja_id' => $this->turno, 'metodo' => $metodo, 'items' => [['producto_id' => $this->producto, 'cantidad' => 2]]])->assertSessionHas('exito');

        return DB::table('ventas')->where('turno_caja_id', $this->turno)->max('id');
    }

    public function test_web_no_cobra_dos_veces_la_misma_venta_con_distintas_claves(): void
    {
        $venta = $this->venta();
        $this->post('/pagos', ['turno_caja_id' => $this->turno, 'documento' => "venta:$venta", 'metodo' => 'Yape', 'clave_solicitud' => 'otra']);
        $this->assertSame(1, DB::table('pagos')->where('venta_id', $venta)->count());
    }

    public function test_web_no_cobra_dos_veces_la_misma_membresia(): void
    {
        $org = ['organizacion_id' => $this->punto->organizacion_id];
        $socio = DB::table('socios')->insertGetId($org + ['numero_socio' => 'S1', 'nombre_completo' => 'Ana', 'fecha_alta' => today()]);
        $plan = DB::table('planes')->insertGetId($org + ['nombre' => 'Día', 'duracion' => 1, 'unidad' => 'dia', 'precio_centimos' => 500]);
        $id = DB::table('membresias')->insertGetId($org + ['sede_id' => $this->punto->sede_id, 'socio_id' => $socio, 'plan_id' => $plan, 'personal_id' => DB::table('personal')->where($org)->value('id'), 'precio_centimos' => 500, 'fecha_inicio' => today(), 'fin_exclusivo' => today()->addDay(), 'registrado_en' => now(), 'clave_solicitud' => 'm1']);
        $datos = ['turno_caja_id' => $this->turno, 'documento' => "membresia:$id", 'metodo' => 'Efectivo'];
        $this->post('/pagos', $datos + ['clave_solicitud' => 'uno'])->assertSessionHas('exito');
        $this->post('/pagos', $datos + ['clave_solicitud' => 'dos']);
        $this->assertSame(1, DB::table('pagos')->where('membresia_id', $id)->count());
    }

    public function test_cierre_requiere_al_responsable_del_turno(): void
    {
        $otro = DB::table('personal')->insertGetId(['organizacion_id' => $this->punto->organizacion_id, 'usuario_id' => DB::table('usuarios')->min('id')]);
        DB::table('turnos_caja')->where('id', $this->turno)->update(['personal_id' => $otro]);
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 500])->assertForbidden();
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '5'])->assertForbidden();
        $this->assertDatabaseHas('turnos_caja', ['id' => $this->turno, 'cerrado_en' => null]);
    }

    public function test_anulacion_exige_devolver_el_pago_antes_de_cerrar(): void
    {
        $venta = $this->venta();
        $this->patch("/ventas/$venta/anular")->assertSessionHas('exito');
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '5']);
        $this->assertDatabaseHas('turnos_caja', ['id' => $this->turno, 'cerrado_en' => null]);
        $pago = DB::table('pagos')->where('venta_id', $venta)->value('id');
        $this->post('/devoluciones', ['turno_caja_id' => $this->turno, 'pago_id' => $pago, 'motivo' => 'Anulación'])->assertSessionHas('exito');
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '5'])->assertSessionHas('exito');
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 10]);
    }

    public function test_cierre_separa_efectivo_y_digital_y_descuenta_reembolsos_del_turno_actual(): void
    {
        $venta = $this->venta();
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '10'])->assertSessionHas('exito');
        $this->turno = $this->abrir();
        $this->venta('Yape');
        $pago = DB::table('pagos')->where('venta_id', $venta)->value('id');
        $this->post('/devoluciones', ['turno_caja_id' => $this->turno, 'pago_id' => $pago, 'motivo' => 'Retorno'])->assertSessionHas('exito');
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 50])->assertOk()
            ->assertJsonPath('resumen.efectivo_esperado_centimos', 0)
            ->assertJsonPath('resumen.diferencia_centimos', 50)
            ->assertJsonPath('resumen.otros_medios_neto_centimos', 500);
    }

    public function test_api_rechaza_reutilizar_clave_de_venta_con_otra_cantidad(): void
    {
        $data = ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $this->turno, 'clave_solicitud' => 'v1', 'items' => [['producto_id' => $this->producto, 'cantidad' => 1]]];
        $id = $this->postJson('/api/ventas', $data)->assertCreated()->json('id');
        $this->postJson('/api/ventas', $data)->assertOk()->assertJsonPath('id', $id);
        $data['items'][0]['cantidad'] = 3;
        $this->postJson('/api/ventas', $data)->assertUnprocessable();
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 9]);
    }

    public function test_reintentar_devolucion_no_duplica_el_egreso_ni_cambia_el_motivo(): void
    {
        $venta = $this->venta();
        $pago = DB::table('pagos')->where('venta_id', $venta)->value('id');
        $datos = ['turno_caja_id' => $this->turno, 'pago_id' => $pago, 'motivo' => 'Retorno', 'clave_solicitud' => 'dev'];
        $this->post('/devoluciones', $datos)->assertSessionHas('exito');
        $this->post('/devoluciones', $datos)->assertSessionHas('exito');
        $datos['motivo'] = 'Otra razón';
        $this->post('/devoluciones', $datos)->assertSessionHasErrors('clave_solicitud');
        $this->assertSame(1, DB::table('devoluciones')->where('pago_id', $pago)->count());
        $this->get('/caja')->assertOk()->assertSee('Efectivo esperado');
    }

    public function test_turno_cerrado_rechaza_anulacion_y_segundo_cierre(): void
    {
        $venta = $this->venta();
        $this->post("/caja/{$this->turno}/cerrar", ['conteo' => '10'])->assertSessionHas('exito');
        $this->patchJson("/api/ventas/$venta/anular")->assertUnprocessable();
        $this->postJson("/api/caja/turnos/{$this->turno}/cerrar", ['conteo_centimos' => 300])->assertUnprocessable();
        $this->assertDatabaseHas('turnos_caja', ['id' => $this->turno, 'conteo_centimos' => 1000]);
        $this->assertDatabaseHas('ventas', ['id' => $venta, 'anulado_en' => null]);
        $this->assertDatabaseHas('existencias', ['producto_id' => $this->producto, 'cantidad' => 8]);
    }

    public function test_api_reintenta_el_mismo_pago_y_rechaza_cambio_de_metodo(): void
    {
        $venta = $this->postJson('/api/ventas', ['turno_caja_id' => $this->turno, 'sede_id' => $this->punto->sede_id, 'items' => [['producto_id' => $this->producto, 'cantidad' => 1]]])->assertCreated()->json('id');
        $datos = ['turno_caja_id' => $this->turno, 'sede_id' => $this->punto->sede_id, 'venta_id' => $venta, 'metodo' => 'Yape', 'importe_centimos' => 250, 'clave_solicitud' => 'p1'];
        $id = $this->postJson('/api/pagos', $datos)->assertCreated()->json('id');
        $this->postJson('/api/pagos', $datos)->assertOk()->assertJsonPath('id', $id);
        $datos['metodo'] = 'Efectivo';
        $this->postJson('/api/pagos', $datos)->assertUnprocessable();
        $this->assertSame(1, DB::table('pagos')->where('venta_id', $venta)->count());
    }
}
