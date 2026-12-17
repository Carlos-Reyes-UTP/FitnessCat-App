<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Personal\Models\Personal;
use App\Modules\Organizacion\Models\Sede;

use App\Models\Concerns\PerteneceAOrganizacion;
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
}
