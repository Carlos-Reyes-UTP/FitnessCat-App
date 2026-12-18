# FitnessCat · Revisión de la limpieza de registros temporales (7B.5)

**Decisión vigente del 18 de diciembre de 2026** — Mantener la simulación diaria en el equipo local. El borrado automático queda pendiente de acuerdo. La política se aplica a todas las organizaciones de la base y también a los registros de autenticación compartidos.

## Plazos propuestos para el equipo

| Datos | Cuándo serían candidatos | Qué se conserva |
|---|---|---|
| Solicitudes idempotentes | 90 días desde la creación, con resultado confirmado | Solicitudes pendientes y las que carecen de una operación original con el mismo identificador de resultado, organización y clave |
| Invitaciones de personal | 30 días desde el vencimiento, sin respuesta ni cancelación | Aceptadas, rechazadas, canceladas y las que aún están dentro del plazo |
| Altas de propietario pendientes | 7 días desde el vencimiento del enlace | Cuentas creadas, altas sin fecha de vencimiento y enlaces renovados que siguen dentro del plazo |
| Recuperación de contraseña | 1 día después de terminar la vigencia configurada del enlace | Enlaces vigentes y los que todavía están en el día de gracia |
| Tokens de acceso de Sanctum | 1 día desde la primera caducidad aplicable, explícita o global | Tokens vigentes, sin vencimiento aplicable o dentro del día de gracia |

El límite se incluye al cumplirse el plazo exacto. La gracia solo pospone la eliminación del registro. El enlace o token vencido sigue siendo inválido.

Para solicitudes se comprueban ventas, cobros, devoluciones, movimientos de caja e inventario, accesos y altas de membresía. Una salida con clave distinta de la guardada en el acceso se conserva. Tras depurar una solicitud respaldada, reutilizar la clave devuelve un error de validación. El operador debe consultar la operación original antes de iniciar otra.

Se preservan cierres de caja, bitácora, ventas, pagos, existencias y usuarios. El historial de limpieza guarda fechas, modo y cantidades por tabla, sin correos, claves ni tokens.

## Revisar sin eliminar

Desde `Backend-FitnessCat-Laravel` se pueden ejecutar estos comandos de consulta.

```powershell
php artisan temporales:limpiar
php artisan temporales:estado
php artisan schedule:list
```

El primero calcula candidatos actuales sin modificar los registros, incluso si se habilita el borrado automático. El segundo muestra el modo configurado y los últimos diez ciclos programados. Las consultas manuales no crean ciclos. El tercero permite comprobar la programación.

El programador de Laravel debe estar en marcha. Si aún no está corriendo, `php artisan schedule:work` lo inicia en primer plano y también ejecuta las demás tareas de FitnessCat. Se comprueba cada minuto si falta el ciclo del día en Lima. Tras un apagado se revisa todo lo elegible en el primer ciclo disponible. Cada modo tiene su propio ciclo diario. Si falla la transacción programada, se puede reintentar en el siguiente minuto. Los registros bloqueados quedan para una revisión posterior.

## Acuerdo y activación futura

1. Revisar varios días de conteos. Anotar responsables, aprobación, fecha, excepciones por organización y plazo de reintento que necesitan las integraciones. Si se requieren excepciones individuales, mantener la simulación hasta implementarlas.
2. Verificar una copia restaurable y ensayar en una base aislada. Comparar cierres, bitácora y operaciones antes y después. Reservar `php artisan temporales:limpiar --aplicar` para este ensayo. **Ese comando elimina datos de inmediato incluso con la simulación automática activa** y puede confirmar lotes parciales de 250 filas.
3. Mantener estos valores en la configuración mientras se decide. Son los valores predeterminados. Cada plazo se expresa en días enteros positivos.

```dotenv
FITNESSCAT_LIMPIEZA_APLICAR=false
FITNESSCAT_RETENCION_SOLICITUDES_DIAS=90
FITNESSCAT_RETENCION_INVITACIONES_DIAS=30
FITNESSCAT_RETENCION_REGISTROS_DIAS=7
FITNESSCAT_RETENCION_TOKENS_DIAS=1
```

4. Solo tras aprobar el cambio, detener el programador, ajustar los plazos en `.env`, cambiar `FITNESSCAT_LIMPIEZA_APLICAR` a `true`, ejecutar `php artisan config:clear` y revisar modo y candidatos. Al reiniciar el programador, el borrado podría ejecutarse en el primer minuto aunque ya haya una simulación ese día.
5. Revisar `php artisan temporales:estado` tras el ciclo. Para detener futuros borrados, volver a `false`, limpiar la caché de configuración y reiniciar el programador. Esto no recupera filas ya eliminadas. La recuperación requiere el respaldo validado.

## Evidencia local

La migración 18 se aplicó, revirtió y reaplicó en PostgreSQL de pruebas. En la base de trabajo se aplicó y se verificó un ciclo simulado con cero candidatos y un segundo intento omitido. El borrado se ensayó exclusivamente con datos de prueba en la base aislada. Las cinco pruebas de `LimpiezaTemporalesTest` cubren los plazos, lotes, reenvíos, cambio de día, reintentos y conservación del historial.
