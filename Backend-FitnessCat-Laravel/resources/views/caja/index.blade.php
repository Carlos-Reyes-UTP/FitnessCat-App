@extends('layouts.app')
@section('titulo', 'Caja y turnos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Caja</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Turnos de caja</h1>
        </div>
        @permiso('caja.operar')
            <x-ui.button @click="$dispatch('abrir-modal', 'abrir-turno')">Abrir turno de caja</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    {{-- Turnos abiertos actualmente --}}
    @if ($turnosAbiertos->isNotEmpty())
        <div class="grid w-full gap-4 md:grid-cols-2">
            @foreach ($turnosAbiertos as $t)
                @php
                    $cobrado = (int) ($t->pagos_sum_importe_centimos ?? 0);
                    $esperado = (int) $t->apertura_centimos + $cobrado;
                @endphp
                <article class="card-enter flex flex-col justify-between gap-4 rounded-card bg-brand-primary p-5 text-on-brand-primary">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="rounded-pill bg-on-brand-primary/15 px-3 py-0.5 text-caption font-caption">Turno #{{ $t->id }} abierto</span>
                            <h2 class="mt-2 text-title-medium font-title-medium">{{ $t->puntoVenta?->nombre }}</h2>
                            <p class="text-caption font-caption opacity-80">
                                Cajero: {{ $t->personal?->usuario?->nombre }} · Desde {{ \Illuminate\Support\Carbon::parse($t->abierto_en)->format('d/m H:i') }}
                            </p>
                        </div>
                        @permiso('caja.operar')
                            <button type="button" @click="$dispatch('abrir-modal', 'cerrar-turno-{{ $t->id }}')"
                                    class="rounded-pill bg-surface-lowest px-4 py-1.5 text-caption font-body-bold text-default-font cursor-pointer hover:opacity-90">
                                Cerrar turno
                            </button>
                        @endpermiso
                    </div>

                    <div class="grid grid-cols-3 gap-2 rounded-2xl bg-on-brand-primary/10 p-3 text-center">
                        <div>
                            <p class="text-[11px] opacity-80">Apertura</p>
                            <p class="text-body-bold font-body-bold tabular-nums">{{ \App\Support\Dinero::formato((int) $t->apertura_centimos) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] opacity-80">Cobrado</p>
                            <p class="text-body-bold font-body-bold tabular-nums">{{ \App\Support\Dinero::formato($cobrado) }}</p>
                        </div>
                        <div>
                            <p class="text-[11px] opacity-80">Esperado</p>
                            <p class="text-body-bold font-body-bold tabular-nums">{{ \App\Support\Dinero::formato($esperado) }}</p>
                        </div>
                    </div>
                </article>

                @permiso('caja.operar')
                    @push('modales')
                        <x-ui.modal id="cerrar-turno-{{ $t->id }}" titulo="Cerrar turno #{{ $t->id }}" subtitulo="Ingresa el conteo físico en caja para el arqueo">
                            <form method="POST" action="{{ route('caja.cerrar', $t->id) }}" class="space-y-4">
                                @csrf
                                <div class="rounded-2xl bg-surface-low p-4 text-caption font-caption text-subtext-color">
                                    Monto esperado en sistema: <strong class="text-default-font tabular-nums">{{ \App\Support\Dinero::formato($esperado) }}</strong>
                                </div>
                                <x-ui.input name="conteo" label="Conteo real en caja" type="number" step="0.01" min="0"
                                            value="{{ number_format($esperado / 100, 2, '.', '') }}" required />
                                <div class="flex justify-end gap-2 pt-2">
                                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'cerrar-turno-{{ $t->id }}')">Cancelar</x-ui.button>
                                    <x-ui.button type="submit">Confirmar cierre</x-ui.button>
                                </div>
                            </form>
                        </x-ui.modal>
                    @endpush
                @endpermiso
            @endforeach
        </div>
    @endif

    {{-- Historial de turnos --}}
    <div class="w-full space-y-2 rounded-card bg-surface-lowest p-4">
        <p class="px-2 pb-1 text-title-medium font-title-medium text-default-font">Historial de turnos</p>

        @forelse ($turnos as $t)
            @php
                $cobrado = (int) ($t->pagos_sum_importe_centimos ?? 0);
                $esperado = (int) $t->apertura_centimos + $cobrado;
                $diferencia = $t->cerrado_en ? ((int) $t->conteo_centimos - $esperado) : 0;
            @endphp
            <article class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface-low px-4 py-3">
                <div>
                    <p class="text-body-bold font-body-bold text-default-font">
                        Turno #{{ $t->id }} · {{ $t->puntoVenta?->nombre }}
                    </p>
                    <p class="text-caption font-caption text-subtext-color">
                        {{ $t->personal?->usuario?->nombre }} · {{ \Illuminate\Support\Carbon::parse($t->abierto_en)->format('d/m/Y H:i') }}
                        @if ($t->cerrado_en)
                            → {{ \Illuminate\Support\Carbon::parse($t->cerrado_en)->format('H:i') }}
                        @endif
                    </p>
                </div>

                <div class="flex items-center gap-3">
                    <div class="text-right text-caption tabular-nums">
                        <p class="text-default-font">Esperado: {{ \App\Support\Dinero::formato($esperado) }}</p>
                        @if ($t->cerrado_en)
                            <p class="text-subtext-color">Conteo: {{ \App\Support\Dinero::formato((int) $t->conteo_centimos) }}</p>
                        @endif
                    </div>

                    @if ($t->cerrado_en === null)
                        <x-ui.badge tono="verde">Abierto</x-ui.badge>
                    @elseif ($diferencia === 0)
                        <x-ui.badge tono="verde">Cuadrado</x-ui.badge>
                    @else
                        <x-ui.badge tono="ambar">Dif. {{ \App\Support\Dinero::formato($diferencia) }}</x-ui.badge>
                    @endif
                </div>
            </article>
        @empty
            <x-ui.empty-state icono="cash" titulo="Sin turnos registrados" descripcion="Abre tu primer turno de caja para comenzar a operar." />
        @endforelse

        @if ($turnos->hasPages())
            <div class="border-t border-solid border-surface-high pt-3">
                <x-ui.pagination :paginator="$turnos" />
            </div>
        @endif
    </div>
@endsection

@permiso('caja.operar')
    @push('modales')
        <x-ui.modal id="abrir-turno" titulo="Abrir turno de caja" subtitulo="Registra el efectivo inicial disponible en caja">
            <form method="POST" action="{{ route('caja.abrir') }}" class="space-y-4">
                @csrf
                @if ($sedes->count() > 1)
                    <x-ui.select name="sede_id" label="Sede" :value="$sedeActivaId" required>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected((int) $sedeActivaId === (int) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </x-ui.select>
                @else
                    <input type="hidden" name="sede_id" value="{{ $sedeActivaId }}">
                @endif

                <x-ui.select name="punto_venta_id" label="Punto de venta" required>
                    @foreach ($puntosVenta as $pv)
                        <option value="{{ $pv->id }}">{{ $pv->nombre }} ({{ $pv->sede?->codigo }})</option>
                    @endforeach
                </x-ui.select>

                <x-ui.input name="apertura" label="Monto inicial en caja" type="number" step="0.01" min="0" value="100.00" required />

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'abrir-turno')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Abrir turno</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
