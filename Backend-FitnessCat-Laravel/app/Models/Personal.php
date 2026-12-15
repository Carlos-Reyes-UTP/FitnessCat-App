<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Personal extends Model
{
    protected $table = 'personal';

    public $timestamps = false;

    public const ROLES = ['propietario', 'administrador', 'operador'];

    protected $fillable = [
        'organizacion_id',
        'usuario_id',
        'rol',
        'desactivado_en',
    ];

    protected function casts(): array
    {
        return [
            'desactivado_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function sedes(): BelongsToMany
    {
        return $this->belongsToMany(Sede::class, 'personal_sedes', 'personal_id', 'sede_id')
            ->withPivot(['id', 'organizacion_id']);
    }

    public function estaActivo(): bool
    {
        return $this->desactivado_en === null;
    }
}
