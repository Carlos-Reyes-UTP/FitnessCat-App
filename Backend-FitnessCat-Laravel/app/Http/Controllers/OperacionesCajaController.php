<?php

namespace App\Http\Controllers;

use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\BitacoraService;
use App\Modules\Ventas\Services\TurnoCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OperacionesCajaController extends Controller
{
    public function __construct(private readonly TurnoCajaService $servicio) {}

    private function turno(Request $request, int $id): TurnoCaja
    {
        return TurnoCaja::with('puntoVenta')->where('organizacion_id', $request->attributes->get('organizacion_actual_id'))->findOrFail($id);
    }

    public function movimiento(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $api = $request->is('api/*');
        $datos = $request->validate([
            'tipo' => ['required', 'in:ingreso,retiro,gasto'],
            'motivo' => ['required', 'string', 'max:500'],
            'clave_solicitud' => ['required', 'string', 'max:120'],
            ...($api ? ['importe_centimos' => ['required', 'integer', 'min:1', 'max:999999999']] :
                ['importe' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999.99']]),
        ]);
        $datos['importe_centimos'] = $api ? (int) $datos['importe_centimos'] : (int) round((float) $datos['importe'] * 100);
        unset($datos['importe']);
        [$movimiento,$nuevo] = $this->servicio->mover($this->turno($request, $id), $request->attributes->get('personal_actual'), $datos);

        return $api ? response()->json($movimiento, $nuevo ? 201 : 200) : back()->with('exito', 'Movimiento registrado.');
    }

    public function aprobar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:500']]);
        $aprobacion = $this->servicio->aprobar($this->turno($request, $id), $request->attributes->get('personal_actual'), $datos['motivo']);

        return $request->is('api/*') ? response()->json(['estado' => 'aprobado', 'aprobacion' => $aprobacion]) : back()->with('exito', 'Diferencia aprobada. El conteo original se conserva.');
    }

    public function auditoria(Request $request): JsonResponse|View
    {
        $actor = $request->attributes->get('personal_actual');
        $sedes = BitacoraService::sedes($actor);
        abort_if($sedes === [], 403);
        $filtros = $request->validate(['sede_id' => ['nullable', 'integer'], 'turno_caja_id' => ['nullable', 'integer'],
            'accion' => ['nullable', 'string', 'max:80'], 'fecha' => ['nullable', 'date_format:Y-m-d'], 'personal_id' => ['nullable', 'integer']]);
        $query = DB::table('bitacora_auditoria as b')
            ->join('personal as p', 'p.id', '=', 'b.personal_id')->join('usuarios as u', 'u.id', '=', 'p.usuario_id')
            ->leftJoin('sedes as s', 's.id', '=', 'b.sede_id')->where('b.organizacion_id', $actor->organizacion_id)
            ->select('b.*', 'u.nombre as responsable', 's.nombre as sede');
        if ($sedes !== null) {
            $query->whereIn('b.sede_id', $sedes);
        }
        $acciones = (clone $query)->select('b.accion')->distinct()->orderBy('b.accion')->pluck('accion');
        foreach (['sede_id', 'turno_caja_id', 'accion', 'personal_id'] as $campo) {
            if (isset($filtros[$campo])) {
                $query->where("b.$campo", $filtros[$campo]);
            }
        }
        if (isset($filtros['fecha'])) {
            $inicio = Carbon::parse($filtros['fecha'], 'America/Lima')->utc();
            $query->where('b.registrado_en', '>=', $inicio)->where('b.registrado_en', '<', $inicio->copy()->addDay());
        }
        $eventos = $query->orderByDesc('b.registrado_en')->orderByDesc('b.id')->paginate(25)->withQueryString()
            ->through(function ($evento) {
                $evento->detalles = json_decode($evento->detalles, true, 512, JSON_THROW_ON_ERROR);

                return $evento;
            });

        return $request->is('api/*') ? response()->json($eventos) : view('caja.auditoria',compact('eventos','acciones','filtros'));
    }
}
