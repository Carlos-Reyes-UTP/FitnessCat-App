<?php

namespace Tests\Feature;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Organizacion\Jobs\EjecutarTareaDiaria;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Services\TareasDiariasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class VencimientosSaasTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    private ContratoServicio $contrato;

    private SuscripcionService $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitnesscat.modalidad' => 'nube', 'fitnesscat.gracia_dias' => 3,
            'fitnesscat.lectura_dias' => 7, 'fitnesscat.aviso_vencimiento_dias' => 7]);
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00 UTC'));
        $this->contrato = $this->registrarPropietario('diario')->contratosServicio()->firstOrFail();
        $this->servicio = app(SuscripcionService::class);
    }

    private function pagar(string $inicio, string $fin, ?int $oferta = null): void
    {
        $this->servicio->registrarPeriodo($this->contrato, [
            'oferta_id' => $oferta ?? $this->contrato->oferta_inicial_id,
            'fecha_inicio' => $inicio, 'fin_exclusivo' => $fin,
            'dia_facturacion' => 1, 'comprobante' => 'SAAS-'.$inicio,
        ], auth()->id());
    }

    private function programar(): EjecutarTareaDiaria
    {
        $this->artisan('tareas:programar')->assertSuccessful();
        $id = DB::table('ejecuciones_tareas')->where('tarea', 'vencimientos_saas')
            ->where('organizacion_id', $this->contrato->organizacion_id)
            ->where('periodo', now('America/Lima')->toDateString())->sole()->id;

        return new EjecutarTareaDiaria($id);
    }

    private function comprobar(string $estado, bool $aviso = false): void
    {
        $trabajo = $this->programar();
        $trabajo->handle(app(TareasDiariasService::class));
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $trabajo->ejecucionId,
            'estado' => 'completada', 'intentos' => 1]);
        $this->contrato->refresh();
        $this->assertSame($estado, $this->contrato->estado_saas);
        $this->assertSame($aviso, $this->contrato->aviso_saas);
        $this->assertSame($estado, app(PlanComercialService::class)->resumen($this->contrato->organizacion_id)['estado']);
    }

    public function test_prueba_avisa_y_vence_a_medianoche_de_lima_sin_gracia(): void
    {
        $this->comprobar('prueba');
        $this->travelTo(Carbon::parse('2027-01-15 04:59:59 UTC'));
        $this->comprobar('prueba', true);
        config(['fitnesscat.administradores' => [auth()->id()]]);
        $this->get('/plataforma')->assertOk()->assertSee('Vencimiento próximo')->assertSee('14/01/2027');
        $this->travel(1)->seconds();
        $this->comprobar('solo_lectura');
        $this->putJson('/api/organizacion', ['nombre' => 'Cambio'])->assertForbidden();
        $this->get('/suscripcion')->assertOk()->assertSee('Solo lectura')->assertDontSee('Suscripción activa');
        $this->travel(7)->days();
        $this->comprobar('suspendida');
        $this->getJson('/api/organizacion')->assertForbidden();
        $this->get('/suscripcion')->assertOk()->assertSee('Suscripción suspendida');
        $this->assertNull($this->contrato->organizacion->suspendida_en);
    }

    public function test_fin_pagado_gracia_lectura_suspension_y_pago_posterior(): void
    {
        $this->pagar('2027-01-01', '2027-02-01');
        $this->travelTo(Carbon::parse('2027-02-01 05:00:00 UTC'));
        $this->comprobar('gracia');
        $this->get('/suscripcion')->assertSee('Periodo de gracia')
            ->assertSee('Renueva durante los días de gracia')->assertSee('rounded-card bg-alert-bg');
        $this->get("/suscripcion/{$this->contrato->id}/periodos")->assertOk()
            ->assertSee('Periodo de gracia')->assertSee('2027-01-31');
        $this->travel(3)->days();
        $this->comprobar('solo_lectura');
        $this->travel(7)->days();
        $this->comprobar('suspendida');
        $this->pagar('2027-02-11', '2027-03-11');
        $this->assertSame('vigente', $this->contrato->refresh()->estado_saas);
        $this->getJson('/api/organizacion')->assertOk();
        $this->assertSame(2, $this->contrato->periodos()->count());
    }

    public function test_relee_pago_antes_de_procesar_un_atraso_y_descarta_duplicados(): void
    {
        $this->travel(24)->days();
        $atraso = $this->programar();
        $this->travel(1)->day();
        $actual = $this->programar();
        $this->pagar('2027-01-26', '2027-02-26');
        $servicio = app(TareasDiariasService::class);
        Queue::connection('database')->pushOn('pruebas_saas', $actual);
        app('queue.worker')->runNextJob('database', 'pruebas_saas', new WorkerOptions(sleep: 0));
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $actual->ejecucionId, 'estado' => 'completada']);
        $atraso->handle($servicio);
        $atraso->handle($servicio);
        $this->assertSame(0, $servicio->programar());
        $this->assertSame('vigente', $this->contrato->refresh()->estado_saas);
        $this->assertSame('2027-02-25', $this->contrato->vigencia_saas_hasta->toDateString());
        $this->assertSame(1, $this->contrato->periodos()->count());
        $fila = DB::table('ejecuciones_tareas')->find($atraso->ejecucionId);
        $this->assertSame(1, $fila->intentos);
        $this->assertStringContainsString('2027-01-26 · vigente', $fila->resultado);
    }

    public function test_renovacion_continua_elimina_aviso_sin_adelantar_el_plan_futuro(): void
    {
        $this->pagar('2027-01-01', '2027-02-01');
        $this->travel(24)->days();
        $this->comprobar('vigente', true);
        $basico = OfertaComercial::where('modalidad', 'nube')->where('nivel', 'basico')->firstOrFail();
        $this->pagar('2027-02-01', '2027-03-01', $basico->id);
        $this->assertFalse($this->contrato->refresh()->aviso_saas);
        $this->assertSame('2027-02-28', $this->contrato->vigencia_saas_hasta->toDateString());
        $plan = app(PlanComercialService::class);
        $this->assertSame('profesional', $plan->resumen($this->contrato->organizacion_id)['nivel']);
        $this->get('/suscripcion')->assertDontSee('Tu suscripción vence pronto');
        $this->travel(7)->days();
        $this->comprobar('vigente');
        $this->assertSame('basico', $plan->resumen($this->contrato->organizacion_id)['nivel']);
    }

    public function test_un_pago_futuro_con_interrupcion_no_cubre_el_intervalo_ni_quita_suspension_manual(): void
    {
        $this->pagar('2027-02-01', '2027-03-01');
        $this->travel(23)->days();
        $this->comprobar('suspendida');
        $org = $this->contrato->organizacion;
        $org->forceFill(['suspendida_en' => now()])->save();
        $this->travel(8)->days();
        $this->programar()->handle(app(TareasDiariasService::class));
        $this->assertSame('vigente', $this->contrato->refresh()->estado_saas);
        $this->assertNotNull($org->refresh()->suspendida_en);
        $this->getJson('/api/organizacion')->assertForbidden();
    }

    public function test_cancelacion_respeta_lo_pagado_y_excluye_gracia(): void
    {
        $this->pagar('2027-01-01', '2027-02-01');
        $this->servicio->cancelarContrato($this->contrato, null, '2027-01-01');
        $this->comprobar('vigente');
        $this->travel(31)->days();
        $this->comprobar('solo_lectura');
        $this->servicio->habilitarRenovacion($this->contrato);
        $this->assertSame('gracia', $this->contrato->refresh()->estado_saas);
    }

    public function test_aisla_organizaciones_y_omite_la_instalacion_local(): void
    {
        $otra = Organizacion::create([
            'nombre' => 'Otra organización', 'identificador' => 'otra-saas', 'moneda' => 'PEN',
        ]);
        $otroContrato = $this->servicio->crearContrato($otra->id, [
            'modalidad' => 'nube', 'oferta_inicial_id' => $this->contrato->oferta_inicial_id,
        ], '2026-01-01');
        $local = $this->servicio->crearContrato($this->contrato->organizacion_id, [
            'modalidad' => 'local', 'sede_id' => $this->contrato->organizacion->sedes()->firstOrFail()->id,
            'oferta_inicial_id' => OfertaComercial::where('modalidad', 'local')->firstOrFail()->id,
        ], '2027-01-01');
        config(['fitnesscat.modalidad' => 'local']);
        $this->artisan('tareas:programar')->assertSuccessful();
        $this->assertDatabaseMissing('ejecuciones_tareas', ['organizacion_id' => $this->contrato->organizacion_id, 'tarea' => 'vencimientos_saas']);
        config(['fitnesscat.modalidad' => 'nube']);
        $this->comprobar('prueba');
        $this->assertNull($otroContrato->refresh()->revisado_saas_en);
        $this->servicio->revisarVencimientoSaas($otra->id);
        $this->assertSame('suspendida', $otroContrato->refresh()->estado_saas);
        $this->assertSame('prueba', $this->contrato->refresh()->estado_saas);
        $this->assertNull($local->refresh()->revisado_saas_en);
        $this->assertDatabaseMissing('contratos_servicio', ['estado_saas' => 'prueba', 'modalidad' => 'local']);
    }
}
