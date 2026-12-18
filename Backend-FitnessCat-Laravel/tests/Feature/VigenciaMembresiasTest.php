<?php

namespace Tests\Feature;

use App\Modules\Membresias\Services\MembresiaService;
use App\Modules\Organizacion\Jobs\EjecutarTareaDiaria;
use App\Modules\Organizacion\Services\TareasDiariasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VigenciaMembresiasTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private int $organizacionId;

    /** @var array{sede_id:int, socio_id:int, plan_id:int} */
    private array $datos;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00 UTC'));
        $this->crearGimnasio('vigencias');
    }

    private function crearGimnasio(string $nombre): void
    {
        $org = $this->registrarPropietario($nombre);
        $this->organizacionId = $org->id;
        $this->datos = [
            'sede_id' => $org->sedes()->firstOrFail()->id,
            'socio_id' => $this->postJson('/api/socios', ['numero_socio' => 'V01', 'nombre_completo' => 'Ana Prado'])->assertCreated()->json('id'),
            'plan_id' => $this->postJson('/api/planes', [
                'nombre' => 'Cuatro días', 'duracion' => 4, 'unidad' => 'dia',
                'precio_centimos' => 3500, 'sesiones' => 2,
            ])->assertCreated()->json('id'),
        ];
    }

    private function alta(): int
    {
        return $this->postJson('/api/membresias', $this->datos)->assertCreated()->json('id');
    }

    private function pausar(int $id, int $dias = 2): void
    {
        $this->postJson("/api/membresias/{$id}/pausas", ['dias' => $dias, 'motivo' => 'Viaje'])
            ->assertCreated()->assertJsonPath('vigencia.estado_vigencia', 'pausada');
    }

    private function programar(): EjecutarTareaDiaria
    {
        $this->artisan('tareas:programar')->assertSuccessful();
        $fila = DB::table('ejecuciones_tareas')->where('organizacion_id', $this->organizacionId)
            ->where('tarea', 'vigencia_membresias')->where('periodo', now('America/Lima')->toDateString())->sole();

        return new EjecutarTareaDiaria($fila->id);
    }

    private function comprobar(int $id, string $estado, ?string $proximo): void
    {
        $this->assertDatabaseHas('membresias', [
            'id' => $id, 'estado_vigencia' => $estado, 'proximo_cambio' => $proximo,
        ]);
        $this->getJson("/api/membresias/{$id}")->assertOk()
            ->assertJsonPath('vigencia.estado_vigencia', $estado)->assertJsonPath('vigencia.proximo_cambio', $proximo);
    }

    public function test_reanuda_a_medianoche_de_lima_sin_repetir_extension_ni_reponer_sesiones(): void
    {
        $id = $this->alta();
        $this->abonarParaIngreso($id);
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'permitido');
        $this->postJson('/api/accesos/registrar', ['tipo' => 'salida'] + $this->datos)->assertCreated();
        $this->pausar($id);
        $this->comprobar($id, 'pausada', '2027-01-03');
        $this->get('/membresias?estado=pausadas')->assertOk()->assertSee('Retorno 03/01/2027');
        $this->travelTo(Carbon::parse('2027-01-03 04:59:59 UTC'));
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Membresía pausada');
        $this->travel(1)->seconds();
        $trabajo = $this->programar();
        $this->getJson('/api/membresias?activas=1')->assertJsonPath('data.0.vigencia.estado_vigencia', 'vigente');
        Queue::connection('database')->pushOn('pruebas_membresias', $trabajo);
        app('queue.worker')->runNextJob('database', 'pruebas_membresias', new WorkerOptions(sleep: 0));
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $trabajo->ejecucionId, 'estado' => 'completada']);
        $this->programar()->handle(app(TareasDiariasService::class));
        $fila = DB::table('ejecuciones_tareas')->find($trabajo->ejecucionId);
        $this->assertSame(1, $fila->intentos);
        $this->assertStringContainsString('reanudadas 1', $fila->resultado);
        $this->comprobar($id, 'vigente', '2027-01-07');
        $this->assertSame(1, DB::table('pausas_membresia')->where('membresia_id', $id)->count());
        $this->assertDatabaseHas('membresias', ['id' => $id, 'fin_exclusivo' => '2027-01-07', 'precio_centimos' => 3500, 'sesiones' => 2]);
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'permitido');
        $this->postJson('/api/accesos/registrar', ['tipo' => 'salida'] + $this->datos)->assertCreated();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Sin sesiones disponibles');
    }

    public function test_la_renovacion_comienza_al_vencer_la_anterior_sin_solapar_la_pausa(): void
    {
        $primera = $this->alta();
        $this->pausar($primera);
        $segunda = $this->alta();
        $this->comprobar($segunda, 'programada', '2027-01-07');
        $this->get('/membresias?estado=programadas')->assertOk()->assertSee('Ana Prado')->assertSee('07/01/2027')->assertDontSee('Viaje');
        $this->travel(5)->days();
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->comprobar($primera, 'vigente', '2027-01-07');
        $this->comprobar($segunda, 'programada', '2027-01-07');
        $this->travel(1)->day();
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->comprobar($primera, 'vencida', null);
        $this->comprobar($segunda, 'vigente', '2027-01-11');
        $this->getJson('/api/membresias?activas=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $segunda);
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('membresia_id', $segunda);
    }

    public function test_un_atraso_no_reabre_una_membresia_que_ya_vencio(): void
    {
        $id = $this->alta();
        $this->pausar($id);
        $atraso = $this->programar();
        $this->travel(6)->days();
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('motivo', 'Sin membresía vigente');
        $this->programar()->handle(app(TareasDiariasService::class));
        $atraso->handle(app(TareasDiariasService::class));
        $this->comprobar($id, 'vencida', null);
        $this->assertDatabaseHas('membresias', ['id' => $id, 'cancelado_en' => null, 'fin_exclusivo' => '2027-01-07']);
        $this->assertSame(1, DB::table('membresias')->where('organizacion_id', $this->organizacionId)->count());
    }

    public function test_cancelacion_durante_la_pausa_prevalece_sobre_el_trabajo_encolado(): void
    {
        $id = $this->alta();
        $this->pausar($id);
        $trabajo = $this->programar();
        $this->patchJson("/api/membresias/{$id}/cancelar")->assertOk();
        $this->travel(3)->days();
        $trabajo->handle(app(TareasDiariasService::class));
        $this->comprobar($id, 'cancelada', null);
        $this->postJson('/api/accesos/registrar', $this->datos)->assertJsonPath('resultado', 'rechazado');
    }

    public function test_una_pausa_nueva_reemplaza_el_retorno_pendiente(): void
    {
        $id = $this->alta();
        $this->pausar($id);
        $this->travel(2)->days();
        $trabajo = $this->programar();
        $this->pausar($id, 1);
        $trabajo->handle(app(TareasDiariasService::class));
        $this->comprobar($id, 'pausada', '2027-01-04');
        $this->travel(1)->day();
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->comprobar($id, 'vigente', '2027-01-08');
    }

    public function test_inicializa_registros_anteriores_solo_en_la_organizacion_revisada(): void
    {
        $primera = $this->alta();
        auth()->shouldUse('web');
        $this->post('/logout')->assertRedirect('/login');
        auth()->forgetGuards();
        $this->crearGimnasio('segundo');
        $segunda = $this->alta();
        DB::table('membresias')->whereIn('id', [$primera, $segunda])->update(['estado_vigencia' => null, 'proximo_cambio' => null]);
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->comprobar($segunda, 'vigente', '2027-01-05');
        $this->assertDatabaseHas('membresias', ['id' => $primera, 'estado_vigencia' => null]);
        $this->assertStringContainsString('Revisadas 0', app(MembresiaService::class)->revisarVigencias($this->organizacionId));
    }
}
