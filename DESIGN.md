# FitnessCat · Sistema de Diseño (`DESIGN.md`)

> **Fuente de verdad del diseño UI/UX de FitnessCat.**
> Extraído directamente de la implementación en `Backend-FitnessCat-Laravel` (Laravel 12 · Blade · Tailwind CSS v4 · Alpine.js 3 · Vite 7), compatible con operación en modalidad **`local`** (offline-first, sin CDN) y **`nube`** (SaaS).

---

## 1. Resumen Ejecutivo y Archivos Fuente

FitnessCat es una plataforma operativa para gimnasios (recepción QR, punto de venta POS, caja, socios, membresías, inventario, compras, horarios y asistencia). Su sistema de diseño prioriza la **velocidad operativa desde el día uno**, el **contraste accesible (WCAG 2.1 AA)** y la **autosuficiencia sin dependencias externas** (fuentes, iconos y Alpine empaquetados localmente).

### Archivos fuente de referencia

| Capa | Ruta en `Backend-FitnessCat-Laravel/` | Responsabilidad |
|---|---|---|
| Entrada CSS | `resources/css/app.css` | Orden de capas, variantes `dark` / `mobile`, clases globales y SweetAlert2 |
| Tokens de tema | `resources/css/tokens/theme.css` | Paleta clara/oscura, escala tipográfica, radios |
| Fuentes locales | `resources/css/base/fuentes.css` | `@font-face` de `@fontsource/dm-sans` y `@fontsource/dm-mono` |
| Iconografía | `resources/css/base/icons.css` + `app/Support/Iconos.php` | Subset local de `Material Symbols Rounded` y mapa de 37 alias |
| Controles y patrones | `resources/css/components/controls.css` | Tokens `--fc-*`, foco, inputs, `base-select`, tablas, toasts, switches, tabs |
| Animaciones | `resources/css/utilities/animations.css` | `card-enter`, `error-shake`, `[x-cloak]`, `prefers-reduced-motion` |
| Layouts | `resources/views/layouts/{app,guest,pos}.blade.php` | Estructura principal, login/público y POS a pantalla completa |
| Componentes UI | `resources/views/components/ui/*.blade.php` | 23 primitivos Blade `<x-ui.*>` |
| Navegación | `config/navegacion.php` + `resources/views/partials/paleta-busqueda.blade.php` | Menú lateral declarativo, subnavegación y paleta `Ctrl + K` |
| Formato y helpers | `app/Support/{Dinero,IdCampo}.php` | Moneda desde céntimos enteros e IDs determinísticos de campos |
| Scripts core | `resources/js/{app,stores/tema,core/alpine,core/forms,core/toasts}.js` | Tema oscuro, bloqueo de envío, validación, toasts y top-layer |

---

## 2. Principios de Diseño y Guardrails

### Estética: Minimalismo Operativo Monocromático (Capas Tonales M3)
- **Jerarquía por superficie**. Las tarjetas, paneles y tablas tienen esquinas redondeadas y fondos suaves sin contorno exterior. En claro se usa `surface-low` sobre `background`, en oscuro `surface-lowest` sobre `#0E0E10`. El espaciado interior separa los grupos. Aplicar también en listas, formularios, tablas, paneles laterales, modales, POS y pantallas de carga. Evitar utilidades `divide-x`, `divide-y` y bordes decorativos en las vistas. Conservar las señales funcionales de selección, foco, validación y lectura QR, y el formato del ticket impreso.
- **Acento sobrio:** Negro puro (`#000000`) en modo claro y blanco neutro (`#F5F5F7` con texto `#09090B`) en modo oscuro para la acción principal; el color cromático se reserva exclusivamente para estados semánticos (éxito, alerta, error e informativo).

### Principios UX
1. **Simplificación 80/20:** Pantallas diarias limpias; configuraciones poco frecuentes fuera del flujo de mostrador.
2. **Cero tareas diarias ocultas (regla anti-acordeón):** Nunca esconder cobros, renovaciones, check-in, apertura/cierre de caja o reposición dentro de `<details>` colapsados o submenús profundos.
3. **Sin mega-modales:** Cada modal resuelve una sola tarea puntual y escaneable.
4. **Una acción principal clara por pantalla:** El CTA primario debe identificarse en menos de 2 segundos.
5. **100 % offline-ready:** Cero CDN externos en runtime; `@fontsource/dm-sans`, `@fontsource/dm-mono`, `material-symbols-rounded.woff2`, `alpinejs`, `sweetalert2` y `notyf` se sirven compilados por Vite.

### Guardrails estrictos
- **Cero gradientes** decorativos en fondos, botones o tarjetas.
- **Cero colores neón** o saturaciones estridentes fuera de los tokens semánticos.
- **Cero `animate-pulse`** en indicadores operativos (los skeletons de primera carga usan `fc-latido` controlado con `prefers-reduced-motion`).
- Respetar siempre las directivas de control de acceso y plan: `@permiso(...)`, `@funcion(...)` y la modalidad `local` vs `nube`.

---

## 3. Arquitectura de Estilos y Configuración Tailwind v4

`resources/css/app.css` define la cadena exacta de carga (Tailwind CSS v4 vía `@tailwindcss/vite`):

1. `@import './base/fuentes.css';` — Carga anticipada de fuentes locales.
2. `@import 'tailwindcss';` — Motor Tailwind v4.
3. `@source '../../views/**/*.blade.php';` — Escaneo de plantillas Blade.
4. Variantes personalizadas:
   - `@custom-variant dark (&:where(.dark, .dark *));`
   - `@custom-variant mobile (@media (max-width: 767px));`
5. `@import './tokens/theme.css';` — Tokens `@theme` y overrides `.dark`.
6. `@import './base/icons.css';` — Clase `.material-symbols-rounded`.
7. `@import './utilities/animations.css';` — Keyframes y `[x-cloak]`.
8. `@import './components/controls.css';` — Estilizado base de controles, focus, toasts, tablas y switches.

### Gestión del Tema Claro / Oscuro
- **Persistencia:** `localStorage.getItem('fitnesscat-theme')` (`'light'` por defecto | `'dark'`).
- **Anti-FOUC:** Los tres layouts (`app`, `guest`, `pos`) ejecutan un `<script>` síncrono en `<head>` antes del CSS para aplicar `document.documentElement.classList.add('dark')` si corresponde.
- **Store reactivo:** `Alpine.store('tema')` (`resources/js/stores/tema.js`) expone `alternar()`, `esOscuroActual()` y `aplicar()`.
- **Nativo del navegador:** `:root { color-scheme: light; }` y `.dark { color-scheme: dark; }` sincronizan scrollbars y controles nativos.

---

## 4. Sistema de Color (Modo Claro y Modo Oscuro)

Los colores de texto secundario están calibrados para cumplir **WCAG 2.1 AA (≥ 4.5:1)** sobre todas las superficies tonales.

### 4.1 Superficies Tonales

| Token CSS | Utilidad Tailwind | Modo Claro (`rgb` / `#HEX`) | Modo Oscuro (`rgb` / `#HEX`) | Uso |
|---|---|---|---|---|
| `--color-background` | `bg-background` | `rgb(251 249 252)` · `#FBF9FC` | `rgb(14 14 16)` · `#0E0E10` | Lienzo general de la aplicación |
| `--color-surface-lowest` | `bg-surface-lowest` | `rgb(255 255 255)` · `#FFFFFF` | `rgb(24 24 27)` · `#18181B` | Tarjetas y tablas oscuras, modales y controles |
| `--color-surface-low` | `bg-surface-low` | `rgb(245 243 246)` · `#F5F3F6` | `rgb(28 28 31)` · `#1C1C1F` | Sidebar, tarjetas claras, encabezados de tabla, empty states |
| `--color-surface-container` | `bg-surface-container` | `rgb(239 237 240)` · `#EFEDF0` | `rgb(34 34 37)` · `#222225` | Hover de ítems, badges neutros, botones secundarios |
| `--color-surface-high` | `bg-surface-high` / `border-surface-high` | `rgb(233 231 234)` · `#E9E7EA` | `rgb(43 43 47)` · `#2B2B2F` | Superficies elevadas y botones deshabilitados |
| `--color-surface-highest` | `bg-surface-highest` | `rgb(228 226 229)` · `#E4E2E5` | `rgb(53 53 57)` · `#353539` | Estado activo en navegación lateral y subnav oscura |
| `--color-hairline` | `border-hairline` / `divide-hairline` | `rgb(0 0 0 / 0.08)` | `rgb(255 255 255 / 0.08)` | Contorno discreto en avisos flotantes |

### 4.2 Texto y Contornos

| Token CSS | Utilidad Tailwind | Modo Claro (`rgb` / `#HEX`) | Modo Oscuro (`rgb` / `#HEX`) | Uso |
|---|---|---|---|---|
| `--color-default-font` | `text-default-font` | `rgb(27 27 30)` · `#1B1B1E` | `rgb(237 237 239)` · `#EDEDEF` | Texto principal, títulos, valores KPI |
| `--color-subtext-color` | `text-subtext-color` | `rgb(97 99 106)` · `#61636A` | `rgb(170 170 178)` · `#AAAAB2` | Subtítulos, etiquetas, placeholders, metadatos |
| `--color-outline-variant` | `border-outline-variant` | `rgb(197 198 206)` · `#C5C6CE` | `rgb(72 72 78)` · `#48484E` | Contornos de controles y estado hover de bordes |

### 4.3 Marca y Contenedores Secundarios

| Token CSS | Utilidad Tailwind | Modo Claro (`rgb` / `#HEX`) | Modo Oscuro (`rgb` / `#HEX`) | Uso |
|---|---|---|---|---|
| `--color-brand-primary` | `bg-brand-primary` / `text-brand-primary` | `rgb(0 0 0)` · `#000000` | `rgb(245 245 247)` · `#F5F5F7` | Reservado como relleno sólido para la acción principal de la página |
| `--color-on-brand-primary` | `text-on-brand-primary` | `rgb(255 255 255)` · `#FFFFFF` | `rgb(9 9 11)` · `#09090B` | Texto/iconos sobre `brand-primary` |
| `--color-secondary-container` | `bg-secondary-container` | `rgb(224 230 248)` · `#E0E6F8` | `rgb(43 43 47)` · `#2B2B2F` | Botones tonales y opciones seleccionadas, neutros en modo oscuro |
| `--color-on-secondary-container` | `text-on-secondary-container` | `rgb(68 74 88)` · `#444A58` | `rgb(237 237 239)` · `#EDEDEF` | Texto/iconos sobre `secondary-container` |

### 4.4 Colores Semánticos

| Token CSS | Utilidad Tailwind | Modo Claro (`rgb` / `#HEX`) | Modo Oscuro (`rgb` / `#HEX`) | Uso |
|---|---|---|---|---|
| `--color-success-bg` | `bg-success-bg` | `rgb(232 252 232)` · `#E8FCE8` | `rgb(22 51 27)` · `#16331B` | Fondo de check-in permitido, venta exitosa, badge verde |
| `--color-success-text` | `text-success-text` | `rgb(14 122 13)` · `#0E7A0D` | `rgb(126 231 135)` · `#7EE787` | Texto/icono de éxito y stock disponible |
| `--color-alert-bg` | `bg-alert-bg` | `rgb(255 245 230)` · `#FFF5E6` | `rgb(56 40 17)` · `#382811` | Fondo de avisos de caja, licencia próxima a vencer, badge ámbar |
| `--color-alert-text` | `text-alert-text` | `rgb(161 92 0)` · `#A15C00` | `rgb(255 184 77)` · `#FFB84D` | Texto/icono de advertencia y stock bajo mínimo |
| `--color-error-bg` | `bg-error-bg` | `rgb(255 218 214)` · `#FFDAD6` | `rgb(140 29 24)` · `#8C1D18` | Fondo de rechazo QR, errores de formulario, botón `danger` |
| `--color-error-text` | `text-error-text` | `rgb(186 26 26)` · `#BA1A1A` | `rgb(249 222 220)` · `#F9DEDC` | Texto/icono de error, cierre de sesión, stock agotado |

### 4.5 Tokens de Controles y Foco (`resources/css/components/controls.css`)

| Variable CSS | Modo Claro | Modo Oscuro | Uso |
|---|---|---|---|
| `--fc-control-bg` | `rgb(255 255 255)` `#FFFFFF` | `surface-container` | Fondo de `input`, `select`, `textarea` |
| `--fc-control-bg-hover` | `rgb(255 255 255)` `#FFFFFF` | `surface-high` | Fondo en `:hover` |
| `--fc-control-bg-focus` | `rgb(255 255 255)` `#FFFFFF` | `rgb(20 21 23)` `#141517` | Fondo en `:focus` / `:open` |
| `--fc-control-bg-disabled` | `color-mix(in srgb, surface-low 78%, surface-container)` | `rgb(34 36 38)` `#222426` | Fondo deshabilitado (`opacity: 0.65`) |
| `--fc-control-bg-readonly` | `color-mix(in srgb, surface-low 72%, surface-lowest)` | `rgb(27 28 30)` `#1B1C1E` | Fondo de solo lectura |
| `--fc-control-border` | `transparent` | `transparent` | Espacio de 1px para el indicador de foco y validación |
| `--fc-control-border-hover` | `var(--color-hairline)` | `var(--color-hairline)` | Borde al pasar el puntero |
| `--fc-control-shadow` | `0 0 0 transparent` | `0 0 0 transparent` | Sin sombra en reposo |
| `--fc-control-placeholder` | `color-mix(in srgb, subtext-color 76%, transparent)` | `color-mix(in srgb, subtext-color 74%, transparent)` | Placeholder accesible sin hardcode |
| `--fc-focus-border` | `color-mix(in srgb, on-secondary-container 82%, default-font)` | `color-mix(in srgb, brand-primary 78%, surface-lowest)` | Borde activo al enfocar |
| `--fc-focus-ring` | `color-mix(in srgb, on-secondary-container 14%, transparent)` | `color-mix(in srgb, brand-primary 20%, transparent)` | Halo `0 0 0 3.5px` en inputs |
| `--fc-focus-visible-ring` | `color-mix(in srgb, on-secondary-container 48%, transparent)` | `color-mix(in srgb, brand-primary 55%, transparent)` | Anillo externo de navegación por teclado |
| `--fc-focus-error-border` | `color-mix(in srgb, error-text 78%, control-border)` | `var(--color-error-text)` | Borde en estado inválido |
| `--fc-focus-error-bg` | `color-mix(in srgb, error-bg 26%, control-bg)` | `color-mix(in srgb, error-bg 18%, control-bg)` | Fondo sutil en estado inválido |
| `--fc-focus-error-ring` | `color-mix(in srgb, error-text 14%, transparent)` | `color-mix(in srgb, error-text 22%, transparent)` | Halo de foco en error |
| `--fc-popover-shadow` | `0 12px 32px -8px rgb(15 23 42 / 0.14), 0 2px 6px -2px rgb(15 23 42 / 0.05)` | `0 16px 36px -8px rgb(0 0 0 / 0.52), 0 2px 8px -2px rgb(0 0 0 / 0.32)` | Popovers de combobox y `select::picker` |

---

## 5. Tipografía y Formato de Datos

### 5.1 Familias Tipográficas
- **`--font-sans`:** `'DM Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif` — Pesos empaquetados localmente: `300`, `400`, `500`, `600`, `700` (`latin` y `latin-ext`, `font-display: block`).
- **`--font-mono`:** `'DM Mono', ui-monospace, 'Cascadia Code', monospace` — Pesos: `400`, `500`. Precargada con `<link rel="preload">` en `/pos` para códigos SKU y montos.

### 5.2 Escala Tipográfica (`theme.css`)

| Rol (`text-*` / `font-*`) | Tamaño / Interlineado | Peso | Tracking | Uso principal |
|---|---|---|---|---|
| `display-hero` | `56px` / `62px` | `300` (Light) | `-0.03em` | Titulares hero en `/login` y `/planes-saas` (`mobile:text-headline-medium`) |
| `kpi-value` | `32px` / `38px` | `600` (SemiBold) | `-0.02em` | Métricas numéricas grandes en `<x-ui.stat>` y precios de planes |
| `headline-medium` | `28px` / `36px` | `600` | `0em` | Títulos principales en `/login`, estados `PERMITIDO` / `RECHAZADO` |
| `headline-small` | `24px` / `32px` | `500` (Medium) | `0em` | `<h1>` estándar de encabezados de página autenticados |
| `title-large` | `22px` / `28px` | `600` | `0em` | Títulos de `<x-ui.modal>`, `<x-ui.drawer>` y SweetAlert2 |
| `title-medium` | `16px` / `24px` | `500` | `0.01em` | Títulos de `<x-ui.card>`, marca en sidebar y barra POS |
| `body-large` | `16px` / `24px` | `500` | `0.02em` | Subtítulos de hero, campo de búsqueda en paleta `Ctrl+K` |
| `body` | `14px` / `20px` | `400` (Regular) | `0.015em` | Texto base de la aplicación, celdas de tabla, inputs |
| `body-bold` | `14px` / `20px` | `500` | `0.015em` | Labels de formulario, botones, ítems activos del menú |
| `caption` | `12px` / `16px` | `400` | `0.025em` | Subtítulos de tarjetas, ayudas, badges, pestañas, filtros |
| `label-medium` | `12px` / `16px` | `500` | `0.03em` | Cabeceras de tabla (`uppercase`), grupos del sidebar, `<kbd>` |

### 5.3 Reglas de Formato Numérico, Moneda y Zona Horaria
- **Alineación tabular:** Todo importe monetario, contador, stock y badge numérico debe usar `tabular-nums whitespace-nowrap`.
- **Moneda (`<x-ui.money>` / `App\Support\Dinero::formato()`):** Todos los montos se almacenan en **céntimos enteros** y se formatean con 2 decimales (`.` decimal, `,` miles):
  - `PEN` → `S/ 12.50`
  - `USD` → `US$ 12.50`
  - `EUR` → `€ 12.50`
- **Zona horaria operativa:** `America/Lima` (formato `d/m/Y H:i` en tickets, ventas, pagos, devoluciones y asistencia).

---

## 6. Iconografía

FitnessCat utiliza exclusivamente **`Material Symbols Rounded`** en formato variable local (`resources/fonts/material-symbols-rounded.woff2`), renderizado mediante `<x-ui.icon name="..." />` con `aria-hidden="true"`.

- **Configuración por defecto (`.material-symbols-rounded`):** `font-size: 18px`, `line-height: 1`, `font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 20`, `user-select: none`.

### Mapa de alias (`App\Support\Iconos::MAPA`)

| Alias | Glifo Material | Alias | Glifo Material | Alias | Glifo Material |
|---|---|---|---|---|---|
| `home` | `dashboard` | `sun` | `light_mode` | `arrow_left` | `arrow_back` |
| `users` | `group` | `moon` | `dark_mode` | `plus` | `add` |
| `tag` | `sell` | `close` | `close` | `location` | `location_on` |
| `card` | `card_membership` | `search` | `search` | `edit` | `edit` |
| `qr` | `qr_code_scanner` | `check` | `check_circle` | `delete` | `delete` |
| `cart` | `point_of_sale` | `error` | `cancel` | `bolt` | `bolt` |
| `receipt` | `receipt_long` | `warning` | `warning` | `calendar` | `calendar_month` |
| `cash` | `payments` | `user` | `person` | `schedule` | `schedule` |
| `box` | `inventory_2` | `logout` | `logout` | `mail` | `mail` |
| `chart` | `analytics` | `swap` | `swap_horiz` | `refresh` | `refresh` |
| `shield` | `admin_panel_settings` | `arrow_right` | `arrow_forward` | `history` | `history` |
| `building` | `storefront` | `menu` | `menu` | `send` | `send` |
| `star` | `workspace_premium` | | | | |

*Glifos dinámicos adicionales incluidos en el subset:* `devices`, `login`, `info`.

> [!IMPORTANT]
> **Procedimiento al añadir un icono nuevo:** El archivo `.woff2` es un subconjunto estricto. Si necesitas un glifo que no está en la tabla ni en las vistas actuales, agrégalo en `app/Support/Iconos.php` (si es alias) y regenera el subset ejecutando `python scripts/iconos.py` (requiere `fonttools[woff]`).

---

## 7. Radios, Elevación y Espaciado

### 7.1 Tokens de Radio (`theme.css`)

| Token CSS | Utilidad Tailwind | Valor | Uso |
|---|---|---|---|
| `--radius-card` | `rounded-card` | `24px` | Tarjetas `<x-ui.card>`, `<x-ui.stat>`, `<x-ui.table>`, sidebar desktop, alertas de página |
| `--radius-pill` | `rounded-pill` | `64px` | Botones `<x-ui.button>`, badges, chips de filtro, ítems de navegación, switches |
| `--radius-modal` | `rounded-modal` | `16px` | `<x-ui.modal>`, paleta `Ctrl+K`, SweetAlert2 |
| `--radius-control` | `rounded-control` | `10px` | `<x-ui.input>`, `<x-ui.select>`, `<x-ui.textarea>`, `<x-ui.combobox>`, `<x-ui.switch>` |
| `--radius-control-sm` | `rounded-control-sm` | `8px` | Controles compactos `.fc-control-sm` / `.fc-select-sm` en barras de filtro y opciones |

### 7.2 Elevación y Espaciado Estándar
- **Sombras**. Usar elevación ligera para segmentos activos y botones al pasar el puntero. Reservar las sombras amplias para paneles flotantes, toasts y modales.
- **Contenedor principal (`<main>`):** `gap-6`, padding `px-5 py-6 lg:px-8 lg:py-8 mobile:px-4 mobile:py-4`.
- **Tarjetas:** `px-6 py-6` (`gap-4`); tarjetas KPI (`stat`): `px-5 py-5` (`gap-2`).
- **Tablas:** Cabeceras `px-5 py-3`, celdas `.fc-table :is(td, th)` `.75rem 1.25rem` (y `padding-inline: .75rem` en contenedores `< 40rem`).

---

## 8. Layouts, Navegación y Responsividad

### 8.1 Breakpoints y Container Queries
- **`mobile:`** (`@media (max-width: 767px)`): Apila el shell (`mobile:flex-col`), transforma el sidebar en barra superior con acceso rápido a búsqueda y drawer móvil.
- **Container queries:**
  - `.fc-card-container`: Habilita `container-type: inline-size` en contenedores de tarjetas.
  - `.fc-table`: Por debajo de `40rem` reduce padding horizontal y oculta columnas con `.fc-column-secondary`.
  - `.fc-table-responsive`: Por debajo de `600px` oculta `<thead>` y apila cada `<tr>` como tarjeta sin bordes (`surface-lowest` en claro, `surface-container` en oscuro y `border-radius: 1rem`) mostrando etiquetas vía `td[data-label]::before` y destacando `td[data-primary]`.

### 8.2 Los 3 Layouts

1. **`layouts.app` (Shell autenticado):**
   - Sidebar izquierdo sticky (`w-56 lg:w-64`, `h-[calc(100dvh-1.5rem)]`, `rounded-card bg-surface-low m-3`) con cabecera, botón de búsqueda `Ctrl K`, navegación por grupos y pie con selector de vista (`Admin` ↔ `Recepción` en Dashboard), tema, cambio de organización, perfil y cierre de sesión.
   - En móvil (`< 768px`), la barra superior se simplifica (marca/gimnasio, pill opcional `Licencia Xd` y búsqueda rápida) y la navegación principal pasa a una **barra inferior PWA fija** (`partials/nav-inferior-movil.blade.php`, `hidden mobile:block`, `rounded-t-card`, `border-t border-surface-high/60`, `bg-surface-lowest/95 dark:bg-background/95`, con `viewport-fit=cover`, `pb-[max(0.75rem,env(safe-area-inset-bottom))]` y `mobile:pb-24` en `<main>`). Resuelve hasta 3 destinos primarios deduplicados según permisos/plan más `Más` (que abre `<dialog id="sidebar-drawer" class="fc-drawer fc-drawer-left">` en el top-layer nativo), mostrando icono+etiqueta en pill (`bg-surface-container text-brand-primary`) para la vista activa y objetivos de `44×44px` solo-icono para las inactivas. Si un rol tiene menos de 2 destinos, la barra inferior se oculta y la cabecera conserva el botón de menú.
   - Gestiona alertas globales de licencia (`gracia` en `alert-bg`, `suspendida` / `solo_lectura` en `error-bg`; el aviso próximo a vencer se muestra como pill compacto en el sidebar).
2. **`layouts.guest` (Acceso y páginas públicas):**
   - Modo por defecto: tarjeta centrada (`max-w-md rounded-card bg-surface-lowest p-7 sm:p-8`) con toggle de tema fijo arriba a la derecha.
   - Modo `@section('fullbleed')`: usado en `/login` (split 50/50 con panel tonal izquierdo de propuesta de valor y formulario derecho `max-w-[380px]`) y en `/planes-saas`.
3. **`layouts.pos` (Punto de venta):**
   - Bloqueado al alto de pantalla en escritorio (`lg:h-dvh lg:overflow-hidden`) con cabecera fija `h-14` (`Volver`, título de turno y toggle de tema).
   - Grid `lg:grid-cols-12`: catálogo táctil (`lg:col-span-8`) + carrito/cobro (`lg:col-span-4`), con banner superior de confirmación de última venta e impresión directa de ticket.

### 8.3 Navegación Declarativa, Paleta `Ctrl + K` y Tickets Térmicos
- **Menú lateral (`config/navegacion.php`):** 4 grupos (`Operación`, `Gestión`, `Equipo`, `Configuración`), filtrados automáticamente por existencia de ruta, permisos (`@permiso`), función del plan (`@funcion`) y modalidad (`local` / `nube`).
- **Subnavegación (`partials/subnav-*.blade.php`)**. El control segmentado `.fc-subnav` usa una base `bg-surface-low`. El enlace con `aria-current="page"` combina `text-default-font` con `bg-surface-lowest` en claro y `bg-surface-highest` en oscuro. Evitar el relleno de marca en navegación.
- **Historial de cobros**. La búsqueda y el botón Filtros comparten una línea. El popover aplica método y fechas al cambiar. En móvil, cada pago ocupa dos líneas. La primera muestra el nombre y el importe alineado a la derecha. En `/pagos`, saldos e importes usan DM Sans de peso 500, igual que el título del dashboard, con `tabular-nums whitespace-nowrap`. La segunda línea reúne metadatos, estado y acción. Separa los pagos mediante espacio vertical, sin líneas ni recuadros interiores.
- **Paleta global (`partials/paleta-busqueda.blade.php`):** `<dialog>` nativo activado con `Ctrl+K` / `Cmd+K` o botón de búsqueda. Busca vistas del menú y socios vía endpoint remoto (`route('socios.buscar')`) con soporte completo `↑↓`, `↵`, `Esc`.
- **Tickets térmicos (`resources/views/ventas/ticket.blade.php`):** Vista autónoma de impresión sin el CSS del shell, seleccionable entre `58 mm` (`9pt`) y `80 mm` (`10pt`) en `monospace`, divisores `1px dashed` y ocultamiento de barra de controles en `@media print`.

---

## 9. Biblioteca de Componentes UI (`<x-ui.*>`) y Clases `.fc-*`

### 9.1 Acciones y Navegación

| Componente | Props clave | Comportamiento y variantes |
|---|---|---|
| `<x-ui.button>` | `variant`, `type`, `href` | 7 variantes: `primary`, `tonal`, `outlined`, `secondary`, `ghost`, `danger`, `danger-outline`. Si `type="submit"`, añade `data-submit-lock`. Si `href` está presente, renderiza `<a>`. |
| `<x-ui.breadcrumbs>` | `items` (`[{label, url?}]`) | Botón `← Volver` automático al último ítem con URL + migas de pan con `aria-label="Breadcrumb"`. |
| `<x-ui.chip-filtro>` | `activo`, `cantidad`, `href` | Pill de filtro (`<a>` o `<button aria-pressed>`). Activo muestra `✓` y usa `border-brand-primary bg-secondary-container text-on-secondary-container`. |
| `<x-ui.pagination>` | `paginator` | Resumen `Mostrando X a Y de Z` (`tabular-nums`) y botones pill `Anterior` / `Siguiente`. |
| `<x-ui.tabs>` | `tabs` (`[key => label]`), `activo`, `etiqueta` | `.fc-tablist` + `.fc-tab` con WAI-ARIA completo (`role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`) y navegación por teclado (`←`, `→`, `Home`, `End`). |

### 9.2 Contenedores y Datos

| Componente | Props clave | Comportamiento y variantes |
|---|---|---|
| `<x-ui.card>` | `titulo`, `subtitulo`, `tonal`, slot `acciones` | Contenedor `rounded-card px-6 py-6` con animación `card-enter`. `tonal=true` usa `bg-surface-low`; por defecto `bg-surface-lowest`. |
| `<x-ui.stat>` | `titulo`, `valor`, `detalle`, `detalleTono`, `badge`, `badgeTono` | Tarjeta KPI (`kpi-value tabular-nums`) con badge opcional (`gris`, `verde`, `ambar`, `rojo`, `azul`) y línea de detalle contextual. |
| `<x-ui.table>` | `headers`, `label`, `responsive`, slots `filtros`, `pie` | Tabla con cabecera sticky (`bg-surface-low uppercase text-label-medium`). Con `responsive=true` activa `.fc-table-responsive` (tarjetas apiladas sin borde en `< 600px`). |
| `<x-ui.badge>` | `tono` (`gris`, `verde`, `rojo`, `ambar`, `azul`) | Pill compacta `px-2.5 py-0.5 text-caption` usando tokens semánticos. |
| `<x-ui.money>` | `centimos`, `moneda` | Formatea céntimos con `Dinero::formato()` en `<span class="tabular-nums whitespace-nowrap">`. |
| `<x-ui.stock-indicator>` | `cantidad`, `minimo` | Muestra `cantidad / mín. minimo` y estado (`Agotado` en rojo, `Bajo mínimo` en ámbar, `Disponible` en verde). |
| `<x-ui.empty-state>` | `icono`, `titulo`, `descripcion`, slot `accion` | Caja centrada `rounded-2xl bg-surface-low px-6 py-8` con icono circular y CTA opcional. |
| `<x-ui.skeleton>` | `lines` | Placeholder de líneas redondeadas (`rounded-card bg-surface-lowest p-6`). |
| `<x-ui.icon>` | `name`, `class` | Renderiza glifo de `Material Symbols Rounded` pasando por `Iconos::glifo()`. |

### 9.3 Formularios

| Componente | Props clave | Comportamiento y variantes |
|---|---|---|
| `<x-ui.input>` | `name`, `label`, `type`, `value`, `hint` | Usa `IdCampo::para()` para evitar colisiones de `id`, `data-validate`, `aria-invalid` y `<p data-field-error aria-live="polite">`. |
| `<x-ui.textarea>` | `name`, `label`, `value`, `rows` | Misma estructura accesible que `input`. |
| `<x-ui.select>` | `name`, `label`, `options`, `value`, `placeholder`, `size` (`md`\|`sm`) | Usa `.fc-select` (o `.fc-select-sm`). Mejora progresiva con `@supports (appearance: base-select)` para estilizar `::picker(select)`, `::picker-icon` y `::checkmark`. |
| `<x-ui.combobox>` | `name`, `label`, `endpoint`, `selected`, `params`, `required`, `warehouseField` | Búsqueda remota (`comboboxRemoto`) con WAI-ARIA (`role="combobox"`, `aria-activedescendant`, `role="listbox"`), `popover="manual"` y `position-area: block-end`. |
| `<x-ui.switch>` | `name`, `label`, `checked`, `hint` | Tarjeta clickable con `<input type="checkbox" switch class="fc-switch">`. |
| `<x-ui.idempotency>` | — | Genera `<input type="hidden" name="clave_solicitud" value="...">` con UUID para evitar envíos duplicados. |

### 9.4 Superposiciones, Notificaciones y Patrones JS/CSS

- **`<x-ui.modal>`:** `<dialog class="fc-modal">` nativo con `closedby="any"`, cabecera sticky (`<h2>` como título, nunca `<h1>`) y eventos `@abrir-modal.window` / `@cerrar-modal.window`.
- **`<x-ui.drawer>` y `.fc-drawer`:** `<x-ui.drawer>` provee un panel lateral Alpine; para nuevos drawers se prefiere el patrón nativo `<dialog class="fc-drawer">` (usado en `sidebar-drawer` y `socios/index.blade.php`) con transiciones top-layer y `window.closeTopLayer()`.
- **`<x-ui.flash>` + `<x-ui.toast>` (`core/toasts.js`):** Los mensajes flash (`[data-flash]`) se convierten automáticamente al cargar en toasts flotantes sobre `popover="manual"` (`.fc-toast-region`). API JS: `window.notificar.{exito,error,aviso,info}(mensaje, duracion)`.
  - Fondo neutro `bg-surface-lowest`, contorno `border-hairline` de 1px y sombra suave. Solo el icono de 16px lleva el color semántico. Usar texto directo como «Pago registrado», sin prefijos de estado ni barra de progreso.
  - Máximo **4** toasts visibles simultáneos.
  - Duraciones por defecto: `exito` `4500 ms`, `info` `5000 ms`, `aviso` `6500 ms`, `error` `8000 ms`.
  - Pausa automática en `pointerenter`, `focusin` y `document.hidden` y anuncio accesible vía `document.ariaNotify` / `[data-toast-live]`.
- **Confirmaciones destructivas (`app.js`):** Cualquier `<form data-confirmar="...">` intercepta el envío y muestra `SweetAlert2` estilizado con `.fc-swal-popup`, `.fc-swal-title`, `.fc-swal-text`, `.fc-swal-confirm` y `.fc-swal-cancel`.
- **Bloqueo y validación de formularios (`core/forms.js`):**
  - `button[data-submit-lock]` bloquea envíos concurrentes, fija `min-width`, muestra `.fc-spinner-sm` y texto `Procesando…` (o `data-loading-text`).
  - `[data-validate]` valida progresivamente tras la primera edición (`edited`) y al disparar `invalid`.
- **Skeleton de primera carga (`partials/carga.blade.php`):** Renderiza una pantalla skeleton (`variante`: `app`, `guest` o `pos`) una sola vez por sesión (`sessionStorage['fitnesscat-carga-vista']`) con timeout de seguridad de `1500 ms`.
- **Clases utilitarias CSS adicionales:** `.fc-choice-pill` / `.fc-choice-pill-sm` (chips de radio/checkbox), `details.fc-disclosure` (acordeón nativo con chevron animado e `interpolate-size: allow-keywords`), `.fc-nav-progress` (barra superior indeterminada), `.fc-scroll-area`, `.fc-list-deferred` (`content-visibility: auto`) y `.fc-input-plain` (inputs sin borde dentro de buscadores/paleta).

---

## 10. Movimiento, Microinteracciones y Accesibilidad

### Catálogo de Movimiento
- **Tokens y curva compartida (`animations.css`):** `--fc-spring: cubic-bezier(0.22, 1, 0.36, 1)` con duraciones rápidas y funcionales: `--fc-dur-fast: 150ms`, `--fc-dur-base: 180ms`, `--fc-dur-enter: 200ms`, `--fc-dur-panel: 220ms`.
- **Entrada de tarjetas (`.card-enter`):** `translateY(4px)` + `opacity: 0 → 1` en `200ms var(--fc-spring)`.
- **Vibración de error (`.error-shake`):** `translateX(±5px)` en `0.35s ease` para banners de error/acceso rechazado y para el primer campo inválido al fallar un envío (`forms.js`), acompañado de `.fc-fade-in` en `[data-field-error]:not(:empty)`.
- **Modales, Drawers y Popovers nativos:** Transiciones GPU con `@starting-style`, `allow-discrete` y `overlay`, incluyendo `opacity` en `::backdrop` (`180–220ms var(--fc-spring)`), con fallback `window.closeTopLayer()`. Aplica a `dialog.fc-modal`, `dialog.fc-drawer`, `.fc-filter-panel`, `.fc-combobox-panel` y `select::picker(select)`.
- **Acordeones y paneles de estado (`.fc-collapse` / `.fc-collapse-inner`):** Despliegue suave mediante `grid-template-rows: 0fr → 1fr` y `opacity: 0 → 1` en `180–200ms var(--fc-spring)` (usado en `Dividir pago`, `Referencia`, `Pagar parcial`, `Repetir cada semana` y filas desplegables), protegiendo con `p-1` interno el halo de foco.
- **Controles, pestañas y navegación móvil:** Botones (`.fc-btn`), chips (`.fc-chip`, `.fc-choice-pill`) y subnavegación (`.fc-subnav a`) responden con `active:scale-[0.98]`; `.fc-tab::after` anima su indicador con `scaleX` + `opacity`; y `.fc-bottom-nav-pill` usa `fc-pill-settle` (`180ms`) al cambiar de ruta en móvil.
- **Toasts:** Entrada en `180–200ms` y salida en `150ms` con `translateY(-6px)`, escala `0.96 → 1` y opacidad `0 → 1`.
- **Spinners (`.fc-spinner`):** Rotación lineal `0.85s` (`6s` bajo `prefers-reduced-motion: reduce`).
- **Dónde NO animar:** Acciones de alta frecuencia en mostrador (clics repetidos en catálogo y `+/-` de `/pos`, escaneo QR repetitivo en `/acceso`, scroll de listas largas y celdas densas de tablas, donde solo se transiciona `background-color` / `color`).

### Reglas de Accesibilidad Obligatorias
- **Movimiento reducido (`@media (prefers-reduced-motion: reduce)`):** Desactiva animaciones y transiciones en controles, toasts, drawers y skeleton de carga.
- **Alto contraste (`@media (forced-colors: active)`):** Aplica `outline: 2px solid Highlight` en `:focus-visible` y ajusta `.fc-spinner` a `CanvasText` / `Canvas`.
- **Foco visible solo por teclado:** Anillo doble (`0 0 0 2px surface-lowest, 0 0 0 4.5px --fc-focus-visible-ring`) en botones, checkboxes, radios y switches; `outline: 2px solid` en enlaces y elementos con `tabindex`.
- **Contención de scroll:** `html:has(dialog:modal) { overflow: hidden; scrollbar-gutter: stable; }` y `overscroll-behavior: contain` en modales, drawers y tablas.
- **Semántica y encabezados:**
  - Enlace `Saltar al contenido principal` (`partials/saltar-contenido.blade.php`) apuntando a `#contenido-principal`.
  - Un único `<h1>` por pantalla; los títulos de modales y tarjetas usan `<h2>`.
  - Todos los filtros `<select>` e `<input type="date">` sin `<label>` visible deben llevar `aria-label`.

---

## 11. Guía Rápida: Do's & Don'ts

### Do's
- **Reutiliza `<x-ui.*>` y tokens CSS** (`bg-surface-lowest`, `text-subtext-color`, `rounded-card`, `rounded-pill`).
- **Mantén las tarjetas sin contorno** en ambos temas. Reserva `border-hairline` para avisos flotantes. Separa las filas mediante espaciado y alineación, sin divisores. Mantén visibles el foco, los errores y los estados de selección.
- **Usa `tabular-nums whitespace-nowrap`** y `<x-ui.money>` en todo importe, contador o columna numérica.
- **Pasa `:id` único** en `<x-ui.input>` y `<x-ui.select>` cuando se renderizan dentro de bucles `@foreach` o múltiples modales en la misma página.
- **Usa `responsive` en `<x-ui.table>`** con `data-label="..."` y `data-primary` en `<td>` para tablas operativas consultadas desde móvil.
- **Ejecuta `python scripts/iconos.py`** cada vez que incorpores un glifo nuevo de Material Symbols.

### Don'ts
- **No hardcodees colores hexadecimales ni `placeholder:text-[#a3a3a3]`**; usa los tokens de `theme.css` y `controls.css`.
- **No agregues CDN externos** (fuentes, scripts, librerías de iconos): rompería la modalidad `local` offline.
- **No uses `<h1>` dentro de modales, drawers o tarjetas** ni ocultes acciones diarias frecuentes dentro de `<details>`.
- **No uses gradientes, colores neón ni `animate-pulse`**.
- **No omitas `data-submit-lock` ni `<x-ui.idempotency />`** en formularios críticos de cobro, venta o movimiento de stock.
