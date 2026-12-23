<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ValidaPagos;
use App\Modules\Inventario\Models\Categoria;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\VentaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PosWebController extends Controller
{
    use ValidaPagos;

    public function __construct(private VentaService $servicio) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'ventas.crear');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $turnosAbiertos = TurnoCaja::with(['sede', 'puntoVenta'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->whereHas('puntoVenta', static fn ($q) => $q->where('activo', true)->where('vende_productos', true)->whereNotNull('almacen_id'))
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderByDesc('abierto_en')
            ->get();

        $turnoActivo = $request->filled('turno_id')
            ? ($turnosAbiertos->firstWhere('id', $request->integer('turno_id')) ?? $turnosAbiertos->first())
            : $turnosAbiertos->first();

        $puntosVentaPos = PuntoVenta::with('sede')
            ->where('organizacion_id', $organizacionId)
            ->where('activo', true)
            ->where('vende_productos', true)
            ->whereNotNull('almacen_id')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderBy('nombre')
            ->get()
            ->filter(static fn (PuntoVenta $pv): bool => $personalActual->tienePermiso('caja.operar', (int) $pv->sede_id, (int) $pv->area_id))
            ->values();

        return view('pos.index', [
            'turnoActivo' => $turnoActivo,
            'turnosAbiertos' => $turnosAbiertos,
            'puntosVentaPos' => $puntosVentaPos,
            'categorias' => Categoria::where('organizacion_id', $organizacionId)->orderBy('nombre')->get(),
            'socioSeleccionado' => Socio::where('organizacion_id', $organizacionId)->whereNull('desactivado_en')->find((int) $request->old('socio_id')),
        ]);
    }

    public function vender(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['nullable', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            ...$this->reglasPagos(),
            'metodo' => ['required_without:pagos', 'string', 'max:50'],
            'referencia' => ['nullable', 'string', 'max:100'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'items.*.cantidad' => ['required', 'integer', 'min:1'],
        ]);

        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->findOrFail($data['turno_caja_id']);
        $pv = $turno->puntoVenta;

        if (! $pv || ! $pv->activo || ! $pv->vende_productos || $pv->almacen_id === null) {
            return back()->with('error', 'El punto de venta del turno no está habilitado para vender productos.');
        }

        $sedeId = (int) $turno->sede_id;
        $areaId = (int) $pv->area_id;
        $this->autorizarPermiso($request, 'ventas.crear', $sedeId, $areaId);

        $cobraAhora = $personalActual->tienePermiso('ventas.cobrar', $sedeId, $areaId);

        // En web el precio procede siempre del catálogo, incluso si el formulario incluye campos extra.
        $data['items'] = array_map(static fn (array $item) => [
            'producto_id' => $item['producto_id'], 'cantidad' => $item['cantidad'],
        ], $data['items']);
        if (isset($data['pagos'])) {
            $this->autorizarPermiso($request, 'ventas.cobrar', $sedeId, $areaId);
        } elseif ($cobraAhora) {
            $data['pago'] = ['metodo' => $data['metodo']] + array_intersect_key($data, ['referencia' => true]);
        }
        $venta = $this->servicio->vender($personalActual, $turno, $data);

        return redirect()->route('pos.index', ['turno_id' => $turno->id])
            ->with('exito', "Venta #{$venta->id} registrada correctamente.")
            ->with('ultima_venta', [
                'id' => $venta->id,
                'total_centimos' => (int) $venta->total_centimos,
            ]);
    }
}
