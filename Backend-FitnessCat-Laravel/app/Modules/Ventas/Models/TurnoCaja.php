<?php

namespace App\Modules\Ventas\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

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
        'cerrado_por', 'observacion_cierre', 'diferencia_centimos',
    ];

    protected function casts(): array
    {
        return [
            'abierto_en' => 'datetime',
            'alertado_en' => 'datetime',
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

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'turno_caja_id');
    }

    public function aprobacion(): HasOne
    {
        return $this->hasOne(AprobacionCaja::class, 'turno_caja_id');
    }

    public function scopeConAlertaActiva(Builder $query): void
    {
        $query->whereNull('cerrado_en')->whereNotNull('alertado_en');
    }

    public function scopeVisibles(Builder $query, Personal $actor): void
    {
        $puntos = PuntoVenta::where('organizacion_id', $actor->organizacion_id)->get(['id', 'sede_id', 'area_id']);
        $supervisados = $puntos->filter(fn ($p) => $actor->tienePermiso('ingresos.ver', $p->sede_id, $p->area_id))->modelKeys();
        $operables = $puntos->filter(fn ($p) => $actor->tienePermiso('caja.operar', $p->sede_id, $p->area_id))->modelKeys();
        $query->where(fn ($q) => $q->whereIn('punto_venta_id', $supervisados)
            ->orWhere(fn ($propios) => $propios->where('personal_id', $actor->id)->whereIn('punto_venta_id', $operables)));
    }

    public function scopeConImportes(Builder $query): Builder
    {
        // La devolución afecta a la caja que entrega el dinero, aunque el cobro sea anterior.
        $devueltos = Devolucion::query()->join('pagos', 'pagos.id', '=', 'devoluciones.pago_id')
            ->whereColumn('devoluciones.turno_caja_id', 'turnos_caja.id')
            ->selectRaw('coalesce(sum(devoluciones.importe_centimos), 0)');
        $efectivo = "lower(trim(pagos.metodo)) = 'efectivo'";

        $medios = DB::query()->fromSub(function ($consulta): void {
            $consulta->from('pagos')->selectRaw('lower(trim(metodo)) as medio, importe_centimos as neto')
                ->whereColumn('turno_caja_id', 'turnos_caja.id')
                ->unionAll(Devolucion::query()->join('pagos', 'pagos.id', '=', 'devoluciones.pago_id')
                    ->selectRaw('lower(trim(pagos.metodo)), -devoluciones.importe_centimos')
                    ->whereColumn('devoluciones.turno_caja_id', 'turnos_caja.id'));
        }, 'movimientos_medio')->selectRaw('medio, sum(neto) as neto')->groupBy('medio');

        return $query->with('aprobacion')
            ->withSum(['movimientos as ingresos' => fn ($q) => $q->where('tipo', 'ingreso')], 'importe_centimos')
            ->withSum(['movimientos as retiros' => fn ($q) => $q->where('tipo', 'retiro')], 'importe_centimos')
            ->withSum(['movimientos as gastos' => fn ($q) => $q->where('tipo', 'gasto')], 'importe_centimos')
            ->withSum('pagos', 'importe_centimos')
            ->withSum(['pagos as efectivo_cobrado' => fn ($q) => $q->whereRaw($efectivo)], 'importe_centimos')
            ->addSelect(['neto_medios' => DB::query()->fromSub($medios, 'totales')
                ->selectRaw('json_object_agg(medio, neto)')])
            ->addSelect(['devuelto' => $devueltos, 'efectivo_devuelto' => (clone $devueltos)->whereRaw($efectivo)]);
    }

    public function arqueo(): array
    {
        $neto = (int) $this->pagos_sum_importe_centimos - (int) $this->devuelto;
        $efectivo = (int) $this->efectivo_cobrado - (int) $this->efectivo_devuelto;
        $esperado = $this->apertura_centimos + $efectivo + (int) $this->ingresos - (int) $this->retiros - (int) $this->gastos;
        $estado = match (true) {
            ! $this->cerrado_en => 'abierto',
            $this->conteo_centimos === $esperado => 'cuadrado',
            $this->diferencia_centimos === null => 'historico',
            $this->aprobacion !== null => 'aprobado',
            default => 'pendiente',
        };

        return [
            'estado' => $estado,
            'ingresos_centimos' => (int) $this->ingresos,
            'retiros_centimos' => (int) $this->retiros,
            'gastos_centimos' => (int) $this->gastos,
            'apertura_centimos' => $this->apertura_centimos,
            'total_pagos_centimos' => (int) $this->pagos_sum_importe_centimos,
            'total_devoluciones_centimos' => (int) $this->devuelto,
            'efectivo_neto_centimos' => $efectivo,
            'neto_por_medio_centimos' => json_decode($this->neto_medios ?? '{}', true, flags: JSON_THROW_ON_ERROR),
            'otros_medios_neto_centimos' => $neto - $efectivo,
            'efectivo_esperado_centimos' => $esperado,
            'conteo_centimos' => $this->conteo_centimos,
            'diferencia_centimos' => $this->conteo_centimos === null ? null : $this->conteo_centimos - $esperado,
        ];
    }
}
