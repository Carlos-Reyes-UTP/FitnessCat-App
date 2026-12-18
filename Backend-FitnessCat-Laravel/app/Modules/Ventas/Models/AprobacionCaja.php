<?php

namespace App\Modules\Ventas\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;

class AprobacionCaja extends Model
{
    use PerteneceAOrganizacion;

    public $timestamps = false;

    protected $table = 'aprobaciones_caja';

    protected $fillable = ['organizacion_id', 'sede_id', 'turno_caja_id', 'personal_id', 'motivo', 'registrado_en'];

    protected $hidden = ['clave_solicitud'];

    protected $casts = ['registrado_en' => 'datetime'];
}
