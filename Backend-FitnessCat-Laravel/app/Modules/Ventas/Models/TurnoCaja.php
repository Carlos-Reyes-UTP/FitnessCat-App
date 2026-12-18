<?php

namespace App\Modules\Ventas\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TurnoCaja extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'turnos_caja';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'personal_id',
        'punto_venta_id',
        'abierto_en',
        'apertura_centimos',
        'cerrado_en',
        'conteo_centimos',
        'cerrado_por',
    ];

    protected function casts(): array
    {
        return [
            'abierto_en' => 'datetime',
            'apertura_centimos' => 'integer',
            'cerrado_en' => 'datetime',
            'conteo_centimos' => 'integer',
        ];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function puntoVenta(): BelongsTo
    {
        return $this->belongsTo(PuntoVenta::class, 'punto_venta_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function cerradoPor(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'cerrado_por');
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class, 'turno_caja_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'turno_caja_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class, 'turno_caja_id');
    }

    public function scopeConImportes(Builder $query): Builder
    {
        // La devolución afecta a la caja que entrega el dinero, aunque el cobro sea anterior.
        $devueltos = Devolucion::query()->join('pagos', 'pagos.id', '=', 'devoluciones.pago_id')
            ->whereColumn('devoluciones.turno_caja_id', 'turnos_caja.id')
            ->selectRaw('coalesce(sum(pagos.importe_centimos), 0)');
        $efectivo = "lower(trim(pagos.metodo)) = 'efectivo'";

        return $query->withSum('pagos', 'importe_centimos')
            ->withSum(['pagos as efectivo_cobrado' => fn ($q) => $q->whereRaw($efectivo)], 'importe_centimos')
            ->addSelect(['devuelto' => $devueltos, 'efectivo_devuelto' => (clone $devueltos)->whereRaw($efectivo)]);
    }

    public function arqueo(): array
    {
        $neto = (int) $this->pagos_sum_importe_centimos - (int) $this->devuelto;
        $efectivo = (int) $this->efectivo_cobrado - (int) $this->efectivo_devuelto;
        $esperado = $this->apertura_centimos + $efectivo;

        return [
            'apertura_centimos' => $this->apertura_centimos,
            'total_pagos_centimos' => (int) $this->pagos_sum_importe_centimos,
            'total_devoluciones_centimos' => (int) $this->devuelto,
            'efectivo_neto_centimos' => $efectivo,
            'otros_medios_neto_centimos' => $neto - $efectivo,
            'efectivo_esperado_centimos' => $esperado,
            'conteo_centimos' => $this->conteo_centimos,
            'diferencia_centimos' => $this->conteo_centimos === null ? null : $this->conteo_centimos - $esperado,
        ];
    }
}
