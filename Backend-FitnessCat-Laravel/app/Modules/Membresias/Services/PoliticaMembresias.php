<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\Membresia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PoliticaMembresias
{
    public const CAMPOS = ['tolerancia_dias', 'matricula_tras_dias', 'matricula_centimos', 'abono_minimo_porcentaje', 'plazo_saldo_dias'];

    public static function consultar(int $organizacionId): object
    {
        return DB::table('organizaciones')->where('id', $organizacionId)->firstOrFail(self::CAMPOS);
    }

    public static function renovacion(object $reglas, ?Membresia $ultima, string $hoy, bool $prueba, int $duracion, string $unidad): string
    {
        $fin = $ultima?->fin_exclusivo?->toDateString();
        if (! $fin || $fin >= $hoy || $prueba || $ultima->es_prueba || ! $reglas->tolerancia_dias) {
            return max($hoy, $fin);
        }

        $desde = Carbon::parse($fin, 'America/Lima');
        if ($desde->copy()->addDays($reglas->tolerancia_dias)->toDateString() < $hoy) {
            return $hoy;
        }
        // Una tarifa corta nunca debe nacer vencida por retroactividad.
        $hasta = $unidad === 'mes' ? $desde->addMonthsNoOverflow($duracion) : $desde->addDays($duracion);

        return $hasta->toDateString() > $hoy ? $fin : $hoy;
    }

    /** @return array{matricula_centimos:int,abono_minimo_centimos:int,bloqueo_saldo_desde:?string} */
    public static function condiciones(object $reglas, ?string $finAnterior, string $inicio, string $hoy, int $neto, bool $prueba): array
    {
        $matricula = 0;
        if (! $prueba && $finAnterior && $reglas->matricula_tras_dias) {
            $umbral = Carbon::parse($finAnterior, 'America/Lima')->addDays($reglas->matricula_tras_dias)->toDateString();
            if ($inicio >= $umbral) {
                $matricula = $reglas->matricula_centimos;
            }
        }
        $total = $neto + $matricula;
        if ($total > intdiv(PHP_INT_MAX - 99, 100)) {
            throw ValidationException::withMessages(['precio_centimos' => 'El importe supera el máximo admitido.']);
        }

        return [
            'matricula_centimos' => $matricula,
            'abono_minimo_centimos' => $total > 0 ? max(1, intdiv($total * $reglas->abono_minimo_porcentaje + 99, 100)) : 0,
            'bloqueo_saldo_desde' => $total > 0 && $reglas->plazo_saldo_dias
                ? Carbon::parse(max($inicio, $hoy), 'America/Lima')->addDays($reglas->plazo_saldo_dias)->toDateString() : null,
        ];
    }
}
