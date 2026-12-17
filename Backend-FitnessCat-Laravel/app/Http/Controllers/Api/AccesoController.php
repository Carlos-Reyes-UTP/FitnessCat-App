<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\MembresiaSede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Socios\Models\Socio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AccesoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'accesos.registrar');

        $query = RegistroAcceso::with(['socio', 'sede', 'membresia.plan'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('socio_id')) {
            $query->where('socio_id', $request->integer('socio_id'));
        }

        if ($request->filled('resultado')) {
            $query->where('resultado', $request->string('resultado'));
        }

        if ($request->filled('fecha')) {
            $query->whereDate('ocurrido_en', $request->string('fecha'));
        }

        return response()->json($query->orderByDesc('ocurrido_en')->paginate($this->limitePorPagina($request)));
    }

    public function registrar(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'socio_id' => ['required', 'integer', Rule::exists('socios', 'id')->where('organizacion_id', $organizacionId)],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarPermiso($request, 'accesos.registrar', (int) $data['sede_id']);

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = RegistroAcceso::with(['socio', 'sede', 'membresia'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        $socio = Socio::where('organizacion_id', $organizacionId)->findOrFail($data['socio_id']);
        $hoy = $this->hoyLima();

        $resultado = 'permitido';
        $motivo = null;
        $membresiaId = null;

        if ($socio->desactivado_en !== null) {
            $resultado = 'rechazado';
            $motivo = 'Socio desactivado';
        } else {
            $membresia = Membresia::where('organizacion_id', $organizacionId)
                ->where('socio_id', $socio->id)
                ->whereNull('cancelado_en')
                ->where('fecha_inicio', '<=', $hoy)
                ->where('fin_exclusivo', '>', $hoy)
                ->orderByDesc('fin_exclusivo')
                ->first();

            if (! $membresia) {
                $resultado = 'rechazado';
                $motivo = 'Sin membresía vigente';
            } else {
                $membresiaId = $membresia->id;
                $sedeIncluida = MembresiaSede::where('organizacion_id', $organizacionId)
                    ->where('membresia_id', $membresia->id)
                    ->where('sede_id', $data['sede_id'])
                    ->exists();

                if (! $sedeIncluida) {
                    $resultado = 'rechazado';
                    $motivo = 'Sede no incluida';
                }
            }
        }

        $registro = RegistroAcceso::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $data['sede_id'],
            'personal_id' => $personalActual->id,
            'socio_id' => $socio->id,
            'membresia_id' => $membresiaId,
            'ocurrido_en' => now(),
            'clave_solicitud' => $claveSolicitud,
            'resultado' => $resultado,
            'motivo' => $motivo,
        ]);

        return response()->json($registro->load(['socio', 'sede', 'membresia']), 201);
    }
}
