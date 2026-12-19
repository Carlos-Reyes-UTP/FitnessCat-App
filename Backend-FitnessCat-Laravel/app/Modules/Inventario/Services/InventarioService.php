<?php

namespace App\Modules\Inventario\Services;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Existencia;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Personal\Models\Personal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class InventarioService
{
    /**
     * Lista existencias paginadas filtradas por organización, sedes permitidas y criterios de búsqueda.
     *
     * @param  list<int>|null  $sedesPermitidas
     * @param  array<string, mixed>  $filtros
     */
    public function listarExistencias(int $organizacionId, ?array $sedesPermitidas, array $filtros, int $porPagina): LengthAwarePaginator
    {
        $query = Existencia::with(['sede', 'almacen', 'producto.categoria'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarAlcanceSedes($query, $sedesPermitidas, isset($filtros['sede_id']) && $filtros['sede_id'] !== '' ? (int) $filtros['sede_id'] : null);

        if (! empty($filtros['almacen_id'])) {
            $query->where('almacen_id', (int) $filtros['almacen_id']);
        }

        if (! empty($filtros['producto_id'])) {
            $query->where('producto_id', (int) $filtros['producto_id']);
        }

        if (! empty($filtros['categoria_id'])) {
            $categoriaId = (int) $filtros['categoria_id'];
            $query->whereHas('producto', static function (Builder $q) use ($categoriaId): void {
                $q->where('categoria_id', $categoriaId);
            });
        }

        if (! empty($filtros['q']) && trim((string) $filtros['q']) !== '') {
            $termino = '%'.trim((string) $filtros['q']).'%';
            $query->whereHas('producto', static function (Builder $q) use ($termino): void {
                $q->where(static function (Builder $sub) use ($termino): void {
                    $sub->where('nombre', 'ilike', $termino)
                        ->orWhere('sku', 'ilike', $termino);
                });
            });
        }

        if (! empty($filtros['bajo_minimo'])) {
            $query->whereColumn('cantidad', '<=', 'minimo');
        }

        return $query->orderBy('id')->paginate($porPagina)->withQueryString();
    }

    /**
     * Calcula los indicadores KPI de inventario dentro del alcance de sedes permitido.
     *
     * @param  list<int>|null  $sedesPermitidas
     * @return array{total_registros: int, unidades_totales: int, bajo_minimo: int}
     */
    public function resumenExistencias(int $organizacionId, ?array $sedesPermitidas, bool $incluyeBajoInventario): array
    {
        $base = Existencia::where('organizacion_id', $organizacionId);

        if ($sedesPermitidas !== null) {
            $base->whereIn('sede_id', $sedesPermitidas);
        }

        return [
            'total_registros' => (int) (clone $base)->count(),
            'unidades_totales' => (int) ((clone $base)->sum('cantidad') ?? 0),
            'bajo_minimo' => $incluyeBajoInventario
                ? (int) (clone $base)->whereColumn('cantidad', '<=', 'minimo')->count()
                : 0,
        ];
    }

    /**
     * Lista la bitácora de movimientos de inventario con filtros y paginación.
     *
     * @param  list<int>|null  $sedesPermitidas
     * @param  array<string, mixed>  $filtros
     */
    public function listarMovimientos(int $organizacionId, ?array $sedesPermitidas, array $filtros, int $porPagina): LengthAwarePaginator
    {
        $query = MovimientoInventario::with(['sede', 'almacen', 'producto', 'personal.usuario', 'detalleVenta.venta:id,serie_ticket,correlativo_ticket'])
            ->where('organizacion_id', $organizacionId);

        $this->aplicarAlcanceSedes($query, $sedesPermitidas, isset($filtros['sede_id']) && $filtros['sede_id'] !== '' ? (int) $filtros['sede_id'] : null);

        if (! empty($filtros['almacen_id'])) {
            $query->where('almacen_id', (int) $filtros['almacen_id']);
        }

        if (! empty($filtros['producto_id'])) {
            $query->where('producto_id', (int) $filtros['producto_id']);
        }

        if (! empty($filtros['tipo'])) {
            $query->where('tipo', (string) $filtros['tipo']);
        }

        if (! empty($filtros['fecha'])) {
            $query->whereDate('ocurrido_en', (string) $filtros['fecha']);
        }

        if (! empty($filtros['desde'])) {
            $query->whereDate('ocurrido_en', '>=', (string) $filtros['desde']);
        }

        if (! empty($filtros['hasta'])) {
            $query->whereDate('ocurrido_en', '<=', (string) $filtros['hasta']);
        }

        return $query->orderByDesc('ocurrido_en')
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * Registra un movimiento manual de inventario (apertura, ingreso, merma o ajuste)
     * actualizando atómicamente la existencia correspondiente.
     *
     * @param  array<string, mixed>  $data
     * @return array{idempotente: bool, movimiento: MovimientoInventario, existencia: ?Existencia}
     */
    public function registrarMovimientoManual(int $organizacionId, Personal $personalActual, array $data): array
    {
        $sedeId = (int) $data['sede_id'];
        $variacion = (int) $data['variacion'];
        $tipo = (string) $data['tipo'];

        // Si no se envía almacen_id, usa el almacén Principal de la sede.
        $almacen = ! empty($data['almacen_id'])
            ? Almacen::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->findOrFail((int) $data['almacen_id'])
            : Almacen::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->where('es_principal', true)
                ->firstOrFail();

        if (in_array($tipo, ['apertura', 'ingreso'], true) && $variacion <= 0) {
            throw new InvalidArgumentException('La variación para apertura o ingreso debe ser positiva.');
        }

        if (in_array($tipo, MovimientoInventario::SALIDAS, true) && $variacion >= 0) {
            throw new InvalidArgumentException('La variación de una salida debe ser negativa.');
        }

        $nota = isset($data['nota']) && trim((string) $data['nota']) !== ''
            ? trim((string) $data['nota'])
            : null;

        if ($tipo === 'ajuste' && $nota === null) {
            throw new InvalidArgumentException('La nota es obligatoria para movimientos de ajuste.');
        }

        $claveSolicitud = trim((string) ($data['clave_solicitud'] ?? Str::uuid()->toString()));
        if ($claveSolicitud === '') {
            $claveSolicitud = Str::uuid()->toString();
        }

        $existente = MovimientoInventario::with(['sede', 'almacen', 'producto'])
            ->where('organizacion_id', $organizacionId)
            ->where('clave_solicitud', $claveSolicitud)
            ->first();

        if ($existente) {
            return [
                'idempotente' => true,
                'movimiento' => $existente,
                'existencia' => null,
            ];
        }

        $resultado = DB::transaction(function () use ($data, $organizacionId, $sedeId, $almacen, $personalActual, $claveSolicitud, $variacion, $tipo, $nota): array {
            $existencia = Existencia::where('organizacion_id', $organizacionId)
                ->where('sede_id', $sedeId)
                ->where('almacen_id', $almacen->id)
                ->where('producto_id', (int) $data['producto_id'])
                ->lockForUpdate()
                ->first();

            if (! $existencia) {
                if ($variacion < 0) {
                    throw new InvalidArgumentException('No existe stock suficiente para realizar esta salida.');
                }

                $existencia = Existencia::create([
                    'organizacion_id' => $organizacionId,
                    'sede_id' => $sedeId,
                    'almacen_id' => $almacen->id,
                    'producto_id' => (int) $data['producto_id'],
                    'cantidad' => $variacion,
                    'minimo' => isset($data['minimo']) ? (int) $data['minimo'] : 0,
                    'fecha_vencimiento' => ! empty($data['fecha_vencimiento']) ? $data['fecha_vencimiento'] : null,
                ]);
            } else {
                $nuevaCantidad = $existencia->cantidad + $variacion;
                if ($nuevaCantidad < 0) {
                    throw new InvalidArgumentException('Stock insuficiente en el almacén seleccionado.');
                }

                $existencia->cantidad = $nuevaCantidad;
                if (isset($data['minimo'])) {
                    $existencia->minimo = (int) $data['minimo'];
                }
                if (array_key_exists('fecha_vencimiento', $data)) {
                    $existencia->fecha_vencimiento = ! empty($data['fecha_vencimiento'])
                        ? $data['fecha_vencimiento']
                        : null;
                }
                $existencia->save();
            }

            $movimiento = MovimientoInventario::create([
                'organizacion_id' => $organizacionId,
                'sede_id' => $sedeId,
                'personal_id' => $personalActual->id,
                'producto_id' => (int) $data['producto_id'],
                'almacen_id' => $almacen->id,
                'detalle_venta_id' => null,
                'variacion' => $variacion,
                'tipo' => $tipo,
                'ocurrido_en' => now(),
                'nota' => $nota,
                'clave_solicitud' => $claveSolicitud,
            ]);

            return [
                'idempotente' => false,
                'movimiento' => $movimiento->load(['sede', 'almacen', 'producto']),
                'existencia' => $existencia,
            ];
        });

        return $resultado;
    }

    /**
     * @param  list<int>|null  $sedesPermitidas
     */
    private function aplicarAlcanceSedes(Builder $query, ?array $sedesPermitidas, ?int $sedeId): void
    {
        if ($sedeId !== null) {
            $query->where('sede_id', $sedeId);

            return;
        }

        if ($sedesPermitidas !== null) {
            $query->whereIn('sede_id', $sedesPermitidas);
        }
    }
}
