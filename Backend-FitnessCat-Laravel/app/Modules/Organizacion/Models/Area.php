<?php

namespace App\Modules\Organizacion\Models;

use App\Modules\Ventas\Models\PuntoVenta;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Area extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'areas';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'nombre',
        'ubicacion',
    ];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function puntosVenta(): HasMany
    {
        return $this->hasMany(PuntoVenta::class, 'area_id');
    }
}
