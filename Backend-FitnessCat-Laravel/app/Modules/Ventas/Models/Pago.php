<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Membresias\Models\Membresia;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function devolucion(): HasOne
    {
        return $this->hasOne(Devolucion::class, 'pago_id');
    }
}
