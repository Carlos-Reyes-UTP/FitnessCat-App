<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Personal\Models\Personal;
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
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);

        if ($request->boolean('bajo_minimo', false)) {
            $this->autorizarFuncionPlan($request, 'bajo_inventario', 'Las alertas de stock mínimo requieren el plan Plus o Profesional.');
        }

        $query = Existencia::with(['sede', 'almacen', 'producto.categoria'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('almacen_id')) {
            $query->where('almacen_id', $request->integer('almacen_id'));
        }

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
        $this->autorizarAlgunPermiso($request, ['inventario.ver', 'inventario.ingresar']);
        $this->autorizarFuncionPlan($request, 'movimientos_detallados', 'La consulta detallada de movimientos requiere el plan Plus o Profesional.');

        $query = MovimientoInventario::with(['sede', 'almacen', 'producto'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarFiltroSedesPermitidas($request, $query);

        if ($request->filled('almacen_id')) {
            $query->where('almacen_id', $request->integer('almacen_id'));
        }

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
            'almacen_id' => ['nullable', 'integer', Rule::exists('almacenes', 'id')->where('organizacion_id', $organizacionId)],
            'producto_id' => ['required', 'integer', Rule::exists('productos', 'id')->where('organizacion_id', $organizacionId)],
            'tipo' => ['required', Rule::in(MovimientoInventario::TIPOS_MANUALES)],
            'variacion' => ['required', 'integer', 'not_in:0'],
            'minimo' => ['nullable', 'integer', 'min:0'],
            'fecha_vencimiento' => ['nullable', 'date'],
            'nota' => ['nullable', 'string', 'max:500'],
            'clave_solicitud' => ['nullable', 'string', 'max:120'],
        ]);

        $sedeId = (int) $data['sede_id'];
        $this->autorizarPermiso($request, 'inventario.ingresar', $sedeId);

        // Si no se envía almacen_id, usa el almacén Principal de la sede.
        $almacen = isset($data['almacen_id'])
            ? Almacen::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->findOrFail($data['almacen_id'])
            : Almacen::where('organizacion_id', $organizacionId)->where('sede_id', $sedeId)->where('es_principal', true)->firstOrFail();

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

        $existente = MovimientoInventario::with(['sede', 'almacen', 'producto'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            $this->autorizarPermiso($request, 'inventario.ingresar', (int) $existente->sede_id);

            return response()->json($existente);
        }

        $resultado = DB::transaction(function () use ($data, $organizacionId, $sedeId, $almacen, $personalActual, $claveSolicitud) {
            $existencia = Existencia::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->where('almacen_id', $almacen->id)
                ->where('producto_id', $data['producto_id'])
                ->lockForUpdate()
                ->first();

            if (! $existencia) {
                if ($data['variacion'] < 0) {
                    abort(422, 'No existe stock suficiente para realizar esta salida.');
                }

                $existencia = Existencia::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'almacen_id' => $almacen->id,
                    'producto_id' => $data['producto_id'],
                    'cantidad' => $data['variacion'],
                    'minimo' => $data['minimo'] ?? 0,
                    'fecha_vencimiento' => $data['fecha_vencimiento'] ?? null,
                ]);
            } else {
                $nuevaCantidad = $existencia->cantidad + $data['variacion'];
                if ($nuevaCantidad < 0) {
                    abort(422, 'Stock insuficiente en el almacén seleccionado.');
                }

                $existencia->cantidad = $nuevaCantidad;
                if (isset($data['minimo'])) {
                    $existencia->minimo = $data['minimo'];
                }
                if (array_key_exists('fecha_vencimiento', $data)) {
                    $existencia->fecha_vencimiento = $data['fecha_vencimiento'];
                }
                $existencia->save();
            }

            $movimiento = MovimientoInventario::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $sedeId,
                'personal_id' => $personalActual->id,
                'producto_id' => $data['producto_id'],
                'almacen_id' => $almacen->id,
                'detalle_venta_id' => null,
                'variacion' => $data['variacion'],
                'tipo' => $data['tipo'],
                'ocurrido_en' => now(),
                'nota' => $data['nota'] ?? null,
                'clave_solicitud' => $claveSolicitud,
            ]);

            return [
                'movimiento' => $movimiento->load(['sede', 'almacen', 'producto']),
                'existencia' => $existencia,
            ];
        });

        return response()->json($resultado, 201);
    }
}
