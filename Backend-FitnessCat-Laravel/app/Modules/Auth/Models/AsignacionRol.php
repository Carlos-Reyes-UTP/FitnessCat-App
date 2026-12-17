<?php

namespace App\Modules\Auth\Models;

use App\Modules\Personal\Models\Personal;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Organizacion\Models\Area;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsignacionRol extends Model
{
    protected $table = 'asignaciones_roles';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'personal_id',
        'rol_id',
        'sede_id',
        'area_id',
    ];

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class, 'area_id');
    }
}
