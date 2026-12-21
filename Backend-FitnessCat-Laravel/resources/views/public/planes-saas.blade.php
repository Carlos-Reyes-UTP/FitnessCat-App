@extends('layouts.guest')
@section('titulo', 'Planes comerciales')

@section('fullbleed')
<div class="min-h-screen bg-background px-4 py-8 sm:px-8" x-data="{ modalidad: 'nube' }">
    <div class="mx-auto max-w-6xl">
        <header class="mb-10 flex flex-wrap items-center justify-between gap-4">
            <a href="{{ route('login') }}" class="text-title-large font-title-large text-default-font">FitnessCat</a>
            <div class="flex items-center gap-2">
                <button type="button" @click="$store.tema.alternar()"
                        class="inline-flex size-10 items-center justify-center rounded-pill bg-surface-low text-subtext-color hover:bg-surface-container"
                        aria-label="Cambiar tema">
                    <x-ui.icon name="moon" class="text-[18px]" />
                </button>
                <x-ui.button variant="outlined" :href="route('login')">Iniciar sesión</x-ui.button>

            </div>
        </header>

        <div class="mx-auto max-w-2xl text-center">
            <p class="text-caption font-label-medium uppercase tracking-widest text-subtext-color">Modalidad Local o Nube</p>
            <h1 class="mt-2 text-display-hero font-display-hero text-default-font mobile:text-headline-medium">Elige el plan ideal para tu gimnasio</h1>
            <p class="mt-3 text-body font-body text-subtext-color">Elige Nube o Local y consulta el plan que te interesa por WhatsApp.</p>

            <div class="mt-6 inline-flex rounded-pill bg-surface-low p-1">
                <button type="button" @click="modalidad = 'nube'"
                        :class="modalidad === 'nube' ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="rounded-pill px-5 py-2 text-caption font-caption transition">
                    Nube (SaaS)
                </button>
                <button type="button" @click="modalidad = 'local'"
                        :class="modalidad === 'local' ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                        class="rounded-pill px-5 py-2 text-caption font-caption transition">
                    Local (Offline)
                </button>
            </div>
        </div>

        @foreach (['nube', 'local'] as $mod)
            <div x-show="modalidad === '{{ $mod }}'" x-cloak class="mt-10 grid gap-6 md:grid-cols-3">
                @forelse ($ofertasPorModalidad->get($mod, collect()) as $oferta)
                    <div class="card-enter flex flex-col justify-between rounded-card bg-surface-lowest p-6">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-caption font-label-medium uppercase text-subtext-color">{{ $oferta->modalidad }}</span>
                                <x-ui.badge tono="azul">{{ ucfirst($oferta->nivel) }}</x-ui.badge>
                            </div>
                            <h2 class="mt-2 text-title-large font-title-large text-default-font">{{ $oferta->nombre }}</h2>

                            <div class="mt-5 flex items-baseline gap-1">
                                <span class="text-kpi-value font-kpi-value tabular-nums text-default-font">
                                    {{ \App\Support\Dinero::formato((int) $oferta->mensualidad_centimos) }}
                                </span>
                                <span class="text-caption font-caption text-subtext-color">/ mes</span>
                            </div>
                            @if ((int) $oferta->alta_centimos > 0)
                                <p class="mt-1 text-caption font-caption tabular-nums text-subtext-color">
                                    Alta inicial: {{ \App\Support\Dinero::formato((int) $oferta->alta_centimos) }}
                                </p>
                            @endif

                            <ul class="mt-6 space-y-2 border-t border-solid border-surface-high pt-4 text-caption font-caption text-subtext-color">
                                @foreach ($oferta->funciones as $fn)
                                    <li class="flex items-center gap-2">
                                        <x-ui.icon name="check" class="text-[16px] text-success-text" />
                                        <span>{{ str_replace('_', ' ', ucfirst($fn->funcion)) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="mt-6 pt-4">
                            @php
                                $plan = $oferta->nivel === 'basico' ? 'Básico' : ucfirst($oferta->nivel);
                                $modalidad = $mod === 'nube' ? 'Nube' : 'Local';
                                $mensaje = "¡Hola, FitnessCat! Me interesa el plan {$plan} en modalidad {$modalidad} para mi gimnasio. ¿Podrían contarme qué incluye y cómo contratarlo?";
                                $whatsapp = 'https://wa.me/51935460673?text='.rawurlencode($mensaje);
                            @endphp
                            <x-ui.button :href="$whatsapp" class="w-full" target="_blank" rel="noopener noreferrer"
                                aria-label="Consultar plan {{ $plan }} · {{ $modalidad }} por WhatsApp">
                                Consultar plan
                            </x-ui.button>
                        </div>
                    </div>
                @empty
                    <div class="md:col-span-3">
                        <x-ui.empty-state titulo="Sin ofertas registradas" descripcion="Ejecuta el seeder de ofertas comerciales para ver los planes aquí." />
                    </div>
                @endforelse
            </div>
        @endforeach
    </div>
</div>
@endsection
