@extends('layouts.app')
@section('titulo', 'Membresías')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Membresías</h1>
        </div>
        @permiso('membresias.renovar')
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="outlined" @click="$dispatch('abrir-modal', 'pase-prueba')">Pase de prueba</x-ui.button>
                <x-ui.button @click="$dispatch('limpiar-prefill-membresia'); $dispatch('abrir-modal', 'nueva-membresia')">Vender / Renovar</x-ui.button>
            </div>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-socios')

    @php
        $estadosDiarios = [
            'vigentes' => 'Vigentes',
            'por_vencer' => 'Por vencer (7d)',
            'con_saldo' => 'Con saldo',
            'vencidas' => 'Vencidas',
        ];
        $estadosExtra = [
            'pausadas' => 'Pausadas',
            'programadas' => 'Programadas',
            'canceladas' => 'Canceladas',
            'todas' => 'Todas',
        ];
        $esEstadoExtra = array_key_exists($filtros['estado'], $estadosExtra);
        $promocionesActivas = $promociones->where('desde', '<=', $hoy);
    @endphp

    {{-- Filtros: 3 estados diarios + selector Más estados + búsqueda --}}
    <div class="flex w-full flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2">
            @foreach ($estadosDiarios as $k => $lbl)
                <a href="{{ route('membresias.index', array_merge($filtros, ['estado' => $k])) }}"
                   @if ($filtros['estado'] === $k) aria-current="page" @endif
                   @class([
                       'inline-flex items-center gap-1.5 rounded-pill px-4 py-1.5 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => $filtros['estado'] === $k,
                       'bg-surface-lowest text-subtext-color hover:bg-surface-container dark:border dark:border-solid dark:border-surface-high' => $filtros['estado'] !== $k,
                   ])>
                    <span>{{ $lbl }}</span>
                    @if (isset($conteos[$k]))
                        <span @class([
                            'rounded-pill px-1.5 py-0.5 text-[11px] font-caption tabular-nums leading-none',
                            'bg-on-brand-primary/20 text-on-brand-primary' => $filtros['estado'] === $k,
                            'bg-surface-container text-subtext-color' => $filtros['estado'] !== $k,
                        ])>{{ $conteos[$k] }}</span>
                    @endif
                </a>
            @endforeach

            <select aria-label="Más estados"
                    onchange="if (this.value) window.location = this.value"
                    @class([
                        'rounded-pill border border-solid px-3.5 py-1.5 text-caption font-caption transition',
                        'border-brand-primary bg-brand-primary text-on-brand-primary' => $esEstadoExtra,
                        'border-surface-high bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! $esEstadoExtra,
                    ])>
                <option value="" @selected(! $esEstadoExtra)>Más estados…</option>
                @foreach ($estadosExtra as $k => $lbl)
                    <option value="{{ route('membresias.index', array_merge($filtros, ['estado' => $k])) }}"
                            @selected($filtros['estado'] === $k)>
                        {{ $lbl }} ({{ $conteos[$k] ?? 0 }})
                    </option>
                @endforeach
            </select>
        </div>

        <form method="GET" action="{{ route('membresias.index') }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar socio..." aria-label="Buscar socio"
                   class="min-w-48 rounded-pill border border-solid border-surface-high bg-surface-lowest px-4 py-1.5 text-caption font-caption text-default-font outline-none focus:border-brand-primary">
            @if ($filtros['q'] !== '' || $filtros['estado'] !== 'vigentes')
                <a href="{{ route('membresias.index') }}"
                   class="rounded-pill px-3 py-1.5 text-caption font-caption text-subtext-color transition hover:bg-surface-low hover:text-default-font">
                    Limpiar ×
                </a>
            @endif
        </form>
    </div>

    {{-- Lista plana y accionable (sin filas colapsadas ni <details>) --}}
    <div class="w-full rounded-card bg-surface-lowest dark:border dark:border-solid dark:border-surface-high">
        @if ($membresias->isEmpty())
            <div class="p-6">
                <x-ui.empty-state icono="card" titulo="Sin membresías en esta vista" descripcion="Cambia el filtro o vende una nueva membresía." />
            </div>
        @else
            <ul class="w-full divide-y divide-surface-high/60">
                @foreach ($membresias as $m)
                    @php
                        $vigencia = $m->vigenciaEn($hoy);
                        $estado = $vigencia['estado_vigencia'];
                        $esVigente = $estado === 'vigente';
                        $inicioFmt = \Illuminate\Support\Carbon::parse($m->fecha_inicio)->format('d/m/Y');
                        $finDate = \Illuminate\Support\Carbon::parse($m->fin_exclusivo)->subDay();
                        $finFmt = $finDate->format('d/m/Y');
                        $diasRestantes = $esVigente ? max(0, (int) \Illuminate\Support\Carbon::parse($hoy)->diffInDays($finDate, false) + 1) : 0;
                        $nombre = $m->socio?->nombre_completo ?? 'Socio';
                        $partes = preg_split('/\s+/', trim($nombre)) ?: [];
                        $iniciales = strtoupper(mb_substr($partes[0] ?? '?', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
                        $impedimentoPago = $m->saldo_centimos > 0 ? $m->impedimentoPago($hoy) : null;
                        $pausaActiva = $estado === 'pausada'
                            ? $m->pausas->first(static fn ($p): bool => \Illuminate\Support\Carbon::parse($p->fecha_inicio)->toDateString() <= $hoy && \Illuminate\Support\Carbon::parse($p->fin_exclusivo)->toDateString() > $hoy)
                            : null;
                        $sedesIdsMembresia = $m->sedesPermitidas->pluck('id')->values()->all();
                    @endphp

                    <li @class([
                        'flex flex-col gap-3 px-4 py-3.5 transition hover:bg-surface-low/60 sm:flex-row sm:items-center sm:justify-between',
                        'fc-list-deferred' => $loop->index >= 8,
                    ])>
                        <div class="flex min-w-0 flex-1 items-center gap-3">
                            <span @class([
                                'grid size-9 shrink-0 place-items-center rounded-pill bg-surface-low text-caption font-body-bold text-default-font ring-2',
                                'ring-success-text/70' => $esVigente && ! $impedimentoPago,
                                'ring-alert-text/70' => $esVigente && $impedimentoPago,
                                'ring-error-text/50' => $m->cancelado_en !== null,
                                'ring-outline-variant' => ! $esVigente && $m->cancelado_en === null,
                            ])>
                                {{ $iniciales }}
                            </span>

                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <a href="{{ route('socios.show', $m->socio_id) }}" class="truncate text-body-bold font-body-bold text-default-font hover:underline">
                                        {{ $nombre }}
                                    </a>
                                    <span class="font-caption text-[11px] tabular-nums text-subtext-color">N° {{ $m->socio?->numero_socio }}</span>

                                    @if ($m->cancelado_en === null && $m->saldo_centimos > 0)
                                        <x-ui.badge :tono="$impedimentoPago ? 'rojo' : 'ambar'">
                                            Saldo {{ \App\Support\Dinero::formato((int) $m->saldo_centimos) }}
                                        </x-ui.badge>
                                    @endif

                                    @if ($m->matricula_centimos > 0)
                                        <x-ui.badge tono="gris">
                                            Matrícula {{ \App\Support\Dinero::formato((int) $m->matricula_centimos) }}
                                        </x-ui.badge>
                                    @endif
                                </div>

                                <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-caption font-caption text-subtext-color tabular-nums">
                                    <span>{{ $m->es_prueba ? 'Pase de prueba · ' : '' }}{{ $m->plan?->nombre }}</span>
                                    <span>· {{ $inicioFmt }} → {{ $finFmt }}</span>
                                    @if ($esVigente)
                                        <span class="text-success-text">· {{ $diasRestantes }}d rest.</span>
                                    @elseif ($estado === 'pausada')
                                        <span class="text-alert-text">· Retorno {{ \Illuminate\Support\Carbon::parse($vigencia['proximo_cambio'])->format('d/m/Y') }}@if ($pausaActiva?->motivo) · {{ $pausaActiva->motivo }}@endif</span>
                                    @endif
                                    @if ($m->sesiones)
                                        <span>· {{ max(0, $m->sesiones - $m->entradas_count) }}/{{ $m->sesiones }} ses.</span>
                                    @endif
                                    @if ($m->hora_inicio)
                                        <span>· {{ substr($m->hora_inicio, 0, 5) }}–{{ substr($m->hora_fin, 0, 5) }}</span>
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 sm:shrink-0 sm:justify-end">
                            <x-ui.money :centimos="(int) $m->precio_centimos" class="text-body-bold font-body-bold text-default-font tabular-nums" />

                            @if ($m->cancelado_en !== null)
                                <x-ui.badge tono="rojo">Cancelada</x-ui.badge>
                            @elseif ($estado === 'pausada')
                                <x-ui.badge tono="ambar">Pausada</x-ui.badge>
                            @elseif ($esVigente)
                                <x-ui.badge tono="verde">Vigente</x-ui.badge>
                            @elseif ($estado === 'programada')
                                <x-ui.badge tono="azul">Programada</x-ui.badge>
                            @else
                                <x-ui.badge tono="gris">Vencida</x-ui.badge>
                            @endif

                            @if ($m->cancelado_en === null && $m->saldo_centimos > 0)
                                @permiso('membresias.cobrar')
                                    @funcion('pagos')
                                        <a href="{{ route('pagos.index', ['cobrar' => 'membresia:'.$m->id, 'volver' => 'membresias']) }}"
                                           class="inline-flex min-h-8 items-center rounded-pill bg-brand-primary px-3.5 py-1 text-caption font-body-bold text-on-brand-primary transition hover:opacity-90">
                                            Cobrar saldo
                                        </a>
                                    @endfuncion
                                @endpermiso
                            @endif

                            @permiso('membresias.renovar')
                                @if ($estado === 'vencida' || ($esVigente && $diasRestantes <= 7))
                                    <button type="button"
                                            @click="$dispatch('prefill-renovar-membresia', {
                                                socio_id: {{ $m->socio_id }},
                                                socio_label: @js($nombre.' (N° '.$m->socio?->numero_socio.')'),
                                                plan_id: @js((string) $m->plan_id)
                                            }); $dispatch('abrir-modal', 'nueva-membresia')"
                                            class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-surface-container px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-high">
                                        Renovar
                                    </button>
                                @endif

                                @php
                                    $puedePausar = $esVigente && ! $m->es_prueba;
                                    $puedeCambiarPlan = $esVigente && $planes->count() > 1;
                                    $puedeCancelar = $m->cancelado_en === null;
                                @endphp
                                @if ($puedePausar || $puedeCambiarPlan || $puedeCancelar)
                                    <div x-data="{ menuAbierto: false }" @click.outside="menuAbierto = false" class="relative">
                                        <button type="button"
                                                @click="menuAbierto = !menuAbierto"
                                                aria-label="Más acciones"
                                                :aria-expanded="menuAbierto"
                                                class="inline-flex min-h-8 cursor-pointer items-center rounded-pill bg-surface-low px-2.5 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-container">
                                            ⋯
                                        </button>
                                        <div x-show="menuAbierto" x-cloak
                                             class="absolute right-0 z-20 mt-1.5 w-44 rounded-card border border-solid border-surface-high bg-surface-lowest p-1.5 shadow-lg">
                                            @if ($puedePausar)
                                                <button type="button"
                                                        @click="menuAbierto = false; $dispatch('abrir-pausa-membresia', {
                                                            id: {{ $m->id }},
                                                            socio: @js($nombre),
                                                            plan: @js($m->plan?->nombre ?? 'Membresía'),
                                                            url: @js(route('membresias.pausar', $m->id))
                                                        }); $dispatch('abrir-modal', 'pausar-membresia')"
                                                        class="flex w-full cursor-pointer items-center rounded-control px-3 py-1.5 text-left text-caption font-caption text-default-font transition hover:bg-surface-low">
                                                    Pausar
                                                </button>
                                            @endif

                                            @if ($puedeCambiarPlan)
                                                <button type="button"
                                                        @click="menuAbierto = false; $dispatch('abrir-cambio-plan', {
                                                            id: {{ $m->id }},
                                                            socio_id: {{ $m->socio_id }},
                                                            socio: @js($nombre),
                                                            sede_id: {{ $m->sede_id }},
                                                            plan_id: {{ $m->plan_id }},
                                                            fin_desde: @js($m->fin_exclusivo->format('d/m/Y')),
                                                            sede_ids: @js($sedesIdsMembresia)
                                                        }); $dispatch('abrir-modal', 'cambiar-plan-membresia')"
                                                        class="flex w-full cursor-pointer items-center rounded-control px-3 py-1.5 text-left text-caption font-caption text-default-font transition hover:bg-surface-low">
                                                    Cambiar plan
                                                </button>
                                            @endif

                                            @if ($puedeCancelar)
                                                <form method="POST" action="{{ route('membresias.cancelar', $m->id) }}"
                                                      data-confirmar="Esta membresía dejará de estar vigente de inmediato."
                                                      data-confirmar-titulo="¿Cancelar membresía?"
                                                      data-confirmar-boton="Sí, cancelar">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" data-submit-lock
                                                            class="flex w-full cursor-pointer items-center rounded-control px-3 py-1.5 text-left text-caption font-caption text-error-text transition hover:bg-error-bg">
                                                        Cancelar membresía
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            @endpermiso
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($membresias->hasPages())
                <div class="border-t border-solid border-surface-high px-4 py-3">
                    <x-ui.pagination :paginator="$membresias" />
                </div>
            @endif
        @endif
    </div>
@endsection

@permiso('membresias.renovar')
    @push('modales')
        @php
            $planesVentaJs = $planes->map(static fn ($p): array => [
                'id' => (int) $p->id,
                'precio_centimos' => (int) $p->precio_centimos,
            ])->values();
            $turnosVentaJs = $turnosAbiertos->map(static fn ($t): array => [
                'id' => (int) $t->id,
                'sede_id' => (int) $t->sede_id,
                'label' => ($t->puntoVenta?->nombre ?? 'Caja').' · Turno #'.$t->id,
            ])->values();
            $planDefaultId = (string) old('plan_id', $planes->first()?->id ?? '');
        @endphp
        {{-- Modal 1: Vender / Renovar (happy path de 3 campos + Cobrar ahora opcional) --}}
        <x-ui.modal id="nueva-membresia" titulo="Vender / Renovar Membresía" subtitulo="Si ya tiene una vigente, los días nuevos se acumulan" maxWidth="max-w-[480px]">
            <form x-data="ventaMembresia({
                      planes: @js($planesVentaJs),
                      turnos: @js($turnosVentaJs),
                      sedeInicial: @js($sedeActivaId ?? $sedes->first()?->id),
                      planInicial: @js($planDefaultId)
                  })"
                  @limpiar-prefill-membresia.window="resetPrefill()"
                  @prefill-renovar-membresia.window="prefillRenovar($event.detail)"
                  method="POST"
                  action="{{ route('membresias.store') }}"
                  class="space-y-4">
                @csrf
                <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="volver" value="membresias">
                <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">

                <template x-if="socioPrefill">
                    <div class="flex items-center justify-between gap-2 rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5">
                        <input type="hidden" name="socio_id" :value="socioPrefill.id">
                        <div class="min-w-0">
                            <span class="block text-[11px] font-caption text-subtext-color">Socio</span>
                            <span class="block truncate text-body-bold font-body-bold text-default-font" x-text="socioPrefill.label"></span>
                        </div>
                        <button type="button" @click="socioPrefill = null" class="cursor-pointer text-caption font-body-bold text-subtext-color hover:text-default-font">
                            Cambiar
                        </button>
                    </div>
                </template>
                <div x-show="!socioPrefill">
                    <x-ui.combobox id="nueva-membresia-socio" name="socio_id" label="Socio" :endpoint="route('buscar.socios')" :selected="$socioSeleccionado ? ['id' => $socioSeleccionado->id, 'label' => $socioSeleccionado->nombre_completo] : null" ::required="!socioPrefill" />
                </div>

                <x-ui.select id="nueva-membresia-plan" name="plan_id" label="Tarifa del gimnasio" x-model="planId" @change="if ($refs.promocion) $refs.promocion.value = ''" required>
                    @foreach ($planes as $p)
                        <option value="{{ $p->id }}">
                            {{ $p->nombre }} · {{ \App\Support\Dinero::formato((int) $p->precio_centimos) }} ({{ $p->duracion }} {{ $p->unidad }})
                        </option>
                    @endforeach
                </x-ui.select>

                <x-ui.input id="nueva-membresia-periodos" name="periodos" label="Periodos" type="number" min="1" max="36" value="1" x-model.number="periodos" required />

                @if ($promocionesActivas->isNotEmpty())
                    <x-ui.select id="nueva-membresia-promocion" name="promocion_id" label="Promoción (opcional)" placeholder="Sin promoción" x-ref="promocion">
                        @foreach ($promocionesActivas as $promo)
                            <option value="{{ $promo->id }}" :disabled="planId != {{ $promo->plan_id }}" x-show="planId == {{ $promo->plan_id }}">
                                {{ $promo->nombre }} · {{ $promo->tipo === 'fijo' ? \App\Support\Dinero::formato($promo->valor) : $promo->valor.'%' }}
                            </option>
                        @endforeach
                    </x-ui.select>
                @endif

                <div>
                    <button type="button"
                            @click="mostrarAvanzado = !mostrarAvanzado"
                            class="cursor-pointer text-caption font-body-bold text-subtext-color transition hover:text-default-font"
                            x-text="mostrarAvanzado ? '− Ocultar opciones avanzadas' : '+ Fecha de inicio o sedes'"></button>

                    <div x-show="mostrarAvanzado" x-cloak class="mt-3 space-y-3 rounded-2xl bg-surface-low p-3.5">
                        <x-ui.input id="nueva-membresia-inicio" name="fecha_inicio" label="Inicio personalizado (opcional)" type="date" hint="Vacío = acumular días automáticamente." />

                        @if ($sedes->count() > 1)
                            <div>
                                <p class="mb-1.5 text-caption font-body-bold text-default-font">Sedes habilitadas</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($sedes as $s)
                                        <label class="flex cursor-pointer items-center gap-2 rounded-pill bg-surface-lowest px-3 py-1 text-caption font-caption text-default-font">
                                            <input type="checkbox" name="sede_ids[]" value="{{ $s->id }}" @checked((int) ($sedeActivaId ?? $sedes->first()?->id) === (int) $s->id) class="accent-brand-primary">
                                            <span>{{ $s->nombre }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                @include('partials.cobro-membresia-modal', ['turnosAbiertos' => $turnosAbiertos])

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-membresia')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" x-text="cobrarAhora ? 'Registrar y cobrar' : 'Registrar membresía'">Registrar membresía</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal 2: Pase de prueba gratuito (flujo separado) --}}
        <x-ui.modal id="pase-prueba" titulo="Pase de prueba gratuito" subtitulo="3 días y 3 entradas sin costo · Uno cada 6 meses" maxWidth="max-w-[440px]">
            <form method="POST" action="{{ route('membresias.store') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">
                <input type="hidden" name="es_prueba" value="1">

                <x-ui.combobox id="pase-prueba-socio" name="socio_id" label="Socio" :endpoint="route('buscar.socios')" required />
                <x-ui.input id="pase-prueba-documento" name="documento_prueba" label="Documento del socio" minlength="5" maxlength="20" autocomplete="off" required hint="Solo letras y números." />
                <x-ui.select id="pase-prueba-plan" name="plan_id" label="Tarifa de referencia (horario)" required>
                    @foreach ($planes as $p)
                        <option value="{{ $p->id }}">{{ $p->nombre }}</option>
                    @endforeach
                </x-ui.select>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'pase-prueba')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Emitir pase</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal 3: Pausar membresía (compartido por fila) --}}
        <x-ui.modal id="pausar-membresia" titulo="Pausar membresía" maxWidth="max-w-[420px]">
            <form x-data="{ item: { id: null, socio: '', plan: '', url: '#' } }"
                  @abrir-pausa-membresia.window="item = $event.detail"
                  method="POST"
                  :action="item.url"
                  class="space-y-4">
                @csrf
                <p class="text-caption font-caption text-subtext-color">
                    <strong class="text-default-font" x-text="item.socio"></strong> · <span x-text="item.plan"></span>
                </p>
                <x-ui.input id="pausa-dias" name="dias" type="number" label="Días desde hoy" min="1" :max="config('fitnesscat.max_dias_pausa')" required />
                <x-ui.input id="pausa-motivo" name="motivo" label="Motivo" maxlength="255" required />
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'pausar-membresia')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Confirmar pausa</x-ui.button>
                </div>
            </form>
        </x-ui.modal>

        {{-- Modal 4: Cambiar plan al renovar (compartido por fila) --}}
        <x-ui.modal id="cambiar-plan-membresia" titulo="Cambiar plan al renovar" maxWidth="max-w-[440px]">
            <form x-data="{ item: { id: null, socio_id: '', socio: '', sede_id: '', plan_id: null, fin_desde: '', sede_ids: [] } }"
                  @abrir-cambio-plan.window="item = $event.detail"
                  method="POST"
                  action="{{ route('membresias.store') }}"
                  class="space-y-4">
                @csrf
                <x-ui.idempotency />
                <input type="hidden" name="socio_id" :value="item.socio_id">
                <input type="hidden" name="sede_id" :value="item.sede_id">
                <input type="hidden" name="cambio_desde_id" :value="item.id">
                <template x-for="sid in item.sede_ids" :key="'cambio-sede-' + sid">
                    <input type="hidden" name="sede_ids[]" :value="sid">
                </template>

                <p class="text-caption font-caption text-subtext-color">
                    <strong class="text-default-font" x-text="item.socio"></strong> · Inicia el <span class="tabular-nums text-default-font" x-text="item.fin_desde"></span> por un periodo.
                </p>

                <x-ui.select id="cambiar-plan-select" name="plan_id" label="Nuevo plan" required>
                    @foreach ($planes as $plan)
                        <option value="{{ $plan->id }}" :disabled="Number(item.plan_id) === {{ $plan->id }}" x-show="Number(item.plan_id) !== {{ $plan->id }}">
                            {{ $plan->nombre }} · {{ \App\Support\Dinero::formato($plan->precio_centimos) }}
                        </option>
                    @endforeach
                </x-ui.select>

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'cambiar-plan-membresia')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Programar cambio</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
