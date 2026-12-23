# FitnessCat — Backend Capabilities & Gym SaaS Improvement Roadmap

**Date:** December 22, 2026
**Scope:** Read-only audit of `Backend-FitnessCat-Laravel` (27 migrations, 59 PostgreSQL tables, dual `local` / `nube` modes) benchmarked against 5 leading gym management SaaS platforms (**PushPress**, **Wodify**, **ABC Glofox**, **Mindbody**, and **Virtuagym**).

---

## 1. Current Backend & UI Capabilities Summary

FitnessCat already has an unusually strong operational, financial, and multi-tenant foundation. Before adding new features, it is worth noting what is already built and verified in the codebase:

### 1.1 Multi-Tenant Organization & Dual Deployment (`local` / `nube`)
- **Hierarchy:** `organizaciones` → `sedes` (with per-sede `zona_horaria`, defaulting to `America/Lima`) → `areas` → `almacenes` / `puntos_venta`.
- **Tenant Isolation & Idempotency:** Models use `PerteneceAOrganizacion`, and critical mutations (membership creation, access check-ins, sales, payments, refunds, purchases) are guarded by `solicitudes_idempotentes` (`App\Support\Idempotencia`) and PostgreSQL row-level locking (`lockForUpdate()`).
- **Licensing & SaaS Contracts:** Supports both `local` (Ed25519-signed offline license files via `LicenciaFirmaService`, `licencias_locales`) and `nube` (contracts, billing periods, trial periods, grace/read-only/suspension states, and resource limits via `contratos_servicio`, `periodos_servicio`, `ofertas_comerciales`, and `funciones_oferta`).

### 1.2 3-Level Additive RBAC & SaaS Feature Gates
- **Roles & Permissions:** 8 default roles (`Propietario`, `Administrador`, `Recepcionista`, `Entrenador`, `Vendedor`, `Encargado de inventario`, `Cajero`, `Personal de cocina`) and 18 `permisos` scoped additively at Organization, Sede, or Area level (`asignaciones_roles`). Custom roles are gated behind `permisos_personalizados`.
- **SaaS Plan Feature Gates (`funciones_oferta`):** 24 feature flags across `basico`, `plus`, and `profesional` plans (`VerificarFuncionPlan` middleware and `@funcion` Blade directive).
- **Dormant / Seeded Capabilities Already in the DB:**
  - `permisos`: `rutinas.gestionar` and `pedidos.preparar` exist in the permissions table with no UI or routes yet; `socios.asignados` exists and gates `/socios` and `/membresias` access, but is not yet scoped to trainer-assigned members.
  - `funciones_oferta`: `analisis_retencion`, `rotacion_productos`, `reportes_avanzados`, `informes_turno`, and `historial_cambios` are seeded on `profesional` (and `basico`/`plus` where applicable) but have no dedicated UI views yet.

### 1.3 Members, Commercial Policies & QR Access Control
- **Members (`socios`):** Numbered per organization (`numero_socio`), contact info (`telefono`, `correo`), soft-deactivation (`desactivado_en`), deterministic QR PNG generation (`FITNESSCAT:SOCIO:{organizacion_id}:{numero_socio}` via `SocioWebController::qr`), WhatsApp QR sharing (`window.enviarQrPorWhatsApp`), and CSV bulk import (`ImportacionSocios` with preview and audit log).
- **Plans & Memberships (`planes`, `membresias`):**
  - Supports multi-period stacking, multi-branch access (`membresias_sedes`), session-limited packs (`sesiones`), off-peak time windows (`hora_inicio`, `hora_fin`), pauses (`pausas_membresia`, up to `config('fitnesscat.max_dias_pausa')` = 30 days), scheduled plan switches at renewal (`cambio_desde_id`), and date-bounded promotions (`promociones`, fixed or percentage).
  - Anti-abuse 3-day / 3-entry free trial passes (`es_prueba` + HMAC `huella_documento`, 1 every 6 months per document or member).
  - Configurable per-gym commercial policy (`PoliticaMembresias`): `tolerancia_dias`, `matricula_tras_dias` + `matricula_centimos`, `abono_minimo_porcentaje` (default 50%), and `plazo_saldo_dias` (default 7 days).
- **Real-Time Access Control (`AccesoService` & `registros_acceso`):**
  - Supports QR camera scanning (`BarcodeDetector`), USB scanner input, or member search; tracks both entry (`ocurrido_en`) and exit (`salida_en`) for live occupancy (`aforo`).
  - Automatically enforces member active status, branch authorization, pause status, off-peak hours, remaining session count, and payment compliance (`Membresia::impedimentoPago()`).

### 1.4 POS, Mixed Payments, Immutable Cash Auditing & Inventory Margin
- **Dedicated POS (`pos/index.blade.php` on `layouts/pos.blade.php`):** SKU barcode scan (`Enter`), category pill filters, live stock badges, cart management, and mixed payment splits (`pagos` linked by `grupo` UUID and `referencia`).
- **Tickets & Refunds:** Concurrency-safe per-POS ticket numbering (`series_tickets`, 58mm and 80mm print views) and partial/full payment refunds (`devoluciones`) enforced by a PostgreSQL trigger (`validar_saldo_devolucion`).
- **Cash Shift Auditing (`turnos_caja`, `movimientos_caja`, `aprobaciones_caja`, `bitacora_auditoria`):** Blind cash count on close, cash in/out/expense movements, independent two-person discrepancy approval, immutable audit log via PostgreSQL triggers, and prolonged-shift inactivity alerts (`AlertasCajaService`).
- **Inventory & Purchasing (`existencias`, `movimientos_inventario`, `proveedores`, `compras`, `detalles_compra`):** Multi-warehouse stock with `minimo` thresholds and `fecha_vencimiento`, weighted-average cost tracking (`costo_promedio_centimos`), historical COGS on sale lines, and product gross margin reporting (`CompraService::rentabilidad`).

### 1.5 Staff Scheduling, Time Clock & Background Automations
- **Staff Attendance (`AsistenciaService`, `plantillas_horario`, `jornadas_personal`, `terminales_asistencia`):** Shift templates, bulk scheduling (up to 31 days), browser-authorized sede terminals (30-day cookie), clock-in/out with lateness/absence/missing-checkout detection, and supervisor review.
- **Automated Daily Jobs (`TareasDiariasService`, `ejecuciones_tareas`, `estado_automatizaciones`):** Queue-backed scheduler (`America/Lima`) running daily membership state sync (`vigencia_membresias`), automated expiry (7-day) and inactivity (14-day) email queuing (`AvisosSociosService` + `avisos_socios`, currently simulation-ready), SaaS expiry checks, prolonged cash-shift alerts, temp cleanup, and PostgreSQL backups.

### 1.6 Existing Design System Snapshot (Baseline to Preserve)
- **Stack:** Laravel Blade + Tailwind CSS v4 (`resources/css/tokens/theme.css`) + Alpine.js + `DM Sans` / `DM Mono` (`tabular-nums`) + Material Symbols Rounded.
- **Tokens & Components:** Neutral layered surfaces (`bg-background`, `bg-surface-lowest` to `bg-surface-highest`), high-contrast `bg-brand-primary` / `text-on-brand-primary`, semantic status tokens (`success-bg/text`, `alert-bg/text`, `error-bg/text`), `rounded-card` (24px), `rounded-pill` (64px), `rounded-modal` (32px), native `<dialog class="fc-drawer">` top-layer drawers, global `Ctrl + K` command palette (`partials/paleta-busqueda.blade.php`), and reusable `<x-ui.*>` components (`card`, `stat`, `badge`, `button`, `modal`, `tabs`, `table`, `combobox`, `empty-state`, `money`, `chip-filtro`).

---

## 2. SaaS Market Research Synthesis

Live inspection of **PushPress**, **Wodify**, **ABC Glofox**, **Mindbody**, and **Virtuagym** highlights five high-leverage operational and UX patterns that directly address gaps in FitnessCat:

| Platform | Standout Operational Workflows | Key Dashboard & UX Patterns |
|---|---|---|
| **PushPress** | Guided plan creation & plan switching; automatic payment recovery; 3-click lead-to-member; Kiosk mode; Committed Club consistency rewards. | **Daily Priorities** queue (overdue payments + expiring plans upfront); billing health alert banners; clean card-based utility dashboard. |
| **Wodify** | **Wodify Retain** churn risk + milestone streaks; done-for-you missed-class / 14-day no-check-in workflows; **Kiosk+**; POS retail + membership batching. | **Unified Omnichannel Inbox** (`Email \| SMS \| In-App Chat`); Kanban Lead Board; 90-day retention gauge; split calendar/booking drawer. |
| **ABC Glofox** | Automated dunning retries + SMS/email payment links; no-show/late-cancel fee review windows; single-flow sign-up (contract + waiver + payment). | **Scannable 360° Member Profile** (photo, ID pill, tags, notes, payment/attendance timeline without tab-hopping); connected revenue/member reports. |
| **Mindbody** | **Clients at Risk** with exact *revenue on the line*; front-desk kiosk alerts for insufficient funds; automated staff substitutions; spot selection. | **Dollar-weighted churn queues**; weekly digest action feeds; kiosk exception alerting (routine check-ins stay silent, exceptions surface CTAs). |
| **Virtuagym** | Automated intake questionnaires + digital e-sign contracts; credit-pack auto-deduction; **Retention Planner** health scores; 25+ access hardware hooks. | **Retention Risk Distribution Bar** (`Medium risk %` vs `Low risk %`); contract status dots & avatar chips; mouse/touch signature pad modal. |

---

## 3. Prioritized Feature & UX Improvements

### Prioritization Matrix

| # | Improvement | Tier | Backend Readiness | Primary Impact |
|---|---|---|---|---|
| 1 | Actionable "Daily Priorities" Dashboard & POS Preview Fix | Tier 1 | Works as-is | Fixes hidden alerts & broken POS button; surfaces daily actions |
| 2 | Contextual Rejection Recovery & Live Occupancy Checkout (`/acceso`) | Tier 1 | Works as-is | Turns check-in denials into instant renewals/collections |
| 3 | One-Step "Renew + Collect Payment" & Pending-Balance Filter | Tier 1 | Works as-is (minor controller orchestration) | Eliminates 2-screen hop between `/membresias` and `/pagos` |
| 4 | True 360° Member Profile & Enriched Quick-Drawer (`/socios`) | Tier 1 | Works as-is | Surfaces payments, sessions, hours, and visit frequency in one view |
| 5 | Unified Gym Revenue, Retention & Turnover Analytics | Tier 1 | Works as-is (new read-only queries) | Includes membership revenue in reports; activates `profesional` gates |
| 6 | Centralized Retention Outreach Queue & WhatsApp Templates | Tier 1 | Works as-is (optional light schema for logs) | Turns simulated email alerts into actionable LATAM WhatsApp outreach |
| 7 | Distraction-Free Kiosk Mode (QR Check-In & Staff Clock-In) | Tier 2 | Works as-is (Member) / Minor schema (Staff PIN) | Continuous camera/USB scanning without page reloads |
| 8 | Member Tags, Medical/Injury Flags, Notes & Digital Waivers | Tier 2 | Requires API/schema changes | Liability protection & instant coach/front-desk context |
| 9 | Mini-CRM Lead Pipeline & Trial-Pass Conversion Funnel | Tier 2 | Requires API/schema changes | Captures walk-ins/leads and converts them to 3-day trial passes |
| 10 | Group Class Scheduling, Room Capacity & Waitlists | Tier 2 | Requires API/schema changes | Unlocks boutique studios & connects `areas` + `sesiones` |
| 11 | Trainer-Assigned Roster, Workout Routines & Progress Tracking | Tier 3 | Requires API/schema changes | Activates dormant `rutinas.gestionar` & `socios.asignados` |
| 12 | Lightweight Member Self-Service Portal & Payment Links | Tier 3 | Requires API/schema + Phase 8D gateway | Self-service QR pass, streak, and 2-tap overdue payment |

---

### Tier 1: High-Impact Quick Wins (Works With Current Backend As-Is)

#### 1. Actionable "Daily Priorities" Dashboard & Removal of Broken POS Preview Modal
- **Inspired by:** PushPress (*Daily Priorities* queue), Mindbody (*Clients at Risk* with revenue on the line), and Glofox (*Money Owed / Expiring* cards).
- **The Problem It Solves:**
  1. In `resources/views/dashboard.blade.php` (lines 150–196), `@funcion('bajo_inventario')` replaces the **"Membresías por vencer (7 días)"** card with "Productos bajo mínimo", completely hiding expiring memberships from Plus and Profesional gyms on the main dashboard.
  2. The **"Abrir Caja POS"** button in both Admin and Reception dashboards opens `#caja-pos`, which is a static preview calculator (`Cerrar vista previa`) that cannot submit a sale—confusing staff who expect to sell or open a shift.
  3. Members with overdue balances (`saldo_centimos > 0` / `bloqueo_saldo_desde`) and inactive members (14+ days without check-in) are invisible on the dashboard even though the database already tracks them.
- **Backend Readiness:** **Works with current backend as-is.** `DashboardService::resumenWeb()` already queries `membresias_por_vencer` and `AccesoService::aforo()` already computes live occupancy. Adding `membresiasConSaldo()` (via `Membresia::conSaldo(true)`) and `sociosInactivos()` (reusing `AvisosSociosService` criteria) requires only read-only queries in `DashboardService`.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Replace the `#caja-pos` preview modal trigger on `dashboard.blade.php` with a direct link to `route('pos.index')` when a shift is open, or `route('caja.index')` when `turno_abierto_actual` is `null`.
  - Keep the 4-column `<x-ui.stat>` grid, and add live `Aforo actual` to the `Accesos hoy` stat `detalle` (`"{$aforo['total']} presentes ahora"`).
  - Replace the single left-hand card with a **Daily Priorities** `<x-ui.card>` using `<x-ui.tabs>` (`Por vencer (7d)`, `Saldos pendientes`, `Inactivos 14d+`, and `Bajo mínimo` when `@funcion('bajo_inventario')` is active), displaying each member row with `<x-ui.money>` for revenue at stake and a 1-click pill link to `route('socios.show', $id)` or `route('pagos.index')`.

#### 2. Contextual Rejection Recovery & Live Occupancy Checkout on `/acceso`
- **Inspired by:** Mindbody (*Front Desk Check-in App* exception alerts) and PushPress (*Staff App Kiosk Mode*).
- **The Problem It Solves:**
  - In `resources/views/acceso/index.blade.php`, when a member scan returns `RECHAZADO` (e.g., `Sin membresía vigente`, `Saldo vencido de la membresía`, `Falta el primer abono de la membresía`, `Membresía pausada`), the large `bg-error-bg` banner displays the reason but offers **zero action buttons**, forcing receptionists to manually search for the member in `/socios` or `/pagos`.
  - When a scan returns `PERMITIDO`, the banner does not warn if the member is on their last 1–2 sessions (`sesiones`) or last 3 days of validity.
  - The `Aforo de hoy` box shows total counts per sede but does not list who is currently inside (`salida_en IS NULL`), making manual check-out (`tipo=salida`) cumbersome.
- **Backend Readiness:** **Works with current backend as-is.** `AccesoWebController::registrar()` already loads `Socio` and `Membresia` (`conSaldo()`) inside `AccesoService::registrar()`. It only needs to include `socio_id`, `membresia_id`, `saldo_centimos`, `sesiones_restantes`, and `dias_restantes` in the `ultimo_acceso` session flash, and pass the active `salida_en IS NULL` rows to `acceso/index.blade.php`.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Inside the `bg-error-bg` `RECHAZADO` card on `acceso/index.blade.php`, add contextual `<x-ui.button>` pills on the right: `Ver ficha` (`route('socios.show')`), `Cobrar saldo` (`route('pagos.index')`, when `motivo` is payment-related), or `Renovar` (`route('membresias.index')`).
  - Inside the `bg-success-bg` `PERMITIDO` card, render `<x-ui.badge tono="ambar">` chips when `dias_restantes <= 3` or `sesiones_restantes <= 2`.
  - Expand the `Aforo de hoy` `rounded-card bg-surface-lowest` block with a collapsible list of currently checked-in members, each with a `Registrar salida` pill form posting directly to `route('acceso.registrar')` with `tipo=salida`.

#### 3. One-Step "Renew + Collect Payment" Flow & Pending-Balance Filter
- **Inspired by:** Glofox & PushPress (single-flow membership assignment + payment capture) and Wodify (overdue invoice visibility).
- **The Problem It Solves:**
  - Selling or renewing a membership currently requires two disconnected steps across two modules: creating the membership in `/membresias` (`membresias.store`) or `/socios/{id}` (`renovar-ficha`), then navigating to `/pagos` and selecting the member from a flat 50-item `<select>` dropdown (`membresiasPendientes`).
  - `resources/views/membresias/index.blade.php` has filter pills for `Vigentes`, `Por vencer (7d)`, `Pausadas`, `Programadas`, `Vencidas`, `Canceladas`, and `Todas`, but **no filter for memberships with unpaid balances**, even though `Membresia::scopeConSaldo(true)` already exists.
  - The `renovar-ficha` modal in `socios/show.blade.php` lacks promotions (`promociones`), custom start date, and multi-branch checkboxes (`sede_ids[]`) that exist in `membresias/index.blade.php`.
- **Backend Readiness:** **Works mostly as-is (minor controller orchestration).** `MembresiaService::registrar()` and `PagoService::cobrar()` already exist and share idempotency patterns. `MembresiaWebController::index()` already calls `Membresia::conSaldo()` and only needs an `elseif ($estado === 'por_cobrar')` branch using `conSaldo(true)`. `MembresiaWebController::store()` can optionally invoke `PagoService::cobrar()` inside a transaction when a cash shift is open and payment fields are submitted.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add a `Por cobrar` pill to the filter bar in `membresias/index.blade.php`.
  - On expanded membership rows where `$m->saldo_centimos > 0`, add a `Cobrar saldo` pill button that pre-selects `membresia:{id}` in `/pagos` or opens an inline payment modal reusing `@include('partials.medios-pago')`.
  - Inside `#nueva-membresia` and `#renovar-ficha` (`<x-ui.modal>`), add an optional collapsible `"Cobrar abono / total ahora"` section (shown when a cash shift is open) reusing `@include('partials.medios-pago')`, and unify `renovar-ficha` with `promociones` and `sede_ids[]`.

#### 4. True 360° Member Profile & Enriched Quick-Drawer (`/socios` & `/socios/{id}`)
- **Inspired by:** ABC Glofox (*Scannable 360° Member Profile*) and Virtuagym (*Contract & Credit Inspector*).
- **The Problem It Solves:**
  - `resources/views/socios/show.blade.php` has 4 tabs (`Resumen y Carnet QR`, `Historial de membresías`, `Historial de accesos`, `Avisos`) but omits the member's **financial history** (membership payments, partial installments, pending balances, and POS retail purchases) even though `pagos` and `ventas` already link to `socio_id` and `membresia_id`.
  - The `Resumen` tab does not show remaining sessions (`sesiones - entradas_count`), off-peak schedule window (`hora_inicio–hora_fin`), pending balance (`saldo_centimos`), or 30-day attendance frequency / days since last visit.
  - Staff cannot pause a membership from `socios/show.blade.php` (they must go to `/membresias`), and `/socios` (`socios/index.blade.php`) lacks quick filters for `Por vencer (7d)`, `Con saldo pendiente`, or `Inactivos (14d+)`.
- **Backend Readiness:** **Works with current backend as-is.** `Socio` already has `membresias()`, `registrosAcceso()`, and `pagos` / `ventas` are queryable by `socio_id` and `membresia_id`. `SocioWebController::show()` and `index()` only need to eager-load these counts/sums.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add a 5th tab `Pagos y compras` to `<x-ui.tabs>` in `socios/show.blade.php` listing chronological membership payments, refunds, and POS tickets with `<x-ui.money>` and `<x-ui.badge>`.
  - In Band 1 & Band 2 of `socios/show.blade.php`, display session progress (`X / Y sesiones`), schedule hours (`06:00–14:00`), pending balance (`Saldo: S/ X`), and `Visitas (30d)` / `Días sin asistir` badges, plus a `Pausar` modal trigger alongside `Renovar membresía`.
  - Add `Por vencer (7d)`, `Con saldo`, and `Sin asistir (14d+)` options to the `vigencia` filter in `socios/index.blade.php`, and surface pending balance + last visit date inside the existing `<dialog class="fc-drawer">` quick-drawer.

#### 5. Unified Gym Revenue, Retention & Inventory Turnover Analytics (Activating Seeded Profesional Plan Gates)
- **Inspired by:** Glofox (*Connected Revenue & Member Reports*), Wodify (*90-Day Retention Gauge*), and Virtuagym (*Retention Risk Distribution Bar*).
- **The Problem It Solves:**
  - `ReporteVentasService` and `resources/views/reportes/ventas.blade.php` currently report **only retail POS `ventas`**—completely excluding membership `pagos` (which represent the majority of a gym's revenue).
  - Several `funciones_oferta` flags already seeded in PostgreSQL (`analisis_retencion`, `rotacion_productos`, `reportes_avanzados`) have no UI or service backing.
  - `existencias.fecha_vencimiento` is displayed in `/inventario` but has no expiring-soon filter/alert, and `planes/index.blade.php` cards do not display configured `sesiones` or `hora_inicio`/`hora_fin` limits.
- **Backend Readiness:** **Works with current backend as-is (new read-only service queries).** All source data exists in `pagos`, `devoluciones`, `membresias`, `registros_acceso`, `existencias`, and `CompraService::rentabilidad()`.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Evolve `reportes/ventas.blade.php` (keeping the same route and `subnav-gimnasio`) using `<x-ui.tabs>`:
    1. `Resumen financiero`: Split `Ingresos por membresías` vs `Ingresos por POS / productos` + net totals by payment method.
    2. `Retención y asistencia` (gated by `@funcion('analisis_retencion')`): Virtuagym-style horizontal risk-distribution bar (`bg-success-bg` active/regular, `bg-alert-bg` 7–13d inactive, `bg-error-bg` 14d+ inactive), 30-day projected renewal revenue, 3-day trial pass conversion rate (`es_prueba` → paid membership), and peak check-in hours using the exact inline SVG bar chart pattern already in `reportes/ventas.blade.php`.
    3. `Rotación e inventario` (gated by `@funcion('rotacion_productos')`): Surface `CompraService::rentabilidad()` gross margin table, slow-moving stock, and products expiring within 30 days (`existencias.fecha_vencimiento`).
  - Add session count and time-window pills (`12 sesiones`, `06:00–14:00`) to `planes/index.blade.php` cards.

#### 6. Centralized Retention Outreach Queue & One-Click WhatsApp Templates
- **Inspired by:** Wodify (*Automated Workflows: 14-Days No Check-In & Renewal*), Glofox (*Win-Back Segments*), and PushPress (*Grow Multi-Channel Follow-Up*).
- **The Problem It Solves:**
  - `AvisosSociosService` and `avisos_socios` only support email (`correo`), are currently in simulation mode (`FITNESSCAT_AVISOS_SOCIOS_ENVIAR=false`), and are buried per-member inside the 4th tab of `socios/show.blade.php`.
  - In LATAM gyms, many members do not check email or lack a valid email address (`$sinCorreo` counter in `AvisosSociosService`), whereas WhatsApp (`telefono`) is the primary communication channel.
- **Backend Readiness:** **Works as-is for manual WhatsApp outreach** using existing `Socio` (`telefono`), `Membresia`, `registros_acceso`, and `avisos_socios`. *(Optional minor schema addition: add `canal`, `contactado_por`, and `nota` columns to `avisos_socios` or a lightweight `seguimientos_socios` table to log manual WhatsApp contacts and prevent duplicate outreach by different receptionists.)*
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add a `Seguimiento` tab to `partials/subnav-socios.blade.php` (`route('socios.seguimiento')`).
  - Render segmented pill filters (`Por vencer 7d`, `Inactivos 14d+`, `Saldo vencido`, `Pases de prueba por convertir`) above a compact list (`rounded-card bg-surface-lowest divide-y`).
  - Generalize `window.enviarQrPorWhatsApp` in `resources/js/app.js` into a template-driven `wa.me` launcher (`bg-success-bg text-success-text` pill button) with pre-filled, editable Spanish messages for renewal reminders, win-back check-ins, and balance reminders.

---

### Tier 2: Operational Upgrades (Targeted Schema & API Additions)

#### 7. Distraction-Free Kiosk Mode (Continuous QR Check-In & Fast Staff Clock-In)
- **Inspired by:** Mindbody (*Front Desk Class Check-in App*), Wodify (*Kiosk+*), and PushPress (*Staff App Kiosk Mode*).
- **The Problem It Solves:**
  - `/acceso` (`acceso/index.blade.php`) submits a full-page `POST` form on every scan, which reloads the page, stops the webcam `BarcodeDetector` stream, and requires clicking `Escanear con cámara` again for the next member.
  - `/asistencia` (`personal/asistencia.blade.php`) requires each staff member to log into their full account on the authorized sede browser and remember to log out—slowing shift handovers.
- **Backend Readiness:**
  - **Member Kiosk:** **Works with current backend as-is.** `AccesoWebController::registrar()` can return JSON when `expectsJson()` is true, keeping `AccesoService` unchanged.
  - **Staff Quick Clock-In:** **Requires minor schema/API addition** (nullable `pin_hash` on `personal` or QR badge lookup on `terminales_asistencia` so authorized terminals can clock in/out a staff member without full session switching, while preserving `BitacoraService` attribution).
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Reuse `resources/views/layouts/pos.blade.php` (already a distraction-free, full-screen layout without the sidebar) for `/acceso/kiosco`.
  - Keep the webcam `BarcodeDetector` stream and USB scanner `<input autofocus>` continuously active; render `PERMITIDO` (`bg-success-bg`) / `RECHAZADO` (`bg-error-bg`) feedback via Alpine with a 4-second auto-reset timer and subtle Web Audio confirmation/alert tones.

#### 8. Member Tags, Medical/Injury Flags, Staff Notes & Digital Liability Waivers
- **Inspired by:** ABC Glofox (*Custom Tags & Staff Notes on 360° Profile*) and Virtuagym (*Automated Intake Questionnaires & Mouse/Touch E-Signature Contracts*).
- **The Problem It Solves:**
  - `socios` currently stores only `numero_socio`, `nombre_completo`, `telefono`, `correo`, and `fecha_alta`. There is no way to record birthdates (birthday milestones), emergency contacts, medical/injury flags (e.g., knee injury, hypertension), staff handoff notes, or a signed liability waiver (*deslinde de responsabilidad*).
- **Backend Readiness:** **Requires API/schema changes.**
  - Add nullable columns to `socios`: `fecha_nacimiento`, `contacto_emergencia_nombre`, `contacto_emergencia_telefono`, `etiquetas` (`jsonb`), `waiver_firmado_en`, `waiver_version`.
  - Add `notas_socio` table (`organizacion_id`, `socio_id`, `personal_id`, `contenido`, `es_alerta`, `creado_en`) and CRUD endpoints under `SocioController` / `SocioWebController`.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Render `etiquetas` and pinned `es_alerta` notes as compact semantic `<x-ui.badge>` chips (`tono="ambar"` or `tono="rojo"`) in `socios/show.blade.php`, the `fc-drawer` in `socios/index.blade.php`, and the `PERMITIDO` check-in banner on `/acceso`.
  - Add a `Firmar deslinde` `<x-ui.modal>` on `socios/show.blade.php` with a lightweight HTML5 `<canvas>` signature pad (touch + mouse) matching `rounded-2xl border-surface-high bg-surface-low`.

#### 9. Mini-CRM Lead Pipeline & Trial-Pass Conversion Funnel
- **Inspired by:** Wodify (*Customizable Lead Board*), PushPress (*Grow Live Sales Pipeline*), and Glofox (*Lead Capture & Conversion Funnel*).
- **The Problem It Solves:**
  - Walk-in inquiries, Instagram/WhatsApp leads, and trial prospects currently have nowhere to live until they become full `socios`, causing lost follow-ups and no visibility into lead-to-member conversion rates.
- **Backend Readiness:** **Requires API/schema changes.**
  - Add `prospectos` table (`organizacion_id`, `sede_id`, `asignado_a_personal_id`, `nombre`, `telefono`, `correo`, `origen`, `estado` [`nuevo`, `contactado`, `visita_agendada`, `prueba_activa`, `convertido`, `perdido`], `interes_plan_id`, `proximo_seguimiento_en`, `notas`, `socio_id` nullable) + endpoints to create, move stage, and convert to `Socio` (optionally issuing an `es_prueba` 3-day pass in one step).
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add a `Prospectos` sub-tab under `partials/subnav-socios.blade.php`.
  - Support a toggleable view: a compact `<x-ui.table>` list or a horizontal Kanban board where each stage column is a `rounded-card bg-surface-low` container holding `rounded-2xl bg-surface-lowest` lead cards with 1-click `WhatsApp`, `Pase 3d`, and `Convertir a socio` pill actions.

#### 10. Group Class Scheduling, Room Capacity & Automatic Waitlists
- **Inspired by:** Wodify (*Split Calendar & Appointment Drawer*), PushPress (*Automatic Waitlists*), and Virtuagym (*Timetables & Room Capacity*).
- **The Problem It Solves:**
  - FitnessCat models `areas` (rooms/zones), `Entrenador` staff, and session-limited `membresias.sesiones`, but has no class timetable, capacity limits, member bookings, or waitlists—limiting adoption for CrossFit boxes, functional training, spinning, or yoga studios.
- **Backend Readiness:** **Requires API/schema changes.**
  - Add `tipos_clase` (name, duration, default capacity), `sesiones_clase` (`organizacion_id`, `sede_id`, `area_id`, `entrenador_personal_id`, `tipo_clase_id`, `inicio`, `fin`, `capacidad`, `cancelada_en`), and `reservas_clase` (`sesion_clase_id`, `socio_id`, `membresia_id`, `estado` [`confirmada`, `espera`, `asistio`, `no_show`, `cancelada`], `posicion_espera`), with automatic waitlist promotion on cancellation and optional session deduction upon check-in.
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add `Clases` under `Operación` in `config/navegacion.php`.
  - Use a horizontal pill day-strip selector (`bg-brand-primary` for active day) over a clean schedule list showing `area`, coach avatar chip, and a `rounded-pill` capacity bar (`14/16 cupos`). Clicking a class opens a `<dialog class="fc-drawer">` roster with one-tap `Asistió` / `No-show` toggles.

---

### Tier 3: Strategic Ecosystem Differentiators

#### 11. Trainer-Assigned Roster, Workout Routines & Progress Tracking (Activating `rutinas.gestionar` & `socios.asignados`)
- **Inspired by:** Virtuagym (*Custom Workout Builders & Progress Tracking*) and Wodify (*Performance Tracking*).
- **The Problem It Solves:**
  - The database already seeds `rutinas.gestionar` and `socios.asignados` for the `Entrenador` role, yet trainers currently have no assigned-member filter, routine builder, or body-measurement log.
- **Backend Readiness:** **Requires API/schema changes.**
  - Add `socio_entrenador` (scoping `socios.asignados` queries when the user lacks `socios.registrar`), `rutinas` + `ejercicios_rutina`, and `mediciones_socio` (weight, body fat %, notes, date).
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Add a `Rutina y progreso` tab to `socios/show.blade.php` (visible with `rutinas.gestionar`) featuring clean exercise blocks (`rounded-2xl bg-surface-low`), measurement history, and a `Enviar rutina por WhatsApp` pill button.

#### 12. Lightweight Member Self-Service Portal & Payment Links (Bridging Paused Phase 8D)
- **Inspired by:** PushPress (*Members App & Payment Collection Pages*), Glofox (*2-Tap Payment Links*), and Wodify (*Self-Service Holds & Overdue Payment*).
- **The Problem It Solves:**
  - Members currently depend on receptionists to share their QR image via WhatsApp and cannot view their remaining days/sessions, attendance streak, or settle overdue balances remotely.
- **Backend Readiness:** **Requires API/schema + payment gateway integration.**
  - Add signed/tokenized member portal routes (`/mi-carnet/{token}`) and `enlaces_pago` (tying into `docs/plan-pasarela-saas-8D.md` once a LATAM gateway such as Mercado Pago, Culqi, or Niubiz is selected).
- **How to Adapt Into Our Existing UI (Without Changing the Design System):**
  - Reuse `resources/views/layouts/guest.blade.php` with `rounded-card bg-surface-lowest` mobile cards to display the member's live QR code, remaining days/sessions progress bar, attendance streak badge, and a 1-tap `Pagar saldo pendiente` button.

---

## 4. Recommended Phased Rollout

1. **Wave 1 — Zero-Schema UX & Revenue Wins (Items #1–#6):** Ship immediately on the existing PostgreSQL schema. Fixes the dashboard blind spots, broken POS preview button, check-in rejection dead-ends, 2-step payment friction, incomplete sales reports, and activates WhatsApp retention outreach.
2. **Wave 2 — Front-Desk & Studio Operations (Items #7–#10):** Incremental migrations for kiosk staff PINs, member tags/waivers, CRM lead pipeline, and group class scheduling + waitlists.
3. **Wave 3 — Coaching & Member Ecosystem (Items #11–#12):** Activate `Entrenador` routines/measurements and launch the mobile member self-service portal alongside Phase 8D payment links.
