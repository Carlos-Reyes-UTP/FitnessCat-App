<?php

namespace App\Modules\Membresias\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FuncionOferta extends Model
{
    protected $table = 'funciones_oferta';

    public $timestamps = false;

    protected $fillable = [
        'oferta_id',
        'funcion',
    ];

    public function oferta(): BelongsTo
    {
        return $this->belongsTo(OfertaComercial::class, 'oferta_id');
    }
}
