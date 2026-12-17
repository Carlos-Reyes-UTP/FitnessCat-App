<?php

namespace App\Modules\Membresias\Models;

use App\Modules\Organizacion\Models\Sede;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembresiaSede extends Model
{
    protected $table = 'membresias_sedes';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'membresia_id',
    ];

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function membresia(): BelongsTo
    {
        return $this->belongsTo(Membresia::class, 'membresia_id');
    }
}
