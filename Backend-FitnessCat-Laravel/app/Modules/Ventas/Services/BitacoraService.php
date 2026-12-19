<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class BitacoraService
{
    // Los eventos se ejecutan dentro de la transacción de la operación original.
    public static function escuchar(): void
    {
        Venta::created(fn (Venta $v) => self::registrar($v, $v->personal_id, 'venta.registro', $v->refresh()->only(['total_centimos', 'numero_ticket'])));
        Venta::updated(function (Venta $v) {
            if ($v->wasChanged('anulado_en') && $v->anulado_en) {
                self::registrar($v, $v->anulado_por, 'venta.anulacion', $v->only(['total_centimos', 'numero_ticket']));
            }
        });
        Pago::created(fn (Pago $p) => self::registrar($p, $p->personal_id, 'pago.registro', $p->only(['importe_centimos', 'metodo', 'venta_id', 'membresia_id'])));
        Devolucion::created(fn (Devolucion $d) => self::registrar($d, $d->personal_id, 'pago.devolucion',
            $d->only(['motivo', 'pago_id', 'importe_centimos']) + $d->pago()->firstOrFail()->only(['metodo'])));
        MovimientoInventario::created(function (MovimientoInventario $m) {
            if (in_array($m->tipo, MovimientoInventario::TIPOS_MANUALES, true)) {
                self::registrar($m, $m->personal_id, 'inventario.'.$m->tipo, $m->only(['producto_id', 'almacen_id', 'variacion', 'nota']));
            }
        });
    }

    public static function evento(Personal $actor, int $sede, string $accion, string $tabla, int $id, array $datos = []): void
    {
        DB::table('bitacora_auditoria')->insert([
            'organizacion_id' => $actor->organizacion_id, 'sede_id' => $sede, 'personal_id' => $actor->id,
            'accion' => $accion, 'entidad' => $tabla, 'entidad_id' => $id, 'registrado_en' => now(),
            'detalles' => json_encode($datos, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    public static function registrar(Model $entidad, int $personalId, string $accion, array $detalles = []): void
    {
        DB::table('bitacora_auditoria')->insert([
            'organizacion_id' => $entidad->organizacion_id,
            'sede_id' => $entidad->sede_id ?? null,
            'turno_caja_id' => $entidad->getTable() === 'turnos_caja' ? $entidad->id : ($entidad->turno_caja_id ?? null),
            'personal_id' => $personalId, 'accion' => $accion, 'entidad' => $entidad->getTable(),
            'entidad_id' => $entidad->id, 'detalles' => json_encode($detalles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'registrado_en' => now(),
        ]);
    }

    // La bitácora incluye información financiera y de personal. Solo responsables de sede completa.
    public static function sedes(Personal $actor): ?array
    {
        $gestion = $actor->sedeIdsConPermiso('personal.gestionar');
        $ingresos = $actor->sedeIdsConPermiso('ingresos.ver');
        if ($gestion === null && $ingresos === null) {
            return null;
        }

        return array_values(array_filter($gestion ?? $ingresos, fn ($id) => $actor->cubrePermiso('personal.gestionar', $id) && $actor->cubrePermiso('ingresos.ver', $id)));
    }
}
