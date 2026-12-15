<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Producto extends Model
{
    protected $table = 'productos';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sku',
        'nombre',
        'categoria',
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

    public function lotes(): HasMany
    {
        return $this->hasMany(Lote::class, 'producto_id');
    }

    public function existencias(): HasMany
    {
        return $this->hasMany(Existencia::class, 'producto_id');
    }
}
