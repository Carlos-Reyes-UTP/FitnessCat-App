<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class SuscripcionController extends Controller
{
    public function __construct(private readonly SuscripcionService $suscripcionService) {}

    public function ofertas(): JsonResponse
    {
        return response()->json($this->suscripcionService->listarOfertas());
    }

    public function contratos(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        return response()->json($this->suscripcionService->listarContratos(
            $organizacionId,
            $personalActual,
            $this->limitePorPagina($request),
        ));
    }

    public function crearContrato(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);

        $data = $request->validate([
            'modalidad' => ['required', Rule::in(OfertaComercial::MODALIDADES)],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'oferta_inicial_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'inicio_prueba' => ['nullable', 'date'],
            'dias_prueba' => ['nullable', 'integer', 'min:1', 'max:90'],
            'fundador' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['sede_id'])) {
            $this->autorizarSede($request, (int) $data['sede_id']);
        }

        try {
            $contrato = $this->suscripcionService->crearContrato($organizacionId, $data, $this->hoyLima());
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($contrato, 201);
    }

    public function cambioPlan(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()->can('administrar-plataforma'), 403);
        abort_unless($request->attributes->get('personal_actual')->cubrePermiso('suscripcion.gestionar'), 403);
        $contrato = $this->suscripcionService->obtenerContrato((int) $request->attributes->get('organizacion_actual_id'), $id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }
        $datos = $request->validate(['oferta_id' => ['required', 'integer', 'exists:ofertas_comerciales,id']]);
        try {
            $this->suscripcionService->cambiarRenovacion($contrato, (int) $datos['oferta_id'], $request->user()->id, $request->isMethod('delete'));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['oferta_renovacion_id' => $contrato->refresh()->oferta_renovacion_id,
            'inicio_minimo' => $contrato->siguienteInicio()]);
    }

    public function registrarPeriodo(Request $request, int $id): JsonResponse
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
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fin_exclusivo' => ['required', 'date_format:Y-m-d', 'after:fecha_inicio'],
            'dia_facturacion' => ['required', 'integer', 'between:1,31'],
            'comprobante' => ['required', 'string', 'max:120', 'unique:periodos_servicio,comprobante'],
        ]);

        try {
            $periodo = $this->suscripcionService->registrarPeriodo($contrato, $data, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($periodo, 201);
    }

    public function cancelarContrato(Request $request, int $id): JsonResponse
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
            $actualizado = $this->suscripcionService->cancelarContrato(
                $contrato,
                $data['fecha_cancelacion'] ?? null,
                $this->hoyLima(),
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($actualizado);
    }

    public function emitirLicenciaLocal(Request $request, int $id): JsonResponse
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
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($resultado['licencia'], 201);
    }
}
