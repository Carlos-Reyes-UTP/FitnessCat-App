<?php

namespace App\Modules\Organizacion\Services;

use App\Modules\Membresias\Services\MembresiaService;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Organizacion\Jobs\EjecutarTareaDiaria;
use App\Modules\Socios\Services\AvisosSociosService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use LogicException;

class TareasDiariasService
{
    private const TAREA = 'comprobacion_diaria';

    private const VENCIMIENTOS = 'vencimientos_saas';

    private const MEMBRESIAS = 'vigencia_membresias';

    private const AVISOS = 'avisos_socios';

    private const ZONA = 'America/Lima';

    private const MAXIMO_DIAS_POR_CICLO = 31;

    public function programar(): int
    {
        if ((config('queue.connections.database.connection') ?? DB::getDefaultConnection()) !== DB::getDefaultConnection()) {
            throw new LogicException('La cola de automatizaciones debe compartir la conexión de las ejecuciones.');
        }

        $hoy = CarbonImmutable::now(self::ZONA)->startOfDay();
        $cantidad = $this->programarTarea(self::TAREA, $hoy);
        $cantidad += $this->programarTarea(self::MEMBRESIAS, $hoy);
        $cantidad += $this->programarTarea(self::AVISOS, $hoy);
        if (config('fitnesscat.modalidad') === 'nube') {
            $cantidad += $this->programarTarea(self::VENCIMIENTOS, $hoy);
        }

        return $cantidad;
    }

    private function programarTarea(string $tarea, CarbonImmutable $hoy): int
    {
        $organizaciones = DB::table('organizaciones')
            ->select('id')
            ->when(in_array($tarea, [self::MEMBRESIAS, self::AVISOS], true), fn ($consulta) => $consulta->whereIn('id',
                DB::table('membresias')->select('organizacion_id')
            ))
            ->when($tarea === self::VENCIMIENTOS, fn ($consulta) => $consulta->whereIn('id',
                DB::table('contratos_servicio')->select('organizacion_id')->where('modalidad', 'nube')
            ))
            ->selectSub(DB::table('ejecuciones_tareas')->selectRaw('max(periodo)')
                ->whereColumn('organizacion_id', 'organizaciones.id')
                ->where('tarea', $tarea), 'ultimo')
            ->lazyById();

        $cantidad = 0;
        foreach ($organizaciones as $organizacion) {
            $dia = $organizacion->ultimo
                ? CarbonImmutable::parse($organizacion->ultimo, self::ZONA)->addDay()
                : $hoy;
            for ($i = 0; $i < self::MAXIMO_DIAS_POR_CICLO && $dia <= $hoy; $i++) {
                $cantidad += $this->encolar($organizacion->id, $dia->toDateString(), $tarea);
                $dia = $dia->addDay();
            }
        }

        return $cantidad;
    }

    private function encolar(int $organizacionId, string $periodo, string $tarea): int
    {
        return DB::transaction(function () use ($organizacionId, $periodo, $tarea): int {
            $clave = ['organizacion_id' => $organizacionId, 'tarea' => $tarea, 'periodo' => $periodo];
            if (! DB::table('ejecuciones_tareas')->insertOrIgnore($clave + ['programada_en' => now()])) {
                return 0;
            }

            $id = DB::table('ejecuciones_tareas')->where($clave)->value('id');
            Queue::connection('database')->pushOn('automatizaciones', new EjecutarTareaDiaria($id));

            return 1;
        }, 3);
    }

    public function ejecutar(string $tarea, int $organizacionId, string $periodo): string
    {
        if ($tarea === self::AVISOS) {
            return app(AvisosSociosService::class)->programar($organizacionId);
        }

        if ($tarea === self::MEMBRESIAS) {
            return app(MembresiaService::class)->revisarVigencias($organizacionId);
        }

        if ($tarea === self::VENCIMIENTOS) {
            return app(SuscripcionService::class)->revisarVencimientoSaas($organizacionId);
        }

        if ($tarea !== self::TAREA) {
            throw new LogicException('Tarea diaria desconocida.');
        }

        $sedes = DB::table('sedes')->where('organizacion_id', $organizacionId)->count();

        return "Comprobación del periodo {$periodo}. Sedes al ejecutar: {$sedes}";
    }
}
