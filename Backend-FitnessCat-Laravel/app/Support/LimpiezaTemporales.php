<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LimpiezaTemporales
{
    private const LOTE = 250;

    private const ZONA = 'America/Lima';

    public function pendiente(): bool
    {
        return ! DB::table('limpiezas_temporales')
            ->where('periodo', CarbonImmutable::now(self::ZONA)->toDateString())
            ->where('simulacion', ! config('fitnesscat.limpieza.aplicar'))->exists();
    }

    /** @return array<string,int>|null */
    public function programada(): ?array
    {
        $aplicar = config('fitnesscat.limpieza.aplicar');
        $inicio = CarbonImmutable::now();
        $clave = ['periodo' => $inicio->timezone(self::ZONA)->toDateString(), 'simulacion' => ! $aplicar];

        return DB::transaction(function () use ($inicio, $clave, $aplicar): ?array {
            if (! DB::table('limpiezas_temporales')->insertOrIgnore($clave + ['inicio_en' => $inicio])) {
                return null;
            }

            $totales = $this->revisar($aplicar);
            DB::table('limpiezas_temporales')->where($clave)->update([
                'fin_en' => now(), 'totales' => json_encode($totales, JSON_THROW_ON_ERROR),
            ]);

            return $totales;
        }, 3);
    }

    /** @return array<string,int> */
    public function revisar(bool $aplicar = false): array
    {
        $ahora = CarbonImmutable::now();
        $limites = [];
        foreach (['solicitudes', 'invitaciones', 'registros', 'tokens'] as $grupo) {
            $dias = config("fitnesscat.limpieza.{$grupo}_dias");
            if (! is_int($dias) || $dias < 1) {
                throw new InvalidArgumentException("La retención de {$grupo} debe ser de al menos un día.");
            }
            $limites[$grupo] = $ahora->subDays($dias);
        }

        $consultas = [
            'invitaciones_personal' => DB::table('invitaciones_personal')
                ->whereNull('respuesta')->whereNull('cancelada_en')->where('vence_en', '<=', $limites['invitaciones']),
            'registros_propietarios' => DB::table('registros_propietarios')->where('vence_en', '<=', $limites['registros']),
            'password_reset_tokens' => DB::table('password_reset_tokens')
                ->where('created_at', '<=', $limites['tokens']->subMinutes(config('auth.passwords.users.expire'))),
            'personal_access_tokens' => DB::table('personal_access_tokens')->where(function (Builder $q) use ($limites): void {
                $q->where('expires_at', '<=', $limites['tokens']);
                if ($minutos = config('sanctum.expiration')) {
                    $q->orWhere('created_at', '<=', $limites['tokens']->subMinutes($minutos));
                }
            }),
            'solicitudes_idempotentes' => $this->solicitudesRespaldadas($limites['solicitudes']),
        ];

        $totales = [];
        foreach ($consultas as $tabla => $consulta) {
            $clave = match ($tabla) {
                'registros_propietarios' => 'correo',
                'password_reset_tokens' => 'email',
                default => 'id',
            };
            $totales[$tabla] = $aplicar ? $this->eliminar($consulta, $clave) : $consulta->count();
        }

        return $totales;
    }

    private function solicitudesRespaldadas(CarbonImmutable $limite): Builder
    {
        return DB::table('solicitudes_idempotentes')->whereNotNull('resultado_id')
            ->where('creado_en', '<=', $limite)
            ->where(function (Builder $tipos): void {
                foreach (Idempotencia::RESULTADOS as $operacion => $tabla) {
                    $tipos->orWhere(function (Builder $tipo) use ($operacion, $tabla): void {
                        $tipo->where('operacion', $operacion)->whereExists(function (Builder $resultado) use ($tabla): void {
                            $resultado->selectRaw('1')->from($tabla.' as original')
                                ->whereColumn('original.id', 'solicitudes_idempotentes.resultado_id')
                                ->whereColumn('original.organizacion_id', 'solicitudes_idempotentes.organizacion_id')
                                ->whereColumn('original.clave_solicitud', 'solicitudes_idempotentes.clave');
                        });
                    });
                }
            });
    }

    private function eliminar(Builder $consulta, string $clave): int
    {
        $total = 0;
        do {
            $cantidad = DB::transaction(function () use ($consulta, $clave): int {
                $ids = (clone $consulta)->orderBy($clave)->limit(self::LOTE)->lock('for update skip locked')->pluck($clave);
                if ($ids->isEmpty()) {
                    return 0;
                }

                return (clone $consulta)->whereIn($clave, $ids)->delete();
            }, 3);
            $total += $cantidad;
        } while ($cantidad === self::LOTE);

        return $total;
    }
}
