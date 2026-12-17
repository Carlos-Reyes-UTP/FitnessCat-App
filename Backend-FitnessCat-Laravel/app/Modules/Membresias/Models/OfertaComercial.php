<?php

namespace App\Modules\Membresias\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfertaComercial extends Model
{
    protected $table = 'ofertas_comerciales';

    public $timestamps = false;

    public const MODALIDADES = ['local', 'nube'];

    public const NIVELES = ['basico', 'plus', 'profesional'];

    protected $fillable = [
        'modalidad',
        'nivel',
        'revision',
        'moneda',
        'alta_centimos',
        'mensualidad_centimos',
    ];

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'alta_centimos' => 'integer',
            'mensualidad_centimos' => 'integer',
        ];
    }

    public function funciones(): HasMany
    {
        return $this->hasMany(FuncionOferta::class, 'oferta_id');
    }

    public function getNombreAttribute(): string
    {
        $modalidad = $this->modalidad === 'nube' ? 'Nube' : 'Local';

        return 'Plan '.ucfirst((string) $this->nivel).' · '.$modalidad;
    }
}
