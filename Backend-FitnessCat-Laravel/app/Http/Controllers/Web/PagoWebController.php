<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Support\Idempotencia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PagoWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver']);

        $query = Pago::with(['venta.puntoVenta', 'membresia.socio', 'membresia.plan', 'turnoCaja.puntoVenta', 'devolucion'])
            ->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('metodo')) {
            $query->where('metodo', $request->string('metodo')->toString());
        }
        if ($request->filled('fecha')) {
            $query->whereDate('pagado_en', $request->string('fecha')->toString());
        }

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        $membresiasPendientes = Membresia::with(['socio', 'plan'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')
            ->whereDoesntHave('pagos', static fn ($p) => $p->whereDoesntHave('devolucion'))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $ventasPendientes = Venta::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->whereDoesntHave('pagos', static fn ($p) => $p->whereDoesntHave('devolucion'))
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('pagos.index', [
            'pagos' => $query->orderByDesc('pagado_en')->paginate(20)->withQueryString(),
            'turnosAbiertos' => $turnosAbiertos,
            'membresiasPendientes' => $membresiasPendientes,
            'ventasPendientes' => $ventasPendientes,
            'filtros' => [
                'metodo' => $request->string('metodo')->toString(),
                'fecha' => $request->string('fecha')->toString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'documento' => ['required', 'string'], // formato "membresia:ID" o "venta:ID"
            'metodo' => ['required', 'string', 'max:50'],
        ]);

        if (! preg_match('/^(membresia|venta):(\d+)$/', $data['documento'], $m)) {
            return back()->with('error', 'Selecciona un documento válido para cobrar.');
        }

        $tipo = $m[1];
        $docId = (int) $m[2];

        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->findOrFail($data['turno_caja_id']);

        $pv = $turno->puntoVenta;
        $sedeId = (int) $turno->sede_id;
        $areaId = (int) $pv->area_id;

        if ($tipo === 'venta') {
            $this->autorizarPermiso($request, 'ventas.cobrar', $sedeId, $areaId);
        } else {
            $this->autorizarPermiso($request, 'membresias.cobrar', $sedeId, $areaId);
        }

        try {
            app(Idempotencia::class)->ejecutar($organizacionId, (int) $personalActual->id, 'cobro', $data, function (string $claveSolicitud) use ($organizacionId, $sedeId, $personalActual, $turno, $tipo, $docId, $data): int {
                if (TurnoCaja::where('organizacion_id', $organizacionId)->lockForUpdate()->findOrFail($turno->id)->cerrado_en !== null) {
                    throw new \RuntimeException('El turno de caja seleccionado está cerrado.');
                }
                if ($tipo === 'venta') {
                    $venta = Venta::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->lockForUpdate()->findOrFail($docId);
                    if ($venta->anulado_en !== null) {
                        throw new \RuntimeException('No se puede cobrar una venta anulada.');
                    }
                    $importe = (int) $venta->total_centimos;
                } else {
                    $membresia = Membresia::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->lockForUpdate()->findOrFail($docId);
                    if ($membresia->cancelado_en !== null) {
                        throw new \RuntimeException('No se puede cobrar una membresía cancelada.');
                    }
                    $importe = (int) $membresia->precio_centimos;
                }

                $pago = Pago::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'personal_id' => $personalActual->id,
                    'turno_caja_id' => $turno->id,
                    'venta_id' => $tipo === 'venta' ? $docId : null,
                    'membresia_id' => $tipo === 'membresia' ? $docId : null,
                    'importe_centimos' => $importe,
                    'metodo' => $data['metodo'],
                    'pagado_en' => now(),
                    'clave_solicitud' => $claveSolicitud,
                ]);

                return (int) $pago->id;
            });
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('exito', 'Pago registrado correctamente.');
    }

    public function devoluciones(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver']);

        $query = Devolucion::with(['pago.venta', 'pago.membresia.socio', 'personal.usuario'])
            ->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        $pagosReembolsables = Pago::with(['venta', 'membresia.socio'])
            ->where('organizacion_id', $organizacionId)
            ->whereDoesntHave('devolucion')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->orderByDesc('pagado_en')
            ->limit(60)
            ->get();

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        return view('devoluciones.index', [
            'devoluciones' => $query->orderByDesc('devuelto_en')->paginate(20)->withQueryString(),
            'pagosReembolsables' => $pagosReembolsables,
            'turnosAbiertos' => $turnosAbiertos,
        ]);
    }

    public function registrarDevolucion(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'pago_id' => ['required', 'integer', Rule::exists('pagos', 'id')->where('organizacion_id', $organizacionId)],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        $pago = Pago::where('organizacion_id', $organizacionId)->findOrFail($data['pago_id']);
        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->where('sede_id', $pago->sede_id)->findOrFail($data['turno_caja_id']);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $pago->sede_id, (int) $turno->puntoVenta->area_id);

        if (Devolucion::where('pago_id', $pago->id)->exists()) {
            return back()->with('error', 'Este pago ya tiene una devolución registrada.');
        }
        if ($turno->cerrado_en !== null) {
            return back()->with('error', 'El turno de caja seleccionado está cerrado.');
        }

        Devolucion::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $pago->sede_id,
            'personal_id' => $personalActual->id,
            'turno_caja_id' => $turno->id,
            'pago_id' => $pago->id,
            'motivo' => trim($data['motivo']),
            'devuelto_en' => now(),
            'clave_solicitud' => Str::uuid()->toString(),
        ]);

        return back()->with('exito', 'Devolución registrada.');
    }
}
