<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sede extends Model
{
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
}
