<?php

namespace App\Modules\Personal\Services;

use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Services\BitacoraService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AsistenciaService
{
    private const ZONA = 'America/Lima';

    public function asignar(Personal $actor, array $datos): array
    {
        $sede = (int) $datos['sede_id'];
        $org = $actor->organizacion_id;
        abort_unless($actor->cubrePermiso('personal.gestionar', $sede), 403);

        return DB::transaction(function () use ($actor, $sede, $org, $datos) {
            $empleado = Personal::where('organizacion_id', $org)->whereNull('desactivado_en')->lockForUpdate()->findOrFail($datos['personal_id']);
            abort_unless($empleado->tieneAccesoASede($sede), 403);
            $desde = CarbonImmutable::parse($datos['desde'], self::ZONA);
            $hasta = CarbonImmutable::parse($datos['hasta'], self::ZONA);
            if ($desde->diffInDays($hasta) > 30 || $desde->lt(CarbonImmutable::today(self::ZONA))) {
                throw ValidationException::withMessages(['desde' => 'Programa desde hoy y hasta 31 días por vez.']);
            }
            $ids = [];
            for ($dia = $desde; $dia->lte($hasta); $dia = $dia->addDay()) {
                if (! in_array($dia->dayOfWeekIso, $datos['dias'] ?? range(1, 7))) {
                    continue;
                }
                $inicio = $dia->setTimeFromTimeString($datos['inicio']);
                $fin = $dia->setTimeFromTimeString($datos['fin']);
                if ($fin->lt($inicio)) {
                    $fin = $fin->addDay();
                }
                if (DB::table('jornadas_personal')->where('organizacion_id', $org)->where('personal_id', $empleado->id)
                    ->where(fn ($q) => $q->where('fecha', $dia->toDateString())->orWhere(fn ($r) => $r->where('inicio', '<', $fin->utc())->where('fin', '>', $inicio->utc())))->exists()) {
                    throw ValidationException::withMessages(['desde' => 'Hay una jornada asignada o superpuesta el '.$dia->format('d/m/Y').'.']);
                }
                $ids[] = DB::table('jornadas_personal')->insertGetId(['organizacion_id' => $org, 'sede_id' => $sede, 'personal_id' => $empleado->id,
                    'fecha' => $dia->toDateString(), 'inicio' => $inicio->utc(), 'fin' => $fin->utc()]);
            }
            if (! $ids) {
                throw ValidationException::withMessages(['dias' => 'Selecciona días incluidos en el intervalo.']);
            }
            BitacoraService::evento($actor, $sede, 'personal.horario', 'jornadas_personal', $ids[0], ['jornadas' => $ids, 'trabajador' => $empleado->id]);

            return ['id' => $ids[0], 'jornadas' => $ids];
        }, 3);
    }

    public function cancelar(Personal $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $fila = DB::table('jornadas_personal')->where('organizacion_id', $actor->organizacion_id)->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->cubrePermiso('personal.gestionar', $fila->sede_id), 403);
            if ($fila->entrada || $fila->inicio <= CarbonImmutable::now('UTC')->toDateTimeString()) {
                throw ValidationException::withMessages(['inicio' => 'Solo se puede cancelar una jornada futura sin marcaciones.']);
            }
            DB::table('jornadas_personal')->where('id', $id)->delete();
            BitacoraService::evento($actor, $fila->sede_id, 'personal.cancelacion', 'jornadas_personal', $id,
                ['trabajador' => $fila->personal_id, 'inicio' => $fila->inicio, 'fin' => $fila->fin]);
        });
    }

    public function autorizada(Personal $actor, int $sede, string $token): bool
    {
        if ($token === '') {
            return false;
        }
        $query = DB::table('terminales_asistencia')->where('organizacion_id', $actor->organizacion_id)->where('sede_id', $sede);
        if (DB::transactionLevel()) {
            $query->sharedLock();
        }
        $huella = $query->value('huella');

        return $huella && hash_equals($huella, hash('sha256', $token));
    }

    public function marcar(Personal $actor, int $sede, string $tipo, string $token): object
    {
        return DB::transaction(function () use ($actor, $sede, $tipo, $token) {
            $empleado = Personal::where('organizacion_id', $actor->organizacion_id)->whereNull('desactivado_en')->lockForUpdate()->findOrFail($actor->id);
            abort_unless($empleado->tieneAccesoASede($sede) && $this->autorizada($actor, $sede, $token), 403, 'Terminal no autorizada en esta sede.');
            $ahora = CarbonImmutable::now('UTC');
            $base = DB::table('jornadas_personal')->where('organizacion_id', $actor->organizacion_id)->where('personal_id', $actor->id);
            $abierta = (clone $base)->whereNotNull('entrada')->whereNull('salida')->lockForUpdate()->first();
            if ($tipo === 'entrada') {
                if ($abierta) {
                    throw ValidationException::withMessages(['tipo' => 'Ya tienes una entrada abierta. Registra tu salida o solicita revisión.']);
                }
                $fila = $base->where('sede_id', $sede)->whereNull('entrada')->whereNull('justificacion')
                    ->where('inicio', '<=', $ahora->addHour())->where('fin', '>', $ahora)->orderBy('inicio')->lockForUpdate()->first();
                if (! $fila) {
                    throw ValidationException::withMessages(['tipo' => 'No hay jornada disponible. Puedes entrar desde una hora antes del inicio.']);
                }
            } else {
                $fila = $abierta;
                if (! $fila || $fila->sede_id !== $sede || $ahora->gt(CarbonImmutable::parse($fila->fin, 'UTC')->addHours(6))) {
                    throw ValidationException::withMessages(['tipo' => 'No hay jornada abierta en esta sede dentro del plazo de salida. Solicita revisión.']);
                }
            }
            DB::table('jornadas_personal')->where('id', $fila->id)->update([$tipo => $ahora]);
            BitacoraService::evento($actor, $sede, 'personal.'.$tipo, 'jornadas_personal', $fila->id);

            return $this->resumen(DB::table('jornadas_personal')->find($fila->id));
        }, 3);
    }

    public function revisar(Personal $actor, int $id, string $motivo, ?string $salida): object
    {
        return DB::transaction(function () use ($actor, $id, $motivo, $salida) {
            $query = DB::table('jornadas_personal')->where('organizacion_id', $actor->organizacion_id)->where('id', $id);
            $fila = $query->lockForUpdate()->firstOrFail();
            abort_unless($actor->cubrePermiso('personal.gestionar', $fila->sede_id), 403);
            $ahora = CarbonImmutable::now('UTC');
            if ($fila->fin > $ahora->toDateTimeString() || $fila->salida || $fila->justificacion) {
                throw ValidationException::withMessages(['motivo' => 'Solo se revisan jornadas finalizadas y pendientes.']);
            }
            if ($fila->entrada) {
                $hora = $salida ? CarbonImmutable::parse($salida, self::ZONA)->utc() : null;
                if (! $hora || $hora->gt($ahora) || $hora->lt(CarbonImmutable::parse($fila->entrada, 'UTC')) || $hora->gt(CarbonImmutable::parse($fila->fin, 'UTC')->addHours(6))) {
                    throw ValidationException::withMessages(['salida' => 'Indica una salida real entre la entrada y las seis horas posteriores al turno.']);
                }
                $cambios = ['salida' => $hora->toDateTimeString(), 'revision' => $motivo];
            } else {
                $cambios = ['justificacion' => $motivo];
            }
            (clone $query)->update($cambios);
            BitacoraService::evento($actor, $fila->sede_id, 'personal.revision', 'jornadas_personal', $id, $cambios + ['trabajador' => $fila->personal_id]);

            return $this->resumen($query->first());
        });
    }

    public function resumen(object $fila): object
    {
        $hoy = CarbonImmutable::now('UTC');
        $inicio = CarbonImmutable::parse($fila->inicio, 'UTC');
        $fin = CarbonImmutable::parse($fila->fin, 'UTC');
        $entrada = $fila->entrada ? CarbonImmutable::parse($fila->entrada, 'UTC') : null;
        $salida = $fila->salida ? CarbonImmutable::parse($fila->salida, 'UTC') : null;
        $fila->tardanza_minutos = $entrada ? max(0, (int) $inicio->diffInMinutes($entrada)) : 0;
        $fila->anticipada_minutos = $salida ? max(0, (int) $salida->diffInMinutes($fin)) : 0;
        $fila->trabajados_minutos = $salida ? (int) $entrada->diffInMinutes($salida) : 0;
        $fila->estado = match (true) {
            $fila->justificacion !== null => 'justificada',
            $entrada && ! $salida => $hoy->gte($fin) ? 'sin salida' : 'trabajando',
            $salida !== null => $fila->tardanza_minutos ? 'tardanza' : 'puntual',
            $hoy->gte($fin) => 'ausente',
            default => 'programada',
        };
        foreach (compact('inicio', 'fin', 'entrada', 'salida') as $campo => $hora) {
            $fila->$campo = $hora?->setTimezone(self::ZONA)->format('Y-m-d H:i:s');
        }

        return $fila;
    }
}
