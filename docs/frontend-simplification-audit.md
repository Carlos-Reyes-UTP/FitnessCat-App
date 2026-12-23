# FitnessCat — Operational Frontend Simplification Audit

**Date:** December 22, 2026
**Scope:** Read-only UX simplification audit of `Backend-FitnessCat-Laravel` (design tokens `resources/css/tokens/theme.css`, `resources/css/components/controls.css`, `<x-ui.*>` components, Alpine.js modules, layouts, controllers) paired with a live walkthrough at `http://localhost:8000` (`1440×900` desktop & `390×844` mobile) and live SaaS visual reference benchmarking (`ui.shadcn.com`, `linear.app`, `cal.com`, `stripe.com`, `squareup.com`, `pushpress.com`, `demo.mercury.com`, `shopify.com`, `gymdesk.com`, `joinhomebase.com`, `deputy.com`, and `resend.com`).

---

## Core Philosophy & Design System Guardrails

**Goal:** Simplify and speed up every operational area so a new gym employee can run the front desk on day one with zero training—by removing, merging, demoting, and surfacing actions rather than adding new features or toggles.

**Non-Negotiable UX Principles:**
1. **80/20 Radical Simplification:** Cut rarely used inputs, redundant controls, and explanatory paragraphs from daily screens; move rare configuration out of operational workflows.
2. **Zero Hidden Daily Tasks (Anti-Accordion Rule):** Never bury frequent daily actions (collecting balances, renewing, checking out, opening POS, closing shift, restocking) inside collapsed `<details>` disclosures, nested submenus, or multi-step mazes.
3. **No Mega-Modals:** Never cram 3 separate workflows into one bloated modal. Keep every modal focused, scannable, and fast.
4. **One Screen, One Obvious Next Action:** Every screen must present a clear visual hierarchy where the primary daily action stands out within 2 seconds.

**Design System Guardrails (Preserved Throughout):**
- Preserve `resources/css/tokens/theme.css` neutral layered surfaces (`surface-lowest`, `surface-low`, `surface-container`, `surface-high`), `DM Sans` / `DM Mono` (`tabular-nums`), and `<x-ui.*>` primitives.
- **Zero** gradients, neon accents, pulsing animations (`animate-pulse`), or visual redesigns.
- Respect all existing RBAC (`@permiso`), plan gates (`@funcion`), modality rules (`local` vs `nube`), and backend business rules.

---

## 0. Cross-App Systemic Shell Simplifications (Applies Across All 9 Areas)

Live inspection at `http://localhost:8000` (`1440×900` and `390×844`) identified four global shell issues that degrade speed across every screen:

| Issue | Current Behavior (Observed) | Action (`REMOVE / DEMOTE / SURFACE / SIMPLIFY`) | Affected Files |
|---|---|---|---|
| **Persistent license expiry banner** | `"Tu licencia local vence pronto · Quedan 7 días (vence el 2026-12-29)."` renders full-height above every page `<h1>`. On mobile (`390×844`), it consumes ~130px above the header, pushing primary CTAs down to `y=286–298px` (`y=957px` in Reception Dashboard). | **DEMOTE / SIMPLIFY:** Collapse non-blocking expiry reminders (`aviso_vencimiento_proximo`) into a compact single-line dismissible strip (`sessionStorage`) or a subtle amber pill in the sidebar footer near `Mi perfil`. Preserve full-width `role="alert"` ONLY for `gracia` / `modo_solo_lectura`. | `resources/views/layouts/app.blade.php` (`L70-88`), `resources/views/partials/sidebar.blade.php` |
| **Mobile sidebar pushes document flow** | Toggling `"Alternar menú"` expands the full nav above `<main>` in normal flow, shoving page content far below the fold. | **SIMPLIFY:** Convert mobile menu expansion into a top-layer slide-over `<dialog class="fc-drawer">` (reusing existing `fc-drawer` pattern) or fixed overlay so `<main>` never jumps. | `resources/views/layouts/app.blade.php` (`L24-29`), `resources/views/partials/sidebar.blade.php` (`L42-66`) |
| **Table density toolbar noise** | `<x-ui.table>` renders a `Compacto \| Cómodo` bar above filters on every table—even when empty or showing 1–3 rows (`/accesos`, `/inventario`, `/reportes/ventas`), adding ~52px vertical chrome. | **REMOVE / DEMOTE:** Default to one crisp operational row density (`py-3 px-5`) and remove the density bar globally (or hide it unless row count > 10) to match Linear/shadcn single-density operational tables. | `resources/views/components/ui/table.blade.php` (`L5-11`) |
| **Redundant `Filtrar` / `Buscar` buttons** | Search forms on `/accesos`, `/socios`, `/pagos`, `/ventas`, `/productos`, and `/inventario` render explicit `Filtrar`/`Buscar` buttons alongside auto-submitting `<select onchange="this.form.submit()">`. | **SIMPLIFY:** Auto-submit date/select changes and rely on `Enter` + inline clear (`Limpiar ×`) inside the search pill, removing redundant submit buttons where all selects already auto-submit. | `resources/views/acceso/historial.blade.php`, `resources/views/socios/index.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/ventas/index.blade.php`, `resources/views/productos/index.blade.php`, `resources/views/inventario/index.blade.php` |

> **Mobile Shell & Table Reference Proof:** Live inspection of `https://ui.shadcn.com/blocks` at `390×844` confirms top bars collapse cleanly to `Menu + Theme + Primary CTA` without pushing content down, while `https://demo.mercury.com/transactions` at `390×844` demonstrates how horizontal-scrolling desktop `<table>` layouts clip status pills (`Fail...`) and hide key columns offscreen—validating FitnessCat's `.fc-table-responsive` 2-line stacked mobile card pattern across all operational tables.

---

## Live Visual Reference Benchmark (12 Verified SaaS Products)

| Reference | Verified URL(s) | Core Minimalist Pattern Observed | Applied To |
|---|---|---|---|
| **shadcn/ui (Tasks, Dashboard, Blocks, Forms)** | `https://ui.shadcn.com/examples/tasks`, `https://ui.shadcn.com/examples/dashboard`, `https://ui.shadcn.com/blocks`, `https://ui.shadcn.com/docs/forms` | Single-row faceted toolbar, count-badged view tabs, 4-element KPI cards, `sidebar-07` mobile collapse, clean monochrome forms | Shell, Areas 1, 2, 3, 4, 6, 7, 8, 9 |
| **Mercury (Live Interactive Demo)** | `https://demo.mercury.com/dashboard`, `https://demo.mercury.com/transactions` | 1-click monochrome top action pill bar, 3-metric inline financial strip, single-token `Failed` exception pills, slide-over transaction detail card with 2-node vertical timestamp timeline; `390×844` horizontal-table clipping lesson confirming `.fc-table-responsive` mobile card stacking | Shell, Areas 1, 5, 9 |
| **Stripe** | `https://stripe.com/invoicing` | Action-forward `Outstanding invoices` vs `All invoices` split with 1-click `Pay now` / `Refund` on rows, clean payment method tiles, transparent partial-balance math | Areas 3, 4, 5 |
| **Linear** | `https://linear.app/`, `https://linear.app/documents` | Keyboard-first command/lookup bar, shallow breadcrumbs + compact pill tabs, connected detail context without modal hops | Areas 2, 3 |
| **Square POS** | `https://squareup.com/us/en/point-of-sale` | Distraction-free catalog + cart checkout, inline low-stock indicators inside selling flows | Areas 6, 7 |
| **Shopify POS** | `https://www.shopify.com/pe/pos` | Speed-first single-surface checkout with partial/split tender & 1-tap void, real-time stock sync across sell/return/restock, lightweight cycle counts/stock adjustments without ERP mega-forms | Areas 6, 7 |
| **PushPress** | `https://www.pushpress.com/`, `https://www.pushpress.com/products/core`, `https://www.pushpress.com/features` | Front-desk operational focus, inline expired/overdue member alerts at check-in, clean separation of plan config vs daily membership ops | Areas 1, 2, 4 |
| **Gymdesk** | `https://gymdesk.com/features/attendance`, `https://gymdesk.com/features/members` | Multi-modal 1-step check-in bar (QR / barcode / member N° / instant name search), compact attendance KPI strip + `Recent Check-ins`, unified member profile tabs | Areas 2, 3 |
| **Cal.com** | `https://cal.com/es` | Pure monochrome surface layering (`1px` borders), flat Insights toolbar (`Team` + `Period` + `Download`), clean settings cards | Areas 8, 9 |
| **Homebase** | `https://www.joinhomebase.com/employee-scheduling` | 3-button Schedule Jumpstart (`Apply template` / `Copy past week`), pinned summary rows, inline weekly hours under each employee name | Area 8 |
| **Deputy** | `https://www.deputy.com/features/scheduling-software` | Timesheet-vs-schedule mismatch exception queue for attendance review, micro-scheduling clarity | Area 8 |
| **Resend** | `https://resend.com/` | Human-readable single-line event sentences (`status pill · timestamp · actor · summary`) + minimal 4-column log tables with raw JSON isolated into a separate technical drawer/pane | Areas 3 (`Avisos`), 5 (`/auditoria`) |

---

## Area-by-Area Simplification Audit (Areas 1–9)

### Area 1: Dashboard (Admin & Reception `/dashboard`)

1. **Visual Reference Applied:**
   - `https://ui.shadcn.com/examples/dashboard` & `https://ui.shadcn.com/blocks` (`dashboard-01` / `sidebar-07`) — Minimalist workspace shell with flat collapsible nav, clean page header with one primary CTA, and de-cluttered 4-element KPI cards (muted label, subtle top-right pill, large tabular metric, concise context line; zero visual noise).
   - `https://demo.mercury.com/dashboard` — 1-click monochrome top action pill bar above KPIs + crisp 3-metric inline financial summary.
   - `https://www.pushpress.com/products/core` — Front-desk operational focus surfacing immediate shift/member blockers inline instead of making staff dig through back-office navigation.

2. **Friction Diagnosis:**
   - Toggling `Vista Recepcionista` (`partials/sidebar.blade.php:67-74`) only swaps the main body cards—all 9 back-office Admin nav items (`Equipo y sedes`, `Mi gimnasio`, `Catálogo e inventario`, `Planes y tarifas`) remain visible in the sidebar, overwhelming a day-one receptionist.
   - On Admin view, the left bottom card swaps between `Productos bajo mínimo` (with a noisy `"· Plan Plus"` upsell suffix in its badge) and `Membresías por vencer (7 días)` depending on `@funcion('bajo_inventario')`, hiding expiring memberships completely when `bajo_inventario` is enabled. Neither list has 1-click action links (no click to renew a member, restock an item, or jump to `/caja` from `"Turno #192 abierto"`).
   - Reception view repeats shift status **twice** (the dark hero banner `"Turno #192 abierto · Caja activa"` AND the 3rd KPI card `"Turnos abiertos: 1 · Turno #192 activo"`), while offering no 1-click `Cerrar turno` or `Abrir POS` shortcut on the shift banner.
   - Mobile (`390×844`): License banner + date kicker push `"Registrar check-in"` to `y=286px` (Admin) and Reception view scrolls to `1472px`.
   - Redundant `"Resumen en tiempo real · Moneda PEN"` caption line (`dashboard.blade.php:108-120`) adds zero operational value on every load.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Cut `"Resumen en tiempo real · Moneda ..."` strip (`L108-120`), `"· Plan Plus"` marketing suffix inside the `Productos bajo mínimo` badge (`L165`), and the duplicate 3rd Reception KPI card `"Turnos abiertos"` (`L316-322`) since the top shift bar already owns shift status. | `resources/views/dashboard.blade.php` |
| **DEMOTE** | In `Vista Recepcionista`, hide or collapse the `Administración` sidebar group (`Equipo y sedes`, `Mi gimnasio`) when toggled into Reception mode (client-side Alpine visibility respecting `@permiso`), keeping only `Operación` + `Socios` + `Ventas y caja`. | `resources/views/partials/sidebar.blade.php` |
| **SURFACE** | Make every row in the bottom 2 cards a 1-click operational link: expiring memberships → `route('socios.show', $m->socio_id)`; low-stock items → `route('inventario.index', ['bajo_minimo' => 1])`; rejected access rows → `route('socios.show', $a->socio_id)` so staff immediately fix the cause. On the Reception shift banner (`L275-296`), add inline 1-click `Abrir POS` (`route('pos.index')`) and `Cerrar turno` (`route('caja.index')`). | `resources/views/dashboard.blade.php` |
| **SIMPLIFY** | Keep header strictly to `<h1>` + two crisp actions (`Abrir Caja POS` secondary + `Registrar check-in` primary, 1 tap away at `y < 140px` once the license banner is demoted). Make the Reception shift banner a compact single horizontal row on desktop and 2-line strip on mobile. | `resources/views/dashboard.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/components/ui/stat.blade.php` |

- **Affected Files:** `resources/views/dashboard.blade.php`, `resources/views/partials/sidebar.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/components/ui/stat.blade.php`.
- **Backend Orchestration:** **No.** All relationships (`$m->socio_id`, `$a->socio_id`, `$resumen['turno_abierto_actual']`) are already loaded in `DashboardService::resumenWeb()`.

---

### Area 2: Front Desk & Access Control (`/acceso`, `/accesos`)

1. **Visual Reference Applied:**
   - `https://linear.app/` & `https://linear.app/documents` — Keyboard-first command/lookup bar with immediate mode switching and zero modal hops.
   - `https://gymdesk.com/features/attendance` — Single multi-modal check-in bar accepting QR, barcode, member N°, or instant name search alongside a compact attendance KPI strip and `Recent Check-ins` feed.
   - `https://www.pushpress.com/features` — Front-desk check-in surfacing actionable member blockers (expired plan / unpaid balance) directly in the check-in response banner so staff resolve issues in 1 click without leaving the counter.
   - `https://ui.shadcn.com/examples/tasks` — Single-row operational filter toolbar (`Search` + faceted pills) without redundant density toggles.

2. **Friction Diagnosis:**
   - When `/acceso` returns `RECHAZADO` (`acceso/index.blade.php:39-55`) due to an expired membership or unpaid balance, the red banner only prints plain text `"Motivo: ..."`—**zero 1-click recovery buttons** (`Cobrar saldo`, `Renovar membresía`, `Ver ficha`). Front-desk staff must remember the member's name, navigate to `/socios` or `/pagos`, search again, and fix it while a line builds at the turnstile.
   - `Últimos ingresos de hoy` (`acceso/index.blade.php:214-233`) renders non-clickable `<div>` cards instead of linking to the member profile, and `Salida` timestamps sit unaligned beside the `Permitido` badge.
   - Two stacked cards on the right column (`Aforo de hoy · 0 presentes` + `Últimos ingresos de hoy`) push the live feed down, especially on mobile (`390×844` height `1162px`, first action at `y=298px`).
   - `/accesos` (`acceso/historial.blade.php`) includes the `Compacto | Cómodo` density bar above filters even when empty, and lacks quick date presets (`Hoy`, `Rechazados`).

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Cut redundant subtitles `"Actualizado tras cada validación"` and `"Entradas sin salida desde medianoche, hora de Lima"` (`acceso/index.blade.php:206,213`); remove the `Compacto \| Cómodo` density bar on `/accesos` (`components/ui/table.blade.php`). | `resources/views/acceso/index.blade.php`, `resources/views/components/ui/table.blade.php` |
| **DEMOTE** | Collapse the separate `Aforo de hoy` card (`acceso/index.blade.php:206-212`) into a compact inline KPI pill strip inside the page header (`Presentes hoy: N` + per-branch badges only when `$sedes->count() > 1`), saving ~130px vertical space above the fold. | `resources/views/acceso/index.blade.php` |
| **SURFACE** | On the `RECHAZADO` banner (`L39-55`), surface 1-click recovery actions gated by `@permiso`: `Ver ficha` (`route('socios.show', $ultimo['socio_id'])`) and, when balance/plan-related, `Cobrar saldo` (`route('pagos.index', ['cobrar' => 'membresia:'.$ultimo['membresia_id']])`) or `Renovar`—cutting rejection resolution from 5 clicks to 1. Link every member name in `Últimos ingresos de hoy` and `/accesos` to `route('socios.show', $a->socio_id)`. | `resources/views/acceso/index.blade.php`, `resources/views/acceso/historial.blade.php` |
| **SIMPLIFY** | Keep `/acceso` focused on one obvious action: prominent auto-focused QR/ID search field at top, segmented `Entrada \| Salida` pills beside it, `Usar cámara` as secondary button, and `Registrar acceso` as primary CTA. Add quick `Hoy` and `Solo rechazados` chips to `/accesos` in one toolbar row. | `resources/views/acceso/index.blade.php`, `resources/views/acceso/historial.blade.php` |

- **Affected Files:** `resources/views/acceso/index.blade.php`, `resources/views/acceso/historial.blade.php`, `resources/views/partials/subnav-acceso.blade.php`, `app/Http/Controllers/Web/AccesoWebController.php`.
- **Backend Orchestration:** **Minimal.** Include `socio_id` and `membresia_id` (when unpaid/active) in the `ultimo_acceso` session flash payload inside `AccesoWebController::registrar()` so the `RECHAZADO` banner renders 1-click recovery links without extra queries.

---

### Area 3: Members & 360 Profile (`/socios`, `/socios/{id}`, `fc-drawer`)

1. **Visual Reference Applied:**
   - `https://ui.shadcn.com/examples/tasks` — Single-row toolbar (`Search` + faceted filters + primary CTA) and compound row cells that never collapse primary names on narrow viewports.
   - `https://linear.app/documents` & `https://gymdesk.com/features/members` — Clean drawer/detail header with breadcrumb + flat horizontal member sub-tabs preserving context while resolving unpaid/expired alerts.
   - `https://stripe.com/invoicing` — Action-forward billing alert (`Overdue` + direct `Pay now` CTA directly inside the summary view/drawer).
   - `https://resend.com/` — Minimal 4-column human-readable email/notice log for `/socios/{id}`'s `Avisos` tab.

2. **Friction Diagnosis:**
   - On `/socios` (`socios/index.blade.php:182-213`), each member row stacks **4 separate trailing controls** (`Saldo pendiente`/`Vigente` badge + `Renovar` + `QR` + `Ficha`) next to a clickable row that ALREADY opens `fc-drawer` with the QR card! On mobile (`390×844`), this truncates member names to `"Aaro..."` and `"N° 817..."` (live observation on row 3 `Aaron daza`).
   - Inside `fc-drawer` (`socios/index.blade.php:257-268`), when a member has `impedimento_pago` / `saldo_centimos > 0`, the amber alert shows `"Saldo pendiente · S/ 60.00"` with **no `Cobrar saldo` button**. Staff must click `Ver ficha completa`, wait for `/socios/{id}` to load, and then click `Cobrar saldo` (2–3 extra clicks).
   - On `/socios/{id}` (`socios/show.blade.php:48-77`), header actions place destructive red-outlined `Desactivar` at equal visual weight between `Editar datos` and `Renovar membresía`. When unpaid, the top alert banner (`Cobrar saldo`) duplicates the `"Saldo pendiente"` badge right below it in Banda 1 (`show.blade.php:118-124`).
   - On mobile (`390×844`), the 4 verbose tab labels (`Resumen y Carnet QR`, `Historial de membresías`, `Historial de accesos`, `Avisos`) overflow horizontally (`Avisos` clipped off-screen).
   - `#renovar-socio` (`socios/index.blade.php:355`), `#renovar-ficha` (`socios/show.blade.php:376`), and `#nueva-membresia` (`membresias/index.blade.php:257`) duplicate three inconsistent renewal modals across the app.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove the redundant `QR` button on every `/socios` row (`L202-207`) since tapping the row already opens `fc-drawer` with the QR card; remove the duplicate `"Saldo pendiente"` pill inside Banda 1 (`show.blade.php:118-124`) when the top alert banner is active; remove the `"Buscar"` submit button where selects auto-submit. | `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php` |
| **DEMOTE** | Move `Importar CSV` (`socios/index.blade.php:14`) to a quiet ghost/text link (rare setup task, not daily front-desk); demote `Desactivar / Reactivar` on `/socios/{id}` out of the primary header row into `Editar datos` or a quiet footer/overflow action so receptionists don't mis-click it next to `Renovar membresía`. | `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php` |
| **SURFACE** | Add a 1-click **`Cobrar saldo`** primary button directly inside `fc-drawer`'s amber balance block (`socios/index.blade.php:257-268`) linking to `route('pagos.index', ['cobrar' => 'membresia:'.$membresiaActiva->id])`, and show a direct `Cobrar` pill on `/socios` rows with `saldo_centimos > 0`. Keep `Renovar` / `Asignar` 1-click on rows with no active plan or expiring soon. | `resources/views/socios/index.blade.php` |
| **SIMPLIFY** | Fix mobile `/socios` row layout so name + N° never truncate (`Aaro...`): stack metadata + status cleanly in 2 lines on `<640px` with max 1 trailing primary pill (`Ficha` or `Cobrar`). Shorten `/socios/{id}` tab labels to fit `390px` without horizontal clipping: `Resumen`, `Membresías`, `Accesos`, `Avisos`. Extract one shared, lean `<x-membresias.modal-renovar>` partial used by `/socios`, `/socios/{id}`, and `/membresias`. | `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/components/ui/tabs.blade.php` |

- **Affected Files:** `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/partials/subnav-socios.blade.php`, `resources/views/components/ui/tabs.blade.php`.
- **Backend Orchestration:** **Minimal.** Expose `membresia_activa_id` in `$datosSocio` (already available on `$membresiaActiva->id` in Blade—zero controller change needed).

---

### Area 4: Memberships & Plans (`/membresias`, `/planes`)

1. **Visual Reference Applied:**
   - `https://ui.shadcn.com/examples/tasks` & `https://ui.shadcn.com/blocks` — Single-row operational filter bar (`Search` + count-badged segmented view tabs) with rare filters/columns demoted out of the default operational bar and direct scannable rows without nested accordions.
   - `https://stripe.com/invoicing` — Action-forward ledger rows surfacing `Saldo pendiente` and a 1-click `Cobrar saldo` button right on the row (zero expand-to-discover).
   - `https://www.pushpress.com/features` — Clean separation between operational membership management and plan/pricing configuration.

2. **Friction Diagnosis:**
   - **Worst Anti-Accordion violation in the app:** `/membresias` (`membresias/index.blade.php:18-19`) injects **two full configuration `<details>` blocks** (`membresias.politica` with 5 numeric rule inputs + `membresias.promociones` with 6 promo inputs) directly above the daily membership list.
   - **Triple-nested hiding inside every row (`membresias/index.blade.php:74-242`):** Every membership row starts collapsed (`abierto: false` behind `▾`). Inside the expanded row are **two more nested `<details>` disclosures** (`Cambiar plan al renovar` and `Pausar membresía`). Worse, **unpaid balance (`Saldo pendiente`) and `Cobrar saldo` are completely invisible until you expand the row!**
   - **Mega-Modal (`#nueva-membresia`, `L257-319`):** Button `"Vender / Renovar / Pase"` crams 3 workflows into one 7-field modal: normal sale/renewal, free 3-day trial pass (`es_prueba` + `documento_prueba` DNI), promotions selector, custom start date, periods, multi-branch checkboxes, AND a 4-sentence policy paragraph (`L284-294`).
   - 7 filter pills (`Vigentes`, `Por vencer (7d)`, `Pausadas`, `Programadas`, `Vencidas`, `Canceladas`, `Todas`) wrap heavily on mobile (`390×844` height hits `2517.5px`).
   - `/planes` (`planes/index.blade.php:19-21`) places a 2-sentence instructional banner above the plan cards, and the create/edit modal always expands `Condiciones de acceso` (`Sesiones por periodo`, `Ingreso desde`, `Antes de` + timezone note) even though most gym plans are standard unlimited access.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove the 2-sentence instructional banner on `/planes` (`planes/index.blade.php:19-21`); remove the 4-sentence policy wall-of-text inside `#nueva-membresia` (`membresias/index.blade.php:284-294`, replace with a 1-line dynamic price/deposit summary); remove nested `<details>` disclosures inside every membership row. | `resources/views/planes/index.blade.php`, `resources/views/membresias/index.blade.php` |
| **DEMOTE** | **Move `Reglas de renovación y acceso` (`membresias/politica.blade.php`) and `Promociones por plan` (`membresias/promociones.blade.php`) OUT of `/membresias` and INTO `/planes`** (as tabs: `Tarifas \| Promociones \| Reglas`), since all three are `@permiso('precios.cambiar')` admin config, never daily front-desk ops. On `/planes` modals, collapse `Condiciones de acceso` behind an optional `"Restringir horario o sesiones"` toggle so standard plan creation takes 3 fields (`Nombre`, `Duración`, `Precio`). Collapse low-frequency statuses (`Pausadas`, `Programadas`, `Canceladas`) into a compact `Más estados ▾` select alongside the 3 daily pills (`Vigentes`, `Por vencer`, `Vencidas`). | `resources/views/membresias/index.blade.php`, `resources/views/membresias/politica.blade.php`, `resources/views/membresias/promociones.blade.php`, `resources/views/planes/index.blade.php`, `resources/views/planes/condiciones.blade.php` |
| **SURFACE** | On every `/membresias` row, **surface unpaid balance (`Saldo S/ XX`) and a 1-click `Cobrar saldo` pill directly on the visible row** (never hidden inside `▾`!). Surface `Renovar` directly on `Por vencer` / `Vencidas` rows. Replace per-row nested `<details>` (`Pausar`, `Cambiar plan`, `Cancelar`) with a clean row `···` menu or shared lightweight modals (`#pausar-membresia`, `#cambiar-plan`) via Alpine dispatch, eliminating N duplicated DOM forms per page. | `resources/views/membresias/index.blade.php` |
| **SIMPLIFY** | **Split the Mega-Modal `#nueva-membresia` into 2 focused actions:** primary CTA `Vender / Renovar` (lean 3-field happy path: `Socio`, `Plan`, `Periodos`, showing `Promoción` only when active promos exist for the chosen plan and demoting `Fecha inicio` behind a 1-line toggle) + secondary outlined CTA `Pase de prueba` (focused 3-field modal: `Socio`, `Documento`, `Plan`). | `resources/views/membresias/index.blade.php` |

- **Affected Files:** `resources/views/membresias/index.blade.php`, `resources/views/membresias/politica.blade.php`, `resources/views/membresias/promociones.blade.php`, `resources/views/planes/index.blade.php`, `resources/views/planes/condiciones.blade.php`, `app/Http/Controllers/Web/PlanWebController.php`, `app/Http/Controllers/Web/MembresiaWebController.php`.
- **Backend Orchestration:** **Minimal.** Pass `$politica`, `$promociones`, `$hoy` into `PlanWebController::index()` (same queries currently in `MembresiaWebController::index()`); existing `PUT /membresias/politica`, `POST /promociones`, and `DELETE /promociones/{id}` routes work unchanged.

---

### Area 5: Cash Register, Payments & Refunds (`/caja`, `/pagos`, `/devoluciones`, `/auditoria`)

1. **Visual Reference Applied:**
   - `https://stripe.com/invoicing` — Scannable payment summary + **split `Pendientes de cobro` (action-forward rows with inline `Cobrar` button) vs `Pagos recibidos`** + clean payment method tiles + direct inline `Devolver` action on paid rows.
   - `https://demo.mercury.com/transactions` — Monochrome ledger with single-token exception pills (`Failed`), 3-metric inline cash-flow strip (`Money in` / `Money out` / `Net`), and slide-over detail drawer with 2-node vertical timestamp timeline instead of `<details>`.
   - `https://resend.com/` — Single-line human-readable audit sentences (`status pill · timestamp · actor · summary`) with raw JSON payloads isolated into an optional `"Ver datos técnicos"` pane for `/auditoria`.
   - `https://ui.shadcn.com/examples/tasks` — Clean search + faceted filters + human-readable status rows instead of raw ID cards.

2. **Friction Diagnosis:**
   - **`/pagos` (`pagos/index.blade.php`) is backwards for front-desk ops:** The screen lists *completed* payments while hiding all *pending balances* inside `#nuevo-pago`'s `<select id="pago-documento">`! Live inspection revealed **16 options in a non-searchable dropdown, including 4 completely identical `"Aaron daza, Plan Ligth (S/ 60.00)"` strings** with no membership `#ID` or start date to tell them apart—guaranteed mis-applied payments. `#nuevo-pago` renders 15 inputs/radios at once, and `/pagos` lacks a member/ticket search box (`q`).
   - **`/caja` (`caja/index.blade.php` + `caja/operaciones.blade.php`):** Active shift card hides `Movimientos manuales (N)` inside `<details>`, and every closed shift hides its entire reconciliation breakdown (`Efectivo esperado`, `Ingresos`, `Retiros`, `Gastos`, `Otros medios`) inside `<details> Ver detalle de arqueo </details>`. A 3-sentence policy block (`L105`) sits above the list, `Aprobada por personal #216` exposes a raw ID instead of the supervisor's name, and `#cerrar-turno` (`L68-78`) places optional `Observación del cierre` *above* required `Conteo real en caja`.
   - **`/devoluciones` (`devoluciones/index.blade.php`):** Zero 1-click `Devolver` link from `/pagos` or `/ventas/{id}` rows. Staff must navigate to `/devoluciones`, open `#nueva-devolucion`, manually select `Turno de caja` (not auto-selected even when only 1 shift is open!), and hunt through a raw `<select>` of 60 `Pago #ID`s.
   - **`/auditoria` (`caja/auditoria.blade.php`):** Unstyled raw HTML form (`<label>Sede # <input type="number">`, `Turno #`, `Personal #`) outside `<x-ui.*>`, dumping raw developer IDs and JSON (`Jeremy (#216) · Sede Principal (#207)`, `Asignaciones · [{"rol_id":1222,"area_id":null,"sede_id":207}]`), reaching `3180px` on mobile.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove the 3-sentence `"Revisión independiente · Si atendiste solo..."` banner on `/caja` (`caja/index.blade.php:104-106`, keeping a 1-line note only inside pending-approval rows); remove raw JSON dumps from the primary visible line of `/auditoria` cards; remove unstyled raw `<label><input>` markup on `/auditoria` and replace with `<x-ui.*>`. | `resources/views/caja/index.blade.php`, `resources/views/caja/auditoria.blade.php` |
| **DEMOTE** | Hide raw numeric IDs (`#216`, `#207`) and raw JSON details in `/auditoria` behind an optional `"Ver datos técnicos"` toggle per event; demote `Dividir pago` (`partials/medios-pago.blade.php`) to an unobtrusive link (`+ Dividir en 2 medios`) so 90% single-method payments stay ultra-clean. | `resources/views/caja/auditoria.blade.php`, `resources/views/partials/medios-pago.blade.php` |
| **SURFACE** | On `/pagos`, **surface a compact `"Pendientes por cobrar (N)"` section directly above `Pagos recibidos`** (Stripe `Outstanding invoices` pattern) showing member/sale name, `#ID`, date, amount due, and a **1-click `Cobrar` button** that opens `#nuevo-pago` pre-selected to that exact document. On `/pagos` rows where `$p->saldoCentimos() > 0` and `@permiso('ventas.anular')`, surface a direct `Devolver` link (`route('devoluciones.index', ['pago_id' => $p->id])`). On `/caja` closed shift rows, surface `Esperado S/ X · Conteo S/ Y · Dif. S/ Z` directly on the visible row (zero `<details>` click needed to verify reconciliation); on open shift cards, show live `Efectivo esperado actual` next to `Apertura`. | `resources/views/pagos/index.blade.php`, `resources/views/caja/index.blade.php`, `resources/views/caja/operaciones.blade.php` |
| **SIMPLIFY** | Disambiguate every option in `#pago-documento` (`#ID · Socio · Plan · Fecha · Saldo`) and replace raw `<select>` with searchable `<x-ui.combobox>` when >8 pending items; add member/ticket search (`q`) to `/pagos`. In `#cerrar-turno` (`caja/index.blade.php:68-78`), put required `Conteo real en caja` FIRST (autofocused) and optional `Observación` second. Auto-select sole open shift in `#nueva-devolucion` (`devoluciones/index.blade.php:57-61`). Replace `Sede #` / `Personal #` number inputs on `/auditoria` with named dropdowns. | `resources/views/pagos/index.blade.php`, `resources/views/caja/index.blade.php`, `resources/views/devoluciones/index.blade.php`, `resources/views/caja/auditoria.blade.php` |

- **Affected Files:** `resources/views/caja/index.blade.php`, `resources/views/caja/operaciones.blade.php`, `resources/views/caja/auditoria.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/devoluciones/index.blade.php`, `resources/views/partials/medios-pago.blade.php`, `resources/js/components/pagos.js`, `app/Http/Controllers/Web/PagoWebController.php`, `app/Http/Controllers/OperacionesCajaController.php`.
- **Backend Orchestration:** **Minimal.** Add optional `q` filter in `PagoWebController::index()`, optional `pago_id` pre-selection in `PagoWebController::devoluciones()`, eager-load `aprobacion.personal.usuario` in `TurnoCajaWebController::index()`, and pass `$sedes`/`$personal` lists to `OperacionesCajaController::auditoria()` for named filter dropdowns.

---

### Area 6: Point of Sale & Sales (`/pos`, `/ventas`, `/ventas/{id}`)

1. **Visual Reference Applied:**
   - `https://squareup.com/us/en/point-of-sale` — Dedicated distraction-free checkout layout with fast 1-tap catalog tiles, inline low-stock indicator, and persistent cart/pay bar visible without scrolling.
   - `https://www.shopify.com/pe/pos` — Speed-first single-surface checkout supporting native partial/split tender, 1-tap void, and fast barcode-first lookup.
   - `https://ui.shadcn.com/examples/tasks` — Unified single-row filter bar on `/ventas` without extra chrome.

2. **Friction Diagnosis:**
   - Desktop `/pos` (`pos/index.blade.php`) is clean, **but has 3 concrete daily speed issues**:
     1. When no cash shift is open (`L6-21`), staff hit a dead-end empty state (`Ir a abrir caja` → navigates away to `/caja` → clicks `Abrir turno` → fills modal → navigates back to `/pos` = 5 clicks / 2 page loads).
     2. On mobile (`390×844`), the entire `Ticket de venta` + payment controls stack **below** the product catalog (`1462px` height), forcing staff to scroll past every product tile to see the total or tap `Registrar y cobrar`.
     3. `Cliente / Socio (opcional)` combobox sits permanently open at the top of the ticket taking vertical height on anonymous cash sales, and `pos/index.blade.php:98` retains a pre-existing `animate-pulse` class that violates our non-pulsing design guardrail.
   - On `/ventas` (`ventas/index.blade.php:20-34`), date and estado inputs lack `aria-label`, there is no `Limpiar` link when filters are active, and `Ver ticket` button duplicates the clickable ticket title right next to it (while `Imprimir ticket` requires opening `/ventas/{id}` first).
   - On `/ventas/{id}` (`ventas/show.blade.php:69-88`), unpaid sales show `"Esta venta aún figura como pendiente de cobro"` with **no `Cobrar venta` button**, and paid sales lack a 1-click `Devolver` link next to each payment row when `@permiso('ventas.anular')`.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove `animate-pulse` on POS skeleton cards (`pos/index.blade.php:98`, use static `bg-surface-high`); remove redundant `Ver ticket` button on `/ventas` rows (replace with direct `Imprimir` action while the row title navigates to `/ventas/{id}`). | `resources/views/pos/index.blade.php`, `resources/views/ventas/index.blade.php` |
| **DEMOTE** | Collapse optional `Cliente / Socio` inside the POS ticket behind a compact 1-line `"+ Asociar socio (opcional)"` toggle (expands `<x-ui.combobox>` only when needed), freeing ~76px in the ticket pane so more cart items stay visible without inner scrolling. | `resources/views/pos/index.blade.php` |
| **SURFACE** | When `/pos` has `! $turnoActivo` and `@permiso('caja.operar')`, **surface an inline 2-field `"Abrir turno ahora"` form** (posting to `route('caja.abrir')` and redirecting back to `/pos`)—cutting shift-open + POS start from 5 clicks to 1. On mobile (`<1024px`), **surface a sticky bottom checkout bar** (`X uds. · S/ Total · Cobrar →`) on `/pos` that jumps to the ticket in 1 tap. On `/ventas/{id}`, surface 1-click `Cobrar venta` (`route('pagos.index', ['cobrar' => 'venta:'.$venta->id])`) when unpaid, and `Devolver` (`route('devoluciones.index', ['pago_id' => $p->id])`) on refundable payments. | `resources/views/pos/index.blade.php`, `resources/views/ventas/show.blade.php` |
| **SIMPLIFY** | Add `Limpiar ×` and `aria-label`s to `/ventas` filters, and convert the `estado` dropdown (`Todas / Completadas / Anuladas`) into instant inline pills matching `/membresias`. | `resources/views/ventas/index.blade.php` |

- **Affected Files:** `resources/views/pos/index.blade.php`, `resources/views/layouts/pos.blade.php`, `resources/views/ventas/index.blade.php`, `resources/views/ventas/show.blade.php`, `resources/js/components/pos.js`, `app/Http/Controllers/Web/PosWebController.php`, `app/Http/Controllers/Web/TurnoCajaWebController.php`.
- **Backend Orchestration:** **Minimal.** Pass `$puntosVenta` to `PosWebController::index()` when `! $turnoActivo`, and allow `TurnoCajaWebController::abrir()` to honor a safe `volver=pos` redirect back to `route('pos.index')`.

---

### Area 7: Products, Inventory & Purchasing (`/productos`, `/inventario`, `/compras`)

1. **Visual Reference Applied:**
   - `https://squareup.com/us/en/point-of-sale` — Unified item catalog surfacing live stock / low-stock badges inline so staff don't bounce between `Productos` and `Existencias`.
   - `https://www.shopify.com/pe/pos` — Real-time unified stock sync across sell/return/restock + lightweight inline cycle counts & stock adjustments instead of sprawling multi-section ERP forms.
   - `https://ui.shadcn.com/examples/tasks` — Single-row toolbar + clean tabular list replacing sprawling multi-section pages.

2. **Friction Diagnosis:**
   - **Navigation & Entry-Point Redundancy:** `subnav-catalogo.blade.php` displays **6 tabs** (`Productos`, `Categorías`, `Existencias`, `Movimientos`, `Registrar movimiento`, `Compras y margen`). `/inventario` offers **3 overlapping ways** to adjust stock: header button `Movimiento rápido` (7-field modal), header button `Registrar movimiento` (separate full page + subnav tab!), and per-row `Ajustar / Ingresar` links.
   - **Unfocused 9-option movement dropdown:** Both `Movimiento rápido` and `Registrar movimiento` present 9 accounting movement types (`Ingreso`, `Apertura`, `Merma`, `Consumo interno`, `Cortesía`, `Vencimiento`, `Daño`, `Pérdida`, `Ajuste`) flat in one `<select>`.
   - **`/compras` (`inventario/compras.blade.php`) is a 5-workflow Mega-Page (13 inputs, `2178px` tall on mobile):**
     1. `Proveedores de la sede` with inline `<details>` CRUD rows (`inventario/proveedor.blade.php` using unstyled raw HTML inputs) at the very top above purchase entry.
     2. Inline `Registrar compra de hoy` multi-line form (using raw `<select>` without search for products).
     3. Collapsed `<details>` `Stock actual y costo promedio por unidad` (plain `<p>` lines).
     4. Unstyled 6-column `Margen bruto del mes` table with explanatory paragraph.
     5. `Compras del mes` list where every purchase is a collapsed `<details>` tag.
   - `/productos` (`productos/index.blade.php`) hides live stock completely and renders N edit modals in the DOM with duplicate `id`s (`sku`, `precio`, `nombre`, `categoria_id`).

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove `Registrar movimiento` as a permanent subnav tab (`subnav-catalogo.blade.php:47-58`) and remove the duplicate second header button on `/inventario` (`inventario/index.blade.php:12-19`); remove the raw `<details>` `Stock actual y costo promedio por unidad` dump from `/compras` (`inventario/compras.blade.php:78-83`); remove the `<x-ui.table>` density bar on `/inventario` and `/inventario/movimientos`. | `resources/views/partials/subnav-catalogo.blade.php`, `resources/views/inventario/index.blade.php`, `resources/views/inventario/compras.blade.php`, `resources/views/inventario/movimientos.blade.php` |
| **DEMOTE** | Demote `Categorías` (`categorias/index.blade.php`) from a top-level subnav tab into a lightweight `"Gestionar categorías"` button/drawer inside `/productos`. In the stock movement modal, group the 9 movement types into 2 obvious top-level pills (`+ Ingresar stock` \| `− Salida / Ajuste`) with `Ingreso de mercadería` preselected, demoting `Merma / Daño / Cortesía / Vencimiento / Consumo` to a secondary reason dropdown only under `Salida / Ajuste`. Demote `Proveedores` CRUD out of the top of `/compras` into a tab/modal styled with `<x-ui.*>`. | `resources/views/partials/subnav-catalogo.blade.php`, `resources/views/productos/index.blade.php`, `resources/views/inventario/index.blade.php`, `resources/views/inventario/compras.blade.php`, `resources/views/inventario/proveedor.blade.php` |
| **SURFACE** | On `/productos`, surface each product's total available stock badge (`Stock: N` / `Bajo stock` / `Agotado`) directly on the card, plus a 1-click `+ Stock` shortcut for `@permiso('inventario.ingresar')`. On `/inventario`, make clicking the `"Productos bajo mínimo"` KPI card filter immediately to `bajo_minimo=1`, and make row action `Reponer (+)` open the lean restock modal pre-filled with that exact product & warehouse. | `resources/views/productos/index.blade.php`, `resources/views/inventario/index.blade.php` |
| **SIMPLIFY** | Consolidate `subnav-catalogo.blade.php` from **6 tabs → 4 clear tabs**: `Productos`, `Existencias`, `Compras`, `Movimientos`. Refactor `/compras` into **3 clean `<x-ui.tabs>`** (`Compras`, `Margen bruto`, `Proveedores`) using `.fc-table-responsive` and `<x-ui.combobox>` for product selection. Replace per-row N edit modals on `/productos` with a single Alpine-populated `#editar-producto` modal (matching `sedes/index.blade.php`). | `resources/views/partials/subnav-catalogo.blade.php`, `resources/views/inventario/compras.blade.php`, `resources/views/productos/index.blade.php`, `resources/views/inventario/crear-movimiento.blade.php` |

- **Affected Files:** `resources/views/partials/subnav-catalogo.blade.php`, `resources/views/productos/index.blade.php`, `resources/views/categorias/index.blade.php`, `resources/views/inventario/index.blade.php`, `resources/views/inventario/crear-movimiento.blade.php`, `resources/views/inventario/movimientos.blade.php`, `resources/views/inventario/compras.blade.php`, `resources/views/inventario/proveedor.blade.php`, `app/Http/Controllers/Web/ProductoWebController.php`.
- **Backend Orchestration:** **Minimal.** Eager-load summed stock per product in `ProductoWebController::index()` (`withSum('existencias', 'cantidad')` scoped to permitted warehouses) so `/productos` displays stock inline. All `/compras` and `/proveedores` routes remain unchanged.

---

### Area 8: Staff, Schedules & Attendance (`/personal`, `/horarios`, `/asistencia`)

1. **Visual Reference Applied:**
   - `https://cal.com/es` — Clean monochrome schedule layout (clear duration/day pills, flat 4-up attendance/no-show KPI strip, single top period filter bar, zero duplicated empty states).
   - `https://www.joinhomebase.com/employee-scheduling` — 3-button Schedule Jumpstart (`Apply template` / `Copy past week`) + inline weekly hours right under each staff name, eliminating the 18-input `/horarios` wall.
   - `https://www.deputy.com/features/scheduling-software` — Timesheet-vs-schedule mismatch exception filter for `/asistencia` instead of open 3-column inline forms on every row.
   - `https://ui.shadcn.com/examples/tasks` — Single-row staff directory toolbar + clean action column.

2. **Friction Diagnosis:**
   - **Navigation Fragmentation:** `Equipo y sedes` (`subnav-equipo.blade.php`) mixes **7 tabs** spanning daily people ops (`Personal`, `Horarios`) and physical/security setup (`Roles y permisos`, `Sedes`, `Áreas`, `Puntos de venta`, `Almacenes`), while `Asistencia del personal` sits isolated under `Operación`.
   - **`/horarios` (`personal/horarios.blade.php`, 990 lines) is the heaviest operational form in the app:** 18 inputs and 17 buttons across 4 disconnected cards (`Sede/Mes` bar, `Turnos de la sede` + `Horario puntual`, `Fechas y días`, and `Equipo` selector). On mobile (`390×844`), it stacks to `1635px`, forcing staff to scroll up and down repeatedly between templates, dates, and employees.
   - **`/asistencia` (`personal/asistencia.blade.php`):** Renders **two separate empty states** (`Resumen mensual` and `Jornadas · hora de Lima`) both showing `"Ir a Horarios"` CTAs (`2024px` mobile height); hides `Administrar terminal de esta sede` inside `<details>` inside the daily `"Mi marcación de hoy"` card; hides `Cancelar horario` inside per-row `<details>`; and renders open 3-column `Justificar` forms inline on every absent/pending card.
   - **`/personal` (`personal/index.blade.php`):** Two competing header buttons (`Nuevo colaborador` + `Invitar por correo`) confuse admins, and `asignaciones.blade.php` shows `Sede` + `Área` selectors even for single-branch gyms with 1 sede.

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove duplicate second empty state on `/asistencia` (`personal/asistencia.blade.php:327-337`—show ONE unified empty state when `$resumen->isEmpty() && $jornadas->isEmpty()`); remove `Sede` / `Área` dropdowns inside `personal/asignaciones.blade.php` when `$sedes->count() === 1` and `$areas->isEmpty()` (submit hidden default `sede_id`); remove `Ver asistencia` / `Gestionar horarios` ping-pong buttons once `Asistencia` is integrated into the `Equipo` subnav. | `resources/views/personal/asistencia.blade.php`, `resources/views/personal/asignaciones.blade.php`, `resources/views/personal/horarios.blade.php` |
| **DEMOTE** | Move `Administrar terminal de esta sede` (`personal/asistencia.blade.php:78-97`) out of the daily clock-in card into a quiet header modal trigger (`Configurar terminal`, visible only to `$gestiona`). On `/horarios`, collapse `Horario puntual` custom-time + `Guardar como turno` fields into a modal/secondary tab so the default left panel only shows saved shift templates + one simple `Periodo` selector (`Esta semana` / `Próxima semana` / `Mes` / `Personalizado`), hiding `Desde`/`Hasta` date pickers unless `Personalizado` is chosen. On `/personal`, demote `Nuevo colaborador` into a secondary link inside `Invitar por correo` (or vice-versa when email isn't configured), leaving ONE obvious header CTA. | `resources/views/personal/asistencia.blade.php`, `resources/views/personal/horarios.blade.php`, `resources/views/personal/index.blade.php` |
| **SURFACE** | On `/asistencia`, surface the sole daily action (`Marcar entrada` OR `Marcar salida`—highlighting the logical next action based on today's clock-in state) prominently at top-left, above the fold (`y < 160px`). On `/horarios`, add a **sticky compact summary & submit bar** (`"Turno Mañana · 3 personas · 18 jornadas → [Repartir]"`) so staff never scroll 1635px to confirm. Replace per-row `<details> Cancelar horario` on `/asistencia` with a direct ghost `Cancelar` button using `data-confirmar`, and replace always-expanded `Justificar` forms with a 1-click `Corregir / Justificar` button opening one shared modal. | `resources/views/personal/asistencia.blade.php`, `resources/views/personal/horarios.blade.php` |
| **SIMPLIFY** | Group `Personal`, `Horarios`, and `Asistencia` (for managers) cleanly, separating them from physical infrastructure settings (`Sedes`, `Puntos de venta`, `Almacenes`, `Roles`) in Area 9. Hide the 4 redundant filter dropdowns on `/horarios` (`Rol`, `Área`, `Alcance`) when the branch has ≤10 employees (matching `sedes/index.blade.php:26`'s smart threshold). | `resources/views/partials/subnav-equipo.blade.php`, `resources/views/personal/horarios.blade.php` |

- **Affected Files:** `resources/views/personal/index.blade.php`, `resources/views/personal/asignaciones.blade.php`, `resources/views/personal/horarios.blade.php`, `resources/views/personal/asistencia.blade.php`, `resources/views/partials/subnav-equipo.blade.php`, `resources/js/components/asistencia.js`.
- **Backend Orchestration:** **Minimal.** Pass `$yaMarcoEntradaHoy` boolean in `AsistenciaController::index()` so the primary clock-in button highlights `Marcar entrada` vs `Marcar salida` automatically (zero schema change).

---

### Area 9: Reports & Gym Settings (`/reportes/ventas`, `/sedes`, `/almacenes`, `/roles`, `/organizacion`, `/licencia`)

1. **Visual Reference Applied:**
   - `https://ui.shadcn.com/examples/dashboard` & `https://ui.shadcn.com/docs/forms` — Segmented period presets (`Últimos 7 días | Últimos 30 días | Este mes`) above clean KPI cards and clean single-column monochrome settings cards with zero upsell clutter.
   - `https://demo.mercury.com/dashboard` — Compact 3-metric strip with inline chart/table toggle.
   - `https://cal.com/es` — Flat single-row Insights toolbar (`Sede` + `Periodo` + `Exportar CSV`) and monochrome settings cards with `1px` hairline borders and zero instructional clutter.

2. **Friction Diagnosis:**
   - **Scrambled Information Architecture:** `Reporte de ventas` (an operational revenue report) is buried inside `Administración → Mi gimnasio` next to `Organización` and `Estado de licencia`, while `Sedes`, `Áreas`, `Puntos de venta`, `Almacenes`, and `Roles y permisos` sit under `Equipo y sedes`.
   - **Duplicated License UI & Upsell Banner Fatigue:** `/organizacion` (`organizacion/index.blade.php:45-92`) renders a huge `"Licencia del sistema"` card with 8 feature chips and 2 buttons, **duplicating `/licencia`** (`licencia/index.blade.php`), which repeats the same 8 chips, 3 KPIs, 6 technical metadata boxes (`ID de instalación`, `Ed25519`), and upload form (`2436–2516px` tall on mobile). Meanwhile `/sedes`, `/almacenes`, `/roles`, and `/reportes/ventas` each inject prominent amber upsell banners (`"Plan de una sola sede"`, `"Almacén único activo"`, `"Roles predeterminados activos"`, `"Desglose disponible en Plus o Profesional"`).
   - **`/reportes/ventas` (`reportes/ventas.blade.php`, `2413px` on mobile):** Lacks quick date presets (`Hoy`, `7 días`, `Este mes`), renders an SVG bar chart AND a redundant scrollable day-by-day progress-bar list directly underneath (`L157-207`), displays a 2-sentence `Cobros netos` caveat above the KPIs (`L114-124`), and uses `<x-ui.table>` without `:responsive="true"` (`L363`), causing horizontal scroll on mobile.
   - **`/roles` (`roles/index.blade.php`, `2648px` on mobile):** Shows `Todos / Predeterminados / Personalizados` filter pills even when custom roles are locked (`!$puedePersonalizar`).

3. **Concrete Action Table:**

| Action | Specific Change | Target Location |
|---|---|---|
| **REMOVE** | Remove the redundant `"Licencia del sistema"` 8-chip card from `/organizacion` (`organizacion/index.blade.php:45-92`, replace with a compact 1-row summary strip); remove the redundant scrollable day-by-day bar list under the SVG chart in `/reportes/ventas` (`reportes/ventas.blade.php:182-207`); remove full-width `"Ver licencias"` amber upsell banners from `/sedes`, `/almacenes`, and `/roles` (keep upgrade discovery inside `/licencia` & `/suscripcion`); remove the `Todos / Predeterminados / Personalizados` filter bar on `/roles` when `!$puedePersonalizar`. | `resources/views/organizacion/index.blade.php`, `resources/views/reportes/ventas.blade.php`, `resources/views/sedes/index.blade.php`, `resources/views/almacenes/index.blade.php`, `resources/views/roles/index.blade.php` |
| **DEMOTE** | Demote low-level cryptographic details (`ID de instalación`, `Número de versión`, `Emitida el`, `Ed25519`, 8 feature chips) on `/licencia` into a single collapsed `"Detalles técnicos de la licencia"` disclosure below the primary status + renewal form, cutting mobile height from `2436px` to ~`900px`. Demote `Cobros netos` explanation (`reportes/ventas.blade.php:122`) to a concise 1-line footnote. Hide the locked `"Ventas por cajero"` upsell card on `/reportes/ventas` when `empty($incluyeDetallados)`. | `resources/views/licencia/index.blade.php`, `resources/views/reportes/ventas.blade.php` |
| **SURFACE** | Surface **1-click period presets (`Hoy`, `7 días`, `Este mes`, `Mes pasado`)** in `/reportes/ventas` toolbar alongside `Sede` + `Método` + `Exportar CSV`. Add `:responsive="true"` + `data-label` / `data-primary` to the `/reportes/ventas` table (`L363`) so mobile stacks cleanly. Elevate `Reporte de ventas` out of `Mi gimnasio` settings into `Gestión` (or a dedicated `Reportes` entry in `config/navegacion.php`). | `resources/views/reportes/ventas.blade.php`, `config/navegacion.php` |
| **SIMPLIFY** | Unify Gym Configuration under one coherent `Configuración del gimnasio` structure (`Organización`, `Sedes`, `Puntos de venta`, `Almacenes`, `Roles`, `Licencia/Suscripción`) so `Equipo` only contains people ops (`Personal`, `Horarios`, `Asistencia`). Make `/organizacion` a clean single centered `max-w-2xl` settings card (Cal.com pattern). | `resources/views/organizacion/index.blade.php`, `resources/views/partials/subnav-gimnasio.blade.php`, `resources/views/partials/subnav-equipo.blade.php`, `config/navegacion.php` |

- **Affected Files:** `resources/views/reportes/ventas.blade.php`, `resources/views/organizacion/index.blade.php`, `resources/views/licencia/index.blade.php`, `resources/views/suscripcion/index.blade.php`, `resources/views/sedes/index.blade.php`, `resources/views/almacenes/index.blade.php`, `resources/views/roles/index.blade.php`, `resources/views/partials/subnav-gimnasio.blade.php`, `resources/views/partials/subnav-equipo.blade.php`, `config/navegacion.php`.
- **Backend Orchestration:** **No.** Pure Blade/config reorganization; all existing routes, `@permiso`, `@funcion`, and `modalidad` middleware remain intact.

---

## Global Priority Roadmap (Ranked Highest Daily Impact → Lowest)

Implement cleanly **one phase/area at a time**, verifying each slice before moving to the next:

| Rank | Phase / Area | Why This Priority | Backend Needed? |
|---|---|---|---|
| **0** | **Global Shell Quick Wins** (`layouts/app.blade.php`, `sidebar.blade.php`, `table.blade.php`) | Unblocks mobile above-the-fold (`y < 160px`) across all 9 areas, fixes mobile drawer flow push, removes table density chrome. | No (Frontend only) |
| **1** | **Area 4: Memberships & Plans** (`/membresias`, `/planes`) | Worst Anti-Accordion + Mega-Modal violation; hides unpaid balances and `Cobrar saldo` inside collapsed rows while mixing admin rules/promos into daily ops. | Minimal (`PlanWebController` passes `$politica`/`$promociones`) |
| **2** | **Area 5: Cash Register, Payments & Refunds** (`/caja`, `/pagos`, `/devoluciones`, `/auditoria`) | Highest money-handling error risk (4 identical `"Aaron daza, Plan Ligth (S/ 60.00)"` strings in `#nuevo-pago`, hidden pending balances, hidden shift reconciliation, raw JSON in `/auditoria`). | Minimal (`q` filter, `pago_id` preselect, named audit filters) |
| **3** | **Area 3: Members & 360 Profile** (`/socios`, `/socios/{id}`, `fc-drawer`) | Core front-desk lookup; missing `Cobrar saldo` in `fc-drawer`, mobile row truncation (`Aaro...`), clipped `Avisos` tab, 3 inconsistent renewal modals. | Minimal (`membresia_activa_id` in `$datosSocio` Blade array) |
| **4** | **Area 2: Front Desk & Access Control** (`/acceso`, `/accesos`) | Used dozens/hundreds of times daily; zero 1-click recovery buttons on `RECHAZADO` check-in banner, redundant Aforo card pushing feed down. | Minimal (`socio_id` / `membresia_id` in `ultimo_acceso` flash) |
| **5** | **Area 6: Point of Sale & Sales** (`/pos`, `/ventas`, `/ventas/{id}`) | High daily checkout velocity; dead-end when no shift is open, mobile ticket buried below 1462px catalog, `animate-pulse` violation, missing `Cobrar`/`Devolver` on `/ventas/{id}`. | Minimal (inline open-shift on POS + `volver=pos`) |
| **6** | **Area 1: Dashboard** (`/dashboard`) | Entry point for every shift; `Vista Recepcionista` doesn't simplify sidebar, non-clickable operational lists, duplicate Reception shift KPI. | No |
| **7** | **Area 7: Products, Inventory & Purchasing** (`/productos`, `/inventario`, `/compras`) | Daily/weekly restocking & purchasing; 6-tab subnav, 3 overlapping stock adjustment paths, 5-workflow `/compras` mega-page (`2178px` mobile). | Minimal (`withSum` stock on `/productos`) |
| **8** | **Area 8: Staff, Schedules & Attendance** (`/personal`, `/horarios`, `/asistencia`) | Weekly scheduling & daily clock-in; 18-input `/horarios` overload, duplicate empty states & hidden terminal `<details>` on `/asistencia`. | Minimal (`$yaMarcoEntradaHoy` flag) |
| **9** | **Area 9: Reports & Gym Settings** (`/reportes/ventas`, `/sedes`, `/almacenes`, `/roles`, `/organizacion`, `/licencia`) | Lowest daily frequency (weekly/monthly admin); missing report period presets, upsell banner fatigue, duplicated license UI (`2436px` mobile), scrambled nav grouping. | No |

---

## Implementation Guardrails Checklist (Per-Area PR Gate)
- [ ] `npm run build` passes with zero Vite/CSS errors.
- [ ] `php artisan test --no-ansi` passes with zero regressions.
- [ ] Verified live in `/browser` at `1440×900` (desktop) and `390×844` (mobile) in both Light and Dark modes (`html.dark`).
- [ ] Zero new gradients, neon accents, or `animate-pulse` utilities introduced.
- [ ] All `@permiso`, `@funcion`, and `modalidad` (`local` / `nube`) gates preserved.
