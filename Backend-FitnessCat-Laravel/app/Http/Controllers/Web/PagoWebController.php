<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ValidaPagos;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Modules\Ventas\Services\PagoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PagoWebController extends Controller
{
    use ValidaPagos;

    public function __construct(private PagoService $servicio) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver']);

        $query = Pago::with(['venta.puntoVenta', 'venta.socio', 'membresia.socio', 'membresia.plan', 'turnoCaja.puntoVenta', 'devoluciones'])
            ->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        $request->validate([
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'metodo' => ['nullable', 'string', 'max:50'],
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $filtros = [
            'metodo' => (string) $request->input('metodo'),
            'desde' => (string) $request->input('desde', $request->input('fecha')),
            'hasta' => (string) $request->input('hasta', $request->input('fecha')),
            'buscar' => trim((string) $request->input('buscar')),
        ];

        if ($filtros['metodo'] !== '') {
            $query->whereRaw('lower(trim(metodo)) = ?', [mb_strtolower($filtros['metodo'])]);
        }
        if ($filtros['desde'] !== '') {
            $query->where('pagado_en', '>=', Carbon::parse($filtros['desde'], 'America/Lima')->utc());
        }
        if ($filtros['hasta'] !== '') {
            $query->where('pagado_en', '<', Carbon::parse($filtros['hasta'], 'America/Lima')->addDay()->utc());
        }
        if ($filtros['buscar'] !== '') {
            $texto = $filtros['buscar'];
            $patron = '%'.addcslashes($texto, '%_\\\\').'%';
            $socio = fn ($q) => $q->where(fn ($s) => $s->whereLike('nombre_completo', $patron)->orWhereLike('numero_socio', $patron));
            $query->where(function ($q) use ($texto, $patron, $socio) {
                $q->whereLike('referencia', $patron)
                    ->orWhereHas('membresia.socio', $socio)
                    ->orWhereHas('venta.socio', $socio)
                    ->orWhereHas('membresia.plan', fn ($plan) => $plan->whereLike('nombre', $patron));
                if (preg_match('/^(?:(venta|pago)\\s*)?#?(\\d{1,18})$/i', $texto, $m)) {
                    if (strtolower($m[1]) !== 'venta') {
                        $q->orWhere('pagos.id', $m[2]);
                    }
                    if (strtolower($m[1]) !== 'pago') {
                        $q->orWhere('venta_id', $m[2]);
                    }
                }
            });
        }

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        $membresiasPendientes = Membresia::with(['socio', 'plan'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cancelado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->conSaldo(true)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $ventasPendientes = Venta::with(['puntoVenta', 'socio'])
            ->where('organizacion_id', $organizacionId)
            ->whereNull('anulado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->whereDoesntHave('pagos', static fn ($p) => $p->conSaldo())
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $cobrarInicial = preg_match('/^(membresia|venta):(\d+)$/', trim($request->string('cobrar')->toString()), $mCobrar)
            ? $mCobrar[0]
            : '';

        if ($cobrarInicial !== '' && $mCobrar[1] === 'membresia') {
            $membresiaSolicitadaId = (int) $mCobrar[2];
            if (! $membresiasPendientes->contains('id', $membresiaSolicitadaId)) {
                $solicitada = Membresia::with(['socio', 'plan'])
                    ->where('organizacion_id', $organizacionId)
                    ->whereNull('cancelado_en')
                    ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
                    ->conSaldo(true)
                    ->find($membresiaSolicitadaId);
                if ($solicitada) {
                    $membresiasPendientes->prepend($solicitada);
                } else {
                    $cobrarInicial = '';
                }
            }
        } elseif ($cobrarInicial !== '' && $mCobrar[1] === 'venta') {
            $ventaSolicitadaId = (int) $mCobrar[2];
            if (! $ventasPendientes->contains('id', $ventaSolicitadaId)) {
                $ventaSolicitada = Venta::with(['puntoVenta', 'socio'])
                    ->where('organizacion_id', $organizacionId)
                    ->whereNull('anulado_en')
                    ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
                    ->whereDoesntHave('pagos', static fn ($p) => $p->conSaldo())
                    ->find($ventaSolicitadaId);
                if ($ventaSolicitada) {
                    $ventasPendientes->prepend($ventaSolicitada);
                } else {
                    $cobrarInicial = '';
                }
            }
        }

        return view('pagos.index', [
            'pagos' => $query->orderByDesc('pagado_en')->orderByDesc('id')->paginate(20)->appends($filtros),
            'turnosAbiertos' => $turnosAbiertos,
            'turnoUnicoId' => $turnosAbiertos->count() === 1 ? $turnosAbiertos->first()->id : null,
            'membresiasPendientes' => $membresiasPendientes,
            'ventasPendientes' => $ventasPendientes,
            'cobrarInicial' => $cobrarInicial,
            'volver' => $this->normalizarVolver($organizacionId, $request->string('volver')->toString()),
            'filtros' => $filtros,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'volver' => ['nullable', 'string', 'max:40'],
            'turno_caja_id' => ['required', 'integer', Rule::exists('turnos_caja', 'id')->where('organizacion_id', $organizacionId)],
            'documento' => ['required', 'string'], // formato "membresia:ID" o "venta:ID"
            'importe_centimos' => ['sometimes', 'integer', 'min:1'],
            ...$this->reglasPagos(),
            'metodo' => ['required_without:pagos', 'string', 'max:50'],
            'referencia' => ['nullable', 'string', 'max:100'],
        ]);

        if (! preg_match('/^(membresia|venta):(\d+)$/', $data['documento'], $m)) {
            return redirect()->route('pagos.index')->with('error', 'Selecciona un documento válido para cobrar.');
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

        $data[$tipo.'_id'] = $docId;
        if ($tipo === 'membresia' && isset($data['importe_centimos'])) {
            $data['abono'] = true;
        }
        $this->servicio->cobrar($personalActual, $turno, $data);

        return $this->destinoTrasCobro($organizacionId, $data['volver'] ?? null)
            ->with('exito', 'Pago registrado correctamente.');
    }

    private function normalizarVolver(int $organizacionId, ?string $volver): string
    {
        $valor = trim((string) $volver);

        if ($valor === 'acceso' || $valor === 'membresias') {
            return $valor;
        }

        if (preg_match('/^socio:(\d+)$/', $valor, $m)) {
            $socioId = (int) $m[1];
            if (Socio::where('organizacion_id', $organizacionId)->whereKey($socioId)->exists()) {
                return 'socio:'.$socioId;
            }
        }

        return '';
    }

    private function destinoTrasCobro(int $organizacionId, ?string $volver): RedirectResponse
    {
        $normalizado = $this->normalizarVolver($organizacionId, $volver);

        if ($normalizado === 'acceso' && Route::has('acceso.index')) {
            return redirect()->route('acceso.index');
        }

        if ($normalizado === 'membresias' && Route::has('membresias.index')) {
            return redirect()->route('membresias.index');
        }

        if (preg_match('/^socio:(\d+)$/', $normalizado, $m) && Route::has('socios.show')) {
            return redirect()->route('socios.show', (int) $m[1]);
        }

        return redirect()->route('pagos.index');
    }

    public function devoluciones(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver']);

        $query = Devolucion::with(['pago.venta', 'pago.membresia.socio', 'personal.usuario'])
            ->where('organizacion_id', $organizacionId);
        $this->aplicarFiltroSedesPermitidas($request, $query);

        $pagosReembolsables = Pago::with(['venta', 'membresia.socio', 'devoluciones'])
            ->where('organizacion_id', $organizacionId)
            ->conSaldo()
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
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            ...$this->reglasDevolucion(),
            'importe' => ['nullable', 'prohibits:importe_centimos', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'motivo' => ['required', 'string', 'max:255'],
        ]);

        $pago = Pago::where('organizacion_id', $organizacionId)->findOrFail($data['pago_id']);
        $turno = TurnoCaja::with('puntoVenta')->where('organizacion_id', $organizacionId)->where('sede_id', $pago->sede_id)->findOrFail($data['turno_caja_id']);

        $this->autorizarPermiso($request, 'ventas.anular', (int) $pago->sede_id, (int) $turno->puntoVenta->area_id);

        if (isset($data['importe'])) {
            $partes = explode('.', $data['importe']);
            $data['importe_centimos'] = (int) $partes[0] * 100 + (int) str_pad($partes[1] ?? '', 2, '0');
            unset($data['importe']);
        }
        $this->servicio->devolver($personalActual, $turno, $data);

        if (str_contains((string) url()->previous(), '/pagos') && Route::has('pagos.index')) {
            return redirect()->route('pagos.index')->with('exito', 'Devolución registrada.');
        }

        return back()->with('exito', 'Devolución registrada.');
    }
}
