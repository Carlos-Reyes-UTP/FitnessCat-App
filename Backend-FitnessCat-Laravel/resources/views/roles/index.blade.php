@extends('layouts.app')
@section('titulo', 'Roles y permisos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Roles y permisos</h1>
        </div>
        @if ($puedePersonalizar)
            <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-rol')">Crear rol personalizado</x-ui.button>
        @endif
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    @if (! $puedePersonalizar)
        <div class="flex w-full items-center justify-between gap-4 rounded-card bg-alert-bg px-6 py-4 text-alert-text mobile:flex-col mobile:items-start">
            <div>
                <p class="text-body-bold font-body-bold">Roles predeterminados activos</p>
                <p class="text-caption font-caption">Los 8 roles del sistema ya están listos para usar. Para crear roles nuevos o modificar permisos necesitas la licencia Profesional.</p>
            </div>
            <x-ui.button :href="route('planes.saas')" variant="outlined">Ver licencias</x-ui.button>
        </div>
    @endif

    <div class="grid w-full gap-4 lg:grid-cols-2">
        @foreach ($roles as $rol)
            @php
                $codigosRol = $rol->permisos->pluck('codigo')->all();
            @endphp
            <div class="card-enter flex flex-col gap-4 rounded-card bg-surface-lowest p-6" x-data="{ expandido: false, editando: false }">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-title-medium font-title-medium text-default-font">{{ $rol->nombre }}</h2>
                            @if ($rol->predeterminado === 1)
                                <x-ui.badge tono="gris">Predeterminado</x-ui.badge>
                            @else
                                <x-ui.badge tono="azul">Personalizado</x-ui.badge>
                            @endif
                        </div>
                        <p class="mt-0.5 text-caption font-caption text-subtext-color">
                            {{ count($codigosRol) }} permisos · {{ $rol->asignaciones_count }} asignaciones
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        @if ($puedePersonalizar)
                            <button type="button" @click="editando = !editando"
                                    class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font hover:bg-surface-container">
                                <span x-text="editando ? 'Cerrar matriz' : 'Matriz permisos'">Matriz permisos</span>
                            </button>
                            @if ($rol->predeterminado === 0 && $rol->asignaciones_count === 0)
                                <form method="POST" action="{{ route('roles.destroy', $rol->id) }}"
                                      data-confirmar="El rol {{ $rol->nombre }} se eliminará permanentemente."
                                      data-confirmar-titulo="¿Eliminar rol?"
                                      data-confirmar-boton="Sí, eliminar">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded-pill bg-error-bg px-3 py-1.5 text-caption font-caption text-error-text hover:opacity-90">
                                        Eliminar
                                    </button>
                                </form>
                            @endif
                        @endif
                    </div>
                </div>

                {{-- Resumen legible y desplegable de permisos --}}
                <div x-show="!editando" class="space-y-3">
                    <div x-show="!expandido" class="flex flex-wrap items-center gap-1.5">
                        @foreach ($rol->permisos->take(6) as $perm)
                            <span class="rounded-pill bg-surface-low px-3 py-1 text-caption font-caption text-subtext-color">{{ $perm->descripcion }}</span>
                        @endforeach
                        @if ($rol->permisos->count() > 6)
                            <button type="button" @click="expandido = true"
                                    class="rounded-pill bg-surface-container px-3 py-1 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">
                                +{{ $rol->permisos->count() - 6 }} más · Ver todos
                            </button>
                        @endif
                    </div>

                    <div x-show="expandido" x-cloak class="space-y-3 border-t border-solid border-surface-high pt-3">
                        <div class="grid gap-2.5 sm:grid-cols-2">
                            @foreach ($rol->permisos->groupBy(fn ($p) => explode('.', $p->codigo)[0]) as $mod => $items)
                                <div class="rounded-2xl bg-surface-low p-3">
                                    <p class="mb-1.5 text-label-medium font-label-medium uppercase text-subtext-color">{{ \App\Support\Etiquetas::moduloPermiso($mod) }}</p>
                                    <ul class="space-y-1 text-caption font-caption text-default-font">
                                        @foreach ($items as $p)
                                            <li class="flex items-center gap-1.5">
                                                <x-ui.icon name="check" class="text-[14px] text-success-text" />
                                                <span>{{ $p->descripcion }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                        <button type="button" @click="expandido = false"
                                class="rounded-pill bg-surface-low px-3.5 py-1 text-caption font-caption text-subtext-color cursor-pointer hover:bg-surface-container hover:text-default-font">
                            Ocultar detalle
                        </button>
                    </div>
                </div>

                {{-- Matriz de permisos agrupada por módulo --}}
                @if ($puedePersonalizar)
                    <form x-show="editando" x-cloak method="POST" action="{{ route('roles.permisos', $rol->id) }}" class="space-y-4 border-t border-solid border-surface-high pt-4">
                        @csrf
                        @method('PUT')
                        <div class="grid gap-3 sm:grid-cols-2">
                            @foreach ($permisosAgrupados as $modulo => $lista)
                                <div class="rounded-2xl bg-surface-low p-3">
                                    <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">{{ \App\Support\Etiquetas::moduloPermiso($modulo) }}</p>
                                    <div class="space-y-1.5">
                                        @foreach ($lista as $perm)
                                            <label class="flex cursor-pointer items-center gap-2 text-caption font-caption text-default-font">
                                                <input type="checkbox" name="permisos[]" value="{{ $perm->codigo }}"
                                                       @checked(in_array($perm->codigo, $codigosRol, true))
                                                       class="accent-brand-primary">
                                                <span>{{ $perm->descripcion }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="flex justify-end">
                            <x-ui.button type="submit">Guardar cambios</x-ui.button>
                        </div>
                    </form>
                @endif
            </div>
        @endforeach
    </div>
@endsection

@if ($puedePersonalizar)
    @push('modales')
        <x-ui.modal id="nuevo-rol" titulo="Nuevo rol personalizado" subtitulo="Define un nombre y selecciona sus permisos" maxWidth="max-w-2xl">
            <form method="POST" action="{{ route('roles.store') }}" class="space-y-4">
                @csrf
                <x-ui.input name="nombre" label="Nombre del rol" placeholder="Ej. Supervisor Nocturno" required />

                <div class="grid max-h-72 gap-3 overflow-y-auto sm:grid-cols-2">
                    @foreach ($permisosAgrupados as $modulo => $lista)
                        <div class="rounded-2xl bg-surface-low p-3">
                            <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">{{ \App\Support\Etiquetas::moduloPermiso($modulo) }}</p>
                            <div class="space-y-1.5">
                                @foreach ($lista as $perm)
                                    <label class="flex cursor-pointer items-center gap-2 text-caption font-caption text-default-font">
                                        <input type="checkbox" name="permisos[]" value="{{ $perm->codigo }}" class="accent-brand-primary">
                                        <span>{{ $perm->descripcion }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-rol')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Crear rol</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endif
