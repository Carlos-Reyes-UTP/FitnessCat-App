# FitnessCat · Plan de entregas locales

Revisión del 18 de diciembre de 2026 sobre la base local a56d1a8. La numeración sigue el informe del 17 de diciembre. Algunos nombres de pruebas, como WebFase6Test, corresponden a una planificación anterior.

## Estado comprobado

| Fase | Evidencia del repositorio | Trabajo pendiente |
| --- | --- | --- |
| 0 · Entorno | 12 migraciones aplicadas en PostgreSQL local y de prueba | Mantener el aislamiento en cada ejecución. phpunit.xml por sí solo no cambia la base. |
| 1 · Ventas y caja | VentaService, PagoService, TurnoCajaService y ConsistenciaCajaTest | Conservar el cobro con un medio hasta priorizar pagos mixtos. |
| 2 · Equipo | PersonalService y PersonalRolesTest cubren roles combinados, alcance y protección del propietario | Sustituir el vínculo directo por consentimiento en el flujo de invitaciones. |
| 3 · SaaS | AdministracionSaasTest cubre contratos, vigencia, gracia, suspensión y licencias | Acordar cuotas, cambios de plan, cobro recurrente y salida del cliente. |
| 4 · Socios | MembresiasAccesoTest cubre renovaciones anticipadas, pausas, aforo, horarios y sesiones | Acordar renovación vencida, matrícula, cambios, saldos y pases. |
| 5 · Auditoría | Cierre, aprobación independiente y bitácora comprobados con dos usuarios de prueba | Resolver la política para un único responsable. |
| 6 · Cuentas | Bajas, invitaciones, vinculación, recuperación, revocación de sesiones y verificación del propietario implementadas | Validar entrega SMTP y apertura de enlaces desde el correo real del piloto. |
| 7 · Automatizaciones | routes/console.php conserva el ejemplo inspire | Programar tareas, reintentos, avisos y seguimiento. |
| 8 · Extensiones | El informe enumera opciones del piloto | Priorizar cada opción antes de desarrollarla. |

La referencia v4 describe el modelo inicial. Para las pruebas se utilizó el SQL del repositorio en una base nueva. El SQL del paquete de práctica y sus datos quedan separados. Se mantiene el alcance de inventario sin lotes ni transferencias.

## Orden propuesto

Cada fila es una entrega revisable. La complejidad es relativa y depende de las reglas pendientes.

| Bloque | Complejidad | Resultado y criterio de aceptación |
| --- | --- | --- |
| 6A · Bajas, completada | Baja | Al retirar A, limpiar organización y sede obsoletas, denegar A y permitir B con el mismo token. Al retirar B, revocar tokens y recordatorio y cerrar la sesión en la siguiente petición web protegida del gimnasio. |
| 6B · Invitaciones pendientes, implementada | Media | Guardar destinatario, organización, invitador, roles con alcance, huella del enlace, estado y caducidad. Validar permisos y plan. Cancelar o reenviar invalida el enlace anterior. Sin personal activo ni secretos en bitácora. |
| 6C · Aceptación y rechazo, implementada | Alta | El destinatario ve gimnasio y alcances. Una cuenta nueva establece su clave y verifica su correo. Una existente confirma su clave actual y conserva sus roles anteriores. Se revalidan permisos, licencia, sedes y áreas antes de conceder acceso. Ambas respuestas consumen el enlace. |
| 6D · Recuperación, implementada | Media | Solicitud uniforme, límite de intentos y enlace de un solo uso. Restablecer revoca todas las sesiones. Cambiar la clave desde el perfil conserva únicamente la sesión web o el token que inició el cambio. |
| 6E · Propietario, implementada | Media | Verificar el correo y confirmar la contraseña elegida antes de crear el gimnasio. La fecha de confirmación en Lima es el día 1. Las escrituras por prueba se cierran al empezar el día 15. |
| 5 · Recorrido de caja validado en local | Baja | Dos sesiones independientes. Abrir con S/ 100, vender S/ 5 en efectivo y S/ 4 por Yape, ingresar S/ 20 y retirar S/ 13 entre retiro y gasto. Esperar S/ 112, declarar S/ 110 y comprobar motivo, aprobación ajena única y bitácora. |
| 3 · Cierre comercial | Alta | Definir límites por oferta, fechas y prorrateo. Probar reducción con exceso de recursos sin pérdida de datos, renovación, exportación y baja en dos organizaciones. |
| 4 · Cierre operativo | Alta | Acordar fecha de renovación vencida, tolerancia, matrícula y tratamiento de sesiones y saldos. Probar día límite, cambio de plan y siguiente ingreso. |
| 7A · Ejecución periódica | Media | Configurar programador y colas. Registrar último resultado por tarea y organización. Ejecutar dos veces para la misma fecha de Lima y recuperar ejecuciones atrasadas sin duplicados. |
| 7B · Reglas y avisos | Alta | Aplicar vigencias y pausas con los servicios de 3 y 4. Simular pago reciente, renovación futura y caída del correo. Alertar de turnos abiertos sin cerrarlos. Definir retención antes de depurar invitaciones o solicitudes. Preservar bitácora y cierres. |
| 8 · Piloto | Variable | Primera candidata a evaluar, una venta de S/ 90 con S/ 40 en efectivo y S/ 50 por Yape. Exigir suma exacta, devolución por medio y arqueo coherente. Evaluar por separado tickets, pasarela, pases, compras y dispositivos. |

## Decisiones previas a la próxima entrega

- La fase 6B usa 48 horas por defecto, configurables con `FITNESSCAT_INVITACION_HORAS`. En Personal, elegir «Invitar por correo». Un correo solo puede tener una invitación abierta por gimnasio. Si vence, reenviar o cancelar. Los fallos de entrega dejan la invitación sin enlace válido y permiten reintentar. En Local sin conexión, queda por acordar un canal alternativo verificable.
- El correo usa `APP_URL`. Una dirección localhost solo funciona en el propio equipo. Antes de probar con destinatarios externos, revisar la URL y el transporte SMTP. Las pruebas automatizadas utilizan correo en memoria.
- La base de uso diario quedó actualizada el 18 de diciembre de 2026. El lote 2 incluye las ocho migraciones desde idempotencia hasta registros de propietarios. No hay migraciones pendientes.
- El alta directa queda limitada a cuentas nuevas sin invitaciones no canceladas en ese gimnasio. Para cuentas existentes se requiere invitación. Si ya existe una ficha desactivada en el gimnasio, se conserva la reactivación administrativa. Después de un rechazo se puede emitir una invitación nueva.
- Las sesiones web guardan la versión de acceso del usuario. Tras recuperar la contraseña o perder el último vínculo activo, las sesiones anteriores se rechazan en su siguiente petición aunque se haya reactivado la cuenta. También se invalidan los tokens de Sanctum y la opción de recordar la sesión.
- Desde el inicio de sesión, «¿Olvidaste tu contraseña?» solicita un correo. El enlace dura 60 minutos y puede sustituirse tras 60 segundos. La API admite POST en `/api/auth/recuperar-contrasena` con `correo` y en `/api/auth/restablecer-contrasena` con `token`, `contrasena_nueva` y `contrasena_nueva_confirmation`. Los límites de solicitud son tres por correo y diez por IP al minuto. El restablecimiento permite diez intentos por IP al minuto.

## Activación del propietario

El registro web dirige a `/registro/pendiente`. La opción para reenviar también está en el inicio de sesión. Cada enlace dura 24 horas por defecto, ajustables con `FITNESSCAT_VERIFICACION_PROPIETARIO_HORAS`. El reenvío tiene una espera de 60 segundos e invalida el enlace anterior al emitir uno nuevo. Abrir el correo o visitar el enlace no activa la prueba. Confirmar la contraseña del registro consume el enlace y crea en una transacción el usuario verificado, el gimnasio, su sede, los roles y un contrato. Las fechas de contratos anteriores se conservan.

| POST de la API | Resultado |
| --- | --- |
| `/api/auth/register-organizacion` | 202 con `estado=verificacion_pendiente`. El cliente debe esperar la verificación antes de iniciar sesión. |
| `/api/auth/reenviar-verificacion` | Recibe `correo`. Devuelve 202 con una respuesta genérica. |
| `/api/auth/verificar-propietario` | Recibe `token` y `contrasena` en el cuerpo. Devuelve 201 con el usuario, la organización y el token de acceso. |

Una confirmación el 28 de febrero de 2027, incluso a las 23:20 en Lima, permite usar la prueba hasta el 13 de marzo inclusive. El 14 de marzo a medianoche termina la prueba. Para la fase 7 queda definir la depuración de solicitudes de registro que jamás se confirman.

## Validación integral previa a la fase 7

El 18 de diciembre de 2026 se restauró el respaldo privado `storage/app/private/respaldos/fitnesscat_antes_6e_20261218_025624.dump` en una base temporal. La copia coincidió en las 40 tablas originales y sus 328 filas. Después del ensayo se aplicaron las ocho migraciones en una transacción en la base local. Se comprobaron las firmas de todas las columnas anteriores, los cuatro registros iniciales de migraciones y la coincidencia de las 47 tablas finales con la copia migrada. Hay 13 disparadores activos y ninguna restricción pendiente de validar. El respaldo y su archivo de comprobación quedan fuera de Git.

En la copia migrada pasaron las 149 pruebas con 2.529 aserciones tanto en Local como en Nube simulada. Para las licencias se cargó Sodium por proceso. Pasaron también 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias.

En otra base temporal se registraron dos usuarios ficticios mediante verificación e invitación con correo en memoria. Dos sesiones HTTP con protección CSRF realizaron el recorrido de inventario, ventas y movimientos. El agua bajó de 10 a 8 unidades y la barra de 10 a 9. El cajero recibió 403 al solicitar la bitácora. En navegador se verificaron el arqueo ciego, el rechazo del cierre sin observación, el faltante de S/ 2 y la aprobación por una persona distinta. Se conservó el conteo original y se registró una sola aprobación. También se revisaron los formularios de registro, reenvío, recuperación e invitación. No se enviaron mensajes externos. Se retiraron el servidor de prueba y ambas bases temporales.

## Verificación por entrega

En 6E pasaron 149 pruebas y 2.529 aserciones por modalidad. Las pruebas de alta anteriores ahora recorren la verificación con el correo en memoria. VerificacionPropietarioTest cubre siete casos y 128 aserciones. Pasaron las 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se probó la reversión y reaplicación de la migración. Dos procesos simultáneos en una copia efímera de PostgreSQL produjeron un solo gimnasio, un propietario y un contrato. La segunda confirmación encontró el enlace consumido. Quedan pendientes SMTP real y validación visual en navegador.

En 6D pasaron 142 pruebas y 1.877 aserciones por modalidad. RecuperacionTest cubre 10 casos y 141 aserciones. Pasaron las nueve pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se verificó la reversión y reaplicación de la migración. En una copia efímera de PostgreSQL, dos procesos intentaron restablecer la misma cuenta con un enlace y claves distintas. Solo se confirmó un cambio, la versión aumentó una vez y quedaron cero tokens y enlaces. El correo se probó en memoria y la interfaz mediante HTTP y JavaScript, sin envío SMTP real ni inspección visual en navegador.

En 6C pasaron 132 pruebas y 1.736 aserciones por modalidad. InvitacionesTest incluyó 16 casos y 221 aserciones. Pasaron seis pruebas JavaScript, Vite, Pint y la revisión de diferencias. La migración de respuestas se aplicó, revirtió y reaplicó en la base aislada. Dos procesos concurrentes sobre una copia temporal de PostgreSQL obtuvieron una aceptación y un 410, con un único vínculo y un solo evento de aceptación. El rechazo se audita bajo el invitador como referencia del gimnasio, con el destinatario identificado como origen de la respuesta en los detalles. No se probó SMTP real ni se realizó validación visual en navegador.

En 6B pasaron 124 pruebas y 1.615 aserciones por modalidad, incluidas las ocho pruebas de InvitacionesTest con 107 aserciones. También pasaron las cuatro pruebas de JavaScript, Vite, Pint y la revisión de diferencias. Se probó la reversión y reaplicación en la base aislada. Queda pendiente la verificación visual en navegador y la entrega SMTP real.

En 6A pasaron 116 pruebas y 1.508 aserciones por modalidad. Local y Nube se ejecutaron consecutivamente en la misma base de pruebas, `fitnesscat_test_6a_1218`. Las dos pruebas nuevas están en PersonalRolesTest. También pasaron cuatro pruebas de JavaScript, la compilación de Vite, Pint y la revisión de diferencias. PHP CLI requiere cargar Sodium en este equipo para las firmas de licencias. Se utilizó `php -d extension=sodium vendor/bin/phpunit` con la base de prueba seleccionada previamente.

Usar las credenciales locales del entorno y sobrescribir el nombre de base solo en el proceso de pruebas. No importar el SQL inicial sobre una instalación existente. Ejecutar PHPUnit en Local y Nube, revisar formato y diferencias, probar la interfaz afectada y comprobar la reversión de cualquier migración nueva en una base desechable. Mantener cada entrega local hasta recibir indicación de publicarla.
