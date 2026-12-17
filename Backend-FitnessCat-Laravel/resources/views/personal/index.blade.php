@extends('layouts.app')
@section('titulo', 'Personal')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Equipo y Sedes</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Personal &amp; Equipo</h1>
        </div>
        <x-ui.button @click="$dispatch('abrir-modal', 'nuevo-personal')">Nuevo colaborador</x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-equipo')

    {{-- Barra de búsqueda y filtros --}}
    <div class="w-full rounded-card bg-surface-lowest px-5 py-4">
        <form method="GET" action="{{ route('personal.index') }}" class="flex flex-wrap items-center gap-2.5">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar por nombre o correo..."
                   class="min-w-56 flex-1 rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2 text-caption font-caption text-default-font outline-none focus:border-brand-primary">

            @if ($sedes->count() > 1)
                <select name="sede_id" onchange="this.form.submit()"
                        class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                    <option value="">Todas las sedes</option>
                    @foreach ($sedes as $s)
                        <option value="{{ $s->id }}" @selected((int) $filtros['sede_id'] === (int) $s->id)>{{ $s->nombre }}</option>
                    @endforeach
                </select>
            @endif

            <select name="rol_id" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                <option value="">Todos los roles</option>
                @foreach ($roles as $r)
                    <option value="{{ $r->id }}" @selected((int) $filtros['rol_id'] === (int) $r->id)>{{ $r->nombre }}</option>
                @endforeach
            </select>

            <select name="estado" onchange="this.form.submit()"
                    class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-2 text-caption font-caption text-default-font">
                <option value="activos" @selected($filtros['estado'] === 'activos')>Solo activos</option>
                <option value="inactivos" @selected($filtros['estado'] === 'inactivos')>Inactivos</option>
                <option value="todos" @selected($filtros['estado'] === 'todos')>Todos</option>
            </select>

            <button type="submit" class="rounded-pill bg-surface-container px-4 py-2 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">
                Filtrar
            </button>
        </form>
    </div>

    {{-- Grid de tarjetas de persona --}}
    @if ($miembros->isEmpty())
        <div class="w-full rounded-card bg-surface-lowest p-6">
            <x-ui.empty-state icono="users" titulo="Sin colaboradores encontrados" descripcion="Ajusta los filtros o agrega un nuevo miembro a tu equipo." />
        </div>
    @else
        <div class="grid w-full gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($miembros as $m)
                @php
                    $asignacionPrincipal = $m->asignacionesRoles->first();
                    $nombre = $m->usuario?->nombre ?? 'Colaborador';
                    $partes = preg_split('/\s+/', trim($nombre)) ?: [];
                    $iniciales = strtoupper(mb_substr($partes[0] ?? '?', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
                    $activo = $m->desactivado_en === null;
                @endphp

                <article class="fc-card-container card-enter flex flex-col justify-between gap-3 rounded-card bg-surface-lowest p-4">
                    {{-- Cabecera: Avatar con anillo de estado + Nombre + Estado --}}
                    <div class="flex items-start justify-between gap-2.5">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span @class([
                                'grid size-10 shrink-0 place-items-center rounded-pill bg-surface-low text-caption font-body-bold text-default-font ring-2',
                                'ring-success-text/60' => $activo,
                                'ring-error-text/50 opacity-70' => ! $activo,
                            ])>
                                {{ $iniciales }}
                            </span>
                            <div class="min-w-0">
                                <h2 class="truncate text-body-bold font-body-bold text-default-font">{{ $nombre }}</h2>
                                <p class="truncate text-caption font-caption text-subtext-color">{{ $m->usuario?->correo }}</p>
                            </div>
                        </div>

                        @if ($activo)
                            <x-ui.badge tono="verde">Activo</x-ui.badge>
                        @else
                            <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                        @endif
                    </div>

                    {{-- Cuerpo: Roles y sedes --}}
                    <div class="space-y-2.5">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($m->asignacionesRoles as $asig)
                                <x-ui.badge tono="azul">
                                    {{ $asig->rol?->nombre }}
                                    @if ($asig->sede && $sedes->count() > 1) · {{ $asig->sede->codigo }} @endif
                                    @if ($asig->area) · {{ $asig->area->nombre }} @endif
                                </x-ui.badge>
                            @endforeach
                        </div>

                        <div class="flex items-center justify-between rounded-2xl bg-surface-low px-3.5 py-2.5 text-caption font-caption text-subtext-color">
                            <span>Sede asignada</span>
                            <span class="font-medium text-default-font">
                                @if ($m->tieneAccesoATodasLasSedes())
                                    {{ $sedes->count() <= 1 ? ($sedes->first()?->nombre ?? 'Sede principal') : 'Todas las sedes' }}
                                @else
                                    {{ $m->sedes->pluck('nombre')->join(', ') ?: '—' }}
                                @endif
                            </span>
                        </div>
                    </div>

                    {{-- Pie: Acciones directas --}}
                    <footer class="flex items-center justify-end gap-2 border-t border-solid border-surface-high pt-3">
                        <button type="button" @click="$dispatch('abrir-modal', 'editar-personal-{{ $m->id }}')"
                                class="rounded-pill bg-surface-low px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-container">
                            Editar
                        </button>
                        <form method="POST" action="{{ route('personal.estado', $m->id) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="rounded-pill bg-surface-low px-4 py-1.5 text-caption font-caption text-subtext-color cursor-pointer hover:bg-surface-container hover:text-default-font">
                                {{ $activo ? 'Desactivar' : 'Reactivar' }}
                            </button>
                        </form>
                    </footer>
                </article>

                @push('modales')
                    <x-ui.modal id="editar-personal-{{ $m->id }}" titulo="Editar colaborador" subtitulo="{{ $m->usuario?->nombre }}">
                        <form method="POST" action="{{ route('personal.update', $m->id) }}" class="space-y-4">
                            @csrf
                            @method('PUT')
                            <x-ui.select name="rol_id" label="Rol en el gimnasio" :value="$asignacionPrincipal?->rol_id" required>
                                @foreach ($roles as $r)
                                    <option value="{{ $r->id }}" @selected((int) $asignacionPrincipal?->rol_id === (int) $r->id)>{{ $r->nombre }}</option>
                                @endforeach
                            </x-ui.select>

                            <div>
                                <p class="mb-1.5 text-body-bold font-body-bold text-default-font">Sedes habilitadas</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($sedes as $s)
                                        <label class="flex cursor-pointer items-center gap-2 rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                                            <input type="checkbox" name="sede_ids[]" value="{{ $s->id }}"
                                                   @checked($m->sedes->contains('id', $s->id))
                                                   class="accent-brand-primary">
                                            <span>{{ $s->nombre }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>

                            @if ($incluyeAreas && $areas->isNotEmpty())
                                <x-ui.select name="area_id" label="Área específica (opcional)" :value="$asignacionPrincipal?->area_id" placeholder="Toda la sede">
                                    @foreach ($areas as $a)
                                        <option value="{{ $a->id }}" @selected((int) $asignacionPrincipal?->area_id === (int) $a->id)>{{ $a->nombre }}</option>
                                    @endforeach
                                </x-ui.select>
                            @endif

                            <div class="flex justify-end gap-2 pt-2">
                                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-personal-{{ $m->id }}')">Cancelar</x-ui.button>
                                <x-ui.button type="submit">Guardar</x-ui.button>
                            </div>
                        </form>
                    </x-ui.modal>
                @endpush
            @endforeach
        </div>

        @if ($miembros->hasPages())
            <div class="w-full rounded-card bg-surface-lowest px-5 py-3.5">
                <x-ui.pagination :paginator="$miembros" />
            </div>
        @endif
    @endif
@endsection

@push('modales')
    <x-ui.modal id="nuevo-personal" titulo="Agregar colaborador" subtitulo="Asigna su rol y la sede donde trabajará" maxWidth="max-w-[460px]">
        <form method="POST" action="{{ route('personal.store') }}" class="flex w-full flex-col gap-4">
            @csrf
            <x-ui.input name="nombre" label="Nombre completo" placeholder="Ej. Ana Ruiz" required />
            <x-ui.input name="correo" label="Correo electrónico" type="email" placeholder="ana@tugimnasio.com" required />
            <x-ui.input name="contrasena" label="Contraseña inicial" type="password"
                        hint="Obligatoria si es un usuario nuevo (mín. 8 caracteres, mayús/minús/número/símbolo)." />

            <x-ui.select name="rol_id" label="Rol en el gimnasio" required>
                @foreach ($roles as $r)
                    <option value="{{ $r->id }}">{{ $r->nombre }}</option>
                @endforeach
            </x-ui.select>

            <div>
                <p class="mb-1.5 text-body-bold font-body-bold text-default-font">Sedes autorizadas</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($sedes as $s)
                        <label class="flex cursor-pointer items-center gap-2 rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                            <input type="checkbox" name="sede_ids[]" value="{{ $s->id }}" @checked($sedes->count() === 1) class="accent-brand-primary">
                            <span>{{ $s->nombre }} ({{ $s->codigo }})</span>
                        </label>
                    @endforeach
                </div>
            </div>

            @if ($incluyeAreas && $areas->isNotEmpty())
                <x-ui.select name="area_id" label="Área (opcional)" placeholder="Toda la sede">
                    @foreach ($areas as $a)
                        <option value="{{ $a->id }}">{{ $a->nombre }}</option>
                    @endforeach
                </x-ui.select>
            @endif

            <div class="flex w-full items-center justify-end gap-3 pt-2">
                <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nuevo-personal')">Cancelar</x-ui.button>
                <x-ui.button type="submit">Guardar colaborador</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
@endpush
