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
        $datos = compact('sedes', 'sede', 'mes', 'terminal', 'gestiona', 'equipo', 'rolesEquipo', 'resumen', 'jornadas');

        return $request->is('api/*') ? response()->json($datos) : view('personal.asistencia', $datos);
    }

    public function horariosIndex(Request $request): View|JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $org = $actor->organizacion_id;
        $request->validate(['mes' => 'nullable|date_format:Y-m', 'sede_id' => 'nullable|integer']);
        $mes = $request->input('mes') ?: now('America/Lima')->format('Y-m');
        $sedes = DB::table('sedes')
            ->where('organizacion_id', $org)
            ->get(['id', 'nombre'])
            ->filter(fn ($s): bool => $actor->cubrePermiso('personal.gestionar', (int) $s->id))
            ->values();
        $sede = $request->integer('sede_id') ?: ($request->attributes->get('sede_activa_id') ?? $sedes->first()?->id);
        abort_unless($sede && $sedes->contains('id', $sede), 403);

        $jornadas = DB::table('jornadas_personal')
            ->where('organizacion_id', $org)
            ->where('sede_id', $sede)
            ->whereBetween('fecha', [$mes.'-01', Carbon::parse($mes.'-01')->endOfMonth()->toDateString()])
            ->get(['personal_id']);

        [$equipo, $rolesEquipo] = $this->cargarEquipo($org, $sede, $jornadas);
        $plantillas = $this->servicio->listarPlantillas($org, $sede);
        $datos = compact('sedes', 'sede', 'mes', 'plantillas', 'equipo', 'rolesEquipo');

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
        ]);
        $resultado = $this->servicio->asignar($actor, $datos);

        if ($request->is('api/*')) {
            return response()->json($resultado, 201);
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
