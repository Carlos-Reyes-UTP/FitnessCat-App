@extends('layouts.app')
@section('titulo', 'Suscripción y contratos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Mi gimnasio · Modalidad Nube</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Suscripción y contratos</h1>
        </div>
        @can('administrar-plataforma')
<x-ui.button @click="$dispatch('abrir-modal', 'nuevo-contrato')">
            Nuevo contrato
        </x-ui.button>
@endcan
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-gimnasio')

    @php
        $hoyLima = \Illuminate\Support\Carbon::now(\App\Modules\Membresias\Services\PlanComercialService::ZONA_HORARIA_NEGOCIO)->toDateString();
        $listaContratos = method_exists($contratos, 'getCollection') ? $contratos->getCollection() : collect($contratos);
        $ofertasMapa = collect($ofertasPorModalidad);
        $estadoPlan = match ($plan['estado'] ?? '') {
            'prueba' => 'Periodo de prueba activo',
            'vigente' => 'Suscripción activa',
            'gracia' => 'Periodo de gracia',
            'solo_lectura' => 'Solo lectura',
            'suspendida' => 'Suscripción suspendida',
            'pendiente' => 'Pendiente de inicio',
            'cancelada' => 'Suscripción cancelada',
            default => 'Sin vigencia',
        };
    @endphp

    {{-- Resumen del plan vigente actual --}}
    <x-ui.card titulo="Plan vigente de la organización" subtitulo="Resumen consolidado de contratos y funciones activas para {{ $organizacion->nombre }}">
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-surface-low px-4 py-3.5">
            <div>
                <p class="text-body-bold font-body-bold text-default-font">
                    {{ ! empty($plan['nivel']) ? 'Plan '.ucfirst($plan['nivel']) : 'Sin plan vigente' }}
                </p>
                <p class="text-caption font-caption text-subtext-color">
                    Modalidad activa: {{ ucfirst($plan['modalidad'] ?? config('fitnesscat.modalidad')) }}
                    · {{ $estadoPlan }}
                    @if ($plan['expira_en'] ?? null)
                        · Fin de cobertura {{ \Illuminate\Support\Carbon::parse($plan['expira_en'])->format('d/m/Y') }}
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (! empty($plan['modo_solo_lectura']) || ($plan['estado'] ?? '') === 'gracia')
                    <x-ui.badge tono="ambar">{{ $estadoPlan }}</x-ui.badge>
                @elseif (! empty($plan['en_prueba']))
                    <x-ui.badge tono="azul">Prueba activa</x-ui.badge>
                @elseif (! empty($plan['nivel']))
                    <x-ui.badge tono="verde">{{ ucfirst($plan['nivel']) }}</x-ui.badge>
                @else
                    <x-ui.badge tono="gris">Sin plan</x-ui.badge>
                @endif
            </div>
        </div>

        @if (! empty($plan['funciones']))
            <div class="mt-4">
                <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">Funciones incluidas</p>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($plan['funciones'] as $fn)
                        <x-ui.badge tono="azul">{{ \App\Support\Etiquetas::funcion((string) $fn) }}</x-ui.badge>
                    @endforeach
                </div>
            </div>
        @endif
    </x-ui.card>

    @php $uso = app(\App\Modules\Membresias\Services\CuotasService::class)->uso($organizacion->id); @endphp
    @include('partials.cuotas-plan', ['titulo' => 'Uso del plan actual', 'limites' => $plan['limites']])

    {{-- Contratos registrados --}}
    <x-ui.card titulo="Contratos de servicio" subtitulo="Contratos en la nube por organización o locales por sede">
        <div class="space-y-3">
            @forelse ($contratos as $contrato)
                @if ($contrato->ofertaRenovacion)
                    @include('partials.cuotas-plan', ['titulo' => 'Pendiente de renovación · '.$contrato->ofertaRenovacion->nombre.' · Desde '.$contrato->siguienteInicio().' al registrar el pago', 'limites' => $contrato->ofertaRenovacion->limites()])
                @endif
                @foreach ($contrato->periodos->filter(fn ($p) => $p->fecha_inicio->toDateString() > $hoyLima) as $futuro)
                    @include('partials.cuotas-plan', ['titulo' => 'Renovación pagada · '.$futuro->oferta->nombre.' · Desde '.$futuro->fecha_inicio->format('d/m/Y'), 'limites' => $futuro->oferta->limites()])
                @endforeach
                @php
                    $periodoActivo = $contrato->periodos->first(
                        fn ($p) => $p->fecha_inicio->toDateString() <= $hoyLima && $p->fin_exclusivo->toDateString() > $hoyLima
                    );
                    $pruebaActiva = $contrato->fecha_cancelacion === null
                        && $contrato->inicio_prueba->toDateString() <= $hoyLima
                        && $contrato->fin_prueba_exclusivo->toDateString() > $hoyLima;

                    $ofertaActual = $periodoActivo?->oferta ?? $contrato->ofertaInicial;

                    if ($contrato->modalidad === 'nube' && ! empty($plan['modo_solo_lectura'])) {
                        $badgeLabel = $estadoPlan;
                        $badgeTono = 'rojo';
                    } elseif ($contrato->modalidad === 'nube' && $plan['estado'] === 'gracia') {
                        $badgeLabel = $estadoPlan;
                        $badgeTono = 'ambar';
                    } elseif ($contrato->fecha_cancelacion !== null && ! $periodoActivo) {
                        $badgeLabel = 'Cancelado';
                        $badgeTono = 'rojo';
                    } elseif ($periodoActivo !== null) {
                        $badgeLabel = 'Activo';
                        $badgeTono = 'verde';
                    } elseif ($pruebaActiva) {
                        $badgeLabel = 'En prueba';
                        $badgeTono = 'azul';
                    } else {
                        $badgeLabel = 'Vencido';
                        $badgeTono = 'ambar';
                    }
                @endphp

                <article class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-surface-low px-5 py-4">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-body-bold font-body-bold text-default-font">
                                Contrato #{{ $contrato->id }} · {{ $contrato->modalidad === 'local' ? 'Local' : 'Nube' }}
                            </span>
                            <x-ui.badge :tono="$badgeTono">{{ $badgeLabel }}</x-ui.badge>
                            @if ($contrato->fundador)
                                <x-ui.badge tono="azul">Fundador</x-ui.badge>
                            @endif
                        </div>

                        <p class="text-caption font-caption text-default-font">
                            Oferta: <span class="font-medium">{{ $ofertaActual?->nombre ?? 'Oferta #'.$contrato->oferta_inicial_id }}</span>
                            @if ($ofertaActual && $contrato->ofertaInicial && $ofertaActual->id !== $contrato->ofertaInicial->id)
                                <span class="text-subtext-color">(Inicial: {{ $contrato->ofertaInicial->nombre }})</span>
                            @endif
                            ·
                            @if ($contrato->modalidad === 'local')
                                Sede: <span class="font-medium">{{ $contrato->sede?->nombre ?? 'Sede #'.$contrato->sede_id }}</span>
                            @else
                                Alcance: <span class="font-medium">Organización completa</span>
                            @endif
                        </p>

                        <p class="font-mono text-caption text-subtext-color">
                            Prueba: {{ $contrato->inicio_prueba?->format('d/m/Y') }} → {{ $contrato->fin_prueba_exclusivo?->format('d/m/Y') }}
                            · Periodos pagados: {{ $contrato->periodos->count() }}
                            @if ($periodoActivo)
                                · Vigente hasta {{ $periodoActivo->fin_exclusivo?->copy()->subDay()->format('d/m/Y') }}
                            @endif
                            @if ($contrato->fecha_cancelacion)
                                · Cancelado el {{ $contrato->fecha_cancelacion->format('d/m/Y') }}
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-ui.button variant="ghost" :href="route('suscripcion.periodos', $contrato->id)">
                            Periodos
                        </x-ui.button>

                        @if ($contrato->modalidad === 'local' && auth()->user()->can('administrar-plataforma') && Route::has('suscripcion.licencia'))
                            <x-ui.button variant="outlined" :href="route('suscripcion.licencia', $contrato->id)">
                                Licencia local
                            </x-ui.button>
                        @endif

                        @if ($contrato->fecha_cancelacion === null)
                            <form method="POST"
                                  action="{{ route('suscripcion.contratos.cancelar', $contrato->id) }}"
                                  data-confirmar="El contrato dejará de renovarse al finalizar los periodos ya pagados."
                                  data-confirmar-titulo="¿Cancelar contrato?"
                                  data-confirmar-boton="Sí, cancelar">
                                @csrf
                                @method('PATCH')
                                <x-ui.button type="submit" variant="danger">Cancelar</x-ui.button>
                            </form>
                        @endif
                    </div>
                </article>
            @empty
                <x-ui.empty-state icono="card"
                                  titulo="Sin contratos registrados"
                                  descripcion="Crea un contrato en modalidad Nube o Local para gestionar periodos y licencias.">
                    <x-slot:accion>
                        @can('administrar-plataforma')
<x-ui.button @click="$dispatch('abrir-modal', 'nuevo-contrato')">Crear contrato</x-ui.button>
@endcan
                    </x-slot:accion>
                </x-ui.empty-state>
            @endforelse
        </div>

        @if (method_exists($contratos, 'hasPages') && $contratos->hasPages())
            <div class="mt-4 border-t border-solid border-surface-high pt-4">
                <x-ui.pagination :paginator="$contratos" />
            </div>
        @endif
    </x-ui.card>

    {{-- Comparador de planes (Nube y Local) --}}
    <div class="w-full space-y-4" x-data="{ modalidadComparador: 'nube' }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-title-large font-title-large text-default-font">Comparar y mejorar plan</h2>
                <p class="text-caption font-caption text-subtext-color">La central aplica mejoras y reducciones al renovar, sin prorratear el periodo actual.</p>
            </div>

            <div class="inline-flex rounded-pill bg-surface-low p-1">
                <button type="button"
                        @click="modalidadComparador = 'nube'"
                        :class="modalidadComparador === 'nube' ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="cursor-pointer rounded-pill px-5 py-2 text-caption font-caption transition">
                    Nube (SaaS)
                </button>
                <button type="button"
                        @click="modalidadComparador = 'local'"
                        :class="modalidadComparador === 'local' ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="cursor-pointer rounded-pill px-5 py-2 text-caption font-caption transition">
                    Local (Offline)
                </button>
            </div>
        </div>

        @foreach (['nube', 'local'] as $mod)
            @php
                $ofertasMod = collect($ofertasMapa->get($mod, collect()));
                $contratoMatch = $listaContratos->first(fn ($c) => $c->modalidad === $mod && $c->fecha_cancelacion === null)
                    ?? $listaContratos->first(fn ($c) => $c->modalidad === $mod);
            @endphp
            <div x-show="modalidadComparador === '{{ $mod }}'" x-cloak class="grid w-full gap-6 md:grid-cols-3">
                @forelse ($ofertasMod as $oferta)
                    <div class="card-enter flex flex-col justify-between rounded-card bg-surface-lowest p-6">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-caption font-label-medium uppercase text-subtext-color">{{ $oferta->modalidad }}</span>
                                <x-ui.badge tono="azul">{{ ucfirst($oferta->nivel) }}</x-ui.badge>
                            </div>
                            <h3 class="mt-2 text-title-large font-title-large text-default-font">{{ $oferta->nombre }}</h3>

                            <div class="mt-5 flex items-baseline gap-1">
                                <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">
                                    {{ \App\Support\Dinero::formato((int) $oferta->mensualidad_centimos, $oferta->moneda ?? null) }}
                                </span>
                                <span class="text-caption font-caption text-subtext-color">/ mes</span>
                            </div>
                            @if ((int) $oferta->alta_centimos > 0)
                                <p class="mt-1 text-caption font-caption tabular-nums text-subtext-color">
                                    Alta inicial: {{ \App\Support\Dinero::formato((int) $oferta->alta_centimos, $oferta->moneda ?? null) }}
                                </p>
                            @endif

                            <dl class="mt-4 space-y-1 text-caption">
                                @foreach (\App\Modules\Membresias\Services\CuotasService::RECURSOS as $clave => $nombre)
                                    <div class="flex justify-between gap-2"><dt>{{ $nombre }}</dt><dd>{{ $oferta->limites()[$clave] ?? 'Sin tope' }}</dd></div>
                                @endforeach
                            </dl>
                            <ul class="mt-5 space-y-2 border-t border-solid border-surface-high pt-4 text-caption font-caption text-subtext-color">
                                @foreach ($oferta->funciones as $fn)
                                    <li class="flex items-center gap-2">
                                        <x-ui.icon name="check" class="text-[16px] text-success-text" />
                                        <span>{{ \App\Support\Etiquetas::funcion((string) $fn->funcion) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="mt-6 pt-4">
                            @can('administrar-plataforma')
                            @if ($contratoMatch)
                                <x-ui.button variant="outlined"
                                             :href="route('suscripcion.periodos', ['id' => $contratoMatch->id, 'oferta_id' => $oferta->id])"
                                             class="w-full">
                                    Mejorar plan / Registrar periodo
                                </x-ui.button>
                            @else
                                <x-ui.button variant="ghost"
                                             type="button"
                                             @click="$dispatch('abrir-modal', 'nuevo-contrato')"
                                             class="w-full">
                                    Crear contrato {{ $mod === 'nube' ? 'Nube' : 'Local' }}
                                </x-ui.button>
                            @endif
                            @endcan
                        </div>
                    </div>
                @empty
                    <div class="md:col-span-3">
                        <x-ui.empty-state icono="card"
                                          titulo="Sin ofertas para modalidad {{ ucfirst($mod) }}"
                                          descripcion="No hay ofertas comerciales registradas para esta modalidad." />
                    </div>
                @endforelse
            </div>
        @endforeach
    </div>
@endsection

@can('administrar-plataforma')
@push('modales')
    <x-ui.modal id="nuevo-contrato"
                titulo="Nuevo contrato de servicio"
                subtitulo="Configura modalidad, oferta inicial y días de prueba"
                maxWidth="max-w-[500px]">
        <form method="POST"
              action="{{ route('suscripcion.contratos.store') }}"
              x-data="{ modalidad: @js(old('modalidad', 'nube')) }"
              class="space-y-4">
            @csrf

            <x-ui.select id="nuevo-contrato-modalidad"
                         name="modalidad"
                         label="Modalidad"
                         x-model="modalidad"
                         required>
                <option value="nube">Nube (SaaS multi-sede)</option>
                <option value="local">Local (instalación por sede)</option>
            </x-ui.select>

            <div x-show="modalidad === 'local'" x-cloak>
                <x-ui.select id="nuevo-contrato-sede"
                             name="sede_id"
                             label="Sede"
                             ::disabled="modalidad !== 'local'"
                             ::required="modalidad === 'local'">
                    <option value="">Selecciona una sede…</option>
                    @foreach ($sedes as $sede)
                        <option value="{{ $sede->id }}" @selected((string) old('sede_id') === (string) $sede->id)>
                            {{ $sede->nombre }} ({{ $sede->codigo }})
                        </option>
                    @endforeach
                </x-ui.select>
            </div>

            <div x-show="modalidad === 'nube'">
                <x-ui.select id="nuevo-oferta-nube"
                             name="oferta_inicial_id"
                             label="Oferta inicial (Nube)"
                             ::disabled="modalidad !== 'nube'"
                             ::required="modalidad === 'nube'">
                    @foreach (collect($ofertasMapa->get('nube', collect())) as $oferta)
                        <option value="{{ $oferta->id }}" @selected((string) old('oferta_inicial_id') === (string) $oferta->id)>
                            {{ $oferta->nombre }} · {{ \App\Support\Dinero::formato((int) $oferta->mensualidad_centimos, $oferta->moneda ?? null) }}/mes
                        </option>
                    @endforeach
                </x-ui.select>
            </div>

            <div x-show="modalidad === 'local'" x-cloak>
                <x-ui.select id="nuevo-oferta-local"
                             name="oferta_inicial_id"
                             label="Oferta inicial (Local)"
                             ::disabled="modalidad !== 'local'"
                             ::required="modalidad === 'local'">
                    @foreach (collect($ofertasMapa->get('local', collect())) as $oferta)
                        <option value="{{ $oferta->id }}" @selected((string) old('oferta_inicial_id') === (string) $oferta->id)>
                            {{ $oferta->nombre }} · {{ \App\Support\Dinero::formato((int) $oferta->mensualidad_centimos, $oferta->moneda ?? null) }}/mes
                        </option>
                    @endforeach
                </x-ui.select>
            </div>

            <x-ui.input id="nuevo-contrato-dias-prueba"
                        name="dias_prueba"
                        label="Días de prueba gratuita"
                        type="number"
                        min="1"
                        max="90"
                        step="1"
                        :value="old('dias_prueba', 14)"
                        required />

            <div x-show="modalidad === 'nube'">
                <label class="flex cursor-pointer items-center gap-3 rounded-2xl bg-surface-low px-4 py-3 text-body font-body text-default-font">
                    <input type="checkbox"
                           name="fundador"
                           value="1"
                           :disabled="modalidad !== 'nube'"
                           @checked(old('fundador'))
                           class="size-4 accent-brand-primary">
                    <span>
                        <span class="block text-body-bold font-body-bold">Marcar como fundador</span>
                        <span class="block text-caption font-caption text-subtext-color">Disponible únicamente para contratos en modalidad Nube.</span>
                    </span>
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-contrato')">
                    Cancelar
                </x-ui.button>
                <x-ui.button type="submit">Crear contrato</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
@endcan
