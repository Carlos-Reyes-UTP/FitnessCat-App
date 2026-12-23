<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegistrarMembresiaRequest;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Membresias\Services\MembresiaService;
use App\Modules\Membresias\Services\PoliticaMembresias;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Services\PagoService;
use App\Support\Dinero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MembresiaWebController extends Controller
{
    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        $hoy = $this->hoyLima();

        $query = Membresia::conSaldo()->with(MembresiaService::RELACIONES)->withCount('entradas')
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);
        $actor = $request->attributes->get('personal_actual');
        $alcances = array_map(fn ($permiso) => $actor->sedeIdsConPermiso($permiso), ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);
        if (! in_array(null, $alcances, true)) {
            $query->whereIn('sede_id', array_merge(...$alcances));
        }

        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->whereHas('socio', static function ($s) use ($termino): void {
                $s->where('nombre_completo', 'ilike', $termino)->orWhere('numero_socio', 'ilike', $termino);
            });
        }

        $limitePorVencer = Carbon::parse($hoy)->addDays(7)->toDateString();
        $baseConteo = clone $query;
        $conteos = [
            'vigentes' => (clone $baseConteo)->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)->count(),
            'por_vencer' => (clone $baseConteo)->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)->where('fin_exclusivo', '<=', $limitePorVencer)->count(),
            'con_saldo' => (clone $baseConteo)->whereNull('cancelado_en')->conSaldo(true)->count(),
            'pausadas' => (clone $baseConteo)->whereNull('cancelado_en')->whereHas('pausas', fn ($q) => $q->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy))->count(),
            'programadas' => (clone $baseConteo)->whereNull('cancelado_en')->where('fecha_inicio', '>', $hoy)->count(),
            'vencidas' => (clone $baseConteo)->whereNull('cancelado_en')->where('fin_exclusivo', '<=', $hoy)->count(),
            'canceladas' => (clone $baseConteo)->whereNotNull('cancelado_en')->count(),
            'todas' => (clone $baseConteo)->count(),
        ];

        $estado = $request->string('estado', 'vigentes')->toString();
        if ($estado === 'vigentes') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy);
        } elseif ($estado === 'por_vencer') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy)->sinPausa($hoy)->where('fin_exclusivo', '<=', $limitePorVencer);
        } elseif ($estado === 'con_saldo') {
            $query->whereNull('cancelado_en')->conSaldo(true);
        } elseif ($estado === 'programadas') {
            $query->whereNull('cancelado_en')->where('fecha_inicio', '>', $hoy);
        } elseif ($estado === 'pausadas') {
            $query->whereNull('cancelado_en')->whereHas('pausas', fn ($q) => $q->where('fecha_inicio', '<=', $hoy)->where('fin_exclusivo', '>', $hoy));
        } elseif ($estado === 'vencidas') {
            $query->whereNull('cancelado_en')->where('fin_exclusivo', '<=', $hoy);
        } elseif ($estado === 'canceladas') {
            $query->whereNotNull('cancelado_en');
        }

        $turnosAbiertos = TurnoCaja::with('puntoVenta')
            ->where('organizacion_id', $organizacionId)
            ->whereNull('cerrado_en')
            ->tap(fn ($q) => $this->aplicarFiltroSedesPermitidas($request, $q))
            ->get();

        return view('membresias.index', [
            'membresias' => $query->orderByDesc('id')->paginate(15)->withQueryString(),
            'conteos' => $conteos,
            'socioSeleccionado' => Socio::where('organizacion_id', $organizacionId)->whereNull('desactivado_en')->find((int) $request->old('socio_id')),
            'promociones' => DB::table('promociones')->where('organizacion_id', $organizacionId)
                ->whereNull('retirada_en')->where('hasta', '>=', $hoy)->orderBy('desde')->get(),
            'planes' => Plan::where('organizacion_id', $organizacionId)->whereNull('retirado_en')->orderBy('id')->get(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'sedeActivaId' => $request->attributes->get('sede_activa_id'),
            'turnosAbiertos' => $turnosAbiertos,
            'hoy' => $hoy,
            'politica' => PoliticaMembresias::consultar($organizacionId),
            'editaPolitica' => $actor->cubrePermiso('precios.cambiar'),
            'filtros' => [
                'estado' => $estado,
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }

    public function store(RegistrarMembresiaRequest $request, MembresiaService $servicio, PagoService $pagos): RedirectResponse
    {
        $datos = $request->validated();
        $actor = $request->attributes->get('personal_actual');
        $cobrarAhora = $request->boolean('cobrar_ahora');

        $turno = null;
        if ($cobrarAhora) {
            $this->autorizarFuncionPlan($request, 'pagos');
            $turno = TurnoCaja::with('puntoVenta')
                ->where('organizacion_id', $actor->organizacion_id)
                ->findOrFail((int) $datos['turno_caja_id']);
            $this->autorizarPermiso($request, 'membresias.cobrar', (int) $turno->sede_id, (int) $turno->puntoVenta->area_id);
        }

        $claveBase = trim((string) ($datos['clave_solicitud'] ?? ''));
        if ($claveBase === '') {
            $claveBase = Str::uuid()->toString();
        }
        $datos['clave_solicitud'] = $claveBase;

        [$m, $nueva, $pago] = DB::transaction(static function () use ($actor, $datos, $cobrarAhora, $turno, $claveBase, $servicio, $pagos): array {
            [$m, $nueva] = $servicio->registrar($actor, $datos);
            $pago = null;

            if ($cobrarAhora && $turno !== null) {
                $importeCentimos = isset($datos['importe_centimos'])
                    ? (int) $datos['importe_centimos']
                    : (isset($datos['monto_abono']) && $datos['monto_abono'] !== ''
                        ? (int) round((float) $datos['monto_abono'] * 100)
                        : (int) $m->precio_centimos);

                $clavePago = strlen($claveBase) <= 115
                    ? $claveBase.':pago'
                    : substr(hash('sha256', $claveBase), 0, 32).':pago';

                $pago = $pagos->cobrar($actor, $turno, [
                    'membresia_id' => $m->id,
                    'abono' => true,
                    'importe_centimos' => $importeCentimos,
                    'metodo' => $datos['metodo_pago'],
                    'referencia' => $datos['referencia_pago'] ?? null,
                    'clave_solicitud' => $clavePago,
                ]);
            }

            return [$m, $nueva, $pago];
        }, 3);

        $mensaje = "Membresía asignada a {$m->socio->nombre_completo} hasta el ".$m->fin_exclusivo->copy()->subDay()->format('d/m/Y').'.';

        if ($m->matricula_centimos > 0) {
            $mensaje .= ' Total '.Dinero::formato($m->precio_centimos).' con matrícula de '.Dinero::formato($m->matricula_centimos).'.';
        }

        if ($pago !== null) {
            $mensaje .= ' Cobro registrado por '.Dinero::formato($pago->importe_centimos).'.';
        }

        $volver = trim((string) ($datos['volver'] ?? ''));
        if ($volver === 'membresias') {
            return redirect()->route('membresias.index')->with('exito', $mensaje);
        }
        if ($volver === 'socios' || str_contains(url()->previous(), '/qr')) {
            return redirect()->route('socios.index')->with('exito', $mensaje);
        }
        if (preg_match('/^socio:(\d+)$/', $volver, $match)) {
            return redirect()->route('socios.show', (int) $match[1])->with('exito', $mensaje);
        }

        return back()->with('exito', $mensaje);
    }

    public function cancelar(Request $request, MembresiaService $servicio, int $id): RedirectResponse
    {
        $m = $servicio->cancelar($request->attributes->get('personal_actual'), $id);

        return back()->with('exito', 'Membresía cancelada.');
    }

    public function pausar(Request $request, MembresiaService $servicio, int $id): RedirectResponse
    {
        $datos = $request->validate(['dias' => ['required', 'integer', 'min:1', 'max:3650'], 'motivo' => ['required', 'string', 'max:255']]);
        $m = $servicio->pausar($request->attributes->get('personal_actual'), $id, $datos);

        return back()->with('exito', 'Pausa registrada. Se amplió la vigencia de la membresía.');
    }
}
