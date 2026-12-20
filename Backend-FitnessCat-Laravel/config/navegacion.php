<?php

/*
| Menú lateral declarativo. Cada entrada del sidebar agrupa una o más vistas internas
| (que ya se navegan con las pestañas horizontales de cada módulo). El ítem se muestra
| si al menos una de sus vistas es accesible:
|   - la ruta nombrada existe (así el menú crece a medida que se construyen módulos),
|   - el usuario tiene AL MENOS UNO de los permisos indicados (vacío = cualquiera),
|   - el plan de la organización incluye la función indicada (null = siempre).
| El enlace apunta a la primera vista accesible y el ítem queda activo en cualquiera
| de ellas. Esto es solo experiencia de usuario: la seguridad real está en los
| middleware de ruta.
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
            'titulo' => 'Asistencia del personal', 'icono' => 'users',
            'items' => [
                ['titulo' => 'Asistencia del personal', 'ruta' => 'asistencia.index'],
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
            'titulo' => 'Ventas y caja', 'icono' => 'receipt',
            'items' => [
                ['titulo' => 'Ventas', 'ruta' => 'ventas.index', 'permisos' => ['ventas.crear', 'ventas.cobrar', 'ingresos.ver'], 'funcion' => 'ventas'],
                ['titulo' => 'Caja y turnos', 'ruta' => 'caja.index', 'permisos' => ['caja.operar', 'ingresos.ver'], 'funcion' => 'cierre_caja'],
                ['titulo' => 'Pagos', 'ruta' => 'pagos.index', 'permisos' => ['membresias.cobrar', 'ventas.cobrar', 'ingresos.ver'], 'funcion' => 'pagos'],
                ['titulo' => 'Devoluciones', 'ruta' => 'devoluciones.index', 'permisos' => ['ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver'], 'funcion' => 'pagos'],
            ],
        ],
        [
            'titulo' => 'Catálogo e inventario', 'icono' => 'box',
            'items' => [
                ['titulo' => 'Productos', 'ruta' => 'productos.index', 'permisos' => ['precios.cambiar', 'inventario.ingresar'], 'funcion' => 'ventas'],
                ['titulo' => 'Categorías', 'ruta' => 'categorias.index', 'permisos' => ['precios.cambiar', 'inventario.ingresar'], 'funcion' => 'ventas'],
                ['titulo' => 'Existencias', 'ruta' => 'inventario.index', 'permisos' => ['inventario.ver', 'inventario.ingresar'], 'funcion' => 'inventario'],
                ['titulo' => 'Compras y margen', 'ruta' => 'compras.index', 'permisos' => ['inventario.ingresar', 'ingresos.ver'], 'funcion' => 'inventario'],
                ['titulo' => 'Movimientos de inventario', 'ruta' => 'inventario.movimientos', 'permisos' => ['inventario.ver', 'inventario.ingresar'], 'funcion' => 'movimientos_detallados'],
                ['titulo' => 'Registrar movimiento', 'ruta' => 'inventario.movimientos.crear', 'permisos' => ['inventario.ingresar'], 'funcion' => 'inventario'],
            ],
        ],
    ]],

    ['grupo' => 'Administración', 'items' => [
        [
            'titulo' => 'Equipo y sedes', 'icono' => 'shield',
            'items' => [
                ['titulo' => 'Personal', 'ruta' => 'personal.index', 'permisos' => ['personal.gestionar', 'roles.gestionar']],
                ['titulo' => 'Horarios', 'ruta' => 'horarios.index', 'permisos' => ['personal.gestionar']],
                ['titulo' => 'Roles y permisos', 'ruta' => 'roles.index', 'permisos' => ['roles.gestionar']],
                ['titulo' => 'Sedes', 'ruta' => 'sedes.index', 'permisos' => ['roles.gestionar', 'personal.gestionar']],
                ['titulo' => 'Áreas', 'ruta' => 'areas.index', 'permisos' => ['personal.gestionar', 'roles.gestionar'], 'funcion' => 'gestion_areas'],
                ['titulo' => 'Puntos de venta', 'ruta' => 'puntos-venta.index', 'permisos' => ['personal.gestionar', 'roles.gestionar', 'precios.cambiar']],
                ['titulo' => 'Almacenes', 'ruta' => 'almacenes.index', 'permisos' => ['inventario.ver', 'inventario.ingresar']],
            ],
        ],
        [
            'titulo' => 'Mi gimnasio', 'icono' => 'building',
            'items' => [
                ['titulo' => 'Organización', 'ruta' => 'organizacion.index', 'permisos' => ['roles.gestionar']],
                ['titulo' => 'Reporte de ventas', 'ruta' => 'reportes.ventas', 'permisos' => ['ingresos.ver'], 'funcion' => 'ventas'],
                ['titulo' => 'Estado de licencia', 'ruta' => 'licencia.index', 'permisos' => ['suscripcion.gestionar'], 'modalidad' => 'local'],
                ['titulo' => 'Suscripción', 'ruta' => 'suscripcion.index', 'permisos' => ['suscripcion.gestionar'], 'modalidad' => 'nube'],
            ],
        ],
    ]],
];
