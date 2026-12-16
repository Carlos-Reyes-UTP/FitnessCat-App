<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Existencia;
use App\Models\Lote;
use App\Models\MovimientoInventario;
use App\Models\Personal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    public function existencias(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = Existencia::with(['sede', 'producto', 'lote'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('producto_id')) {
            $query->where('producto_id', $request->integer('producto_id'));
        }

        if ($request->boolean('bajo_minimo', false)) {
            $query->whereColumn('cantidad', '<=', 'minimo');
        }

        return response()->json($query->orderBy('id')->paginate($this->limitePorPagina($request)));
    }

    public function movimientos(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');

        $query = MovimientoInventario::with(['sede', 'producto', 'lote'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('producto_id')) {
            $query->where('producto_id', $request->integer('producto_id'));
        }

        if ($request->filled('tipo')) {
            $query->where('tipo', $request->string('tipo'));
        }

        return response()->json($query->orderByDesc('ocurrido_en')->paginate($this->limitePorPagina($request)));
    }

    public function registrarMovimiento(Request $request): JsonResponse
    {
        $organizacionId = $request->attributes->get('organizacion_actual_id');
        /** @var Personal $personalActual */
        $personalActual = $request->attributes->get('personal_actual');

        $data = $request->validate([
            'sede_id' => ['required', 'integer', Rule::exists('sedes', 'id')->where('organizacion_id', $organizacionId)],
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'lote_id' => ['required', 'integer', Rule::exists('lotes', 'id')->where('organizacion_id', $organizacionId)],
            'tipo' => ['required', Rule::in(MovimientoInventario::TIPOS_MANUALES)],
            'variacion' => ['required', 'integer', 'not_in:0'],
            'minimo' => ['nullable', 'integer', 'min:0'],
            'nota' => ['nullable', 'string', 'max:500'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $this->autorizarSede($request, (int) $data['sede_id']);

        // Validar que el lote pertenezca al producto
        Lote::where('organizacion_id', $organizacionId)
            ->where('producto_id', $data['producto_id'])
            ->findOrFail($data['lote_id']);

        if (in_array($data['tipo'], ['apertura', 'ingreso'], true) && $data['variacion'] <= 0) {
            return response()->json(['message' => 'La variación para apertura o ingreso debe ser positiva.'], 422);
        }

        if ($data['tipo'] === 'merma' && $data['variacion'] >= 0) {
            return response()->json(['message' => 'La variación para merma debe ser negativa.'], 422);
        }

        if ($data['tipo'] === 'ajuste' && empty(trim((string) ($data['nota'] ?? '')))) {
            return response()->json(['message' => 'La nota es obligatoria para movimientos de ajuste.'], 422);
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));

        $existente = MovimientoInventario::with(['sede', 'producto', 'lote'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarSede($request, (int) $existente->sede_id);

            return response()->json($existente);
        }

        $resultado = DB::transaction(function () use ($data, $organizacionId, $personalActual, $claveSolicitud) {
            $existencia = Existencia::where('organizacion_id', $organizacionId)
                ->where('sede_id', $data['sede_id'])
                ->where('producto_id', $data['producto_id'])
                ->where('lote_id', $data['lote_id'])
                ->lockForUpdate()
                ->first();

            if (! $existencia) {
                if ($data['variacion'] < 0) {
                    abort(422, 'No existe stock suficiente para realizar esta salida.');
                }

                $existencia = Existencia::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $data['sede_id'],
                    'producto_id' => $data['producto_id'],
                    'lote_id' => $data['lote_id'],
                    'cantidad' => $data['variacion'],
                    'minimo' => $data['minimo'] ?? 0,
                ]);
            } else {
                $nuevaCantidad = $existencia->cantidad + $data['variacion'];
                if ($nuevaCantidad < 0) {
                    abort(422, 'Stock insuficiente en el lote seleccionado.');
                }

                $existencia->cantidad = $nuevaCantidad;
                if (isset($data['minimo'])) {
                    $existencia->minimo = $data['minimo'];
                }
                $existencia->save();
            }

            $movimiento = MovimientoInventario::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $data['sede_id'],
                'personal_id' => $personalActual->id,
                'producto_id' => $data['producto_id'],
                'lote_id' => $data['lote_id'],
                'detalle_venta_id' => null,
                'variacion' => $data['variacion'],
                'tipo' => $data['tipo'],
                'ocurrido_en' => now(),
                'nota' => $data['nota'] ?? null,
                'clave_solicitud' => $claveSolicitud,
            ]);

            return [
                'movimiento' => $movimiento->load(['sede', 'producto', 'lote']),
                'existencia' => $existencia,
            ];
        });

        return response()->json($resultado, 201);
    }
}
