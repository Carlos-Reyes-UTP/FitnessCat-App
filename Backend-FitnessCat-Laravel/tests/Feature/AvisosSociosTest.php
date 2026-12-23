<?php

namespace Tests\Feature;

use App\Modules\Organizacion\Jobs\EjecutarTareaDiaria;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Services\TareasDiariasService;
use App\Modules\Socios\Jobs\EnviarAvisoSocio;
use App\Modules\Socios\Services\AvisosSociosService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class AvisosSociosTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi, \Tests\CorreoLocal;

    private int $org;

    private int $sede;

    private int $plan;

    private AvisosSociosService $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitnesscat.avisos_socios_enviar' => false, 'fitnesscat.socios_vencimiento_dias' => 7,
            'fitnesscat.socios_inactividad_dias' => 14]);
        $this->travelTo(Carbon::parse('2027-01-01 12:00:00 UTC'));
        $org = $this->registrarPropietario('avisos');
        $this->org = $org->id;
        $this->sede = $org->sedes()->firstOrFail()->id;
        $this->plan = $this->postJson('/api/planes', [
            'nombre' => 'Treinta días', 'duracion' => 30, 'unidad' => 'dia', 'precio_centimos' => 5000,
        ])->assertCreated()->json('id');
        $this->servicio = app(AvisosSociosService::class);
    }

    private function alta(string $numero = 'A01', ?string $correo = 'socio@example.test', string $inicio = '2026-12-09'): int
    {
        $id = $this->postJson('/api/socios', ['numero_socio' => $numero, 'nombre_completo' => 'Ana '.$numero,
            'correo' => $correo, 'fecha_alta' => $inicio])->assertCreated()->json('id');
        $this->postJson('/api/membresias', ['socio_id' => $id, 'plan_id' => $this->plan,
            'sede_id' => $this->sede, 'fecha_inicio' => $inicio])->assertCreated();

        return $id;
    }

    private function trabajo(int $socio): EnviarAvisoSocio
    {
        $aviso = DB::table('avisos_socios')->where('organizacion_id', $this->org)
            ->where('socio_id', $socio)->where('estado', 'pendiente')->sole();

        return new EnviarAvisoSocio($aviso->id);
    }

    public function test_ciclo_integral_de_fase_7_con_trabajador_y_segunda_revision(): void
    {
        config(['fitnesscat.limpieza.aplicar' => false, 'fitnesscat.limpieza.tokens_dias' => 1,
            'fitnesscat.turno_alerta_horas' => 12, 'fitnesscat.turno_inactividad_minutos' => 60]);
        DB::table('turnos_caja')
            ->where('organizacion_id', '!=', $this->org)
            ->whereNull('cerrado_en')
            ->whereNull('alertado_en')
            ->update(['alertado_en' => now()]);
        DB::table('password_reset_tokens')->delete();
        $cola = Queue::connection('database');
        $this->assertSame(0, $cola->size('automatizaciones'));
        $socio = $this->alta();
        $venceHoy = $this->alta('A02', 'otro@example.test', '2026-12-03');
        $punto = DB::table('puntos_venta')->where('organizacion_id', $this->org)->first();
        $turno = $this->postJson('/api/caja/turnos/abrir', [
            'sede_id' => $this->sede, 'punto_venta_id' => $punto->id, 'apertura_centimos' => 500,
        ])->assertCreated()->json('id');
        DB::table('password_reset_tokens')->insert([
            'email' => 'ciclo@example.test', 'token' => 'prueba', 'created_at' => now()->subDays(2),
        ]);
        $this->travel(1)->day();
        $tareas = ['comprobacion_diaria', 'vigencia_membresias', 'avisos_socios'];
        if (config('fitnesscat.modalidad') === 'nube') {
            $tareas[] = 'vencimientos_saas';
        }
        $worker = app('queue.worker');
        foreach ([1, 0] as $alertasNuevas) {
            $this->artisan('tareas:programar')->assertSuccessful();
            $this->artisan('caja:revisar-turnos')->expectsOutputToContain('generadas: '.$alertasNuevas)->assertSuccessful();
            $this->artisan('temporales:limpiar --programada')->assertSuccessful();
            for ($i = 0; $i < 50 && $cola->size('automatizaciones') > 0; $i++) {
                $worker->runNextJob('database', 'automatizaciones', new WorkerOptions(sleep: 0));
            }
            $this->assertSame(0, $cola->size('automatizaciones'));
            $this->assertEqualsCanonicalizing($tareas, DB::table('ejecuciones_tareas')
                ->where('organizacion_id', $this->org)->where('periodo', '2027-01-02')
                ->where('estado', 'completada')->where('intentos', 1)->pluck('tarea')->all());
            $this->assertDatabaseHas('membresias', ['socio_id' => $venceHoy, 'estado_vigencia' => 'vencida']);
            $this->assertDatabaseHas('avisos_socios', ['socio_id' => $socio, 'estado' => 'simulado']);
            $this->assertDatabaseMissing('avisos_socios', ['socio_id' => $venceHoy]);
            $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
            $this->assertNotNull(DB::table('turnos_caja')->where('id', $turno)->value('alertado_en'));
            $registro = DB::table('limpiezas_temporales')->where('periodo', '2027-01-02')->sole();
            $this->assertTrue($registro->simulacion);
            $this->assertSame(1, json_decode($registro->totales, true)['password_reset_tokens']);
            $this->assertDatabaseHas('password_reset_tokens', ['email' => 'ciclo@example.test']);
        }
    }

    public function test_programador_y_cola_simulan_el_vencimiento_una_sola_vez(): void
    {
        $id = $this->alta();
        $this->artisan('tareas:programar')->assertSuccessful();
        $fila = DB::table('ejecuciones_tareas')->where('organizacion_id', $this->org)->where('tarea', 'avisos_socios')->sole();
        (new EjecutarTareaDiaria($fila->id))->handle(app(TareasDiariasService::class));
        $trabajo = $this->trabajo($id);
        $trabajo->handle($this->servicio);
        $trabajo->handle($this->servicio);
        $this->travel(1)->day();
        $this->servicio->programar($this->org);
        $this->assertSame(1, DB::table('avisos_socios')->where('organizacion_id', $this->org)->count());
        $mensajes = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $mensajes);
        $mensaje = $mensajes->first()->getOriginalMessage();
        $this->assertSame('socio@example.test', $mensaje->getTo()[0]->getAddress());
        $this->assertStringContainsString('07/01/2027', $mensaje->getSubject());
        $this->assertStringContainsString('Gym avisos', $mensaje->getHtmlBody());
        $this->get("/socios/{$id}")->assertOk()->assertSee('Vencimiento de membresía')->assertSee('Simulado');
    }

    public function test_inactividad_cuenta_dias_de_lima_y_se_reinicia_con_visita_permitida(): void
    {
        $id = $this->alta(inicio: '2026-12-19');
        $this->abonarParaIngreso(DB::table('membresias')->where('socio_id', $id)->value('id'));
        $this->travelTo(Carbon::parse('2027-01-02 04:59:59 UTC'));
        $this->servicio->programar($this->org);
        $this->assertDatabaseMissing('avisos_socios', ['socio_id' => $id]);
        $this->travel(1)->seconds();
        $this->servicio->programar($this->org);
        $trabajo = $this->trabajo($id);
        $this->postJson('/api/accesos/registrar', ['socio_id' => $id, 'sede_id' => $this->sede])->assertJsonPath('resultado', 'permitido');
        $trabajo->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['id' => $trabajo->avisoId, 'estado' => 'omitido']);
        config(['fitnesscat.socios_inactividad_dias' => 2]);
        $this->travel(2)->days();
        $this->servicio->programar($this->org);
        $this->trabajo($id)->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $id, 'tipo' => 'inactividad', 'referencia' => '2027-01-02', 'estado' => 'simulado']);
        $this->assertStringContainsString('Te esperamos', Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getSubject());
    }

    public function test_pausa_y_renovacion_continua_invalidan_correos_pendientes(): void
    {
        $primero = $this->alta();
        $segundo = $this->alta('A02', inicio: '2026-12-16');
        $this->servicio->programar($this->org);
        $renovacion = $this->trabajo($primero);
        $pausa = $this->trabajo($segundo);
        $this->postJson('/api/membresias', ['socio_id' => $primero, 'plan_id' => $this->plan, 'sede_id' => $this->sede])->assertCreated();
        $membresia = DB::table('membresias')->where('socio_id', $segundo)->value('id');
        $this->postJson("/api/membresias/{$membresia}/pausas", ['dias' => 2, 'motivo' => 'Viaje'])->assertCreated();
        $renovacion->handle($this->servicio);
        $pausa->handle($this->servicio);
        $this->travel(2)->days();
        $this->servicio->programar($this->org);
        $this->assertSame(2, DB::table('avisos_socios')->where('organizacion_id', $this->org)->where('estado', 'omitido')->count());
        $this->assertDatabaseMissing('avisos_socios', ['organizacion_id' => $this->org, 'estado' => 'pendiente']);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_omite_socios_sin_correo_inactivos_y_membresias_fuera_de_vigencia(): void
    {
        $this->alta('A01', null);
        $inactivo = $this->alta('A02');
        DB::table('socios')->where('id', $inactivo)->update(['desactivado_en' => now()]);
        $this->alta('A03', inicio: '2026-11-01');
        $cancelado = $this->alta('A04');
        $id = DB::table('membresias')->where('socio_id', $cancelado)->value('id');
        $this->patchJson("/api/membresias/{$id}/cancelar")->assertOk();
        $this->assertStringContainsString('Sin correo válido 1', $this->servicio->programar($this->org));
        $this->assertDatabaseMissing('avisos_socios', ['organizacion_id' => $this->org]);
    }

    public function test_un_fallo_transitorio_no_repite_el_correo_que_ya_salio(): void
    {
        $primero = $this->alta();
        $segundo = $this->alta('A02', 'otro@example.test');
        $this->servicio->programar($this->org);
        $entregado = $this->trabajo($primero);
        $entregado->handle($this->servicio);
        $fallar = true;
        Event::listen(MessageSending::class, function () use (&$fallar): void {
            if ($fallar) {
                $fallar = false;
                throw new RuntimeException('Correo fuera de servicio');
            }
        });
        $trabajo = $this->trabajo($segundo);
        Queue::connection('database')->pushOn('pruebas_avisos', $trabajo);
        $worker = app('queue.worker');
        $worker->runNextJob('database', 'pruebas_avisos', new WorkerOptions(sleep: 0));
        $this->assertDatabaseHas('avisos_socios', ['id' => $trabajo->avisoId, 'estado' => 'reintentando', 'intentos' => 1]);
        $this->travel(61)->seconds();
        $worker->runNextJob('database', 'pruebas_avisos', new WorkerOptions(sleep: 0));
        $entregado->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['id' => $trabajo->avisoId, 'estado' => 'simulado', 'intentos' => 2]);
        $this->assertCount(2, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_un_envio_reservado_no_se_repite_si_se_interrumpe_el_trabajador(): void
    {
        $socio = $this->alta();
        $this->servicio->programar($this->org);
        $trabajo = $this->trabajo($socio);
        $this->assertNotNull($this->servicio->reservar($trabajo->avisoId));
        $trabajo->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['id' => $trabajo->avisoId, 'estado' => 'enviando', 'intentos' => 1]);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_smtp_local_acepta_un_aviso_y_el_reintento_no_repite_la_entrega(): void
    {
        $id = $this->alta();
        config(['fitnesscat.avisos_socios_enviar' => true]);
        $this->servicio->programar($this->org);
        $trabajo = $this->trabajo($id);
        $this->recibirCorreo('socio@example.test', null, function () use ($trabajo) {
            $trabajo->handle($this->servicio);
            $trabajo->handle($this->servicio);
        });
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $id, 'estado' => 'enviado', 'intentos' => 1]);
    }

    public function test_el_modo_de_envio_relee_el_correo_y_se_puede_desactivar_con_avisos_en_cola(): void
    {
        $primero = $this->alta();
        $segundo = $this->alta('A02');
        $memoria = Mail::mailer('array');
        Mail::shouldReceive('mailer')->once()->with('smtp')->andReturn($memoria);
        config(['fitnesscat.avisos_socios_enviar' => true, 'mail.default' => 'smtp']);
        $this->servicio->programar($this->org);
        $trabajo = $this->trabajo($primero);
        DB::table('socios')->where('id', $primero)->update(['correo' => 'nuevo@example.test']);
        $trabajo->handle($this->servicio);
        $trabajo->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $primero, 'estado' => 'enviado', 'intentos' => 1]);
        $this->assertSame('nuevo@example.test', $memoria->getSymfonyTransport()->messages()->sole()->getOriginalMessage()->getTo()[0]->getAddress());
        config(['fitnesscat.avisos_socios_enviar' => false]);
        $this->trabajo($segundo)->handle($this->servicio);
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $segundo, 'estado' => 'omitido', 'intentos' => 0]);
    }

    public function test_los_rechazos_no_cuentan_como_visitas_y_no_hay_recordatorio_diario(): void
    {
        $id = $this->alta(inicio: '2026-12-17');
        $membresia = DB::table('membresias')->where('socio_id', $id)->value('id');
        DB::table('membresias')->where('id', $membresia)->update(['hora_inicio' => '10:00', 'hora_fin' => '11:00']);
        $this->postJson('/api/accesos/registrar', ['socio_id' => $id, 'sede_id' => $this->sede])
            ->assertJsonPath('resultado', 'rechazado');
        $this->servicio->programar($this->org);
        $this->trabajo($id)->handle($this->servicio);
        $this->travel(2)->days();
        $this->servicio->programar($this->org);
        $this->assertSame(1, DB::table('avisos_socios')->where('socio_id', $id)->count());
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $id, 'tipo' => 'inactividad', 'estado' => 'simulado']);
    }

    public function test_solo_se_revisan_los_socios_del_gimnasio_solicitado(): void
    {
        $primero = $this->alta();
        $otra = Organizacion::create([
            'nombre' => 'Otro gimnasio', 'identificador' => 'otro-avisos', 'moneda' => 'PEN',
        ]);
        $this->servicio->programar($otra->id);
        $this->assertDatabaseMissing('avisos_socios', ['socio_id' => $primero]);
        $this->servicio->programar($this->org);
        $this->assertDatabaseHas('avisos_socios', ['socio_id' => $primero, 'organizacion_id' => $this->org]);
    }
}
