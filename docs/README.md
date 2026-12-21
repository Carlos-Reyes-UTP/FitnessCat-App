# FitnessCat · Guía de continuidad para el equipo y sus agentes

Comenzar por el estado de la fase 9. El historial del 18 de diciembre describe la entrega anterior sobre `d7cff19`. Antes de intervenir en otro clon, comprobar la revisión recibida, las 27 migraciones y la presencia de `ImportacionSociosTest.php`. La fase 9 incluye archivos nuevos que deben incorporarse al compartir la rama.

## Actualización del 21 de diciembre · Fase 9

La base actual de `aaroncito-rama` es `475eb2c`. El equipo integró plantillas y reparto masivo en `/horarios` con la migración 27, `2027_01_10_000001_plantillas_horario.php`. La fase 9 reutiliza el esquema de 27 migraciones. La fase 3 y la pasarela 8D mantienen su estado previo. Los conteos del 18 de diciembre se conservan como referencia histórica.

| Entrega | Resultado | Verificación pendiente en el piloto |
|---|---|---|
| 9A · Horarios | El reparto distingue trabajadores seleccionados de quienes recibieron jornadas. La auditoría conserva ambos grupos. | Confirmar el calendario con el responsable de sede. |
| 9B · Migración de socios | En Socios → Importar CSV hay plantilla, revisión, confirmación y bitácora. | Conciliar una muestra autorizada del Excel del gimnasio antes de cargar datos reales. |
| 9C · Respaldos PostgreSQL | Copia diaria opcional, comprobación SHA-256 y restauración en base nueva. | Configurar almacenamiento privado, supervisión, conservación y restauraciones periódicas por instalación. |
| 9D · Navegador | Chrome en Nube simulada con datos ficticios. Alta por CSV, acceso, compra, POS mixto, devolución, caja, horarios, autorización y revocación de terminal, entrada y salida. Se unificó la hora de Lima en ventas, pagos y devoluciones. | Validar dispositivos, perfiles y rendimiento en el entorno real. |
| 9E · Tickets | Copias de 58 y 80 mm impresas en PDF, una página por formato. | Probar ambos anchos compatibles, márgenes y corte en impresora física. |
| 9F · Caja | Filtro «Por revisar» y procedimiento de revisión independiente. | Acordar quién revisa diferencias si el titular trabaja solo. |

**Evidencia.** En Local y Nube simulada se ejecutaron 240 pruebas PHP con 4 264 aserciones por modalidad. Tras corregir las horas se repitieron por separado las pruebas de tickets. Pasaron 24 pruebas JavaScript y la compilación Vite. Se compararon los datos de 59 tablas en cada base restaurada con su original. El detalle de uso está en el [plan técnico de la fase 9](plan-fitnesscat-fases.md#operación-de-la-fase-9).

## Historial del 18 de diciembre

## Por dónde empezar

- [Estado de las fases 0 a 8](estado-fitnesscat-fases-0-a-8.md) resume el alcance de cada módulo y las decisiones comerciales pendientes.
- [Plan técnico y operación](plan-fitnesscat-fases.md) detalla rutas, permisos, pruebas y resultados históricos de cada entrega. Las cifras de cortes anteriores se conservan como historial.
- [Política de limpieza 7B.5](limpieza-temporales-7B5.md) y [propuesta de pasarela 8D](plan-pasarela-saas-8D.md) documentan decisiones pendientes. Mantener la limpieza en simulación y la pasarela en pausa.

Las rutas de código siguientes parten de [Backend-FitnessCat-Laravel](../Backend-FitnessCat-Laravel/). Revisar sus [instrucciones de desarrollo](../Backend-FitnessCat-Laravel/AGENTS.md) antes de editar. Laravel y PostgreSQL se usan en las dos modalidades. Nube simulada es una ejecución aislada con configuración de Nube.

## Cambios frente a la base

| Área | Cambio y regla que debe conservarse | Archivos de entrada y pruebas |
|---|---|---|
| 4 · Membresías y acceso | Política por gimnasio. Por defecto, la renovación vencida empieza al regresar sin matrícula. Las nuevas membresías de pago exigen 50 % para ingresar y el total al cumplirse siete días. Se respetan las condiciones anteriores. | `PoliticaMembresiasController`, `PoliticaMembresias`, `MembresiaService`, `AccesoService`. Revisar `PoliticaMembresiasTest` y `ComercialMembresiasTest`. |
| 6 · Correo | Se revisaron los envíos de alta de propietario, invitación y recuperación. Se confirmó un envío real al propio buzón de prueba. La apertura de enlaces desde dispositivos del piloto sigue pendiente. | `app/Support/CorreoOperativo.php`, `config/mail.php`, `OperacionCorreoTest`, `InvitacionesTest`. El comando `php artisan correo:diagnostico` revisa la configuración sin enviar mensajes. |
| 7 · Automatizaciones | Supervisión del programador y el trabajador de cola, con diagnóstico de atrasos y fallos. Se probaron avisos en un receptor aislado y limpieza simulada. | `app/Support/MonitorAutomatizaciones.php`, `routes/console.php`, `EnviarAvisoSocio`, `MonitorAutomatizacionesTest`, `TareasDiariasTest` y `AvisosSociosTest`. |
| [8F · Compras y margen](plan-fitnesscat-fases.md#operación-de-8f) | Proveedores opcionales, compras de varios productos, costo promedio ponderado por almacén, costo histórico de venta, margen y salidas sin venta. | [CompraController](../Backend-FitnessCat-Laravel/app/Http/Controllers/CompraController.php), [CompraService](../Backend-FitnessCat-Laravel/app/Modules/Inventario/Services/CompraService.php), `Existencia`, `VentaService`, `InventarioService` y `Idempotencia`. |
| [8G · Asistencia laboral](plan-fitnesscat-fases.md#operación-de-8g) | Horarios, terminal autorizada, entrada y salida, tardanzas, ausencias, revisión y resumen mensual. Las jornadas del personal quedan separadas de los accesos y el aforo de socios. | [AsistenciaController](../Backend-FitnessCat-Laravel/app/Http/Controllers/AsistenciaController.php), [AsistenciaService](../Backend-FitnessCat-Laravel/app/Modules/Personal/Services/AsistenciaService.php) y `BitacoraService`. |

### Cómo recorrer 8F y 8G

- **Compras.** Abrir `/compras` desde Catálogo e inventario. Requiere la función `inventario`. Para registrar compras se necesita `inventario.ingresar` con alcance de sede. Para ver margen se necesita `ingresos.ver` en la sede. Una compra aumenta existencias y registra el costo. El pago al proveedor queda separado de esta operación.
- **Valoración.** El stock previo sin valorar requiere un costo inicial en la primera compra. El informe incluye ventas por cobrar, excluye anulaciones y distribuye los reembolsos según el importe de cada línea. Si falta un costo histórico, el margen de ese producto queda sin calcular. Se mantiene el inventario simple, sin lotes ni transferencias.
- **Personal.** Abrir `/asistencia` desde Operación. Con `personal.gestionar` de sede se autoriza un navegador, se programan turnos y se revisan incidencias. Cada trabajador marca con su propia sesión y debe cerrarla al terminar. La cookie web dura 30 días. Reemplazar la terminal invalida la anterior.
- **Horarios.** Hora de Lima, una jornada por fecha de inicio, hasta 31 días por programación. Se permite entrar desde una hora antes y salir hasta seis horas después del fin. Para turnos nocturnos consultar el mes de inicio. El aviso de salida pendiente se calcula al consultar el informe. No hay aviso nocturno externo ni integración biométrica en esta entrega.
- **Integración.** Consultar `routes/web.php`, `routes/api.php`, `config/navegacion.php`, las vistas `inventario/compras.blade.php` y `personal/asistencia.blade.php` y la prueba común [ComprasAsistenciaTest](../Backend-FitnessCat-Laravel/tests/Feature/ComprasAsistenciaTest.php).

## PostgreSQL y migraciones

Consultar [database/migrations](../Backend-FitnessCat-Laravel/database/migrations/). La numeración de la primera columna corresponde al orden del corte. Laravel identifica cada migración por su nombre.

| Orden | Archivo | Efecto |
|---|---|---|
| 23 | `2027_01_06_000001_politica_membresias.php` | Política comercial y condiciones de acceso de membresías. |
| 24 | `2027_01_07_000001_monitor_automatizaciones.php` | Seguimiento de automatizaciones. |
| 25 | `2027_01_08_000001_compras_costos.php` | Crea `proveedores`, `compras` y `detalles_compra`. Agrega costos a `existencias` y `detalles_venta` y amplía los movimientos admitidos. |
| 26 | `2027_01_09_000001_asistencia_personal.php` | Crea `terminales_asistencia` y `jornadas_personal` con restricciones de sede y jornada abierta. |

Comprobar el estado real con `php artisan migrate:status`. Desde una copia con 22 migraciones faltan cuatro. Desde una con 24 faltan dos. En la demostración habitual sigue pendiente comprobar y aplicar las que correspondan, con respaldo y restauración verificada. **Una reversión de 25 y 26 elimina costos, compras, proveedores y jornadas, y reclasifica movimientos.** Ensayarla únicamente en una copia desechable.

## Qué falta y cómo comprobarlo

| Prioridad | Trabajo pendiente | Criterio de aceptación |
|---|---|---|
| 1 · Compartir | Revisar `git status --short` y `git diff --check` desde la raíz. Al preparar la entrega incluir también archivos nuevos, pruebas, vistas, migraciones y documentación. Excluir secretos, respaldos y archivos de entorno privados. | Una copia limpia de la revisión compartida contiene las cuatro migraciones y descubre las ocho pruebas de 8F y 8G. |
| 2 · Demostración | Preparar un respaldo, revisar migraciones pendientes, actualizar la copia de demostración y compilar recursos. | Las 26 migraciones del corte figuran aplicadas. Los datos previos y el inicio de sesión se conservan. |
| 3 · Compras en navegador | Comprar 10 aguas a S/ 1,00 y 5 a S/ 1,30 en el mismo almacén. Vender 2 a S/ 2,50. Comprobar el historial tras otra compra y luego anular la venta. | Promedio inicial S/ 1,10, stock de 13 tras la venta, ganancia bruta S/ 2,80 y margen 56 %. La compra siguiente conserva el margen histórico. La anulación repone dos unidades y excluye la venta del informe. |
| 4 · Asistencia en navegador | Programar un turno, autorizar el navegador, cambiar de cuenta y marcar como trabajador. Probar una terminal revocada, una salida pendiente y un turno nocturno. | Se rechaza la terminal revocada. El trabajador solo ve sus jornadas. La corrección queda auditada y el aforo de socios permanece igual. |
| 5 · Piloto | Probar alta, invitación y recuperación con URL accesible y destinatario autorizado. Instalar supervisión permanente de tareas y cola. Probar impresión física de tickets. | Enlaces utilizables desde el dispositivo del destinatario, tareas sin atrasos ni duplicados, ticket legible y bien cortado. |
| 6 · Decisiones del equipo | Acordar el procedimiento de arqueo con una sola persona, la conservación y los envíos. Definir planes, proveedor, cobros y baja del cliente antes de retomar fase 3 y 8D. | Decisiones registradas. Mientras tanto se conserva la aprobación independiente de diferencias, la simulación de limpieza y la pausa de 8D. |

## Cómo repetir la validación

Ejecutar desde el backend con dependencias instaladas y dos bases PostgreSQL desechables distintas. Verificar conexión efectiva, base, esquema `fitnesscat` y ausencia de configuración cacheada de otro entorno. **`phpunit.xml` por sí solo no aísla la base.** Configurar `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `MAIL_MAILER=array` y `QUEUE_CONNECTION=sync`. Para cada ejecución seleccionar su propia `DB_DATABASE` y `FITNESSCAT_MODALIDAD=local` o `nube`. No usar credenciales SMTP reales en pruebas.

```powershell
php artisan migrate:status
php artisan migrate
php artisan migrate:status
php vendor/bin/phpunit --filter ComprasAsistenciaTest
php vendor/bin/phpunit
node --test tests/js/*.test.js
npm.cmd run build
git diff --check
```

**Resultado de referencia del corte.** En cada modalidad se verificaron 26 migraciones y pasaron 233 pruebas PHP con 4 131 aserciones, sin errores, fallos ni omisiones. Las ocho pruebas específicas de 8F y 8G sumaron 151 aserciones. Pasaron las 19 pruebas JavaScript y Vite. Pint aprobó los archivos de esta entrega. El análisis general señaló diferencias de formato en 21 archivos ajenos a ella.

La verificación cubrió Laravel, API, respuestas web y PostgreSQL aislado. Quedan abiertas la interacción visual, el equipo del piloto y la ejecución en una nube real. Registrar por separado los resultados de esas comprobaciones cuando se realicen.
