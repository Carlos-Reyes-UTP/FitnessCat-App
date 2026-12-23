<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class TemporalesEstadoTest extends TestCase
{
    public function test_temporales_estado_maneja_totales_nulos_sin_fallar(): void
    {
        $consulta = Mockery::mock();
        $consulta->shouldReceive('orderByDesc')->once()->with('inicio_en')->andReturnSelf();
        $consulta->shouldReceive('limit')->once()->with(10)->andReturnSelf();
        $consulta->shouldReceive('get')->once()->andReturn(collect([
            (object) [
                'periodo' => '2027-01-07',
                'simulacion' => true,
                'inicio_en' => '2027-01-07 05:00:00',
                'fin_en' => null,
                'totales' => 'null',
            ],
            (object) [
                'periodo' => '2027-01-08',
                'simulacion' => true,
                'inicio_en' => '2027-01-08 05:00:00',
                'fin_en' => null,
                'totales' => null,
            ],
            (object) [
                'periodo' => '2027-01-09',
                'simulacion' => false,
                'inicio_en' => '2027-01-09 05:00:00',
                'fin_en' => '2027-01-09 05:01:00',
                'totales' => null,
            ],
            (object) [
                'periodo' => '2027-01-10',
                'simulacion' => true,
                'inicio_en' => '2027-01-10 05:00:00',
                'fin_en' => '2027-01-10 05:01:00',
                'totales' => '{"password_reset_tokens":3}',
            ],
        ]));

        DB::shouldReceive('table')->once()->with('limpiezas_temporales')->andReturn($consulta);
        config(['fitnesscat.limpieza.aplicar' => false]);

        $this->artisan('temporales:estado')
            ->expectsOutputToContain('Modo automático de simulación')
            ->expectsOutputToContain('2027-01-07')
            ->expectsOutputToContain('2027-01-08')
            ->expectsOutputToContain('En curso')
            ->expectsOutputToContain('2027-01-09')
            ->expectsOutputToContain('Sin totales')
            ->expectsOutputToContain('2027-01-10')
            ->expectsOutputToContain('password_reset_tokens')
            ->assertSuccessful();
    }
}
