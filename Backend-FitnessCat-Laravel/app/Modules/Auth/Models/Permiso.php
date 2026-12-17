<?php

namespace App\Modules\Auth\Models;

use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'permisos';

    public $timestamps = false;

    protected $fillable = [
        'codigo',
        'descripcion',
    ];
}
