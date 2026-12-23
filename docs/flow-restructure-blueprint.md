# FitnessCat — Flow & Information Architecture Restructure Blueprint

> **Document Scope:** Architecture & UX Restructure Plan (Step 1 — Zero source code changes).
> **Target Codebase:** `Backend-FitnessCat-Laravel`
> **Design System Guardrails:** Strictly preserves `resources/css/tokens/theme.css` (`DM Sans` / `DM Mono`, neutral layered surfaces, `<x-ui.*>` primitives). Zero gradients, zero neon accents, zero `animate-pulse`, zero database migrations, and 100% preservation of existing named routes, `@permiso` / `autorizarPermiso`, `@funcion` commercial plan gates, idempotency keys (`clave_solicitud`), and `BitacoraService` audit logs.

---

## Executive Shift: From Database Mirrors to Daily Jobs-to-be-Done

Today, FitnessCat's navigation and several operational pages mirror backend database tables (`Productos`, `Categorías`, `Existencias`, `Movimientos`, `Pagos`, `Devoluciones`, `Turnos`, `Horarios`) instead of how **Owners**, **Admins**, and **Receptionists** actually work on the gym floor. That creates three structural bottlenecks:

1. **Cross-Menu Hunting:** Related daily tasks are split across distant groups (`Asistencia del personal` sits in *Operación*, while `Personal` and `Horarios` sit in *Administración*; `Reporte de ventas` is buried under *Mi gimnasio*).
2. **Rigid "List + Modal" & Hidden-Queue Patterns:** Pages like `/pagos` hide pending receivables inside a modal dropdown, `/productos` hides live stock levels, `/membresias` forces a multi-screen hop to collect payment, and `/horarios` stacks ~18 inputs without a weekly visual grid.
3. **Operational Dead-Ends:** `/acceso` blocks a member without offering `Cobrar saldo` or `Renovar`, `/pos` blocks checkout without an inline `"Abrir turno"`, and `/asistencia` repeats "terminal not authorized" 3 times while hiding the manager authorization control inside a collapsed `<details>`.

This blueprint restructures the **global shell**, **navigation tree**, and **7 high-frequency operational screens** so every core job finishes in the **minimum possible clicks** without sacrificing security, auditability, or FitnessCat's minimalist aesthetic.

---

## 1. New Information Architecture: Sidebar, Subnavs & Global Shell

### 1.1 Before vs. After Sidebar Tree (`config/navegacion.php`)

| Before (3 Groups · 9 Top Items · Fragmented) | After (4 Role-Aligned Groups · Zero Cross-Menu Hunting) |
| :--- | :--- |
| **Operación**<br>• Dashboard<br>• Control de acceso (`Recepción QR`, `Historial de accesos`)<br>• Asistencia del personal *(split from Equipo)*<br>• Punto de venta | **Operación** *(Front desk & daily throughput)*<br>• **Dashboard** (`dashboard`)<br>• **Control de acceso** (`acceso.index`, `accesos.index`)<br>• **Punto de venta** (`pos.index`) |
| **Gestión**<br>• Socios (`Socios`, `Membresías`, `Planes y tarifas`)<br>• Ventas y caja (`Ventas`, `Caja y turnos`, `Pagos`, `Devoluciones`)<br>• Catálogo e inventario (`Productos`, `Categorías`, `Existencias`, `Compras y margen`, `Movimientos`, `Registrar movimiento`) | **Gestión** *(Members, revenue & stock)*<br>• **Socios** (`socios.index`, `membresias.index`, `planes.index`)*<br>• **Caja y cobros** (`caja.index`, `pagos.index`, `ventas.index`)**<br>• **Inventario** (`productos.index`, `compras.index`, `inventario.movimientos`)***<br>• **Reportes** (`reportes.ventas`) *(surfaced directly for `ingresos.ver`)* |
| **Administración**<br>• Equipo y sedes (`Personal`, `Horarios`, `Roles y permisos`, `Sedes`, `Áreas`, `Puntos de venta`, `Almacenes`) *(7 mixed tabs)*<br>• Mi gimnasio (`Organización`, `Reporte de ventas`, `Estado de licencia`/`Suscripción`) | **Equipo** *(Unified people management)*<br>• **Equipo** (`asistencia.index`, `horarios.index`, `personal.index`)**** |
| *(No dedicated Setup group)* | **Configuración** *(Pure gym setup isolated from daily work)*<br>• **Sedes e infraestructura** (`organizacion.index`, `sedes.index`, `areas.index`, `almacenes.index`, `puntos-venta.index`)<br>• **Roles y permisos** (`roles.index`)<br>• **Licencia / Suscripción** (`licencia.index` / `suscripcion.index`) |

*\* `Reglas` (`membresias.politica`) & `Promociones` (`promociones.*`) live inside `planes.index` ("Planes y reglas").*
*\*\* `devoluciones.index` stays routable & accessible via inline `Devolver` inside `/pagos`, plus a discrete **`Historial de devoluciones`** link (`route('devoluciones.index')`, gated by `@permiso('ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver')` and `@funcion('pagos')`) in `/pagos` (header/history toolbar) and/or `/caja` so owners can audit past refunds in 1 click without memorizing `/devoluciones`; `caja.auditoria` remains linked from `/caja`.*
*\*\*\* `categorias.index` is demoted to a header drawer on `/productos`; `inventario.movimientos.crear` is removed as a nav tab (route kept for backward compatibility); `inventario.index` remains routable for multi-warehouse breakdown when `almacenes > 1`.*
*\*\*\*\* Permission filtering in `config/navegacion.php` automatically resolves `Equipo` to `Asistencia` (1 click) for receptionists/trainers without `personal.gestionar`, while Owners/Managers get all 3 unified tabs.*

### 1.2 Subnav Partial Mapping (`resources/views/partials/subnav-*.blade.php`)

| Partial | Current Tabs | Restructured Tabs |
| :--- | :--- | :--- |
| `subnav-acceso.blade.php` | `Recepción QR`, `Historial de accesos` | **Keep as-is** (`Recepción QR`, `Historial de accesos`) |
| `subnav-socios.blade.php` | `Socios`, `Membresías`, `Planes y tarifas` | `Socios`, `Membresías`, `Planes y reglas` *(absorbs policy + promos)* |
| `subnav-ventas.blade.php` | `Ventas`, `Caja y turnos`, `Pagos`, `Devoluciones` | `Caja y turnos`, `Cobros y pagos` (`pagos.index`), `Ventas` *(action-first order; `Devoluciones` triggered inline from `/pagos`, plus discrete **`Historial de devoluciones`** link in `/pagos` & `/caja`)* |
| `subnav-catalogo.blade.php` | `Productos`, `Categorías`, `Existencias`, `Movimientos`, `Registrar movimiento`, `Compras y margen` *(6 tabs)* | `Productos y stock` (`productos.index`), `Compras` (`compras.index`), `Movimientos` (`inventario.movimientos`, `@funcion('movimientos_detallados')`) *(max 3 tabs)* |
| `subnav-equipo.blade.php` | `Personal`, `Horarios`, `Roles`, `Sedes`, `Áreas`, `Puntos de venta`, `Almacenes` *(7 mixed tabs)* | **Rebuilt (3 tabs):** `Asistencia` (`asistencia.index`), `Horarios` (`horarios.index`), `Personal` (`personal.index`) |
| `subnav-gimnasio.blade.php` → **`subnav-configuracion.blade.php`** | `Organización`, `Reporte de ventas`, `Licencia`/`Suscripción` | `Organización`, `Sedes`, `Áreas` (`@funcion('gestion_areas')`), `Almacenes`, `Puntos de venta` *(with `Roles` & `Licencia/Suscripción` as direct sidebar items)* |

### 1.3 Global Shell & License Warning Deduplication

- **Remove Duplicate Top Warning Banner (`resources/views/layouts/app.blade.php`, lines 91–125):**
  - Currently, `aviso_vencimiento_proximo` renders a full-width yellow banner at the top of `<main>` **even when** `sidebar-contenido.blade.php` (lines 29–40) already displays the `Licencia Xd` pill.
  - **Fix:** Hide the top `aviso_vencimiento_proximo` banner on desktop (`hidden mobile:flex`) when `sidebar-contenido` shows the `Licencia Xd` pill, or surface a compact `Licencia Xd` pill directly in the mobile header (`partials/sidebar.blade.php`) and remove the duplicate `aviso_vencimiento_proximo` top banner altogether.
  - **Keep full-width top alerts strictly for high-severity states:** `estado === 'gracia'` (`bg-alert-bg`) and `modo_solo_lectura` (`suspendida` / expired, `bg-error-bg`).
- **Defensive Shell Fixes:**
  - `resources/views/components/ui/flash.blade.php` (line 7): Guard `$errors` with `isset($errors) && $errors->any()` so unknown URLs (e.g., `/reportes`) render a clean HTTP 404 instead of crashing with HTTP 500 (`Undefined variable $errors`).
  - `resources/views/errors/plan-requerido.blade.php`: In `local` mode (`config('fitnesscat.modalidad') === 'local'`), point the primary CTA to `route('licencia.index')` (not `/planes-saas`) and link the brand header to `route('dashboard')` when authenticated.

---

## 2. Layout Restructure Specs (7 Core Operational Areas)

### Area 1: `/horarios` — Visual Schedule Workspace

#### Current Structural Bottleneck
`resources/views/personal/horarios.blade.php` (990 lines) stacks 2 heavy cards in the left column (`Turnos de la sede` + `Fechas y días` + hidden `Horario puntual` = ~18 inputs). When a sede has zero saved templates, `Repartir horario` starts disabled behind a dead-end empty state. Meanwhile, the right-hand list only shows monthly totals (`0 jornadas`) with zero weekly visual coverage.

#### Redesigned Layout (2-Column Split + Weekly Coverage Grid + Sticky Apply Bar)
```text
+----------------------------------------------------------------------------------+
| Horarios · [Sede Principal v]      < Semana 15-21 dic > [Esta semana] [Plantillas]|
+----------------------------------------------------------------------------------+
| 1. TURNO Y DIAS (lg:col-span-4)    | 2. EQUIPO Y GRILLA SEMANAL (lg:col-span-8)  |
| +--------------------------------+ | +-----------------------------------------+ |
| | Plantillas y presets           | | | [Buscar...] [Todos|Sin horario|Selec(3)]| |
| | [Mañana 06-14] [Tarde 14-22]   | | +-----------------------------------------+ |
| | [Full 08-17]   [Personalizado] | | | [x] Colaborador  L  M  X  J  V  S  D    | |
| | *(Saved sede templates below)* | | |-----------------------------------------| |
| |                                | | | [x] Ana Ruiz    [06][06][06][06][06] . .| |
| | Días a aplicar                 | | |     (Recepción)  ^dashed preview if new  | |
| | [L][M][X][J][V][S][D]          | | | [x] Luis Vega   [+06][+06][+06][+06][+06]| |
| | Presets: [L-V] [L-S] [Todos]   | | |     (Trainer)   *(live ghost preview)*  | |
| |                                | | | [ ] Sofía Paz    .  .  .  .  . [08][08]| |
| | [>] Rango personalizado (sem.) | | |                                         | |
| | [x] Omitir conflictos          | | +-----------------------------------------+ |
| +--------------------------------+ | | Mañana (06:00-14:00) · 3 pers × 5d = 15   | |
|                                    | |                      [ Aplicar horario ]  |
|                                    | +-----------------------------------------+ |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Before:** 11–14 clicks / 1–2 modals (blind monthly totals, dead-end when no template exists).
- **After:** **4 clicks / 0 modals** (pick preset or template -> pick days -> check staff -> see live weekly ghost preview `+06-14` -> apply).

#### UX & Interaction Details
- **Zero-Template Instant Start:** Built-in 1-click preset pills (`Mañana 06–14`, `Tarde 14–22`, `Full 08–17`, `Personalizado`) populate `inicio`/`fin` immediately even when the sede has 0 saved templates.
- **Week-First Default:** `desde`/`hasta` default to the active week in the header switcher (`semana_inicio`), with an optional compact `Rango personalizado` toggle for multi-week bulk scheduling.
- **Live Ghost Preview:** Checked staff × selected days show dashed preview chips (`border-dashed border-brand-primary`) directly in the weekly grid before submitting.

#### Files Affected & Backend Impact
- **Files:** `resources/views/personal/horarios.blade.php`, `app/Http/Controllers/Web/AsistenciaController.php` (`horarios()`).
- **Backend Impact:** `Minor controller orchestration` — pass each staff member's 7-day shift map for the active week (`semana_inicio`, `jornadas_semana`) in `AsistenciaController::horarios()`. Zero schema changes.

---

### Area 2: `/pagos` — Action-First Collections Hub

#### Current Structural Bottleneck
`PagoWebController::index()` already queries `$membresiasPendientes` (top 50) and `$ventasPendientes` (top 50), yet `resources/views/pagos/index.blade.php` hides every pending balance inside `#nuevo-pago`'s `<select>` dropdown and renders only already-paid history. Issuing a refund forces staff to leave `/pagos`, open `/devoluciones`, and hunt through 60 historical payments. Furthermore, `PagoWebController::store()` returns `back()`, causing `?cobrar=membresia:ID` deep-links to re-open the modal after saving.

#### Redesigned Layout (Two-Tier Action-First Vertical Workspace)
```text
+----------------------------------------------------------------------------------+
| Cobros y pagos                                           [ + Cobro manual ]      |
+----------------------------------------------------------------------------------+
| POR COBRAR (4)                    [Todos (4)] [Membresías (3)] [Ventas (1)]      |
| [Buscar socio o venta pendiente...]                                              |
|----------------------------------------------------------------------------------|
| Aaron Risco · Plan Light (vence 15/01)              S/ 60.00      [ Cobrar ]     |
| Carla Mendoza · Venta #142 (POS)                    S/ 35.00      [ Cobrar ]     |
| Mateo Silva · Plan Trimestral (saldo)               S/ 90.00      [ Cobrar ]     |
+----------------------------------------------------------------------------------+
| HISTORIAL DE COBROS               [Método v] [Desde] [Hasta] [Buscar...]         |
|----------------------------------------------------------------------------------|
| #812 · 22/12 10:14 · Aaron Risco · Plan Light · Yape    S/ 60.00   [ Devolver ]  |
| #811 · 22/12 09:40 · Venta #140 · Efectivo              S/ 18.00   [ Devolver ]  |
| #810 · 21/12 18:05 · Ana Torres · Plan Mensual (Anulado) S/ 80.00   Devuelto     |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Collect pending balance:** `6 clicks / 2–3 screens → 2 clicks / 1 screen` (click `Cobrar` on the top queue row -> confirm method -> submit).
- **Issue refund:** `7 clicks / 2 screens (hunting 60 rows) → 2 clicks / 1 screen` (click `Devolver` on the paid row -> confirm reason/amount -> submit).

#### UX & Interaction Details
- **Zero-Hunt `Por cobrar` Queue:** Clicking `Cobrar` on any row opens `#nuevo-pago` pre-selected to that exact document, pre-filled with the full pending balance and auto-selected single open shift. Collapses to a single calm strip (`"Sin cobros pendientes"`) when empty.
- **Inline `Devolver` Modal + Discrete Audit Link:** Clicking `Devolver` on a refundable row (`@permiso('ventas.anular')`) opens `#devolver-pago` pre-bound to `pago_id` and auto-selected open shift, posting directly to `route('devoluciones.store')`. Keep a discrete **`Historial de devoluciones`** link (`route('devoluciones.index')`, gated by `@permiso('ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver')` and `@funcion('pagos')`) in the `/pagos` history toolbar (and `/caja`) so owners can review past refunds in 1 click without memorizing `/devoluciones`.
- **Fix `?cobrar=` Loop:** `PagoWebController::store()` redirects cleanly to a validated `volver` target (`socios.show`, `acceso.index`, `membresias.index`) or `route('pagos.index')` without query params.

#### Files Affected & Backend Impact
- **Files:** `resources/views/pagos/index.blade.php`, `resources/views/devoluciones/index.blade.php`, `resources/js/components/pagos.js`, `app/Http/Controllers/Web/PagoWebController.php`.
- **Backend Impact:** `Minor controller orchestration` — pass safe `volver` redirect handling in `PagoWebController::store()` and `$turnoUnicoId` to `#devolver-pago`.

---

### Area 3: `/productos` & Inventario — Unified Inventory Hub

#### Current Structural Bottleneck
`Catálogo e inventario` fragments 1 workflow across 6 routes (`productos`, `categorias`, `inventario`, `compras`, `inventario.movimientos`, `inventario.movimientos.crear`). `productos/index.blade.php` renders blind product cards with **no stock count**; creating a product requires jumping to `Registrar movimiento` to enter opening stock; `Categorías` consumes an entire page for a 1-field CRUD; and `/compras` overflows horizontally at `1440px` while stacking `Proveedores` above the daily purchase form.

#### Redesigned Layout (`Productos y stock` Table + `Categorías` Drawer + Inline Stock Actions)
```text
+----------------------------------------------------------------------------------+
| Productos y stock                        [ Categorías (6) ]  [ + Nuevo producto ]|
| [Buscar nombre o SKU...] [Categoría v] [Todos | Bajo (3) | Sin stock (1) | Ret.] |
+----------------------------------------------------------------------------------+
| PRODUCTO / SKU        | CATEGORÍA   | PRECIO    | STOCK          | ACCIONES      |
|-----------------------|-------------|-----------|----------------|---------------|
| Proteína Whey 2lb     | Suplementos | S/ 145.00 | 14 unid. [OK]  | [+Stock][Aj.] |
| PRO-WHEY-2LB          |             |           |                | [Editar]      |
| Agua Mineral 600ml    | Bebidas     | S/ 4.00   | 3 unid. [Bajo] | [+Stock][Aj.] |
| BEB-AGUA-600          |             |           |                | [Editar]      |
| Guantes Training M    | Accesorios  | S/ 45.00  | 0 unid. [Agot.]| [+Stock][Aj.] |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Create product with opening stock:** `10 clicks / 3 screens → 4 clicks / 1 modal`.
- **Restock or adjust item:** `6 clicks / 2 screens → 2 clicks / 1 screen` (click `+ Stock` or `Ajustar` inline on the row).
- **Manage categories:** `4 clicks / 2 screens → 2 clicks / 1 drawer` (`Categorías (N)` header `<dialog class="fc-drawer">`).

#### UX & Interaction Details
- **Optional Opening Stock in `Nuevo producto` (Atomic + Idempotent):** When user has `inventario.ingresar` and `@funcion('inventario')`, `#nuevo-producto` includes a compact `"Stock inicial (opcional)"` row (`Cantidad` + `Costo unitario` + auto-selected single warehouse) plus a `clave_solicitud` hidden token to prevent duplicate creation on double-click. `ProductoWebController::store()` executes product creation, POS assignment, and the `InventarioService` opening-stock entry (using a deterministic derived idempotency key) inside a single `DB::transaction()`—guaranteeing full rollback (zero orphaned `Producto` or `PuntoVentaProducto` rows) if the stock movement fails mid-way.
- **Feature Tests Required (Phase 5):** Add PHPUnit feature tests covering: (a) atomic product + opening stock creation, (b) double-click idempotency with the same `clave_solicitud`, and (c) full `DB::transaction()` rollback when opening-stock creation fails.
- **Inline `+ Stock` / `Ajustar` Modal:** Posts directly to `route('inventario.movimientos.store')` with product pre-selected and single warehouse auto-selected.
- **`/compras` Cleanup:** Stack `Proveedores` into a header `Proveedores (N)` drawer, make the daily purchase + margin table full-width, and eliminate `1440px` horizontal overflow.

#### Files Affected & Backend Impact
- **Files:** `resources/views/productos/index.blade.php`, `resources/views/inventario/compras.blade.php`, `app/Http/Controllers/Web/ProductoWebController.php`, `app/Http/Controllers/Web/CompraController.php`.
- **Backend Impact:** `Minor controller orchestration` — eager-load summed stock per product + warehouses in `ProductoWebController::index()` and optionally call `InventarioService` for opening stock inside `ProductoWebController::store()`.

---

### Area 4: `/socios` & `/membresias` — Zero-Hop Membership Sale + Collection

#### Current Structural Bottleneck & Verified Repo Baseline
> **Baseline Check (Do Not Duplicate):** Before editing Area 4 files, inspect `resources/views/planes/index.blade.php` and `resources/views/membresias/index.blade.php`. The repo **already** implements:
> - `planes/index.blade.php`: `<x-ui.tabs>` containing `Tarifas`, `Promociones` (`membresias.promociones`), and `Reglas` (`membresias.politica`).
> - `membresias/index.blade.php`: flat list (`<ul class="w-full divide-y divide-surface-high/60">`) without collapsed `<details>`, no `politica`/`promociones` cards above rows, and a visible `Cobrar saldo` button on rows with `saldo_centimos > 0`.

**Remaining Structural Bottlenecks:** Assigning or renewing a membership still forces staff to save first and jump to `/pagos` to collect money; `/membresias` still lacks a `Con saldo (N)` filter pill and displays a noisy red `Cancelar` button on every row; `subnav-socios.blade.php` still labels the tab `Planes y tarifas` instead of `Planes y reglas`; and on `/socios`, every row displays a redundant `QR` pill even though clicking the row already opens the QR drawer.

#### Redesigned Layout (Zero-Hop Sale+Pay Modal & Clean `/membresias` Queue)
```text
+----------------------------------------------------------------------------------+
| [Modal: Asignar membresía · Aaron Risco]                                    [ X ]|
| Plan: [Plan Mensual - S/ 80.00 v]   Inicio: [22/12/2026]   Promoción: [Ninguna v]|
|----------------------------------------------------------------------------------|
| [ (o) Cobrar ahora en caja · Turno #192 (Recepción) ]   <-- fc-switch (on if open|
|   Método: (o) Efectivo  ( ) Yape  ( ) Plin  ( ) Tarjeta  ( ) Transferencia       |
|   Abono (S/): [ 80.00 ]   Saldo restante: S/ 0.00                                |
|----------------------------------------------------------------------------------|
|                                        [ Cancelar ]  [ Guardar y cobrar S/ 80 ]  |
+----------------------------------------------------------------------------------+

/membresias row layout:
| [AR] Aaron Risco · Plan Light · 16/12 -> 15/01   S/ 60.00 [Vigente] [Cobrar saldo] [v]
```

#### Before vs. After
- **Sell membership + collect payment:** `9–11 clicks / 2–3 screens → 4 clicks / 1 modal`.
- **Find & collect unpaid membership:** `5 clicks / 2 screens → 2 clicks / 1 screen` (`Con saldo (N)` pill -> `Cobrar saldo`).

#### UX & Interaction Details (Remaining Delta)
- **Atomic Sale + Payment + Idempotency:** In `MembresiaWebController::store()` and `RegistrarMembresiaRequest`, when `cobrar_ahora=1` (available when `$turnosAbiertos->isNotEmpty()` and `@permiso('membresias.cobrar')`), protect the request with `clave_solicitud` (preserving membership `clave_solicitud` and deriving a deterministic payment key such as `clave_solicitud . ':pago'`) to block double-charging on double-clicks/retries. Execute `MembresiaService::registrar()` and `PagoService` inside a single `DB::transaction()` so any payment failure (closed shift, invalid amount, permission error) rolls back the entire transaction—leaving zero orphaned memberships.
- **Feature Tests Required (Phase 4):** Add PHPUnit feature tests covering: (a) atomic membership + payment creation, (b) double-click idempotency with the same `clave_solicitud` (no duplicate membership or payment), and (c) full `DB::transaction()` rollback when payment fails mid-way.
- **`/membresias` & `/planes` Delta:** Add `Con saldo (N)` filter pill in `MembresiaWebController::index()` + `membresias/index.blade.php`; demote the noisy red `Cancelar` button on every row into a compact secondary/overflow control; and rename the `Planes y tarifas` tab in `partials/subnav-socios.blade.php` to `Planes y reglas` (keeping `planes/index.blade.php`'s existing `Tarifas / Promociones / Reglas` tabs intact).
- **`/socios` Row Cleanup:** Remove redundant `QR` pill from table rows (row click opens the QR drawer); keep right side strictly aligned to `[Estado badge]` + `[Saldo badge if >0]` + `[1 contextual CTA]`.

#### Files Affected & Backend Impact
- **Files:** `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/membresias/index.blade.php`, `resources/views/planes/index.blade.php` *(inspect first)*, `resources/views/partials/subnav-socios.blade.php`, `app/Http/Requests/RegistrarMembresiaRequest.php`, `app/Http/Controllers/Web/MembresiaWebController.php`.
- **Backend Impact:** `Minor controller orchestration` — accept optional `cobrar_ahora`, `turno_caja_id`, `medio_pago`, `monto_abono` and `clave_solicitud` in `MembresiaWebController::store()` inside a single `DB::transaction()`, plus `con_saldo` filter/count in `MembresiaWebController::index()`.

---

### Area 5: `/acceso` — Zero Dead-End Front Desk

#### Current Structural Bottleneck
When a member scan returns `RECHAZADO`, `acceso/index.blade.php` explains the reason in text but gives reception zero recovery buttons. Checking a member out requires re-typing their code and toggling `Salida`, and manual check-in lacks name typeahead.

#### Redesigned Layout (Actionable Rejection Banner + 1-Click Exit List)
```text
+----------------------------------------------------------------------------------+
| Control de acceso · Recepción QR                                                 |
| [ Buscar por nombre, DNI o escanear QR...              ]  (o) Entrada  ( ) Salida|
+----------------------------------------------------------------------------------+
| [!] RECHAZADO · Aaron Risco · Saldo pendiente de S/ 60.00                        |
|     [ Cobrar saldo (S/ 60.00) ]   [ Ver ficha ]                                  |
+----------------------------------------------------------------------------------+
| EN EL GIMNASIO AHORA (14)                                                        |
|----------------------------------------------------------------------------------|
| Carla Mendoza · Plan Full · Entró 09:12                              [ Salida ]  |
| Luis Torres   · Plan Mensual · Entró 09:35                           [ Salida ]  |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Resolve rejected member (debt / expired):** `6–8 clicks / 3 screens → 1–2 clicks` (direct deep-link to pre-filled payment or renewal).
- **Check out active member:** `4 clicks + typing code → 1 click` (`Salida` button on row).

#### UX & Interaction Details
- Enrich `ultimo_acceso` flash payload in `AccesoWebController::registrar()` with `socio_id`, `membresia_id`, `saldo_centimos`, and `motivo_codigo`.
- Render contextual CTAs inside the `RECHAZADO` banner: `Cobrar saldo (S/ XX.XX)` (`/pagos?cobrar=membresia:ID&volver=acceso`), `Renovar plan` (`/socios/{id}?abrir=asignar-membresia`), and `Ver ficha` (`/socios/{id}`).
- Add inline `Salida` button on each active check-in row (submitting `tipo=salida` + `codigo` to `acceso.registrar`) and lightweight typeahead (`GET /buscar/socios`, `route('buscar.socios')`, `BusquedaWebController::socios`, `throttle:120,1`) on the manual input without slowing barcode/QR Enter-submit. Verify `BusquedaWebController::socios()` authorizes `accesos.registrar` so receptionists with access-only permissions do not hit `403`.

#### Files Affected & Backend Impact
- **Files:** `resources/views/acceso/index.blade.php`, `app/Http/Controllers/Web/AccesoWebController.php`.
- **Backend Impact:** `Minor controller orchestration` — enrich `ultimo_acceso` session array in `AccesoWebController::registrar()`.

---

### Area 6: `/asistencia` — Single-State Terminal & Smart Clock-In/Out

#### Current Structural Bottleneck
`personal/asistencia.blade.php` renders 3 duplicate "terminal not authorized" indicators at once while hiding `Administrar terminal` inside collapsed `<details>`. It also presents `Marcar entrada` and `Marcar salida` with equal visual weight regardless of whether the employee is already clocked in.

#### Redesigned Layout (One Clear Terminal State + Single Context-Aware CTA)
```text
+----------------------------------------------------------------------------------+
| Asistencia del equipo                                                            |
+----------------------------------------------------------------------------------+
| [!] Esta terminal no está autorizada para marcar asistencia.                     |
|     [ Autorizar esta terminal ]   *(managers only; 1-line hint for staff)*       |
+----------------------------------------------------------------------------------+
| MI JORNADA HOY                                                                   |
| Estado: En turno desde 08:02                     [ Marcar salida ]  (primary)    |
+----------------------------------------------------------------------------------+
| REGISTROS DE HOY                   [Todos (12)] [En turno (5)] [Sin salida (2)]  |
|----------------------------------------------------------------------------------|
| Ana Ruiz · Recepción     08:02 -> --:--          [ Registrar salida ]            |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Authorize new front-desk PC:** `4 clicks (hunting hidden <details>) → 1 click`.
- **Daily employee clock-in/out:** `2 clicks + visual scan → 1 unmistakable click`.

#### UX & Interaction Details
- Replace the 3 duplicate terminal notices + `<details>` with a single state banner (`Autorizar esta terminal` for `@permiso('personal.gestionar')`, or 1 calm status pill `Terminal autorizada · Sede` with small `Gestionar` trigger).
- Pass `$miAsistenciaAbierta` and `$sinSalidaCount` from `AsistenciaController::index()` so only the logical next action (`Marcar entrada` vs `Marcar salida`) is emphasized.

#### Files Affected & Backend Impact
- **Files:** `resources/views/personal/asistencia.blade.php`, `app/Http/Controllers/Web/AsistenciaController.php`.
- **Backend Impact:** `Minor controller orchestration` — pass `$miAsistenciaAbierta` and `$sinSalidaCount` in `AsistenciaController::index()`.

---

### Area 7: `/pos` — Zero-Hop Shift Open & Continuous Checkout

#### Current Structural Bottleneck
Opening `/pos` without an open cash shift shows a dead-end `"Ir a abrir caja"` link (forcing a trip to `/caja` and manually navigating back to `/pos`). Additionally, `pos.js` does not clear `q` after a SKU barcode scan, and `PosWebController::vender()` redirects away to `/ventas/{id}` instead of staying ready for the next customer.

#### Redesigned Layout (Inline Shift Opener + Continuous Cashier Loop)
```text
State A — No open shift:
+----------------------------------------------------------------------------------+
| Punto de venta                                                                   |
| +------------------------------------------------------------------------------+ |
| | Abre un turno para empezar a vender                                          | |
| | Punto de venta: [Caja Principal v] *(hidden if 1)*  Fondo inicial: [ 0.00 ]  | |
| |                                              [ Abrir turno y empezar ]       | |
| +------------------------------------------------------------------------------+ |
+----------------------------------------------------------------------------------+

State B — Active shift (continuous checkout):
+----------------------------------------------------------------------------------+
| [OK] Venta #145 · S/ 24.00 · [ Imprimir ticket ] [ Ver venta ]            [ x ]  |
+----------------------------------------------------------------------------------+
| [Buscar producto o escanear SKU...]        | CARRITO (2) · Turno #192            |
| [Proteína 2lb] [Agua 600ml] [Barra...]     | Agua 600ml    [- 2 +]     S/ 8.00   |
|                                            | Barra Prot.   [- 1 +]     S/ 16.00  |
|                                            |-------------------------------------|
|                                            | Efectivo: [Exacto][S/20][S/50]      |
|                                            | Vuelto: S/ 26.00   [ Cobrar S/ 24 ] |
+----------------------------------------------------------------------------------+
```

#### Before vs. After
- **Open morning shift & start selling:** `6 clicks / 3 screens → 2 clicks / 1 screen`.
- **Back-to-back retail sales:** `5 clicks + page-back → 2 clicks / 0 page leaves`.

#### UX & Interaction Details
- `TurnoCajaWebController::abrir()` honors a validated `volver=pos` parameter to redirect straight back to `route('pos.index')`.
- `pos.js` clears & refocuses `q` immediately after `buscarCodigo()` adds a SKU item, and adds quick cash tender chips (`Exacto`, `S/ 10`, `S/ 20`, `S/ 50`, `S/ 100`) with live `Vuelto` math.
- `PosWebController::vender()` redirects to `route('pos.index')` with an `ultima_venta` flash banner (`[Imprimir ticket]`, `[Ver venta]`).

#### Files Affected & Backend Impact
- **Files:** `resources/views/pos/index.blade.php`, `resources/js/components/pos.js`, `app/Http/Controllers/Web/PosWebController.php`, `app/Http/Controllers/Web/TurnoCajaWebController.php`.
- **Backend Impact:** `Minor controller orchestration` — safe `volver` redirect in `TurnoCajaWebController::abrir()` and `ultima_venta` flash redirect in `PosWebController::vender()`.

---

## 3. Master Workflow Impact Matrix (Owner · Admin · Receptionist)

| Daily Job-to-be-Done | Primary Role | Before | After | Key Mechanism |
| :--- | :--- | :--- | :--- | :--- |
| Open shift & start POS sale | Receptionist | 6 clicks / 3 screens | **2 clicks / 1 screen** | Inline `"Abrir turno"` + `volver=pos` |
| Back-to-back POS retail checkout | Receptionist | 5 clicks + page-back | **2 clicks / 0 leaves** | SKU auto-clear + stay-in-POS strip |
| Resolve rejected QR entry (debt/expired) | Receptionist | 6–8 clicks / 3 screens | **1–2 clicks** | Actionable CTAs inside `RECHAZADO` banner |
| Check out active member at front desk | Receptionist | 4 clicks + typing | **1 click** | Inline `Salida` on active entry row |
| Clock in / clock out daily | Staff / Rec. | 2 clicks + scan | **1 click** | Single context-aware primary CTA |
| Authorize new front-desk PC | Owner / Admin | 4 clicks (hidden `<details>`) | **1 click** | Direct `Autorizar esta terminal` CTA |
| Collect pending membership/sale debt | Receptionist | 6 clicks / 2–3 screens | **2 clicks / 1 screen** | Top `Por cobrar` queue on `/pagos` |
| Issue payment refund | Admin / Rec. | 7 clicks / 2 screens | **2 clicks / 1 screen** | Inline `Devolver` on `/pagos` row |
| Sell/renew membership + collect payment | Receptionist | 9–11 clicks / 2–3 screens | **4 clicks / 1 modal** | Atomic `Cobrar ahora` switch in modal |
| Create product with opening stock | Admin | 10 clicks / 3 screens | **4 clicks / 1 modal** | Inline `Stock inicial` in `Nuevo producto` |
| Restock / adjust existing product | Admin | 6 clicks / 2 screens | **2 clicks / 1 screen** | Inline `+ Stock` / `Ajustar` on table row |
| Assign weekly staff shifts | Owner / Admin | 11–14 clicks (blind) | **4 clicks (visual)** | Instant presets + weekly ghost-preview grid |

---

## 4. Phased Implementation Roadmap (Zero-Regression Waves)

Implement and verify **one phase at a time** to keep diffs focused and regressions at zero:

1. **Phase 1 — Global Shell, Navigation IA & Defensive Fixes**
   - *Scope:* `config/navegacion.php`, `partials/subnav-*.blade.php` (including new `subnav-configuracion.blade.php`, rebuilt `subnav-equipo.blade.php`, and discrete `Historial de devoluciones` link in `/pagos`/`/caja`), `layouts/app.blade.php` (deduplicate `aviso_vencimiento_proximo`), `components/ui/flash.blade.php` (`isset($errors)`), `errors/plan-requerido.blade.php`.
   - *Verify:* `php artisan test`, sidebar/subnav rendering across Owner, Admin, and Receptionist roles, `local` vs `nube` modes, and 404 handling on `/reportes`.

2. **Phase 2 — Zero Dead-Ends (`/pos`, `/acceso`, `/asistencia`)**
   - *Scope:* Inline POS shift open + SKU auto-clear + stay-in-POS strip; actionable `/acceso` rejection banner + 1-click `Salida` + typeahead via `GET /buscar/socios` (`route('buscar.socios')`, verifying `accesos.registrar` authorization in `BusquedaWebController::socios()`); single-state `/asistencia` terminal banner + smart clock-in/out.
   - *Verify:* `php artisan test`, `npm.cmd run build`, live `/browser` walkthrough (`1440px`, `768px`, `390px`, Light & Dark) with zero console errors.

3. **Phase 3 — Action-First Collections Hub (`/pagos` & Inline Refunds)**
   - *Scope:* `Por cobrar` top queue, inline `Devolver` modal on paid rows, discrete `Historial de devoluciones` link (`route('devoluciones.index')`) in the `/pagos` history toolbar, and fix `?cobrar=` `back()` redirect loop in `PagoWebController::store()`.
   - *Verify:* Full membership debt collection, POS debt collection, split payment, and refund flow + PHPUnit & JS tests.

4. **Phase 4 — Zero-Hop Membership Sale + Collection (`/socios`, `/membresias`, `/planes`)**
   - *Scope:* First inspect `planes/index.blade.php` and `membresias/index.blade.php` to avoid duplicating existing tabs/flat-list/`Cobrar saldo` work. Implement atomic `Cobrar ahora` switch inside membership modals + `RegistrarMembresiaRequest` + `MembresiaWebController::store()` (with `clave_solicitud` + derived payment idempotency key + full `DB::transaction()` rollback), `Con saldo (N)` filter pill, demoted `Cancelar` row control on `/membresias`, `Planes y reglas` tab label in `subnav-socios.blade.php`, and `/socios` row `QR` pill removal.
   - *Verify:* PHPUnit feature tests (atomic sale+payment, `clave_solicitud` double-click idempotency, full rollback on payment failure) + end-to-end member registration -> membership assignment + immediate payment -> instant QR check-in in `/acceso`.

5. **Phase 5 — Unified Inventory Hub (`/productos`, `Categorías` Drawer, `/compras`)**
   - *Scope:* `Productos y stock` table replacing blind cards, `Categorías` header drawer, optional opening stock in `Nuevo producto` (with `clave_solicitud` + derived movement idempotency key + full `DB::transaction()` rollback in `ProductoWebController::store()`), inline `+ Stock` / `Ajustar`, `/compras` `1440px` overflow & `Proveedores` drawer cleanup.
   - *Verify:* PHPUnit feature tests (atomic product+opening stock, `clave_solicitud` double-click idempotency, full rollback on stock failure) + inline restock, category creation, and purchase logging at `1440px` & `390px`.

6. **Phase 6 — Visual Schedule Workspace (`/horarios`)**
   - *Scope:* Weekly grid (`L–D`), instant shift presets (`Mañana`, `Tarde`, `Full`), live dashed ghost preview chips, sticky apply bar, and week switcher in `AsistenciaController::horarios()`.
   - *Verify:* Zero-template sede assignment, multi-staff bulk assignment, conflict skip toggle, and responsive rendering.
