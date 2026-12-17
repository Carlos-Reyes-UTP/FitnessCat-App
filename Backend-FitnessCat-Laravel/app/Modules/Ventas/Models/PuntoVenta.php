<?php

namespace App\Modules\Ventas\Models;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Inventario\Models\Producto;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Organizacion\Models\Area;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PuntoVenta extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'puntos_venta';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'area_id',
        'almacen_id',
        'nombre',
        'vende_membresias',
        'vende_productos',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'vende_membresias' => 'boolean',
            'vende_productos' => 'boolean',
            'activo' => 'boolean',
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

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_id');
    }

    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'punto_venta_productos', 'punto_venta_id', 'producto_id')
            ->withPivot(['id', 'organizacion_id', 'sede_id']);
    }

    public function turnosCaja(): HasMany
    {
        return $this->hasMany(TurnoCaja::class, 'punto_venta_id');
    }
}
