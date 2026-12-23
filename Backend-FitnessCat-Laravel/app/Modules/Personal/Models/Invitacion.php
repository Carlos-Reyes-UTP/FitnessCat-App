<?php

namespace App\Modules\Personal\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invitacion extends Model
{
    protected $table = 'invitaciones_personal';

    protected $fillable = ['organizacion_id', 'invitador_id', 'correo', 'asignaciones', 'huella', 'vence_en', 'cancelada_en'];

    protected $hidden = ['huella'];

    protected $appends = ['estado'];

    protected function casts(): array
    {
        return ['asignaciones' => 'array', 'vence_en' => 'immutable_datetime', 'cancelada_en' => 'immutable_datetime', 'respondida_en' => 'immutable_datetime'];
    }

    public function invitador(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'invitador_id');
    }

    public function scopeAbierta(Builder $query): Builder
    {
        return $query->whereNull('cancelada_en')->whereNull('respuesta');
    }

    public function getEstadoAttribute(): string
    {
        return match (true) {
            $this->respuesta !== null => $this->respuesta,
            $this->cancelada_en !== null => 'cancelada',
            $this->vence_en->lessThanOrEqualTo(now()) => 'vencida',
            $this->huella === null => 'sin enviar',
            default => 'pendiente',
        };
    }
}
