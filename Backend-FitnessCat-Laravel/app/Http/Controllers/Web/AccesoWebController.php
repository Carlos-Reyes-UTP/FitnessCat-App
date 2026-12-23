<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Acceso\Services\AccesoService;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccesoWebController extends Controller
{
    public function __construct(private readonly AccesoService $accesoService) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'accesos.registrar');
        $sedesDisponibles = $request->attributes->get('sedes_disponibles', collect());
        $sedeActivaId = $request->attributes->get('sede_activa_id') ?? $sedesDisponibles->first()?->id;

        $actor = $request->attributes->get('personal_actual');
        $sedesDisponibles = $sedesDisponibles->filter(fn ($s) => $actor->tienePermiso('accesos.registrar', $s->id));
        if (! $sedesDisponibles->contains('id', $sedeActivaId)) {
            $sedeActivaId = $sedesDisponibles->first()?->id;
        }
        $query = $this->accesoService->historial($actor, null, $this->hoyLima())->with(['socio', 'sede', 'membresia.plan']);

        return view('acceso.index', [
            'aforo' => $this->accesoService->aforo($actor),
            'recientes' => $query->orderByDesc('ocurrido_en')->limit(12)->get(),
            'sedes' => $sedesDisponibles,
            'sedeActivaId' => $sedeActivaId ? (int) $sedeActivaId : null,
        ]);
    }

    public function registrar(Request $request): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'tipo' => ['sometimes', 'in:entrada,salida'],
            'busqueda' => ['required', 'string', 'max:120'],
        ]);

        $this->autorizarPermiso($request, 'accesos.registrar', (int) $data['sede_id']);

        $res = $this->accesoService->registrarPorBusqueda(
            $personalActual,
            (int) $data['sede_id'],
            $data['busqueda'],
            $data['clave_solicitud'] ?? null,
            $data['tipo'] ?? 'entrada',
        );

        if (! $res['encontrado']) {
            return redirect()->route('acceso.index')->with('ultimo_acceso', [
                'resultado' => 'no_encontrado',
                'mensaje' => $res['mensaje'],
            ]);
        }

        $registro = $res['registro'];

        $saldoCentimos = $registro->membresia_id
            ? max(0, (int) (Membresia::conSaldo()
                ->where('organizacion_id', $organizacionId)
                ->whereKey($registro->membresia_id)
                ->value('saldo_centimos') ?? 0))
            : 0;

        $motivoCodigo = match ($registro->motivo) {
            'Socio desactivado' => 'socio_desactivado',
            'Sin membresía vigente' => 'sin_membresia',
            'Sede no incluida' => 'sede_no_incluida',
            'Membresía pausada' => 'membresia_pausada',
            'El socio ya tiene una entrada abierta' => 'entrada_abierta',
            'Fuera del horario del plan' => 'fuera_horario',
            'Sin sesiones disponibles' => 'sin_sesiones',
            'Saldo vencido de la membresía',
            'Falta el primer abono de la membresía',
            'Abono inferior al mínimo de la membresía' => 'saldo_pendiente',
            default => $registro->motivo ? 'otro' : null,
        };

        return redirect()->route('acceso.index')->with('ultimo_acceso', [
            'resultado' => $registro->tipo === 'salida' ? 'salida' : $registro->resultado,
            'socio_id' => $registro->socio_id,
            'membresia_id' => $registro->membresia_id,
            'saldo_centimos' => $saldoCentimos,
            'motivo_codigo' => $motivoCodigo,
            'socio' => $registro->socio?->nombre_completo,
            'numero_socio' => $registro->socio?->numero_socio,
            'sede' => $registro->sede?->nombre,
            'plan' => $registro->membresia?->plan?->nombre,
            'fin' => $registro->membresia?->fin_exclusivo,
            'motivo' => $registro->motivo,
        ]);
    }

    public function historial(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'accesos.registrar');

        $filtros = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'sede_id' => ['nullable', 'integer']]);
        $query = $this->accesoService->historial($request->attributes->get('personal_actual'), $request->integer('sede_id') ?: null, $filtros['fecha'] ?? null)->with(['socio', 'sede', 'membresia.plan']);
        if ($request->filled('resultado')) {
            $query->where('resultado', $request->string('resultado')->toString());
        }
        if ($request->filled('q')) {
            $termino = '%'.trim($request->string('q')->toString()).'%';
            $query->whereHas('socio', static function ($s) use ($termino): void {
                $s->where('nombre_completo', 'ilike', $termino)->orWhere('numero_socio', 'ilike', $termino);
            });
        }

        return view('acceso.historial', [
            'registros' => $query->orderByDesc('ocurrido_en')->paginate(20)->withQueryString(),
            'sedes' => $request->attributes->get('sedes_disponibles', collect()),
            'filtros' => [
                'fecha' => $request->string('fecha')->toString(),
                'sede_id' => $request->integer('sede_id') ?: '',
                'resultado' => $request->string('resultado')->toString(),
                'q' => $request->string('q')->toString(),
            ],
        ]);
    }
}
