<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Support\Idempotencia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MembresiaService
{
    public const RELACIONES = ['socio', 'plan', 'sede', 'sedesPermitidas', 'pausas'];

    public function __construct(private readonly Idempotencia $solicitudes) {}

    public function revisarVigencias(int $organizacionId): string
    {
        return DB::transaction(function () use ($organizacionId): string {
            $hoy = now('America/Lima')->toDateString();
            $totales = ['vigente' => 0, 'pausada' => 0, 'programada' => 0, 'vencida' => 0, 'cancelada' => 0];
            $reanudadas = 0;
            $pendientes = Membresia::where('organizacion_id', $organizacionId)
                ->where(fn (Builder $q) => $q->whereNull('estado_vigencia')->orWhere('proximo_cambio', '<=', $hoy))
                ->with('pausas')->lockForUpdate()->lazyById(250);

            foreach ($pendientes as $membresia) {
                $vigencia = $membresia->vigenciaEn($hoy);
                $estado = $vigencia['estado_vigencia'];
                if ($membresia->estado_vigencia === 'pausada' && $estado === 'vigente') {
                    $reanudadas++;
                }
                $totales[$estado]++;
                $membresia->forceFill($vigencia)->save();
            }

            return sprintf('%s · Revisadas %d · Vigentes %d (reanudadas %d) · Pausadas %d · Programadas %d · Vencidas %d · Canceladas %d',
                $hoy, array_sum($totales), $totales['vigente'], $reanudadas, $totales['pausada'],
                $totales['programada'], $totales['vencida'], $totales['cancelada']);
        });
    }

    /** @return array{Membresia,bool} */
    public function registrar(Personal $actor, array $datos): array
    {
        $org = $actor->organizacion_id;
        $sede = (int) $datos['sede_id'];
        $datos['sede_ids'] = array_unique(array_map('intval', $datos['sede_ids'] ?? [$sede]));
        sort($datos['sede_ids']);
        foreach ([$sede, ...$datos['sede_ids']] as $id) {
            abort_unless($actor->tienePermiso('membresias.renovar', $id), 403);
        }
        if (isset($datos['precio_centimos'])) {
            abort_unless($actor->tienePermiso('precios.cambiar', $sede), 403);
        }
        $datos['periodos'] = (int) ($datos['periodos'] ?? 1);
        $datos = array_filter($datos, fn ($valor) => $valor !== null);
        [$id,$nueva] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'membresia.alta', $datos, function ($clave) use ($org, $actor, $datos, $sede) {
            // El bloqueo del socio serializa renovaciones incluso si aún no tiene membresías.
            $socio = Socio::where('organizacion_id', $org)->lockForUpdate()->findOrFail($datos['socio_id']);
            $plan = Plan::where('organizacion_id', $org)->sharedLock()->findOrFail($datos['plan_id']);
            if ($socio->desactivado_en || $plan->retirado_en) {
                throw ValidationException::withMessages(['plan_id' => 'El socio está desactivado o la tarifa fue retirada.']);
            }
            if (Membresia::where('organizacion_id', $org)->where('clave_solicitud', $clave)->exists()) {
                throw ValidationException::withMessages(['clave_solicitud' => 'La clave ya se utilizó en una membresía anterior.']);
            }
            $vigentes = Membresia::where('organizacion_id', $org)->where('socio_id', $socio->id)->whereNull('cancelado_en');
            $hoy = now('America/Lima')->toDateString();
            $inicio = $datos['fecha_inicio'] ?? max($hoy, (clone $vigentes)->max('fin_exclusivo'));
            $fin = Carbon::parse($inicio, 'America/Lima');
            $duracion = $plan->duracion * $datos['periodos'];
            $fin = ($plan->unidad === 'mes' ? $fin->addMonthsNoOverflow($duracion) : $fin->addDays($duracion))->toDateString();
            if ($vigentes->where('fecha_inicio', '<', $fin)->where('fin_exclusivo', '>', $inicio)->exists()) {
                throw ValidationException::withMessages(['fecha_inicio' => 'La membresía se cruza con otra. Deja la fecha vacía para acumular días.']);
            }
            $m = new Membresia([
                'organizacion_id' => $org, 'socio_id' => $socio->id, 'plan_id' => $plan->id, 'sede_id' => $sede, 'personal_id' => $actor->id,
                'fecha_inicio' => $inicio, 'fin_exclusivo' => $fin, 'clave_solicitud' => $clave, 'registrado_en' => now(),
                'precio_centimos' => $datos['precio_centimos'] ?? $plan->precio_centimos * $datos['periodos'],
                'sesiones' => $plan->sesiones === null ? null : $plan->sesiones * $datos['periodos'],
                'hora_inicio' => $plan->hora_inicio, 'hora_fin' => $plan->hora_fin,
            ]);
            $m->setRelation('pausas', collect());
            $m->forceFill($m->vigenciaEn($hoy))->save();
            $m->sedesPermitidas()->attach($datos['sede_ids'], ['organizacion_id' => $org]);

            return $m->id;
        });

        return [Membresia::with(self::RELACIONES)->where('organizacion_id', $org)->findOrFail($id), $nueva];
    }

    private function bloquear(Personal $actor, int $id): Membresia
    {
        $org = $actor->organizacion_id;
        $consulta = Membresia::where('organizacion_id', $org);
        $m = (clone $consulta)->findOrFail($id);
        abort_unless($actor->tienePermiso('membresias.renovar', $m->sede_id), 403);
        Socio::where('organizacion_id', $org)->lockForUpdate()->findOrFail($m->socio_id);
        $m = $consulta->lockForUpdate()->findOrFail($id);
        if ($m->cancelado_en) {
            throw ValidationException::withMessages(['membresia' => 'La membresía ya fue cancelada.']);
        }

        return $m;
    }

    public function cancelar(Personal $actor, int $id): Membresia
    {
        return DB::transaction(function () use ($actor, $id) {
            $m = $this->bloquear($actor, $id);
            $m->cancelado_en = now();
            $m->forceFill($m->vigenciaEn(now('America/Lima')->toDateString()))->save();

            return $m->load(self::RELACIONES);
        }, 3);
    }

    public function pausar(Personal $actor, int $id, array $datos): Membresia
    {
        return DB::transaction(function () use ($actor, $id, $datos) {
            $m = $this->bloquear($actor, $id);
            $hoy = now('America/Lima')->startOfDay();
            $dia = $hoy->toDateString();
            $dias = (int) $datos['dias'];
            if ($m->fecha_inicio->toDateString() > $dia || $m->fin_exclusivo->toDateString() <= $dia || $m->pausada($dia)) {
                throw ValidationException::withMessages(['dias' => 'Solo puedes pausar una membresía vigente sin pausa activa.']);
            }
            $usados = $m->pausas->sum(fn ($p) => Carbon::parse($p->fecha_inicio)->diffInDays(Carbon::parse($p->fin_exclusivo)));
            if ($usados + $dias > config('fitnesscat.max_dias_pausa')) {
                throw ValidationException::withMessages(['dias' => 'La pausa supera el límite acumulado de días de esta membresía.']);
            }
            $fin = $m->fin_exclusivo->copy()->addDays($dias)->toDateString();
            if (Membresia::where('organizacion_id', $actor->organizacion_id)->where('socio_id', $m->socio_id)
                ->whereNull('cancelado_en')->where('fecha_inicio', '>=', $m->fin_exclusivo->toDateString())->where('fecha_inicio', '<', $fin)->exists()) {
                throw ValidationException::withMessages(['dias' => 'La extensión se cruzaría con una renovación programada.']);
            }
            $m->pausas()->create(['organizacion_id' => $actor->organizacion_id, 'personal_id' => $actor->id, 'socio_id' => $m->socio_id,
                'fecha_inicio' => $dia, 'fin_exclusivo' => $hoy->addDays($dias)->toDateString(), 'motivo' => $datos['motivo'], 'registrado_en' => now()]);
            $m->fin_exclusivo = $fin;
            $m->load('pausas');
            $m->forceFill($m->vigenciaEn($dia))->save();

            return $m->load(self::RELACIONES);
        }, 3);
    }
}
