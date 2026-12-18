<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\Membresia;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MembresiasAccesoTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private array $datos;

    private int $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('America/Lima')->setDate(2027, 1, 31)->setTime(21, 0)->utc());
        $org = $this->registrarPropietario('accesos4');
        $this->org = $org->id;
        $this->datos = ['sede_id' => $org->sedes()->firstOrFail()->id,
            'socio_id' => $this->socio('A01', 'Ana Luna'),
            'plan_id' => $this->postJson('/api/planes', ['nombre' => 'Mensual', 'duracion' => 1, 'unidad' => 'mes', 'precio_centimos' => 7000])->assertCreated()->json('id')];
    }

    private function socio(string $numero, string $nombre): int
    {
        return $this->postJson('/api/socios', ['numero_socio' => $numero, 'nombre_completo' => $nombre])->assertCreated()->json('id');
    }

    private function acceso(array $extra = [])
    {
        return $this->postJson('/api/accesos/registrar', $extra + $this->datos);
    }

    public function test_renovacion_anticipada_sin_desborde_y_precio_por_periodos(): void
    {
        $this->postJson('/api/membresias', $this->datos)->assertCreated()->assertJsonPath('fin_exclusivo', '2027-02-28');
        $this->post('/membresias', $this->datos + ['periodos' => 2])->assertSessionHas('exito');
        $ultima = Membresia::where('organizacion_id', $this->org)->latest('id')->firstOrFail();
        $this->assertSame('2027-02-28', $ultima->fecha_inicio->toDateString());
        $this->assertSame(14000, $ultima->precio_centimos);
        $this->postJson('/api/membresias', $this->datos + ['fecha_inicio' => '2027-02-27'])->assertUnprocessable();
    }

    public function test_reintentos_web_y_api_no_duplican_contratos(): void
    {
        $datos = $this->datos + ['clave_solicitud' => 'alta-4'];
        $this->post('/membresias', $datos)->assertSessionHas('exito');
        $this->postJson('/api/membresias', $datos)->assertOk();
        $this->postJson('/api/membresias', $datos + ['periodos' => 2])->assertUnprocessable();
        $this->assertSame(1, Membresia::where('organizacion_id', $this->org)->count());
    }

    public function test_nombre_ambiguo_y_qr_desconocido_no_marcan_asistencia(): void
    {
        $this->socio('A02', 'Ana Sol');
        foreach (['Ana', '%', "FITNESSCAT:SOCIO:{$this->org}:Luna", 'FITNESSCAT:SOCIO:999999:A01'] as $termino) {
            $this->post('/acceso/registrar', ['busqueda' => $termino] + $this->datos)->assertSessionHas('ultimo_acceso.resultado', 'no_encontrado');
        }
        $this->assertDatabaseMissing('registros_acceso', ['organizacion_id' => $this->org]);
    }

    public function test_entrada_salida_aforo_y_reintento_compartido(): void
    {
        $this->abonarParaIngreso($this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id'));
        $this->post('/acceso/registrar', ['busqueda' => 'A01', 'clave_solicitud' => 'e1'] + $this->datos)->assertSessionHas('ultimo_acceso.resultado', 'permitido');
        $this->acceso(['clave_solicitud' => 'e1'])->assertOk();
        $this->acceso()->assertCreated()->assertJsonPath('resultado', 'rechazado');
        $this->getJson('/api/accesos/aforo')->assertJsonPath('total', 1);
        $this->acceso(['tipo' => 'salida', 'clave_solicitud' => 's1'])->assertCreated();
        $this->acceso(['tipo' => 'salida', 'clave_solicitud' => 's1'])->assertOk();
        $this->acceso(['tipo' => 'salida'])->assertUnprocessable();
        $this->getJson('/api/accesos/aforo')->assertJsonPath('total', 0);
        $this->acceso()->assertJsonPath('resultado', 'permitido');
        $this->assertSame(2, DB::table('registros_acceso')->where('organizacion_id', $this->org)->where('resultado', 'permitido')->count());
    }

    public function test_clave_de_acceso_no_se_puede_reutilizar_para_otro_socio(): void
    {
        $this->acceso(['clave_solicitud' => 'abc'])->assertCreated();
        $this->acceso(['clave_solicitud' => 'abc', 'socio_id' => $this->socio('B02', 'Luis Paz')])->assertUnprocessable();
    }

    public function test_pausa_con_historial_y_reanudacion_automatica(): void
    {
        $id = $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
        $this->abonarParaIngreso($id);
        $pausa = ['dias' => 3, 'motivo' => 'Viaje'];
        $this->postJson("/api/membresias/$id/pausas", $pausa)->assertCreated()->assertJsonPath('fin_exclusivo', '2027-03-03');
        $this->postJson("/api/membresias/$id/pausas", $pausa)->assertUnprocessable();
        $this->acceso()->assertJsonPath('resultado', 'rechazado');
        $this->getJson('/api/membresias?activas=1')->assertJsonCount(0, 'data');
        $this->travel(3)->days();
        $this->acceso()->assertJsonPath('resultado', 'permitido');
        $this->getJson("/api/membresias/$id")->assertJsonCount(1, 'pausas');
    }

    public function test_horario_y_sesiones_conservan_condiciones_de_compra(): void
    {
        $id = $this->datos['plan_id'];
        $this->putJson("/api/planes/$id", ['sesiones' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '20:00'])->assertOk();
        $this->abonarParaIngreso($this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id'));
        $this->putJson("/api/planes/$id", ['sesiones' => 10, 'hora_inicio' => null, 'hora_fin' => null])->assertOk();
        $this->acceso()->assertJsonPath('resultado', 'rechazado');
        $this->travel(12)->hours();
        $this->acceso()->assertJsonPath('resultado', 'permitido');
        $this->acceso(['tipo' => 'salida'])->assertCreated();
        $this->acceso()->assertJsonPath('motivo', 'Sin sesiones disponibles');
    }

    public function test_pausa_web_no_invade_renovacion_y_muestra_historial(): void
    {
        $id = $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
        $this->post("/membresias/$id/pausas", ['dias' => 2, 'motivo' => 'Viaje'])->assertSessionHas('exito');
        $this->get('/membresias?estado=pausadas')->assertOk()->assertSee('Viaje')->assertSee('Pausada');
        $this->get('/socios/'.$this->datos['socio_id'])->assertOk()->assertSee('Pausada');
        $this->travel(2)->days();
        $this->postJson('/api/membresias', $this->datos)->assertCreated();
        $this->postJson("/api/membresias/$id/pausas", ['dias' => 1, 'motivo' => 'Viaje'])->assertUnprocessable();
        $this->assertSame(1, DB::table('pausas_membresia')->where('membresia_id', $id)->count());
    }

    public function test_salida_web_tras_cancelacion_y_reporte_nocturno(): void
    {
        $id = $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
        $this->abonarParaIngreso($id);
        $this->acceso()->assertJsonPath('resultado', 'permitido');
        $this->getJson('/api/dashboard/resumen')->assertJsonPath('accesos_hoy.permitidos', 1);
        $this->get('/acceso')->assertOk()->assertSee('1 presentes');
        $this->patchJson("/api/membresias/$id/cancelar")->assertOk();
        $this->post('/acceso/registrar', ['tipo' => 'salida', 'busqueda' => 'A01'] + $this->datos)->assertSessionHas('ultimo_acceso.resultado', 'salida');
        $this->get('/accesos?fecha=2027-01-31')->assertOk()->assertSee('Salida 21:00');
        $this->acceso()->assertJsonPath('resultado', 'rechazado');
    }

    public function test_plan_web_valida_horario_y_cupo(): void
    {
        $plan = ['nombre' => 'Mañanas', 'precio' => '50.00', 'unidad' => 'dia', 'duracion' => 7, 'sesiones' => 2, 'hora_inicio' => '06:00'];
        $this->post('/planes', $plan)->assertSessionHasErrors('hora_fin');
        $this->post('/planes', $plan + ['hora_fin' => '12:00'])->assertSessionHas('exito');
        $this->get('/planes')->assertOk()->assertSee('Sesiones por periodo');
        $this->assertDatabaseHas('planes', ['nombre' => 'Mañanas', 'sesiones' => 2, 'organizacion_id' => $this->org]);
    }
}
