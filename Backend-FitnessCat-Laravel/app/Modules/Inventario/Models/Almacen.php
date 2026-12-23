<?php

namespace App\Modules\Inventario\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Ventas\Models\PuntoVenta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Almacen extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'almacenes';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'nombre',
        'es_principal',
    ];

    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'almacen_id');
    }

    public function puntosVenta(): HasMany
    {
        return $this->hasMany(PuntoVenta::class, 'almacen_id');
    }
}
