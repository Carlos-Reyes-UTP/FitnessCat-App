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
    'respaldos' => [
        'automaticos' => env('FITNESSCAT_RESPALDOS_AUTOMATICOS', false),
        'directorio' => env('FITNESSCAT_RESPALDOS_DIR'),
        'bin' => env('FITNESSCAT_PG_BIN'),
    ],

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
    'avisos_socios_enviar' => env('FITNESSCAT_AVISOS_SOCIOS_ENVIAR', false) === true,
    'socios_vencimiento_dias' => max(1, (int) env('FITNESSCAT_SOCIOS_VENCIMIENTO_DIAS', 7)),
    'socios_inactividad_dias' => max(1, (int) env('FITNESSCAT_SOCIOS_INACTIVIDAD_DIAS', 14)),
    'turno_alerta_horas' => max(1, (int) env('FITNESSCAT_TURNO_ALERTA_HORAS', 12)),
    'turno_inactividad_minutos' => max(1, (int) env('FITNESSCAT_TURNO_INACTIVIDAD_MINUTOS', 60)),
    'limpieza' => [
        'aplicar' => env('FITNESSCAT_LIMPIEZA_APLICAR', false) === true,
        'solicitudes_dias' => (int) env('FITNESSCAT_RETENCION_SOLICITUDES_DIAS', 90),
        'invitaciones_dias' => (int) env('FITNESSCAT_RETENCION_INVITACIONES_DIAS', 30),
        'registros_dias' => (int) env('FITNESSCAT_RETENCION_REGISTROS_DIAS', 7),
        'tokens_dias' => (int) env('FITNESSCAT_RETENCION_TOKENS_DIAS', 1),
    ],
];
