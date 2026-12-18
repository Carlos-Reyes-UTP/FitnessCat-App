# FitnessCat · Plan de entregas locales

Revisión del 18 de diciembre de 2026 sobre la base local 9ba0e53 y los cambios de la fase 7. La numeración sigue el informe del 17 de diciembre. Algunos nombres de pruebas, como WebFase6Test, corresponden a una planificación anterior.

## Estado comprobado

| Fase | Evidencia del repositorio | Trabajo pendiente |
| --- | --- | --- |
| 0 · Entorno | 18 migraciones aplicadas en PostgreSQL local y de prueba | Mantener el aislamiento en cada ejecución. phpunit.xml por sí solo no cambia la base. |
| 1 · Ventas y caja | VentaService, PagoService, TurnoCajaService y ConsistenciaCajaTest | Conservar el cobro con un medio hasta priorizar pagos mixtos. |
| 2 · Equipo | Roles combinados, alcance, protección del propietario y consentimiento por invitación desde 6C | Mantener la revalidación de permisos y alcance al aceptar. |
| 3 · SaaS | AdministracionSaasTest cubre contratos, vigencia, gracia, suspensión y licencias | Acordar cuotas, cambios de plan, cobro recurrente y salida del cliente. |
| 4 · Socios | MembresiasAccesoTest cubre renovaciones anticipadas, pausas, aforo, horarios y sesiones | Acordar renovación vencida, matrícula, cambios, saldos y pases. |
| 5 · Auditoría | Cierre, aprobación independiente y bitácora comprobados con dos usuarios de prueba | Resolver la política para un único responsable. |
| 6 · Cuentas | Bajas, invitaciones, vinculación, recuperación, revocación de sesiones y verificación del propietario implementadas | Validar entrega SMTP y apertura de enlaces desde el correo real del piloto. |
| 7 · Automatizaciones | Validación integral superada en ambas modalidades | Validar operación en servidor y SMTP, decidir el canal comercial y aprobar retención. Mantener avisos y limpieza en simulación. |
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
| 7A · Ejecución periódica, completada | Media | Se comprobó la recuperación de días omitidos, la concurrencia y la consulta de resultados por organización. |
| 7B.1 · Suscripciones SaaS, completada | Alta | Revisar los contratos de Nube y las renovaciones sin duplicar periodos ni modificar suspensiones manuales. |
| 7B.2 · Membresías, completada | Alta | Actualizar la vigencia y el retorno tras una pausa sin alterar fechas pactadas, pagos, sesiones o renovaciones. |
| 7B.3 · Avisos de socios, completada en local | Media | Se probó el envío simulado y el reintento individual. Falta validar SMTP real para el piloto. |
| 7B.4 · Alertas de caja, completada | Media | Detectar turnos prolongados sin actividad, alertar al personal autorizado y conservar el conteo manual. |
| 7B.5 · Limpieza, implementada | Media | Revisar los conteos diarios con el equipo antes de activar el borrado. |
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

Una confirmación el 28 de febrero de 2027, incluso a las 23:20 en Lima, permite usar la prueba hasta el 13 de marzo inclusive. El 14 de marzo a medianoche termina la prueba. La simulación de 7B.5 cuenta las altas sin confirmar siete días después de vencer el enlace.

## Validación integral previa a la fase 7

El 18 de diciembre de 2026 se restauró el respaldo privado `storage/app/private/respaldos/fitnesscat_antes_6e_20261218_025624.dump` en una base temporal. La copia coincidió en las 40 tablas originales y sus 328 filas. Después del ensayo se aplicaron las ocho migraciones en una transacción en la base local. Se comprobaron las firmas de todas las columnas anteriores, los cuatro registros iniciales de migraciones y la coincidencia de las 47 tablas finales con la copia migrada. Hay 13 disparadores activos y ninguna restricción pendiente de validar. El respaldo y su archivo de comprobación quedan fuera de Git.

En la copia migrada pasaron las 149 pruebas con 2.529 aserciones tanto en Local como en Nube simulada. Para las licencias se cargó Sodium por proceso. Pasaron también 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias.

En otra base temporal se registraron dos usuarios ficticios mediante verificación e invitación con correo en memoria. Dos sesiones HTTP con protección CSRF realizaron el recorrido de inventario, ventas y movimientos. El agua bajó de 10 a 8 unidades y la barra de 10 a 9. El cajero recibió 403 al solicitar la bitácora. En navegador se verificaron el arqueo ciego, el rechazo del cierre sin observación, el faltante de S/ 2 y la aprobación por una persona distinta. Se conservó el conteo original y se registró una sola aprobación. También se revisaron los formularios de registro, reenvío, recuperación e invitación. No se enviaron mensajes externos. Se retiraron el servidor de prueba y ambas bases temporales.

## Validación integral previa a la fase 8

El 18 de diciembre de 2026 se usó PostgreSQL aislado con las 18 migraciones, Sodium y correo en memoria. Se ejecutaron las suites de forma consecutiva.

| Alcance | Local | Nube simulada |
|---|---|---|
| Fase 7, incluida en la regresión | 39 pruebas y 708 aserciones | 39 pruebas y 708 aserciones |
| Regresión PHP completa | 188 pruebas y 3.237 aserciones | 188 pruebas y 3.237 aserciones |

Pasaron las 16 pruebas JavaScript, la compilación de Vite y Pint. Se verificó el registro de los tres comandos con `schedule:list`. En la base de trabajo, `tareas:estado --pendientes` y `queue:failed` no mostraron incidencias. El historial de limpieza confirmó una simulación con cero candidatos.

La [prueba integrada](../Backend-FitnessCat-Laravel/tests/Feature/AvisosSociosTest.php) ejecuta los tres comandos programados dos veces y procesa la cola `automatizaciones` con el trabajador de Laravel. Comprueba una ejecución por tarea y organización en el día de Lima, el vencimiento de una membresía, un único aviso para otra, una alerta de caja y la conservación del token que detecta la simulación. La tarea SaaS solo se espera en Nube.

Para repetir el bloque, seleccionar primero una base aislada migrada, sin trabajos previos ni datos de uso diario. Comprobar el destino con `php artisan config:show database.connections.pgsql.database`. En PowerShell, ejecutar desde Laravel con `FITNESSCAT_MODALIDAD` en `local` y repetir con `nube`.

```powershell
php -d extension=sodium vendor/bin/phpunit --filter 'TareasDiariasTest|VencimientosSaasTest|VigenciaMembresiasTest|AvisosSociosTest|AlertasCajaTest|LimpiezaTemporalesTest'
php -d extension=sodium vendor/bin/phpunit
```

### Decisiones abiertas

1. Acordar con el gimnasio el primer alcance de fase 8. Si se eligen pagos mixtos, definir la asignación de devoluciones parciales, el redondeo y la conciliación de efectivo y Yape antes de cambiar el modelo de pagos.
2. Para el piloto, verificar reinicio y supervisión de los dos procesos en el servidor, entrega SMTP autorizada y umbrales de socios y caja. Definir si se requiere correo comercial al propietario.
3. Conservar la simulación de limpieza hasta revisar los conteos y aprobar la [política de retención](limpieza-temporales-7B5.md). Las decisiones comerciales y operativas de fases anteriores figuran en el [estado de fases](estado-fitnesscat-fases-0-a-8.md#cierres-de-las-fases-anteriores).

## Operación de 7A

Desde la carpeta de Laravel, aplicar las migraciones antes del primer arranque. La cola dedicada `automatizaciones` usa la conexión de cola `database` sobre el mismo PostgreSQL que la aplicación. No hace falta cambiar la cola predeterminada. Mantener el tiempo de reserva por encima de los 45 segundos del trabajo.

En Local, abrir dos terminales y ejecutar un comando en cada una. Al cerrar los procesos se interrumpe el procesamiento hasta el siguiente arranque.

```powershell
php -d extension=sodium artisan schedule:work
php -d extension=sodium artisan queue:work database --queue=automatizaciones --sleep=3
```

En Nube, configurar una ejecución por minuto de `php artisan schedule:run` y mantener `php artisan queue:work database --queue=automatizaciones --sleep=3` bajo supervisión con reinicio automático. Habilitar Sodium en PHP. Reiniciar los trabajadores tras desplegar cambios. No se instaló ningún servicio del sistema.

Para ejecutar un ciclo manual y consultar resultados se pueden usar estos comandos.

```powershell
php artisan tareas:programar
php -d extension=sodium artisan queue:work database --queue=automatizaciones --stop-when-empty
php artisan tareas:estado
php artisan tareas:estado --pendientes
php artisan tareas:estado --historial --organizacion=1
php artisan queue:failed
```

El primer ciclo empieza el día actual en Lima. Cada ciclo recupera hasta 31 días consecutivos por organización desde el último periodo encolado. Los tiempos de inicio y fin se muestran en UTC. La inserción del periodo y del trabajo es atómica. Si el encolado falla, el próximo ciclo vuelve a intentarlo.

Se permiten tres intentos, con esperas de 60 y 300 segundos. Tras corregir un fallo definitivo, localizar el identificador en `queue:failed` y ejecutar `php artisan queue:retry UUID` sustituyendo UUID por el identificador correspondiente. Revisar `tareas:estado --pendientes` y el historial. Evitar vaciar la cola manualmente porque se perderían trabajos ya registrados.

## Operación de 7B.1

La tarea `vencimientos_saas` comparte el programador y la cola de 7A. Solo se programa en modalidad Nube para organizaciones con contrato de Nube. Los dos procesos deben usar la misma modalidad. Al actualizar el código se deben reiniciar los trabajadores que ya estuvieran en ejecución.

La primera ejecución de cada día de Lima registra estado comercial, fin de cobertura inclusivo, aviso de vencimiento y hora de revisión en el contrato. Un trabajo atrasado comprueba el estado al ejecutarse y deja la fecha efectiva en su resultado. El historial de `tareas:estado --historial` conserva la comprobación original. Administración comercial muestra la última revisión, que también se actualiza al registrar un pago, cancelar o habilitar la renovación. El control de acceso sigue calculando la vigencia en cada petición, incluso con la cola detenida.

Por defecto el aviso aparece a siete días del vencimiento. Al acabar un periodo pagado hay tres días de gracia si no se canceló la renovación, seguidos de siete de solo lectura y después suspensión. La prueba vencida pasa directamente a solo lectura. Una renovación continua amplía la cobertura sin adelantar los permisos del plan siguiente. Un pago futuro con interrupción no cubre los días intermedios. La suspensión manual prevalece sobre la vigencia comercial.

La tarea no genera cobros ni periodos de pago. Los avisos de SaaS son internos. El correo comercial al propietario queda pendiente por separado.

## Operación de 7B.2

En Local y Nube, el programador de 7A encola `vigencia_membresias` una vez por día de Lima para cada organización con membresías. Tras aplicar la migración 15, reiniciar los trabajadores existentes. Consultar el resultado con `php artisan tareas:estado --historial`. Los totales corresponden a las filas revisadas en esa ejecución. Las reanudadas están incluidas en las vigentes.

La primera ejecución inicializa las membresías anteriores. Las siguientes revisan en lotes de 250 las que no tienen estado o ya alcanzaron su próximo cambio. Se toma la fecha efectiva de ejecución incluso al recuperar días atrasados. El alta, la pausa y la cancelación actualizan el estado en su propia transacción. Las pausas extienden el contrato una sola vez al registrarse. El retorno se produce al comenzar el día de fin exclusivo de la pausa. La membresía vence al comenzar su propio día de fin exclusivo.

La vista Membresías incluye el filtro Programadas y muestra el retorno de las pausas. La API de membresías devuelve `vigencia.estado_vigencia` y `vigencia.proximo_cambio`. Las consultas y el control de acceso utilizan las fechas reales aunque la cola esté detenida. El estado vigente por fecha sigue sujeto a las restricciones de sede, horario, sesiones y habilitación del socio.

## Operación de 7B.3

En ambas modalidades, `avisos_socios` revisa diariamente las membresías vigentes. La cola de 7A entrega cada correo por separado. Consultar el resumen en `php artisan tareas:estado` y los últimos 20 avisos de cada socio en **Socios → ficha → Avisos**. El resumen cuenta trabajos encolados. La ficha distingue simulación, envío, omisión, reintento y fallo.

| Variable | Valor predeterminado | Función |
|---|---|---|
| `FITNESSCAT_SOCIOS_VENCIMIENTO_DIAS` | 7 | Un aviso durante los últimos siete días naturales de vigencia, incluido el último día de la membresía. Se omite cuando hay renovación continua. |
| `FITNESSCAT_SOCIOS_INACTIVIDAD_DIAS` | 14 | Un aviso por tramo sin visitas permitidas. Se cuenta desde la fecha más reciente entre inicio, último ingreso permitido y retorno de pausa, según Lima. |
| `FITNESSCAT_AVISOS_SOCIOS_ENVIAR` | false | Generar mensajes en memoria sin contacto externo. Con true se utiliza el correo configurado para todas las organizaciones de la instalación. |

El vencimiento tiene prioridad sobre la inactividad. Se excluyen socios desactivados, membresías pausadas, fuera de vigencia o canceladas y direcciones inválidas. Cada entrega comprueba nuevamente el correo, las visitas y la vigencia. Los trabajos atrasados usan el día actual. Un cambio de modo no convierte una simulación en correo real. Reiniciar los trabajadores tras cambiar la configuración.

Hay tres intentos con esperas de 60 y 300 segundos. Revisar los fallos con `php artisan queue:failed`. Si el proceso termina después de reservar el envío, el aviso puede quedar en **Enviando**. Verificar el registro del proveedor antes de intervenir. SMTP no garantiza entrega única si acepta un mensaje pero se pierde la confirmación. **Enviado** indica aceptación del transporte, no recepción en la bandeja del socio.

## Operación de 7B.4

El programador de Laravel ejecuta `php artisan caja:revisar-turnos` cada minuto en Local y Nube. También se puede ejecutar el comando manualmente. La revisión es directa e independiente de la cola diaria. Al reiniciar el sistema, la siguiente revisión cubre los turnos que siguen abiertos.

Se deben cumplir a la vez los límites de `FITNESSCAT_TURNO_ALERTA_HORAS` (12 horas desde la apertura) y `FITNESSCAT_TURNO_INACTIVIDAD_MINUTOS` (60 minutos sin actividad). Se consulta la bitácora del turno, que incluye ventas, anulaciones, cobros, devoluciones y movimientos. La medianoche no reinicia los plazos. La revisión omite filas bloqueadas para volver a evaluarlas en el siguiente ciclo.

La primera alerta guarda `alertado_en` en el turno. Permanece visible hasta su cierre manual aunque se reanuden las operaciones. No se envía correo. El panel y Caja consultan las alertas una vez por minuto mientras la pestaña está visible y en uso. Tras cinco minutos sin interacción, la consulta se pausa hasta que se retome la actividad. La alerta no incluye importes ni permite cerrar turnos ajenos.

El responsable con permiso de caja ve su turno. Los supervisores con `ingresos.ver` ven únicamente su alcance. El resumen de la API incluye `alertas_caja` y `GET /api/caja/turnos?alertas=1` filtra los turnos con alerta activa. El historial conserva la marca después del cierre.

## Operación de 7B.5

El programador revisa una vez al día en Lima los registros temporales de toda la base. Consultar candidatos con `php artisan temporales:limpiar` e historial con `php artisan temporales:estado`. El [acuerdo pendiente de conservación](limpieza-temporales-7B5.md) detalla las excepciones, los plazos propuestos y la activación futura.

## Verificación por entrega

En 7B.5 pasaron 187 pruebas PHP con 3.196 aserciones por modalidad en Local y Nube simulada, incluidas cinco pruebas de limpieza con 59 aserciones. Pasaron las 16 pruebas de JavaScript, Vite y Pint. Se ensayó la reversión de la migración 18 en la base aislada. La simulación local registró cero candidatos y omitió el segundo ciclo del día.

En 7B.4 pasaron 182 pruebas PHP con 3.137 aserciones por modalidad en Local y Nube simulada. AlertasCajaTest cubre seis casos y 129 aserciones. Pasaron las 16 pruebas JavaScript, incluidas cuatro del componente de alertas, Vite, Pint y la revisión de diferencias. La migración 17 se aplicó, revirtió y reaplicó en PostgreSQL aislado. En la base local quedó aplicada y dos revisiones consecutivas generaron cero alertas. Los turnos que sí cumplían los umbrales se probaron con el reloj simulado en la base aislada.

En 7B.3 pasaron 176 pruebas PHP y 3.008 aserciones por modalidad en Local y Nube simulada. AvisosSociosTest reúne nueve casos y 130 aserciones. Los envíos se probaron en memoria, incluso al simular el transporte SMTP. Pasaron las 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se probó la reversión y reaplicación de la migración 16 en la base aislada. En la base de uso diario la revisión en simulación completó dos organizaciones sin destinatarios elegibles y una segunda programación encoló cero trabajos.

En 7B.2 pasaron 167 pruebas PHP con 2.878 aserciones por modalidad en Local y Nube simulada. VigenciaMembresiasTest incluye seis casos y 165 aserciones. Pasaron 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se ensayaron aplicación, reversión y reaplicación de la migración 15 en PostgreSQL aislado. En la base local se aplicó la migración y se revisaron dos organizaciones con un intento cada una. Se identificó una membresía vigente y otra programada. La segunda programación encoló cero trabajos.

En 7B.1 pasaron 161 pruebas PHP con 2.713 aserciones por modalidad, en Local y Nube simulada. VencimientosSaasTest cubre siete escenarios con cambio de día en Lima, ciclos de pago, trabajo atrasado y duplicado, renovación continua o con interrupción, suspensión manual, cancelación y aislamiento. Pasaron las 12 pruebas JavaScript, Vite y Pint. La migración 14 se revirtió y reaplicó en la base aislada antes de aplicarla en la base local.

En 7A pasaron 154 pruebas con 2.562 aserciones por modalidad en Local y Nube simulada. TareasDiariasTest incorporó cinco pruebas. En PostgreSQL aislado dos programadores concurrentes encolaron dos trabajos en total para dos organizaciones. Dos trabajadores los completaron con un intento por organización. Un ciclo adicional encoló cero. Se verificaron reversión y reaplicación en la base aislada, Pint y revisión de diferencias. En la base local se aplicó la migración 13 y se completaron tres comprobaciones mediante el programador y la cola.

En 6E pasaron 149 pruebas y 2.529 aserciones por modalidad. Las pruebas de alta anteriores ahora recorren la verificación con el correo en memoria. VerificacionPropietarioTest cubre siete casos y 128 aserciones. Pasaron las 12 pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se probó la reversión y reaplicación de la migración. Dos procesos simultáneos en una copia efímera de PostgreSQL produjeron un solo gimnasio, un propietario y un contrato. La segunda confirmación encontró el enlace consumido. Quedan pendientes SMTP real y validación visual en navegador.

En 6D pasaron 142 pruebas y 1.877 aserciones por modalidad. RecuperacionTest cubre 10 casos y 141 aserciones. Pasaron las nueve pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se verificó la reversión y reaplicación de la migración. En una copia efímera de PostgreSQL, dos procesos intentaron restablecer la misma cuenta con un enlace y claves distintas. Solo se confirmó un cambio, la versión aumentó una vez y quedaron cero tokens y enlaces. El correo se probó en memoria y la interfaz mediante HTTP y JavaScript, sin envío SMTP real ni inspección visual en navegador.

En 6C pasaron 132 pruebas y 1.736 aserciones por modalidad. InvitacionesTest incluyó 16 casos y 221 aserciones. Pasaron seis pruebas JavaScript, Vite, Pint y la revisión de diferencias. La migración de respuestas se aplicó, revirtió y reaplicó en la base aislada. Dos procesos concurrentes sobre una copia temporal de PostgreSQL obtuvieron una aceptación y un 410, con un único vínculo y un solo evento de aceptación. El rechazo se audita bajo el invitador como referencia del gimnasio, con el destinatario identificado como origen de la respuesta en los detalles. No se probó SMTP real ni se realizó validación visual en navegador.

En 6B pasaron 124 pruebas y 1.615 aserciones por modalidad, incluidas las ocho pruebas de InvitacionesTest con 107 aserciones. También pasaron las cuatro pruebas de JavaScript, Vite, Pint y la revisión de diferencias. Se probó la reversión y reaplicación en la base aislada. Queda pendiente la verificación visual en navegador y la entrega SMTP real.

En 6A pasaron 116 pruebas y 1.508 aserciones por modalidad. Local y Nube se ejecutaron consecutivamente en la misma base de pruebas, `fitnesscat_test_6a_1218`. Las dos pruebas nuevas están en PersonalRolesTest. También pasaron cuatro pruebas de JavaScript, la compilación de Vite, Pint y la revisión de diferencias. PHP CLI requiere cargar Sodium en este equipo para las firmas de licencias. Se utilizó `php -d extension=sodium vendor/bin/phpunit` con la base de prueba seleccionada previamente.

Usar las credenciales locales del entorno y sobrescribir el nombre de base solo en el proceso de pruebas. No importar el SQL inicial sobre una instalación existente. Ejecutar PHPUnit en Local y Nube, revisar formato y diferencias, probar la interfaz afectada y comprobar la reversión de cualquier migración nueva en una base desechable. Mantener cada entrega local hasta recibir indicación de publicarla.
