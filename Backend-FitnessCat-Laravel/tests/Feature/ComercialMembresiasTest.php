<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ComercialMembresiasTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private array $datos;

    private object $punto;

    private array $promo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Lima')->setDate(2027, 1, 31)->setTime(10, 0)->utc());
        $gym = $this->registrarPropietario('comercial8');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $gym->id)->firstOrFail();
        $this->datos = ['sede_id' => $this->punto->sede_id,
            'socio_id' => $this->postJson('/api/socios', ['numero_socio' => 'A01', 'nombre_completo' => 'Ana Luna'])->assertCreated()->json('id'),
            'plan_id' => $this->plan('Inicial')];
        $this->promo = ['nombre' => 'Verano', 'plan_id' => $this->datos['plan_id'], 'desde' => '2027-01-31',
            'hasta' => '2027-01-31', 'tipo' => 'porcentaje', 'valor' => 50];
    }

    private function plan(string $nombre): int
    {
        return $this->postJson('/api/planes', ['nombre' => $nombre, 'duracion' => 4, 'unidad' => 'dia',
            'sesiones' => 1, 'precio_centimos' => 9501])->assertCreated()->json('id');
    }

    public function test_pase_gratuito_tres_entradas_sin_pausa_ni_cobro(): void
    {
        $datos = $this->datos + ['es_prueba' => true, 'documento_prueba' => 'Ab123456', 'clave_solicitud' => 'pase'];
        $this->post('/membresias', ['documento_prueba' => '123'] + $datos)->assertSessionHasErrors('documento_prueba');
        $this->assertNull(session()->getOldInput('documento_prueba'));
        $this->postJson('/api/membresias', ['documento_prueba' => ''] + $datos)->assertUnprocessable();
        $this->post('/membresias', $datos)->assertSessionHas('exito');
        $id = $this->postJson('/api/membresias', $datos)->assertOk()->assertJsonMissingPath('huella_documento')
            ->assertJsonPath('fin_exclusivo', '2027-02-03')->assertJsonPath('precio_centimos', 0)->assertJsonPath('sesiones', 3)->json('id');
        $this->postJson("/api/membresias/$id/pausas", ['dias' => 1, 'motivo' => 'Viaje'])->assertUnprocessable();
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'permitido');
            $this->postJson('/api/accesos/registrar', $this->datos + ['tipo' => 'salida'])->assertCreated();
        }
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Sin sesiones disponibles');
        $this->travel(3)->days();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Sin membresía vigente');
        $this->assertDatabaseMissing('pagos', ['membresia_id' => $id]);
    }

    public function test_pase_controla_documento_entre_fichas_incluso_tras_cancelar(): void
    {
        $pase = $this->datos + ['es_prueba' => 1, 'documento_prueba' => 'Aa111111'];
        $id = $this->postJson('/api/membresias', $pase)->assertCreated()->json('id');
        $this->patchJson("/api/membresias/$id/cancelar")->assertOk();
        $pase['socio_id'] = $this->postJson('/api/socios', ['numero_socio' => 'A02', 'nombre_completo' => 'Otra ficha'])->json('id');
        $pase['documento_prueba'] = 'AA111111';
        $this->postJson('/api/membresias', $pase)->assertUnprocessable();
        DB::table('membresias')->where('id', $id)->update(['fecha_inicio' => '2026-08-01', 'fin_exclusivo' => '2026-08-04']);
        $this->postJson('/api/membresias', $pase)->assertUnprocessable();
        $this->travel(1)->day();
        $this->postJson('/api/membresias', $pase)->assertCreated();
    }

    public function test_promocion_porcentual_no_acumula_y_conserva_precio_tras_retirar(): void
    {
        $this->postJson('/api/promociones', ['valor' => 101] + $this->promo)->assertUnprocessable();
        $promo = $this->postJson('/api/promociones', $this->promo)->assertCreated()->json('id');
        $this->getJson('/api/promociones')->assertJsonFragment(['nombre' => 'Verano']);
        $this->get('/membresias')->assertOk()->assertSee('Verano');
        $datos = $this->datos + ['promocion_id' => $promo];
        $this->postJson('/api/membresias', $datos + ['precio_centimos' => 100])->assertUnprocessable();
        $this->postJson('/api/membresias', $datos + ['es_prueba' => true, 'documento_prueba' => '12345678'])->assertUnprocessable();
        $this->postJson('/api/membresias', ['plan_id' => $this->plan('Otro')] + $datos)->assertUnprocessable();
        $id = $this->postJson('/api/membresias', $datos)->assertCreated()->assertJsonPath('precio_centimos', 4750)
            ->assertJsonPath('descuento_centimos', 4751)->json('id');
        $this->delete("/promociones/$promo")->assertSessionHas('exito');
        $this->postJson('/api/membresias', $datos)->assertUnprocessable();
        $this->getJson("/api/membresias/$id")->assertJsonPath('saldo_centimos', 4750);
        $this->get('/socios/'.$this->datos['socio_id'])->assertOk()->assertSee('Ingreso pendiente del primer abono')->assertSee('Saldo S/ 47.50');
    }

    public function test_separa_pases_y_promociones_entre_gimnasios(): void
    {
        $promo = $this->postJson('/api/promociones', $this->promo)->assertCreated()->json('id');
        $pase = ['es_prueba' => 1, 'documento_prueba' => 'AB123456'];
        $this->postJson('/api/membresias', $this->datos + $pase)->assertCreated();
        auth()->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        auth()->forgetGuards();
        $otro = $this->registrarPropietario('otro8e');
        $datos = ['sede_id' => $otro->sedes()->firstOrFail()->id, 'plan_id' => $this->plan('Otro'),
            'socio_id' => $this->postJson('/api/socios', ['numero_socio' => 'A01', 'nombre_completo' => 'Ana Luna'])->assertCreated()->json('id')];
        $this->getJson('/api/promociones')->assertOk()->assertJsonCount(0);
        $this->deleteJson("/api/promociones/$promo")->assertNotFound();
        $this->postJson('/api/membresias', $datos + ['promocion_id' => $promo])->assertUnprocessable();
        $this->postJson('/api/membresias', $datos + $pase)->assertCreated();
    }

    public function test_descuento_en_soles_respeta_el_rango_de_centimos_y_no_admite_dos_unidades(): void
    {
        $promo = ['tipo' => 'fijo'] + array_diff_key($this->promo, ['valor' => true]);
        foreach (['0.01' => 1, '15.00' => 1500, '10000000.00' => 1000000000, '21474836,47' => 2147483647] as $importe => $valor) {
            $this->post('/promociones', ['importe' => $importe] + $promo)->assertSessionHas('exito');
            $this->assertDatabaseHas('promociones', ['plan_id' => $promo['plan_id'], 'valor' => $valor]);
        }

        foreach (['0', '1.005', '21474836.48', '100000000.00'] as $importe) {
            $this->post('/promociones', ['importe' => $importe] + $promo)->assertSessionHasErrors('importe');
        }
        $this->post('/promociones', ['importe' => '15.00', 'valor' => 15] + $promo)->assertSessionHasErrors('importe');
        $this->assertSame(4, DB::table('promociones')->where('plan_id', $promo['plan_id'])->count());
    }

    public function test_descuento_fijo_se_aplica_una_vez_y_vence_tras_el_ultimo_dia(): void
    {
        $this->post('/promociones', ['tipo' => 'fijo', 'valor' => 2000] + $this->promo)->assertSessionHas('exito');
        $this->post('/promociones', ['tipo' => 'fijo', 'importe' => '20.50'] + array_diff_key($this->promo, ['valor' => true]))->assertSessionHas('exito');
        $this->assertDatabaseHas('promociones', ['organizacion_id' => $this->punto->organizacion_id, 'tipo' => 'fijo', 'valor' => 2050]);
        $datos = $this->datos + ['promocion_id' => $this->getJson('/api/promociones')->json('0.id'), 'periodos' => 2];
        $this->postJson('/api/membresias', $datos)->assertCreated()->assertJsonPath('precio_centimos', 17002);
        $this->travel(1)->day();
        $this->postJson('/api/membresias', $datos)->assertUnprocessable();
    }

    public function test_abonos_mixtos_reintentos_devolucion_y_saldo_exacto(): void
    {
        $id = $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Falta el primer abono de la membresía');
        $turno = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id,
            'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 0])->assertCreated()->json('id');
        $base = ['turno_caja_id' => $turno, 'sede_id' => $this->punto->sede_id, 'membresia_id' => $id, 'abono' => true];
        $abono = $base + ['importe_centimos' => 3500, 'clave_solicitud' => 'pago1', 'pagos' => [
            ['metodo' => 'Yape', 'importe_centimos' => 1000], ['metodo' => 'Efectivo', 'importe_centimos' => 2500],
        ]];
        $this->postJson('/api/pagos', $abono)->assertCreated();
        $this->postJson('/api/pagos', $abono)->assertOk();
        $this->get('/pagos')->assertOk()->assertSee('data-total="6001"', false);
        $this->postJson('/api/pagos', $base + ['importe_centimos' => 6002, 'metodo' => 'Yape'])->assertUnprocessable();
        foreach (DB::table('pagos')->where('membresia_id', $id)->get() as $pago) {
            $this->post('/devoluciones', ['turno_caja_id' => $turno, 'pago_id' => $pago->id, 'motivo' => 'Corrección'])->assertSessionHas('exito');
        }
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'rechazado');
        $web = ['turno_caja_id' => $turno, 'documento' => "membresia:$id", 'metodo' => 'Efectivo'];
        $this->post('/pagos', $web + ['importe_centimos' => 500])->assertSessionHas('exito');
        $this->getJson("/api/membresias/$id")->assertJsonPath('saldo_centimos', 9001);
        $this->post('/pagos', $web)->assertSessionHas('exito');
        $this->getJson("/api/membresias/$id")->assertJsonPath('saldo_centimos', 0);
        $this->post('/pagos', $web)->assertSessionHas('error');
    }

    public function test_cambio_al_renovar_separa_deudas_y_sesiones(): void
    {
        DB::table('organizaciones')->where('id', $this->punto->organizacion_id)->update(['abono_minimo_porcentaje' => 0]);
        $id = $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
        $this->abonarParaIngreso($id);
        $cambio = ['plan_id' => $this->plan('Nuevo'), 'cambio_desde_id' => $id, 'clave_solicitud' => 'cambio'] + $this->datos;
        $this->postJson('/api/membresias', $cambio + ['fecha_inicio' => '2027-02-02'])->assertUnprocessable();
        $this->post('/membresias', $cambio)->assertSessionHas('exito');
        $nuevo = $this->postJson('/api/membresias', $cambio)->assertOk()->assertJsonPath('fecha_inicio', '2027-02-04')
            ->assertJsonPath('saldo_centimos', 9501)->assertJsonPath('cambio_desde_id', $id)->json('id');
        $this->postJson('/api/membresias', ['clave_solicitud' => 'otro'] + $cambio)->assertUnprocessable();
        $this->travel(3)->days();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'permitido')->assertJsonPath('membresia_id', $id);
        $this->travel(1)->day();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Falta el primer abono de la membresía');
        $this->getJson("/api/membresias/$id")->assertJsonPath('saldo_centimos', 9401)->assertJsonPath('entradas_count', 1);
        $this->getJson("/api/membresias/$nuevo")->assertJsonPath('entradas_count', 0);
        $this->postJson('/api/pagos', ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => DB::table('pagos')->where('membresia_id', $id)->value('turno_caja_id'),
            'membresia_id' => $nuevo, 'importe_centimos' => 200, 'abono' => true, 'metodo' => 'Yape'])->assertCreated();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'permitido')->assertJsonPath('membresia_id', $nuevo);
        $this->getJson("/api/membresias/$nuevo")->assertJsonPath('saldo_centimos', 9301)->assertJsonPath('entradas_count', 1);
        $this->getJson("/api/membresias/$id")->assertJsonPath('saldo_centimos', 9401);
    }
}
