<?php

namespace App\Modules\Membresias\Models;

use App\Models\Concerns\PerteneceAOrganizacion;
use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Socios\Models\Socio;
use App\Modules\Ventas\Models\Pago;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Membresia extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'membresias';

    public $timestamps = false;

    protected $hidden = ['estado_vigencia', 'proximo_cambio', 'huella_documento'];

    protected $fillable = [
        'organizacion_id',
        'sede_id',
        'socio_id',
        'plan_id',
        'personal_id',
        'fecha_inicio',
        'fin_exclusivo',
        'precio_centimos', 'sesiones', 'hora_inicio', 'hora_fin',
        'cancelado_en',
        'registrado_en',
        'clave_solicitud',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'fin_exclusivo' => 'date:Y-m-d',
            'precio_centimos' => 'integer',
            'cancelado_en' => 'datetime',
            'registrado_en' => 'datetime',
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

    public function socio(): BelongsTo
    {
        return $this->belongsTo(Socio::class, 'socio_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Personal::class, 'personal_id');
    }

    public function sedesPermitidas(): BelongsToMany
    {
        return $this->belongsToMany(Sede::class, 'membresias_sedes', 'membresia_id', 'sede_id')
            ->withPivot(['id', 'organizacion_id']);
    }

    public function entradas(): HasMany
    {
        return $this->hasMany(RegistroAcceso::class, 'membresia_id')->where('resultado', 'permitido');
    }

    public function scopeSinPausa(Builder $query, string $dia): void
    {
        $query->whereDoesntHave('pausas', fn ($q) => $q->where('fecha_inicio', '<=', $dia)->where('fin_exclusivo', '>', $dia));
    }

    public function pausas(): HasMany
    {
        return $this->hasMany(PausaMembresia::class, 'membresia_id');
    }

    public function pausada(string $dia): bool
    {
        return $this->vigenciaEn($dia)['estado_vigencia'] === 'pausada';
    }

    /** @return array{estado_vigencia:string, proximo_cambio:?string} */
    public function vigenciaEn(string $dia): array
    {
        if ($this->cancelado_en !== null) {
            return ['estado_vigencia' => 'cancelada', 'proximo_cambio' => null];
        }
        $inicio = $this->fecha_inicio->toDateString();
        $fin = $this->fin_exclusivo->toDateString();
        if ($dia < $inicio) {
            return ['estado_vigencia' => 'programada', 'proximo_cambio' => $inicio];
        }
        if ($dia >= $fin) {
            return ['estado_vigencia' => 'vencida', 'proximo_cambio' => null];
        }

        $siguiente = $fin;
        foreach ($this->pausas as $pausa) {
            if ($pausa->fecha_inicio <= $dia && $dia < $pausa->fin_exclusivo) {
                return ['estado_vigencia' => 'pausada', 'proximo_cambio' => min($fin, $pausa->fin_exclusivo)];
            }
            if ($pausa->fecha_inicio > $dia) {
                $siguiente = min($siguiente, $pausa->fecha_inicio);
            }
        }

        return ['estado_vigencia' => 'vigente', 'proximo_cambio' => $siguiente];
    }

    /** @return array{estado_vigencia:string, proximo_cambio:?string} */
    public function getVigenciaAttribute(): array
    {
        return $this->vigenciaEn(now('America/Lima')->toDateString());
    }

    private const SALDO = 'membresias.precio_centimos - (select coalesce(sum(p.importe_centimos -
        (select coalesce(sum(d.importe_centimos), 0) from devoluciones d where d.pago_id = p.id)), 0)
        from pagos p where p.membresia_id = membresias.id)';

    public function scopeConSaldo(Builder $query, bool $soloPendientes = false): Builder
    {
        if ($soloPendientes) {
            $query->whereRaw(self::SALDO.' > 0');
        }

        return $query->select('membresias.*')->selectRaw('('.self::SALDO.')::bigint as saldo_centimos');
    }

    public function impedimentoPago(string $dia): ?string
    {
        if ($this->saldo_centimos <= 0) {
            return null;
        }
        if ($this->bloqueo_saldo_desde && $dia >= $this->bloqueo_saldo_desde) {
            return 'Saldo vencido de la membresía';
        }
        $pagado = $this->precio_centimos - $this->saldo_centimos;
        if ($pagado <= 0) {
            return 'Falta el primer abono de la membresía';
        }

        return $pagado < $this->abono_minimo_centimos ? 'Abono inferior al mínimo de la membresía' : null;
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'membresia_id');
    }
}
