<?php

namespace App\Modules\Membresias\Models;

use App\Modules\Auth\Models\Usuario;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PeriodoServicio extends Model
{
    protected $table = 'periodos_servicio';

    public $timestamps = false;

    protected $fillable = [
        'contrato_id',
        'modalidad',
        'oferta_id',
        'fecha_inicio',
        'fin_exclusivo',
        'dia_facturacion',
        'alta_centimos',
        'cuota_centimos',
        'moneda',
        'comprobante',
        'registrado_por',
        'registrado_en',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fin_exclusivo' => 'date:Y-m-d',
            'dia_facturacion' => 'integer',
            'alta_centimos' => 'integer',
            'cuota_centimos' => 'integer',
        ];
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoServicio::class, 'contrato_id');
    }

    public function oferta(): BelongsTo
    {
        return $this->belongsTo(OfertaComercial::class, 'oferta_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'registrado_por');
    }
}
