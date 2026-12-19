<?php

namespace Tests\Feature;

use App\Support\MonitorAutomatizaciones;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MonitorAutomatizacionesTest extends TestCase
{
    use DatabaseTransactions;

    public function test_estado_distingue_cola_equivocada_caida_y_reinicio(): void
    {
        DB::table('estado_automatizaciones')->delete();
        $this->artisan('tareas:salud')->assertFailed();
        MonitorAutomatizaciones::programador();
        event(new Looping('database', 'default'));
        $this->artisan('tareas:salud')->expectsOutputToContain('Trabajador sin señal')->assertFailed();
        event(new Looping('database', 'default,automatizaciones'));
        $this->artisan('tareas:salud')->assertSuccessful();
        $this->travel(4)->minutes();
        $this->artisan('tareas:salud')->expectsOutputToContain('Programador sin señal')->assertFailed();
        MonitorAutomatizaciones::programador();
        event(new Looping('database', 'automatizaciones'));
        $this->artisan('tareas:salud')->assertSuccessful();
        $this->assertSame(2, DB::table('estado_automatizaciones')->count());
    }

    public function test_un_trabajo_atrasado_requiere_revision_aunque_haya_senal(): void
    {
        MonitorAutomatizaciones::programador();
        event(new Looping('database', 'automatizaciones'));
        DB::table('jobs')->insert(['queue' => 'automatizaciones', 'payload' => '{}', 'attempts' => 0,
            'created_at' => now()->subMinutes(20)->timestamp, 'available_at' => now()->subMinutes(15)->timestamp]);
        $this->artisan('tareas:salud')->expectsOutputToContain('Trabajos atrasados: 1')->assertFailed();
    }
}
