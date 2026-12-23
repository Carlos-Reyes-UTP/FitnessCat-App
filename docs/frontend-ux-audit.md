# FitnessCat — Frontend Visual, Accessibility & UX Audit

**Date:** December 22, 2026
**Scope:** Read-only baseline audit of `Backend-FitnessCat-Laravel` (`resources/css/tokens/theme.css`, `app.css`, `controls.css`, layouts, Blade views, `<x-ui.*>` components, Alpine.js modules, `config/navegacion.php`) paired with a live `/browser` audit on `http://localhost:8000`.

---

## Audit Coverage & Baseline Strengths

- **Viewports & Modes Tested Live:** Desktop (`1440×900`), Tablet (`768×1024`), Mobile (`390×844`), in Light Mode and Dark Mode (`html.dark`).
- **Screens & Flows Audited:** `/login`, `/dashboard` (Admin & Reception views, `#checkin-qr`, `#caja-pos`), `/acceso`, `/accesos`, `/socios` (list + `<dialog class="fc-drawer">`), `/socios/{id}` (all 4 tabs + `#editar-socio` / `#renovar-ficha`), `/membresias` (filters, expandable rows, disclosures, `#nueva-membresia` + `<x-ui.combobox>`), `/pagos` (filters, list, `#nuevo-pago` + `Dividir pago`), `/pos` (full-screen layout, catalog, cart, dark mode), `/caja` (header, open shifts, history, `#abrir-turno`), plus global `Ctrl + K` command palette (`paleta-busqueda`), mobile sidebar toggle (`menuAbierto`), and dark-mode toggle (`Cambiar tema`).
- **Visual Reference Benchmark:** Inspected 6 minimalist SaaS UI showcases via `/browser` (`ui.shadcn.com`, `linear.app`, `stripe.com` / `checkout.stripe.dev`, `cal.com`, `pushpress.com`, and `squareup.com`) to extract concrete, non-ornamental UI micro-patterns compatible with FitnessCat's neutral design system.
- **Strengths Observed (Baseline to Preserve):**
  - **Zero horizontal page overflow** (`scrollWidth <= innerWidth`) across `390px`, `768px`, and `1440px` on every audited screen.
  - **Strong `<x-ui.combobox>` WAI-ARIA implementation:** `role="combobox"`, `aria-autocomplete="list"`, `aria-controls`, `aria-expanded`, `aria-activedescendant`, `role="listbox"` / `role="option"`, two-step `Escape` dismissal, and focus restoration.
  - **Native `<dialog>` modals and `fc-drawer`:** Clean `Escape` and backdrop-click dismissal, `overscroll-behavior: contain` scroll containment, and `prefers-reduced-motion` support.
  - **Crisp `:focus-visible` outlines** on `<x-ui.button>` and interactive rows, paired with clean `DM Sans` / `DM Mono` (`tabular-nums`) typography and neutral surface layering.

---

## Summary Matrix

| # | Severity | Title | Pillar(s) | Primary Screen(s) |
|---|---|---|---|---|
| 1 | **Critical** | Dead-End POS Preview Modal (`#caja-pos`) on Dashboard | Workflow, Usability | `/dashboard` |
| 2 | **Critical** | Unit Mismatch in Membership Promotions (`céntimos`) | Usability, Error Prevention | `/membresias` |
| 3 | **Critical** | Blank QR Image in `fc-drawer` & Conflicting Status | Visual Bug, Usability | `/socios`, `/socios/{id}` |
| 4 | **Critical** | Command Palette (`Ctrl + K`) Lacks Focus Trap & Mobile Trigger | Accessibility | Global (`paleta-busqueda`) |
| 5 | **Critical** | WCAG 2.1 AA Contrast Failures & Dark Mode Disabled States | Accessibility | Global (`theme.css`, `/login`, `/pos`) |
| 6 | **High** | Missing Landmarks, Broken Heading Hierarchy & Multiple `<h1>`s | Accessibility | Global (`app.blade.php`, `modal`, `/pos`, `/login`) |
| 7 | **High** | Duplicate Form Input `id` Collisions Across Modals & Rows | Accessibility | `/membresias`, `/caja`, `/socios`, `/socios/{id}` |
| 8 | **High** | Missing Labels & WAI-ARIA States on Filters, Tabs, Radios & Toggles | Accessibility | `/socios/{id}`, `/acceso`, `/accesos`, `/pagos`, `/caja` |
| 9 | **High** | High-Friction Payment & Shift Flows | Workflow, Usability | `/socios/{id}`, `/membresias`, `/pagos`, `/caja` |
| 10 | **High** | Tablet (`768px`) Dashboard Cramping & Mobile `/login` Fold | Visual Polish, Responsiveness | `/dashboard`, `/login` |
| 11 | **High** | `/login` Tab Order, Undersized Targets & Misleading Secondary CTA | Accessibility, Usability | `/login` |
| 12 | **High** | `/acceso` Autofocus Loss, Unstyled Radios & Missing Submit Lock | Workflow, Consistency | `/acceso`, `/dashboard` |
| 13 | **Medium** | `/caja` Header Button Split, Shift Pill Wrap & Metric Crowding | Visual Polish | `/caja` |
| 14 | **Medium** | Design-System Deviations in Disclosures, Inputs, Banners & Actions | Consistency, Usability | `/membresias`, `/pagos`, `/socios`, `app.blade.php` |
| 15 | **Medium** | Tight Touch Targets, Wrapping Profile Tabs & Split Currency | Usability, Visual Polish | `/socios`, `/socios/{id}`, `/membresias` |
| 16 | **Medium** | Reception View Misaligned Empty States & Unrelated KPI Sub-Badge | Visual Polish, Intuitiveness | `/dashboard` |
| 17 | **Medium** | `<x-ui.table>` Mobile Card Stacking & Empty-State Cursor Polish | Responsiveness, Polish | `/accesos`, `table.blade.php` |
| 18 | **Medium** | Duplicate `contentinfo` Landmarks & Aborted Combobox Fetch | Accessibility, Network | `/pos`, `/socios`, `combobox.js` |

---

## Critical Findings

### 1. Dead-End POS Preview Modal (`#caja-pos`) on Dashboard
- **Screen / File(s) affected:** `/dashboard` — `resources/views/dashboard.blade.php`, `app/Http/Controllers/Web/DashboardWebController.php`
- **What is wrong:** The header CTA `Abrir Caja POS` (in both Admin and Reception views) opens `#caja-pos` (`Calculadora rápida de ticket`), which lets staff add products to a temporary Alpine cart and computes a total, but has **no submit/charge button**—only `Cerrar vista previa` (`248×44 px`). Front-desk staff expecting to ring up a sale hit a dead end instead of reaching `/pos`.
- **Concrete fix:** Replace the `#caja-pos` modal trigger with a direct navigation button to `route('pos.index')` when `$resumen['turno_abierto_actual']` is present (or `route('caja.index')` when no cash shift is open), and remove the non-functional `#caja-pos` preview modal and its `$productosRapidos` query.
- **Design-system compliance:** Reuse `<x-ui.button variant="secondary" :href="route('pos.index')">` (`rounded-pill bg-surface-container text-default-font`).

### 2. Unit Mismatch in Membership Promotions (`Importe fijo en céntimos`)
- **Screen / File(s) affected:** `/membresias` — `resources/views/membresias/promociones.blade.php`, `app/Http/Controllers/PromocionController.php`
- **What is wrong:** Directly below `Matrícula por reingreso (S/)` (which accepts Soles with `step="0.01"`), the `Promociones por plan` form asks staff to choose `Importe fijo en céntimos` and enter `Valor en % o céntimos`. Entering a S/ 15.00 discount requires typing `1500`—inconsistent with every other monetary field in the app (`planes`, `politica`, `pagos`, `caja`, `compras`) and prone to 100× pricing mistakes.
- **Concrete fix:** Accept fixed discounts in Soles (`step="0.01"`, `min="0.01"`) with Alpine dynamically toggling the label/hint between `Porcentaje (%)` and `Importe fijo (S/)`, and convert Soles to centimos server-side in `PromocionController` (matching `PoliticaMembresiasController` and `PlanWebController`).
- **Design-system compliance:** Keep `<x-ui.select>` and `<x-ui.input>` with dynamic hint text in `text-caption font-caption text-subtext-color`.

### 3. Blank QR Image in Member Quick-Drawer (`fc-drawer`) & Conflicting Membership Status
- **Screen / File(s) affected:** `/socios`, `/socios/{id}` — `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php`
- **What is wrong:** In the live audit, `img[alt="Carnet QR"]` (`112×112 px`) inside `<dialog class="fc-drawer">` rendered as a **blank white rectangle** at both `1440px` and `390px`, even though the exact same `/socios/{id}/qr` URL rendered cleanly on `/socios/{id}`. Because the `<img>` mounts on initial page load with `socioActivo === null` (`:src="undefined"`), browsers can fail to re-paint or keep a stale broken image state when opened. Additionally, members with unpaid balances show green `Vigente` on `/socios` and inside `fc-drawer`, while `/socios/{id}` warns `Ingreso pendiente del primer abono`.
- **Concrete fix:** Wrap the drawer QR `<img>` in `<template x-if="socioActivo?.qr_url">` with explicit `width="112" height="112"`, and include `saldo_centimos` / `impedimento_pago` in `$datosSocio` so the drawer displays an amber `Saldo pendiente` badge whenever access is payment-blocked.
- **Design-system compliance:** Reuse `<x-ui.badge tono="ambar">` (`bg-alert-bg text-alert-text`) and the existing `rounded-xl bg-white p-1.5` QR frame inside `fc-drawer`.

### 4. Command Palette (`Ctrl + K`) Lacks Focus Trap, Return Focus & Mobile Access
- **Screen / File(s) affected:** Global — `resources/views/partials/paleta-busqueda.blade.php`, `resources/js/components/paleta.js`, `resources/views/partials/sidebar.blade.php`
- **What is wrong:** The palette is rendered as a `<div>` overlay rather than a native `<dialog>`. At `768×1024`, pressing `Tab` inside the open palette escaped on the 2nd press into background `<aside>` links (`FitnessCat`, `Buscar…`, `Dashboard`); `Escape` closed it without returning focus to the opener; and the results list lacks `role="listbox"`, `role="option"`, and `aria-activedescendant`. At `390×844`, the `Buscar… Ctrl K` button is hidden inside the collapsed mobile drawer (`menuAbierto`) and still displays the desktop `Ctrl K` keycap hint.
- **Concrete fix:** Convert the palette wrapper to a native `<dialog>` (matching `<x-ui.modal>` for automatic top-layer focus trapping and `Escape` handling), save and restore `document.activeElement` on close, add `role="listbox"` / `role="option"` / `aria-activedescendant` to the results, hide `<kbd>Ctrl K</kbd>` on mobile (`mobile:hidden`), and add a visible icon-only search trigger (`40×40 px`, `aria-label="Buscar"`) next to `Alternar menú` in `sidebar.blade.php`.
- **Design-system compliance:** Reuse `.fc-modal`, `rounded-modal bg-surface-lowest`, and `<x-ui.icon name="search" />`.

### 5. WCAG 2.1 AA Contrast Failures: Subtext Tokens, `#a3a3a3` Placeholders & Dark Mode Disabled States
- **Screen / File(s) affected:** Global — `resources/css/tokens/theme.css`, `resources/views/components/ui/input.blade.php`, `resources/views/dashboard.blade.php`, `resources/views/auth/login.blade.php`, `resources/views/pos/index.blade.php`, `resources/views/partials/sidebar.blade.php`
- **What is wrong:**
  - Light-mode `--color-subtext-color` (`rgb(117 119 126)`) measures **4.11:1** on `bg-surface-low` (`rgb(245 243 246)`) and **3.90:1** on `bg-surface-container` (`rgb(239 237 240)`), failing the WCAG 2.1 AA 4.5:1 requirement for 12px/14px text.
  - Hardcoded `placeholder:text-[#a3a3a3]` (in `input.blade.php`, `login.blade.php`, `dashboard.blade.php`) measures **~2.31:1** on `bg-surface-low`.
  - In Dark Mode (`html.dark`), `--color-subtext-color` (`rgb(142 145 143)`) drops to **3.79:1** on `surface-high`; the sidebar `Buscar… Ctrl K` button blends into the sidebar without a border; `Ver planes de FitnessCat` on `/login` loses its pill contrast; and disabled primary buttons on `/pos` (`disabled:opacity-50` over `rgb(168 199 250)`) render with low contrast that looks semi-active.
- **Concrete fix:** Calibrate `--color-subtext-color` to `rgb(97 99 106)` in light mode (≥ 5.4:1 on `surface-low` / `surface-container`) and `rgb(163 166 164)` in `.dark` (≥ 5.2:1 on `surface-high`); replace all `placeholder:text-[#a3a3a3]` with `placeholder:text-subtext-color`; add `border border-solid border-surface-high` to the sidebar search button and `/login` pill; and style disabled primary buttons with `disabled:bg-surface-high disabled:text-subtext-color disabled:opacity-100`.
- **Design-system compliance:** Pure neutral-gray calibration within `theme.css` tokens—preserves the exact monochrome minimalist aesthetic.

---

## High Findings

### 6. Missing Landmarks, Broken Heading Hierarchy & Multiple `<h1>` Tags
- **Screen / File(s) affected:** Global — `resources/views/layouts/app.blade.php`, `resources/views/partials/sidebar.blade.php`, `resources/views/partials/subnav-*.blade.php`, `resources/views/components/ui/modal.blade.php`, `resources/views/socios/index.blade.php`, `resources/views/pos/index.blade.php`, `resources/views/auth/login.blade.php`
- **What is wrong:**
  - Authenticated pages have `0` `<nav>` landmarks and no Skip-to-Content link; `/login` has `0` landmarks (`main: 0, header: 0, footer: 0, nav: 0, aside: 0`) and places `<h2>` (`Cada rutina nace de un buen control`) before `<h1>` (`Iniciar sesión`).
  - `<x-ui.modal>` and `fc-drawer` render `<h1>` for dialog titles, producing 2–4 `<h1>` tags per page (`/dashboard`: 4, `/socios`: 4, `/caja`: 4).
  - `/pos` has **no `<h1>`** (`h1: []`; first heading is `<h2> Ticket de venta`).
  - Section headings (`Aforo de hoy`, `Historial de turnos`, `Membresías por vencer`) are rendered as `<p>` or `<span>` instead of `<h2>`.
- **Concrete fix:** Add an `sr-only focus:not-sr-only` skip link (`Saltar al contenido`) in `app.blade.php` targeting `<main id="contenido-principal">`; wrap sidebar link groups in `<nav aria-label="Navegación principal">` and `subnav-*.blade.php` in `<nav aria-label="Secciones del módulo">`; wrap `/login` in `<main>` and change the hero headline from `<h2>` to `<p>`; change `<x-ui.modal>` and `fc-drawer` titles from `<h1>` to `<h2>`; promote the `/pos` bar title to `<h1>` and card/section titles to `<h2>`.
- **Design-system compliance:** Structural HTML semantics only—retains identical `text-title-large`, `text-title-medium`, and `text-display-hero` classes.

### 7. Duplicate Form Input `id` Collisions Across Modals & Repeated Rows
- **Screen / File(s) affected:** `/membresias`, `/caja`, `/socios`, `/socios/{id}`, `/planes` — `resources/views/components/ui/input.blade.php`, `resources/views/components/ui/select.blade.php`, `resources/views/membresias/index.blade.php`, `resources/views/caja/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/planes/index.blade.php`
- **What is wrong:** `<x-ui.input>` and `<x-ui.select>` default `$id = $attributes->get('id', $name)`. Whenever multiple modals or repeated row forms share field names (`dias`, `motivo`, `plan_id`, `sede_id`, `observacion`, `conteo`, `precio`), duplicate `id`s break `<label for>` associations and `aria-describedby` error lookups (`${field.id}-error` in `forms.js`). The live DOM check flagged `62` empty/duplicate IDs on `/membresias`, `20` on `/caja`, `17` on `/socios`, and `16` on `/socios/379`.
- **Concrete fix:** Pass explicit unique `:id` prefixes on repeated/modal forms (e.g., `id="pausa-dias-{{ $m->id }}"`, `id="cierre-conteo-{{ $t->id }}"`) and add a deterministic unique fallback suffix in `input.blade.php` / `select.blade.php` when no `id` attribute is provided.
- **Design-system compliance:** Zero visual change; restores `controls.css` focus/error wiring across all forms.

### 8. Missing Accessible Labels & WAI-ARIA States on Filter Bars, Tabs, Radios & Toggles
- **Screen / File(s) affected:** `/socios/{id}`, `/acceso`, `/accesos`, `/socios`, `/pagos`, `/pos`, `/caja`, `/membresias`, `sidebar.blade.php` — `resources/views/components/ui/tabs.blade.php`, `resources/views/acceso/index.blade.php`, `resources/views/acceso/historial.blade.php`, `resources/views/socios/index.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/pos/index.blade.php`, `resources/views/caja/index.blade.php`
- **What is wrong:**
  - `<x-ui.tabs>` lacks `role="tablist"`, `role="tab"`, `:aria-selected`, `role="tabpanel"`, and Left/Right arrow-key navigation (despite `.fc-tablist` and `.fc-tab[aria-selected="true"]` already existing in `controls.css`).
  - Filter `<select>` and `<input type="date">` controls lack `<label>` or `aria-label` on `/socios` (`vigencia`, `estado`), `/accesos` (`fecha`, `sede_id`, `resultado`), and `/pagos` (`fecha`, `metodo`).
  - `/acceso` `Entrada`/`Salida` radios lack a `<fieldset>`/`<legend>`.
  - `Alternar menú` lacks `:aria-expanded="menuAbierto"` and `aria-controls`; `Cambiar tema` lacks `:aria-pressed="$store.tema.esOscuroActual()"` and keeps the `moon` icon in dark mode; `/pos` category pills lack `:aria-pressed`; `/caja` filter links (`Todos`, `Por revisar`) look visually identical with no active state; `/membresias` active filter pill lacks `aria-current="page"`.
- **Concrete fix:** Add full WAI-ARIA tab roles and arrow-key handling to `tabs.blade.php`; add `aria-label` to all filter controls; wrap `Entrada`/`Salida` in `<fieldset>` with an `sr-only` `<legend>`; bind `:aria-expanded`, `:aria-pressed`, `aria-current="page"`, and active pill classes (`bg-brand-primary text-on-brand-primary`); dynamically switch the theme icon (`dark_mode` ↔ `light_mode`).
- **Design-system compliance:** Directly reuses `.fc-tablist`/`.fc-tab`, `.fc-choice-pill`, and existing `bg-brand-primary text-on-brand-primary` pill states.

### 9. High-Friction Payment & Shift Flows (`/socios/{id}`, `/membresias`, `/pagos`, `/caja`)
- **Screen / File(s) affected:** `/socios/{id}`, `/membresias`, `/pagos`, `/caja` — `resources/views/socios/show.blade.php`, `resources/views/membresias/index.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/caja/index.blade.php`, `app/Http/Controllers/Web/PagoWebController.php`
- **What is wrong:**
  - Unpaid membership balances (`Saldo S/ 60.00` / `Ingreso pendiente del primer abono`) on `/socios/{id}` and `/membresias` offer **no direct `Cobrar saldo` shortcut**—staff must navigate to `/pagos`, open `#nuevo-pago`, pick the open shift, and search a non-searchable 50-item `<select>` (`Documento pendiente`).
  - `#nuevo-pago` does not auto-select the sole open shift (`Turno #192 · Recepción`), and `#abrir-turno` on `/caja` does not auto-select `Punto de venta` when only 1 POS exists (`Recepción (CEN)`).
  - `/pagos` method filter lists overlapping options (`Yape`, `Plin`, AND `Yape / Plin`), and `Venta #473` payment rows are plain text instead of links to `route('ventas.show')`.
- **Concrete fix:** Add a `Cobrar saldo` pill link (`route('pagos.index', ['cobrar' => 'membresia:'.$m->id])`) on unpaid memberships; auto-select single-option `turno_caja_id` and `punto_venta_id` (`@selected($turnosAbiertos->count() === 1)`); pre-select `?cobrar=` in `#nuevo-pago` (or use `<x-ui.combobox>`); normalize method filter options and link `Venta #ID` rows to `ventas.show`.
- **Design-system compliance:** Reuses `<x-ui.button>`, `<x-ui.combobox>`, and existing `rounded-pill` link styles.

### 10. Tablet (`768px`) Dashboard Layout Cramping & Mobile (`390px`) `/login` First-Fold Friction
- **Screen / File(s) affected:** `/dashboard`, `/login` — `resources/css/app.css`, `resources/views/layouts/app.blade.php`, `resources/views/dashboard.blade.php`, `resources/views/auth/login.blade.php`
- **What is wrong:** `@custom-variant mobile (@media (max-width: 767px))` switches to the fixed `256px` sidebar right at `768px`, leaving `<main>` only `480px` wide. As a result, at `768×1024`, `S/ 0.00` KPI values wrap across 2 lines, KPI detail badges (`0 permitidos · 0 rechazados`) bloat into 3-line ovals, and header buttons (`Abrir Caja POS`) wrap awkwardly. On `/login` at `390×844`, the promotional hero panel stacks on top (~400px tall), pushing `Iniciar sesión` (`y=816`) to the bottom edge and secondary actions offscreen.
- **Concrete fix:** Change the Dashboard KPI grid from `grid-cols-4 mobile:grid-cols-1` to `grid-cols-1 sm:grid-cols-2 xl:grid-cols-4` and the lower grid to `grid-cols-1 xl:grid-cols-2`; add `whitespace-nowrap` to KPI values and header buttons; collapse the sidebar below `lg` (`1024px`) or reduce its width at `md`. On `/login`, use `mobile:flex-col-reverse` (or hide the hero sub-copy on mobile) so the login form appears immediately above the fold at `390px`.
- **Design-system compliance:** Uses standard Tailwind responsive breakpoints (`sm:`, `md:`, `lg:`, `xl:`) and existing `rounded-card` / `rounded-pill` tokens.

### 11. `/login` Keyboard Tab Order, Undersized Touch Targets & Misleading Secondary CTA
- **Screen / File(s) affected:** `/login` — `resources/views/auth/login.blade.php`
- **What is wrong:**
  - `Mostrar` (`45.2×16 px`) precedes `<input id="contrasena">` in DOM order, causing `Tab` from `Correo electrónico` to land on `Mostrar` before the password field.
  - Both `Mostrar` (`16px` height) and `¿Olvidaste tu contraseña?` (`153×16 px`) fall below the WCAG 2.5.8 `24×24 px` minimum target size.
  - `Consultar planes por WhatsApp` links to `/planes-saas` (the exact same route as `Ver planes de FitnessCat`), misleading users expecting WhatsApp.
- **Concrete fix:** Move the `Mostrar/Ocultar` button *after* `<input id="contrasena">` in DOM order (positioned inside the right edge of a `relative` wrapper with `min-h-9 px-2.5`); give `¿Olvidaste tu contraseña?` `inline-flex min-h-8 items-center py-1`; rename the secondary link accurately (`Explorar planes y precios`) or remove the duplicate link.
- **Design-system compliance:** Preserves the exact `rounded-[8px]` login form styling and `text-caption text-subtext-color` tokens.

### 12. Front-Desk `/acceso` Autofocus Loss, Unstyled Radios & Missing Submit Lock
- **Screen / File(s) affected:** `/acceso`, `/dashboard` — `resources/views/acceso/index.blade.php`, `resources/views/dashboard.blade.php`
- **What is wrong:**
  - On `/acceso`, `#busqueda_acceso` did not receive initial focus on load in `/browser`, forcing staff to click or Tab past sub-tabs and radios before scanning.
  - `Entrada`/`Salida` uses raw `13×13 px` radio inputs instead of `.fc-choice-pill`; `Escanear con cámara` wraps to 2 lines (`192×64 px`) at `1440px`; `Aforo de hoy` uses unstyled `<p>` tags.
  - `#checkin-qr` on `/dashboard` uses a raw `<button type="submit">` (`Confirmar entrada`) without `data-submit-lock`, risking duplicate submissions.
- **Concrete fix:** Enforce focus via Alpine `x-init="$nextTick(() => $refs.inputBusqueda?.focus())"` on `/acceso` (and inside `#checkin-qr` on open); style `Entrada`/`Salida` with `.fc-choice-pill`; shorten button text to `Usar cámara` (`whitespace-nowrap`) for a uniform `44px` height; wrap `Aforo de hoy` in `<x-ui.card>` with `<x-ui.badge>`; use `<x-ui.button type="submit">` for `Confirmar entrada`.
- **Design-system compliance:** Reuses `.fc-choice-pill` (`controls.css` lines 475–500), `<x-ui.card>`, `<x-ui.badge>`, and `<x-ui.button>`.

---

## Medium Findings

### 13. `/caja` Header Button Split, Open-Shift Pill Wrapping & Metric Crowding
- **Screen / File(s) affected:** `/caja` — `resources/views/caja/index.blade.php`, `resources/views/caja/operaciones.blade.php`
- **What is wrong:** `Bitácora` and `Abrir turno de caja` sit as direct siblings inside `<header class="flex justify-between">`, creating a `73px` gap between them on desktop (`x:557.7` vs `x:729.5`) and vertical stacking on mobile. Inside the open shift card (`Turno #192`), `Cerrar turno` wraps onto 2 lines, and closed shift rows (`Turno #189`) crowd stacked financial metrics next to the `Cuadrado` badge.
- **Concrete fix:** Group `Bitácora` and `Abrir turno de caja` inside `<div class="flex flex-wrap items-center gap-2">`; add `shrink-0 whitespace-nowrap` to `Cerrar turno`; move the closed-shift breakdown (`Ingresos`, `Retiros`, `Efectivo esperado`, `Conteo`) into a collapsible `<details class="fc-disclosure">` or structured secondary row.
- **Design-system compliance:** Matches the header action group pattern in `socios/index.blade.php` and `inventario/index.blade.php`, plus `.fc-disclosure`.

### 14. Design-System Deviations in Disclosures, Inputs, Banners & Destructive Actions
- **Screen / File(s) affected:** `/membresias`, `/pagos`, `/socios`, `/socios/{id}`, `/planes`, `layouts/app.blade.php` — `resources/views/membresias/politica.blade.php`, `resources/views/membresias/promociones.blade.php`, `resources/views/pagos/index.blade.php`, `resources/views/layouts/app.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/membresias/index.blade.php`, `resources/views/planes/index.blade.php`
- **What is wrong:**
  - `politica.blade.php` and `promociones.blade.php` use raw `<details>` without `w-full fc-disclosure`, appearing as narrow pills with empty whitespace to the right.
  - `pagos/index.blade.php` (line 109) uses a raw `<input class="rounded-xl p-3">` for `Abono en soles` instead of `<x-ui.input>` styling.
  - `layouts/app.blade.php` (line 40) renders the grace-period warning as an unstyled `<p role="alert">` instead of the `rounded-card bg-alert-bg px-5 py-3.5 text-alert-text` banner used immediately below it.
  - `fc-drawer` (`socios/index.blade.php`) labels buttons `Descargar QR` + green `Enviar por WhatsApp`, while `socios/show.blade.php` labels them `Descargar PNG` + black `Enviar por WhatsApp`; `Desactivar` uses neutral border styling identical to `Editar datos`; raw `<button type="submit">` buttons on `socios/show.blade.php`, `membresias/index.blade.php`, and `planes/index.blade.php` lack `data-submit-lock`.
- **Concrete fix:** Add `w-full fc-disclosure` to both disclosures; style `Abono en soles` with `rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5`; style the grace-period alert with `rounded-card bg-alert-bg px-5 py-3.5 text-alert-text`; unify QR action labels (`Descargar QR` + consistent WhatsApp button); give `Desactivar` subtle danger styling (`text-error-text border-error-bg`); add `data-submit-lock` (or `<x-ui.button type="submit">`) to all mutating forms.
- **Design-system compliance:** 100% alignment with `.fc-disclosure`, `<x-ui.input>`, `<x-ui.button>`, and semantic tokens.

### 15. Tight Touch Targets on List Actions, Wrapping Profile Tabs & Split Currency on `/membresias`
- **Screen / File(s) affected:** `/socios`, `/socios/{id}`, `/membresias` — `resources/views/socios/index.blade.php`, `resources/views/socios/show.blade.php`, `resources/views/membresias/index.blade.php`
- **What is wrong:** Member row action pills (`Renovar`, `QR`, `Ficha`) are `24px` tall (right at the WCAG 2.5.8 floor and cramped on touchscreens). On `socios/show.blade.php`, `Avisos` wraps onto a 2nd row inside the pill tab bar at narrower widths. On `/membresias`, expanded row headers split `S/ 60.00` across 2 lines, and `<details>` actions mix left/right alignments.
- **Concrete fix:** Increase row pill padding to `py-1.5 min-h-8` (`32px`); use `.fc-tablist` or `overflow-x-auto whitespace-nowrap` on `<x-ui.tabs>` so tabs never wrap inside a pill container; add `whitespace-nowrap` to `<x-ui.money>` and align expanded `/membresias` actions uniformly.
- **Design-system compliance:** Reuses `.fc-tablist` (`controls.css`) and existing `rounded-pill` spacing.

### 16. Dashboard Reception View Misaligned Empty States & Unrelated KPI Sub-Badge
- **Screen / File(s) affected:** `/dashboard` — `resources/views/dashboard.blade.php`
- **What is wrong:** In Reception view at `1440px`, `Últimos accesos QR registrados` wraps onto 2 lines, misaligning its empty-state card relative to `Ventas recientes del turno`. At `390px`, `Turno activo` wraps onto 2 lines inside the black shift banner. Additionally, the `Turnos abiertos` KPI (`1`) shows `0 membresías por vencer` as its detail badge—an unrelated metric for a cashier shift card.
- **Concrete fix:** Shorten the card heading to `Últimos accesos QR`, add `shrink-0 whitespace-nowrap` to `Turno activo`, and change the `Turnos abiertos` detail to shift-relevant status (`Turno #ID activo` or `Sin alertas de caja`).
- **Design-system compliance:** Preserves `<x-ui.stat>` and the `bg-brand-primary` shift banner layout.

### 17. `<x-ui.table>` Mobile Card Stacking & Empty-State Cursor Polish (`/accesos`)
- **Screen / File(s) affected:** `/accesos` — `resources/views/components/ui/table.blade.php`, `resources/views/acceso/historial.blade.php`
- **What is wrong:** `controls.css` already provides `.fc-table-responsive` stacked mobile cards (`@container (width < 600px)`), used in `personal/asistencia.blade.php`, yet `<x-ui.table>` still uses `.fc-table-scroll`, clipping `DETALLE` on `/accesos` at `390px`. The scrollable table region (`tabindex="0"`) also shows a pointer cursor when empty, and `/accesos` leaves the default `Tabla de resultados` label instead of `Historial de accesos`.
- **Concrete fix:** Pass `label="Historial de accesos"` on `acceso/historial.blade.php`, add `data-label` attributes + an optional `responsive` prop on `<x-ui.table>` to enable `.fc-table-responsive`, and ensure `.fc-table-scroll` uses `cursor-default`.
- **Design-system compliance:** Reuses `.fc-table-responsive` already built in `resources/css/components/controls.css`.

### 18. Duplicate `contentinfo` Landmarks & Aborted Initial Combobox Request
- **Screen / File(s) affected:** `/pos`, `/socios`, `/membresias` — `resources/views/pos/index.blade.php`, `resources/views/socios/index.blade.php`, `resources/js/components/combobox.js`
- **What is wrong:** Both `/pos` (catalog pagination inside `<section>`) and `/socios` (bottom actions inside `<dialog class="fc-drawer">`) use `<footer>`, creating duplicate `contentinfo` landmarks alongside the page footer. Also, `<x-ui.combobox>` triggers `GET /buscar/socios?q=&page=1` on focus/mount that frequently aborts (`ERR_ABORTED`) before user input.
- **Concrete fix:** Replace nested `<footer>` elements inside `<section>` and `<dialog>` with `<div class="...">` (keeping identical classes), and avoid firing an empty initial combobox fetch until the user types or explicitly opens the list cleanly.
- **Design-system compliance:** Zero visual change.

---

## Visual Reference Benchmark & Minimalist UI Pattern Playbook

To refine usability and visual craft without altering FitnessCat's minimalist identity (no gradients, neon accents, or pulsing animations), the following 6 micro-patterns were extracted from live visual inspection of leading minimalist SaaS interfaces and mapped directly to `theme.css`, `controls.css`, and `<x-ui.*>`.

### Reference Benchmark Summary

| Reference Source | URL | Key Minimalist Pattern Observed | Direct FitnessCat Target |
|---|---|---|---|
| **shadcn/ui Dashboard & Tasks** | `https://ui.shadcn.com/examples/dashboard`, `/tasks` | Header-aligned KPI delta pills, segmented tab counts, conditional `Reset ×`, anchored empty tables | `<x-ui.stat>`, `<x-ui.table>`, `/socios`, `/membresias`, `/accesos` |
| **Linear & Linear Insights** | `https://linear.app/`, `/insights` | Shadowless dark surface stepping (`#0b0b0c` → `#101012`) with `1px` hairlines and crisp `×` active chips | `theme.css` `.dark`, `<x-ui.card>`, sidebar & `/login` pills |
| **Stripe Checkout & Billing** | `https://stripe.com/en-us/payments/checkout`, `https://checkout.stripe.dev/checkout` | Unified `1px` bordered payment-method radio accordion with `1px` row dividers | `partials/medios-pago.blade.php`, `/pagos`, `/pos` |
| **Cal.com Scheduling** | `https://cal.com/scheduling` | Single outer `1px` card with `divide-y` hairlines for dense action queues (no nested floating boxes) | `dashboard.blade.php` action queues, `/membresias` rows |
| **PushPress Core** | `https://www.pushpress.com/products/core` | Member 360° header metadata strip + inline actionable alert banner below header | `socios/show.blade.php` header & unpaid-balance banner |
| **Square POS & Directory** | `https://squareup.com/us/en/point-of-sale`, `/customer-directory` | High-clarity active cart row border, `tabular-nums` steppers, pinned drawer header/footer hairlines | `pos/index.blade.php`, `<dialog class="fc-drawer">` in `/socios` |

### 6 Concrete Micro-Patterns Mapped to FitnessCat

1. **KPI Card Header-Pill Anatomy & Single-Card Action Queues** *(shadcn/ui Dashboard, Cal.com)*
   - **Pattern:** Place the metric label on the left and a compact `1px`-bordered status/delta pill on the right of the card header row, above the `tabular-nums` KPI value (`8px` gap) and a concise 1-line footer. For operational queues (expiring memberships, recent check-ins), use a single `rounded-card bg-surface-lowest divide-y divide-surface-high/60` container with `1px` hairlines instead of nested `bg-surface-low` rounded boxes inside a card.
   - **Adaptation:** Update `<x-ui.stat>` (`stat.blade.php`) so long badges (`0 permitidos · 0 rechazados`) never bloat into 3-line ovals at `768px`, and tighten `dashboard.blade.php` list items into clean `divide-y` rows.

2. **Member 360° Header Alert Strip & Pinned Drawer Chrome** *(PushPress Core, Square Directory)*
   - **Pattern:** Surface urgent member blockers (unpaid balance, paused state, missing email) as a single compact inline banner directly beneath the member header with a ghost/pill CTA (`Cobrar saldo`), rather than burying them in tabs. In slide-over drawers, pin a `1px` bottom-bordered header (`✕` close) and `1px` top-bordered action footer around the scrollable body.
   - **Adaptation:** Add a slim `bg-alert-bg text-alert-text rounded-2xl px-4 py-2.5` strip under the `socios/show.blade.php` header when `saldo_centimos > 0`, and apply `border-b`/`border-t border-surface-high` to the header and action footer of `<dialog class="fc-drawer">` in `socios/index.blade.php`.

3. **POS Active-Row Clarity & Unified Split-Payment Container** *(Square Retail POS, Stripe Checkout)*
   - **Pattern:** Highlight selected catalog tiles with a crisp `1px` `border-brand-primary` outline and `tabular-nums` quantity badge (`×2`) while keeping cart line-items scannable (`−` / `+` steppers aligned right). Group split-payment methods inside one `1px` bordered container with `divide-y` rows instead of disconnected floating cards.
   - **Adaptation:** Refine `pos/index.blade.php` catalog/cart spacing and wrap `partials/medios-pago.blade.php` split rows inside a single `rounded-2xl border border-solid border-surface-high bg-surface-low divide-y divide-surface-high` container.

4. **Faceted Toolbars, Inline Tab Counts & Anchored Empty Tables** *(shadcn/ui Tasks & Dashboard)*
   - **Pattern:** Keep filter toolbars compact: search input + filter selects/pills on the left, conditional `Limpiar ×` ghost pill rendered **only** when a filter is active, and primary CTA on the right. Add inline numeric count badges inside segmented filter pills (`Vigentes 42`, `Por cobrar 5`, `Por revisar 2`), and keep table `<thead>` headers anchored above centered empty states.
   - **Adaptation:** Apply conditional `Limpiar` pills across `/socios`, `/membresias`, `/pagos`, and `/accesos`; add count badges to `/membresias` and `/caja` filter pills; keep `<thead>` visible above empty rows in `<x-ui.table>`.

5. **Grouped Command Palette (`Ctrl + K`) Anatomy** *(shadcn/ui Dark Command Palette)*
   - **Pattern:** Borderless search input at top + `1px` full-bleed divider; muted `12px` section headers separating `Socios` from `Navegación`; `36px` rows with leading monochrome icon and subtle `bg-surface-container` active fill (no noisy focus rings); and a `1px` top-hairline footer showing bordered keycaps (`↑↓`, `↵`, `Esc`) with concise labels.
   - **Adaptation:** Apply this exact chrome inside the native `<dialog>` upgrade of `partials/paleta-busqueda.blade.php`.

6. **Shadowless Light & Dark Surface Stepping via `1px` Hairlines** *(Linear, shadcn/ui)*
   - **Pattern:** Avoid drop shadows on static cards; step elevation in dark mode via subtle luminance shifts (`#131314` → `#1e1f20` → `#282a2c`) framed by `1px` `border-surface-high` hairlines, and reserve shadows strictly for floating overlays (`dialog`, combobox popovers). Keep disabled buttons legible with a visible `1px` border and muted text rather than washed-out opacity.
   - **Adaptation:** Add subtle `dark:border dark:border-surface-high` to `<x-ui.card>`, `<x-ui.stat>`, the sidebar `Buscar…` button, and `/login` pills; update disabled primary buttons to `disabled:bg-surface-high disabled:text-subtext-color disabled:opacity-100`.

---

## Recommended Fix Sequence

1. **Batch 1 — Critical Bugs & Core Accessibility (Items #1, #2, #3, #5, #6, #7, #11):** Remove the broken `#caja-pos` modal, fix `Promociones` Soles input, fix blank QR in `fc-drawer`, calibrate `theme.css` contrast tokens + placeholders + dark-mode disabled states, fix landmarks/`<h1>` hierarchy/duplicate `id`s, and fix `/login` tab order & touch targets.
2. **Batch 2 — Front-Desk Workflows & ARIA Controls (Items #4, #8, #9, #10, #12):** Convert `Ctrl + K` palette to native `<dialog>` with mobile trigger & grouped anatomy, add WAI-ARIA tabs/labels/states, add `Cobrar saldo` shortcuts & single-option auto-select, fix `768px` dashboard cramping & `/login` mobile fold, and enforce `/acceso` autofocus + `.fc-choice-pill` + submit lock.
3. **Batch 3 — Consistency & Visual Polish (Items #13–#18 + Playbook Micro-Patterns):** Group `/caja` header actions, standardize disclosures/banners/QR labels, apply `1px` dark-mode hairlines, KPI header-pill alignment, unified `divide-y` queues, inline tab counts, `<x-ui.table>` mobile stacking, and remove nested `<footer>` landmarks.
