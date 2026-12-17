<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Inventario\RegistrarMovimientoRequest;
use App\Modules\Inventario\Services\InventarioService;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class InventarioController extends Controller
{
    public function __construct(private readonly InventarioService $inventarioService) {}

    public function existencias(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);

        if ($request->boolean('bajo_minimo', false)) {
            $this->autorizarFuncionPlan($request, 'bajo_inventario', 'Las alertas de stock mínimo requieren el plan Plus o Profesional.');
        }

        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesPermitidas = $personalActual->tieneAccesoATodasLasSedes()
            ? null
            : $personalActual->sedeIdsPermitidas();

        $existencias = $this->inventarioService->listarExistencias(
            $organizacionId,
            $sedesPermitidas,
            [
                'sede_id' => $sedeId,
                'almacen_id' => $request->filled('almacen_id') ? $request->integer('almacen_id') : null,
                'producto_id' => $request->filled('producto_id') ? $request->integer('producto_id') : null,
                'bajo_minimo' => $request->boolean('bajo_minimo', false),
            ],
            $this->limitePorPagina($request),
        );

        return response()->json($existencias);
    }

    public function movimientos(Request $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);
        $this->autorizarFuncionPlan($request, 'movimientos_detallados', 'La consulta detallada de movimientos requiere el plan Plus o Profesional.');

        $sedeId = $request->filled('sede_id') ? $request->integer('sede_id') : null;
        if ($sedeId !== null) {
            $this->autorizarSede($request, $sedeId);
        }

        $sedesPermitidas = $personalActual->tieneAccesoATodasLasSedes()
            ? null
            : $personalActual->sedeIdsPermitidas();

        $movimientos = $this->inventarioService->listarMovimientos(
            $organizacionId,
            $sedesPermitidas,
            [
                'sede_id' => $sedeId,
                'almacen_id' => $request->filled('almacen_id') ? $request->integer('almacen_id') : null,
                'producto_id' => $request->filled('producto_id') ? $request->integer('producto_id') : null,
                'tipo' => $request->filled('tipo') ? $request->string('tipo')->toString() : null,
            ],
            $this->limitePorPagina($request),
        );

        return response()->json($movimientos);
    }

    public function registrarMovimiento(RegistrarMovimientoRequest $request): JsonResponse
    {
        $organizacionId = (int) $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validated();
        $sedeId = (int) $data['sede_id'];
        $this->autorizarPermiso($request, 'inventario.ingresar', $sedeId);

        try {
            $resultado = $this->inventarioService->registrarMovimientoManual($organizacionId, $personalActual, $data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        if ($resultado['idempotente']) {
            $this->autorizarPermiso($request, 'inventario.ingresar', (int) $resultado['movimiento']->sede_id);

            return response()->json($resultado['movimiento']);
        }

        return response()->json([
            'movimiento' => $resultado['movimiento'],
            'existencia' => $resultado['existencia'],
        ], 201);
    }
}
