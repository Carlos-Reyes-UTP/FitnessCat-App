<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TurnoCajaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['caja.operar', 'ingresos.ver']);

        $query = TurnoCaja::with(['sede', 'puntoVenta.area', 'personal.usuario', 'cerradoPor.usuario'])
            ->withSum('pagos', 'importe_centimos')
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        $sedes = $request->attributes->get('sedes_disponibles', collect());
        $sedeActivaId = $request->attributes->get('sede_activa_id') ?? $sedes->first()?->id;

        $puntosVentaQuery = PuntoVenta::with(['sede', 'area'])
            ->where('organizacion_id', $organizacionId)
            ->where('activo', true);
        $this->aplicarFiltroSedesPermitidas($request, $puntosVentaQuery);

        $turnosAbiertos = TurnoCaja::with(['sede', 'puntoVenta.area', 'personal.usuario'])
            ->withSum('pagos', 'importe_centimos')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderByDesc('abierto_en')
            ->get();

        return view('caja.index', [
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
        ]);

        $sedeId = (int) $data['sede_id'];
        $puntoVenta = ! empty($data['punto_venta_id'])
            ? PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['punto_venta_id'])
            : PuntoVenta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->where('activo', true)->orderBy('id')->first();

        if (! $puntoVenta || ! $puntoVenta->activo) {
            return back()->with('error', 'No hay un punto de venta activo disponible en esta sede.');
        }

        $this->autorizarPermiso($request, 'caja.operar', $sedeId, (int) $puntoVenta->area_id);

        if (TurnoCaja::where('organizacion_id', $organizacionId)->where('punto_venta_id', $puntoVenta->id)->whereNull('cerrado_en')->exists()) {
            return back()->with('error', 'Ya existe un turno de caja abierto en este punto de venta.');
        }

        if (! $this->planTieneFuncion($request, 'multiples_puntos_venta')) {
            if (TurnoCaja::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->whereNull('cerrado_en')->exists()) {
                return back()->with('error', 'Tu licencia actual permite un solo turno abierto a la vez por sede.');
            }
        }

        TurnoCaja::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'punto_venta_id' => $puntoVenta->id,
            'personal_id' => $personalActual->id,
            'abierto_en' => now(),
            'apertura_centimos' => (int) round(((float) $data['apertura']) * 100),
        ]);

        return back()->with('exito', "Turno de caja abierto en {$puntoVenta->nombre}.");
    }

    public function cerrar(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarPermiso($request, 'caja.operar', (int) $turno->sede_id, (int) $turno->puntoVenta->area_id);

        if ($turno->cerrado_en !== null) {
            return back()->with('error', 'Este turno ya fue cerrado.');
        }

        $data = $request->validate([
            'conteo' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $turno->update([
            'cerrado_en' => now(),
            'conteo_centimos' => (int) round(((float) $data['conteo']) * 100),
            'cerrado_por' => $personalActual->id,
        ]);

        return back()->with('exito', "Turno #{$turno->id} cerrado y arqueo guardado.");
    }
}
