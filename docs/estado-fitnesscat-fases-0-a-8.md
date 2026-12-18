# FitnessCat · Estado de las fases 0 a 8

**Corte del 18 de diciembre de 2026 · Entorno local**

Se completó el alcance local de las fases **0, 1, 2, 5, 6 y 7**. Las fases **3 y 4** tienen un núcleo operativo con reglas comerciales pendientes. La limpieza diaria de 7B.5 queda en simulación a la espera de la revisión del equipo.

**Próxima decisión — fase 8.** Priorizar la siguiente función con el gimnasio piloto tras 8E. En paralelo queda revisar la [política de conservación propuesta](limpieza-temporales-7B5.md) antes de autorizar borrados.

Este informe sigue la numeración del plan de producto. El [plan técnico de entregas](plan-fitnesscat-fases.md) contiene las rutas de la API, los casos de prueba y el historial por entrega.

## Alcance implementado

| Fase | Estado | Qué se puede probar | Dificultad principal |
|---|---|---|---|
| 0 · Entorno | Completa | Migraciones locales, restauración de respaldo y pruebas aisladas en dos modalidades. | Evitar que las pruebas escriban en la base de uso diario. |
| 1 · Ventas, pagos y caja | Completa con pagos mixtos desde 8A | Venta, descuento de existencias, pago, movimientos y cierre de turno. | Mantener coherentes ventas, efectivo y existencias al repetir una solicitud. |
| 2 · Personal y permisos | Completa | Roles combinados, permisos por sede y área, protección del propietario y vinculación por invitación desde 6C. | Evitar que el acceso a una sede u organización se extienda a otra. |
| 3 · SaaS y licencias | Parcial | Contratos del software, vigencia, gracia, suspensión, licencias locales, cuotas y cambios al renovar. | Evitar cobros duplicados y preservar datos al dar de baja. |
| 4 · Membresías y acceso | Parcial | Renovación anticipada, pausas, horarios, aforo y control de sesiones de socios. | Resolver fechas y saldos cuando se superponen contratos o pausas. |
| 5 · Auditoría de caja | Completa con dos responsables | Arqueo ciego, motivo de diferencia, aprobación independiente y bitácora. | Mantener el control en gimnasios atendidos por una sola persona. |
| 6 · Cuentas | Completa en local | Alta verificada, invitaciones, bajas, recuperación y revocación de sesiones. | Garantizar un único uso por enlace y comprobar la entrega fuera del entorno local. |
| 7 · Automatizaciones | Validada en Local y Nube simulada | Colas, contratos SaaS, membresías, avisos de socios, alertas de caja y limpieza. | Mantener operativos el programador y el trabajador. Acordar envíos y retención para el piloto. |
| 8 · Piloto | 8A a 8C y 8E implementadas | Dividir cobros, devolver por medio, conciliar el turno y emitir tickets de venta. Configurar cuotas y cambiar de plan al renovar. Gestionar pases, promociones y abonos de socios. | Priorizar las demás funciones con el gimnasio. |

### Fase 6 por entrega

| Entrega | Resultado verificado |
|---|---|
| 6A · Bajas | Retirar un vínculo conserva los demás gimnasios. Perder el último invalida los accesos anteriores. |
| 6B · Invitaciones | El invitador asigna roles y alcance. Cancelar o reenviar invalida el enlace anterior. Vigencia predeterminada de 48 horas. |
| 6C · Aceptar o rechazar | Una cuenta nueva define su clave. Una existente confirma la suya y conserva sus otros vínculos. Al aceptar se vuelven a comprobar permisos, licencia y alcance. Rechazar consume el enlace sin conceder acceso. |
| 6D · Contraseñas | El enlace de recuperación dura 60 minutos. Restablecer la contraseña revoca los accesos anteriores. Cambiarla desde el perfil conserva el acceso que inició el cambio. |
| 6E · Propietario | El gimnasio se crea al confirmar correo y contraseña. El enlace dura 24 horas y se puede reenviar tras 60 segundos. La fecha de confirmación en Lima cuenta como día 1. Desde el día 15 la prueba deja de autorizar escrituras. |

## Evidencia de la validación integral al cierre de 6E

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
| 3 · Alta | Acordar cobro recurrente, exportación y baja del cliente. | Probar reintentos y bajas en dos organizaciones. Preservar datos, aislar organizaciones y registrar un único cobro. |
| 4 · Alta | Acordar desde cuándo se renueva una membresía vencida, tolerancia y matrícula. | Verificar el último día, el día posterior y el siguiente ingreso tras renovar, pausar o cambiar de plan. Comprobar fechas, saldo y sesiones restantes. |
| 5 · Media | Decidir quién revisa diferencias si trabaja una sola persona. Conservar la regla actual de aprobación independiente hasta acordarlo. | Probar el caso de un único responsable y el de dos. Conservar conteo, motivo, identidad y fecha de revisión. |
| 6 · Media | Configurar una URL accesible y un buzón autorizado para el piloto. Definir cómo verificar la identidad si el equipo local no tiene conexión. | Abrir invitación, recuperación y alta desde correo real. Verificar reenvío, caducidad, enlace sustituido y recuperación ante fallo de entrega. |

### Fase 7 · Automatizaciones

El [archivo de consola](../Backend-FitnessCat-Laravel/routes/console.php) programa la revisión cada minuto. La [guía de operación](plan-fitnesscat-fases.md#operación-de-7a) explica el arranque y la consulta de fallos.

#### 7A · Programador y colas · Completada en local

1. La comprobación diaria cuenta las sedes existentes al ejecutar. No reconstruye el número histórico de sedes ni altera datos comerciales.
2. Una clave única por organización, tarea y día de Lima evita duplicados. El trabajador bloquea la fila y confirma el resultado junto con la operación en PostgreSQL.
3. El historial conserva inicio, fin, resultado, intentos y clase del último error. Los trabajos pendientes persisten al apagar el equipo.
4. Se comprobaron dos programadores y dos trabajadores en paralelo, el cambio de día, una interrupción de 35 días, fallos al encolar, reintentos y agotamiento de intentos. La migración 13 se revirtió y reaplicó en la base aislada. En la base local las tres organizaciones terminaron en un intento cada una.

**Cierre de 7A.** Cada organización obtiene un solo resultado por periodo. Se puede consultar el último resultado, distinguir fallos pendientes y recuperar el trabajo atrasado sin repetir lo ya completado.

#### 7B · Reglas y avisos · Dificultad alta

| Orden | Entrega | Riesgo y prueba de aceptación |
|---|---|---|
| 1 | Contratos del software, completada | La revisión de Nube comprueba los pagos bajo bloqueo y conserva la suspensión manual. La administración muestra la última revisión y la cobertura. Quedan pendientes los correos comerciales al propietario. |
| 2 | Membresías, completada | La revisión aplica inicios, retornos y vencimientos según la fecha de Lima. Se comprobó que un trabajo atrasado respeta las cancelaciones y renovaciones, conserva las sesiones consumidas y no amplía dos veces el periodo. |
| 3 | Avisos de socios, completada en simulación | Correo de vencimiento o inactividad con historial en la ficha del socio. Se probó una interrupción y el reintento individual. Queda validar SMTP real con un destinatario autorizado antes de habilitar el piloto. |
| 4 | Turnos abiertos, completada | Una alerta interna por turno tras 12 horas abierto y 60 minutos sin operaciones. Ambos umbrales son configurables. Solo el responsable o los supervisores con alcance pueden verla. El conteo físico y el cierre siguen a cargo del cajero. |
| 5 | Limpieza, implementada en simulación | Se validó el borrado en la base aislada y se comprobó la conservación de cierres y bitácora. Falta acordar los plazos definitivos. |

#### Validación integral de la fase 7 · 18 de diciembre de 2026

En cada modalidad pasaron las **188 pruebas PHP con 3.237 aserciones**. El total incluye las 39 pruebas específicas de la fase 7 con 708 aserciones. También pasaron las 16 pruebas JavaScript, Vite y Pint.

Se ejecutaron dos ciclos con el trabajador de PostgreSQL en la base aislada. Una membresía venció y quedó excluida de los avisos. Otro socio recibió un único aviso simulado. Se registró una alerta de caja y el enlace de recuperación caducado siguió presente tras la simulación. La cola terminó vacía. El contrato SaaS se revisó únicamente en Nube simulada.

La base de trabajo tenía 18 migraciones aplicadas, cero tareas pendientes y cero trabajos fallidos al consultar el estado. Los avisos de socios y la limpieza continúan en simulación.

#### Pendientes para el piloto

| Decisión | Cómo comprobarla |
|---|---|
| Operación en servidor | Supervisar programador y trabajador, reiniciarlos y comprobar que se recuperan periodos sin duplicados. |
| Correo de socios y propietarios | Validar SMTP con un destinatario autorizado y acordar umbrales de avisos. Los avisos comerciales al propietario siguen siendo internos. Falta decidir si se enviarán por correo e implementar ese canal si se aprueba. |
| Turnos de caja | Confirmar con el gimnasio que 12 horas de apertura y 60 minutos de inactividad se ajustan a sus horarios. |
| Retención | Revisar conteos, aprobar plazos y comprobar un respaldo restaurable antes de habilitar borrados. |

### Fase 8 · Funciones para el piloto

Elegir una función por entrega según frecuencia de uso, coste y dependencia de terceros. La [guía de 8A](plan-fitnesscat-fases.md#operación-de-8a) detalla el flujo web, la API y la migración 19. La [guía de 8B](plan-fitnesscat-fases.md#operación-de-8b) explica la numeración y la impresión. La pasarela y la facturación electrónica se evalúan por separado.

| Candidata | Dificultad | Prueba o decisión previa |
|---|---|---|
| 8A · Pagos mixtos y devoluciones, completada en local | Alta | Se probaron S/ 40 en efectivo y S/ 50 por Yape. Con S/ 100 iniciales el cierre cuadró en S/ 140. Devolver S/ 12,51 por Yape en otro turno mantuvo intacto el efectivo. |
| 8B · Tickets, series y correlativos, completada en local | Media | Se comprobaron numeración concurrente por punto de venta, copias, anulaciones y devoluciones. Falta probar el ancho, los márgenes y el corte con la impresora del piloto. |
| [8C · Cuotas y cambios de plan](plan-fitnesscat-fases.md#operación-de-8c), completada en local | Alta | Cuotas sin tope hasta que la central las configure. Cambios al renovar sin prorrateo. Se verificó que una reducción conserva los recursos existentes. |
| [8D · Pasarela de cobros](plan-pasarela-saas-8D.md), en pausa | Alta | Seleccionar proveedor y probar en su entorno de pruebas confirmaciones auténticas, repetidas y fuera de orden. |
| [8E · Membresías de socios](plan-fitnesscat-fases.md#operación-de-8e), completada en local | Alta | Pases de tres días y tres entradas cada seis meses, descuentos por plan y primer abono obligatorio. Se comprobaron devoluciones y cambios al renovar con saldos y sesiones separados. |
| Compras, costes y margen | Media a alta | Definir el método de coste y conciliar compras, devoluciones, mermas y consumo interno con existencias. |
| Asistencia laboral y dispositivos | Alta | Separar la jornada del trabajador del aforo de socios. Validar lectores o molinetes con el equipo disponible. |

## Cómo retomar el desarrollo

1. Registrar las decisiones comerciales pendientes antes de activar cada automatización. Para envíos externos, añadir deduplicación por destinatario y evento. La transacción local no puede deshacer un correo ya enviado.
2. Confirmar que PHPUnit apunta a una base aislada. El archivo `phpunit.xml` por sí solo no cambia la base. En el equipo actual PHP CLI requiere cargar Sodium para las pruebas de licencias.
3. Por cada entrega, comprobar Local y Nube simulada, pruebas JavaScript y compilación cuando corresponda. Ensayar migraciones y reversión en una copia desechable.
4. Registrar resultados, límites conocidos y decisiones antes de pasar a la siguiente entrega. Mantener credenciales, archivos de entorno y respaldos fuera del repositorio.
