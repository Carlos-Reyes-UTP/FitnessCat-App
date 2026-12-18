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

    <div class="w-full rounded-card bg-surface-low px-5 py-3.5 text-caption font-caption text-subtext-color">
        Crea las tarifas de membresía que ofreces a tus socios (pases diarios, mensuales, trimestrales, etc.). Si cambias un precio, las membresías ya vendidas conservan el monto original.
    </div>

    <div class="grid w-full gap-4 md:grid-cols-2 lg:grid-cols-3">
        @forelse ($planes as $plan)
            <div class="card-enter flex flex-col justify-between gap-4 rounded-card bg-surface-lowest p-6">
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
                            <button type="submit"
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
                            <x-ui.input name="nombre" label="Nombre del plan" :value="$plan->nombre" required />
                            <div class="grid gap-3 sm:grid-cols-2">
                                <x-ui.input name="duracion" label="Duración" type="number" min="1" :value="$plan->duracion" required />
                                <x-ui.select name="unidad" label="Unidad" :value="$plan->unidad" :options="['dia' => 'Días', 'mes' => 'Meses']" required />
                            </div>
                            @include('planes.condiciones', ['tarifa' => $plan])
                <x-ui.input name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0"
                                        :value="number_format($plan->precio_centimos / 100, 2, '.', '')" required />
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
@endsection

@permiso('precios.cambiar')
    @push('modales')
        <x-ui.modal id="nuevo-plan" titulo="Nueva tarifa de membresía" subtitulo="Define el nombre, duración y precio para tus socios">
            <form method="POST" action="{{ route('planes.store') }}" class="space-y-4">
                @csrf
                <x-ui.input name="nombre" label="Nombre del plan" placeholder="Ej. Mensualidad Full" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input name="duracion" label="Duración" type="number" min="1" value="1" required />
                    <x-ui.select name="unidad" label="Unidad" value="mes" :options="['dia' => 'Días', 'mes' => 'Meses']" required />
                </div>
                @include('planes.condiciones', ['tarifa' => null])
                <x-ui.input name="precio" label="Precio ({{ $moneda }})" type="number" step="0.01" min="0" placeholder="80.00" required />
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-plan')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Crear tarifa</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
