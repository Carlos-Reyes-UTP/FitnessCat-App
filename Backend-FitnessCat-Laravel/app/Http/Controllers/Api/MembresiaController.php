<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Membresia;
use App\Models\MembresiaSede;
use App\Models\Personal;
use App\Models\Plan;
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

        $query = Membresia::with(['socio', 'plan', 'sede', 'sedesPermitidas'])
            ->where('organizacion_id', $organizacionId);

        if ($request->filled('socio_id')) {
            $query->where('socio_id', $request->integer('socio_id'));
        }

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->boolean('activas', false)) {
            $hoy = now()->toDateString();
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

        $this->autorizarSede($request, (int) $membresia->sede_id);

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
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
            'sede_ids' => ['nullable', 'array', 'min:1'],
            'sede_ids.*' => ['integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
        ]);

        $this->autorizarSede($request, (int) $data['sede_id']);

        foreach ($data['sede_ids'] ?? [] as $sedePermitidaId) {
            $this->autorizarSede($request, (int) $sedePermitidaId);
        }

        // Solo el propietario del gimnasio puede sobrescribir el precio oficial del plan.
        if (isset($data['precio_centimos']) && $personalActual->rol !== 'propietario') {
            return response()->json([
                'message' => 'Solo el propietario puede sobrescribir el precio de la membresía.',
            ], 403);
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

        $fechaInicio = Carbon::parse($data['fecha_inicio'] ?? now()->toDateString())->startOfDay();
        $finExclusivo = $plan->unidad === 'mes'
            ? $fechaInicio->copy()->addMonths($plan->duracion)
            : $fechaInicio->copy()->addDays($plan->duracion);

        $sedesPermitidas = $data['sede_ids'] ?? [$data['sede_id']];

        $membresia = DB::transaction(function () use ($data, $organizacionId, $personalActual, $plan, $fechaInicio, $finExclusivo, $claveSolicitud, $sedesPermitidas) {
            $membresia = Membresia::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $data['sede_id'],
                'socio_id' => $data['socio_id'],
                'plan_id' => $plan->id,
                'personal_id' => $personalActual->id,
                'fecha_inicio' => $fechaInicio->toDateString(),
                'fin_exclusivo' => $finExclusivo->toDateString(),
                'precio_centimos' => $data['precio_centimos'] ?? $plan->precio_centimos,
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
        $this->autorizarSede($request, (int) $membresia->sede_id);

        if ($membresia->cancelado_en !== null) {
            return response()->json(['message' => 'La membresía ya fue cancelada.'], 422);
        }

        $membresia->update(['cancelado_en' => now()]);

        return response()->json($membresia->fresh(['socio', 'plan', 'sede', 'sedesPermitidas']));
    }
}
