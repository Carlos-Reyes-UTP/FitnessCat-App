<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GuardarPersonalRequest;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Services\PersonalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PersonalController extends Controller
{
    public function index(Request $request, PersonalService $servicio): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['personal.gestionar', 'roles.gestionar']);

        $query = $servicio->listado($personalActual);

        $personal = $query->orderBy('id')->paginate($this->limitePorPagina($request));

        return response()->json($personal);
    }

    public function store(GuardarPersonalRequest $request, PersonalService $servicio): JsonResponse
    {
        $persona = $servicio->guardar($request->attributes->get('personal_actual'), null, $request->validated(), $this->planTieneFuncion($request, 'roles_por_area'), $request->formularioAnterior());

        return response()->json($persona, 201);
    }

    public function update(GuardarPersonalRequest $request, PersonalService $servicio, int $id): JsonResponse
    {
        $persona = $servicio->guardar($request->attributes->get('personal_actual'), $id, $request->validated(), $this->planTieneFuncion($request, 'roles_por_area'), $request->formularioAnterior());

        return response()->json($persona);
    }

    public function cambiarEstado(Request $request, PersonalService $servicio, int $id): JsonResponse
    {
        $datos = $request->validate(['activo' => ['required', 'boolean']]);
        $persona = $servicio->cambiarEstado($request->attributes->get('personal_actual'), $id, $datos['activo'] ?? null);

        return response()->json($persona);
    }
}
