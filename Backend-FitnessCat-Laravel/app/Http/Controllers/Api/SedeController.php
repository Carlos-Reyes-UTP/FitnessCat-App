<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Services\CuotasService;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Organizacion\Services\OrganizacionSetupService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SedeController extends Controller
{
    public function __construct(private readonly OrganizacionSetupService $setupService) {}

    public function index(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $query = Sede::with(['areas', 'almacenes', 'puntosVenta'])
            ->where('organizacion_id', $organizacionId);

        if (! $personalActual->tieneAccesoATodasLasSedes()) {
            $query->whereIn('id', $personalActual->sedeIdsPermitidas());
        }

        $sedes = $query->orderBy('id')->paginate($this->limitePorPagina($request));

        return response()->json($sedes);
    }

    public function store(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        $this->autorizarPermiso($request, 'roles.gestionar');

        // La gestión de múltiples sedes requiere plan Profesional Cloud (`multiples_sedes`).
        $yaTieneSede = Sede::where('organizacion_id', $organizacionId)->exists();
        if ($yaTieneSede) {
            $this->autorizarFuncionPlan($request, 'multiples_sedes', 'Crear múltiples sedes requiere el plan Profesional Cloud.');
        }

        $data = $request->validate([
            'codigo' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')->where('organizacion_id', $organizacionId),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'zona_horaria' => ['required', 'string', 'max:64'],
        ]);

        $sede = DB::transaction(function () use ($organizacionId, $data): Sede {
            // El trigger PostgreSQL `sede_principal` crea automáticamente el almacén Principal.
            app(CuotasService::class)->exigirCupo($organizacionId, 'sedes', 'puntos_venta');
            $sede = Sede::create([
                'organizacion_id' => $organizacionId,
                'codigo' => strtoupper($data['codigo']),
                'nombre' => $data['nombre'],
                'zona_horaria' => $data['zona_horaria'],
            ]);

            $this->setupService->crearEstructuraInicialSede($organizacionId, $sede->id);

            return $sede->load(['areas', 'almacenes', 'puntosVenta']);
        });

        return response()->json($sede, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $sede = Sede::where('organizacion_id', $organizacionId)->findOrFail($id);
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar'], (int) $sede->id);

        $data = $request->validate([
            'codigo' => [
                'sometimes',
                'required',
                'string',
                'max:20',
                Rule::unique('sedes', 'codigo')
                    ->where('organizacion_id', $organizacionId)
                    ->ignore($sede->id),
            ],
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'zona_horaria' => ['sometimes', 'required', 'string', 'max:64'],
        ]);

        if (isset($data['codigo'])) {
            $data['codigo'] = strtoupper($data['codigo']);
        }

        $sede->update($data);

        return response()->json($sede->fresh(['areas', 'almacenes', 'puntosVenta']));
    }
}
