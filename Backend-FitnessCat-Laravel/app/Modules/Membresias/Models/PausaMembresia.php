<?php

namespace App\Modules\Membresias\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;

class PausaMembresia extends Model
{
    use PerteneceAOrganizacion;

    public $timestamps = false;

    protected $table = 'pausas_membresia';

    protected $fillable = ['organizacion_id', 'socio_id', 'personal_id', 'fecha_inicio', 'fin_exclusivo', 'registrado_en', 'motivo'];
}
