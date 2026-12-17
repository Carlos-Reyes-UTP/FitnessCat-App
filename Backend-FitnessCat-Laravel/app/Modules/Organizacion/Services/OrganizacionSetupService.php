<?php

namespace App\Modules\Organizacion\Services;

use App\Modules\Inventario\Models\Almacen;
use App\Modules\Organizacion\Models\Area;
use App\Modules\Auth\Models\Permiso;
use App\Modules\Ventas\Models\PuntoVenta;
use App\Modules\Auth\Models\Rol;
use App\Modules\Auth\Models\RolPermiso;

class OrganizacionSetupService
{
    /**
     * Crea los 8 roles predeterminados de Fitnesscat v4 y asigna sus permisos según la matriz oficial.
     *
     * @return array<string, Rol>
     */
    public function crearRolesPredeterminados(int $organizacionId): array
    {
        $permisosPorCodigo = Permiso::pluck('id', 'codigo')->all();
        $roles = [];

        foreach (Rol::PLANTILLA_PREDETERMINADOS as $nombre => $codigos) {
            $rol = Rol::create([
                'organizacion_id' => $organizacionId,
                'nombre' => $nombre,
                'predeterminado' => 1,
            ]);

            foreach ($codigos as $codigo) {
                if (isset($permisosPorCodigo[$codigo])) {
                    RolPermiso::create([
                        'organizacion_id' => $organizacionId,
                        'rol_id' => $rol->id,
                        'permiso_id' => $permisosPorCodigo[$codigo],
                    ]);
                }
            }

            $roles[$nombre] = $rol;
        }

        return $roles;
    }

    /**
     * Crea el área base ('Recepción') y el punto de venta inicial mixto vinculado al almacén Principal
     * (el cual es creado automáticamente por el trigger PostgreSQL `sede_principal`).
     *
     * @return array{area: Area, almacen: Almacen, punto_venta: PuntoVenta}
     */
    public function crearEstructuraInicialSede(int $organizacionId, int $sedeId): array
    {
        $almacenPrincipal = Almacen::where('organizacion_id', $organizacionId)
            ->where('sede_id', $sedeId)
            ->where('es_principal', true)
            ->firstOrFail();

        $area = Area::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'nombre' => 'Recepción',
            'ubicacion' => 'Piso 1',
        ]);

        $puntoVenta = PuntoVenta::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'area_id' => $area->id,
            'almacen_id' => $almacenPrincipal->id,
            'nombre' => 'Recepción',
            'vende_membresias' => true,
            'vende_productos' => true,
            'activo' => true,
        ]);

        return [
            'area' => $area,
            'almacen' => $almacenPrincipal,
            'punto_venta' => $puntoVenta,
        ];
    }
}
