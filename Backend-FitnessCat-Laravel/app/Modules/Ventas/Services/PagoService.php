<?php

namespace App\Modules\Ventas\Services;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\Devolucion;
use App\Modules\Ventas\Models\Pago;
use App\Modules\Ventas\Models\TurnoCaja;
use App\Modules\Ventas\Models\Venta;
use App\Support\Idempotencia;
use Illuminate\Database\UniqueConstraintViolationException;

class PagoService
{
    public function __construct(private TurnoCajaService $caja, private Idempotencia $solicitudes) {}

    public function cobrar(Personal $actor, TurnoCaja $turno, array $datos): Pago
    {
        $org = $actor->organizacion_id;
        [$id,$creado] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'cobro', $datos, function (string $clave) use ($actor, $turno, $datos, $org) {
            $actual = $this->caja->bloquearAbierto($turno, $actor);
            $esVenta = isset($datos['venta_id']);
            $modelo = $esVenta ? Venta::class : Membresia::class;
            $campo = $esVenta ? 'venta_id' : 'membresia_id';
            $documento = $modelo::where('organizacion_id', $org)->where('sede_id', $actual->sede_id)
                ->lockForUpdate()->find($datos[$campo]);
            if (! $documento) {
                throw new OperacionRechazada('El documento no pertenece a la sede del turno.');
            }

            return $this->registrarPago($actor, $actual, $documento, $datos, $clave)->id;
        });
        $pago = Pago::where('organizacion_id', $org)->findOrFail($id);
        $pago->wasRecentlyCreated = $creado;

        return $pago;
    }

    /** El turno y el documento deben estar bloqueados o recién creados en la misma transacción. */
    public function registrarPago(Personal $actor, TurnoCaja $turno, Venta|Membresia $documento, array $datos, string $clave): Pago
    {
        $venta = $documento instanceof Venta;
        $punto = $turno->puntoVenta;
        if (! ($venta ? $punto->vende_productos : $punto->vende_membresias)) {
            throw new OperacionRechazada('El punto de venta no admite este tipo de cobro.');
        }
        if ($venta ? $documento->anulado_en !== null : $documento->cancelado_en !== null) {
            throw new OperacionRechazada('No se puede cobrar un documento anulado o cancelado.');
        }
        if ($documento->pagos()->whereDoesntHave('devolucion')->exists()) {
            throw new OperacionRechazada('Este documento ya cuenta con un pago registrado.');
        }
        $importe = (int) ($venta ? $documento->total_centimos : $documento->precio_centimos);
        if ($importe <= 0 || (isset($datos['importe_centimos']) && (int) $datos['importe_centimos'] !== $importe)) {
            throw new OperacionRechazada('El pago debe coincidir con el importe total positivo del documento.');
        }
        try {
            return Pago::create([
                'organizacion_id' => $actor->organizacion_id, 'sede_id' => $turno->sede_id,
                'personal_id' => $actor->id, 'turno_caja_id' => $turno->id,
                'venta_id' => $venta ? $documento->id : null,
                'membresia_id' => $venta ? null : $documento->id,
                'importe_centimos' => $importe, 'metodo' => $datos['metodo'],
                'pagado_en' => now(), 'clave_solicitud' => $clave,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new OperacionRechazada('La clave de solicitud del pago ya fue utilizada.');
        }
    }

    public function devolver(Personal $actor, TurnoCaja $turno, array $datos): Devolucion
    {
        $org = $actor->organizacion_id;
        [$id,$creado] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'devolucion', $datos, function (string $clave) use ($actor, $turno, $datos, $org) {
            $actual = $this->caja->bloquearAbierto($turno, $actor);
            $pago = Pago::where('organizacion_id', $org)->where('sede_id', $actual->sede_id)
                ->lockForUpdate()->findOrFail($datos['pago_id']);
            if (Devolucion::where('organizacion_id', $org)->where('clave_solicitud', $clave)->exists()) {
                throw new OperacionRechazada('La clave de devolución ya está registrada sin datos de reintento verificables.');
            }
            if ($pago->devolucion()->exists()) {
                throw new OperacionRechazada('Este pago ya tiene una devolución registrada.');
            }

            return Devolucion::create([
                'organizacion_id' => $org, 'sede_id' => $actual->sede_id,
                'personal_id' => $actor->id, 'turno_caja_id' => $actual->id,
                'pago_id' => $pago->id, 'motivo' => trim($datos['motivo']),
                'devuelto_en' => now(), 'clave_solicitud' => $clave,
            ])->id;
        });
        $devolucion = Devolucion::where('organizacion_id', $org)->findOrFail($id);
        $devolucion->wasRecentlyCreated = $creado;

        return $devolucion;
    }
}
