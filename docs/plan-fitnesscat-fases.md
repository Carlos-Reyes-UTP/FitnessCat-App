# FitnessCat · Plan de entregas locales

[Guía para el equipo y sus agentes](README.md) · La fase 9 parte de `475eb2c` y 27 migraciones. Los apartados anteriores conservan su fecha de corte.

## Operación de la fase 9

### 9A · Horarios

La pantalla `/horarios` permite crear plantillas por sede, editarlas, eliminarlas y programar turnos puntuales. La API expone GET y POST en `/api/asistencia/plantillas`, PUT y DELETE en `/api/asistencia/plantillas/{id}`. El reparto en `POST /api/asistencia/horarios` admite `personal_ids`, `plantilla_horario_id` y `omitir_conflictos`. Al omitir conflictos, `seleccionados` cuenta las personas elegidas y `trabajadores` aquellas con al menos una jornada nueva. Si no hay jornadas disponibles se rechaza el lote.

### 9B · Carga inicial

Abrir `/socios/importar` con gestión de personal y registro de socios en la sede. Para membresías se requieren además los permisos de renovación y cambio de precios. Descargar la plantilla y guardar desde Excel como CSV UTF-8 separado por coma o punto y coma. Máximo 300 filas y 256 KB. Formatear el número de socio como texto antes de exportar. El identificador es el número de socio del gimnasio.

- Columnas en orden obligatorio `numero_socio;nombre_completo;telefono;correo;fecha_alta;plan_id;inicio;ultimo_dia;saldo_soles;sesiones_restantes`.
- Para un alta simple bastan número y nombre. La carga crea únicamente socios nuevos. Para una membresía se debe elegir una tarifa activa del gimnasio, indicar fechas AAAA-MM-DD, último día incluido y saldo en soles. Usar cero para una membresía pagada. Indicar las sesiones disponibles solo para planes limitados.
- Se traslada el saldo de apertura como importe pendiente en la nueva membresía de esa sede. El historial original de precios y pagos permanece en el archivo de origen. La carga no crea ingresos en caja. Las reglas de abono del gimnasio se aplican al saldo importado. Revisar esta condición y la vigencia con el responsable antes de confirmar.
- Revisar la sede, los datos y los totales. La confirmación cifrada dura 15 minutos y está vinculada al operador, gimnasio y sede. La transacción comprueba nuevamente planes y duplicados. Una fila inválida impide guardar todo el lote. Conservar el original de forma privada y conciliar número de altas, vencimientos y saldos.

### 9C · Respaldo y recuperación

Usar los binarios PostgreSQL compatibles con el servidor. Configurar `FITNESSCAT_PG_BIN` si están fuera del PATH. Establecer `FITNESSCAT_RESPALDOS_DIR` en una carpeta privada existente, escribible y fuera del proyecto. Activar `FITNESSCAT_RESPALDOS_AUTOMATICOS=true` únicamente donde exista ese almacenamiento. Con el programador Laravel activo, se revisa cada hora si corresponde crear la copia diaria de Lima. Una ejecución manual con `--diario` permite recuperar el día al iniciar una PC. No se borran copias automáticamente.

```shell
php artisan schedule:list
php artisan respaldos:crear
php artisan respaldos:crear --diario
php artisan respaldos:restaurar NOMBRE_GENERADO.dump fitnesscat_recuperacion
```

El último comando utiliza el nombre de archivo devuelto al crear la copia. La base de destino debe ser nueva. El operador de restauración requiere permisos para crear bases. Si falla la restauración, revisar el destino antes de volver a intentarlo con otro nombre. Verificar migraciones, registros y funcionamiento en una conexión aislada antes de decidir el cambio de conexión. El comando mantiene la conexión actual.

La copia contiene la base completa, incluidas todas las organizaciones si se usa Nube. Guardar el archivo y su suma de control juntos en almacenamiento cifrado con acceso restringido. La suma detecta daños y se comprueba al restaurar. Usar solo copias de procedencia confiable. Respaldar por separado la configuración y los archivos necesarios para la recuperación. Los roles y privilegios del servidor se administran aparte. Mantener una segunda copia fuera del equipo y supervisar espacio y ejecuciones.

### 9D a 9F · Pruebas de recepción y cierre

1. Probar con usuarios de cada rol en la instalación de destino. Importar una membresía pagada, registrar una entrada y comprobar que la carga no generó ventas ni pagos. Revisar que el personal marque en su propia sesión.
2. En POS realizar una venta mixta y comprobar unidades, saldo y hora de Lima. Verificar una devolución en otro turno y revisar existencias. Imprimir una copia física de un ticket, comprobar texto y corte, y verificar que reimprimir mantiene el correlativo.
3. Si hay una diferencia, el cajero cuenta, registra el motivo y cierra. Puede abrir otro turno. En Caja → Por revisar, una persona distinta con `personal.gestionar` e `ingresos.ver` en el ámbito correspondiente contrasta el cierre, registra su motivo y aprueba una sola vez. Si no existe revisor, el cierre continúa pendiente. No compartir cuentas ni autoaprobar.

## Historial de entregas previas

Revisión del 18 de diciembre de 2026 sobre la base local d7cff19 y los cambios en aaroncito-rama. La numeración sigue el informe del 17 de diciembre. Algunos nombres de pruebas, como WebFase6Test, corresponden a una planificación anterior.

## Estado comprobado

| Fase | Evidencia del repositorio | Trabajo pendiente |
| --- | --- | --- |
| 0 · Entorno | 22 migraciones originales verificadas y migración 23 ensayada en PostgreSQL aislado | Mantener el aislamiento en cada ejecución. phpunit.xml por sí solo no cambia la base. |
| 1 · Ventas y caja | VentaService, PagoService, TurnoCajaService y ConsistenciaCajaTest | Desde 8A se admiten cobros simples o mixtos y devoluciones parciales. |
| 2 · Equipo | Roles combinados, alcance, protección del propietario y consentimiento por invitación desde 6C | Mantener la revalidación de permisos y alcance al aceptar. |
| 3 · SaaS | Contratos, vigencia, gracia, suspensión, licencias, cuotas y cambios al renovar | Acordar cobro recurrente, exportación y salida del cliente. |
| 4 · Socios | Renovaciones, pausas, aforo, sesiones, matrícula y reglas de pago por gimnasio | Comprobar los valores elegidos con el piloto antes de desplegar. |
| 5 · Auditoría | Cierre, aprobación independiente y bitácora comprobados con dos usuarios de prueba | Resolver la política para un único responsable. |
| 6 · Cuentas | Bajas, invitaciones, vinculación, recuperación, revocación de sesiones y verificación del propietario implementadas | Validar entrega SMTP y apertura de enlaces desde el correo real del piloto. |
| 7 · Automatizaciones | Validación integral superada en ambas modalidades | Validar operación en servidor y SMTP, decidir el canal comercial y aprobar retención. Mantener avisos y limpieza en simulación. |
| 8 · Extensiones | 8A a 8C y 8E a 8G implementadas | La pasarela 8D queda en pausa. |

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
| 3 · Cierre comercial | Alta | Probar cobro recurrente, reintentos, exportación y baja en dos organizaciones. |
| 4 · Cierre operativo | Implementado | Las condiciones se fijan al contratar. Ver [reglas de membresías](#reglas-de-membresías). |
| 7A · Ejecución periódica, completada | Media | Se comprobó la recuperación de días omitidos, la concurrencia y la consulta de resultados por organización. |
| 7B.1 · Suscripciones SaaS, completada | Alta | Revisar los contratos de Nube y las renovaciones sin duplicar periodos ni modificar suspensiones manuales. |
| 7B.2 · Membresías, completada | Alta | Actualizar la vigencia y el retorno tras una pausa sin alterar fechas pactadas, pagos, sesiones o renovaciones. |
| 7B.3 · Avisos de socios, completada en local | Media | Se probó el envío simulado y el reintento individual. Falta validar SMTP real para el piloto. |
| 7B.4 · Alertas de caja, completada | Media | Detectar turnos prolongados sin actividad, alertar al personal autorizado y conservar el conteo manual. |
| 7B.5 · Limpieza, implementada | Media | Revisar los conteos diarios con el equipo antes de activar el borrado. |
| 8A · Pagos mixtos, implementada | Alta | Suma exacta, referencias digitales, protección ante reintentos, devolución por medio y conciliación por turno. |
| 8B · Tickets, implementada | Media | Número único por serie, consulta y reimpresión. Validar el papel con la impresora del piloto. |
| 8C · Cuotas y cambios de plan, implementada | Alta | Se verificaron aumentos y reducciones al renovar, sin prorrateo y sin eliminar recursos. |
| [8D · Pasarela](plan-pasarela-saas-8D.md), en pausa | Alta | Seleccionar proveedor antes de retomar. |
| 8E · Membresías de socios, implementada | Alta | Tres entradas durante tres días, promociones por plan, abonos y cambios al renovar. |
| 8F · Compras y margen, implementada | Media a alta | Validar los costos de apertura con el encargado de almacén. |
| 8G · Asistencia laboral, implementada | Alta | Autorizar el navegador de cada sede y programar horarios. |

## Decisiones previas a la próxima entrega

- La fase 6B usa 48 horas por defecto, configurables con `FITNESSCAT_INVITACION_HORAS`. En Personal, elegir «Invitar por correo». Un correo solo puede tener una invitación abierta por gimnasio. Si vence, reenviar o cancelar. Los fallos de entrega dejan la invitación sin enlace válido y permiten reintentar. En Local sin conexión, queda por acordar un canal alternativo verificable.
- El correo usa `APP_URL`. Una dirección localhost solo funciona en el propio equipo. Antes de probar con destinatarios externos, revisar la URL y el transporte SMTP. Las pruebas automatizadas utilizan correo en memoria.
- La base de uso diario quedó actualizada el 18 de diciembre de 2026. El lote 2 incluye las ocho migraciones desde idempotencia hasta registros de propietarios. No hay migraciones pendientes.
- El alta directa queda limitada a cuentas nuevas sin invitaciones no canceladas en ese gimnasio. Para cuentas existentes se requiere invitación. Si ya existe una ficha desactivada en el gimnasio, se conserva la reactivación administrativa. Después de un rechazo se puede emitir una invitación nueva.
- Las sesiones web guardan la versión de acceso del usuario. Tras recuperar la contraseña o perder el último vínculo activo, las sesiones anteriores se rechazan en su siguiente petición aunque se haya reactivado la cuenta. También se invalidan los tokens de Sanctum y la opción de recordar la sesión.
- Desde el inicio de sesión, «¿Olvidaste tu contraseña?» solicita un correo. El enlace dura 60 minutos y puede sustituirse tras 60 segundos. La API admite POST en `/api/auth/recuperar-contrasena` con `correo` y en `/api/auth/restablecer-contrasena` con `token`, `contrasena_nueva` y `contrasena_nueva_confirmation`. Los límites de solicitud son tres por correo y diez por IP al minuto. El restablecimiento permite diez intentos por IP al minuto.

## Diagnóstico y entrega de enlaces de cuenta

Antes del piloto, ejecutar `php artisan correo:diagnostico`. El comando revisa la URL de los enlaces, el remitente y la configuración del transporte sin conectar al proveedor ni enviar mensajes. Una salida de 1 señala una configuración por revisar. Una salida de 0 no acredita que el destinatario reciba el mensaje.

- Configurar `APP_URL` con la dirección HTTPS que pueda abrir el destinatario. Un enlace a localhost apunta al dispositivo que lo abre.
- Usar un transporte directo. Para SMTP configurar el host, puerto, remitente y credenciales del proveedor cuando corresponda. `MAIL_TIMEOUT` limita la espera por operación del transporte SMTP a 10 segundos por defecto. Las credenciales se mantienen fuera del repositorio.
- Los enlaces no se entregan a transportes de registro, rotación ni respaldo. El transporte en memoria para enlaces solo se permite en pruebas. Si falla la entrega, el enlace se invalida. En recuperación se mantiene la respuesta genérica. Para invitaciones y altas se puede solicitar un reenvío.
- En una instalación sin internet se puede usar SMTP interno si el destinatario dispone de buzón en esa red y acceso a la aplicación. Si tampoco hay correo interno, recuperar la conexión y solicitar otro enlace. El personal no puede omitir la verificación ni leer el token en la bitácora.
- `OperacionCorreoTest` y `AvisosSociosTest` usan un receptor SMTP de un solo mensaje en la interfaz de bucle local. Las pruebas verifican los enlaces y su consumo sin contactar a buzones externos. Queda probar el proveedor autorizado, el certificado y la apertura desde el dispositivo del piloto.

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

1. Confirmar con el gimnasio si las referencias digitales deben ser obligatorias por medio. Priorizar la próxima entrega del piloto.
2. Para el piloto, verificar reinicio y supervisión de los dos procesos en el servidor, entrega SMTP autorizada y umbrales de socios y caja. Definir si se requiere correo comercial al propietario.
3. Conservar la simulación de limpieza hasta revisar los conteos y aprobar la [política de retención](limpieza-temporales-7B5.md). Las decisiones comerciales y operativas de fases anteriores figuran en el [estado de fases](estado-fitnesscat-fases-0-a-8.md#cierres-de-las-fases-anteriores).

## Supervisión de automatizaciones

Aplicar la migración 24 antes de reiniciar el programador y los trabajadores. La tabla `estado_automatizaciones` guarda la última señal del programador y del trabajador de la cola `automatizaciones` de PostgreSQL. Son señales de la instalación compartida y no contienen datos de socios.

1. Iniciar los procesos descritos en 7A. El programador registra su señal después de ejecutar correctamente la programación de tareas. El trabajador la registra al consultar la cola. Usar `queue:work database --queue=automatizaciones` para la operación continua.
2. Ejecutar `php artisan tareas:salud` desde el supervisor externo cada minuto. El código de salida 1 indica que falta alguna señal en los últimos tres minutos o hay incidencias. Una señal reciente puede permanecer visible hasta tres minutos tras una parada.
3. Revisar trabajos disponibles desde hace diez minutos, ejecuciones fallidas, avisos fallidos y avisos en envío sin actualizar durante diez minutos. Consultar `php artisan tareas:estado --pendientes` y `php artisan queue:failed`. Antes de repetir un aviso de entrega incierta, comprobar la aceptación del proveedor para evitar duplicados.
4. El diagnóstico informa los modos de avisos y limpieza sin modificarlos. La retención y los envíos a clientes requieren una decisión del equipo. El diagnóstico no instala procesos ni los reinicia.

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

## Operación de 8F

En **Catálogo e inventario → Compras y margen**, elegir sede y mes. El plan debe habilitar `inventario`. El permiso `inventario.ingresar` con alcance sobre la sede permite administrar proveedores y registrar compras. El permiso `ingresos.ver` de sede permite consultar el margen. Ambos perfiles pueden consultar costos e historial.

1. Opcionalmente, registrar el proveedor. Desactivarlo impide nuevas compras con ese proveedor y conserva sus operaciones anteriores.
2. Seleccionar el almacén y agregar productos con cantidad y costo unitario en soles. Si hay unidades sin valorar, indicar su costo anterior. Las compras se registran con la fecha actual, incluso al consultar un mes pasado.
3. Registrar una sola vez. La transacción valida todo el detalle, actualiza existencias y deja movimientos y auditoría. La compra registra inventario y costo. Los pagos a proveedores y los egresos de caja se gestionan por separado.
4. Usar **Registrar movimiento** para consumo interno, cortesía, vencimiento, daño, pérdida, merma o ajuste. Los ingresos manuales conservan el promedio existente. Para incorporar un costo distinto usar una compra. Se mantiene el inventario simple sin lotes ni transferencias.

**Ejemplo.** Diez aguas a S/ 1,00 y cinco a S/ 1,30 dan un costo promedio de S/ 1,10 por unidad en ese almacén. Dos unidades vendidas a S/ 2,50 generan S/ 2,80 de ganancia bruta y un margen de 56 %. Las compras posteriores conservan el costo grabado en la venta. Una anulación repone stock al costo original y excluye la venta del informe.

El informe agrupa por producto y mes de venta en Lima. Incluye las ventas pendientes de cobro y distribuye los reembolsos monetarios entre las líneas según su importe. Un reembolso por sí solo no repone unidades. Si falta algún costo histórico se omite la ganancia y el margen de ese producto. El margen no incluye gastos operativos ni pérdidas ajenas a la venta.

**API.** GET y POST `/api/compras`, POST `/api/proveedores` y PUT `/api/proveedores/{id}`. Para comprar enviar `sede_id`, `almacen_id`, `clave_solicitud` única e `items` con `producto_id`, `cantidad` y `costo_unitario_centimos`. Usar `costo_inicial_centimos` solo para stock previo sin costo. Se admiten `proveedor_id` y `referencia`.

## Operación de 8G

En **Operación → Asistencia del personal**, seleccionar la sede. Cada trabajador consulta sus jornadas y marca con su propia sesión. El permiso `personal.gestionar` de sede permite administrar la terminal, programar, revisar incidencias y ver el resumen del equipo.

1. El responsable autoriza el navegador de la sede. La cookie dura 30 días. Reemplazar o revocar la terminal invalida la anterior. Es un control por navegador, independiente de lectores y biometría.
2. Programar hasta 31 días por vez, con una jornada por trabajador y fecha de inicio. Si el fin es anterior al inicio, termina al día siguiente. Se impiden superposiciones entre sedes. Para corregir un horario futuro sin entrada, cancelar esa jornada y crear otra.
3. Iniciar sesión con la cuenta personal, marcar y cerrar sesión en la terminal compartida. Se permite entrar desde una hora antes y hasta antes del fin. Para salir hay hasta seis horas después del fin. El sistema usa la hora del servidor, muestra la hora de Lima y mantiene el aforo de socios separado.
4. Consultar el mes de inicio del turno para revisar tardanzas, horas, salidas anticipadas y ausencias. El aviso de jornadas sin salida se calcula al consultar el mes. El responsable puede justificar una ausencia o registrar una salida olvidada con la hora real y el motivo. El historial de auditoría identifica al responsable. Las horas trabajadas solo suman jornadas cerradas.

**API.** GET `/api/asistencia` admite `sede_id` y `mes` con formato AAAA-MM. Bajo el mismo prefijo, POST y DELETE `/terminal` autorizan o revocan la terminal. Guardar el token devuelto de forma segura y enviarlo en `X-Terminal` al marcar. POST `/horarios` recibe sede, trabajador, desde, hasta, inicio, fin y opcionalmente `dias` del lunes 1 al domingo 7. DELETE `/horarios/{id}` cancela una jornada futura. POST `/marcar` recibe `sede_id` y `tipo` (entrada o salida). POST `/{id}/justificar` recibe `motivo` y, para una salida olvidada, `salida` en formato AAAA-MM-DDTHH:mm.

## Verificación de 8F y 8G

En PostgreSQL aislado pasaron 233 pruebas PHP con 4 131 aserciones por modalidad (Local y Nube simulada), incluidas las ocho de `ComprasAsistenciaTest`. También pasaron las 19 de JavaScript, Vite y Pint sobre los archivos de esta entrega. Pint global señaló diferencias en 21 archivos ajenos al alcance. La validación web cubrió respuestas y formularios con Laravel. Queda probar la interacción en el navegador y el equipo del piloto.

Las migraciones 25 y 26 requieren PostgreSQL. Se ensayaron aplicación, reversión y reaplicación en dos bases aisladas. Aplicarlas con respaldo previo en los entornos de trabajo antes de usar las pantallas. La reversión elimina los datos de las tablas nuevas y los costos, y reclasifica las compras y las salidas nuevas como ingresos y mermas. Usar una copia desechable para ensayar la reversión.

## Operación de 8A

En **POS** o **Pagos → Registrar cobro**, activar **Dividir pago**. Elegir medios diferentes e indicar cada importe en soles con hasta dos decimales. La web admite efectivo, Yape, Plin, tarjeta y transferencia. La referencia es opcional. La aplicación registra operaciones manuales y no transfiere dinero ni comprueba números de operación con un proveedor.

En **Devoluciones**, seleccionar el pago original, indicar el motivo y, para un reembolso parcial, el importe. Vacío devuelve el saldo restante de ese pago. Una devolución que combina medios requiere una operación por cada pago, con su propia clave. Se conservan los reembolsos anteriores. Mientras quede saldo cobrado no se permite cobrar nuevamente la venta. Las membresías admiten abonos sobre su saldo pendiente desde 8E. Al anular una venta se restituye el inventario y se exige devolver todos los saldos antes del cierre.

El arqueo registra cada devolución en el turno que entrega el dinero. Solo el efectivo modifica el conteo esperado. El reporte de ventas muestra los tickets completos del periodo y el neto por medio de esas ventas, incluidas devoluciones posteriores. Para conciliar una caja se utiliza el cierre de su turno.

### API de pagos mixtos

En `POST /api/ventas` se admite `pagos` en lugar de `pago`. En `POST /api/pagos` se admite el mismo arreglo junto con sede, turno y un único documento (venta o membresía). Cada cobro mixto admite de dos a diez medios distintos y una clave de solicitud común. Ejemplo del fragmento de cobro para S/ 90.

```json
{
  "clave_solicitud": "venta-ejemplo-001",
  "pagos": [
    {"metodo": "Efectivo", "importe_centimos": 4000},
    {"metodo": "Yape", "importe_centimos": 5000, "referencia": "YP-123"}
  ]
}
```

En `POST /api/devoluciones` enviar `turno_caja_id`, `pago_id`, `motivo` y una nueva `clave_solicitud` por operación. Se admiten `importe_centimos` y `referencia` opcionales. Se infiere el medio original y se rechaza uno distinto. Reutilizar la clave únicamente para reintentar la misma solicitud. La relación `devoluciones` contiene el historial por pago.

La migración 19 toma el importe original para cada devolución histórica. Impide revertir el esquema si se perderían grupos, referencias o importes parciales. El ensayo de reversión se hizo exclusivamente en PostgreSQL aislado.

## Operación de 8B

Cada venta de productos, incluso si está pendiente de cobro, recibe un ticket interno. La serie se crea automáticamente con la primera venta del punto. La letra T precede al identificador del punto con un mínimo de tres dígitos. El correlativo comienza en uno y se muestra con un mínimo de ocho dígitos, por ejemplo `T001-00000001`. La serie continúa al cambiar de turno o de año.

En **Ventas**, buscar el número completo y abrir **Ver ticket → Imprimir ticket**. Seleccionar 58 u 80 mm y el mismo papel en el controlador de impresión. Para una reimpresión marcada, elegir **Ver copia → Imprimir copia**. La marca es una opción de presentación. Abrir o imprimir el documento no registra una nueva venta ni confirma que la impresora lo haya producido.

El ticket conserva la cabecera y el nombre del producto de la venta. Muestra el estado actual, los pagos por medio, las devoluciones y el neto. Una anulación conserva el correlativo. La fecha corresponde a Lima. Este formato no emite boletas ni facturas electrónicas.

La API de ventas incluye `serie_ticket`, `correlativo_ticket` y `numero_ticket`. Buscar mediante `GET /api/ventas?ticket=T001-00000001`. La vista `GET /ventas/{id}/ticket?papel=58&copia=1` requiere los permisos de la venta. Se mantiene el ID interno en los enlaces y el CSV incluye ambas referencias.

La migración 20 numera las ventas históricas por fecha e ID dentro de cada punto, incluidas las anuladas. Para ellas usa los nombres disponibles durante la migración. PostgreSQL actualiza el contador dentro de la misma transacción que la venta. Un fallo revierte el incremento y un reintento con la misma clave recupera el ticket anterior. La reversión del esquema elimina la numeración y las cabeceras. Tras emitir tickets, conservar un respaldo antes de cualquier reversión.

## Operación de 8C

En Plataforma, la central publica una revisión de la oferta. Cada cuota admite un entero positivo o un campo vacío para dejarla sin tope. Las ofertas existentes mantienen sus funciones y quedan sin límites numéricos. El consumo se mide por organización y cuenta sedes, personal activo incluido el propietario y puntos de venta activos. Los socios no consumen plazas de personal.

1. Revisar el consumo frente a la oferta de destino y elegir «Programar cambio» en el contrato. La API admite POST y DELETE en `/api/suscripcion/contratos/{id}/cambio-plan` con `oferta_id`. Se puede retirar el cambio antes de registrar la renovación.
2. Registrar el pago de la renovación con la revisión reservada. Programar el cambio no genera un cobro. Tanto las mejoras como las reducciones entran en vigor al iniciar el nuevo período, sin prorrateo. Se usa la mensualidad completa y se cobra el alta solo en el primer período de pago.
3. En Local, emitir e instalar la licencia firmada con las condiciones renovadas. Las licencias anteriores sin cuotas siguen funcionando sin topes numéricos.

Si el consumo supera el nuevo límite, se conservan los registros y se impiden nuevas altas o reactivaciones que excedan la cuota. Crear una sede requiere también capacidad para su punto de venta inicial. Una invitación no reserva plaza y se vuelve a validar al aceptarla.

## Operación de 8E

### Pases de prueba

En **Membresías → Vender / Renovar / Pase**, seleccionar al socio, marcar **Pase gratuito**, ingresar su documento y elegir la tarifa que determina el horario. El pase comienza hoy en Lima y termina al iniciar el cuarto día. Admite hasta tres entradas en total, respeta las sedes elegidas y no se puede pausar. La salida se registra igual que en las demás membresías.

El intervalo mínimo es de seis meses calendario desde el inicio del último pase, incluso si se canceló. Se comprueba tanto la ficha del socio como el documento dentro del gimnasio. Se admite un identificador alfanumérico de 5 a 20 caracteres. La membresía conserva una huella con clave y no expone el documento en las respuestas. Antes de rotar `APP_KEY`, planificar cómo conservar la comprobación entre fichas durante la transición.

### Promociones

En **Membresías → Promociones por plan**, el personal con permiso de precios puede crear y retirar ofertas. Se aplica como máximo una promoción vigente en la fecha de venta, incluidos los días inicial y final. Un porcentaje entero se calcula sobre el total contratado y se redondea al céntimo más cercano. Un importe fijo se expresa en céntimos y se resta una sola vez. No se acumula con un precio manual ni con el pase. Retirar una promoción conserva los precios de los contratos anteriores.

### Abonos y acceso

En **Pagos → Registrar cobro**, elegir el turno y la membresía. Escribir el abono en soles o dejar el campo vacío para cancelar el saldo. Se puede repartir el abono entre medios. El saldo es el precio acordado menos los pagos más sus devoluciones. El gimnasio debe verificar los pagos históricos de membresías activas antes del piloto, pues los contratos anteriores a la migración 23 mantienen el requisito de un pago neto positivo. Las nuevas altas aplican el mínimo y el vencimiento pactados. Un reembolso total vuelve a bloquear el siguiente ingreso. Los pases y las membresías gratuitas están exentos.

### Cambiar de membresía

En el detalle de la membresía vigente, elegir **Cambiar plan al renovar**. El cambio comienza al terminar el último período contratado. Si ya venció, el nuevo plan comienza hoy salvo que la tolerancia configurada conserve la continuidad. También se puede elegir otra tarifa en el alta normal y aplicar allí una promoción. La nueva membresía mantiene su propio saldo y sus sesiones. No hay prorrateo ni transferencia de deuda o sesiones. Para retirar una renovación programada se utiliza la cancelación de esa membresía y se tramita por separado cualquier devolución.

### API de 8E

- `GET /api/promociones`, `POST /api/promociones` y `DELETE /api/promociones/{id}` permiten consultar, crear y retirar promociones. La creación recibe `plan_id`, `nombre`, `desde`, `hasta`, `tipo` (porcentaje o fijo) y `valor`.
- En `POST /api/membresias`, añadir `es_prueba=true` y `documento_prueba` para un pase. En un contrato de pago se admite `promocion_id`. Para cambiar de plan, enviar el nuevo `plan_id` y `cambio_desde_id` con la última membresía. Omitir la fecha para calcular el inicio.
- En `POST /api/pagos`, enviar `abono=true`, `importe_centimos`, `membresia_id`, sede, turno y método o desglose de pagos. Sin el indicador se exige el saldo completo. Reutilizar la misma `clave_solicitud` al reintentar una operación. Consultar `saldo_centimos` en `GET /api/membresias/{id}`.

## Reglas de membresías

La migración 23 añade reglas por organización y conserva en cada membresía el importe de matrícula, el mínimo de acceso y la fecha de bloqueo por saldo. Las membresías anteriores mantienen el criterio del primer abono neto positivo. Un cambio posterior de política solo afecta a las próximas contrataciones.

En **Membresías → Reglas de renovación y acceso**, un trabajador con `precios.cambiar` de alcance global puede consultar y editar las reglas de todas las sedes. Los cambios quedan en la bitácora. La API utiliza `GET` y `PUT /api/membresias/politica`. El formulario expresa la matrícula en soles y la API en céntimos.

| Campo en la API | Valor inicial | Efecto |
|---|---:|---|
| `tolerancia_dias` | 0 | Una renovación vencida comienza por defecto al volver. Con tolerancia positiva se conserva la continuidad hasta el límite inclusive, salvo que todo el nuevo periodo ya hubiera pasado. La tolerancia no habilita entradas sin renovar. |
| `matricula_tras_dias` | null | Días transcurridos desde el fin exclusivo anterior hasta el nuevo inicio. El umbral se incluye y debe superar la tolerancia. |
| `matricula_centimos` | 0 | La matrícula de reingreso se suma una sola vez después de descuentos. No se aplica al primer contrato ni a los pases de prueba. |
| `abono_minimo_porcentaje` | 50 | Porcentaje del total con matrícula, redondeado hacia arriba al céntimo. Cero exige algún pago neto positivo en contratos de pago. Cien exige pagar todo. |
| `plazo_saldo_dias` | 7 | A partir de la fecha de bloqueo se exige el saldo completo. El plazo empieza en la fecha más tardía entre inicio y venta, según el día de Lima. Una pausa no aplaza la deuda. Un valor null desactiva este plazo. |

Ejemplo con las condiciones iniciales. Una membresía de S/ 95,01 vendida e iniciada el 1 de febrero exige S/ 47,51 acumulados para ingresar. Desde el 8 de febrero exige el total si sigue vigente. Se descuentan las devoluciones de los abonos. La restricción afecta al próximo ingreso y permite registrar la salida. El saldo de un contrato anterior permanece separado.

Para verificar el cambio, revisar `PoliticaMembresiasTest`, `PersonalRolesTest` y `ComercialMembresiasTest`. Las pruebas de la primera entrega 8E que siguen a continuación corresponden al estado anterior.

## Verificación por entrega

En 8E pasaron 211 pruebas PHP con 3.776 aserciones en cada modalidad, Local y Nube simulada. Las siete pruebas de ComercialMembresiasTest cubren pases, aislamiento entre gimnasios, fechas límite, descuentos, abonos mixtos, reembolsos y el primer ingreso con el nuevo plan. Pasaron 19 pruebas JavaScript, Pint y la compilación con Vite. La migración 22 se ensayó con reversión y reaplicación en la base aislada. Se aplicó en la base de trabajo sin alterar los conteos de socios, membresías, pagos, devoluciones ni accesos. Se verificaron respuestas web y API. Queda pendiente la revisión visual en navegador.

En 8C pasaron 204 pruebas PHP con 3.601 aserciones por modalidad en Local y Nube simulada. CuotasPlanTest cubre seis casos de cuotas, permisos, revisiones, aislamiento, renovaciones y licencia firmada. Pasaron las 18 pruebas JavaScript, Vite y Pint. La migración 21 se aplicó, revirtió y reaplicó en la base aislada. En la base de trabajo se mantuvieron los conteos de ofertas, contratos, períodos, personal, sedes y puntos de venta.

En 8B pasaron 198 pruebas PHP con 3.460 aserciones en cada modalidad, Local y Nube simulada. Las cinco pruebas nuevas incluyen dos conexiones de PostgreSQL en un esquema desechable. La segunda esperó la confirmación de la primera y ambas recibieron números consecutivos. Se validaron también series independientes, reintentos, fallo de stock, permisos, anulación, copia, pagos y reembolsos. Pasaron 18 pruebas JavaScript, Vite, Pint y la revisión de diferencias. La migración 20 se aplicó, revirtió y reaplicó en la base aislada. En la base local se conservaron los conteos de ventas, detalles, cobros y devoluciones. Se verificó el HTML para ambos anchos. Quedan pendientes la revisión visual en navegador y la impresión física.

En 8A pasaron 193 pruebas PHP con 3.350 aserciones por modalidad en Local y Nube simulada. Las cinco pruebas de PagosMixtosTest incluyen venta inmediata, cobro posterior, membresía, anulación, referencias, duplicados, saldo insuficiente, reembolsos parciales y cierres en turnos distintos. Pasaron las 18 pruebas JavaScript, Vite, Pint y la revisión de diferencias. Se verificaron formularios mediante HTTP y lógica de importes con JavaScript. Queda la revisión visual en navegador con el piloto.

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
