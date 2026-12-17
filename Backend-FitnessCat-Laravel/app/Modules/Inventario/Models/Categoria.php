<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Organizacion\Models\Organizacion;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Categoria extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'categorias';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'nombre',
    ];

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'categoria_id');
    }
}
