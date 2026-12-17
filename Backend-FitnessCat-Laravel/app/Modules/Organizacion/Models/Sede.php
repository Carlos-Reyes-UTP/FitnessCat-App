<?php

namespace App\Modules\Organizacion\Models;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Personal\Models\Personal;
use App\Modules\Ventas\Models\PuntoVenta;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sede extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'sedes';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'codigo',
        'nombre',
        'zona_horaria',
    ];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function personal(): BelongsToMany
    {
        return $this->belongsToMany(Personal::class, 'personal_sedes', 'sede_id', 'personal_id')
            ->withPivot(['id', 'organizacion_id']);
    }

    public function areas(): HasMany
    {
        return $this->hasMany(Area::class, 'sede_id');
    }

    public function almacenes(): HasMany
    {
        return $this->hasMany(Almacen::class, 'sede_id');
    }

    public function puntosVenta(): HasMany
    {
        return $this->hasMany(PuntoVenta::class, 'sede_id');
    }
}
