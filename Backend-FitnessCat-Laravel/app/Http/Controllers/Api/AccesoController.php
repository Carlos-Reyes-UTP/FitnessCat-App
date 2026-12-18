<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Acceso\Services\AccesoService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccesoController extends Controller
{
    public function __construct(private readonly AccesoService $servicio) {}

    public function aforo(Request $request): JsonResponse
    {
        return response()->json($this->servicio->aforo($request->attributes->get('personal_actual'), $request->integer('sede_id') ?: null));
    }

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'accesos.registrar');

        $datos = $request->validate(['fecha' => ['nullable', 'date_format:Y-m-d'], 'sede_id' => ['nullable', 'integer']]);
        $query = $this->servicio->historial($request->attributes->get('personal_actual'), $request->integer('sede_id') ?: null, $datos['fecha'] ?? null)->with(['socio', 'sede', 'membresia.plan']);

        if ($request->filled('socio_id')) {
            $query->where('socio_id', $request->integer('socio_id'));
        }

        if ($request->filled('resultado')) {
            $query->where('resultado', $request->string('resultado'));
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
            'tipo' => ['sometimes', 'in:entrada,salida'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarPermiso($request, 'accesos.registrar', (int) $data['sede_id']);

        [$registro,$nuevo] = $this->servicio->registrar($personalActual, (int) $data['sede_id'], (int) $data['socio_id'], $data['clave_solicitud'] ?? null, $data['tipo'] ?? 'entrada');

        return response()->json($registro, $nuevo ? 201 : 200);
    }
}
