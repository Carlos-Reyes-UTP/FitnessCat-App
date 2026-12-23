# FitnessCat — End-to-End Operational Workflow Optimization Plan

**Audit Scope:** Full-stack operational workflow audit of `Backend-FitnessCat-Laravel` (controllers, routes, Blade views, Alpine.js modules, and live walkthrough at `http://localhost:8000`), benchmarked against live SaaS gym/retail/scheduling workflows (**PushPress Core/Staff App**, **Square Retail POS/Scheduling/Timecards**).

**Constraints & Invariants:**
- Preserve FitnessCat's minimalist design system (`theme.css`, `controls.css`, `<x-ui.*>`, `DM Sans`, `tabular-nums`, neutral layered surfaces, zero gradients/neon).
- Respect existing RBAC gates (`@permiso`, `autorizarPermiso`), commercial plan gates (`@funcion`), idempotency (`clave_solicitud` / `Idempotencia`), and audit trail (`BitacoraService`).
- **Zero source code modifications** in this deliverable — documentation only, ready for implementation review.

---

## Reference Benchmarks (Verified Live Patterns)

| Reference Source | Verified Live URL | Operational Workflow Pattern Applied to FitnessCat |
|---|---|---|
| **PushPress Check-Ins & Alert Recovery** | `https://help.pushpress.com/en/articles/14790640-core-check-ins-page-how-to-manage-daily-attendance` | Persistent scanner readiness + inline check-in override/recovery without leaving the desk |
| **PushPress Alert Status Resolution** | `https://help.pushpress.com/en/articles/15291757-core-what-does-the-alert-status-mean-in-pushpress-and-how-can-it-be-resolved` | Direct **Collect / Resolve** action from blocked check-in alerts |
| **PushPress Chained Onboarding** | `https://help.pushpress.com/en/articles/6520445-core-new-member-sign-up-and-reserve-a-spot-in-class` | Single-session Member + Plan + Payment flow eliminating multi-screen hops |
| **Square Retail POS** | `https://squareup.com/us/en/point-of-sale/retail` | Split-pane continuous barcode checkout, inline stocktake/restock, and fast post-sale turnaround |
| **Square Team Scheduling** | `https://squareup.com/help/us/en/article/7155-scheduling-with-team-management` | Quick-start shift presets, availability/conflict guardrails, and clear publish impact summary |
| **Square Employee Timecards** | `https://squareup.com/help/us/en/article/8392-edit-employee-timecards` | Exception-first triage for missing clock-outs (`Sin salida`) with 1-click resolution |

---

## Area 1 — Front Desk & Access Control (`/acceso`, `/accesos`, Reception `/dashboard`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Recovering a rejected check-in (unpaid balance or expired plan)**
   - **AS-IS (`7–8 clicks / 3–4 screens`):** `/acceso` shows red `RECHAZADO` banner with zero links → click `Socios` in sidebar → search member → open `/socios/{id}` → click `Cobrar saldo` or `Renovar` → complete payment on `/pagos` → manually navigate back to `/acceso` → re-scan.
   - **TO-BE (`2–3 clicks / 1–2 screens`):** `RECHAZADO` banner on `/acceso` renders contextual inline CTAs (`Cobrar saldo (S/ XX.XX)`, `Renovar plan`, `Ver ficha`) with `?volver=acceso` return flow.

2. **Manual check-out (`Salida`) of a member currently inside**
   - **AS-IS (`4–5 clicks / 1–2 screens`):** Toggle `Salida` radio on `/acceso` → re-type member number/name → submit (from Reception `/dashboard`, requires navigating to `/acceso` first because `#checkin-qr` has no `Salida` option).
   - **TO-BE (`1 click / same screen`):** Inline `Marcar salida` button on active `Últimos ingresos de hoy` / `Aforo de hoy` rows (`resultado === 'permitido' && salida_en === null`), plus `Entrada`/`Salida` toggle inside `#checkin-qr`.

3. **Peak-hour sequential camera QR check-ins & name disambiguation**
   - **AS-IS (`2+ clicks + reload per member`):** Camera stops after every scan; no typeahead dropdown to disambiguate duplicate names (e.g., `Aaron Risco` vs `Aaron daza`).
   - **TO-BE (`0 clicks per scan / 2 keystrokes for typeahead`):** Optional `Escaneo continuo` mode keeping the camera active with a 2.5s cooldown + debounced typeahead on `#busqueda_acceso` and `#checkin-qr` without breaking USB scanner `Enter` submit.

### Prioritized Workflow Improvements

- **#1 — Contextual Rejection Recovery Actions on `/acceso`** *(PushPress Alert Recovery)*
  - **Task & friction removed:** Eliminates manual member re-search across 3 screens when a member is blocked at the turnstile for unpaid balance or expired plan.
  - **Exact UX/Flow change:** Include `socio_id`, `membresia_id`, `saldo_centimos`, and `motivo_codigo` in `session('ultimo_acceso')` inside `AccesoWebController::registrar()` and `DashboardWebController::checkinRapido()`. Render targeted inline buttons directly inside the `RECHAZADO` card: `Cobrar saldo (S/ XX.XX)` (deep-linking to `/pagos?cobrar=membresia:{id}&volver=acceso` when `@permiso('membresias.cobrar')`), `Renovar plan` (`/socios/{id}?accion=renovar`), and `Ver ficha`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/AccesoWebController.php`, `app/Http/Controllers/Web/DashboardWebController.php`, `resources/views/acceso/index.blade.php`

- **#2 — 1-Click Check-Out (`Marcar salida`) on Live Occupancy & Recent Entries**
  - **Task & friction removed:** Eliminates re-typing a member's name or code to log their exit.
  - **Exact UX/Flow change:** On `Últimos ingresos de hoy` rows where `resultado === 'permitido' && $a->salida_en === null`, render an inline `Marcar salida` mini-form (`POST /acceso/registrar` with `tipo=salida`, `busqueda=$a->socio->numero_socio`, `clave_solicitud`) and add a `"Solo presentes"` filter toggle on the `Aforo de hoy` card.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/acceso/index.blade.php`

- **#3 — Live Member Typeahead on `/acceso` & `#checkin-qr` + `Salida` in Dashboard Modal**
  - **Task & friction removed:** Eliminates failed lookups on partial/ambiguous names and stops forcing Reception staff off `/dashboard` to record a check-out.
  - **Exact UX/Flow change:** Attach lightweight debounced typeahead (calling existing `GET /buscar/socios`) to `#busqueda_acceso` and `#checkin-qr` showing `Nombre · N° socio` suggestions while preserving instant raw `Enter` submission for USB QR scanners. Add the `Entrada` / `Salida` `.fc-choice-pill` toggle to `#checkin-qr` and pass `tipo` in `DashboardWebController::checkinRapido()`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `resources/views/acceso/index.blade.php`, `resources/views/dashboard.blade.php`, `app/Http/Controllers/Web/DashboardWebController.php`

- **#4 — Continuous Camera Scan Mode + Clear Hardware Fallback on `/acceso`**
  - **Task & friction removed:** Prevents camera teardown after every single scan during peak hours and replaces post-click `BarcodeDetector` error surprises with clear upfront guidance.
  - **Exact UX/Flow change:** Add an `Escaneo continuo` toggle on `/acceso` that keeps the camera stream open between scans (2.5s duplicate cooldown) and show a quiet 1-line inline fallback hint (`"Usa lector USB o busca por nombre/DNI"`) when `'BarcodeDetector' in window` is false instead of failing only on click.
  - **Backend impact:** `UI/Alpine only` (or `Minor controller orchestration` for JSON response in continuous mode)
  - **Affected files:** `resources/views/acceso/index.blade.php`, `app/Http/Controllers/Web/AccesoWebController.php`

---

## Area 2 — Members & Memberships (`/socios`, `/socios/{id}`, `/membresias`, `/planes`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Walk-in new member onboarding + first membership + immediate payment**
   - **AS-IS (`12–15 clicks / 3 screens / 3 reloads`):** `/socios` `#nuevo-socio` creates member only → redirects to `/socios/{id}` → click `Renovar membresía` creates unpaid membership only → click `Cobrar saldo` → redirects to `/pagos?cobrar=membresia:ID` → click `Cobrar S/ 60.00`.
   - **TO-BE (`5–6 clicks / 1 unified flow`):** Optional expandable `"Asignar membresía y cobrar ahora"` inside `#nuevo-socio`, plus optional `"Cobrar ahora"` section inside `#nueva-membresia` / `#renovar-ficha` when an open cash shift exists.

2. **Issuing a 3-day free trial pass (`Pase de prueba`)**
   - **AS-IS (`6–7 clicks / 2 screens`):** Must leave `/socios` or `/socios/{id}` → navigate to `/membresias` → open `Vender / Renovar / Pase` → check `Pase gratuito · 3 días y 3 entradas` → re-search member → still required to pick a paid plan.
   - **TO-BE (`3 clicks / 1 modal from anywhere`):** Expose `Pase de prueba` inside `#renovar-socio` / `#renovar-ficha` too, and auto-select the default eligible plan when `es_prueba` is toggled.

3. **Finding unpaid balances & pausing/switching a plan**
   - **AS-IS (`4–6 clicks + manual row scanning`):** `/membresias` has no `"Con saldo"` filter pill; `/socios/{id}` lacks `Pausar`, `Cambiar plan al renovar`, and `Cancelar`.
   - **TO-BE (`1–2 clicks`):** Dedicated `Con saldo` count-badged filter pill on `/membresias` + full lifecycle actions directly on `/socios/{id}`.

### Prioritized Workflow Improvements

- **#5 — One-Step "Vender y Cobrar" Inside Membership Modals** *(PushPress Chained Onboarding)*
  - **Task & friction removed:** Eliminates the mandatory second screen hop to `/pagos` on ~85% of membership sales where the member pays at the desk immediately.
  - **Exact UX/Flow change:** Inside `#nueva-membresia`, `#renovar-ficha`, and `#renovar-socio`, when `$turnosAbiertos->isNotEmpty()` and the user has `membresias.cobrar` + `@funcion('pagos')`, add a clean `<input type="checkbox" switch>` (`"Cobrar ahora"`) that reveals `Pago total` / `Abono parcial` + `partials/medios-pago.blade.php` and executes `MembresiaService::registrar()` + `PagoService::cobrar()` in one atomic transaction.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/MembresiaWebController.php`, `app/Http/Requests/RegistrarMembresiaRequest.php`, `resources/views/membresias/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/socios/index.blade.php`

- **#6 — Optional "Asignar plan inicial" Disclosure Inside `#nuevo-socio`**
  - **Task & friction removed:** Combines member registration + plan assignment into a single form submission for walk-in sign-ups while keeping quick lead capture (2 required fields) lightweight.
  - **Exact UX/Flow change:** Add a collapsed-by-default `<details class="fc-disclosure">` (`"Asignar membresía o pase de prueba ahora"`) at the bottom of `#nuevo-socio` in `socios/index.blade.php` (Plan, Periodos, optional `Cobrar ahora` switch).
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/SocioWebController.php`, `resources/views/socios/index.blade.php`

- **#7 — Dedicated `"Con saldo"` Filter Pill on `/membresias` & `/socios`**
  - **Task & friction removed:** Eliminates hunting row-by-row or opening `#nuevo-pago` just to see which members owe money.
  - **Exact UX/Flow change:** Add `'con_saldo' => 'Con saldo'` (with inline tabular count badge) to the status filter pills in `MembresiaWebController::index()` and `membresias/index.blade.php` using `Membresia::conSaldo(true)`, and add `vigencia=con_saldo` to `/socios` filter dropdown.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/MembresiaWebController.php`, `app/Http/Controllers/Web/SocioWebController.php`, `resources/views/membresias/index.blade.php`, `resources/views/socios/index.blade.php`

- **#8 — Full Membership Lifecycle Controls & Live Price Breakdown on `/socios/{id}`**
  - **Task & friction removed:** Stops forcing staff to leave a member's 360° profile (`/socios/{id}`) just to pause, switch plans, apply a promotion, or issue a trial pass; replaces dense policy paragraphs in `#nueva-membresia` with an instant price summary.
  - **Exact UX/Flow change:** Pass `$promociones` and `$politica` to `SocioWebController::show()`, add `Pausar`, `Cambiar plan`, and `Cancelar` disclosures to `Historial de membresías` rows on `socios/show.blade.php`, expose `Pase gratuito` in `#renovar-ficha` / `#renovar-socio`, and show a 3-line computed total (`Plan - Descuento + Matrícula = Total`) in `#nueva-membresia`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/SocioWebController.php`, `resources/views/socios/show.blade.php`, `resources/views/socios/index.blade.php`, `resources/views/membresias/index.blade.php`

- **#9 — 1-Click Retention & Balance WhatsApp Follow-Up**
  - **Task & friction removed:** Eliminates copying phone numbers and typing manual renewal or debt reminders.
  - **Exact UX/Flow change:** On `/membresias?estado=por_vencer`, `/membresias?estado=con_saldo`, and `/socios/{id}`, add a 1-click `Recordar por WhatsApp` action (reusing the phone normalization helper) opening `wa.me` with a prefilled polite message (`Hola {nombre}, tu {plan} vence el {fecha}...` or `saldo pendiente de S/ {monto}`).
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/membresias/index.blade.php`, `resources/views/socios/show.blade.php`

---

## Area 3 — Cash Register & Payments (`/caja`, `/pagos`, `/devoluciones`, `/auditoria`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Collecting a pending balance via deep-link (`Cobrar saldo` → `/pagos?cobrar=membresia:ID`)**
   - **AS-IS (`2 clicks, BUT BUGGY LOOP`):** `PagoWebController::store()` calls `back()`, which returns to `/pagos?cobrar=membresia:ID` and **auto-reopens `#nuevo-pago`** on the next unrelated pending document!
   - **TO-BE (`2 clicks, clean exit`):** Redirect to `route('pagos.index')` (stripping `?cobrar=`) or validated `?volver=` URL (`/socios/{id}` or `/acceso`) with a clean success toast.

2. **Issuing a refund for a payment or voided sale**
   - **AS-IS (`6–7 clicks / 2–3 screens`):** Spot payment on `/pagos` or `/ventas/{id}` → go to `/devoluciones` → `Registrar devolución` → manually pick `Turno de caja` (not auto-selected!) → find `Pago #ID` in a 60-item `<select>` → enter amount & reason → submit.
   - **TO-BE (`3 clicks / 1 modal`):** Direct `Devolver` link on refundable rows in `/pagos` and `/ventas/{id}` → opens `/devoluciones?pago_id={id}` with single open shift auto-selected, payment pre-selected, and Full vs. Partial toggle.

3. **Blind cash count & shift closing (`/caja`)**
   - **AS-IS (`4 clicks + mental math + inverted fields`):** `Observación del cierre` sits ABOVE required `Conteo real en caja`; no denomination helper; discrepancy validation error reloads and closes the modal.
   - **TO-BE (`2–3 clicks + zero mental math`):** `Conteo real en caja` autofocused first, optional collapsible PEN denomination counter (`S/ 200..0.10`), `Observación` below, and auto-reopen modal on validation error.

### Prioritized Workflow Improvements

- **#10 — Fix Post-Payment `?cobrar=` Modal Loop & Support `?volver=` Return**
  - **Task & friction removed:** Eliminates the jarring post-submit loop where `#nuevo-pago` immediately re-opens after collecting a deep-linked balance.
  - **Exact UX/Flow change:** In `PagoWebController::store()`, instead of `back()`, redirect to a validated local `volver` target (e.g., `/socios/{id}` or `/acceso` when launched from those pages) or `redirect()->route('pagos.index')` so `?cobrar=` is cleared.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/PagoWebController.php`, `resources/views/pagos/index.blade.php`

- **#11 — 1-Click `Devolver` Shortcuts & Modernized `#nueva-devolucion` Modal** *(Square/Wodify Refund)*
  - **Task & friction removed:** Eliminates manual shift selection and 60-item dropdown hunting when refunding a payment or voided sale.
  - **Exact UX/Flow change:** Add a `Devolver` pill on refundable `/pagos` rows (`$p->saldoCentimos() > 0`) and on `/ventas/{id}` linking to `/devoluciones?pago_id={id}`. In `devoluciones/index.blade.php`: auto-hide single open shift (matching `#nuevo-pago`), auto-open `#nueva-devolucion` when `pago_id` is in query, display refundable balance + `Devolución total` vs `Parcial` toggle, and offer quick `Motivo` chips (`Error de cobro`, `Producto defectuoso`, `Cancelación`).
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/PagoWebController.php`, `resources/views/devoluciones/index.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/ventas/show.blade.php`

- **#12 — Reorder Blind Cash Close Modal + Optional PEN Denomination Counter**
  - **Task & friction removed:** Fixes inverted field order, removes mental coin/bill math at shift end, and prevents losing context on discrepancy validation errors.
  - **Exact UX/Flow change:** Move `Conteo real en caja` (`autofocus`, `tabular-nums`) ABOVE `Observación del cierre`; add an optional `<details class="fc-disclosure">` `"Contar billetes y monedas"` (`200, 100, 50, 20, 10, 5, 2, 1, 0.50, 0.20, 0.10`) that sums directly into `conteo` while keeping expected cash strictly hidden (blind count intact). Auto-reopen `#cerrar-turno-{id}` on validation errors.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/caja/index.blade.php`

- **#13 — Inline Search Filter for `#nuevo-pago` Pending Selector (> 10 Items)**
  - **Task & friction removed:** Prevents slow scrolling through 50+ pending memberships at month-end.
  - **Exact UX/Flow change:** Keep the instant `<select>` when ≤ 10 pending documents, and render a quick filter input above it (filtering visible `<option>`s by member name or `#ID`) when > 10 pending items exist.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/pagos/index.blade.php`

- **#14 — Human-Readable Filters on Cash Audit Log (`/auditoria`)**
  - **Task & friction removed:** Eliminates forcing managers to look up raw database IDs (`Sede #`, `Turno #`, `Personal #`) to filter the audit log.
  - **Exact UX/Flow change:** Replace numeric ID inputs in `caja/auditoria.blade.php` with `<select>` dropdowns for `Sede`, `Personal`, and `Tipo de evento`, keeping `Turno #` optional.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/OperacionesCajaController.php`, `resources/views/caja/auditoria.blade.php`

---

## Area 4 — Point of Sale / Retail (`/pos`, `/ventas`, `/ventas/{id}`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Multi-item USB SKU scan + cash checkout + next customer**
   - **AS-IS (`Broken 2nd scan + 3 extra clicks after sale`):** `pos.js` does not clear `q` after `buscarCodigo()`, breaking consecutive barcode scans; no cash change (`Vuelto`) calculation; submitting redirects AWAY from `/pos` to `/ventas/{id}` requiring 2+ clicks to return to `/pos`.
   - **TO-BE (`Scan → Scan → Cobrar → Next Sale`):** Auto-clear & refocus SKU input after every scan, inline `Recibido` / `Vuelto` helper for `Efectivo`, and stay on `/pos` with a 1-click `Imprimir ticket` banner ready for the next customer.

2. **Bulk quantity adjustment in cart (e.g., 12 water bottles)**
   - **AS-IS (`12 clicks`):** Must click `+` 12 times.
   - **TO-BE (`2 keystrokes`):** Direct numeric input on the cart quantity badge capped at `item.stock`.

### Prioritized Workflow Improvements

- **#15 — Fix SKU Auto-Clear & Continuous Barcode Focus in `pos.js`** *(Square Retail POS)*
  - **Task & friction removed:** Fixes consecutive USB barcode scanning and eliminates mouse clicks between scans.
  - **Exact UX/Flow change:** In `pos.js` `buscar(1, sku)`, after `this.agregar(data.data[0])`, immediately clear `this.q = ''`, announce `Agregado: {nombre}` in `role="status"`, and keep focus on the SKU search input (`autofocus` + `/` or `F2` keyboard shortcut).
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/js/components/pos.js`, `resources/views/pos/index.blade.php`

- **#16 — Stay-in-POS Post-Sale Turnaround + `Ir al POS` on `/ventas/{id}`**
  - **Task & friction removed:** Eliminates losing the POS workspace after every sale and fixes the dead-end on `/ventas/{id}`.
  - **Exact UX/Flow change:** In `PosWebController::vender()`, redirect to `route('pos.index')` with `session('ultima_venta')` (`id`, `numero_ticket`, `total_centimos`), rendering a dismissible top confirmation strip on `/pos` with **`Imprimir ticket`** (`target="_blank"`) and **`Ver detalle`** (`ventas.show`), so the cashier is immediately ready for the next customer. Also add a primary **`Ir al POS`** button on `/ventas/{id}`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/PosWebController.php`, `resources/views/pos/index.blade.php`, `resources/views/ventas/show.blade.php`

- **#17 — Cash Change (`Vuelto`) Quick-Tender Helper on `/pos`**
  - **Task & friction removed:** Eliminates mental subtraction when customers pay cash with `S/ 20`, `S/ 50`, or `S/ 100` bills.
  - **Exact UX/Flow change:** When `metodoUnico === 'Efectivo'` and `total > 0`, show a compact optional row (`Recibido:` input + smart quick chips `Exacto`, `S/ 20`, `S/ 50`, `S/ 100`) calculating live `Vuelto: S/ XX.XX` (`tabular-nums`, client-side only).
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/pos/index.blade.php`, `resources/js/components/pos.js`

- **#18 — Direct Numeric Quantity Input in POS Cart**
  - **Task & friction removed:** Eliminates repetitive `+` clicks for multi-unit purchases.
  - **Exact UX/Flow change:** Replace the static `<span>` quantity between `−` and `+` with a compact `w-10 text-center tabular-nums` `<input type="number" min="1" :max="item.stock" x-model.number="item.cantidad" @change="fijarCantidad(item.id, $event.target.value)">`.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/pos/index.blade.php`, `resources/js/components/pos.js`

---

## Area 5 — Inventory & Purchasing (`/productos`, `/inventario`, `/inventario/movimientos/nuevo`, `/compras`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Creating a new retail product and making it POS-ready**
   - **AS-IS (`9–11 clicks / 2–3 screens`):** `#nuevo-producto` on `/productos` creates SKU + price with `0` stock and no cost → must hop to `/inventario` or `/compras` to add opening stock/cost before selling.
   - **TO-BE (`4–5 clicks / 1 modal`):** Optional collapsed `"Registrar stock inicial"` section inside `#nuevo-producto` setting warehouse, opening quantity, minimum stock, and optional unit cost in one submit.

2. **Triaging low-stock/expiring items & logging supplier restock**
   - **AS-IS (`5–7 clicks / 2 screens`):** `Solo bajo stock` is buried in a dropdown, `"Por vencer"` filter doesn't exist, no `"Reponer"` link to `/compras`, `/compras` overflows horizontally at `1440px`, and product lines use unsearchable `<select>`s.
   - **TO-BE (`2 clicks / 1 flow`):** Quick filter pills (`Todo`, `Bajo stock`, `Por vencer 30d`) on `/inventario`, `Reponer` shortcut pre-filling `/compras`, and clean responsive layout on `/compras`.

### Prioritized Workflow Improvements

- **#19 — Optional "Stock inicial y costo" Inside `#nuevo-producto` (`/productos`)**
  - **Task & friction removed:** Eliminates the 2-screen setup hop and prevents `"Sin costo"` gaps in `Margen bruto del mes`.
  - **Exact UX/Flow change:** Add a collapsed `<details class="fc-disclosure">` (`"Registrar stock inicial ahora"`) in `#nuevo-producto` with `Almacén` (hidden if single warehouse), `Cantidad inicial`, `Stock mínimo`, and `Costo unitario (S/)`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/ProductoWebController.php`, `resources/views/productos/index.blade.php`

- **#20 — Quick-Filter Pills (`Bajo stock`, `Por vencer 30d`) & Direct `Reponer` Shortcut on `/inventario`** *(Square Retail)*
  - **Task & friction removed:** Surfaces urgent replenishment and expiry risks in 1 click and links directly to supplier purchasing.
  - **Exact UX/Flow change:** Replace the hidden `Solo bajo stock` `<select>` with segmented filter pills (`Todo`, `Bajo stock (N)`, `Por vencer 30d (N)`), make the `Productos bajo mínimo` KPI clickable, add `Vencimiento (opcional)` to `Movimiento rápido`, and add a `Reponer` action linking to `/compras?producto_id={id}&almacen_id={id}`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/Web/InventarioWebController.php`, `app/Modules/Inventario/Services/InventarioService.php`, `app/Http/Controllers/CompraController.php`, `resources/views/inventario/index.blade.php`

- **#21 — Overhaul `/compras` Ergonomics & Fix 1440px Horizontal Overflow**
  - **Task & friction removed:** Fixes desktop horizontal overflow, stops `Proveedores de la sede` from pushing the purchase form down, and replaces raw `<select>` product picking.
  - **Exact UX/Flow change:** Collapse `Proveedores de la sede` into `<details class="fc-disclosure">` (or a `Gestionar proveedores` modal), hide `Almacén` select when only 1 warehouse exists, use responsive grid/flex wrapping so purchase line items never overflow `1440px`, and upgrade product selection to searchable comboboxes with live line subtotals.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/inventario/compras.blade.php`, `resources/views/inventario/proveedor.blade.php`

- **#22 — Inline Stock Preview in `Movimiento rápido` Modal**
  - **Task & friction removed:** Eliminates navigating away to `/inventario/movimientos/nuevo` for routine stock adjustments.
  - **Exact UX/Flow change:** Reuse the live `Stock actual → Variación → Stock resultante` preview inside `#nuevo-movimiento-rapido` on `/inventario`, and open that modal pre-populated when clicking `Ajustar / Ingresar` on a table row (keeping `/inventario/movimientos/nuevo` as a fallback route).
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/inventario/index.blade.php`

---

## Area 6 — Staff Scheduling & Attendance (`/asistencia`, `/horarios`, `/personal`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Daily staff clock-in/out & terminal authorization (`/asistencia`)**
   - **AS-IS (`3–4 clicks + discovery friction`):** Top `Requiere terminal` badge has no action while `Administrar terminal de esta sede` is buried in a collapsed disclosure; when authorized, both `Marcar entrada` and `Marcar salida` appear with equal weight regardless of current shift state.
   - **TO-BE (`1 click`):** Direct `Autorizar esta terminal` CTA inside the `"Requiere terminal"` banner for managers; state-aware single primary CTA (`Marcar entrada` before clock-in, `Marcar salida · En turno desde HH:MM` while clocked in).

2. **Resolving missing check-outs (`Sin salida`) & absences (`/asistencia`)**
   - **AS-IS (`3–4 clicks + scrolling`):** Red `Jornadas sin salida · N` banner isn't clickable; manager must scroll to `Jornadas`, filter `Por revisar`, and manually type date/time + reason for each.
   - **TO-BE (`1–2 clicks`):** Clicking `Sin salida` KPI or alert jumps straight to `Jornadas` filtered to `Por revisar`, pre-fills `salida` datetime with scheduled shift end `$j->fin`, and provides quick reason chips.

3. **Bulk team scheduling (`/horarios`)**
   - **AS-IS (`8–10 clicks + high cognitive load`):** 17+ controls across 4 cards; blocked when 0 templates exist until creating one or finding `Usar horario puntual` at the bottom.
   - **TO-BE (`4–5 clicks`):** 1-click starter templates (`Apertura 06:00-14:00`, `Tarde 14:00-22:00`) when 0 templates exist, plus clear impact summary on `Repartir horario`.

### Prioritized Workflow Improvements

- **#23 — Context-Aware Clock-In/Out & Direct Terminal Setup CTA on `/asistencia`** *(Square Timecards)*
  - **Task & friction removed:** Removes terminal-setup hunting and prevents accidental double clock-ins or wrong-button clicks.
  - **Exact UX/Flow change:** Pass the active user's today shift (`$miJornadaHoy`) from `AsistenciaController::index()` so `Mi marcación de hoy` displays ONLY the valid primary action (`Marcar entrada` vs `Marcar salida · En turno desde HH:MM`), and render a direct `Autorizar esta terminal` POST button inside the `"Requiere terminal"` box when `$gestiona` is true.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Http/Controllers/AsistenciaController.php`, `resources/views/personal/asistencia.blade.php`

- **#24 — 1-Click Exception Triage for `Sin salida` & `Ausencias` on `/asistencia`**
  - **Task & friction removed:** Eliminates manual scrolling, filter clicking, and repetitive datetime/reason typing when resolving open timecards.
  - **Exact UX/Flow change:** Make the `Sin salida` / `Ausencias` KPI cards and red alert banner scroll to `#jornadas` and set `estado = 'pendientes'`; pre-fill `salida` input with scheduled shift end (`substr($j->fin, 0, 16)`) and add 1-click `Motivo` chips (`Olvidó marcar salida`, `Permiso autorizado`, `Falla de terminal`).
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/personal/asistencia.blade.php`, `resources/js/components/asistencia.js`

- **#25 — Zero-Template Fast Start & Impact Summary on `/horarios`** *(Square Scheduling)*
  - **Task & friction removed:** Unblocks first-time managers who land on `/horarios` with `0` saved templates and makes bulk assignment outcomes explicit before clicking submit.
  - **Exact UX/Flow change:** When `$plantillas->isEmpty()`, display 2 one-click starter shift cards (`Apertura 06:00-14:00`, `Tarde 14:00-22:00`) that pre-fill `Horario puntual` or save a template immediately; surface the exact count (`Repartir · X jornadas a Y personas`) directly on the primary submit button.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/personal/horarios.blade.php`, `resources/js/components/asistencia.js`

---

## Area 7 — Admin & Business Control (Admin `/dashboard`, `/reportes/ventas`, `/sedes`, `/roles`, `/organizacion`, `/licencia`)

### Current Flow (AS-IS) vs. Optimized Flow (TO-BE)

1. **Morning health check & drill-down from Admin `/dashboard`**
   - **AS-IS (`0 drill-downs + broken /reportes URL`):** All 4 KPIs and all queue items are non-clickable dead ends; `Reporte de ventas` is hidden inside `Mi gimnasio`; visiting `/reportes` throws **HTTP 500** (`Undefined variable $errors` in `flash.blade.php:7`); 403 gate pages link logo to `/login` instead of `/dashboard`.
   - **TO-BE (`1 click from every KPI & alert`):** Every KPI card and queue row drills directly into its filtered target view; `Reporte de ventas` sits directly in the sidebar; `/reportes` redirects cleanly; 404/403 pages render safely.

2. **Reviewing sales, collections, and retention on `/reportes/ventas`**
   - **AS-IS (`4–5 clicks`):** Manual `Desde` / `Hasta` date picking + `Filtrar`; method dropdown still lists stale `Yape / Plin`; no membership-vs-POS split or pending debt context.
   - **TO-BE (`1 click`):** Quick period chips (`Hoy`, `7 días`, `Este mes`, `Mes anterior`), normalized payment methods, and an executive collections/retention summary strip.

### Prioritized Workflow Improvements

- **#26 — Fix Critical HTTP 500 on 404 Pages (`flash.blade.php:7`) & Clean 403 Plan-Gate Navigation**
  - **Task & friction removed:** Fixes a live `500 Internal Server Error` on `/reportes` (and any unmatched URL) and fixes dead-end `/login` + `/planes-saas` links for authenticated local-mode users hitting 403 plan gates.
  - **Exact UX/Flow change:** Guard `resources/views/components/ui/flash.blade.php:7` with `@if (isset($errors) && $errors->any())`; add `Route::redirect('/reportes', '/reportes/ventas')` in `routes/web.php`; wrap `layouts/guest.blade.php` content in `<main>` and link logo to `auth()->check() ? route('dashboard') : route('login')`; on `errors/plan-requerido.blade.php`, link local-mode users to `route('licencia.index')` (`Cargar licencia`).
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `resources/views/components/ui/flash.blade.php`, `resources/views/errors/plan-requerido.blade.php`, `resources/views/layouts/guest.blade.php`, `routes/web.php`

- **#27 — Actionable Drill-Down Links on Admin & Reception `/dashboard` KPIs & Queues**
  - **Task & friction removed:** Turns static dashboard cards into 1-click operational shortcuts.
  - **Exact UX/Flow change:** Add an optional `href` prop to `<x-ui.stat>` (`stat.blade.php`) with subtle hover border highlight, linking `Socios activos` → `/socios?estado=activos`, `Membresías vigentes` → `/membresias?estado=vigentes`, `Accesos hoy` → `/accesos?fecha=HOY`, `Ventas hoy` → `/reportes/ventas?desde=HOY&hasta=HOY`, `Turnos abiertos` → `/caja`. Make `Membresías por vencer`, `Productos bajo mínimo`, `Turnos de caja`, and `Accesos recientes` rows clickable + add `Ver todas` header links.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/components/ui/stat.blade.php`, `resources/views/dashboard.blade.php`

- **#28 — Surface `Reportes` in Sidebar & Add 1-Click Date Presets on `/reportes/ventas`**
  - **Task & friction removed:** Eliminates hiding `Reporte de ventas` 2 levels deep inside `Mi gimnasio` and removes manual calendar clicking for standard periods.
  - **Exact UX/Flow change:** Add `Reporte de ventas` as a dedicated sidebar entry in `config/navegacion.php`, add auto-submitting period chips (`Hoy`, `7 días`, `Este mes`, `Mes anterior`) on `reportes/ventas.blade.php`, and normalize payment method labels in `ReporteVentasService`.
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `config/navegacion.php`, `resources/views/reportes/ventas.blade.php`, `app/Modules/Dashboard/Services/ReporteVentasService.php`

- **#29 — Executive Collections & Retention Summary Strip on `/reportes/ventas`**
  - **Task & friction removed:** Gives gym owners an immediate morning business-health readout without opening 3 separate modules.
  - **Exact UX/Flow change:** Add a 3-metric executive strip at the top of `/reportes/ventas` showing **Membresías vs. POS** revenue split, **Saldo total por cobrar** (linking to `/membresias?estado=con_saldo`), and **Por vencer (7d)** (linking to `/membresias?estado=por_vencer`).
  - **Backend impact:** `Minor controller orchestration`
  - **Affected files:** `app/Modules/Dashboard/Services/ReporteVentasService.php`, `app/Http/Controllers/Web/ReporteWebController.php`, `resources/views/reportes/ventas.blade.php`

- **#30 — Fix Settings Subnav Wrapping & `/almacenes` Desktop Layout**
  - **Task & friction removed:** Stops the 6-tab team subnav from wrapping onto 2 rows and restores clean desktop scannability on `/almacenes`.
  - **Exact UX/Flow change:** Apply `.fc-tablist` (`overflow-x: auto`, `whitespace-nowrap`) to `partials/subnav-equipo.blade.php` and render `/almacenes` as a clean `<x-ui.table>` on desktop instead of mobile-stacked cards at `1440px`.
  - **Backend impact:** `UI/Alpine only`
  - **Affected files:** `resources/views/partials/subnav-equipo.blade.php`, `resources/views/almacenes/index.blade.php`

---

## Cross-Area Quick Wins Summary Table

Ranked by **daily operational time/clicks saved vs. implementation effort**:

| Rank | #ID | Area | Workflow Improvement | Time / Clicks Saved | Backend Impact | Effort | Wave |
|---|---|---|---|---|---|---|---|
| 1 | **#26** | Admin / Core | Fix HTTP 500 on 404 (`flash.blade.php`), `/reportes` redirect & 403 nav | Eliminates crash & dead ends | Minor orchestration | S | Wave 1 |
| 2 | **#10** | Payments | Fix `?cobrar=` post-payment re-open loop & `?volver=` redirect | Saves 2–3 clicks + confusion/tx | Minor orchestration | S | Wave 1 |
| 3 | **#15** | POS | Fix SKU auto-clear & continuous barcode focus in `pos.js` | Enables 1-scan/item checkout | UI/Alpine only | S | Wave 1 |
| 4 | **#27** | Dashboard | Clickable KPI drill-downs & queue links | `3 clicks → 1 click` per check | UI/Alpine only | S | Wave 1 |
| 5 | **#2** | Front Desk | 1-click `Marcar salida` on active `/acceso` rows | `5 clicks → 1 click` per exit | UI/Alpine only | S | Wave 1 |
| 6 | **#12** | Cash | Put `Conteo real` first in `#cerrar-turno` + PEN coin/bill helper | Cuts closing math errors | UI/Alpine only | S | Wave 1 |
| 7 | **#16** | POS | Stay-in-POS post-sale flow + `Ir al POS` on `/ventas/{id}` | Saves 2 clicks/sale at peak | Minor orchestration | S | Wave 2 |
| 8 | **#1** | Front Desk | Contextual `Cobrar saldo` / `Renovar` inside `RECHAZADO` banner | `8 clicks → 2 clicks` per block | Minor orchestration | S | Wave 2 |
| 9 | **#5** | Memberships | One-step `"Vender y Cobrar"` inside membership modals | `12–15 clicks → 5–6 clicks` | Minor orchestration | M | Wave 2 |
| 10 | **#7** | Memberships | Dedicated `"Con saldo"` count-badged filter pill | `5 clicks → 1 click` for debt list | Minor orchestration | S | Wave 2 |
| 11 | **#11** | Payments | 1-click `Devolver` links + modernized `#nueva-devolucion` | `7 clicks → 3 clicks` per refund | Minor orchestration | M | Wave 2 |
| 12 | **#23** | Attendance | State-aware single clock-in/out CTA + direct terminal setup | `4 clicks → 1 click` | Minor orchestration | S | Wave 2 |
| 13 | **#28** | Reports | Surface `Reportes` in sidebar + 1-click date presets | `4 clicks → 1 click` | Minor orchestration | S | Wave 1 |
| 14 | **#17** | POS | Cash `Vuelto` quick-tender calculator on `/pos` | Eliminates mental change math | UI/Alpine only | S | Wave 1 |
| 15 | **#18** | POS | Direct numeric quantity input in POS cart | `12 clicks → 2 keystrokes` | UI/Alpine only | S | Wave 1 |
| 16 | **#21** | Purchasing | Fix `/compras` 1440px overflow, collapse providers, combobox | Eliminates scroll & <select> hunt | UI/Alpine only | M | Wave 1 |
| 17 | **#24** | Attendance | 1-click `Sin salida` triage + pre-filled shift end + chips | `4 clicks → 1 click` per fix | UI/Alpine only | S | Wave 1 |
| 18 | **#30** | Settings | Non-wrapping `.fc-tablist` on `subnav-equipo` & `/almacenes` table | Cleaner navigation & scannability | UI/Alpine only | S | Wave 1 |
| 19 | **#3** | Front Desk | Live member typeahead on `/acceso` & `#checkin-qr` + `Salida` | Disambiguates names in 2 keys | Minor orchestration | M | Wave 2 |
| 20 | **#20** | Inventory | Quick pills (`Bajo stock`, `Por vencer 30d`) + `Reponer` link | `6 clicks → 2 clicks` | Minor orchestration | M | Wave 2 |
| 21 | **#6** | Members | Optional `"Asignar plan inicial"` inside `#nuevo-socio` | Unifies walk-in onboarding | Minor orchestration | M | Wave 3 |
| 22 | **#8** | Members | Full Pause/Switch/Trial/Promo controls on `/socios/{id}` | Eliminates `/socios` ↔ `/membresias` | Minor orchestration | M | Wave 3 |
| 23 | **#19** | Inventory | Optional `"Stock inicial y costo"` inside `#nuevo-producto` | `10 clicks → 4 clicks` | Minor orchestration | M | Wave 3 |
| 24 | **#22** | Inventory | Inline stock preview in `Movimiento rápido` modal | Eliminates page hop on adjusts | UI/Alpine only | S | Wave 3 |
| 25 | **#25** | Scheduling | Zero-template quick starters + publish count summary | Unblocks first-time setup | UI/Alpine only | M | Wave 3 |
| 26 | **#29** | Reports | Executive collections & retention strip on `/reportes/ventas` | 1-glance owner morning check | Minor orchestration | M | Wave 3 |
| 27 | **#9** | Retention | 1-click WhatsApp renewal & balance reminders | Cuts manual copy-paste | UI/Alpine only | S | Wave 3 |
| 28 | **#13** | Payments | Inline filter on `#nuevo-pago` selector when > 10 items | Faster month-end lookups | UI/Alpine only | S | Wave 3 |
| 29 | **#14** | Cash | Name dropdowns instead of raw DB IDs on `/auditoria` | Eliminates ID guessing | Minor orchestration | S | Wave 3 |
| 30 | **#4** | Front Desk | Continuous camera QR scan mode + upfront USB hint | Zero clicks between peak scans | UI/Alpine only | M | Wave 3 |

---

### Recommended 3-Wave Rollout
- **Wave 1 (Quick Wins & Bug Fixes — UI/Alpine + Tiny Fixes):** `#26`, `#10`, `#15`, `#27`, `#2`, `#12`, `#17`, `#18`, `#21`, `#24`, `#28`, `#30`
- **Wave 2 (Front-Desk Speed & Combined Transactions):** `#1`, `#3`, `#5`, `#7`, `#11`, `#16`, `#20`, `#23`
- **Wave 3 (Lifecycle Completeness & Retention):** `#4`, `#6`, `#8`, `#9`, `#13`, `#14`, `#19`, `#22`, `#25`, `#29`
