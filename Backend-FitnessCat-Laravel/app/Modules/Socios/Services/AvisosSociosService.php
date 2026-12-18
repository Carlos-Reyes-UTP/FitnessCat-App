<?php

namespace App\Modules\Socios\Services;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Socios\Jobs\EnviarAvisoSocio;
use App\Modules\Socios\Mail\AvisoSocio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class AvisosSociosService
{
    private const ZONA = 'America/Lima';

    /** @return Builder<Membresia> */
    private function candidatas(int $organizacionId, string $hoy): Builder
    {
        return Membresia::where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)
            ->whereHas('socio', fn ($q) => $q->whereNull('desactivado_en'))
            ->with(['organizacion', 'pausas', 'socio.membresias' => fn ($q) => $q
                ->where('organizacion_id', $organizacionId)->whereNull('cancelado_en')->where('fecha_inicio', '>', $hoy)])
            ->withMax('entradas as ultima_visita', 'ocurrido_en');
    }

    /** @return array{tipo:string,referencia:string}|null */
    private function evento(Membresia $membresia, CarbonImmutable $hoy): ?array
    {
        if (! $membresia->socio || $membresia->socio->desactivado_en || $membresia->pausada($hoy->toDateString())) {
            return null;
        }

        $fin = $membresia->fin_exclusivo->toDateString();
        if ($fin <= $hoy->addDays(config('fitnesscat.socios_vencimiento_dias'))->toDateString()) {
            if ($membresia->socio->membresias->contains(fn ($otra) => $otra->fecha_inicio->toDateString() <= $fin)) {
                return null;
            }

            return ['tipo' => 'vencimiento', 'referencia' => $fin];
        }

        $desde = $membresia->fecha_inicio->toDateString();
        if ($membresia->ultima_visita) {
            $desde = max($desde, CarbonImmutable::parse($membresia->ultima_visita, 'UTC')->timezone(self::ZONA)->toDateString());
        }
        foreach ($membresia->pausas as $pausa) {
            if ($pausa->fin_exclusivo <= $hoy->toDateString()) {
                $desde = max($desde, $pausa->fin_exclusivo);
            }
        }

        return $desde <= $hoy->subDays(config('fitnesscat.socios_inactividad_dias'))->toDateString()
            ? ['tipo' => 'inactividad', 'referencia' => $desde] : null;
    }

    public function programar(int $organizacionId): string
    {
        $hoy = CarbonImmutable::now(self::ZONA)->startOfDay();
        $totales = ['vencimiento' => 0, 'inactividad' => 0];
        $sinCorreo = 0;
        foreach ($this->candidatas($organizacionId, $hoy->toDateString())->lazyById(250) as $membresia) {
            $evento = $this->evento($membresia, $hoy);
            if (! $evento) {
                continue;
            }
            if (! filter_var($membresia->socio->correo, FILTER_VALIDATE_EMAIL)) {
                $sinCorreo++;

                continue;
            }

            $clave = $evento + [
                'organizacion_id' => $organizacionId,
                'socio_id' => $membresia->socio_id,
                'membresia_id' => $membresia->id,
                'simulacion' => ! config('fitnesscat.avisos_socios_enviar'),
            ];
            $totales[$evento['tipo']] += DB::transaction(function () use ($clave): int {
                $creado = DB::table('avisos_socios')->insertOrIgnore($clave + ['creado_en' => now(), 'actualizado_en' => now()]);
                $consulta = DB::table('avisos_socios')->where($clave);
                if (! $creado && ! (clone $consulta)->where('estado', 'omitido')->update(['estado' => 'pendiente', 'actualizado_en' => now()])) {
                    return 0;
                }

                Queue::connection('database')->pushOn('automatizaciones', new EnviarAvisoSocio($consulta->value('id')));

                return 1;
            });
        }

        return sprintf('%s · %s · En cola por vencimiento %d · Por inactividad %d · Sin correo válido %d',
            $hoy->toDateString(), config('fitnesscat.avisos_socios_enviar') ? 'Correo' : 'Simulación',
            $totales['vencimiento'], $totales['inactividad'], $sinCorreo);
    }

    /** @return array{correo:string,mensaje:AvisoSocio,simulacion:bool}|null */
    public function reservar(int $id): ?array
    {
        return DB::transaction(function () use ($id): ?array {
            $consulta = DB::table('avisos_socios')->where('id', $id);
            $aviso = $consulta->lockForUpdate()->first();
            if (! $aviso || ! in_array($aviso->estado, ['pendiente', 'reintentando', 'fallido'], true)) {
                return null;
            }

            $hoy = CarbonImmutable::now(self::ZONA)->startOfDay();
            $membresia = $this->candidatas($aviso->organizacion_id, $hoy->toDateString())
                ->where('socio_id', $aviso->socio_id)->find($aviso->membresia_id);
            $evento = $membresia ? $this->evento($membresia, $hoy) : null;
            $correo = $membresia?->socio?->correo;
            if (! $evento || $evento['tipo'] !== $aviso->tipo || $evento['referencia'] !== $aviso->referencia
                || ! filter_var($correo, FILTER_VALIDATE_EMAIL) || (! $aviso->simulacion && ! config('fitnesscat.avisos_socios_enviar'))) {
                $consulta->update(['estado' => 'omitido', 'actualizado_en' => now()]);

                return null;
            }

            $consulta->update(['estado' => 'enviando', 'intentos' => $aviso->intentos + 1, 'actualizado_en' => now()]);

            return [
                'correo' => $correo,
                'simulacion' => $aviso->simulacion,
                'mensaje' => new AvisoSocio($membresia->organizacion->nombre, $membresia->socio->nombre_completo,
                    $aviso->tipo, $membresia->fin_exclusivo->copy()->subDay()->format('d/m/Y')),
            ];
        });
    }
}
