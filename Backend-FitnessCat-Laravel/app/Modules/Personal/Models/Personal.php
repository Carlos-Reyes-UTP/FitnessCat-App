<?php

namespace App\Modules\Personal\Models;

use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Auth\Models\Usuario;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Personal extends Model
{
    protected $table = 'personal';

    public $timestamps = false;

    protected $fillable = [
        'organizacion_id',
        'usuario_id',
        'desactivado_en',
    ];

    protected function casts(): array
    {
        return [
            'desactivado_en' => 'datetime',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function sedes(): BelongsToMany
    {
        return $this->belongsToMany(Sede::class, 'personal_sedes', 'personal_id', 'sede_id')
            ->withPivot(['id', 'organizacion_id']);
    }

    public function asignacionesRoles(): HasMany
    {
        return $this->hasMany(AsignacionRol::class, 'personal_id');
    }

    public function estaActivo(): bool
    {
        return $this->desactivado_en === null;
    }

    public function esPropietario(): bool
    {
        return $this->asignacionesRoles->contains(
            static fn (AsignacionRol $asig): bool => $asig->rol?->nombre === 'Propietario'
        );
    }

    public function tieneAccesoATodasLasSedes(): bool
    {
        return $this->asignacionesRoles->contains(
            static fn (AsignacionRol $asig): bool => $asig->sede_id === null
        );
    }

    /**
     * @return list<int>
     */
    public function sedeIdsPermitidas(): array
    {
        return $this->sedes->pluck('id')
            ->merge($this->asignacionesRoles->pluck('sede_id')->filter())
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function tieneAccesoASede(int $sedeId): bool
    {
        if ($this->tieneAccesoATodasLasSedes()) {
            return true;
        }

        return in_array($sedeId, $this->sedeIdsPermitidas(), true);
    }

    /**
     * Verifica si el empleado posee un permiso según sus asignaciones aditivas de roles
     * respetando el alcance (organización -> sede -> área).
     */
    public function tienePermiso(string $codigo, ?int $sedeId = null, ?int $areaId = null): bool
    {
        foreach ($this->asignacionesRoles as $asig) {
            if (! $asig->rol || ! $asig->rol->permisos->contains('codigo', $codigo)) {
                continue;
            }

            if ($sedeId === null && $areaId === null) {
                return true;
            }

            // Alcance global de organización cubre todas las sedes y áreas.
            if ($asig->sede_id === null) {
                return true;
            }

            if ((int) $asig->sede_id !== $sedeId) {
                continue;
            }

            // Si la operación no pertenece a un área específica, cualquier rol en esa sede autoriza.
            if ($areaId === null) {
                return true;
            }

            // Alcance de sede completa (area_id NULL) o coincidencia exacta del área.
            if ($asig->area_id === null || (int) $asig->area_id === $areaId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $codigos
     */
    public function tieneAlgunPermiso(array $codigos, ?int $sedeId = null, ?int $areaId = null): bool
    {
        foreach ($codigos as $codigo) {
            if ($this->tienePermiso($codigo, $sedeId, $areaId)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function permisosCodigos(?int $sedeId = null, ?int $areaId = null): array
    {
        $codigos = [];

        foreach ($this->asignacionesRoles as $asig) {
            if (! $asig->rol) {
                continue;
            }

            if ($sedeId !== null) {
                if ($asig->sede_id !== null && (int) $asig->sede_id !== $sedeId) {
                    continue;
                }
                if ($areaId !== null && $asig->sede_id !== null && $asig->area_id !== null && (int) $asig->area_id !== $areaId) {
                    continue;
                }
            }

            foreach ($asig->rol->permisos as $permiso) {
                $codigos[$permiso->codigo] = true;
            }
        }

        return array_keys($codigos);
    }

    /**
     * Devuelve null si el permiso aplica a todas las sedes de la organización,
     * o la lista de sede_id donde el empleado posee el permiso.
     *
     * @return list<int>|null
     */
    public function sedeIdsConPermiso(string $codigo): ?array
    {
        $sedes = [];

        foreach ($this->asignacionesRoles as $asig) {
            if (! $asig->rol || ! $asig->rol->permisos->contains('codigo', $codigo)) {
                continue;
            }

            if ($asig->sede_id === null) {
                return null;
            }

            $sedes[(int) $asig->sede_id] = true;
        }

        return array_keys($sedes);
    }

    /**
     * Devuelve null si el permiso cubre todas las áreas de la sede indicada,
     * o la lista de area_id donde el empleado posee el permiso en esa sede.
     *
     * @return list<int>|null
     */
    public function areaIdsConPermisoEnSede(string $codigo, int $sedeId): ?array
    {
        $areas = [];

        foreach ($this->asignacionesRoles as $asig) {
            if (! $asig->rol || ! $asig->rol->permisos->contains('codigo', $codigo)) {
                continue;
            }

            if ($asig->sede_id === null) {
                return null;
            }

            if ((int) $asig->sede_id !== $sedeId) {
                continue;
            }

            if ($asig->area_id === null) {
                return null;
            }

            $areas[(int) $asig->area_id] = true;
        }

        return array_keys($areas);
    }
}
