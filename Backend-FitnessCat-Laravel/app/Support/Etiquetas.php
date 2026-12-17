<?php

namespace App\Support;

class Etiquetas
{
    private const FUNCIONES = [
        'socios' => 'Gestión de socios',
        'membresias' => 'Membresías y tarifas',
        'acceso' => 'Control de acceso QR',
        'ventas' => 'Punto de venta y productos',
        'pagos' => 'Cobros y devoluciones',
        'cierre_caja' => 'Apertura y cierre de caja',
        'inventario' => 'Control de inventario',
        'bajo_inventario' => 'Alertas de stock bajo',
        'movimientos_detallados' => 'Historial de movimientos',
        'gestion_areas' => 'Áreas por sede',
        'multiples_almacenes' => 'Múltiples almacenes',
        'multiples_puntos_venta' => 'Múltiples puntos de venta',
        'productos_por_punto_venta' => 'Catálogo por punto de venta',
        'permisos_personalizados' => 'Roles y permisos personalizados',
        'multiples_sedes' => 'Múltiples sedes',
        'reportes_detallados' => 'Reportes detallados',
        'informes_turno' => 'Informes de turno',
        'informes_consolidados' => 'Reportes consolidados',
        'cajas_por_area' => 'Cajas por área',
        'exportacion' => 'Exportación a Excel y CSV',
    ];

    private const MODULOS_PERMISO = [
        'socios' => 'Socios',
        'membresias' => 'Membresías',
        'accesos' => 'Control de acceso',
        'rutinas' => 'Entrenamiento',
        'ventas' => 'Ventas',
        'caja' => 'Caja',
        'inventario' => 'Inventario',
        'precios' => 'Tarifas y precios',
        'ingresos' => 'Reportes e ingresos',
        'personal' => 'Equipo',
        'roles' => 'Permisos',
        'suscripcion' => 'Licencia',
        'pedidos' => 'Pedidos',
    ];

    public static function funcion(string $codigo): string
    {
        return self::FUNCIONES[$codigo] ?? str_replace('_', ' ', ucfirst($codigo));
    }

    public static function moduloPermiso(string $prefijo): string
    {
        return self::MODULOS_PERMISO[$prefijo] ?? ucfirst($prefijo);
    }
}
