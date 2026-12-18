<?php

namespace App\Modules\Acceso\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Membresias\Models\Membresia;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RegistroAcceso extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'registros_acceso';

    public $timestamps = false;

    public const RESULTADOS = ['permitido', 'rechazado'];

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'personal_id',
        'socio_id',
        'membresia_id',
        'ocurrido_en',
        'clave_solicitud',
        'resultado',
        'motivo', 'salida_en', 'salida_personal_id',
    ];

    protected function casts(): array
    {
        return [
            'salida_en' => 'datetime',
            'ocurrido_en' => 'datetime',
        ];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class, 'socio_id');
    }

    public function membresia(): BelongsTo
    {
        return $this->belongsTo(Membresia::class, 'membresia_id');
    }
}
