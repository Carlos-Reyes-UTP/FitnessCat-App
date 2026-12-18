<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SuscripcionWebController extends Controller
{
    public function __construct(
        private readonly SuscripcionService $suscripcionService,
        private readonly PlanComercialService $planComercial,
    ) {}

    public function index(Request $request): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $organizacion = Organizacion::with('sedes')->findOrFail($organizacionId);
        $contratos = $this->suscripcionService->listarContratos($organizacionId, $personalActual, 20);
        $ofertasPorModalidad = $this->suscripcionService->listarOfertas()->groupBy('modalidad');
        $sedes = $request->attributes->get('sedes_disponibles', collect());

        return view('suscripcion.index', [
            'organizacion' => $organizacion,
            'contratos' => $contratos,
            'plan' => $this->planComercial->resumen($organizacionId),
            'ofertasPorModalidad' => $ofertasPorModalidad,
            'sedes' => $sedes,
        ]);
    }

    public function crearContrato(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $data = $request->validate([
            'modalidad' => ['required', Rule::in(OfertaComercial::MODALIDADES)],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'oferta_inicial_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'dias_prueba' => ['nullable', 'integer', 'min:1', 'max:90'],
            'fundador' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['sede_id'])) {
            $this->autorizarSede($request, (int) $data['sede_id']);
        }

        try {
            $this->suscripcionService->crearContrato($organizacionId, $data, $this->hoyLima());
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('suscripcion.index')
            ->with('exito', 'Contrato creado correctamente.');
    }

    public function cancelarContrato(Request $request, int $id): RedirectResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        $data = $request->validate([
            'fecha_cancelacion' => ['nullable', 'date', 'after_or_equal:'.$contrato->inicio_prueba->toDateString()],
        ]);

        try {
            $this->suscripcionService->cancelarContrato(
                $contrato,
                $data['fecha_cancelacion'] ?? null,
                $this->hoyLima(),
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('exito', 'Contrato cancelado. Conservarás acceso hasta finalizar el periodo pagado.');
    }

    public function periodos(Request $request, int $id): View
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        $ofertasModalidad = $this->suscripcionService->listarOfertas()->where('modalidad', $contrato->modalidad);

        $hoy = $this->hoyLima();
        $ultimoPeriodo = $contrato->periodos->sortByDesc('fin_exclusivo')->first();
        $periodoActivo = $contrato->periodos->first(
            static fn ($p): bool => $p->fecha_inicio->toDateString() <= $hoy && $p->fin_exclusivo->toDateString() > $hoy
        );

        $proximoInicio = $ultimoPeriodo
            ? $ultimoPeriodo->fin_exclusivo->toDateString()
            : $contrato->fin_prueba_exclusivo->toDateString();
        $proximoFin = Carbon::parse($proximoInicio)->addMonthNoOverflow()->toDateString();

        $ofertaActiva = $periodoActivo?->oferta ?? $contrato->ofertaInicial;
        $estadoVigencia = 'Vencido';
        if ($periodoActivo) {
            $estadoVigencia = 'Activo';
        } elseif (($contrato->fecha_cancelacion === null || $contrato->fecha_cancelacion->toDateString() > $hoy)
            && $contrato->inicio_prueba->toDateString() <= $hoy
            && $contrato->fin_prueba_exclusivo->toDateString() > $hoy) {
            $estadoVigencia = 'En prueba';
        } elseif ($contrato->fecha_cancelacion !== null) {
            $estadoVigencia = 'Cancelado';
        }

        $hasta = $this->suscripcionService->calcularVigenciaHasta($contrato);
        if ($contrato->modalidad === 'nube' && config('fitnesscat.modalidad') === 'nube') {
            $plan = $this->planComercial->resumen($organizacionId);
            $estadoVigencia = match ($plan['estado']) {
                'gracia' => 'Periodo de gracia',
                'solo_lectura' => 'Solo lectura',
                'suspendida' => 'Suscripción suspendida',
                'pendiente' => 'Pendiente de inicio',
                default => $estadoVigencia,
            };
            $hasta = $plan['expira_en'];
            $ofertaActiva = $contrato->periodos->filter(fn ($p) => $p->fecha_inicio->toDateString() <= $hoy)
                ->sortByDesc('fin_exclusivo')->first()?->oferta ?? $contrato->ofertaInicial;
        }

        $ofertaPreseleccionadaId = $request->filled('oferta_id')
            ? $request->integer('oferta_id')
            : ($ofertaActiva?->id ?? $contrato->oferta_inicial_id);

        return view('suscripcion.periodos', [
            'contrato' => $contrato,
            'ofertasModalidad' => $ofertasModalidad,
            'ofertaPreseleccionadaId' => $ofertaPreseleccionadaId,
            'proximoInicio' => $proximoInicio,
            'proximoFin' => $proximoFin,
            'vigenciaActual' => [
                'estado' => $estadoVigencia,
                'hasta' => $hasta,
                'oferta_nombre' => $ofertaActiva?->nombre ?? '—',
            ],
        ]);
    }

    public function registrarPeriodo(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        $data = $request->validate([
            'oferta_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'fecha_inicio' => ['required', 'date'],
            'fin_exclusivo' => ['required', 'date', 'after:fecha_inicio'],
            'dia_facturacion' => ['required', 'integer', 'between:1,31'],
            'comprobante' => ['required', 'string', 'max:120', 'unique:periodos_servicio,comprobante'],
        ]);

        try {
            $this->suscripcionService->registrarPeriodo($contrato, $data, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('suscripcion.periodos', $contrato->id)
            ->with('exito', 'Periodo de servicio registrado correctamente.');
    }

    public function licenciaLocal(Request $request, int $id): View|RedirectResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        if ($contrato->modalidad !== 'local') {
            return redirect()
                ->route('suscripcion.index')
                ->with('error', 'Solo los contratos de modalidad local permiten emitir licencias instalables.');
        }

        return view('suscripcion.licencia', [
            'contrato' => $contrato,
            'licenciaEmitida' => $this->suscripcionService->generarClaveFirmadaParaContrato($contrato),
            'vigenciaHasta' => $this->suscripcionService->calcularVigenciaHasta($contrato),
            'claveRecienEmitida' => session('clave_firmada'),
        ]);
    }

    public function emitirLicenciaLocal(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        $data = $request->validate([
            'identificador_instalacion' => [
                'required',
                'string',
                'max:120',
                Rule::unique('licencias_locales', 'identificador_instalacion')->ignore($contrato->id, 'contrato_id'),
            ],
            'numero_version' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $resultado = $this->suscripcionService->emitirLicenciaLocal(
                $contrato,
                $data['identificador_instalacion'],
                (int) $data['numero_version'],
            );
        } catch (InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('suscripcion.licencia', $contrato->id)
            ->with('exito', 'Licencia local emitida y firmada correctamente.')
            ->with('clave_firmada', $resultado['clave_firmada']);
    }

    public function descargarLicenciaLocal(Request $request, int $id): StreamedResponse|RedirectResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $contrato = $this->suscripcionService->obtenerContrato($organizacionId, $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        $resultado = $this->suscripcionService->generarClaveFirmadaParaContrato($contrato);
        if ($resultado === null) {
            return redirect()
                ->route('suscripcion.licencia', $contrato->id)
                ->with('error', 'Primero debes emitir una licencia local para poder descargarla.');
        }

        $licencia = $resultado['licencia'];
        $nombreArchivo = sprintf(
            'licencia-%s-v%d.lic',
            preg_replace('/[^a-zA-Z0-9._-]/', '-', $licencia->identificador_instalacion),
            $licencia->numero_version
        );

        return response()->streamDownload(static function () use ($resultado): void {
            echo $resultado['clave_firmada'].PHP_EOL;
        }, $nombreArchivo, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
