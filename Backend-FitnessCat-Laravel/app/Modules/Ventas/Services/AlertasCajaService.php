<?php

namespace App\Modules\Ventas\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AlertasCajaService
{
    public function revisar(): int
    {
        $ahora = now();
        $limiteApertura = $ahora->copy()->subHours(config('fitnesscat.turno_alerta_horas'));
        $limiteActividad = $ahora->copy()->subMinutes(config('fitnesscat.turno_inactividad_minutos'));
        $cantidad = 0;
        $ultimoId = 0;

        do {
            $ids = $this->pendientes($limiteApertura, $limiteActividad)->where('id', '>', $ultimoId)
                ->orderBy('id')->limit(250)->pluck('id');
            if ($ids->isEmpty()) {
                break;
            }
            $ultimoId = $ids->last();
            $cantidad += DB::transaction(function () use ($ids, $ahora, $limiteApertura, $limiteActividad): int {
                // Las operaciones de caja bloquean la misma fila. Omitir las ocupadas y releer la bitácora tras el bloqueo.
                $libres = DB::table('turnos_caja')->whereIn('id', $ids)->whereNull('cerrado_en')
                    ->whereNull('alertado_en')->orderBy('id')->lock('for update skip locked')->pluck('id');

                return $this->pendientes($limiteApertura, $limiteActividad)->whereIn('id', $libres)
                    ->update(['alertado_en' => $ahora]);
            }, 3);
        } while ($ids->count() === 250);

        return $cantidad;
    }

    private function pendientes(Carbon $limiteApertura, Carbon $limiteActividad): Builder
    {
        return DB::table('turnos_caja')
            ->whereNull('cerrado_en')->whereNull('alertado_en')
            ->where('abierto_en', '<=', $limiteApertura)->where('abierto_en', '<=', $limiteActividad)
            ->whereNotExists(function (Builder $actividad) use ($limiteActividad): void {
                $actividad->selectRaw('1')->from('bitacora_auditoria')
                    ->whereColumn('turno_caja_id', 'turnos_caja.id')
                    ->whereColumn('organizacion_id', 'turnos_caja.organizacion_id')
                    ->where('registrado_en', '>', $limiteActividad);
            });
    }
}
