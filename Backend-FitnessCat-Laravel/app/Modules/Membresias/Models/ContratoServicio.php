<?php

namespace App\Modules\Membresias\Models;

use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ContratoServicio extends Model
{
    protected $table = 'contratos_servicio';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'modalidad',
        'sede_id',
        'oferta_inicial_id',
        'inicio_prueba',
        'fin_prueba_exclusivo',
        'fecha_cancelacion',
        'fundador',
    ];

    protected function casts(): array
    {
        return [
            'inicio_prueba' => 'date:Y-m-d',
            'fin_prueba_exclusivo' => 'date:Y-m-d',
            'fecha_cancelacion' => 'date:Y-m-d',
            'fundador' => 'integer',
            'vigencia_saas_hasta' => 'date:Y-m-d',
            'aviso_saas' => 'boolean',
            'revisado_saas_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class, 'sede_id');
    }

    public function ofertaInicial(): BelongsTo
    {
        return $this->belongsTo(OfertaComercial::class, 'oferta_inicial_id');
    }

    public function ofertaRenovacion(): BelongsTo
    {
        return $this->belongsTo(OfertaComercial::class, 'oferta_renovacion_id');
    }

    public function siguienteInicio(): string
    {
        $fin = $this->periodos->max('fin_exclusivo') ?? $this->fin_prueba_exclusivo;

        return max($fin->toDateString(), now('America/Lima')->toDateString());
    }

    public function periodos(): HasMany
    {
        return $this->hasMany(PeriodoServicio::class, 'contrato_id');
    }

    public function licenciaLocal(): HasOne
    {
        return $this->hasOne(LicenciaLocal::class, 'contrato_id');
    }
}
