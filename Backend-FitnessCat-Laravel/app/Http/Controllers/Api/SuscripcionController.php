<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\LicenciaLocal;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Models\PeriodoServicio;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class SuscripcionController extends Controller
{
    public function ofertas(): JsonResponse
    {
        $ofertas = OfertaComercial::with('funciones')
            ->orderBy('modalidad')
            ->orderBy('mensualidad_centimos')
            ->get();

        return response()->json($ofertas);
    }

    public function contratos(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarPermiso($request, 'suscripcion.gestionar');

        $query = ContratoServicio::with(['sede', 'ofertaInicial.funciones', 'periodos', 'licenciaLocal'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $sedesPermitidas = $personalActual->sedeIdsPermitidas();
            $query->where(static function ($q) use ($sedesPermitidas): void {
                $q->whereNull('sede_id')
                    ->orWhereIn('sede_id', $sedesPermitidas);
            });
        }

        $contratos = $query->orderByDesc('id')->paginate($this->limitePorPagina($request));

        return response()->json($contratos);
    }

    public function crearContrato(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'suscripcion.gestionar');

        $data = $request->validate([
            'modalidad' => ['required', Rule::in(OfertaComercial::MODALIDADES)],
            'sede_id' => ['nullable', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'oferta_inicial_id' => ['required', 'integer', 'exists:ofertas_comerciales,id'],
            'inicio_prueba' => ['nullable', 'date'],
            'dias_prueba' => ['nullable', 'integer', 'min:1', 'max:90'],
            'fundador' => ['nullable', 'boolean'],
        ]);

        if ($data['modalidad'] === 'local' && empty($data['sede_id'])) {
            return response()->json(['message' => 'La modalidad local requiere sede_id.'], 422);
        }

        if ($data['modalidad'] === 'nube' && ! empty($data['sede_id'])) {
            return response()->json(['message' => 'La modalidad nube no debe incluir sede_id.'], 422);
        }

        if (! empty($data['sede_id'])) {
            $this->autorizarSede($request, (int) $data['sede_id']);
        }

        $oferta = OfertaComercial::findOrFail($data['oferta_inicial_id']);
        if ($oferta->modalidad !== $data['modalidad']) {
            return response()->json(['message' => 'La oferta seleccionada no coincide con la modalidad del contrato.'], 422);
        }

        // Unicidad del diccionario: un contrato en nube por organización y un contrato local por sede.
        $yaExiste = ContratoServicio::where('organizacion_id', $organizacionId)
            ->where('modalidad', $data['modalidad'])
            ->when(
                $data['modalidad'] === 'local',
                static fn ($q) => $q->where('sede_id', $data['sede_id'])
            )
            ->exists();

        if ($yaExiste) {
            return response()->json([
                'message' => $data['modalidad'] === 'nube'
                    ? 'La organización ya tiene un contrato en la nube.'
                    : 'La sede ya tiene un contrato local.',
            ], 422);
        }

        $fundador = ($data['modalidad'] === 'nube' && ! empty($data['fundador'])) ? 1 : 0;
        $inicioPrueba = Carbon::parse($data['inicio_prueba'] ?? $this->hoyLima());
        $finPruebaExclusivo = $inicioPrueba->copy()->addDays($data['dias_prueba'] ?? 14);

        $contrato = ContratoServicio::create([
            'organizacion_id' => $organizacionId,
            'modalidad' => $data['modalidad'],
            'sede_id' => $data['sede_id'] ?? null,
            'oferta_inicial_id' => $oferta->id,
            'inicio_prueba' => $inicioPrueba->toDateString(),
            'fin_prueba_exclusivo' => $finPruebaExclusivo->toDateString(),
            'fundador' => $fundador,
        ]);

        return response()->json($contrato->load(['sede', 'ofertaInicial.funciones']), 201);
    }

    public function registrarPeriodo(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'suscripcion.gestionar');
        $contrato = ContratoServicio::where('organizacion_id', $organizacionId)->findOrFail($id);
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

        $oferta = OfertaComercial::findOrFail($data['oferta_id']);
        if ($oferta->modalidad !== $contrato->modalidad) {
            return response()->json(['message' => 'La oferta no corresponde a la modalidad del contrato.'], 422);
        }

        // Los periodos de un mismo contrato no pueden solaparse.
        $solapado = PeriodoServicio::where('contrato_id', $contrato->id)
            ->where('fecha_inicio', '<', $data['fin_exclusivo'])
            ->where('fin_exclusivo', '>', $data['fecha_inicio'])
            ->exists();

        if ($solapado) {
            $ultimoFin = PeriodoServicio::where('contrato_id', $contrato->id)->max('fin_exclusivo');

            return response()->json([
                'message' => 'El periodo se solapa con otro ya registrado. El siguiente periodo libre empieza el '.$ultimoFin.'.',
            ], 422);
        }

        // Los importes de suscripción se toman exclusivamente de la oferta oficial en servidor.
        $periodo = PeriodoServicio::create([
            'contrato_id' => $contrato->id,
            'modalidad' => $contrato->modalidad,
            'oferta_id' => $oferta->id,
            'fecha_inicio' => $data['fecha_inicio'],
            'fin_exclusivo' => $data['fin_exclusivo'],
            'dia_facturacion' => $data['dia_facturacion'],
            'alta_centimos' => $oferta->alta_centimos,
            'cuota_centimos' => $oferta->mensualidad_centimos,
            'moneda' => $oferta->moneda,
            'comprobante' => trim($data['comprobante']),
            'registrado_por' => $request->user()->id,
            'registrado_en' => now()->toDateTimeString(),
        ]);

        return response()->json($periodo, 201);
    }

    public function cancelarContrato(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'suscripcion.gestionar');
        $contrato = ContratoServicio::where('organizacion_id', $organizacionId)->findOrFail($id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        if ($contrato->fecha_cancelacion !== null) {
            return response()->json(['message' => 'El contrato ya tiene una cancelación registrada.'], 422);
        }

        $data = $request->validate([
            'fecha_cancelacion' => ['nullable', 'date', 'after_or_equal:'.$contrato->inicio_prueba->toDateString()],
        ]);

        // Solo deja de renovarse: los meses ya pagados (periodos_servicio) se conservan.
        $contrato->update([
            'fecha_cancelacion' => $data['fecha_cancelacion'] ?? $this->hoyLima(),
        ]);

        return response()->json($contrato->fresh(['sede', 'ofertaInicial.funciones', 'periodos', 'licenciaLocal']));
    }

    public function emitirLicenciaLocal(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'suscripcion.gestionar');
        $contrato = ContratoServicio::where('organizacion_id', $organizacionId)->findOrFail($id);
        if ($contrato->sede_id !== null) {
            $this->autorizarSede($request, (int) $contrato->sede_id);
        }

        if ($contrato->modalidad !== 'local') {
            return response()->json(['message' => 'Solo los contratos locales emiten licencia local.'], 422);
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

        $licencia = LicenciaLocal::updateOrCreate(
            ['contrato_id' => $contrato->id],
            [
                'modalidad' => 'local',
                'identificador_instalacion' => trim($data['identificador_instalacion']),
                'numero_version' => $data['numero_version'],
                'emitida_en' => now()->toDateTimeString(),
            ]
        );

        return response()->json($licencia, 201);
    }
}
