<?php

namespace App\Modules\Socios\Models;

use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Membresias\Models\Membresia;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Socio extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'socios';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'numero_socio',
        'nombre_completo',
        'telefono',
        'correo',
        'fecha_alta',
        'desactivado_en',
    ];

    protected function casts(): array
    {
        return [
            'fecha_alta' => 'date:Y-m-d',
            'desactivado_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function membresias(): HasMany
    {
        return $this->hasMany(Membresia::class, 'socio_id');
    }

    public function registrosAcceso(): HasMany
    {
        return $this->hasMany(RegistroAcceso::class, 'socio_id');
    }
}
