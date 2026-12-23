<?php

namespace App\Modules\Personal\Services;

use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Services\BitacoraService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AsistenciaService
{
    private const ZONA = 'America/Lima';

    public function listarPlantillas(int $org, int $sede): Collection
    {
        return DB::table('plantillas_horario')
            ->where('organizacion_id', $org)
            ->where('sede_id', $sede)
            ->orderBy('nombre')
            ->get(['id', 'sede_id', 'nombre', 'inicio', 'fin', 'dias'])
            ->map(static fn (object $f): object => (object) [
                'id' => (int) $f->id,
                'sede_id' => (int) $f->sede_id,
                'nombre' => (string) $f->nombre,
                'inicio' => substr((string) $f->inicio, 0, 5),
                'fin' => substr((string) $f->fin, 0, 5),
                'dias' => array_values(array_map('intval', json_decode((string) $f->dias, true) ?: [])),
            ]);
    }

    public function guardarPlantilla(Personal $actor, array $datos, ?int $id = null): object
    {
        $org = $actor->organizacion_id;
        $nombre = trim((string) $datos['nombre']);
        $dias = collect($datos['dias'] ?? [])
            ->map(static fn ($d): int => (int) $d)
            ->filter(static fn (int $d): bool => $d >= 1 && $d <= 7)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($nombre === '') {
            throw ValidationException::withMessages(['nombre' => 'Ingresa un nombre para el horario.']);
        }
        if ($dias === []) {
            throw ValidationException::withMessages(['dias' => 'Selecciona al menos un día de la semana.']);
        }

        return DB::transaction(function () use ($actor, $org, $datos, $id, $nombre, $dias): object {
            if ($id !== null) {
                $actual = DB::table('plantillas_horario')
                    ->where('organizacion_id', $org)
                    ->where('id', $id)
                    ->lockForUpdate()
                    ->firstOrFail();
                $sede = (int) $actual->sede_id;
                abort_unless($actor->cubrePermiso('personal.gestionar', $sede), 403);
            } else {
                $sede = (int) $datos['sede_id'];
                abort_unless(
                    $sede > 0
                    && $actor->cubrePermiso('personal.gestionar', $sede)
                    && DB::table('sedes')->where('organizacion_id', $org)->where('id', $sede)->exists(),
                    403
                );
            }

            $duplicado = DB::table('plantillas_horario')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->whereRaw('LOWER(nombre) = ?', [mb_strtolower($nombre)])
                ->when($id !== null, static fn ($q) => $q->where('id', '!=', $id))
                ->exists();

            if ($duplicado) {
                throw ValidationException::withMessages(['nombre' => 'Ya existe un horario con ese nombre en esta sede.']);
            }

            $payload = [
                'nombre' => $nombre,
                'inicio' => (string) $datos['inicio'],
                'fin' => (string) $datos['fin'],
                'dias' => json_encode($dias),
            ];

            if ($id !== null) {
                DB::table('plantillas_horario')
                    ->where('organizacion_id', $org)
                    ->where('id', $id)
                    ->update($payload);
                $plantillaId = $id;
            } else {
                $plantillaId = DB::table('plantillas_horario')->insertGetId($payload + [
                    'organizacion_id' => $org,
                    'sede_id' => $sede,
                ]);
            }

            BitacoraService::evento(
                $actor,
                $sede,
                $id !== null ? 'personal.plantilla.actualizada' : 'personal.plantilla.creada',
                'plantillas_horario',
                $plantillaId,
                ['nombre' => $nombre, 'inicio' => $payload['inicio'], 'fin' => $payload['fin'], 'dias' => $dias]
            );

            return (object) [
                'id' => (int) $plantillaId,
                'sede_id' => $sede,
                'nombre' => $nombre,
                'inicio' => substr($payload['inicio'], 0, 5),
                'fin' => substr($payload['fin'], 0, 5),
                'dias' => $dias,
            ];
        });
    }

    public function eliminarPlantilla(Personal $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $fila = DB::table('plantillas_horario')
                ->where('organizacion_id', $actor->organizacion_id)
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($actor->cubrePermiso('personal.gestionar', (int) $fila->sede_id), 403);

            DB::table('plantillas_horario')
                ->where('organizacion_id', $actor->organizacion_id)
                ->where('id', $id)
                ->delete();

            BitacoraService::evento($actor, (int) $fila->sede_id, 'personal.plantilla.eliminada', 'plantillas_horario', $id, [
                'nombre' => $fila->nombre,
            ]);
        });
    }

    public function asignar(Personal $actor, array $datos): array
    {
        $sede = (int) $datos['sede_id'];
        $org = $actor->organizacion_id;
        abort_unless($actor->cubrePermiso('personal.gestionar', $sede), 403);

        $personalIds = collect($datos['personal_ids'] ?? [$datos['personal_id'] ?? null])
            ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($personalIds === []) {
            throw ValidationException::withMessages(['personal_ids' => 'Selecciona al menos un trabajador.']);
        }

        $omitirConflictos = (bool) ($datos['omitir_conflictos'] ?? false);

        return DB::transaction(function () use ($actor, $sede, $org, $datos, $personalIds, $omitirConflictos) {
            $empleados = Personal::with(['usuario', 'sedes', 'asignacionesRoles'])
                ->where('organizacion_id', $org)
                ->whereNull('desactivado_en')
                ->whereIn('id', $personalIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($empleados->count() !== count($personalIds)) {
                throw ValidationException::withMessages(['personal_ids' => 'Uno o más trabajadores seleccionados no están disponibles.']);
            }

            foreach ($empleados as $empleado) {
                abort_unless($empleado->tieneAccesoASede($sede), 403);
            }

            $desde = CarbonImmutable::parse($datos['desde'], self::ZONA);
            $hasta = CarbonImmutable::parse($datos['hasta'], self::ZONA);
            if ($desde->diffInDays($hasta) > 30 || $desde->lt(CarbonImmutable::today(self::ZONA))) {
                throw ValidationException::withMessages(['desde' => 'Programa desde hoy y hasta 31 días por vez.']);
            }

            $plantilla = null;
            if (! empty($datos['plantilla_horario_id'])) {
                $plantilla = DB::table('plantillas_horario')
                    ->where('organizacion_id', $org)
                    ->where('sede_id', $sede)
                    ->where('id', (int) $datos['plantilla_horario_id'])
                    ->first();

                if (! $plantilla) {
                    throw ValidationException::withMessages(['plantilla_horario_id' => 'El horario seleccionado no existe en esta sede.']);
                }
            }

            $inicioHora = $plantilla ? substr((string) $plantilla->inicio, 0, 5) : (string) $datos['inicio'];
            $finHora = $plantilla ? substr((string) $plantilla->fin, 0, 5) : (string) $datos['fin'];
            $diasPermitidos = $datos['dias'] ?? ($plantilla ? (json_decode((string) $plantilla->dias, true) ?: range(1, 7)) : range(1, 7));

            $fechas = [];
            for ($dia = $desde; $dia->lte($hasta); $dia = $dia->addDay()) {
                if (in_array($dia->dayOfWeekIso, $diasPermitidos)) {
                    $fechas[] = $dia;
                }
            }

            if ($fechas === []) {
                throw ValidationException::withMessages(['dias' => 'Selecciona días incluidos en el intervalo.']);
            }

            $existentesPorPersonal = DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->whereIn('personal_id', $personalIds)
                ->whereBetween('fecha', [$desde->subDay()->toDateString(), $hasta->addDay()->toDateString()])
                ->get(['personal_id', 'fecha', 'inicio', 'fin'])
                ->groupBy('personal_id')
                ->map(static fn ($filas): array => $filas->map(static fn ($f): array => [
                    'fecha' => (string) $f->fecha,
                    'inicio' => CarbonImmutable::parse($f->inicio, 'UTC'),
                    'fin' => CarbonImmutable::parse($f->fin, 'UTC'),
                ])->all())
                ->all();

            $porInsertar = [];
            $omitidas = 0;

            foreach ($personalIds as $personalId) {
                $existentes = $existentesPorPersonal[$personalId] ?? [];

                foreach ($fechas as $dia) {
                    $inicio = $dia->setTimeFromTimeString($inicioHora);
                    $fin = $dia->setTimeFromTimeString($finHora);
                    if ($fin->lt($inicio)) {
                        $fin = $fin->addDay();
                    }

                    $inicioUtc = $inicio->utc();
                    $finUtc = $fin->utc();
                    $fechaStr = $dia->toDateString();

                    $conflicto = false;
                    foreach ($existentes as $existente) {
                        if ($existente['fecha'] === $fechaStr || ($existente['inicio']->lt($finUtc) && $existente['fin']->gt($inicioUtc))) {
                            $conflicto = true;
                            break;
                        }
                    }

                    if ($conflicto) {
                        if (! $omitirConflictos) {
                            $sufijo = count($personalIds) > 1 ? ' ('.$empleados[$personalId]->usuario->nombre.')' : '';
                            throw ValidationException::withMessages(['desde' => 'Hay una jornada asignada o superpuesta el '.$dia->format('d/m/Y').$sufijo.'.']);
                        }

                        $omitidas++;

                        continue;
                    }

                    $existentes[] = ['fecha' => $fechaStr, 'inicio' => $inicioUtc, 'fin' => $finUtc];
                    $porInsertar[] = [
                        'organizacion_id' => $org,
                        'sede_id' => $sede,
                        'personal_id' => $personalId,
                        'fecha' => $fechaStr,
                        'inicio' => $inicioUtc,
                        'fin' => $finUtc,
                    ];
                }
            }

            if ($porInsertar === []) {
                throw ValidationException::withMessages(['desde' => 'Todos los días seleccionados ya tienen una jornada programada.']);
            }

            $ids = [];
            foreach ($porInsertar as $fila) {
                $ids[] = DB::table('jornadas_personal')->insertGetId($fila);
                DB::table('horarios_fijos_exclusiones')
                    ->where('organizacion_id', $org)
                    ->where('sede_id', $sede)
                    ->where('personal_id', $fila['personal_id'])
                    ->where('fecha', $fila['fecha'])
                    ->delete();
            }

            $asignados = array_values(array_unique(array_column($porInsertar, 'personal_id')));
            BitacoraService::evento($actor, $sede, 'personal.horario', 'jornadas_personal', $ids[0], [
                'jornadas' => $ids,
                'trabajador' => $asignados[0],
                'trabajadores' => $asignados,
                'seleccionados' => $personalIds,
                'creadas' => count($ids),
                'omitidas' => $omitidas,
            ]);

            return [
                'id' => $ids[0],
                'jornadas' => $ids,
                'seleccionados' => count($personalIds),
                'trabajadores' => count($asignados),
                'creadas' => count($ids),
                'omitidas' => $omitidas,
            ];
        }, 3);
    }

    public function cancelar(Personal $actor, int $id, bool $excluirSiFijo = true): void
    {
        DB::transaction(function () use ($actor, $id, $excluirSiFijo) {
            $fila = DB::table('jornadas_personal')->where('organizacion_id', $actor->organizacion_id)->where('id', $id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->cubrePermiso('personal.gestionar', $fila->sede_id), 403);
            if ($fila->entrada || $fila->inicio <= CarbonImmutable::now('UTC')->toDateTimeString()) {
                throw ValidationException::withMessages(['inicio' => 'Solo se puede cancelar una jornada futura sin marcaciones.']);
            }
            if ($excluirSiFijo && $fila->horario_fijo_id !== null) {
                DB::table('horarios_fijos_exclusiones')->insertOrIgnore([
                    'organizacion_id' => $fila->organizacion_id,
                    'sede_id' => $fila->sede_id,
                    'personal_id' => $fila->personal_id,
                    'fecha' => $fila->fecha,
                ]);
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
            if ($tipo === 'entrada') {
                $hoyLima = $ahora->setTimezone(self::ZONA)->toDateString();
                $ayerLima = $ahora->setTimezone(self::ZONA)->subDay()->toDateString();
                $this->materializarFijosParaRango($actor->organizacion_id, $sede, $ayerLima, $hoyLima, $actor->id);
            }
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

    public function listarFijos(int $org, int $sede): Collection
    {
        return DB::table('horarios_fijos_personal')
            ->where('organizacion_id', $org)
            ->where('sede_id', $sede)
            ->get(['id', 'sede_id', 'personal_id', 'inicio', 'fin', 'dias', 'vigente_desde'])
            ->map(static fn (object $f): object => (object) [
                'id' => (int) $f->id,
                'sede_id' => (int) $f->sede_id,
                'personal_id' => (int) $f->personal_id,
                'inicio' => substr((string) $f->inicio, 0, 5),
                'fin' => substr((string) $f->fin, 0, 5),
                'dias' => array_values(array_map('intval', json_decode((string) $f->dias, true) ?: [])),
                'vigente_desde' => (string) $f->vigente_desde,
            ])
            ->keyBy('personal_id');
    }

    public function guardarFijo(Personal $actor, array $datos): array
    {
        $sede = (int) $datos['sede_id'];
        $org = $actor->organizacion_id;
        abort_unless(
            $sede > 0
            && $actor->cubrePermiso('personal.gestionar', $sede)
            && DB::table('sedes')->where('organizacion_id', $org)->where('id', $sede)->exists(),
            403
        );

        $personalIds = collect($datos['personal_ids'] ?? [$datos['personal_id'] ?? null])
            ->filter(static fn ($id): bool => is_numeric($id) && (int) $id > 0)
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($personalIds === []) {
            throw ValidationException::withMessages(['personal_ids' => 'Selecciona al menos un trabajador.']);
        }

        $dias = collect($datos['dias'] ?? [])
            ->map(static fn ($d): int => (int) $d)
            ->filter(static fn (int $d): bool => $d >= 1 && $d <= 7)
            ->unique()
            ->sort()
            ->values()
            ->all();

        if ($dias === []) {
            throw ValidationException::withMessages(['dias' => 'Selecciona al menos un día de la semana.']);
        }

        $plantilla = null;
        if (! empty($datos['plantilla_horario_id'])) {
            $plantilla = DB::table('plantillas_horario')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('id', (int) $datos['plantilla_horario_id'])
                ->first();
            if (! $plantilla) {
                throw ValidationException::withMessages(['plantilla_horario_id' => 'El horario seleccionado no existe en esta sede.']);
            }
        }

        $inicioHora = $plantilla ? substr((string) $plantilla->inicio, 0, 5) : (string) $datos['inicio'];
        $finHora = $plantilla ? substr((string) $plantilla->fin, 0, 5) : (string) $datos['fin'];
        if ($inicioHora === $finHora) {
            throw ValidationException::withMessages(['fin' => 'La hora de salida debe ser distinta a la entrada.']);
        }

        $hoyLima = CarbonImmutable::today(self::ZONA)->toDateString();
        $ahoraUtc = CarbonImmutable::now('UTC')->toDateTimeString();

        return DB::transaction(function () use ($actor, $sede, $org, $personalIds, $dias, $inicioHora, $finHora, $hoyLima, $ahoraUtc): array {
            $empleados = Personal::with(['sedes', 'asignacionesRoles'])
                ->where('organizacion_id', $org)
                ->whereNull('desactivado_en')
                ->whereIn('id', $personalIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($empleados->count() !== count($personalIds)) {
                throw ValidationException::withMessages(['personal_ids' => 'Uno o más trabajadores seleccionados no están disponibles.']);
            }
            foreach ($empleados as $empleado) {
                abort_unless($empleado->tieneAccesoASede($sede), 403);
            }

            $ids = [];
            foreach ($personalIds as $pid) {
                DB::table('horarios_fijos_personal')->upsert([
                    'organizacion_id' => $org,
                    'sede_id' => $sede,
                    'personal_id' => $pid,
                    'inicio' => $inicioHora,
                    'fin' => $finHora,
                    'dias' => json_encode($dias),
                    'vigente_desde' => $hoyLima,
                    'actualizado_en' => $ahoraUtc,
                ], ['organizacion_id', 'sede_id', 'personal_id'], ['inicio', 'fin', 'dias', 'vigente_desde', 'actualizado_en']);

                $reglaId = (int) DB::table('horarios_fijos_personal')
                    ->where('organizacion_id', $org)
                    ->where('sede_id', $sede)
                    ->where('personal_id', $pid)
                    ->value('id');
                $ids[] = $reglaId;

                // Limpia solo jornadas futuras sin marcación generadas por horario fijo EN ESTA SEDE.
                DB::table('jornadas_personal')
                    ->where('organizacion_id', $org)
                    ->where('sede_id', $sede)
                    ->where('personal_id', $pid)
                    ->whereNotNull('horario_fijo_id')
                    ->whereNull('entrada')
                    ->where('inicio', '>', $ahoraUtc)
                    ->delete();

                // Limpia exclusiones futuras estrictamente en esta sede al definir el nuevo patrón fijo.
                DB::table('horarios_fijos_exclusiones')
                    ->where('organizacion_id', $org)
                    ->where('sede_id', $sede)
                    ->where('personal_id', $pid)
                    ->where('fecha', '>=', $hoyLima)
                    ->delete();
            }

            BitacoraService::evento($actor, $sede, 'personal.horario_fijo.guardado', 'horarios_fijos_personal', $ids[0], [
                'trabajadores' => $personalIds,
                'inicio' => $inicioHora,
                'fin' => $finHora,
                'dias' => $dias,
            ]);

            return ['ids' => $ids, 'trabajadores' => count($personalIds)];
        }, 3);
    }

    public function eliminarFijo(Personal $actor, int $sede, int $personalId): void
    {
        abort_unless($sede > 0 && $actor->cubrePermiso('personal.gestionar', $sede), 403);
        $org = $actor->organizacion_id;
        $hoyLima = CarbonImmutable::today(self::ZONA)->toDateString();
        $ahoraUtc = CarbonImmutable::now('UTC')->toDateTimeString();

        DB::transaction(function () use ($actor, $org, $sede, $personalId, $hoyLima, $ahoraUtc): void {
            $regla = DB::table('horarios_fijos_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->lockForUpdate()
                ->first();

            if (! $regla) {
                return;
            }

            DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->where('horario_fijo_id', $regla->id)
                ->whereNull('entrada')
                ->where('inicio', '>', $ahoraUtc)
                ->delete();

            DB::table('horarios_fijos_exclusiones')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->where('fecha', '>=', $hoyLima)
                ->delete();

            DB::table('horarios_fijos_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('id', $regla->id)
                ->delete();

            BitacoraService::evento($actor, $sede, 'personal.horario_fijo.eliminado', 'horarios_fijos_personal', (int) $regla->id, [
                'trabajador' => $personalId,
            ]);
        }, 3);
    }

    public function excluirDiaFijo(Personal $actor, int $sede, int $personalId, string $fecha): void
    {
        abort_unless($sede > 0 && $actor->cubrePermiso('personal.gestionar', $sede), 403);
        $org = $actor->organizacion_id;
        $hoyLima = CarbonImmutable::today(self::ZONA)->toDateString();
        if ($fecha < $hoyLima) {
            throw ValidationException::withMessages(['fecha' => 'Solo se puede dar día libre en fechas desde hoy en adelante.']);
        }
        $ahoraUtc = CarbonImmutable::now('UTC')->toDateTimeString();

        DB::transaction(function () use ($actor, $org, $sede, $personalId, $fecha, $ahoraUtc): void {
            $existente = DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->where('fecha', $fecha)
                ->lockForUpdate()
                ->first();

            if ($existente) {
                if ($existente->entrada || $existente->inicio <= $ahoraUtc) {
                    throw ValidationException::withMessages(['fecha' => 'No se puede excluir una jornada ya iniciada o con marcación.']);
                }
                DB::table('jornadas_personal')->where('id', $existente->id)->delete();
            }

            DB::table('horarios_fijos_exclusiones')->insertOrIgnore([
                'organizacion_id' => $org,
                'sede_id' => $sede,
                'personal_id' => $personalId,
                'fecha' => $fecha,
            ]);

            BitacoraService::evento($actor, $sede, 'personal.horario_fijo.excluido', 'horarios_fijos_exclusiones', $personalId, [
                'trabajador' => $personalId,
                'fecha' => $fecha,
            ]);
        }, 3);
    }

    public function restaurarDiaFijo(Personal $actor, int $sede, int $personalId, string $fecha): void
    {
        abort_unless($sede > 0 && $actor->cubrePermiso('personal.gestionar', $sede), 403);
        $org = $actor->organizacion_id;
        $ahoraUtc = CarbonImmutable::now('UTC')->toDateTimeString();

        DB::transaction(function () use ($actor, $org, $sede, $personalId, $fecha, $ahoraUtc): void {
            $existente = DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->where('fecha', $fecha)
                ->lockForUpdate()
                ->first();

            if ($existente) {
                if ($existente->entrada || $existente->inicio <= $ahoraUtc) {
                    throw ValidationException::withMessages(['fecha' => 'No se puede restaurar sobre una jornada ya iniciada o con marcación.']);
                }
                DB::table('jornadas_personal')->where('id', $existente->id)->delete();
            }

            DB::table('horarios_fijos_exclusiones')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->where('personal_id', $personalId)
                ->where('fecha', $fecha)
                ->delete();

            BitacoraService::evento($actor, $sede, 'personal.horario_fijo.restaurado', 'horarios_fijos_exclusiones', $personalId, [
                'trabajador' => $personalId,
                'fecha' => $fecha,
            ]);
        }, 3);
    }

    public function materializarFijosParaRango(int $org, int $sede, string $desde, string $hasta, ?int $soloPersonalId = null): void
    {
        if ($desde > $hasta) {
            return;
        }

        $reglas = DB::table('horarios_fijos_personal')
            ->where('organizacion_id', $org)
            ->where('sede_id', $sede)
            ->when($soloPersonalId !== null, static fn ($q) => $q->where('personal_id', $soloPersonalId))
            ->get(['id', 'personal_id', 'inicio', 'fin', 'dias', 'vigente_desde']);

        if ($reglas->isEmpty()) {
            return;
        }

        $personalIds = $reglas->pluck('personal_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
        $empleados = Personal::with(['sedes', 'asignacionesRoles'])
            ->where('organizacion_id', $org)
            ->whereNull('desactivado_en')
            ->whereIn('id', $personalIds)
            ->get()
            ->filter(static fn (Personal $p): bool => $p->tieneAccesoASede($sede))
            ->keyBy('id');

        if ($empleados->isEmpty()) {
            return;
        }

        $exclusiones = DB::table('horarios_fijos_exclusiones')
            ->where('organizacion_id', $org)
            ->where('sede_id', $sede)
            ->whereIn('personal_id', $empleados->keys()->all())
            ->whereBetween('fecha', [$desde, $hasta])
            ->get(['personal_id', 'fecha'])
            ->mapWithKeys(static fn (object $e): array => ["{$e->personal_id}|{$e->fecha}" => true])
            ->all();

        $inicioBase = CarbonImmutable::parse($desde, self::ZONA);
        $finBase = CarbonImmutable::parse($hasta, self::ZONA);

        // Lectura de solo consulta en todas las sedes para no colisionar con la restricción única por fecha ni solapar turnos.
        $existentesPorPersonal = DB::table('jornadas_personal')
            ->where('organizacion_id', $org)
            ->whereIn('personal_id', $empleados->keys()->all())
            ->whereBetween('fecha', [$inicioBase->subDay()->toDateString(), $finBase->addDay()->toDateString()])
            ->get(['personal_id', 'fecha', 'inicio', 'fin'])
            ->groupBy('personal_id')
            ->map(static fn ($filas): array => $filas->map(static fn (object $f): array => [
                'fecha' => (string) $f->fecha,
                'inicio' => CarbonImmutable::parse($f->inicio, 'UTC'),
                'fin' => CarbonImmutable::parse($f->fin, 'UTC'),
            ])->all())
            ->all();

        $porInsertar = [];
        foreach ($reglas as $regla) {
            $pid = (int) $regla->personal_id;
            if (! $empleados->has($pid)) {
                continue;
            }
            $dias = array_map('intval', json_decode((string) $regla->dias, true) ?: []);
            $inicioHora = substr((string) $regla->inicio, 0, 5);
            $finHora = substr((string) $regla->fin, 0, 5);
            $vigenteDesde = (string) $regla->vigente_desde;
            $existentes = $existentesPorPersonal[$pid] ?? [];

            $desdeEfectivo = $vigenteDesde > $desde ? CarbonImmutable::parse($vigenteDesde, self::ZONA) : $inicioBase;
            if ($desdeEfectivo->gt($finBase)) {
                continue;
            }

            for ($dia = $desdeEfectivo; $dia->lte($finBase); $dia = $dia->addDay()) {
                if (! in_array($dia->dayOfWeekIso, $dias, true)) {
                    continue;
                }
                $fechaStr = $dia->toDateString();
                if (isset($exclusiones["{$pid}|{$fechaStr}"])) {
                    continue;
                }

                $inicio = $dia->setTimeFromTimeString($inicioHora);
                $fin = $dia->setTimeFromTimeString($finHora);
                if ($fin->lt($inicio)) {
                    $fin = $fin->addDay();
                }
                $inicioUtc = $inicio->utc();
                $finUtc = $fin->utc();

                $conflicto = false;
                foreach ($existentes as $existente) {
                    if ($existente['fecha'] === $fechaStr || ($existente['inicio']->lt($finUtc) && $existente['fin']->gt($inicioUtc))) {
                        $conflicto = true;
                        break;
                    }
                }
                if ($conflicto) {
                    continue;
                }

                $existentes[] = ['fecha' => $fechaStr, 'inicio' => $inicioUtc, 'fin' => $finUtc];
                $porInsertar[] = [
                    'organizacion_id' => $org,
                    'sede_id' => $sede,
                    'personal_id' => $pid,
                    'fecha' => $fechaStr,
                    'inicio' => $inicioUtc,
                    'fin' => $finUtc,
                    'horario_fijo_id' => (int) $regla->id,
                ];
            }
        }

        if ($porInsertar !== []) {
            DB::table('jornadas_personal')->insertOrIgnore($porInsertar);
        }
    }

    public function copiarSemanaAnterior(Personal $actor, int $sede, string $semanaDestino): array
    {
        $org = $actor->organizacion_id;
        abort_unless(
            $actor->cubrePermiso('personal.gestionar', $sede)
            && DB::table('sedes')->where('organizacion_id', $org)->where('id', $sede)->exists(),
            403
        );

        $destinoInicio = CarbonImmutable::parse($semanaDestino, self::ZONA)->startOfWeek(CarbonImmutable::MONDAY);
        $destinoFin = $destinoInicio->addDays(6);
        $origenInicio = $destinoInicio->subDays(7);
        $origenFin = $destinoInicio->subDay();
        $hoy = CarbonImmutable::today(self::ZONA);

        return DB::transaction(function () use ($actor, $org, $sede, $destinoInicio, $destinoFin, $origenInicio, $origenFin, $hoy): array {
            $fuentes = DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->where('sede_id', $sede)
                ->whereNull('horario_fijo_id')
                ->whereBetween('fecha', [$origenInicio->toDateString(), $origenFin->toDateString()])
                ->orderBy('inicio')
                ->get(['personal_id', 'fecha', 'inicio', 'fin']);

            if ($fuentes->isEmpty()) {
                return ['creadas' => 0, 'omitidas' => 0];
            }

            $personalIds = $fuentes->pluck('personal_id')->map(static fn ($id): int => (int) $id)->unique()->values()->all();
            $empleados = Personal::with('sedes')
                ->where('organizacion_id', $org)
                ->whereNull('desactivado_en')
                ->whereIn('id', $personalIds)
                ->get()
                ->filter(static fn (Personal $p): bool => $p->tieneAccesoASede($sede))
                ->keyBy('id');

            if ($empleados->isEmpty()) {
                return ['creadas' => 0, 'omitidas' => $fuentes->count()];
            }

            $existentesPorPersonal = DB::table('jornadas_personal')
                ->where('organizacion_id', $org)
                ->whereIn('personal_id', $empleados->keys()->all())
                ->whereBetween('fecha', [$destinoInicio->subDay()->toDateString(), $destinoFin->addDay()->toDateString()])
                ->get(['personal_id', 'fecha', 'inicio', 'fin'])
                ->groupBy('personal_id')
                ->map(static fn ($filas): array => $filas->map(static fn (object $f): array => [
                    'fecha' => (string) $f->fecha,
                    'inicio' => CarbonImmutable::parse($f->inicio, 'UTC'),
                    'fin' => CarbonImmutable::parse($f->fin, 'UTC'),
                ])->all())
                ->all();

            $porInsertar = [];
            $omitidas = 0;

            foreach ($fuentes as $fila) {
                $pid = (int) $fila->personal_id;
                if (! $empleados->has($pid)) {
                    $omitidas++;
                    continue;
                }

                $nuevaFecha = CarbonImmutable::parse((string) $fila->fecha, self::ZONA)->addDays(7);
                if ($nuevaFecha->lt($hoy)) {
                    $omitidas++;
                    continue;
                }

                $iniHora = CarbonImmutable::parse((string) $fila->inicio, 'UTC')->timezone(self::ZONA)->format('H:i');
                $finHora = CarbonImmutable::parse((string) $fila->fin, 'UTC')->timezone(self::ZONA)->format('H:i');
                $nuevoInicio = $nuevaFecha->setTimeFromTimeString($iniHora);
                $nuevoFin = $nuevaFecha->setTimeFromTimeString($finHora);
                if ($nuevoFin->lt($nuevoInicio)) {
                    $nuevoFin = $nuevoFin->addDay();
                }

                $inicioUtc = $nuevoInicio->utc();
                $finUtc = $nuevoFin->utc();
                $fechaStr = $nuevaFecha->toDateString();

                $conflicto = false;
                foreach ($existentesPorPersonal[$pid] ?? [] as $existente) {
                    if ($existente['fecha'] === $fechaStr || ($existente['inicio']->lt($finUtc) && $existente['fin']->gt($inicioUtc))) {
                        $conflicto = true;
                        break;
                    }
                }

                if ($conflicto) {
                    $omitidas++;
                    continue;
                }

                $existentesPorPersonal[$pid][] = [
                    'fecha' => $fechaStr,
                    'inicio' => $inicioUtc,
                    'fin' => $finUtc,
                ];
                $porInsertar[] = [
                    'organizacion_id' => $org,
                    'sede_id' => $sede,
                    'personal_id' => $pid,
                    'fecha' => $fechaStr,
                    'inicio' => $inicioUtc,
                    'fin' => $finUtc,
                    'horario_fijo_id' => null,
                ];
            }

            if ($porInsertar !== []) {
                DB::table('jornadas_personal')->insert($porInsertar);
                BitacoraService::evento($actor, $sede, 'personal.horario.copiar_semana', 'sedes', $sede, [
                    'origen' => $origenInicio->toDateString(),
                    'destino' => $destinoInicio->toDateString(),
                    'creadas' => count($porInsertar),
                    'omitidas' => $omitidas,
                ]);
            }

            return ['creadas' => count($porInsertar), 'omitidas' => $omitidas];
        });
    }
}
