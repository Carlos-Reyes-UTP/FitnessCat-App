<?php

namespace App\Modules\Auth\Models;

use App\Modules\Organizacion\Models\Organizacion;

use App\Models\Concerns\PerteneceAOrganizacion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rol extends Model
{
    use PerteneceAOrganizacion;

    protected $table = 'roles';

    public $timestamps = false;

    /**
     * Plantilla de roles predeterminados y sus códigos de permiso (Matriz_permisos_Fitnesscat_v4.xlsx).
     */
    public const PLANTILLA_PREDETERMINADOS = [
        'Propietario' => [
            'socios.registrar',
            'membresias.renovar',
            'accesos.registrar',
            'socios.asignados',
            'rutinas.gestionar',
            'ventas.crear',
            'inventario.ver',
            'inventario.ingresar',
            'precios.cambiar',
            'membresias.cobrar',
            'ventas.cobrar',
            'caja.operar',
            'ventas.anular',
            'pedidos.preparar',
            'ingresos.ver',
            'personal.gestionar',
            'roles.gestionar',
            'suscripcion.gestionar',
        ],
        'Administrador' => [
            'socios.registrar',
            'membresias.renovar',
            'accesos.registrar',
            'socios.asignados',
            'rutinas.gestionar',
            'ventas.crear',
            'inventario.ver',
            'inventario.ingresar',
            'precios.cambiar',
            'membresias.cobrar',
            'ventas.cobrar',
            'caja.operar',
            'ventas.anular',
            'pedidos.preparar',
            'ingresos.ver',
            'personal.gestionar',
        ],
        'Recepcionista' => [
            'socios.registrar',
            'membresias.renovar',
            'accesos.registrar',
            'socios.asignados',
            'membresias.cobrar',
            'caja.operar',
        ],
        'Entrenador' => [
            'accesos.registrar',
            'socios.asignados',
            'rutinas.gestionar',
        ],
        'Vendedor' => [
            'ventas.crear',
            'inventario.ver',
            'ventas.cobrar',
            'caja.operar',
        ],
        'Encargado de inventario' => [
            'inventario.ver',
            'inventario.ingresar',
        ],
        'Cajero' => [
            'membresias.cobrar',
            'ventas.cobrar',
            'caja.operar',
        ],
        'Personal de cocina' => [
            'inventario.ver',
            'pedidos.preparar',
        ],
    ];

    protected $fillable = [
        'organizacion_id',
        'nombre',
        'predeterminado',
    ];

    protected function casts(): array
    {
        return [
            'predeterminado' => 'integer',
        ];
    }

    public function organizacion(): BelongsTo
    {
        return $this->belongsTo(Organizacion::class, 'organizacion_id');
    }

    public function permisos(): BelongsToMany
    {
        return $this->belongsToMany(Permiso::class, 'rol_permisos', 'rol_id', 'permiso_id')
            ->withPivot(['id', 'organizacion_id']);
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AsignacionRol::class, 'rol_id');
    }
}
