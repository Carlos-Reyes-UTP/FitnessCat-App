<?php

namespace App\Http\Controllers;

use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Services\AsistenciaService;
use App\Modules\Ventas\Services\BitacoraService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AsistenciaController extends Controller
{
    public function __construct(private readonly AsistenciaService $servicio) {}

    private function token(Request $request, int $sede): string
    {
        return (string) ($request->is('api/*') ? $request->header('X-Terminal') : $request->cookie('fc_terminal_'.$sede));
    }

    private function gestor(Request $request): Personal
    {
        $actor = $request->attributes->get('personal_actual');
        $sede = $request->integer('sede_id');
        abort_unless($sede && $actor->cubrePermiso('personal.gestionar', $sede)
            && DB::table('sedes')->where('organizacion_id', $actor->organizacion_id)->where('id', $sede)->exists(), 403);

        return $actor;
    }

    /**
     * @return array{0: Collection<int, array{id: int, nombre: string, rol: string, jornadas_mes: int}>, 1: Collection<int, string>}
     */
    private function cargarEquipo(int $org, int $sede, Collection $jornadas): array
    {
        $conteoPorPersonal = $jornadas->groupBy('personal_id')->map->count();
        $equipo = Personal::with(['usuario', 'sedes', 'asignacionesRoles.rol'])
            ->where('organizacion_id', $org)
            ->whereNull('desactivado_en')
            ->get()
            ->filter(fn (Personal $p): bool => $p->tieneAccesoASede($sede))
            ->map(static function (Personal $p) use ($sede, $conteoPorPersonal): array {
                $rolSede = $p->asignacionesRoles
                    ->first(static fn ($a): bool => (int) $a->sede_id === $sede && $a->rol !== null)?->rol?->nombre
                    ?? $p->asignacionesRoles->first(static fn ($a): bool => $a->sede_id === null && $a->rol !== null)?->rol?->nombre
                    ?? 'Equipo';

                return [
                    'id' => $p->id,
                    'nombre' => $p->usuario->nombre,
                    'rol' => $rolSede,
                    'jornadas_mes' => (int) ($conteoPorPersonal[$p->id] ?? 0),
                ];
            })
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $rolesEquipo = $equipo->pluck('rol')->unique()->sort()->values();

        return [$equipo, $rolesEquipo];
    }

    public function index(Request $request): View|JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $org = $actor->organizacion_id;
        $request->validate(['mes' => 'nullable|date_format:Y-m', 'sede_id' => 'nullable|integer']);
        $mes = $request->input('mes') ?: now('America/Lima')->format('Y-m');
        $sedes = DB::table('sedes')->where('organizacion_id', $org)->get(['id', 'nombre'])->filter(fn ($s) => $actor->tieneAccesoASede($s->id))->values();
        $sede = $request->integer('sede_id') ?: ($request->attributes->get('sede_activa_id') ?? $sedes->first()?->id);
        abort_unless($sede && $sedes->contains('id', $sede), 403);
        $gestiona = $actor->cubrePermiso('personal.gestionar', $sede);
        $terminal = $this->servicio->autorizada($actor, $sede, $this->token($request, $sede));
        $jornadas = DB::table('jornadas_personal as j')->join('personal as p', 'p.id', '=', 'j.personal_id')->join('usuarios as u', 'u.id', '=', 'p.usuario_id')
            ->where('j.organizacion_id', $org)->where('j.sede_id', $sede)->whereBetween('j.fecha', [$mes.'-01', Carbon::parse($mes.'-01')->endOfMonth()->toDateString()])
            ->when(! $gestiona, fn ($q) => $q->where('j.personal_id', $actor->id))
            ->orderByDesc('j.inicio')->get(['j.*', 'u.nombre'])->map(fn ($j) => $this->servicio->resumen($j));
        [$equipo, $rolesEquipo] = $gestiona ? $this->cargarEquipo($org, $sede, $jornadas) : [collect(), collect()];
        $resumen = $jornadas->groupBy('personal_id')->map(fn ($filas) => [
            'nombre' => $filas->first()->nombre, 'minutos' => $filas->sum('trabajados_minutos'),
            'tardanzas' => $filas->where('tardanza_minutos', '>', 0)->count(), 'ausencias' => $filas->where('estado', 'ausente')->count(),
            'justificadas' => $filas->where('estado', 'justificada')->count(), 'pendientes' => $filas->where('estado', 'sin salida')->count(),
        ]);
        $abierta = DB::table('jornadas_personal')
            ->where('organizacion_id', $org)
            ->where('personal_id', $actor->id)
            ->where('sede_id', $sede)
            ->whereNotNull('entrada')
            ->whereNull('salida')
            ->orderByDesc('entrada')
            ->first();
        $miAsistenciaAbierta = $abierta ? $this->servicio->resumen($abierta) : null;
        $sinSalidaCount = $jornadas->where('estado', 'sin salida')->count();
        $datos = compact('sedes', 'sede', 'mes', 'terminal', 'gestiona', 'equipo', 'rolesEquipo', 'resumen', 'jornadas', 'miAsistenciaAbierta', 'sinSalidaCount');

        return $request->is('api/*') ? response()->json($datos) : view('personal.asistencia', $datos);
    }

    public function horariosIndex(Request $request): View|JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $org = $actor->organizacion_id;
        $request->validate([
            'mes' => 'nullable|date_format:Y-m',
            'sede_id' => 'nullable|integer',
            'semana' => 'nullable|date_format:Y-m-d',
        ]);
        $hoyLima = now('America/Lima')->toDateString();
        if ($request->filled('semana')) {
            $semanaInicio = Carbon::parse($request->string('semana')->toString(), 'America/Lima')->startOfWeek(Carbon::MONDAY);
        } elseif ($request->filled('mes')) {
            $semanaInicio = Carbon::parse($request->string('mes')->toString().'-01', 'America/Lima')->startOfWeek(Carbon::MONDAY);
        } else {
            $semanaInicio = Carbon::parse($hoyLima, 'America/Lima')->startOfWeek(Carbon::MONDAY);
        }
        $semanaFin = $semanaInicio->copy()->addDays(6);
        $mes = $request->input('mes') ?: $semanaInicio->format('Y-m');
        $semanaActualInicio = Carbon::parse($hoyLima, 'America/Lima')->startOfWeek(Carbon::MONDAY)->toDateString();
        $semanaAnterior = $semanaInicio->copy()->subDays(7)->toDateString();
        $semanaSiguiente = $semanaInicio->copy()->addDays(7)->toDateString();

        $cortas = [1 => 'L', 2 => 'M', 3 => 'X', 4 => 'J', 5 => 'V', 6 => 'S', 7 => 'D'];
        $etiquetas = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
        $mesesCortos = [1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr', 5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic'];
        $semanaEtiqueta = $semanaInicio->month === $semanaFin->month
            ? $semanaInicio->day.'–'.$semanaFin->day.' '.($mesesCortos[$semanaFin->month] ?? '').' '.$semanaFin->year
            : $semanaInicio->day.' '.($mesesCortos[$semanaInicio->month] ?? '').'–'.$semanaFin->day.' '.($mesesCortos[$semanaFin->month] ?? '').' '.$semanaFin->year;

        $semanaDias = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $semanaInicio->copy()->addDays($i);
            $iso = $d->dayOfWeekIso;
            $fechaStr = $d->toDateString();
            $semanaDias[] = [
                'fecha' => $fechaStr,
                'iso' => $iso,
                'corta' => $cortas[$iso],
                'etiqueta' => $etiquetas[$iso],
                'dia' => $d->format('d'),
                'es_hoy' => $fechaStr === $hoyLima,
                'es_pasado' => $fechaStr < $hoyLima,
            ];
        }
        $sedes = DB::table('sedes')
            ->where('organizacion_id', $org)
            ->get(['id', 'nombre'])
            ->filter(fn ($s): bool => $actor->cubrePermiso('personal.gestionar', (int) $s->id))
            ->values();
        $sede = $request->integer('sede_id') ?: ($request->attributes->get('sede_activa_id') ?? $sedes->first()?->id);
        abort_unless($sede && $sedes->contains('id', $sede), 403);

        $inicioMes = $mes.'-01';
        $finMes = Carbon::parse($inicioMes)->endOfMonth()->toDateString();

        $jornadasPorSede = DB::table('jornadas_personal')
            ->selectRaw('personal_id, sede_id, COUNT(*) as total')
            ->where('organizacion_id', $org)
            ->whereBetween('fecha', [$inicioMes, $finMes])
            ->groupBy('personal_id', 'sede_id')
            ->get();

        $conteoPorPersonalSede = [];
        $totalPorPersonal = [];
        foreach ($jornadasPorSede as $fila) {
            $pid = (int) $fila->personal_id;
            $sid = (int) $fila->sede_id;
            $total = (int) $fila->total;
            $conteoPorPersonalSede[$sid][$pid] = $total;
            $totalPorPersonal[$pid] = ($totalPorPersonal[$pid] ?? 0) + $total;
        }

        $personalActivo = Personal::with(['usuario', 'sedes', 'asignacionesRoles.rol', 'asignacionesRoles.area'])
            ->where('organizacion_id', $org)
            ->whereNull('desactivado_en')
            ->get();

        $plantillasPorSede = DB::table('plantillas_horario')
            ->selectRaw('sede_id, COUNT(*) as total')
            ->where('organizacion_id', $org)
            ->groupBy('sede_id')
            ->pluck('total', 'sede_id');

        $totalSedesOrg = DB::table('sedes')->where('organizacion_id', $org)->count();

        $resumenSedes = $sedes->map(static function (object $s) use ($personalActivo, $conteoPorPersonalSede, $plantillasPorSede): object {
            $sid = (int) $s->id;
            $enSede = $personalActivo->filter(static fn (Personal $p): bool => $p->tieneAccesoASede($sid));
            $sinHorario = $enSede->filter(static fn (Personal $p): bool => ($conteoPorPersonalSede[$sid][$p->id] ?? 0) === 0)->count();

            return (object) [
                'id' => $sid,
                'nombre' => (string) $s->nombre,
                'equipo_count' => $enSede->count(),
                'sin_horario_count' => $sinHorario,
                'plantillas_count' => (int) ($plantillasPorSede[$sid] ?? 0),
            ];
        })->values();

        $jornadasSemana = DB::table('jornadas_personal')
            ->where('organizacion_id', $org)
            ->whereBetween('fecha', [$semanaInicio->toDateString(), $semanaFin->toDateString()])
            ->orderBy('inicio')
            ->get(['id', 'personal_id', 'sede_id', 'fecha', 'inicio', 'fin']);

        $jornadasSemanaPorPersonal = [];
        foreach ($jornadasSemana as $fila) {
            $pid = (int) $fila->personal_id;
            $fecha = (string) $fila->fecha;
            if (isset($jornadasSemanaPorPersonal[$pid][$fecha]) && (int) $fila->sede_id !== $sede) {
                continue;
            }
            $iniLima = Carbon::parse((string) $fila->inicio, 'UTC')->timezone('America/Lima')->format('H:i');
            $finLima = Carbon::parse((string) $fila->fin, 'UTC')->timezone('America/Lima')->format('H:i');
            $jornadasSemanaPorPersonal[$pid][$fecha] = [
                'id' => (int) $fila->id,
                'sede_id' => (int) $fila->sede_id,
                'otra_sede' => (int) $fila->sede_id !== $sede,
                'inicio' => $iniLima,
                'fin' => $finLima,
                'corto' => substr($iniLima, 0, 2).'-'.substr($finLima, 0, 2),
            ];
        }

        $equipo = $personalActivo
            ->filter(static fn (Personal $p): bool => $p->tieneAccesoASede($sede))
            ->map(static function (Personal $p) use ($sede, $conteoPorPersonalSede, $totalPorPersonal, $totalSedesOrg, $jornadasSemanaPorPersonal): array {
                $rolSede = $p->asignacionesRoles
                    ->first(static fn ($a): bool => (int) $a->sede_id === $sede && $a->rol !== null)?->rol?->nombre
                    ?? $p->asignacionesRoles->first(static fn ($a): bool => $a->sede_id === null && $a->rol !== null)?->rol?->nombre
                    ?? 'Equipo';

                $areaSede = (string) ($p->asignacionesRoles
                    ->first(static fn ($a): bool => (int) $a->sede_id === $sede && $a->area !== null)?->area?->nombre
                    ?? $p->asignacionesRoles->first(static fn ($a): bool => $a->sede_id === null && $a->area !== null)?->area?->nombre
                    ?? '');

                $esGlobal = $p->tieneAccesoATodasLasSedes();
                $sedesPermitidas = $p->sedeIdsPermitidas();
                $alcance = $esGlobal ? 'global' : (count($sedesPermitidas) > 1 ? 'multisede' : 'exclusivo');
                $sedesCount = $esGlobal ? $totalSedesOrg : count($sedesPermitidas);

                $jornadasSede = (int) ($conteoPorPersonalSede[$sede][$p->id] ?? 0);
                $jornadasOtras = max(0, (int) ($totalPorPersonal[$p->id] ?? 0) - $jornadasSede);

                return [
                    'id' => $p->id,
                    'nombre' => $p->usuario->nombre,
                    'rol' => $rolSede,
                    'area' => $areaSede,
                    'alcance' => $alcance,
                    'sedes_count' => $sedesCount,
                    'jornadas_mes' => $jornadasSede,
                    'jornadas_otras_sedes' => $jornadasOtras,
                    'jornadas_semana' => $jornadasSemanaPorPersonal[$p->id] ?? [],
                ];
            })
            ->sortBy('nombre', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $rolesEquipo = $equipo->pluck('rol')->unique()->sort()->values();
        $areasEquipo = $equipo->pluck('area')->filter()->unique()->sort()->values();
        $plantillas = $this->servicio->listarPlantillas($org, $sede);
        $semanaInicioStr = $semanaInicio->toDateString();
        $semanaFinStr = $semanaFin->toDateString();
        $datos = compact(
            'sedes',
            'sede',
            'mes',
            'plantillas',
            'equipo',
            'rolesEquipo',
            'areasEquipo',
            'resumenSedes',
            'semanaDias',
            'semanaAnterior',
            'semanaSiguiente',
            'semanaActualInicio',
            'semanaEtiqueta',
        ) + [
            'semanaInicio' => $semanaInicioStr,
            'semanaFin' => $semanaFinStr,
        ];

        return $request->is('api/*') ? response()->json($datos) : view('personal.horarios', $datos);
    }

    public function guardarPlantilla(Request $request, ?int $id = null): JsonResponse|RedirectResponse
    {
        $actor = $id === null ? $this->gestor($request) : $request->attributes->get('personal_actual');
        $datos = $request->validate([
            'sede_id' => $id === null ? 'required|integer' : 'nullable|integer',
            'nombre' => 'required|string|max:80',
            'inicio' => 'required|date_format:H:i',
            'fin' => 'required|date_format:H:i|different:inicio',
            'dias' => 'required|array|min:1',
            'dias.*' => 'integer|between:1,7|distinct',
        ]);
        $plantilla = $this->servicio->guardarPlantilla($actor, $datos, $id);

        if ($request->is('api/*')) {
            return response()->json($plantilla, $id === null ? 201 : 200);
        }

        return back()
            ->with('exito', $id === null ? 'Horario creado.' : 'Horario actualizado.')
            ->with('plantilla_seleccionada_id', $plantilla->id);
    }

    public function eliminarPlantilla(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->servicio->eliminarPlantilla($request->attributes->get('personal_actual'), $id);

        return $request->is('api/*')
            ? response()->json(['id' => $id])
            : back()->with('exito', 'Horario eliminado del catálogo.');
    }

    public function terminal(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $this->gestor($request);
        $sede = $request->integer('sede_id');
        $token = $request->isMethod('DELETE') ? null : bin2hex(random_bytes(32));
        DB::transaction(function () use ($actor, $sede, $token) {
            $base = ['organizacion_id' => $actor->organizacion_id, 'sede_id' => $sede];
            if ($token) {
                DB::table('terminales_asistencia')->upsert([$base + ['huella' => hash('sha256', $token), 'personal_id' => $actor->id, 'activada_en' => now()]], ['organizacion_id', 'sede_id']);
            } else {
                DB::table('terminales_asistencia')->where($base)->delete();
            }
            BitacoraService::evento($actor, $sede, $token ? 'terminal.activada' : 'terminal.revocada', 'sedes', $sede);
        });
        if ($request->is('api/*')) {
            return response()->json(['token' => $token], $token ? 201 : 200)->header('Cache-Control', 'no-store');
        }

        return back()->with('exito', $token ? 'Terminal autorizada.' : 'Terminal revocada.')
            ->withCookie(cookie('fc_terminal_'.$sede, $token ?? '', $token ? 43200 : -1, '/', null, $request->isSecure(), true, false, 'strict'));
    }

    public function horarios(Request $request): JsonResponse|RedirectResponse
    {
        $actor = $this->gestor($request);
        $datos = $request->validate([
            'sede_id' => 'required|integer',
            'personal_id' => 'required_without:personal_ids|nullable|integer',
            'personal_ids' => 'required_without:personal_id|nullable|array|min:1|max:200',
            'personal_ids.*' => 'integer|distinct',
            'desde' => 'required|date_format:Y-m-d',
            'hasta' => 'required|date_format:Y-m-d|after_or_equal:desde',
            'plantilla_horario_id' => 'nullable|integer',
            'inicio' => 'required_without:plantilla_horario_id|nullable|date_format:H:i',
            'fin' => 'required_without:plantilla_horario_id|nullable|date_format:H:i|different:inicio',
            'dias' => 'required_if:seleccion_dias,1|array|min:1',
            'dias.*' => 'integer|between:1,7|distinct',
            'omitir_conflictos' => 'nullable|boolean',
            'guardar_plantilla' => 'nullable|boolean',
            'nombre_plantilla' => 'nullable|string|max:80',
        ]);

        $plantillaCreada = null;
        if ($request->boolean('guardar_plantilla') && empty($datos['plantilla_horario_id'])) {
            $nombrePlantilla = trim((string) ($datos['nombre_plantilla'] ?? ''));
            if ($nombrePlantilla === '') {
                throw ValidationException::withMessages([
                    'nombre_plantilla' => 'Escribe un nombre para guardar este horario en la sede.',
                ]);
            }

            [$plantillaCreada, $resultado] = DB::transaction(function () use ($actor, $datos, $nombrePlantilla): array {
                try {
                    $plantilla = $this->servicio->guardarPlantilla($actor, [
                        'sede_id' => $datos['sede_id'],
                        'nombre' => $nombrePlantilla,
                        'inicio' => $datos['inicio'],
                        'fin' => $datos['fin'],
                        'dias' => $datos['dias'] ?? [1, 2, 3, 4, 5, 6],
                    ]);
                } catch (ValidationException $e) {
                    $errores = $e->errors();
                    if (isset($errores['nombre'])) {
                        $errores['nombre_plantilla'] = $errores['nombre'];
                        unset($errores['nombre']);
                        throw ValidationException::withMessages($errores);
                    }

                    throw $e;
                }

                $datos['plantilla_horario_id'] = $plantilla->id;

                return [$plantilla, $this->servicio->asignar($actor, $datos)];
            }, 3);
        } else {
            $resultado = $this->servicio->asignar($actor, $datos);
        }

        if ($request->is('api/*')) {
            return response()->json($plantillaCreada ? $resultado + ['plantilla' => $plantillaCreada] : $resultado, 201);
        }

        $creadas = (int) $resultado['creadas'];
        $trabajadores = (int) $resultado['trabajadores'];
        $omitidas = (int) $resultado['omitidas'];
        $mensaje = sprintf(
            'Horario registrado: %d %s para %d %s%s',
            $creadas,
            $creadas === 1 ? 'jornada' : 'jornadas',
            $trabajadores,
            $trabajadores === 1 ? 'trabajador' : 'trabajadores',
            $omitidas > 0
                ? sprintf(' (%d %s por jornada existente).', $omitidas, $omitidas === 1 ? 'día omitido' : 'días omitidos')
                : '.'
        );

        if ($plantillaCreada) {
            return back()
                ->with('exito', "Horario \"{$plantillaCreada->nombre}\" guardado. {$mensaje}")
                ->with('plantilla_seleccionada_id', $plantillaCreada->id);
        }

        return back()->with('exito', $mensaje);
    }

    public function marcar(Request $request): JsonResponse|RedirectResponse
    {
        $datos = $request->validate(['sede_id' => 'required|integer', 'tipo' => 'required|in:entrada,salida']);
        $sede = (int) $datos['sede_id'];
        $fila = $this->servicio->marcar($request->attributes->get('personal_actual'), $sede, $datos['tipo'], $this->token($request, $sede));

        return $request->is('api/*') ? response()->json($fila) : back()->with('exito', ucfirst($datos['tipo']).' registrada.');
    }

    public function cancelar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $this->servicio->cancelar($request->attributes->get('personal_actual'), $id);

        return $request->is('api/*') ? response()->json(['id' => $id]) : back()->with('exito', 'Horario cancelado.');
    }

    public function justificar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $datos = $request->validate(['motivo' => 'required|string|max:500', 'salida' => 'nullable|date_format:Y-m-d\TH:i']);
        $fila = $this->servicio->revisar($request->attributes->get('personal_actual'), $id, $datos['motivo'], $datos['salida'] ?? null);

        return $request->is('api/*') ? response()->json($fila) : back()->with('exito', 'Revisión registrada.');
    }
}
