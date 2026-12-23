<?php

/*
| Menú lateral declarativo. Cada entrada del sidebar agrupa una o más vistas internas
| (que ya se navegan con las pestañas horizontales de cada módulo). El ítem se muestra
| si al menos una de sus vistas es accesible:
|   - la ruta nombrada existe (así el menú crece a medida que se construyen módulos),
|   - el usuario tiene AL MENOS UNO de los permisos indicados (vacío = cualquiera),
|   - el plan de la organización incluye la función indicada (null = siempre).
| El enlace apunta a la primera vista accesible y el ítem queda activo en cualquiera
| de ellas (o en los patrones secundarios de `rutas_activas`). Esto es solo
| experiencia de usuario: la seguridad real está en los middleware de ruta.
*/
return [
    ['grupo' => 'Operación', 'items' => [
        [
            'titulo' => 'Dashboard', 'icono' => 'home',
            'items' => [
                ['titulo' => 'Dashboard', 'ruta' => 'dashboard'],
            ],
        ],
        [
            'titulo' => 'Control de acceso', 'icono' => 'qr',
            'items' => [
                ['titulo' => 'Recepción QR', 'ruta' => 'acceso.index', 'permisos' => ['accesos.registrar'], 'funcion' => 'acceso'],
                ['titulo' => 'Historial de accesos', 'ruta' => 'accesos.index', 'permisos' => ['accesos.registrar'], 'funcion' => 'acceso'],
            ],
        ],
        [
            'titulo' => 'Punto de venta', 'icono' => 'cart',
            'items' => [
                ['titulo' => 'Punto de venta', 'ruta' => 'pos.index', 'permisos' => ['ventas.crear'], 'funcion' => 'ventas'],
            ],
        ],
    ]],

    ['grupo' => 'Gestión', 'items' => [
        [
            'titulo' => 'Socios', 'icono' => 'users',
            'items' => [
                ['titulo' => 'Socios', 'ruta' => 'socios.index', 'permisos' => ['socios.registrar', 'socios.asignados'], 'funcion' => 'socios'],
                ['titulo' => 'Membresías', 'ruta' => 'membresias.index', 'permisos' => ['membresias.renovar', 'membresias.cobrar', 'socios.asignados'], 'funcion' => 'membresias'],
                ['titulo' => 'Planes y tarifas', 'ruta' => 'planes.index', 'permisos' => ['precios.cambiar'], 'funcion' => 'membresias'],
            ],
        ],
        [
            'titulo' => 'Caja y cobros', 'icono' => 'receipt',
            'rutas_activas' => ['devoluciones.*'],
            'items' => [
                ['titulo' => 'Caja y turnos', 'ruta' => 'caja.index', 'permisos' => ['caja.operar', 'ingresos.ver'], 'funcion' => 'cierre_caja'],
                ['titulo' => 'Cobros y pagos', 'ruta' => 'pagos.index', 'permisos' => ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver'], 'funcion' => 'pagos'],
                ['titulo' => 'Ventas', 'ruta' => 'ventas.index', 'permisos' => ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], 'funcion' => 'ventas'],
            ],
        ],
        [
            'titulo' => 'Inventario', 'icono' => 'box',
            'rutas_activas' => ['categorias.*', 'inventario.*'],
            'items' => [
                ['titulo' => 'Productos y stock', 'ruta' => 'productos.index', 'permisos' => ['precios.cambiar', 'inventario.ingresar'], 'funcion' => 'ventas'],
                ['titulo' => 'Compras y margen', 'ruta' => 'compras.index', 'permisos' => ['inventario.ingresar', 'ingresos.ver'], 'funcion' => 'inventario'],
                ['titulo' => 'Movimientos de inventario', 'ruta' => 'inventario.movimientos', 'permisos' => ['inventario.ver', 'inventario.ingresar'], 'funcion' => 'movimientos_detallados'],
            ],
        ],
        [
            'titulo' => 'Reportes', 'icono' => 'chart',
            'items' => [
                ['titulo' => 'Reporte de ventas', 'ruta' => 'reportes.ventas', 'permisos' => ['ingresos.ver'], 'funcion' => 'ventas'],
            ],
        ],
    ]],

    ['grupo' => 'Equipo', 'items' => [
        [
            'titulo' => 'Equipo', 'icono' => 'users',
            'items' => [
                ['titulo' => 'Asistencia', 'ruta' => 'asistencia.index'],
                ['titulo' => 'Horarios', 'ruta' => 'horarios.index', 'permisos' => ['personal.gestionar']],
                ['titulo' => 'Personal', 'ruta' => 'personal.index', 'permisos' => ['personal.gestionar', 'roles.gestionar']],
            ],
        ],
    ]],

    ['grupo' => 'Configuración', 'items' => [
        [
            'titulo' => 'Sedes e infraestructura', 'icono' => 'building',
            'items' => [
                ['titulo' => 'Organización', 'ruta' => 'organizacion.index', 'permisos' => ['roles.gestionar']],
                ['titulo' => 'Sedes', 'ruta' => 'sedes.index', 'permisos' => ['roles.gestionar', 'personal.gestionar']],
                ['titulo' => 'Áreas', 'ruta' => 'areas.index', 'permisos' => ['personal.gestionar', 'roles.gestionar'], 'funcion' => 'gestion_areas'],
                ['titulo' => 'Almacenes', 'ruta' => 'almacenes.index', 'permisos' => ['inventario.ver', 'inventario.ingresar']],
                ['titulo' => 'Puntos de venta', 'ruta' => 'puntos-venta.index', 'permisos' => ['personal.gestionar', 'roles.gestionar', 'precios.cambiar']],
            ],
        ],
        [
            'titulo' => 'Roles y permisos', 'icono' => 'shield',
            'items' => [
                ['titulo' => 'Roles y permisos', 'ruta' => 'roles.index', 'permisos' => ['roles.gestionar']],
            ],
        ],
        [
            'titulo' => 'Licencia', 'icono' => 'star',
            'items' => [
                ['titulo' => 'Estado de licencia', 'ruta' => 'licencia.index', 'permisos' => ['suscripcion.gestionar'], 'modalidad' => 'local'],
            ],
        ],
        [
            'titulo' => 'Suscripción', 'icono' => 'star',
            'items' => [
                ['titulo' => 'Suscripción', 'ruta' => 'suscripcion.index', 'permisos' => ['suscripcion.gestionar'], 'modalidad' => 'nube'],
            ],
        ],
    ]],
];
