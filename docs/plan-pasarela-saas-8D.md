# FitnessCat · Fase 8D · Pasarela de cobro de suscripciones

**En pausa · Dificultad alta · Punto de partida 8C**

La central de FitnessCat necesita cobrar la suscripción del software a cada gimnasio y reconocer un único período de servicio por renovación. Esta propuesta cubre el pago iniciado por el cliente y la confirmación automática. Quedan fuera los cobros a socios, los turnos de caja, la facturación electrónica y los débitos recurrentes sin intervención del cliente.

## Decisiones antes de programar

| Responsable propuesto | Decisión | Resultado necesario |
|---|---|---|
| Negocio | Elegir proveedor y medios de pago | Comparar monedas, comisiones, plazos de abono, devoluciones y disponibilidad de pruebas en Perú. |
| Producto | Definir quién inicia y quién revisa el cobro | Resolver cómo pagará un propietario con acceso suspendido y cómo recibirá el enlace un gimnasio con instalación Local. |
| Producto y finanzas | Definir vigencia de la orden y tratamiento de excepciones | Acordar qué hacer ante pago tardío, tarifa modificada, cancelación, pago manual concurrente, devolución o contracargo. |
| Desarrollo | Validar capacidades del proveedor elegido | Documentar firma, consulta del pago, identificadores estables, reintentos, protección contra cobros duplicados y separación entre pruebas y producción. |

**Propuesta inicial** · Usar una página de pago alojada por el proveedor. Empezar con un simulador local y pasar después al entorno de pruebas del proveedor elegido. Ningún proveedor está seleccionado.

## Reglas que se conservan de 8C

- Calcular el importe en céntimos en el servidor con la revisión de oferta correspondiente. Cobrar el alta solo en el primer período de pago y la mensualidad completa al renovar.
- Aplicar mejoras y reducciones al comienzo del período renovado, sin prorrateo. Mantener la cobertura anterior hasta entonces y conservar los recursos que excedan las nuevas cuotas.
- Usar el calendario de Lima, el fin exclusivo y el día de facturación del contrato. Acordar la regla para meses cortos y verificar el retorno al día original.
- Mantener la emisión e instalación de licencias firmadas para Local. La central procesará la confirmación, sin exigir conexión permanente al gimnasio.

## Entregas y criterios de salida

| Bloque | Dificultad | Trabajo y condición para avanzar |
|---|---|---|
| 8D.1 · Órdenes | Media | Preparar una migración reversible. Guardar organización, contrato, revisión, fechas, importes, moneda, iniciador y vencimiento. Dos solicitudes simultáneas para la misma renovación deben recuperar la misma orden abierta. |
| 8D.2 · Inicio de pago | Media | Crear una interfaz de proveedor y un simulador. Mostrar el desglose antes de pagar. Reutilizar la clave de idempotencia al reintentar. Si hay un corte tras enviar la solicitud, consultar el intento anterior antes de crear otro. |
| 8D.3 · Confirmaciones | Alta | Verificar la firma según el proveedor, conservar el evento de forma durable y procesarlo con reintentos. Probar eventos falsos, repetidos, simultáneos y fuera de orden. |
| 8D.4 · Renovación | Alta | Integrar con `ContratoServicio::siguienteInicio()` y `SuscripcionService::registrarPeriodo()`. Confirmar un solo período, respetar el cambio reservado y actualizar la vigencia de 7B.1. |
| 8D.5 · Conciliación | Alta | Mostrar en Plataforma órdenes pendientes, pagadas y en revisión. Consultar pagos sin notificación y registrar quién resolvió cada incidencia. Probar la recuperación después de interrumpir el proceso. |
| 8D.6 · Piloto | Alta | Integrar el proveedor elegido en su entorno de pruebas. Validar con dos organizaciones, revisar resultados con finanzas y ensayar la desactivación antes de autorizar dinero real. |

## Cómo procesar una confirmación

1. Verificar la autenticidad del mensaje original y su vigencia según el protocolo elegido. El retorno del navegador solo mostrará el estado consultado en el servidor.
2. Registrar de forma única el evento por proveedor, entorno e identificador. Si se repite con contenido diferente, avisar para revisión. Confirmar la recepción al proveedor después de persistir el evento.
3. Consultar el estado vigente del pago con el proveedor fuera de la transacción de base de datos. Contrastar cuenta receptora, entorno, referencia de orden, importe y moneda. Ante indisponibilidad, reintentar sin ampliar la cobertura.
4. Bloquear el contrato y la orden en una transacción. Verificar que el pago externo no se haya aplicado a otra orden y que el período y la revisión sigan disponibles. Registrar el período, vincular el pago y marcar el evento como procesado en la misma transacción.
5. Si ya existe el mismo pago aplicado, devolver el resultado previo. Si se recibió un segundo pago distinto por el mismo período, derivarlo a conciliación sin crear otro mes. Un rechazo antiguo no debe revertir un pago confirmado.

Separar **orden**, **intentos de pago** y **eventos**. Una orden puede tener varios intentos y un pago puede generar varias notificaciones. Exigir unicidad del identificador externo de pago por proveedor y entorno, además de la unicidad del evento. Mantener las restricciones de los períodos existentes. Registrar al iniciador y el origen automático de la confirmación sin atribuirle una validación manual.

## Pruebas de aceptación

| Escenario | Resultado esperado |
|---|---|
| Doble clic, dos procesos concurrentes o respuesta perdida | Una sola solicitud efectiva al proveedor y un único período al aprobarse. |
| Firma inválida, contenido alterado o referencia de otro comercio | Ninguna renovación. Registrar el motivo sin exponer secretos. |
| Pago pendiente, rechazado o abandono del navegador | Sin cobertura adicional hasta recibir una aprobación verificable. |
| Aprobación repetida con el mismo evento o con identificadores distintos | Un pago aplicado y un período. El importe permanece intacto. |
| Rechazo tardío tras aprobación o notificación omitida | Prevalece el estado verificado y la conciliación recupera la confirmación faltante. |
| Pago manual simultáneo, segundo pago aprobado o contrato cancelado | Conservar el dinero recibido en el registro de conciliación y evitar una segunda renovación automática. |
| Cambio de plan reservado y pago anticipado | Activar la nueva oferta al renovar. Comprobar cuotas, ausencia de prorrateo y licencia Local. |
| Dos gimnasios y usuarios sin permiso | Ningún acceso cruzado a órdenes, enlaces ni historial. |
| Fallo entre el registro del período y la actualización de la orden | Reversión atómica y reintento seguro. |
| Reembolso o contracargo | Conservar el historial y aplicar la política aprobada por finanzas. |

## Activación y reversión

- Ejecutar migración, reversión y reaplicación en PostgreSQL aislado. Ejecutar la regresión de Local y Nube simulada, pruebas JavaScript y compilación. Usar correo en memoria.
- Mantener credenciales separadas por entorno y fuera del repositorio. Excluir de los registros claves, datos de tarjeta y enlaces de pago completos.
- En el piloto, comparar los importes aprobados por el proveedor con pagos aplicados y casos en revisión. Investigar toda diferencia antes de ampliar el acceso.
- Para detener el piloto, bloquear nuevas órdenes y mantener la recepción y conciliación de pagos en tránsito. Conservar el historial. Verificar el estado de cada orden abierta antes de permitir el registro manual.

**Para retomar** · Resolver la tabla de decisiones, revisar el [plan técnico de 8C](plan-fitnesscat-fases.md#operación-de-8c) y comenzar por 8D.1 en una base aislada. Este documento describe trabajo futuro.
