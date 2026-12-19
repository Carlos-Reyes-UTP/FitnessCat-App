<?php

namespace Tests\Feature;

use App\Modules\Organizacion\Jobs\EjecutarTareaDiaria;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Services\TareasDiariasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class TareasDiariasTest extends TestCase
{
    use DatabaseTransactions;

    public function test_si_falla_la_cola_el_periodo_queda_disponible_para_el_siguiente_ciclo(): void
    {
        $org = $this->crearOrganizacion();
        $servicio = app(TareasDiariasService::class);
        $fallar = true;
        Event::listen(JobQueueing::class, function (JobQueueing $evento) use (&$fallar, $org): void {
            if ($fallar && $evento->job instanceof EjecutarTareaDiaria
                && DB::table('ejecuciones_tareas')->where('id', $evento->job->ejecucionId)->where('organizacion_id', $org)->exists()) {
                $fallar = false;
                throw new RuntimeException('Cola no disponible');
            }
        });
        try {
            $servicio->programar();
            $this->fail('Se esperaba un error de encolado.');
        } catch (RuntimeException $error) {
            $this->assertSame('Cola no disponible', $error->getMessage());
        }
        $this->assertDatabaseMissing('ejecuciones_tareas', ['organizacion_id' => $org]);
        $servicio->programar();
        $this->assertDatabaseHas('ejecuciones_tareas', ['organizacion_id' => $org, 'estado' => 'pendiente']);
    }

    private function crearOrganizacion(string $identificador = 'prueba7a'): int
    {
        return Organizacion::create([
            'nombre' => 'Prueba '.$identificador,
            'identificador' => $identificador,
            'moneda' => 'PEN',
        ])->id;
    }

    public function test_estado_acepta_identificadores_enteros_pequenos_y_rechaza_texto(): void
    {
        $this->artisan('tareas:estado', ['--organizacion' => 1])->assertSuccessful();
        $this->artisan('tareas:estado', ['--organizacion' => '1a'])->assertFailed();
    }

    public function test_programa_una_vez_por_organizacion_y_recupera_dias_de_lima(): void
    {
        $a = $this->crearOrganizacion();
        $b = $this->crearOrganizacion('prueba7b');
        $this->travelTo(Carbon::parse('2027-03-01 04:59:59 UTC'));
        $this->artisan('tareas:programar')->assertSuccessful();
        $this->artisan('tareas:programar')->expectsOutput('Ejecuciones encoladas: 0')->assertSuccessful();
        $this->travel(1)->seconds();
        $this->artisan('tareas:programar')->assertSuccessful();
        $this->travel(3)->days();
        $this->artisan('tareas:programar')->assertSuccessful();

        foreach ([$a, $b] as $id) {
            $this->assertSame(['2027-02-28', '2027-03-01', '2027-03-02', '2027-03-03', '2027-03-04'],
                DB::table('ejecuciones_tareas')->where('organizacion_id', $id)->orderBy('periodo')->pluck('periodo')->all());
        }
        $this->artisan('tareas:estado', ['--organizacion' => $a])
            ->expectsOutputToContain('2027-03-04')->doesntExpectOutputToContain('2027-03-03')->assertSuccessful();
        $this->artisan('tareas:estado', ['--organizacion' => $a, '--historial' => true])
            ->expectsOutputToContain('2027-02-28')->assertSuccessful();
    }

    public function test_recupera_una_interrupcion_larga_en_lotes_sin_saltos(): void
    {
        $id = $this->crearOrganizacion();
        $servicio = app(TareasDiariasService::class);
        $servicio->programar();
        $this->travel(35)->days();
        $servicio->programar();
        $filas = DB::table('ejecuciones_tareas')->where('organizacion_id', $id);
        $this->assertSame(32, $filas->count());
        $servicio->programar();
        $this->assertSame(36, $filas->count());
        $this->assertSame(0, $servicio->programar());
    }

    private function encolarPrueba(int $organizacion): int
    {
        $id = DB::table('ejecuciones_tareas')->insertGetId([
            'organizacion_id' => $organizacion, 'tarea' => 'comprobacion_diaria', 'periodo' => '2027-01-01',
        ]);
        Queue::connection('database')->pushOn('pruebas_7a', new EjecutarTareaDiaria($id));

        return $id;
    }

    private function procesar(): void
    {
        app('queue.worker')->runNextJob('database', 'pruebas_7a', new WorkerOptions(sleep: 0));
    }

    public function test_reintento_revierte_el_efecto_parcial_y_una_entrega_duplicada_no_lo_repite(): void
    {
        $org = $this->crearOrganizacion();
        $id = $this->encolarPrueba($org);
        $servicio = $this->mock(TareasDiariasService::class);
        $servicio->shouldReceive('ejecutar')->once()->andReturnUsing(function () use ($org): never {
            DB::table('organizaciones')->where('id', $org)->update(['nombre' => 'Incompleto']);
            throw new RuntimeException('dato sensible');
        });
        $servicio->shouldReceive('ejecutar')->once()->andReturn('Correcto');
        $this->procesar();
        $this->assertDatabaseHas('organizaciones', ['id' => $org, 'nombre' => 'Prueba prueba7a']);
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $id, 'estado' => 'reintentando', 'intentos' => 1, 'ultimo_error' => 'RuntimeException']);
        $this->procesar();
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $id, 'intentos' => 1]);
        $this->travel(61)->seconds();
        $this->procesar();
        $duplicado = new EjecutarTareaDiaria($id);
        $duplicado->handle($servicio);
        $duplicado->failed(new RuntimeException);
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $id, 'estado' => 'completada', 'intentos' => 2, 'resultado' => 'Correcto']);
        $this->artisan('tareas:estado', ['--pendientes' => true, '--organizacion' => $org])
            ->doesntExpectOutputToContain('Correcto')->assertSuccessful();
    }

    public function test_agota_tres_intentos_y_deja_visible_el_fallo(): void
    {
        $org = $this->crearOrganizacion();
        $id = $this->encolarPrueba($org);
        $this->mock(TareasDiariasService::class)->shouldReceive('ejecutar')->times(3)->andThrow(new RuntimeException);
        $this->procesar();
        $this->travel(61)->seconds();
        $this->procesar();
        $this->travel(299)->seconds();
        $this->procesar();
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $id, 'intentos' => 2]);
        $this->travel(2)->seconds();
        $this->procesar();
        $this->assertDatabaseHas('ejecuciones_tareas', ['id' => $id, 'estado' => 'fallida', 'intentos' => 3]);
        $this->assertDatabaseMissing('jobs', ['queue' => 'pruebas_7a']);
        $this->artisan('tareas:estado', ['--pendientes' => true, '--organizacion' => $org])
            ->expectsOutputToContain('fallida')->expectsOutputToContain('RuntimeException')->assertSuccessful();
    }
}
