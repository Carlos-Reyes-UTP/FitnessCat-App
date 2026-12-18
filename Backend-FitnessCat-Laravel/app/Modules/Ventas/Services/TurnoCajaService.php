<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\AprobacionCaja;
use App\Modules\Ventas\Models\MovimientoCaja;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Support\Idempotencia;
use Illuminate\Support\Facades\DB;

class TurnoCajaService
{
    public function __construct(private readonly Idempotencia $solicitudes) {}

    public function abrir(Personal $actor, PuntoVenta $punto, int $apertura, bool $multiple): TurnoCaja
    {
        return DB::transaction(function () use ($actor, $punto, $apertura, $multiple) {
            // Coordinar la apertura con una baja o un cambio de roles simultáneo.
            $actor = Personal::where('organizacion_id', $actor->organizacion_id)->lockForUpdate()->findOrFail($actor->id);
            abort_unless($actor->estaActivo() && $actor->tienePermiso('caja.operar', $punto->sede_id, $punto->area_id), 403);

            // Serializar también aperturas en distintos puntos de una sede del plan Básico.
            Sede::where('organizacion_id', $actor->organizacion_id)->lockForUpdate()->findOrFail($punto->sede_id);
            $actual = PuntoVenta::where('organizacion_id', $actor->organizacion_id)
                ->where('sede_id', $punto->sede_id)->where('area_id', $punto->area_id)
                ->sharedLock()->findOrFail($punto->id);
            if (! $actual->activo) {
                throw new OperacionRechazada('El punto de venta está inactivo.');
            }
            $abiertos = TurnoCaja::where('organizacion_id', $actor->organizacion_id)
                ->where('sede_id', $actual->sede_id)->whereNull('cerrado_en');
            if ((clone $abiertos)->where('punto_venta_id', $actual->id)->exists()) {
                throw new OperacionRechazada('Ya existe un turno abierto en este punto de venta.');
            }
            if (! $multiple && $abiertos->exists()) {
                throw new OperacionRechazada('Tu plan Básico solo permite un turno de caja abierto a la vez por sede.', 403);
            }

            $turno = TurnoCaja::create([
                'organizacion_id' => $actor->organizacion_id, 'sede_id' => $actual->sede_id,
                'punto_venta_id' => $actual->id, 'personal_id' => $actor->id,
                'abierto_en' => now(), 'apertura_centimos' => $apertura,
            ]);
            BitacoraService::registrar($turno, $actor->id, 'caja.apertura', ['importe_centimos' => $apertura]);

            return $turno;
        }, 3);
    }

    /** Se llama dentro de la transacción que escribe el movimiento o cierra la caja. */
    public function bloquearAbierto(TurnoCaja $turno, Personal $actor, bool $cierre = false): TurnoCaja
    {
        $actual = TurnoCaja::where('organizacion_id', $actor->organizacion_id)
            ->where('sede_id', $turno->sede_id)->where('punto_venta_id', $turno->punto_venta_id)
            ->lockForUpdate()->findOrFail($turno->id);
        if ($actual->cerrado_en !== null) {
            throw new OperacionRechazada('El turno de caja está cerrado.');
        }
        $punto = $actual->puntoVenta()->sharedLock()->firstOrFail();
        abort_unless($punto->area_id === $turno->puntoVenta->area_id, 403);
        if (! $cierre && ! $punto->activo) {
            throw new OperacionRechazada('El punto de venta está inactivo.');
        }

        return $actual->setRelation('puntoVenta', $punto);
    }

    private function exigirResponsable(TurnoCaja $turno, Personal $actor): void
    {
        abort_unless($turno->personal_id === $actor->id && $actor->tienePermiso('caja.operar', $turno->sede_id, $turno->puntoVenta->area_id), 403, 'Solo puedes operar tu propio turno.');
    }

    /** @return array{MovimientoCaja,bool} */
    public function mover(TurnoCaja $turno, Personal $actor, array $datos): array
    {
        $this->exigirResponsable($turno, $actor);
        $org = $actor->organizacion_id;
        $datos['turno_caja_id'] = $turno->id;
        [$id,$nuevo] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'caja.movimiento', $datos, function ($clave) use ($turno, $actor, $datos, $org) {
            $actual = $this->bloquearAbierto($turno, $actor);
            $this->exigirResponsable($actual, $actor);
            if ($datos['tipo'] !== 'ingreso') {
                $saldo = TurnoCaja::conImportes()->findOrFail($actual->id)->arqueo()['efectivo_esperado_centimos'];
                if ($datos['importe_centimos'] > $saldo) {
                    throw new OperacionRechazada('El egreso supera el efectivo disponible.');
                }
            }
            $movimiento = MovimientoCaja::create([
                'organizacion_id' => $org, 'sede_id' => $actual->sede_id, 'turno_caja_id' => $actual->id,
                'personal_id' => $actor->id, 'tipo' => $datos['tipo'], 'motivo' => $datos['motivo'],
                'importe_centimos' => $datos['importe_centimos'], 'clave_solicitud' => $clave, 'registrado_en' => now(),
            ]);
            BitacoraService::registrar($movimiento, $actor->id, 'caja.'.$datos['tipo'], $movimiento->only(['importe_centimos', 'motivo']));

            return $movimiento->id;
        });

        return [MovimientoCaja::where('organizacion_id', $org)->findOrFail($id), $nuevo];
    }

    public function aprobar(TurnoCaja $turno, Personal $actor, string $motivo): AprobacionCaja
    {
        return DB::transaction(function () use ($turno, $actor, $motivo) {
            $actual = TurnoCaja::where('organizacion_id', $actor->organizacion_id)->lockForUpdate()->findOrFail($turno->id);
            $area = $actual->puntoVenta->area_id;
            abort_unless($actual->personal_id !== $actor->id
                && $actor->tienePermiso('personal.gestionar', $actual->sede_id, $area)
                && $actor->tienePermiso('ingresos.ver', $actual->sede_id, $area), 403);
            if (! $actual->cerrado_en || ! $actual->diferencia_centimos || $actual->aprobacion()->exists()) {
                throw new OperacionRechazada('El turno no tiene una diferencia pendiente de aprobación.');
            }
            $aprobacion = $actual->aprobacion()->create([
                'organizacion_id' => $actor->organizacion_id, 'sede_id' => $actual->sede_id,
                'personal_id' => $actor->id, 'motivo' => $motivo, 'registrado_en' => now(),
            ]);
            BitacoraService::registrar($aprobacion, $actor->id, 'caja.aprobacion', ['motivo' => $motivo, 'diferencia_centimos' => $actual->diferencia_centimos]);

            return $aprobacion;
        }, 3);
    }

    public function cerrar(TurnoCaja $turno, Personal $actor, int $conteo, ?string $observacion = null): TurnoCaja
    {
        return DB::transaction(function () use ($turno, $actor, $conteo, $observacion) {
            $actual = $this->bloquearAbierto($turno, $actor, true);
            $this->exigirResponsable($actual, $actor);

            $pendiente = Venta::where('organizacion_id', $actor->organizacion_id)
                ->where('turno_caja_id', $actual->id)->whereNotNull('anulado_en')
                ->whereHas('pagos', fn ($q) => $q->whereDoesntHave('devolucion'))->exists();
            if ($pendiente) {
                throw new OperacionRechazada('Registra la devolución de las ventas anuladas antes de cerrar el turno.');
            }
            $actual = TurnoCaja::conImportes()->findOrFail($actual->id);
            $diferencia = $conteo - $actual->arqueo()['efectivo_esperado_centimos'];
            if ($diferencia !== 0 && trim((string) $observacion) === '') {
                throw new OperacionRechazada('Hay una diferencia de caja. Registra una observación para enviar el cierre a revisión.');
            }
            $actual->update(['cerrado_en' => now(), 'conteo_centimos' => $conteo, 'cerrado_por' => $actor->id,
                'observacion_cierre' => $observacion, 'diferencia_centimos' => $diferencia]);
            BitacoraService::registrar($actual,$actor->id,'caja.cierre',$actual->arqueo() + ['motivo' => $observacion]);

            return $actual;
        }, 3);
    }
}
