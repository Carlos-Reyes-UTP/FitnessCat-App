<?php

namespace App\Modules\Ventas\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Membresias\Models\Membresia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Pago extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'pagos';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'personal_id',
        'turno_caja_id',
        'venta_id',
        'membresia_id',
        'importe_centimos',
        'metodo',
        'referencia',
        'grupo',
        'pagado_en',
        'clave_solicitud',
    ];

    protected function casts(): array
    {
        return [
            'importe_centimos' => 'integer',
            'pagado_en' => 'datetime',
        ];
    }

    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    public function membresia(): BelongsTo
    {
        return $this->belongsTo(Membresia::class, 'membresia_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(Devolucion::class, 'pago_id');
    }

    public function scopeConSaldo(Builder $query): Builder
    {
        return $query->whereRaw('pagos.importe_centimos > (select coalesce(sum(d.importe_centimos), 0) from devoluciones d where d.pago_id = pagos.id)');
    }

    public function saldoCentimos(): int
    {
        return $this->importe_centimos - $this->devoluciones->sum('importe_centimos');
    }

    public function devolucion(): HasOne
    {
        return $this->hasOne(Devolucion::class, 'pago_id');
    }
}
