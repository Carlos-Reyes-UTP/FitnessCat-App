<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use Illuminate\Support\Facades\DB;

class TurnoCajaService
{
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

            return TurnoCaja::create([
                'organizacion_id' => $actor->organizacion_id, 'sede_id' => $actual->sede_id,
                'punto_venta_id' => $actual->id, 'personal_id' => $actor->id,
                'abierto_en' => now(), 'apertura_centimos' => $apertura,
            ]);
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

    public function cerrar(TurnoCaja $turno, Personal $actor, int $conteo): TurnoCaja
    {
        return DB::transaction(function () use ($turno, $actor, $conteo) {
            $actual = $this->bloquearAbierto($turno, $actor, true);
            abort_unless($actual->personal_id === $actor->id, 403, 'Solo puedes cerrar tu propio turno.');

            $pendiente = Venta::where('organizacion_id', $actor->organizacion_id)
                ->where('turno_caja_id', $actual->id)->whereNotNull('anulado_en')
                ->whereHas('pagos', fn ($q) => $q->whereDoesntHave('devolucion'))->exists();
            if ($pendiente) {
                throw new OperacionRechazada('Registra la devolución de las ventas anuladas antes de cerrar el turno.');
            }
            $actual->update(['cerrado_en' => now(), 'conteo_centimos' => $conteo, 'cerrado_por' => $actor->id]);

            return TurnoCaja::conImportes()->findOrFail($actual->id);
        }, 3);
    }
}
