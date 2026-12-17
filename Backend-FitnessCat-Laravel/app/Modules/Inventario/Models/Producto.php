<?php

namespace App\Modules\Inventario\Models;

use App\Modules\Organizacion\Models\Organizacion;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'productos';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sku',
        'nombre',
        'categoria_id',
        'precio_centimos',
        'retirado_en',
    ];

    protected function casts(): array
    {
        return [
            'precio_centimos' => 'integer',
            'retirado_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_id');
    }

    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'producto_id');
    }
}
