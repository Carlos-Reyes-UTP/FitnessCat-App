<?php

return [
    'invitacion_horas' => max(1, (int) env('FITNESSCAT_INVITACION_HORAS', 48)),
    'verificacion_propietario_horas' => max(1, (int) env('FITNESSCAT_VERIFICACION_PROPIETARIO_HORAS', 24)),

    /*
    | Modalidad de despliegue. El código es el mismo; solo cambia la configuración.
    |   local : una instalación por gimnasio (licencia firmada, sin internet obligatorio).
    |   nube  : multi-organización, contratos y periodos de servicio.
    */
    'modalidad' => env('FITNESSCAT_MODALIDAD', 'local'),

    'administradores' => array_map('intval', array_filter(explode(',', (string) env('FITNESSCAT_ADMIN_IDS', '')))),
    'instalacion' => env('FITNESSCAT_INSTALACION'),
    'gracia_dias' => max(0, (int) env('FITNESSCAT_GRACIA_DIAS', 3)),
    'lectura_dias' => max(0, (int) env('FITNESSCAT_LECTURA_DIAS', 7)),

    'max_dias_pausa' => (int) env('FITNESSCAT_MAX_DIAS_PAUSA', 30),

    'moneda' => env('FITNESSCAT_MONEDA', 'PEN'),

    'zona_horaria' => env('FITNESSCAT_ZONA_HORARIA', 'America/Lima'),

    'version' => env('FITNESSCAT_VERSION', '0.1.0'),

    'licencia_clave_publica' => env('FITNESSCAT_LICENCIA_PUBLIC_KEY'),

    'licencia_clave_privada' => env('FITNESSCAT_LICENCIA_PRIVATE_KEY'),

    'aviso_vencimiento_dias' => (int) env('FITNESSCAT_AVISO_VENCIMIENTO_DIAS', 7),
];
