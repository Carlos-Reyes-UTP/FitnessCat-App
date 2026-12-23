@extends('layouts.app')
@section('titulo', 'Caja y turnos')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial · Caja</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Turnos de caja</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (\App\Modules\Ventas\Services\BitacoraService::sedes(request()->attributes->get('personal_actual')) !== [])
                <x-ui.button variant="outlined" :href="route('caja.auditoria')">Bitácora</x-ui.button>
            @endif
            @permiso('caja.operar')
                <x-ui.button @click="$dispatch('abrir-modal', 'abrir-turno')">Abrir turno de caja</x-ui.button>
            @endpermiso
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-ventas')

    {{-- Turnos abiertos actualmente --}}
    @if ($turnosAbiertos->isNotEmpty())
        <div class="grid w-full gap-4 md:grid-cols-2" x-data="alertasCaja"
             data-org="{{ request()->attributes->get('organizacion_actual_id') }}"
             data-url="{{ route('caja.alertas', request()->only('sede_id'), false) }}">
            @foreach ($turnosAbiertos as $t)
                @php
                    $actor = request()->attributes->get('personal_actual');
                    $puedeCerrar = $t->personal_id === $actor->id && $actor->tienePermiso('caja.operar', $t->sede_id, $t->puntoVenta->area_id);
                @endphp
                <article class="card-enter flex flex-col justify-between gap-4 rounded-card bg-brand-primary p-5 text-on-brand-primary">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="rounded-pill bg-on-brand-primary/15 px-3 py-0.5 text-caption font-caption">Turno #{{ $t->id }} abierto</span>
                            <h2 class="mt-2 text-title-medium font-title-medium">{{ $t->puntoVenta?->nombre }}</h2>
                            <p class="text-caption font-caption opacity-80">
                                Cajero: {{ $t->personal?->usuario?->nombre }} · Desde {{ \Illuminate\Support\Carbon::parse($t->abierto_en)->timezone('America/Lima')->format('d/m H:i') }}
                            </p>
                        </div>
                        @if ($puedeCerrar)
                            <button type="button" @click="$dispatch('abrir-modal', 'cerrar-turno-{{ $t->id }}')"
                                    class="shrink-0 whitespace-nowrap rounded-pill bg-surface-lowest px-4 py-1.5 text-caption font-body-bold text-default-font cursor-pointer hover:opacity-90">
                                Cerrar turno
                            </button>
                        @endif
                    </div>

                        <div role="alert" x-data="{ inicial: $el.dataset.inicial }" x-show="fecha({{ $t->id }}, inicial)"
                             data-inicial="{{ $t->alertado_en?->copy()->timezone('America/Lima')->format('d/m/Y H:i') }}"
                             @if (! $t->alertado_en) x-cloak @endif
                             class="flex items-start gap-3 rounded-2xl bg-alert-bg p-3 text-alert-text">
                            <x-ui.icon name="warning" class="flex-none text-[20px]" />
                            <div>
                                <p class="text-body-bold font-body-bold" x-text="'Turno prolongado · Revisar cierre'">{{ $t->alertado_en ? 'Turno prolongado · Revisar cierre' : '' }}</p>
                                <p class="text-caption">Alerta por inactividad del <span x-text="fecha({{ $t->id }}, inicial)">{{ $t->alertado_en?->copy()->timezone('America/Lima')->format('d/m/Y H:i') }}</span> · {{ $t->sede?->nombre }}</p>
                                <p class="text-caption">{{ $puedeCerrar ? 'Si terminaste tu turno, cuenta el efectivo y registra el cierre.' : 'Confirma con el cajero si terminó su turno. El cierre requiere su conteo.' }}</p>
                            </div>
                        </div>
                    @include('caja.operaciones')
                </article>

                @if ($puedeCerrar)
                    @push('modales')
                        <x-ui.modal id="cerrar-turno-{{ $t->id }}" titulo="Cerrar turno #{{ $t->id }}" subtitulo="Ingresa el conteo físico en caja para el arqueo">
                            <form method="POST" action="{{ route('caja.cerrar', $t->id) }}" class="space-y-4">
                                @csrf
                                <p class="text-caption">Cuenta el efectivo físico, sin incluir pagos digitales. Si hay una diferencia, se requiere una observación y la revisión de otro responsable.</p>
                                <x-ui.input id="cierre-observacion-{{ $t->id }}" name="observacion" label="Observación del cierre" maxlength="500" />
                                <x-ui.input id="cierre-conteo-{{ $t->id }}" name="conteo" label="Conteo real en caja" type="number" step="0.01" min="0"
                                            required />
                                <div class="flex justify-end gap-2 pt-2">
                                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'cerrar-turno-{{ $t->id }}')">Cancelar</x-ui.button>
                                    <x-ui.button type="submit">Confirmar cierre</x-ui.button>
                                </div>
                            </form>
                        </x-ui.modal>
                    @endpush
                @endif
            @endforeach
        </div>
    @endif

    {{-- Historial de turnos --}}
    <div class="w-full space-y-2 rounded-card bg-surface-lowest p-4 dark:border dark:border-solid dark:border-surface-high">
        <div class="flex flex-wrap items-center justify-between gap-2 px-2 pb-1">
            <h2 class="text-title-medium font-title-medium text-default-font">Historial de turnos</h2>
            @permiso('ventas.anular', 'ventas.cobrar', 'membresias.cobrar', 'ingresos.ver')
                @funcion('pagos')
                    @if (Route::has('devoluciones.index'))
                        <a href="{{ route('devoluciones.index') }}"
                           class="inline-flex items-center gap-1.5 rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                            <x-ui.icon name="receipt" class="text-[16px]" />
                            <span>Historial de devoluciones</span>
                        </a>
                    @endif
                @endfuncion
            @endpermiso
        </div>
        <div class="flex flex-wrap gap-3">
            <x-ui.button :variant="request()->boolean('pendientes') ? 'outlined' : 'primary'"
                         :aria-current="request()->boolean('pendientes') ? null : 'page'"
                         :href="route('caja.index', request()->only('sede_id'))">Todos</x-ui.button>
            <x-ui.button :variant="request()->boolean('pendientes') ? 'primary' : 'outlined'"
                         :aria-current="request()->boolean('pendientes') ? 'page' : null"
                         :href="route('caja.index', request()->only('sede_id') + ['pendientes'=>1])">
                <span>Por revisar</span>
                <span @class([
                    'ml-1.5 inline-flex items-center rounded-pill px-1.5 py-0.5 text-[11px] font-caption tabular-nums leading-none',
                    'bg-on-brand-primary/20 text-on-brand-primary' => request()->boolean('pendientes'),
                    'bg-surface-container text-subtext-color' => ! request()->boolean('pendientes'),
                ])>{{ $cantidadPendiente }}</span>
            </x-ui.button>
        </div>
        @if ($cantidadPendiente)
            <p class="rounded-xl bg-surface-low p-3 text-caption">Revisión independiente · Si atendiste solo, el cierre queda registrado y puedes abrir el siguiente turno. Pide a otro responsable con acceso a ingresos y gestión de personal que revise la diferencia. El cajero no puede aprobar su propio cierre.</p>
        @endif

        @forelse ($turnos as $t)
            @php
                $arqueo = $t->arqueo();
                $esperado = $arqueo['efectivo_esperado_centimos'];
                $diferencia = $arqueo['diferencia_centimos'];
            @endphp
            <article class="flex flex-col gap-2.5 rounded-2xl bg-surface-low px-4 py-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-body-bold font-body-bold text-default-font">
                            Turno #{{ $t->id }} · {{ $t->puntoVenta?->nombre }}
                        </p>
                        <p class="text-caption font-caption text-subtext-color">
                            {{ $t->personal?->usuario?->nombre }} · {{ \Illuminate\Support\Carbon::parse($t->abierto_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                            @if ($t->cerrado_en)
                                → {{ \Illuminate\Support\Carbon::parse($t->cerrado_en)->timezone('America/Lima')->format('H:i') }}
                                @if ($t->alertado_en)
                                    · Alerta resuelta al cierre
                                @endif
                            @endif
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5">
                        @if ($t->cerrado_en)
                            <span class="text-caption tabular-nums text-subtext-color">
                                Conteo <strong class="text-default-font">{{ \App\Support\Dinero::formato((int) $t->conteo_centimos) }}</strong>
                            </span>
                        @endif
                        @if ($t->cerrado_en === null)
                            <x-ui.badge tono="verde">Abierto</x-ui.badge>
                        @elseif ($diferencia === 0)
                            <x-ui.badge tono="verde">Cuadrado</x-ui.badge>
                        @else
                            <x-ui.badge tono="ambar">Dif. {{ \App\Support\Dinero::formato($diferencia) }}</x-ui.badge>
                        @endif
                    </div>
                </div>

                @if ($t->cerrado_en !== null && $diferencia !== 0)
                    <div class="space-y-2 border-t border-solid border-surface-high/60 pt-2.5 text-caption">
                        @if ($t->observacion_cierre)
                            <p class="text-default-font">{{ $t->observacion_cierre }}</p>
                        @endif
                        @if ($arqueo['estado'] === 'pendiente')
                            <strong class="block text-alert-text">Pendiente de aprobación</strong>
                            @php $supervisor = request()->attributes->get('personal_actual'); @endphp
                            @if ($supervisor->id !== $t->personal_id && $supervisor->tienePermiso('personal.gestionar',$t->sede_id,$t->puntoVenta->area_id) && $supervisor->tienePermiso('ingresos.ver',$t->sede_id,$t->puntoVenta->area_id))
                                <form method="POST" action="{{ route('caja.aprobar',$t->id) }}" class="space-y-2 pt-1">
                                    @csrf
                                    <x-ui.input id="aprobar-motivo-{{ $t->id }}" name="motivo" label="Motivo de aprobación" maxlength="500" required />
                                    <x-ui.button type="submit">Aprobar diferencia</x-ui.button>
                                </form>
                            @endif
                        @elseif ($t->aprobacion)
                            <p class="text-subtext-color">Aprobada por personal #{{ $t->aprobacion->personal_id }} · {{ $t->aprobacion->motivo }}</p>
                        @endif
                    </div>
                @endif

                @if ($t->cerrado_en)
                    <details class="fc-disclosure w-full border-t border-solid border-surface-high/60 pt-2.5 text-caption">
                        <summary class="font-body-bold text-subtext-color hover:text-default-font">Ver detalle de arqueo</summary>
                        <div class="mt-2 grid gap-1.5 sm:grid-cols-2 tabular-nums">
                            <p>Ingresos {{ \App\Support\Dinero::formato($arqueo['ingresos_centimos']) }} · Retiros {{ \App\Support\Dinero::formato($arqueo['retiros_centimos']) }} · Gastos {{ \App\Support\Dinero::formato($arqueo['gastos_centimos']) }}</p>
                            <p class="text-default-font">Efectivo esperado: {{ \App\Support\Dinero::formato($esperado) }}</p>
                            <p class="text-subtext-color">Otros medios (neto): {{ \App\Support\Dinero::formato($arqueo['otros_medios_neto_centimos']) }}</p>
                            <p class="text-subtext-color">Conteo: {{ \App\Support\Dinero::formato((int) $t->conteo_centimos) }}</p>
                            @foreach ($arqueo['neto_por_medio_centimos'] as $medio => $neto)
                                <p class="text-subtext-color">{{ ucfirst($medio) }} · Neto {{ \App\Support\Dinero::formato($neto) }}</p>
                            @endforeach
                        </div>
                    </details>
                @endif
            </article>
        @empty
            @if (request()->boolean('pendientes'))
                <p>Sin diferencias pendientes</p>
            @else
                <x-ui.empty-state icono="cash" titulo="Sin turnos registrados" descripcion="Abre tu primer turno de caja para comenzar a operar." />
            @endif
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
                    <x-ui.select id="abrir-turno-sede" name="sede_id" label="Sede" :value="$sedeActivaId" required>
                        @foreach ($sedes as $s)
                            <option value="{{ $s->id }}" @selected((int) $sedeActivaId === (int) $s->id)>{{ $s->nombre }}</option>
                        @endforeach
                    </x-ui.select>
                @else
                    <input type="hidden" name="sede_id" value="{{ $sedeActivaId }}">
                @endif

                <x-ui.select id="abrir-turno-pv" name="punto_venta_id" label="Punto de venta" required>
                    @foreach ($puntosVenta as $pv)
                        <option value="{{ $pv->id }}" @selected((string) old('punto_venta_id', $puntosVenta->count() === 1 ? $puntosVenta->first()->id : '') === (string) $pv->id)>{{ $pv->nombre }} ({{ $pv->sede?->codigo }})</option>
                    @endforeach
                </x-ui.select>

                <x-ui.input id="abrir-turno-apertura" name="apertura" label="Monto inicial en caja" type="number" step="0.01" min="0" value="100.00" required />

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'abrir-turno')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Abrir turno</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
