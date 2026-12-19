<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PoliticaMembresiasTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private array $venta;

    private object $punto;

    private array $reglas = [
        'tolerancia_dias' => 2, 'matricula_tras_dias' => 3, 'matricula_centimos' => 1500,
        'abono_minimo_porcentaje' => 50, 'plazo_saldo_dias' => 2,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Lima')->setDate(2027, 2, 1)->setTime(10, 0)->utc());
        $gym = $this->registrarPropietario('reglas');
        $this->punto = DB::table('puntos_venta')->where('organizacion_id', $gym->id)->firstOrFail();
        $this->venta = ['sede_id' => $this->punto->sede_id,
            'socio_id' => $this->postJson('/api/socios', ['numero_socio' => '501', 'nombre_completo' => 'Luz Torres'])->assertCreated()->json('id'),
            'plan_id' => $this->postJson('/api/planes', ['nombre' => 'Semanal', 'unidad' => 'dia', 'duracion' => 7, 'precio_centimos' => 9501])->assertCreated()->json('id')];
    }

    private function configurar(array $cambios = []): void
    {
        $this->putJson('/api/membresias/politica', $cambios + $this->reglas)->assertOk();
    }

    public function test_por_defecto_renueva_desde_hoy_sin_matricula_y_no_admite_un_sol(): void
    {
        $this->postJson('/api/membresias', $this->venta)->assertCreated()
            ->assertJsonPath('abono_minimo_centimos', 4751)->assertJsonPath('bloqueo_saldo_desde', '2027-02-08');
        $this->travel(8)->days();
        $id = $this->postJson('/api/membresias', $this->venta)->assertCreated()
            ->assertJsonPath('matricula_centimos', 0)->assertJsonPath('fecha_inicio', '2027-02-09')->json('id');
        $turno = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id, 'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 0])->assertCreated()->json('id');
        $this->postJson('/api/pagos', ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $turno, 'membresia_id' => $id, 'metodo' => 'Efectivo', 'abono' => true, 'importe_centimos' => 100])->assertCreated();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('motivo', 'Abono inferior al mínimo de la membresía');
    }

    public function test_tolerancia_no_crea_contrato_vencido(): void
    {
        $this->configurar(['tolerancia_dias' => 9, 'matricula_tras_dias' => 10]);
        $this->postJson('/api/membresias', $this->venta)->assertCreated();
        $this->travel(10)->days();
        $this->putJson('/api/planes/'.$this->venta['plan_id'], ['duracion' => 3])->assertOk();
        $this->postJson('/api/membresias', $this->venta)->assertCreated()
            ->assertJsonPath('fecha_inicio', '2027-02-11')->assertJsonPath('matricula_centimos', 0);
    }

    public function test_pase_despues_de_ausencia_no_genera_deuda(): void
    {
        $this->configurar();
        $this->postJson('/api/membresias', $this->venta)->assertCreated();
        $this->travel(10)->days();
        $this->postJson('/api/membresias', $this->venta + ['es_prueba' => true, 'documento_prueba' => 'PRUEBA123'])->assertCreated()
            ->assertJsonPath('matricula_centimos', 0)->assertJsonPath('abono_minimo_centimos', 0)->assertJsonPath('bloqueo_saldo_desde', null);
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('resultado', 'permitido');
    }

    public function test_tolerancia_inclusiva_y_renovacion_sin_solapamiento(): void
    {
        $this->configurar();
        $this->postJson('/api/membresias', $this->venta)->assertCreated()->assertJsonPath('matricula_centimos', 0);
        $this->travel(9)->days();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('resultado', 'rechazado');
        $this->postJson('/api/membresias', $this->venta + ['fecha_inicio' => '2027-02-10'])->assertUnprocessable();
        $this->postJson('/api/membresias', $this->venta)->assertCreated()->assertJsonPath('fecha_inicio', '2027-02-08')
            ->assertJsonPath('fin_exclusivo', '2027-02-15')->assertJsonPath('precio_centimos', 9501);
    }

    public function test_reinscripcion_agrega_matricula_una_vez_sin_descontarla(): void
    {
        $this->configurar();
        $this->postJson('/api/membresias', $this->venta)->assertCreated();
        $this->travel(10)->days();
        $promo = $this->postJson('/api/promociones', ['nombre' => 'Oferta', 'plan_id' => $this->venta['plan_id'], 'tipo' => 'fijo', 'valor' => 501, 'desde' => '2027-02-11', 'hasta' => '2027-02-12'])->assertCreated()->json('id');
        $datos = $this->venta + ['clave_solicitud' => 'volver', 'promocion_id' => $promo];
        $this->postJson('/api/membresias', $datos)->assertCreated()->assertJsonPath('fecha_inicio', '2027-02-11')
            ->assertJsonPath('matricula_centimos', 1500)->assertJsonPath('precio_centimos', 10500)->assertJsonPath('saldo_centimos', 10500);
        $this->postJson('/api/membresias', $datos)->assertOk()->assertJsonPath('precio_centimos', 10500);
        $this->postJson('/api/membresias', $this->venta)->assertCreated()->assertJsonPath('matricula_centimos', 0);
        $this->get('/membresias')->assertOk()->assertSee('Matrícula');
    }

    public function test_abono_redondeado_plazo_y_pago_del_saldo_conservan_condiciones_originales(): void
    {
        $this->configurar();
        $id = $this->postJson('/api/membresias', $this->venta)->assertCreated()->assertJsonPath('abono_minimo_centimos', 4751)
            ->assertJsonPath('bloqueo_saldo_desde', '2027-02-03')->json('id');
        $this->configurar(['abono_minimo_porcentaje' => 0, 'plazo_saldo_dias' => null]);
        $turno = $this->postJson('/api/caja/turnos/abrir', ['sede_id' => $this->punto->sede_id, 'punto_venta_id' => $this->punto->id, 'apertura_centimos' => 0])->assertCreated()->json('id');
        $base = ['sede_id' => $this->punto->sede_id, 'turno_caja_id' => $turno, 'membresia_id' => $id, 'metodo' => 'Efectivo'];
        $this->postJson('/api/pagos', $base + ['abono' => true, 'importe_centimos' => 4750])->assertCreated();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('resultado', 'rechazado');
        $this->postJson('/api/pagos', $base + ['abono' => true, 'importe_centimos' => 1])->assertCreated();
        $this->travel(1)->day();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('resultado', 'permitido');
        $this->postJson('/api/accesos/registrar', $this->venta + ['tipo' => 'salida'])->assertCreated();
        $this->travel(1)->day();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('motivo', 'Saldo vencido de la membresía');
        $this->postJson('/api/pagos', $base + ['importe_centimos' => 4750])->assertCreated();
        $this->postJson('/api/accesos/registrar', $this->venta)->assertJsonPath('resultado', 'permitido');
    }

    public function test_configuracion_web_valida_limites_y_separa_organizaciones(): void
    {
        $this->putJson('/api/membresias/politica', ['abono_minimo_porcentaje' => 101] + $this->reglas)->assertUnprocessable();
        $this->putJson('/api/membresias/politica', ['matricula_tras_dias' => 2] + $this->reglas)->assertUnprocessable();
        $this->put('/membresias/politica', ['matricula' => '15.00'] + array_diff_key($this->reglas, ['matricula_centimos' => 0]))->assertSessionHas('exito');
        $this->getJson('/api/membresias/politica')->assertOk()->assertJsonPath('matricula_centimos', 1500);
        $this->assertDatabaseHas('bitacora_auditoria', ['organizacion_id' => $this->punto->organizacion_id, 'accion' => 'membresia.politica']);
        auth()->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        auth()->forgetGuards();
        $this->registrarPropietario('otro-reglas');
        $this->getJson('/api/membresias/politica')->assertOk()->assertJsonPath('matricula_centimos', 0);
    }
}
