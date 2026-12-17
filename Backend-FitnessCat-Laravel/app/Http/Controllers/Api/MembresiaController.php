<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\MembresiaSede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Membresias\Models\Plan;
use App\Modules\Socios\Models\Socio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MembresiaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados']);

        $query = Membresia::with(['socio', 'plan', 'sede', 'sedesPermitidas'])
            ->where('organizacion_id', $organizacionId);

        if ($request->filled('socio_id')) {
            $query->where('socio_id', $request->integer('socio_id'));
        }

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->boolean('activas', false)) {
            $hoy = $this->hoyLima();
            $query->whereNull('cancelado_en')
                ->where('fecha_inicio', '<=', $hoy)
                ->where('fin_exclusivo', '>', $hoy);
        }

        return response()->json($query->orderByDesc('id')->paginate($this->limitePorPagina($request)));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $membresia = Membresia::with(['socio', 'plan', 'sede', 'sedesPermitidas'])
            ->where('organizacion_id', $organizacionId)
            ->findOrFail($id);

        $this->autorizarAlgunPermiso($request, ['membresias.renovar', 'membresias.cobrar', 'socios.asignados'], (int) $membresia->sede_id);

        return response()->json($membresia);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['required', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'plan_id' => ['required', 'integer', Rule::exists('planes', 'id')->where('organizacion_id', $organizacionId)],
            'fecha_inicio' => ['nullable', 'date'],
            'precio_centimos' => ['nullable', 'integer', 'min:0'],
            'periodos' => ['nullable', 'integer', 'min:1', 'max:36'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'sede_ids' => ['nullable', 'array', 'min:1'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $this->autorizarPermiso($request, 'membresias.renovar', (int) $data['sede_id']);

        foreach ($data['sede_ids'] ?? [] as $sedePermitidaId) {
            $this->autorizarSede($request, (int) $sedePermitidaId);
        }

        // Sobrescribir el precio oficial del plan requiere el permiso `precios.cambiar`.
        if (isset($data['precio_centimos'])) {
            $this->autorizarPermiso($request, 'precios.cambiar', (int) $data['sede_id']);
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = Membresia::with(['socio', 'plan', 'sede', 'sedesPermitidas'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        $plan = Plan::where('organizacion_id', $organizacionId)->findOrFail($data['plan_id']);
        if ($plan->retirado_en !== null) {
            return response()->json(['message' => 'El plan seleccionado está retirado.'], 422);
        }

        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($data['socio_id']);
        if ($socio->desactivado_en !== null) {
            return response()->json(['message' => 'No se puede registrar una membresía a un socio desactivado.'], 422);
        }

        // Un mismo pago puede cubrir varios periodos del plan (p. ej. 3 meses = 3 periodos de 1 mes).
        $periodos = (int) ($data['periodos'] ?? 1);
        $duracionTotal = $plan->duracion * $periodos;
        $precioTotal = $plan->precio_centimos * $periodos;

        // Fin de la última membresía vigente o futura (no cancelada) del socio.
        $hoy = $this->hoyLima();
        $ultimoFin = Membresia::where('organizacion_id', $organizacionId)
            ->where('socio_id', $socio->id)
            ->whereNull('cancelado_en')
            ->where('fin_exclusivo', '>', $hoy)
            ->max('fin_exclusivo');

        if (isset($data['fecha_inicio'])) {
            $fechaInicio = Carbon::parse($data['fecha_inicio'])->startOfDay();
        } else {
            // Sin fecha explícita: se acumula sobre la membresía actual (los días restantes se conservan)
            // y, si no hay ninguna vigente, empieza hoy (hora de Lima).
            $fechaInicio = Carbon::parse($ultimoFin && $ultimoFin > $hoy ? $ultimoFin : $hoy)->startOfDay();
        }

        $finExclusivo = $plan->unidad === 'mes'
            ? $fechaInicio->copy()->addMonths($duracionTotal)
            : $fechaInicio->copy()->addDays($duracionTotal);

        $solapada = Membresia::where('organizacion_id', $organizacionId)
            ->where('socio_id', $socio->id)
            ->whereNull('cancelado_en')
            ->where('fecha_inicio', '<', $finExclusivo->toDateString())
            ->where('fin_exclusivo', '>', $fechaInicio->toDateString())
            ->exists();

        if ($solapada) {
            return response()->json([
                'message' => 'La membresía se solapa con otra vigente del socio. Omite fecha_inicio para acumularla desde '.($ultimoFin ?? $hoy).'.',
            ], 422);
        }

        $sedesPermitidas = $data['sede_ids'] ?? [$data['sede_id']];

        $membresia = DB::transaction(function () use ($data, $organizacionId, $personalActual, $plan, $fechaInicio, $finExclusivo, $claveSolicitud, $sedesPermitidas, $precioTotal) {
            $membresia = Membresia::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $data['sede_id'],
                'socio_id' => $data['socio_id'],
                'plan_id' => $plan->id,
                'personal_id' => $personalActual->id,
                'fecha_inicio' => $fechaInicio->toDateString(),
                'fin_exclusivo' => $finExclusivo->toDateString(),
                'precio_centimos' => $data['precio_centimos'] ?? $precioTotal,
                'registrado_en' => now(),
                'clave_solicitud' => $claveSolicitud,
            ]);

            foreach (array_unique($sedesPermitidas) as $sedeId) {
                MembresiaSede::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'membresia_id' => $membresia->id,
                ]);
            }

            return $membresia->load(['socio', 'plan', 'sede', 'sedesPermitidas']);
        });

        return response()->json($membresia, 201);
    }

    public function cancelar(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $membresia = Membresia::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarPermiso($request, 'membresias.renovar', (int) $membresia->sede_id);

        if ($membresia->cancelado_en !== null) {
            return response()->json(['message' => 'La membresía ya fue cancelada.'], 422);
        }

        $membresia->update(['cancelado_en' => now()]);

        return response()->json($membresia->fresh(['socio', 'plan', 'sede', 'sedesPermitidas']));
    }
}
