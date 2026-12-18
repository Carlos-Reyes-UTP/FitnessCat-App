<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Acceso\Services\AccesoService;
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
            return back()->with('ultimo_acceso', [
                'resultado' => 'no_encontrado',
                'mensaje' => $res['mensaje'],
            ]);
        }

        $registro = $res['registro'];

        return back()->with('ultimo_acceso', [
            'resultado' => $registro->tipo === 'salida' ? 'salida' : $registro->resultado,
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
