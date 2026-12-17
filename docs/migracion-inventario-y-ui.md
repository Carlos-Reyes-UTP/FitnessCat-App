# Migración de inventario y mejoras UI

Esta rama restaura la base web modular que `main` había revertido, añade el módulo de inventario y aplica las fases 0 y 1 de mejoras UI/UX.

## Preparación

1. Respaldar la base de datos y desplegar el código en un entorno de ensayo.
2. Instalar dependencias PHP y JavaScript según los archivos de lock del proyecto:

   ```sh
   composer install --no-interaction --prefer-dist --optimize-autoloader
   npm ci
   ```

3. Compilar los recursos del frontend:

   ```sh
   npm run build
   ```

## Migraciones

Ejecutar desde `Backend-FitnessCat-Laravel` durante el despliegue:

```sh
php artisan migrate --force
```

Esto aplica las migraciones pendientes de la base modular y crea `solicitudes_idempotentes`, usada para evitar duplicar cobros, ventas y movimientos cuando se reintenta una solicitud. La migración no elimina datos existentes. Verificar el resultado con `php artisan migrate:status`.

## Verificación y reversión

En el entorno de ensayo, probar el registro e inicio de sesión, navegación de inventario, entradas y salidas de stock, búsqueda remota de productos y socios y reintentos de formularios de cobro/venta/movimiento. Para revertir la última migración propia, detener primero las escrituras que dependan de idempotencia y ejecutar `php artisan migrate:rollback --step=1`; revisar el estado de la base antes de volver a desplegar. No revertir migraciones compartidas de la base modular sin evaluar sus dependencias.
