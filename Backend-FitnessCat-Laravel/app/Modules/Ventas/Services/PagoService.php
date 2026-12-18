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
use Illuminate\Support\Str;

class PagoService
{
    public function __construct(private TurnoCajaService $caja, private Idempotencia $solicitudes) {}

    public function cobrar(Personal $actor, TurnoCaja $turno, array $datos): Pago
    {
        $org = $actor->organizacion_id;
        [$id,$creado] = $this->solicitudes->ejecutarConEstado($org, $actor->id, 'cobro', $datos, function (string $clave) use ($actor, $turno, $datos, $org) {
            $actual = $this->caja->bloquearAbierto($turno, $actor);
            $esVenta = isset($datos['venta_id']);
            $campo = $esVenta ? 'venta_id' : 'membresia_id';
            $documento = ($esVenta ? Venta::query() : Membresia::query())->where('organizacion_id', $org)->where('sede_id', $actual->sede_id)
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
        if ($venta && $documento->pagos()->conSaldo()->exists()) {
            throw new OperacionRechazada('Este documento ya cuenta con un pago registrado.');
        }
        $saldo = (int) ($venta ? $documento->total_centimos : Membresia::conSaldo()->findOrFail($documento->id)->saldo_centimos);
        $importe = ! $venta && ! empty($datos['abono']) ? (int) ($datos['importe_centimos'] ?? 0) : $saldo;
        if ($importe > $saldo) {
            throw new OperacionRechazada('El abono supera el saldo pendiente de la membresía.');
        }
        if ($importe <= 0 || (isset($datos['importe_centimos']) && (int) $datos['importe_centimos'] !== $importe)) {
            throw new OperacionRechazada('El pago debe coincidir con el importe total positivo del documento.');
        }
        $partes = $datos['pagos'] ?? [['metodo' => $datos['metodo'], 'importe_centimos' => $importe, 'referencia' => $datos['referencia'] ?? null]];
        $restante = $importe;
        $metodos = [];
        foreach ($partes as $parte) {
            $medio = mb_strtolower(trim($parte['metodo']));
            $monto = (int) $parte['importe_centimos'];
            if ($medio === '' || isset($metodos[$medio]) || $monto <= 0 || $monto > $restante) {
                throw new OperacionRechazada('Usa medios distintos e importes positivos sin exceder el total.');
            }
            $metodos[$medio] = true;
            $restante -= $monto;
        }
        if ($restante !== 0) {
            throw new OperacionRechazada('La suma de los pagos debe coincidir con el total del documento.');
        }

        $grupo = count($partes) > 1 ? Str::uuid()->toString() : null;
        $ahora = now();
        try {
            foreach ($partes as $indice => $parte) {
                $pago = Pago::create([
                    'organizacion_id' => $actor->organizacion_id, 'sede_id' => $turno->sede_id,
                    'personal_id' => $actor->id, 'turno_caja_id' => $turno->id,
                    'venta_id' => $venta ? $documento->id : null,
                    'membresia_id' => $venta ? null : $documento->id,
                    'importe_centimos' => (int) $parte['importe_centimos'], 'metodo' => trim($parte['metodo']),
                    'grupo' => $grupo, 'referencia' => $parte['referencia'] ?? null,
                    'pagado_en' => $ahora, 'clave_solicitud' => $indice === 0 ? $clave : $grupo.'-'.$indice,
                ]);
                $primero ??= $pago;
            }

            return $primero;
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
            $saldo = $pago->saldoCentimos();
            if ($saldo <= 0) {
                throw new OperacionRechazada('Este pago ya tiene una devolución registrada.');
            }

            $importe = (int) ($datos['importe_centimos'] ?? $saldo);
            if ($importe <= 0 || $importe > $saldo) {
                throw new OperacionRechazada('El importe supera el saldo disponible de este medio de pago.');
            }
            if (isset($datos['metodo']) && mb_strtolower($datos['metodo']) !== mb_strtolower(trim($pago->metodo))) {
                throw new OperacionRechazada('La devolución debe realizarse por el medio de pago original.');
            }

            return Devolucion::create([
                'importe_centimos' => $importe, 'referencia' => $datos['referencia'] ?? null,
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
