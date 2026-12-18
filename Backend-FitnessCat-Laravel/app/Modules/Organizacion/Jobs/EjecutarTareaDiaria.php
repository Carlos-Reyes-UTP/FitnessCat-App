<?php

namespace App\Modules\Organizacion\Jobs;

use App\Modules\Organizacion\Services\TareasDiariasService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class EjecutarTareaDiaria implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 45;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $ejecucionId) {}

    public function handle(TareasDiariasService $tareas): void
    {
        $error = DB::transaction(function () use ($tareas): ?Throwable {
            $consulta = DB::table('ejecuciones_tareas')->where('id', $this->ejecucionId);
            $fila = $consulta->lockForUpdate()->first();
            if (! $fila || $fila->estado === 'completada') {
                return null;
            }

            $intento = ['intentos' => $fila->intentos + 1, 'inicio_en' => now()];
            try {
                // El punto de restauración permite registrar el fallo aun si PostgreSQL aborta la tarea.
                $resultado = DB::transaction(fn (): string => $tareas->ejecutar(
                    $fila->tarea, $fila->organizacion_id, $fila->periodo
                ));
            } catch (Throwable $fallo) {
                $consulta->update($intento + [
                    'estado' => 'reintentando',
                    'ultimo_error' => class_basename($fallo),
                    'fin_en' => now(),
                ]);

                return $fallo;
            }

            $consulta->update($intento + [
                'estado' => 'completada',
                'resultado' => $resultado,
                'fin_en' => now(),
            ]);

            return null;
        });

        if ($error) {
            throw $error;
        }
    }

    public function failed(?Throwable $exception): void
    {
        DB::table('ejecuciones_tareas')->where('id', $this->ejecucionId)
            ->where('estado', '!=', 'completada')
            ->update([
                'estado' => 'fallida',
                'ultimo_error' => $exception ? class_basename($exception) : 'Fallo del trabajador',
                'fin_en' => now(),
            ]);
    }
}
