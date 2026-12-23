# FitnessCat frontend release QA

**SHIP** · 23 December 2026 · `Backend-FitnessCat-Laravel` · [Audit baseline](frontend-ux-audit.md) · [Flow restructure blueprint](flow-restructure-blueprint.md)

## Flow Restructure (Phases 1–6) & QA Closures — 23 December 2026

All 6 phases of the workflow restructure and the previously open UI/QA items passed automated and live browser verification with zero failures, zero console/page errors, and zero horizontal overflow.

### Delivered Phases & Browser Verification Summary (`1440×900` & `390×844`, Light & Dark)

| Phase | Scope & Key Changes | Automated Tests | Live Browser (`1440px` & `390px`, Light & Dark) |
|---|---|---|---|
| **1 · Shell & Navigation IA** | 4 role-aligned groups (`Operación`, `Gestión`, `Equipo`, `Configuración`), rebuilt `subnav-equipo` & `subnav-configuracion`, simplified `subnav-catalogo` & `subnav-ventas`, deduplicated expiry banner, `$errors` 404 guard & `local` `plan-requerido` fix | `Phase1NavigationShellTest` | PASS · Role nav across Owner/Admin/Receptionist, `/reportes` clean 404, 0 console errors, 0 overflow |
| **2 · Zero Dead-Ends** | `/pos` inline `"Abrir turno y empezar"` (`volver=pos`), SKU auto-clear/refocus, cash tender chips & `ultima_venta` strip; `/acceso` actionable `RECHAZADO` CTAs, 1-click `Salida`, `GET /buscar/socios` typeahead; `/asistencia` single terminal banner & `$miAsistenciaAbierta` CTA | `Phase2ZeroDeadEndsTest` | PASS · All 3 screens verified, 0 console errors, 0 overflow |
| **3 · Collections Hub** | `/pagos` filterable `Por cobrar` queue + 1-click `Cobrar`, inline `Devolver` modal, discrete `devoluciones.index` link, clean `volver` redirect removing `?cobrar=` loop | `Phase3CollectionsHubTest`, `pagos.test.js` | PASS · Collection, split payment & inline refund verified, 0 console errors, 0 overflow |
| **4 · Membership Sale + Pay** | `Cobrar ahora` switch (`ventaMembresia`) in `#nueva-membresia`, `#renovar-socio`, `#renovar-ficha`; atomic `DB::transaction()` + deterministic `:pago` idempotency key; `Con saldo` filter & `⋯` dropdown on `/membresias`; `QR` pill removed & contextual CTA on `/socios`; `Planes y reglas` tab | `Phase4MembershipSaleCollectionTest`, `pagos.test.js` | PASS · Member -> sell+pay -> QR check-in verified, reactive `Saldo restante`, unclipped `⋯` menu, clean 390px stacking |
| **5 · Unified Inventory Hub** | `/productos` responsive `Productos y stock` table (`OK`/`Bajo`/`Agotado`), `Categorías (N)` drawer, atomic `#nuevo-producto` opening stock + `:stock` idempotency key, inline `+ Stock`/`Ajustar`; `/compras` `Proveedores (N)` drawer & full-width responsive margin table | `Phase5InventoryHubTest` | PASS · Category drawer, opening stock, inline `+ Stock`/`Ajustar`, purchase logging, backward-compat `/inventario` & `/categorias`, 0 overflow at `1440px` & `390px` |
| **6 · Visual Schedule Workspace** | `/horarios` 2-column split with built-in 1-click shift presets (`Mañana 06-14`, `Tarde 14-22`, `Full 08-17`, `Personalizado`) working with 0 templates, `< Semana >` switcher with inline SVG chevrons, `Plantillas` drawer, 7-day grid with dashed ghost previews & sticky `Aplicar horario` bar | `Phase6VisualScheduleWorkspaceTest`, `asistencia.test.js` | PASS · Zero-template start, multi-staff bulk assign, conflict skip, `Plantillas` drawer, 0 console errors, 0 overflow |

### Previously Open QA Items Closed

- **D6 (`PromocionController` & `promociones.blade.php`):** Added decimal `importe` validation (`regex:/^\d{1,8}([.,]\d{1,2})?$/`) with localized validation messages and range alignment.
- **D7 (`IdCampo`):** Added `App\Support\IdCampo::para()` to derive deterministic unique fallback IDs for shared `<x-ui.input>` and `<x-ui.select>` controls.
- **D9 (`/membresias` filter reset):** `Limpiar ×` now resets whenever `$filtros['q'] !== '' || $filtros['estado'] !== 'vigentes'`.
- **D11 (`button.blade.php`):** Disabled primary buttons render an explicit `1px` `outline-variant` border with solid fill and legible subtext.
- **D13 (`controls.css` & `pos/index.blade.php`):** Replaced gradient-based `.fc-spinner` with pure border-color animation and removed `animate-pulse` from application views.
- **Test Isolation (`InvitacionesTest`, `AvisosSociosTest`, `LimpiezaTemporalesTest`, `UiSharedComponentsTest`):** Scoped organization-specific DB assertions so the full suite passes deterministically on both clean and populated local PostgreSQL databases.

### Final Automated Verification (23 December 2026)

```text
npm run build
public/build/assets/app-BEvp6vLb.css                             112.12 kB │ gzip: 21.28 kB
public/build/assets/app-Svi_ewWp.js                              179.11 kB │ gzip: 54.48 kB
✓ built in 931ms

node --test tests/js/*.test.js
ℹ tests 45
ℹ pass 45
ℹ fail 0

vendor/bin/pint --test tests/Feature/Phase1NavigationShellTest.php tests/Feature/Phase2ZeroDeadEndsTest.php tests/Feature/Phase3CollectionsHubTest.php tests/Feature/Phase4MembershipSaleCollectionTest.php tests/Feature/Phase5InventoryHubTest.php tests/Feature/Phase6VisualScheduleWorkspaceTest.php tests/Feature/UiSharedComponentsTest.php tests/Feature/InvitacionesTest.php tests/Feature/AvisosSociosTest.php tests/Feature/LimpiezaTemporalesTest.php
{"tool":"pint","result":"passed"}

php artisan test --no-ansi
{"tool":"phpunit","result":"passed","tests":282,"passed":282,"assertions":4957,"duration_ms":320580}
```

---

## D1–D5 retest (22 December 2026)

Under the audit’s zero Critical/High rule, all five blockers are closed. D6–D14 retain their earlier findings and coverage limits. This verdict covers the requested frontend fixes. It does not resolve the unrelated working-tree changes or grant acceptance of the remaining design deviations.

### Changes and verification

| Defect | Result | Evidence on the revised views |
|---|---|---|
| D1 · Access actions | PASS | The access panels stack below the XL breakpoint. The action grid uses available space. At 768px the camera and submit buttons measured 208×44 each in light and 207×44 in dark with an 8px gap, versus the previous 63/62px widths. At 1440px they measured 192/191px wide. At 390px they stacked at 310/308px wide. Client and scroll widths matched, and all six loads focused `busqueda_acceso`. |
| D2 · Profile tabs | PASS | All 96 transitions passed across members #379 and #341 in both themes and all three sizes. Right ×4, Left, Home, End, Home selected indices 1, 2, 3, 0, 3, 0, 3, 0. Focus, selected tab, sole visible panel and roving tabindex agreed. Every `aria-controls` and `aria-labelledby` pair resolved. In the first retest at 390px the third tab extended to x=493.59. After the adjustment the third tab scrolled to x=227.64–373.59 inside the x=16–374 strip. |
| D3 · Placeholder contrast | PASS | All 108 computed placeholder samples from the matrix and follow-up flows used the opaque subtext token, including the membership combobox and POS and payment split fields. See the computed values below. No token values changed. |
| D4 · Headings and navigation | PASS | One visible and one total h1, one main, at least one named nav and exactly one skip link targeting the main in all 66 states. The shared dashboard title changed between **Dashboard Admin** and **Dashboard Recepción** on all six switches. Login now skips to the sign-in block. POS skips its header. |
| D5 · Palette activation | PASS | Arrow and Enter handlers belong to the input. Focusing a result updates the active option. The close button and links use native activation. In all six runs on `/acceso`, Ctrl+K → Tab → Enter closed **Cerrar búsqueda**, stayed on `/acceso` and restored `busqueda_acceso`. Escape restored it too. Three Tabs focused `paleta-opcion-1` with matching active descendant. Enter landed on `/acceso` as linked. ArrowDown → Enter from search also followed option 1. In tablet light and mobile dark, seven Tabs → Enter followed option 5 to `/socios`. |

The shared dashboard header keeps `@permiso('ventas.crear')` with `@funcion('ventas')`, and `@permiso('accesos.registrar')` with `@funcion('acceso')`. The same permission and plan pairs previously surrounded both copies of the actions. No route or backend implementation file changed during this fix, verified against pre-fix file hashes. The original uncommitted changes remain in place.

### Current build and automated checks

The production build, JavaScript tests, PHP tests and Pint all exited 0. The full PHP run used an isolated PostgreSQL database initialized from the project SQL and all 27 migrations. The added regression in `tests/Feature/WebOla1Test.php` verifies login, dashboard and POS landmarks and heading counts.

```text
npm run build
public/build/assets/app-BIipRVZF.css                             104.95 kB │ gzip: 20.34 kB
public/build/assets/app-Cpgu-Km3.js                              169.12 kB │ gzip: 51.80 kB
✓ built in 869ms

node --test tests/js/*.test.js
ℹ tests 36
ℹ suites 0
ℹ pass 36
ℹ fail 0
ℹ cancelled 0
ℹ skipped 0
ℹ todo 0
ℹ duration_ms 246.158

php artisan test --no-ansi
{"tool":"phpunit","result":"passed","tests":255,"passed":255,"assertions":4340,"duration_ms":293417}

vendor/bin/pint --test tests/Feature/WebOla1Test.php
{"tool":"pint","result":"passed"}
```

The full suite included the new landmark test. After the mobile focus adjustment and test import cleanup, I reran `WebOla1Test|MenuLicenciaTest|WebFase2Test|WebSocios|FichaSocio` on the migrated database. It returned `{"tool":"phpunit","result":"passed","tests":18,"passed":18,"assertions":245,"duration_ms":15206}`. The final matrix used the rebuilt CSS and JS shown above. `git diff --check HEAD` exited 0.

### Supplemental checks

- In all six configurations, Enter on the skip link followed by Tab reached email on login, the license renewal action on dashboard and product search on POS. Login order remained email → password → Mostrar.
- The check-in modal focused `busqueda` and retained its submit lock. The POS button led to the catalog. The member combobox fired zero empty requests on modal open or keyboard focus. The profile payment link selected `membresia:179` in all six runs.
- The 66-state pass was clean. During subsequent keyboard tests, leaving `/caja` at 768px light canceled one background `/caja/alertas` poll with `net::ERR_ABORTED` (D12). No console errors, warnings or uncaught exceptions were observed. The complete session therefore still has one navigation cancellation.

## Original candidate and gates

All paths below are relative to `Backend-FitnessCat-Laravel/` unless stated otherwise.

- **Scope gate failed.** `git status --short --branch` showed `main...origin/main`, 93 unstaged tracked changes and 8 untracked entries including the audit, fonts, scripts and tests. `git diff origin/main..HEAD` was empty. Both tips were `40f5fed040b0e16f4694f85c4f96a57463b79471`. I inspected `git diff HEAD` and the working files. The tracked diff went from +6,001/−1,716 to +6,028/−1,719 while testing. The payment view, split partial, modal, payment JS and controls CSS had concurrent edits. I rebuilt and repeated browser checks. `git diff --check HEAD` exited 0. Attribution of the entire uncommitted diff to these batches is not possible.
- **Routes and gates.** No changes in `routes/web.php` or `routes/api.php`. `php artisan route:list --except-vendor` found the requested routes, including both promotion POST paths. `routes/console.php` changes reporting for missing cleanup totals. Dashboard removed the preview's sales gate along with the preview, retaining both `ventas` CTA gates. The member and membership views add three `pagos` gates. `app/Providers/AppServiceProvider.php` now delegates `@funcion` to `app/Support/Menu.php`, reusing same-organization GET license features supplied by `app/Http/Middleware/VerificarVigenciaLicencia.php` and falling back to the plan service. `tests/Feature/MenuLicenciaTest.php` covers organization changes, session changes and POST fallback.
- **Backend scope extends beyond the audit.** The shared promotion handler adds `importe` while retaining legacy integer `valor`. `app/Http/Controllers/Web/PagoWebController.php` now looks up an unpaid membership outside the initial 50 within organization and branch filters. Other changes include optional shift-template creation and a conditional JSON response field in `app/Http/Controllers/AsistenciaController.php`, invitation responses in `app/Http/Controllers/InvitacionController.php` and invitation workflow changes in `app/Modules/Personal/Services/InvitacionService.php`. These deserve separate review. An unchanged HTTP route table cannot establish unchanged contracts.
- **Design scan failed.** Added conic and radial gradients at `resources/css/components/controls.css:305,318`. A pre-existing `animate-pulse` remains in modified `resources/views/pos/index.blade.php:98`. No new neon accent, static-card drop shadow, pulse utility or hardcoded `#a3a3a3` placeholder found. The added shadow at controls.css:206 belongs to a toast. Overlay, hover and selected-control shadows were excluded from the static-card check.

### Original build and automated tests · before D1–D5 fixes

`npm run build` exited 0 twice. The first run printed `✓ built in 834ms`. Final build and `node --test tests/js/*.test.js` output follow. The JS process exited 0.

```text
public/build/assets/app-Bd3MElfE.css                             104.58 kB │ gzip: 20.27 kB
public/build/assets/app-Cpgu-Km3.js                              169.12 kB │ gzip: 51.80 kB
✓ built in 3.55s
ℹ tests 36
ℹ suites 0
ℹ pass 36
ℹ fail 0
ℹ cancelled 0
ℹ skipped 0
ℹ todo 0
ℹ duration_ms 734.9384
```

`php artisan test --no-ansi` ran against disposable PostgreSQL databases. The project PHPUnit configuration does not set a separate database.

| Database state | Result |
|---|---|
| Populated local copy | Exit 2. `"tests":254,"passed":243,"assertions":4216,"duration_ms":294455,"failed":2`, `"errors":9`. |
| Base SQL only, before migrations | Invalid setup, exit 2. `"tests":254,"passed":24,"assertions":372,"duration_ms":55927,"failed":219`. The base SQL lacks later tables including `promociones`. Excluded from the release result. |
| Fresh `database/sql/fitnesscat_v4_postgresql.sql` then `php artisan migrate --no-interaction --no-ansi` (27 migrations) | **Exit 0**. `{"tool":"phpunit","result":"passed","tests":254,"passed":254,"assertions":4320,"duration_ms":351546}` |

**Test isolation, Medium.** Reproduce by running the suite on a copy with pre-existing invitations and notices. Expected deterministic results. `tests/Feature/AvisosSociosTest.php:89` reported `Output does not contain "generadas: 1".` and `tests/Feature/InvitacionesTest.php:226` reported `Failed asserting that table [invitaciones_personal] matches expected entries count of 0. Entries found: 3.` Nine cases in the latter file (lines 68, 83, 102, 111, 133, 155, 165, 209, 290) reported `2 records were found.` Scope those assertions to the fixture and isolate test setup in `phpunit.xml`. All passed on the clean migrated database.

## Live browser evidence · final retest

Chromium 151.0.7922.34 via Playwright on [localhost:8000](http://localhost:8000). D = 1440×900, T = 768×1024, M = 390×844 CSS pixels. Each state ran in light and confirmed `html.dark`. Both dashboard views used the authenticated account's view switch. This tests presentation, not a separate restricted receptionist identity. The member matrix used #379. I additionally used #341 for a stable payment block since #375 acquired a payment during the run. In the original audit only the disposable copy on loopback port 8079 received promotion, check-in and cash-close submissions.

The D1–D5 retest loaded `app-BIipRVZF.css` throughout. **66/66 states** returned 200 with one main, zero duplicate or empty IDs, zero document overflow, and zero browser warnings, errors, uncaught exceptions, HTTP failures or request aborts on that settled pass. D12 tracks navigation aborts outside the settled run. Widths are document scroll widths for both modes. ID counts show the D light DOM, including closed modal content.

| Screen | D / T / M widths | h1 | nav | Working skip target | IDs |
|---|---|---:|---:|---|---:|
| /login | 1440 / 768 / 390 | 1 | 1 | Yes | 4 |
| /dashboard Admin | 1440 / 768 / 390 | 1 | 1 | Yes | 32 |
| /dashboard Reception | 1440 / 768 / 390 | 1 | 1 | Yes | 32 |
| /acceso | 1440 / 768 / 390 | 1 | 2 | Yes | 31 |
| /accesos | 1440 / 768 / 390 | 1 | 2 | Yes | 30 |
| /socios | 1440 / 768 / 390 | 1 | 2 | Yes | 47 |
| /socios/379 | 1440 / 768 / 390 | 1 | 2 | Yes | 54 |
| /membresias | 1440 / 768 / 390 | 1 | 2 | Yes | 94 |
| /pagos | 1440 / 768 / 390 | 1 | 2 | Yes | 37 |
| /pos | 1440 / 768 / 390 | 1 | 1 | Yes | 7 |
| /caja | 1440 / 768 / 390 | 1 | 2 | Yes | 50 |

### Contrast measurements

I read computed foreground and background colors, including `::placeholder`, composited translucent text over the field, then used the WCAG relative-luminance ratio. The gate for normal text was 4.5:1. Disabled controls were also inspected for clarity.

| Sample | Light | Dark |
|---|---|---|
| Subtext on low, container, high | RGB 97/99/106 → 5.44, 5.15, 4.88 | RGB 163/166/164 → 6.72, 5.86, 5.01 |
| Login inputs and POS product search | 5.44 on 245/243/246 | 6.72 on 30/31/32 |
| Access scan, access history, member search, POS member combobox | 3.24 → **5.44** on 245/243/246 | 4.23 → **6.72** on 30/31/32 |
| Membership query and split amounts | 3.31 → **6.00** on white | 4.23 → **6.72** on 30/31/32 |
| Disabled POS checkout | 4.88 on 233/231/234 | 5.01 on 51/53/55 |

Arrows show original → retest values. The revised placeholders have alpha and opacity 1 in both modes. The original failing placeholders had computed color alpha 0.5, even though pseudo-element opacity was 1. The light foreground was equivalent to 27/27/30 before blending and dark was 227/227/227. The disabled POS button had opacity 1, a muted solid fill and a 0px border. Its text stayed readable.

## Audit scorecard

The D1–D5 results and matrix are current. Other rows retain the original evidence unless a repeat check is specified.

PASS means the specified behavior was observed. PARTIAL identifies incomplete fixes or an explicitly blocked subcheck. FAIL indicates a failed mandatory behavior. D, T and M refer to the dimensions above.

| # | Status | Evidence |
|---|---|---|
| 1 | PASS | No `#caja-pos` in 12 dashboard states. Open shift #192 linked straight to `/pos` in both views. Clicked Admin D light and Reception D light, T/M dark. After closing #192 on the copy, both D light views showed **Abrir turno de caja** pointing at `/caja`. Reception click landed there. The preview product query is gone. |
| 2 | PARTIAL | D light, copy. Switched from percent to fixed. Only `importe=15.00` was submitted, with min/step 0.01. POST 302, UI S/ 15.00, database `fijo, 1500`. The upper-bound case fails (D6). |
| 3 | PASS | #341 in all six drawer states. Visible `Carnet QR`, complete, natural width 344, rendered 112×112, center hit the image. Light and dark screenshots showed actual QR modules. Amber **Saldo pendiente** foreground 161/92/0 and 255/184/77. First-payment block and S/ 60.00 on the profile. |
| 4 | PASS | D5 closed. Native Ctrl+K dialog, Tab, Enter, arrow and Escape checks passed. Mobile search remains available. |
| 5 | PASS | D3 closed. Previously failing placeholders now measure 5.44–6.00 in light and 6.72 in dark. Disabled button text remains legible. |
| 6 | PASS | D4 closed. The 66 states have one h1 and main, named navigation and a valid skip link. Both dashboard views use the same heading node. |
| 7 | PARTIAL | Zero duplicate or empty IDs in 66 states and supplemental `/planes` checks. Open edit/renew dialogs had equal client/scroll widths of 460 D light and 343 M dark, no duplicate IDs. The requested reusable fallback is absent (D7). |
| 8 | PASS | Profile has 1 tablist, 4 tabs and 4 panels. D2 closed. Focus, selection and panel agree after all tested arrow, Home and End transitions. Visible filter fields had labels. M dark menu expanded false→true, theme pressed true→false with light_mode→dark_mode. POS category changed to false/true and active cash and membership filters exposed current page. |
| 9 | PASS | D light and M dark. Both profile and expanded membership links opened `/pagos?cobrar=membresia%3A179` with `#nuevo-pago[open]`, document `membresia:179`, shift 192. M dark cash modal selected POS 195 with only a blank and 195 available. Separate Yape and Plin options, no combined option. Venta #473 was a link. |
| 10 | PASS | Both dashboard views T light/dark showed S/ 0.00 at 108×38, nowrap. KPI pills 23px high. M login submit bottom y=498 of 844 in both modes. |
| 11 | PASS | All six login runs started at `correo`, then Tab → `contrasena` → Mostrar. M light targets 65×36 and 153×32. Secondary CTA reads **Explorar planes y precios**. |
| 12 | PASS | Scan field focused on all six loads. Two 40px `.fc-choice-pill` labels with **Tipo de registro** legend. Dashboard modal focused its search field. D light copy double-clicks produced exactly one POST each to `/acceso/registrar` and `/dashboard/checkin-rapido`, both 302. Submitter disabled and form busy. D1 closed. Both tablet action labels fit with 8px separation. |
| 13 | PASS | M dark buttons at x=16 and 123, y=286/287, in one group. **Cerrar turno** 104×28 nowrap. **Ver detalle de arqueo** expanded to show receipts, withdrawals, expenses, expected cash, other media and count. |
| 14 | PARTIAL | Disclosures visible at 1088px D light and 356px inner width M dark. Partial-payment control focused, 46px high with 1px border. QR actions matched, deactivate used error styling and lock. Grace banner **BLOCKED — NEEDS DATA** (D8). |
| 15 | PASS | Member row actions 32px tall. Mobile QR and Ficha remain visible. Four 36px profile tabs shared one row with 547px content in 358px scrollable width. Expanded S/ 60.00 measured 59×20 nowrap D light and M dark. |
| 16 | PASS | D light Reception headings **Ventas recientes del turno** and **Últimos accesos QR** both y=461, 24px high. M dark **Turno activo** 96×24 nowrap. Shift detail read **Turno #192 activo**. |
| 17 | PASS | M light copy, two rejected check-ins. Both stacked rows measured 317px inside a 343px table. Detalle was visible at 285/285px client/scroll. Region **Historial de accesos**, cursor default. D light empty results retained headers. |
| 18 | PASS | POS and open drawers had zero footer elements. No empty member fetch on mount, modal open or keyboard focus. After typing `aa` D light and M dark each made one `/buscar/socios?q=aa&page=1` request and showed two options. First Escape left the dialog open. Separate navigation aborts recorded in D12. |

### Playbook

| Pattern | Status | Evidence |
|---|---|---|
| 1 · KPI and queues | PASS | T dark KPI badges 23px tall above the 38px numbers. Stat template uses 8px gap and 1px badge border. On the D light copy two 66px reception rows shared a 133px queue with a single divider. |
| 2 · Member alert and drawer | PASS | Profile alert directly beneath header, **Cobrar saldo** usable D light and M dark. All six drawers had 1px header bottom and action top borders around an overflow-auto body. |
| 3 · POS and payment rows | PASS | D light and M dark product incremented to ×2 with tabular figures, 1px black/light-blue selected border and 32px steppers. Both POS and payments showed one split container, 1px outside and one 1px inner line. Mobile widths 314 and 285px with no inner overflow. |
| 4 · Filters and empty results | PARTIAL | Zero clear links at defaults. D light and M dark showed **Limpiar ×** for member vigencia, membership text, payment method and access result. Counts included Vigentes 3, Programadas 4, Todas 7 and Por revisar 0. Membership status alone lacked reset (D9). |
| 5 · Palette styling | PARTIAL | T light and M dark had 12px headings, active fill, a 1px footer edge and three keycaps. The option rows were taller than specified (D10). |
| 6 · Surface hierarchy | PARTIAL | 81 visible dark main-card observations across the matrix with 1px top borders and no shadow. Stat border RGB 51/53/55. Disabled primary border missing (D11). |

## Defects and reproduction

### Closed blockers · original reproduction steps

The following observations describe the pre-fix build. The results at the top of this report supersede them.

**D1 · High · #12 · /acceso · T, both themes**
Load the screen and inspect the two actions beneath the scanner field. Each should accommodate its icon and full label. The form occupies only 135px inside a 183px card in light mode. The two 63×44 buttons need 87px and 88px of scroll width. In dark mode each is 62px wide. Their labels run into each other and the camera icon falls outside the button. The 12-column grid and 5/7 split remain active while `sm:grid-cols-2` forces the actions side by side. Patch `resources/views/acceso/index.blade.php:64–66,188–205` and review the sidebar breakpoint in `resources/views/layouts/app.blade.php:30`.

**D2 · High · #8 · /socios/341 · D light and M dark**
Focus the first tab, then press Right three times and Left once. Selection, focus and the visible panel should move together. The panel changes, but focus remains on the first button with `aria-selected=false`. The four buttons have no `aria-controls` and none of the four panels has `aria-labelledby`. The handler queries descendants of `$el` from the individual button. Scope focus lookup to the tablist and wire unique tab and panel IDs in `resources/views/components/ui/tabs.blade.php:7–25` and `resources/views/socios/show.blade.php:106–320`.

**D3 · High · #5 · D/T/M, both themes**
Leave the search fields empty on `/acceso`, `/accesos`, `/socios`, `/membresias` and the POS member picker. Also open `/pagos?cobrar=membresia%3A179` and enable **Dividir pago** (D light, M dark). Expect ≥4.5:1. The half-alpha placeholders fail as measured above. Apply the opaque subtext token consistently in `resources/css/app.css` or the field definitions in `resources/views/acceso/index.blade.php`, `resources/views/acceso/historial.blade.php`, `resources/views/socios/index.blade.php`, `resources/views/membresias/index.blade.php`, `resources/views/components/ui/combobox.blade.php` and `resources/views/partials/medios-pago.blade.php`.

**D4 · High under the requested DOM gate · #6 · D/T/M, both themes**
Load `/dashboard`, switch Admin ↔ Reception and count all `h1` nodes. Expected 1, actual 2 in both states. Alpine hides one, so only one is visible. Use one dynamic heading in `resources/views/dashboard.blade.php:47,274`. The standalone `/login` and `/pos` each have one main but no nav or skip link. The stricter all-page requirement is unmet there. Review `resources/views/layouts/guest.blade.php`, `resources/views/auth/login.blade.php` and `resources/views/layouts/pos.blade.php` for meaningful navigation and skip targets. These counts are project acceptance criteria, not independent claims of WCAG violations.

**D5 · High · #4 · /acceso → Ctrl+K · T light**
Press Tab once to **Cerrar búsqueda**, then Enter. Expected dismissal and restored scan focus. Instead the browser navigates to `/dashboard`. Reopen on `/acceso` and Tab three times. The focused link is `paleta-opcion-1` targeting `/acceso`, but the active descendant is still option 0. Enter again goes to `/dashboard`. The wrapper handles Enter for all descendants. Limit the search handler to the input and preserve native control activation in `resources/views/partials/paleta-busqueda.blade.php:12–15` and `resources/js/components/paleta.js`.

### Other findings and missing coverage

**D6 · Medium · #2 · /membresias · D light, copy**
Choose a fixed discount with a valid plan and dates. Enter `10000000.00`. The form advertises max `21474836.47` and passes `checkValidity()`. The server allows only seven whole digits, redirects with literal `validation.regex` and inserts nothing. Expect the same range on both sides and a readable localized error. Align `resources/views/membresias/promociones.blade.php` with `app/Http/Controllers/PromocionController.php:31–44` and add a boundary case to `tests/Feature/ComercialMembresiasTest.php`. The 15.00 conversion itself is correct.

**D7 · Low · #7 · shared controls, all viewports and themes**
Inspect the fallback for two instances with identical names and no explicit ID. Both derive exactly the same ID and error reference. Expect distinct deterministic IDs per instance. Patch `resources/views/components/ui/input.blade.php:2` and `resources/views/components/ui/select.blade.php:2`. This is a source-level gap. No live collision was observed in the tested fixtures.

**D8 · Coverage gap · #14 · authenticated layouts, all sizes and themes**
**BLOCKED — NEEDS DATA** for the actual grace-period state. The account showed a seven-day upcoming-expiry notice. Local expiration uses `vencida` in `app/Modules/Membresias/Services/LicenciaLocalService.php:214`. Supply a cloud grace-period fixture and check the expected rounded amber alert in `resources/views/layouts/app.blade.php:43–48`. Markup exists, live appearance unverified.

**D9 · Medium · Pattern 4 · /membresias · D light and M dark**
Choose **Pausadas** with no query. `?estado=pausadas` activates the zero-count pill but no reset appears. With a query, reset preserves the selected state. Expect a way to clear the active filter to the default. The condition checks only `q` in `resources/views/membresias/index.blade.php:45–54`.

**D10 · Low · Pattern 5 · /acceso → Ctrl+K · T light and M dark**
Open the palette and measure its first navigation option. Expected 36px, observed 48px. The two-line option uses a minimum height. Review padding and text hierarchy in `resources/views/partials/paleta-busqueda.blade.php:43–78`.

**D11 · Low · Pattern 6 · /pos · M light and dark**
Leave the cart empty and inspect the disabled checkout button. The requested visible 1px outline computes to 0px. Add the disabled primary border in `resources/views/components/ui/button.blade.php:3–6`. The solid fill and full opacity are correct.

**D12 · Low, timing-dependent · network gate · M light and dark, T light on retest**
On the initial pass, navigate from payments through POS to cash after page load, font readiness and about 350ms. The late catalog font `dm-mono-latin-400-normal-4GdczIuU.woff2` showed `net::ERR_ABORTED` twice, once per theme. Leaving cash during an alert poll also aborted `/caja/alertas` once in M dark. The zero-abort requirement therefore failed across the entire session. Waiting for catalog rows before navigating gave a clean 66-state pass. No evidence of an aborted member combobox request. Review the late SKU font in `resources/views/pos/index.blade.php:140–145`, `resources/css/base/fuentes.css:106–113` and polling in `resources/js/components/alertas-caja.js`. These were navigation cancellations, with no demonstrated server error.

**D13 · Medium · design gate · global loading UI and /pos · all modes**
Inspect the spinner and load the product catalog. Expect neither gradients nor pulse animations. The spinner uses two gradient functions and the POS renders four skeletons with computed animation name `pulse`. Replace the gradient-based spinner in `resources/css/components/controls.css:305,318` and remove the existing pulse class in `resources/views/pos/index.blade.php:98`.

**D14 · Medium · change scope · repository-wide**
Compare `origin/main..HEAD` and then `git diff HEAD`. The first is empty and the second includes the unrelated service and controller changes listed under Candidate and gates. Expected a reviewable UI change with isolated backend adjustments. Separate the unrelated changes for review and verify plan variants before release. **BLOCKED — NEEDS DATA** for a live restricted-role or alternate-plan comparison. The dashboard fallback also selects POS without an open shift when the user lacks `caja.operar` (`resources/views/dashboard.blade.php:11–13`). The supplied account had this permission. Do not infer a permissions bypass from this branch.

## Retest decision

The five High findings passed retest. The updated scorecard has 18 PASS, 6 PARTIAL and 0 FAIL across 24 items. The remaining partials are items 2, 7 and 14 and patterns 4, 5 and 6. The disposable databases were removed. No sale, payment, promotion or shift change was submitted to the live application during the retest.
