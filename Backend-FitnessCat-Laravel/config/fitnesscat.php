<?php

return [

    /*
    | Modalidad de despliegue. El código es el mismo; solo cambia la configuración.
    |   local : una instalación por gimnasio (licencia firmada, sin internet obligatorio).
    |   nube  : multi-organización, contratos y periodos de servicio.
    */
    'modalidad' => env('FITNESSCAT_MODALIDAD', 'local'),

    'moneda' => env('FITNESSCAT_MONEDA', 'PEN'),

    'zona_horaria' => env('FITNESSCAT_ZONA_HORARIA', 'America/Lima'),

    'version' => env('FITNESSCAT_VERSION', '0.1.0'),
];
