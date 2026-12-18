<?php

namespace App\Modules\Membresias\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LicenciaLocal extends Model
{
    protected $table = 'licencias_locales';

    public $timestamps = false;

    protected $hidden = ['clave_firmada'];

    protected $fillable = [
        'contrato_id',
        'modalidad',
        'identificador_instalacion',
        'numero_version',
        'emitida_en', 'revocada_en', 'clave_firmada',
    ];

    protected function casts(): array
    {
        return [
            'numero_version' => 'integer',
        ];
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoServicio::class, 'contrato_id');
    }
}
