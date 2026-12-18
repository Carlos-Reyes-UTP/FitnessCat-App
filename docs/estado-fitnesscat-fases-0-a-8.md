# FitnessCat · Estado de las fases 0 a 8

**Corte del 18 de diciembre de 2026 · Entorno local**

Se completó el alcance local de las fases **0, 1, 2, 5 y 6**. Las fases **3 y 4** tienen un núcleo operativo con reglas comerciales pendientes. La **7** está por comenzar y la **8** requiere priorización con el gimnasio piloto.

**Próxima entrega recomendada — 7A.** Probar primero que una tarea programada se puede reintentar sin duplicar efectos. Mientras tanto, definir las reglas de las fases 3 y 4 que afectan a 7B. El equipo puede avanzar en 7A sin decidir aún precios ni renovaciones.

Este informe sigue la numeración del plan de producto. El [plan técnico de entregas](plan-fitnesscat-fases.md) contiene las rutas de la API, los casos de prueba y el historial por entrega. Este corte actualiza los pendientes históricos de invitaciones y revisión visual de caja.

## Alcance implementado

| Fase | Estado | Qué se puede probar | Dificultad principal |
|---|---|---|---|
| 0 · Entorno | Completa | Migraciones locales, restauración de respaldo y pruebas aisladas en dos modalidades. | Evitar que las pruebas escriban en la base de uso diario. |
| 1 · Ventas, pagos y caja | Completa para un medio por cobro | Venta, descuento de existencias, pago, movimientos y cierre de turno. | Mantener coherentes ventas, efectivo y existencias al repetir una solicitud. |
| 2 · Personal y permisos | Completa | Roles combinados, permisos por sede y área, protección del propietario y vinculación por invitación desde 6C. | Evitar que el acceso a una sede u organización se extienda a otra. |
| 3 · SaaS y licencias | Parcial | Contratos del software, vigencia, gracia, suspensión y licencias locales. | Cambiar condiciones sin perder datos ni cobrar dos veces. |
| 4 · Membresías y acceso | Parcial | Renovación anticipada, pausas, horarios, aforo y control de sesiones de socios. | Resolver fechas y saldos cuando se superponen contratos o pausas. |
| 5 · Auditoría de caja | Completa con dos responsables | Arqueo ciego, motivo de diferencia, aprobación independiente y bitácora. | Mantener el control en gimnasios atendidos por una sola persona. |
| 6 · Cuentas | Completa en local | Alta verificada, invitaciones, bajas, recuperación y revocación de sesiones. | Garantizar un único uso por enlace y comprobar la entrega fuera del entorno local. |

### Fase 6 por entrega

| Entrega | Resultado verificado |
|---|---|
| 6A · Bajas | Retirar un vínculo conserva los demás gimnasios. Perder el último invalida los accesos anteriores. |
| 6B · Invitaciones | El invitador asigna roles y alcance. Cancelar o reenviar invalida el enlace anterior. Vigencia predeterminada de 48 horas. |
| 6C · Aceptar o rechazar | Una cuenta nueva define su clave. Una existente confirma la suya y conserva sus otros vínculos. Al aceptar se vuelven a comprobar permisos, licencia y alcance. Rechazar consume el enlace sin conceder acceso. |
| 6D · Contraseñas | El enlace de recuperación dura 60 minutos. Restablecer la contraseña revoca los accesos anteriores. Cambiarla desde el perfil conserva el acceso que inició el cambio. |
| 6E · Propietario | El gimnasio se crea al confirmar correo y contraseña. El enlace dura 24 horas y se puede reenviar tras 60 segundos. La fecha de confirmación en Lima cuenta como día 1. Desde el día 15 la prueba deja de autorizar escrituras. |

## Evidencia de la última validación local

- **PostgreSQL.** Se ensayó la restauración y se aplicaron las ocho migraciones pendientes. Quedaron 12 de 12 aplicadas. Se preservaron los datos previos de 40 tablas y 328 filas. La comparación posterior cubrió las 47 tablas finales.
- **Regresión.** Pasaron 149 pruebas PHP con 2 529 aserciones por modalidad, tanto en Local como en Nube simulada. También pasaron 12 pruebas JavaScript, la compilación con Vite, Pint y la revisión de diferencias.
- **Concurrencia.** Dos intentos simultáneos con el mismo enlace produjeron un solo vínculo, un solo restablecimiento o una sola organización, según el flujo.
- **Caja.** Con S/ 100 iniciales, S/ 5 en efectivo, S/ 4 por Yape y movimientos de +20, −10 y −3, el efectivo esperado fue S/ 112. El cajero declaró S/ 110. El sistema exigió motivo y registró una única aprobación por otra persona. Se comprobó también el descuento de inventario.
- **Acceso de demostración.** Se creó FitnessCat Demo con un propietario y se verificaron el inicio de sesión y la apertura del panel. Los datos de demostración pertenecen a la base local. Clonar el repositorio no crea esa cuenta.

Las pruebas usaron correo en memoria. Quedan por validar SMTP real, apertura en el dispositivo del destinatario y operación en un servidor de Nube real. Los resultados anteriores corresponden al corte indicado.

## Trabajo pendiente y criterios de cierre

Las dificultades son estimaciones de complejidad técnica y de negocio. El orden es una propuesta de trabajo y cada entrega se puede validar por separado.

### Cierres de las fases anteriores

| Fase y dificultad | Decisión y plan | Criterio de cierre |
|---|---|---|
| 3 · Alta | Definir límites por oferta, fecha efectiva de cambios, prorrateo, renovación y cobro recurrente. Acordar exportación y baja del cliente. | Probar en dos organizaciones una reducción con exceso de sedes o usuarios, un pago repetido y una baja. Preservar datos, aislar organizaciones y registrar un único cobro. |
| 4 · Alta | Acordar desde cuándo se renueva una membresía vencida, tolerancia, matrícula, cambios de plan, pases y tratamiento de saldos o sesiones. | Verificar el último día, el día posterior y el siguiente ingreso tras renovar, pausar o cambiar de plan. Comprobar fechas, saldo y sesiones restantes. |
| 5 · Media | Decidir quién revisa diferencias si trabaja una sola persona. Conservar la regla actual de aprobación independiente hasta acordarlo. | Probar el caso de un único responsable y el de dos. Conservar conteo, motivo, identidad y fecha de revisión. |
| 6 · Media | Configurar una URL accesible y un buzón autorizado para el piloto. Definir cómo verificar la identidad si el equipo local no tiene conexión. | Abrir invitación, recuperación y alta desde correo real. Verificar reenvío, caducidad, enlace sustituido y recuperación ante fallo de entrega. |

### Fase 7 · Automatizaciones

El [archivo de consola](../Backend-FitnessCat-Laravel/routes/console.php) conserva el ejemplo inicial. Las validaciones al operar ya protegen varios flujos. Falta ejecutar tareas cuando nadie abre la aplicación.

#### 7A · Programador y colas · Dificultad media

1. Crear una tarea de prueba sin efectos comerciales y programarla con Laravel. Documentar cómo arrancar el programador y el trabajador de colas en Local y Nube.
2. Identificar cada ejecución por organización, tarea y periodo. Impedir que dos trabajadores procesen el mismo efecto a la vez.
3. Registrar inicio, fin, resultado, intentos y último error. Establecer límites de reintento y recuperar periodos omitidos tras un apagado.
4. Probar dos organizaciones, dos ejecuciones simultáneas, medianoche en Lima, fallo transitorio y reinicio tras un día sin servicio.

**Cierre de 7A.** Cada organización obtiene un solo resultado por periodo. Se puede consultar el último resultado, distinguir fallos pendientes y recuperar el trabajo atrasado sin repetir lo ya completado.

#### 7B · Reglas y avisos · Dificultad alta

| Orden | Entrega | Riesgo y prueba de aceptación |
|---|---|---|
| 1 | Contratos del software | Releer pagos y vigencia antes de actuar. Un pago reciente debe impedir una suspensión incorrecta. Depende de las reglas de la fase 3. |
| 2 | Membresías | Reutilizar las reglas de la fase 4. Una renovación futura o una pausa debe respetarse al cambiar de día. |
| 3 | Avisos | Definir destinatarios, canales y frecuencia. Evaluar de 10 a 15 días de inactividad como umbral configurable. Simular una caída del correo y comprobar que el reintento no repite avisos ya entregados. |
| 4 | Turnos abiertos | Definir el tiempo de alerta y el responsable. Avisar una sola vez por periodo sin cerrar el turno ni inventar un conteo. |
| 5 | Limpieza | Aprobar plazos de conservación para invitaciones, registros pendientes y solicitudes repetidas. Previsualizar qué se eliminaría y comprobar en una copia que cierres y bitácora se conservan. |

### Fase 8 · Funciones para el piloto

Elegir una función por entrega según frecuencia de uso, coste y dependencia de terceros. La primera candidata es el pago mixto. Las demás opciones siguen abiertas.

| Candidata | Dificultad | Prueba o decisión previa |
|---|---|---|
| Pagos mixtos y devoluciones | Alta | Cobrar S/ 90 con S/ 40 en efectivo y S/ 50 por Yape. Rechazar sumas incorrectas, repetir la solicitud y devolver por medio sin descuadrar caja. |
| Tickets, series y correlativos | Media | Acordar formato y probar ventas simultáneas sin repetir número. Evaluar la facturación electrónica por separado. |
| Cuotas y cambios de plan del software | Alta | Aplicar las decisiones de la fase 3 y verificar una reducción con recursos por encima del límite. |
| Pasarela de cobros | Alta | Seleccionar proveedor y probar en su entorno de pruebas confirmaciones auténticas, repetidas y fuera de orden. |
| Pases, promociones y abonos | Alta | Aplicar las reglas de la fase 4 y comprobar vencimiento, saldo y acceso tras cambiar de membresía. |
| Compras, costes y margen | Media a alta | Definir el método de coste y conciliar compras, devoluciones, mermas y consumo interno con existencias. |
| Asistencia laboral y dispositivos | Alta | Separar la jornada del trabajador del aforo de socios. Validar lectores o molinetes con el equipo disponible. |

## Cómo retomar el desarrollo

1. Empezar por 7A y registrar las decisiones comerciales pendientes antes de activar 7B.
2. Confirmar que PHPUnit apunta a una base aislada. El archivo `phpunit.xml` por sí solo no cambia la base. En el equipo actual PHP CLI requiere cargar Sodium para las pruebas de licencias.
3. Por cada entrega, comprobar Local y Nube simulada, pruebas JavaScript y compilación cuando corresponda. Ensayar migraciones y reversión en una copia desechable.
4. Registrar resultados, límites conocidos y decisiones antes de pasar a la siguiente entrega. Mantener credenciales, archivos de entorno y respaldos fuera del repositorio.
