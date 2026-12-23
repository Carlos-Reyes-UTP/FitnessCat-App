@extends('layouts.app')
@section('titulo', 'Control de acceso QR')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Operación · Recepción</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Control de acceso QR</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-acceso')

    @php $ultimo = session('ultimo_acceso'); @endphp

    {{-- Resultado grande PERMITIDO / RECHAZADO --}}
    @if ($ultimo)
        @if ($ultimo['resultado'] === 'salida')
            <p role="status" class="rounded-card bg-success-bg p-4 text-success-text">Salida registrada · {{ $ultimo['socio'] }} · {{ $ultimo['sede'] }}</p>
        @elseif ($ultimo['resultado'] === 'permitido')
            <div class="card-enter flex w-full items-center justify-between gap-4 rounded-card bg-success-bg px-7 py-6 text-success-text mobile:flex-col mobile:items-start">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-pill bg-surface-lowest text-success-text">
                        <x-ui.icon name="check" class="text-[32px]" />
                    </span>
                    <div>
                        <p class="text-headline-medium font-headline-medium">PERMITIDO</p>
                        <p class="text-body-large font-body-large">
                            {{ $ultimo['socio'] }} (N° {{ $ultimo['numero_socio'] }})
                        </p>
                        <p class="text-caption font-caption">
                            {{ $ultimo['plan'] ?? 'Membresía vigente' }} · hasta {{ \Illuminate\Support\Carbon::parse($ultimo['fin'])->subDay()->format('d/m/Y') }} · {{ $ultimo['sede'] }}
                        </p>
                    </div>
                </div>
            </div>
        @elseif ($ultimo['resultado'] === 'rechazado')
            <div class="error-shake flex w-full flex-wrap items-center justify-between gap-4 rounded-card bg-error-bg px-7 py-6 text-error-text">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-pill bg-surface-lowest text-error-text">
                        <x-ui.icon name="error" class="text-[32px]" />
                    </span>
                    <div>
                        <p class="text-headline-medium font-headline-medium">RECHAZADO</p>
                        <p class="text-body-large font-body-large">
                            {{ $ultimo['socio'] }} (N° {{ $ultimo['numero_socio'] }})
                        </p>
                        <p class="text-body-bold font-body-bold">
                            Motivo: {{ $ultimo['motivo'] }} · {{ $ultimo['sede'] }}
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if (($ultimo['saldo_centimos'] ?? 0) > 0 && ! empty($ultimo['membresia_id']))
                        @permiso('membresias.cobrar')
                            @funcion('pagos')
                                <a href="{{ route('pagos.index', ['cobrar' => 'membresia:'.$ultimo['membresia_id'], 'volver' => 'acceso']) }}"
                                   class="inline-flex items-center gap-1.5 rounded-pill bg-surface-lowest px-4 py-2 text-caption font-body-bold tabular-nums text-error-text transition hover:opacity-90">
                                    <span>Cobrar saldo ({{ \App\Support\Dinero::formato((int) $ultimo['saldo_centimos']) }})</span>
                                </a>
                            @endfuncion
                        @endpermiso
                    @endif
                    @if (in_array($ultimo['motivo_codigo'] ?? '', ['sin_membresia', 'sin_sesiones'], true) && ! empty($ultimo['socio_id']))
                        @permiso('membresias.renovar')
                            @funcion('membresias')
                                <a href="{{ route('socios.show', ['id' => $ultimo['socio_id'], 'abrir' => 'asignar-membresia']) }}"
                                   class="inline-flex items-center gap-1.5 rounded-pill bg-surface-lowest px-4 py-2 text-caption font-body-bold text-error-text transition hover:opacity-90">
                                    <span>Renovar plan</span>
                                </a>
                            @endfuncion
                        @endpermiso
                    @endif
                    @if (! empty($ultimo['socio_id']))
                        @permiso('socios.registrar', 'socios.asignados')
                            @funcion('socios')
                                <a href="{{ route('socios.show', $ultimo['socio_id']) }}"
                                   class="inline-flex items-center gap-1.5 rounded-pill border border-solid border-error-text/30 px-4 py-2 text-caption font-body-bold text-error-text transition hover:bg-surface-lowest/40">
                                    <span>Ver ficha</span>
                                </a>
                            @endfuncion
                        @endpermiso
                    @endif
                </div>
            </div>
        @else
            <div class="error-shake flex w-full items-center gap-3 rounded-card bg-alert-bg px-6 py-5 text-alert-text">
                <x-ui.icon name="warning" class="text-[26px]" />
                <p class="text-body-bold font-body-bold">{{ $ultimo['mensaje'] }}</p>
            </div>
        @endif
    @endif

    <div class="grid w-full grid-cols-1 items-start gap-6 xl:grid-cols-12">
        {{-- Escáner / Ingreso manual --}}
        <div class="xl:col-span-5"
             x-data="accesoScanner(@js(['endpoint' => route('buscar.socios')]))"
             x-on:beforeunload.window="detenerCamara()">
            <x-ui.card titulo="Registrar entrada o salida" subtitulo="Escanea el carnet QR o escribe el número/nombre del socio">
                <form x-ref="formAcceso" method="POST" action="{{ route('acceso.registrar') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <fieldset class="space-y-1.5">
                        <legend class="sr-only">Tipo de registro</legend>
                        <div class="flex flex-wrap gap-2">
                            <label class="fc-choice-pill text-caption font-body-bold">
                                <input type="radio" name="tipo" value="entrada" checked>
                                <span>Entrada</span>
                            </label>
                            <label class="fc-choice-pill text-caption font-body-bold">
                                <input type="radio" name="tipo" value="salida">
                                <span>Salida</span>
                            </label>
                        </div>
                    </fieldset>
                    @if ($sedes->count() > 1)
                        <x-ui.select name="sede_id" label="Sede de ingreso" :value="$sedeActivaId" required>
                            @foreach ($sedes as $s)
                                <option value="{{ $s->id }}" @selected((int) $sedeActivaId === (int) $s->id)>{{ $s->nombre }} ({{ $s->codigo }})</option>
                            @endforeach
                        </x-ui.select>
                    @else
                        <input type="hidden" name="sede_id" value="{{ $sedeActivaId }}">
                    @endif

                    <div class="relative flex flex-col gap-1.5" @click.outside="cerrarSugerencias()">
                        <label for="busqueda_acceso" class="text-body-bold font-body-bold text-default-font">Código QR, N° de socio o nombre</label>
                        <input id="busqueda_acceso"
                               x-ref="inputBusqueda"
                               x-model="busqueda"
                               @input="alEscribir()"
                               @keydown.arrow-down.prevent="mover(1)"
                               @keydown.arrow-up.prevent="mover(-1)"
                               @keydown.escape="cerrarSugerencias()"
                               @keydown.enter="alEnter($event)"
                               name="busqueda"
                               type="text"
                               role="combobox"
                               aria-autocomplete="list"
                               aria-controls="acceso-sugerencias"
                               :aria-expanded="abierto ? 'true' : 'false'"
                               :aria-activedescendant="indiceActivo >= 0 ? 'acceso-sug-' + indiceActivo : null"
                               autocomplete="off"
                               placeholder="Escanea o escribe aquí..."
                               required
                               autofocus
                               class="w-full rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none">

                        <div x-cloak
                             x-show="abierto && sugerencias.length > 0"
                             x-transition:enter="transition-[opacity,transform] duration-150 ease-[var(--fc-spring)] motion-reduce:transition-none"
                             x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
                             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                             x-transition:leave="transition-[opacity,transform] duration-150 ease-[var(--fc-spring)] motion-reduce:transition-none"
                             x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                             x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.98]"
                             id="acceso-sugerencias"
                             role="listbox"
                             aria-label="Socios coincidentes"
                             class="absolute left-0 right-0 top-full z-20 mt-1.5 max-h-60 overflow-y-auto rounded-xl bg-surface-lowest p-1.5 shadow-[var(--fc-popover-shadow)]">
                            <template x-for="(item, idx) in sugerencias" :key="item.id">
                                <button type="button"
                                        role="option"
                                        :id="'acceso-sug-' + idx"
                                        :aria-selected="indiceActivo === idx ? 'true' : 'false'"
                                        @mousedown.prevent="seleccionar(item)"
                                        :class="indiceActivo === idx ? 'bg-surface-container' : 'hover:bg-surface-low'"
                                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl px-3 py-2 text-left transition">
                                    <span class="truncate text-body-bold font-body-bold text-default-font" x-text="item.label"></span>
                                    <span class="shrink-0 font-mono text-caption text-subtext-color" x-text="item.description"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div x-show="camaraActiva"
                         x-transition:enter="transition-[opacity,transform] duration-[180ms] ease-[var(--fc-spring)] motion-reduce:transition-none"
                         x-transition:enter-start="opacity-0 translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition-[opacity,transform] duration-150 ease-[var(--fc-spring)] motion-reduce:transition-none"
                         x-transition:leave-start="opacity-100 translate-y-0"
                         x-transition:leave-end="opacity-0 translate-y-1"
                         x-cloak class="relative overflow-hidden rounded-2xl bg-black">
                        <video x-ref="video" autoplay playsinline muted class="aspect-video w-full object-cover"></video>
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div class="size-36 rounded-2xl border-2 border-dashed border-white/80"></div>
                        </div>
                        <span class="absolute bottom-2 left-3 rounded-pill bg-black/60 px-2.5 py-0.5 text-[11px] text-white">
                            Apunta el carnet QR a la cámara...
                        </span>
                    </div>

                    <p x-show="errorCamara"
                       x-transition:enter="transition-[opacity,transform] duration-[180ms] ease-[var(--fc-spring)] motion-reduce:transition-none"
                       x-transition:enter-start="opacity-0 translate-y-1"
                       x-transition:enter-end="opacity-100 translate-y-0"
                       x-cloak x-text="errorCamara" class="rounded-2xl bg-alert-bg px-3.5 py-2 text-caption font-caption text-alert-text"></p>

                    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-2">
                        <button type="button"
                                @click="toggleCamara()"
                                class="flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-pill bg-surface-container px-4 py-3 text-body-bold font-body-bold text-default-font cursor-pointer transition hover:bg-surface-high active:scale-[0.98] motion-reduce:transition-none">
                            <x-ui.icon name="qr" class="text-[18px]" />
                            <span x-text="camaraActiva ? 'Cerrar cámara' : 'Usar cámara'"></span>
                        </button>

                        <x-ui.button type="submit" data-submit-lock class="w-full whitespace-nowrap py-3">
                            <span>Registrar acceso</span>
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Últimos accesos de hoy --}}
        <div class="space-y-4 xl:col-span-7">
            <x-ui.card :titulo="'Aforo de hoy · '.$aforo['total'].' presentes'" subtitulo="Entradas sin salida desde medianoche, hora de Lima">
                <div class="flex flex-wrap gap-2">
                    @foreach ($sedes as $s)
                        <x-ui.badge tono="gris">{{ $s->nombre }} · {{ $aforo['sedes'][$s->id] ?? 0 }}</x-ui.badge>
                    @endforeach
                </div>
            </x-ui.card>
            <x-ui.card titulo="Últimos ingresos de hoy" subtitulo="Actualizado tras cada validación">
                @forelse ($recientes as $a)
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3 last:mb-0">
                        <div class="min-w-0">
                            <p class="text-body-bold font-body-bold text-default-font">
                                {{ $a->socio?->nombre_completo }} (N° {{ $a->socio?->numero_socio }})
                            </p>
                            <p class="text-caption font-caption text-subtext-color">
                                {{ $a->sede?->nombre }} · {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}
                                @if ($a->motivo) · {{ $a->motivo }} @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            @if ($a->resultado === 'permitido')
                                <x-ui.badge tono="verde">Permitido</x-ui.badge>
                                @if ($a->salida_en)
                                    <span class="text-caption tabular-nums text-subtext-color">Salida {{ $a->salida_en->copy()->timezone('America/Lima')->format('H:i') }}</span>
                                @elseif ($a->socio)
                                    <form method="POST" action="{{ route('acceso.registrar') }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                                        <input type="hidden" name="sede_id" value="{{ $a->sede_id }}">
                                        <input type="hidden" name="tipo" value="salida">
                                        <input type="hidden" name="busqueda" value="{{ $a->socio->numero_socio }}">
                                        <button type="submit"
                                                data-submit-lock
                                                aria-label="Registrar salida de {{ $a->socio->nombre_completo }}"
                                                class="cursor-pointer rounded-pill bg-surface-lowest px-3 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                                            Salida
                                        </button>
                                    </form>
                                @endif
                            @else
                                <x-ui.badge tono="rojo">Rechazado</x-ui.badge>
                            @endif
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state icono="qr" titulo="Sin ingresos hoy" descripcion="Aún no se han registrado asistencias el día de hoy." />
                @endforelse
            </x-ui.card>
        </div>
    </div>
@endsection
