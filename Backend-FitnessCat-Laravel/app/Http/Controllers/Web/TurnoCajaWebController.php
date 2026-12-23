<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\TurnoCajaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TurnoCajaWebController extends Controller
{
    public function __construct(private TurnoCajaService $servicio) {}

    public function alertas(Request $request): JsonResponse
    {
        $actor = $request->attributes->get('personal_actual');
        $consulta = TurnoCaja::visibles($actor)->conAlertaActiva()
            ->where('organizacion_id', $actor->organizacion_id);
        $this->aplicarFiltroSedesPermitidas($request, $consulta);

        return response()->json([
            'organizacion' => $actor->organizacion_id,
            'turnos' => $consulta->get(['id', 'alertado_en'])->mapWithKeys(fn (TurnoCaja $turno): array => [
                $turno->id => $turno->alertado_en->timezone('America/Lima')->format('d/m/Y H:i'),
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver']);

        $query = TurnoCaja::visibles($request->attributes->get('personal_actual'))->with(['movimientos', 'aprobacion', 'sede', 'puntoVenta.area', 'personal.usuario', 'cerradoPor.usuario'])
            ->conImportes()
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        $sedes = $request->attributes->get('sedes_disponibles', collect());
        $sedeActivaId = $request->attributes->get('sede_activa_id') ?? $sedes->first()?->id;

        $puntosVentaQuery = PuntoVenta::with(['sede', 'area'])
            ->where('organizacion_id', $organizacionId)
            ->where('activo', true);
        $this->aplicarFiltroSedesPermitidas($request, $puntosVentaQuery);

        $turnosAbiertos = TurnoCaja::visibles($request->attributes->get('personal_actual'))->with(['movimientos', 'aprobacion', 'sede', 'puntoVenta.area', 'personal.usuario'])
            ->conImportes()
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderByRaw('alertado_en asc nulls last')
            ->orderByDesc('abierto_en')
            ->get();

        $pendientes = (clone $query)->whereNotNull('cerrado_en')
            ->where('diferencia_centimos', '<>', 0)->whereDoesntHave('aprobacion');
        $cantidadPendiente = (clone $pendientes)->count();
        if ($request->boolean('pendientes')) {
            $query = $pendientes;
        }

        return view('caja.index', [
            'cantidadPendiente' => $cantidadPendiente,
            'turnos' => $query->orderByDesc('abierto_en')->paginate(15)->withQueryString(),
            'turnosAbiertos' => $turnosAbiertos,
            'puntosVenta' => $puntosVentaQuery->orderBy('nombre')->get(),
            'sedes' => $sedes,
            'sedeActivaId' => $sedeActivaId ? (int) $sedeActivaId : null,
        ]);
    }

    public function abrir(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'punto_venta_id' => ['nullable', 'integer', Rule::exists('puntos_venta', 'id')->where('organizacion_id', $organizacionId)],
            'apertura' => ['required', 'numeric', 'min:0', 'max:999999'],
            'volver' => ['nullable', 'in:pos,caja'],
        ]);

        $sedeId = (int) $data['sede_id'];
        $puntoVenta = ! empty($data['punto_venta_id'])
            ? PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['punto_venta_id'])
            : PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->where('activo', true)->orderBy('id')->first();

        if (! $puntoVenta || ! $puntoVenta->activo) {
            return back()->with('error', 'No hay un punto de venta activo disponible en esta sede.');
        }

        $this->autorizarPermiso($request, 'caja.operar', $sedeId, (int) $puntoVenta->area_id);

        $turno = $this->servicio->abrir($personalActual, $puntoVenta, (int) round(((float) $data['apertura']) * 100), $this->planTieneFuncion($request, 'multiples_puntos_venta'));

        $destino = ($data['volver'] ?? null) === 'pos' && Route::has('pos.index')
            ? redirect()->route('pos.index', ['turno_id' => $turno->id])
            : back();

        return $destino->with('exito', "Turno de caja abierto en {$puntoVenta->nombre}.");
    }

    public function cerrar(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarPermiso($request, 'caja.operar', (int) $turno->sede_id, (int) $turno->puntoVenta->area_id);

        $data = $request->validate([
            'observacion' => ['nullable', 'string', 'max:500'],
            'conteo' => ['required', 'decimal:0,2', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $turno = $this->servicio->cerrar($turno, $personalActual, (int) round(((float) $data['conteo']) * 100), $data['observacion'] ?? null);

        return back()->with('exito', $turno->diferencia_centimos ? "Turno #{$turno->id} cerrado. Diferencia pendiente de aprobación." : "Turno #{$turno->id} cerrado y arqueo guardado.");
    }
}
