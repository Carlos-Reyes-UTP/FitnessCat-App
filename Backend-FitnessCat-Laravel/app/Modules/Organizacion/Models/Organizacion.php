<?php

namespace App\Modules\Organizacion\Models;

use App\Modules\Inventario\Models\Categoria;
use App\Modules\Personal\Models\Personal;
use App\Modules\Auth\Models\Rol;
use App\Modules\Membresias\Models\ContratoServicio;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Organizacion extends Model
{
    protected $table = 'organizaciones';

    public $timestamps = false;

    protected $fillable = [
        'nombre',
        'identificador',
        'moneda',
        'ruta_logo',
    ];

    public function sedes(): HasMany
    {
        return $this->hasMany(Sede::class, 'organizacion_id');
    }

    public function personal(): HasMany
    {
        return $this->hasMany(Personal::class, 'organizacion_id');
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Rol::class, 'organizacion_id');
    }

    public function categorias(): HasMany
    {
        return $this->hasMany(Categoria::class, 'organizacion_id');
    }

    public function contratosServicio(): HasMany
    {
        return $this->hasMany(ContratoServicio::class, 'organizacion_id');
    }
}
