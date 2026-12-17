<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Personal\Models\Personal;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Socios\Models\Socio;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Venta extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'ventas';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'personal_id',
        'socio_id',
        'turno_caja_id',
        'punto_venta_id',
        'vendido_en',
        'total_centimos',
        'anulado_en',
        'anulado_por',
        'clave_solicitud',
    ];

    protected function casts(): array
    {
        return [
            'vendido_en' => 'datetime',
            'total_centimos' => 'integer',
            'anulado_en' => 'datetime',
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

    public function anuladoPor(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'anulado_por');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class, 'socio_id');
    }

    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetalleVenta::class, 'venta_id');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'venta_id');
    }
}
