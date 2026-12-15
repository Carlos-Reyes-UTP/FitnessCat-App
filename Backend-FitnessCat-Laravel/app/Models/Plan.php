<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $table = 'planes';

    public $timestamps = false;

    public const UNIDADES = ['dia', 'mes'];

    protected $fillable = [
        'organizacion_id',
        'nombre',
        'duracion',
        'unidad',
        'precio_centimos',
        'retirado_en',
    ];

    protected function casts(): array
    {
        return [
            'duracion' => 'integer',
            'precio_centimos' => 'integer',
            'retirado_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class, 'plan_id');
    }
}
