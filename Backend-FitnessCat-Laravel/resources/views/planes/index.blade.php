@extends('layouts.app')
@section('titulo', 'Planes y tarifas')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Planes y tarifas del gimnasio</h1>
        </div>
        @permiso('precios.cambiar')
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-plan')">Crear tarifa</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-socios')

    @php
        $tabInicial = 'tarifas';
        if ($errors->hasAny(['matricula', 'matricula_tras_dias', 'tolerancia_dias', 'abono_minimo_porcentaje', 'plazo_saldo_dias'])) {
            $tabInicial = 'reglas';
        } elseif ($errors->hasAny(['valor', 'importe', 'desde', 'hasta', 'plan_id', 'tipo'])) {
            $tabInicial = 'promociones';
        }
    @endphp

    @if ($editaPolitica)
        <x-ui.tabs etiqueta="Configuración comercial"
                   :activo="$tabInicial"
                   :tabs="[
                       'tarifas' => 'Tarifas ('.$planes->count().')',
                       'promociones' => 'Promociones ('.$promociones->count().')',
                       'reglas' => 'Reglas',
                   ]"
                   class="w-full">
            <div x-show="tab === 'tarifas'" role="tabpanel" :id="$id('panel', 'tarifas')" :aria-labelledby="$id('tab', 'tarifas')">
    @endif

    <div class="grid w-full gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse ($planes as $plan)
            <div class="card-enter flex flex-col justify-between gap-4 rounded-card bg-surface-lowest p-6 dark:border dark:border-solid dark:border-surface-high">
                <div>
                    <div class="flex items-start justify-between gap-2">
                        <h2 class="text-title-medium font-title-medium text-default-font">{{ $plan->nombre }}</h2>
                        @if ($plan->retirado_en === null)
                            <x-ui.badge tono="verde">Activo</x-ui.badge>
                        @else
                            <x-ui.badge tono="gris">Retirado</x-ui.badge>
                        @endif
                    </div>

                    <p class="mt-3 text-kpi-value font-kpi-value tabular-nums text-default-font">
                        {{ \App\Support\Dinero::formato((int) $plan->precio_centimos, $moneda) }}
                    </p>
                    <p class="mt-1 text-caption font-caption text-subtext-color">
                        Duración: {{ $plan->duracion }} {{ $plan->unidad === 'mes' ? ($plan->duracion === 1 ? 'mes' : 'meses') : ($plan->duracion === 1 ? 'día' : 'días') }}
                    </p>
                    @if ($plan->sesiones || $plan->hora_inicio)
                        <p class="mt-1.5 text-caption font-caption text-subtext-color tabular-nums">
                            @if ($plan->sesiones) {{ $plan->sesiones }} sesiones @endif
                            @if ($plan->sesiones && $plan->hora_inicio) · @endif
                            @if ($plan->hora_inicio) {{ substr($plan->hora_inicio, 0, 5) }}–{{ substr($plan->hora_fin, 0, 5) }} @endif
                        </p>
                    @endif
                </div>

                @permiso('precios.cambiar')
                    <div class="flex items-center gap-2 pt-4">
                        <button type="button" @click="$dispatch('abrir-modal', 'editar-plan-{{ $plan->id }}')"
                                class="flex-1 rounded-pill bg-surface-low px-4 py-2 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-container">
                            Editar
                        </button>
                        <form method="POST" action="{{ route('planes.estado', $plan->id) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit" data-submit-lock
                                    class="rounded-pill bg-surface-low px-4 py-2 text-caption font-caption text-subtext-color cursor-pointer hover:bg-surface-container hover:text-default-font">
                                {{ $plan->retirado_en === null ? 'Retirar' : 'Reactivar' }}
                            </button>
                        </form>
                    </div>
                @endpermiso
            </div>

            @permiso('precios.cambiar')
                @push('modales')
                    <x-ui.modal id="editar-plan-{{ $plan->id }}" titulo="Editar tarifa" subtitulo="{{ $plan->nombre }}">
                        <form method="POST" action="{{ route('planes.update', $plan->id) }}" class="space-y-4">
                            @csrf
                            @method('PUT')
                            <x-ui.input id="editar-plan-{{ $plan->id }}-nombre" name="nombre" label="Nombre del plan" :value="$plan->nombre" required />
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.input id="editar-plan-{{ $plan->id }}-duracion" name="duracion" label="Duración" type="number" min="1" :value="$plan->duracion" required />
                                <x-ui.select id="editar-plan-{{ $plan->id }}-unidad" name="unidad" label="Unidad" :value="$plan->unidad" :options="['dia' => 'Días', 'mes' => 'Meses']" required />
                            </div>
                            <x-ui.input id="editar-plan-{{ $plan->id }}-precio" name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0"
                                        :value="number_format($plan->precio_centimos / 100, 2, '.', '')" required />
                            @include('planes.condiciones', ['tarifa' => $plan, 'prefijo' => 'editar-plan-'.$plan->id])
                            <div class="flex justify-end gap-2 pt-2">
                                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-plan-{{ $plan->id }}')">Cancelar</x-ui.button>
                                <x-ui.button type="submit">Guardar cambios</x-ui.button>
                            </div>
                        </form>
                    </x-ui.modal>
                @endpush
            @endpermiso
        @empty
            <div class="md:col-span-2 lg:col-span-3">
                <x-ui.empty-state icono="tag" titulo="Sin tarifas creadas" descripcion="Crea tu primera tarifa (por ejemplo, Mensualidad o Pase Diario) para empezar a vender membresías." />
            </div>
        @endforelse
    </div>

    @if ($editaPolitica)
            </div>
            <div x-show="tab === 'promociones'" role="tabpanel" :id="$id('panel', 'promociones')" :aria-labelledby="$id('tab', 'promociones')" x-cloak>
                @include('membresias.promociones')
            </div>
            <div x-show="tab === 'reglas'" role="tabpanel" :id="$id('panel', 'reglas')" :aria-labelledby="$id('tab', 'reglas')" x-cloak>
                @include('membresias.politica')
            </div>
        </x-ui.tabs>
    @endif
@endsection

@permiso('precios.cambiar')
    @push('modales')
        <x-ui.modal id="nuevo-plan" titulo="Nueva tarifa de membresía" subtitulo="Define el nombre, duración y precio para tus socios">
            <form method="POST" action="{{ route('planes.store') }}" class="space-y-4">
                @csrf
                <x-ui.input id="nuevo-plan-nombre" name="nombre" label="Nombre del plan" placeholder="Ej. Mensualidad Full" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input id="nuevo-plan-duracion" name="duracion" label="Duración" type="number" min="1" value="1" required />
                    <x-ui.select id="nuevo-plan-unidad" name="unidad" label="Unidad" value="mes" :options="['dia' => 'Días', 'mes' => 'Meses']" required />
                </div>
                <x-ui.input id="nuevo-plan-precio" name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0" placeholder="80.00" required />
                @include('planes.condiciones', ['tarifa' => null, 'prefijo' => 'nuevo-plan'])
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-plan')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Crear tarifa</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
