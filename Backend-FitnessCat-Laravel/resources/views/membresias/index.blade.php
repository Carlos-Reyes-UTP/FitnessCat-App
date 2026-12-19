@extends('layouts.app')
@section('titulo', 'Membresías')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Comercial</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Membresías</h1>
        </div>
        @permiso('membresias.renovar')
            <x-ui.button @click="$dispatch('abrir-modal', 'nueva-membresia')">Vender / Renovar / Pase</x-ui.button>
        @endpermiso
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-socios')
    @include('membresias.politica')
    @include('membresias.promociones')

    {{-- Filtros por vigencia --}}
    <div class="flex w-full flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            @foreach (['vigentes' => 'Vigentes', 'por_vencer' => 'Por vencer (7d)', 'pausadas' => 'Pausadas', 'programadas' => 'Programadas', 'vencidas' => 'Vencidas', 'canceladas' => 'Canceladas', 'todas' => 'Todas'] as $k => $lbl)
                <a href="{{ route('membresias.index', array_merge($filtros, ['estado' => $k])) }}"
                   @class([
                       'rounded-pill px-4 py-1.5 text-caption font-caption transition',
                       'bg-brand-primary text-on-brand-primary' => $filtros['estado'] === $k,
                       'bg-surface-lowest text-subtext-color hover:bg-surface-container' => $filtros['estado'] !== $k,
                   ])>
                    {{ $lbl }}
                </a>
            @endforeach
        </div>

        <form method="GET" action="{{ route('membresias.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="estado" value="{{ $filtros['estado'] }}">
            <input type="search" name="q" value="{{ $filtros['q'] }}" placeholder="Buscar socio..."
                   class="rounded-pill border border-solid border-surface-high bg-surface-lowest px-4 py-1.5 text-caption font-caption text-default-font outline-none">
            <button type="submit" class="rounded-pill bg-surface-container px-4 py-1.5 text-caption font-caption text-default-font cursor-pointer hover:bg-surface-high">Buscar</button>
        </form>
    </div>

    {{-- Filas Bento Desplegables compactas --}}
    <div class="w-full space-y-1.5 rounded-card bg-surface-lowest p-3.5">
        @forelse ($membresias as $m)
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
            @endphp

            <article x-data="{ abierto: false }" @class(['rounded-2xl bg-surface-low transition', 'fc-list-deferred' => $loop->index >= 8])>
                <div class="flex items-center justify-between gap-3 px-4 py-2.5 mobile:flex-col mobile:items-start">
                    <div class="flex min-w-0 items-center gap-3">
                        <span @class([
                            'grid size-8 shrink-0 place-items-center rounded-pill bg-surface-lowest text-[11px] font-body-bold text-default-font ring-2',
                            'ring-success-text/70' => $esVigente,
                            'ring-error-text/50' => $m->cancelado_en !== null,
                            'ring-outline-variant' => ! $esVigente && $m->cancelado_en === null,
                        ])>
                            {{ $iniciales }}
                        </span>
                        <div class="min-w-0">
                            <a href="{{ route('socios.show', $m->socio_id) }}" class="block truncate text-caption font-body-bold text-default-font hover:underline">
                                {{ $nombre }} <span class="font-mono text-[11px] text-subtext-color">· N° {{ $m->socio?->numero_socio }}</span>
                            </a>
                            <p class="truncate text-[11px] text-subtext-color">
                                {{ $m->es_prueba ? 'Pase de prueba · ' : '' }}{{ $m->plan?->nombre }} · {{ $inicioFmt }} → {{ $finFmt }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2.5">
                        <x-ui.money :centimos="(int) $m->precio_centimos" class="text-body-bold font-body-bold text-default-font" />

                        @if ($m->cancelado_en !== null)
                            <x-ui.badge tono="rojo">Cancelada</x-ui.badge>
                        @elseif ($estado === 'pausada')
                            <x-ui.badge tono="ambar">Pausada</x-ui.badge>
                            <span class="text-caption text-subtext-color">Retorno {{ \Illuminate\Support\Carbon::parse($vigencia['proximo_cambio'])->format('d/m/Y') }}</span>
                        @elseif ($esVigente)
                            <x-ui.badge tono="verde">Vigente</x-ui.badge>
                        @elseif ($estado === 'programada')
                            <x-ui.badge tono="azul">Programada</x-ui.badge>
                        @else
                            <x-ui.badge tono="gris">Vencida</x-ui.badge>
                        @endif

                        <button type="button"
                                @click="abierto = !abierto"
                                :aria-expanded="abierto"
                                aria-label="Ver detalles de membresía"
                                class="inline-flex size-8 items-center justify-center rounded-pill bg-surface-lowest text-subtext-color cursor-pointer transition hover:bg-surface-container hover:text-default-font">
                            <span class="transition-transform duration-200" :class="abierto ? 'rotate-180' : ''">▾</span>
                        </button>
                    </div>
                </div>

                {{-- Mini Bento desplegable --}}
                <div x-show="abierto" x-cloak class="border-t border-solid border-surface-high px-5 py-4">
                    <div class="grid gap-3 md:grid-cols-3">
                        <div class="rounded-2xl bg-surface-lowest p-3.5">
                            <p class="text-label-medium font-label-medium uppercase text-subtext-color">Vigencia</p>
                            <p class="mt-1 font-mono text-caption text-default-font">{{ $inicioFmt }} al {{ $finFmt }}</p>
                            @if ($esVigente)
                                <p class="mt-0.5 text-caption font-caption text-success-text">{{ $diasRestantes }} días disponibles</p>
                            @endif
                        </div>

                        <div class="rounded-2xl bg-surface-lowest p-3.5">
                            <p class="text-label-medium font-label-medium uppercase text-subtext-color">Sedes y tarifa</p>
                            <p class="mt-1 text-caption font-caption text-default-font">
                                {{ $m->sedesPermitidas->pluck('nombre')->join(', ') ?: ($m->sede?->nombre ?? 'Sede principal') }}
                            </p>
                            <p class="mt-0.5 text-caption font-caption text-subtext-color">{{ $m->plan?->nombre }}</p>
                            @if ($m->sesiones)
                                <p class="text-caption">{{ max(0, $m->sesiones - $m->entradas_count) }} de {{ $m->sesiones }} sesiones disponibles</p>
                            @endif
                            @if ($m->hora_inicio)
                                <p class="text-caption">Ingreso de {{ substr($m->hora_inicio,0,5) }} a {{ substr($m->hora_fin,0,5) }}</p>
                            @endif
                            @if ($m->cambio_desde_id)
                                <p class="text-caption">Cambio desde la membresía #{{ $m->cambio_desde_id }}</p>
                            @endif
                            @if ($m->promocion_id)
                                <p class="text-caption">Promoción #{{ $m->promocion_id }} · Ahorro {{ \App\Support\Dinero::formato($m->descuento_centimos) }}</p>
                            @endif
                            <p class="text-caption">Saldo pendiente · {{ \App\Support\Dinero::formato($m->saldo_centimos) }}</p>
                            @if ($m->matricula_centimos > 0)
                                <p class="text-caption">Matrícula incluida · {{ \App\Support\Dinero::formato($m->matricula_centimos) }}</p>
                            @endif
                            @if ($m->saldo_centimos > 0)
                                @if ($m->abono_minimo_centimos > 1)
                                    <p class="text-caption">Abono mínimo acumulado · {{ \App\Support\Dinero::formato($m->abono_minimo_centimos) }}</p>
                                @endif
                                @if ($m->bloqueo_saldo_desde)
                                    <p class="text-caption">Pago completo desde {{ \Illuminate\Support\Carbon::parse($m->bloqueo_saldo_desde)->format('d/m/Y') }}</p>
                                @endif
                                @if ($motivoPago = $m->impedimentoPago($hoy))
                                    <p class="text-caption font-body-bold text-error-text">{{ $motivoPago }}</p>
                                @endif
                            @endif
                            @foreach ($m->pausas as $pausa)
                                <p class="text-caption">Pausa desde {{ $pausa->fecha_inicio }} · Retorno {{ $pausa->fin_exclusivo }} · {{ $pausa->motivo }}</p>
                            @endforeach
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2 rounded-2xl bg-surface-lowest p-3.5">
                            <a href="{{ route('socios.show', $m->socio_id) }}"
                               class="rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font hover:bg-surface-container">
                                Ver socio
                            </a>
                            @permiso('membresias.renovar')
                                @if ($esVigente)
                                    <details class="text-caption">
                                        <summary class="cursor-pointer font-body-bold">Cambiar plan al renovar</summary>
                                        <form method="POST" action="{{ route('membresias.store') }}" class="mt-3 max-w-sm space-y-2">
                                            @csrf
                                            <x-ui.idempotency />
                                            <input type="hidden" name="socio_id" value="{{ $m->socio_id }}">
                                            <input type="hidden" name="sede_id" value="{{ $m->sede_id }}">
                                            <input type="hidden" name="cambio_desde_id" value="{{ $m->id }}">
                                            @foreach ($m->sedesPermitidas as $sede)
                                                <input type="hidden" name="sede_ids[]" value="{{ $sede->id }}">
                                            @endforeach
                                            <p>Desde {{ $m->fin_exclusivo->format('d/m/Y') }} por un periodo. Sin prorrateo ni traslado de deuda o sesiones. El nuevo plan requiere su propio abono si tiene coste.</p>
                                            <x-ui.select id="cambio-{{ $m->id }}" name="plan_id" label="Nuevo plan" required>
                                                @foreach ($planes->where('id', '!=', $m->plan_id) as $plan)
                                                    <option value="{{ $plan->id }}">{{ $plan->nombre }} · {{ \App\Support\Dinero::formato($plan->precio_centimos) }}</option>
                                                @endforeach
                                            </x-ui.select>
                                            <x-ui.button type="submit">Programar cambio</x-ui.button>
                                        </form>
                                    </details>
                                @endif
                                @if ($esVigente && ! $m->es_prueba)
                                    <details class="text-caption">
                                        <summary class="cursor-pointer font-body-bold">Pausar membresía</summary>
                                        <form method="POST" action="{{ route('membresias.pausar', $m->id) }}" class="mt-3 space-y-2">
                                            @csrf
                                            <x-ui.input name="dias" type="number" label="Días desde hoy" min="1" :max="config('fitnesscat.max_dias_pausa')" required />
                                            <x-ui.input name="motivo" label="Motivo" maxlength="255" required />
                                            <x-ui.button type="submit">Confirmar pausa</x-ui.button>
                                        </form>
                                    </details>
                                @endif
                                @if ($m->cancelado_en === null)
                                    <form method="POST" action="{{ route('membresias.cancelar', $m->id) }}"
                                          data-confirmar="Esta membresía dejará de estar vigente de inmediato."
                                          data-confirmar-titulo="¿Cancelar membresía?"
                                          data-confirmar-boton="Sí, cancelar">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="rounded-pill bg-error-bg px-3.5 py-1.5 text-caption font-caption text-error-text cursor-pointer hover:opacity-90">
                                            Cancelar
                                        </button>
                                    </form>
                                @endif
                            @endpermiso
                        </div>
                    </div>
                </div>
            </article>
        @empty
            <x-ui.empty-state icono="card" titulo="Sin membresías en esta vista" descripcion="Cambia el filtro o vende una nueva membresía." />
        @endforelse

        @if ($membresias->hasPages())
            <div class="border-t border-solid border-surface-high pt-3">
                <x-ui.pagination :paginator="$membresias" />
            </div>
        @endif
    </div>
@endsection

@permiso('membresias.renovar')
    @push('modales')
        <x-ui.modal id="nueva-membresia" titulo="Vender / Renovar Membresía" subtitulo="Si el socio ya tiene una vigente, los días nuevos se acumulan automáticamente" maxWidth="max-w-[480px]">
            <form x-data="{ prueba: false, plan: '' }" method="POST" action="{{ route('membresias.store') }}" class="space-y-4">
                @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">

                <x-ui.combobox name="socio_id" label="Socio" :endpoint="route('buscar.socios')" :selected="$socioSeleccionado ? ['id' => $socioSeleccionado->id, 'label' => $socioSeleccionado->nombre_completo] : null" required />

                <label class="flex items-center gap-2 text-body-bold"><input type="checkbox" name="es_prueba" value="1" x-model="prueba"> Pase gratuito · 3 días y 3 entradas</label>
                <fieldset x-show="prueba" :disabled="!prueba" x-cloak>
                    <x-ui.input name="documento_prueba" label="Documento del socio" minlength="5" maxlength="20" autocomplete="off" required hint="Solo letras y números. Un pase cada seis meses. Comienza hoy y respeta el horario del plan." />
                </fieldset>
                <x-ui.select name="plan_id" label="Tarifa del gimnasio" x-model="plan" @change="$refs.promocion.value = ''" required>
                    @foreach ($planes as $p)
                        <option value="{{ $p->id }}">
                            {{ $p->nombre }} · {{ \App\Support\Dinero::formato((int) $p->precio_centimos) }} ({{ $p->duracion }} {{ $p->unidad }})
                        </option>
                    @endforeach
                </x-ui.select>

                <fieldset x-show="!prueba" :disabled="prueba" class="grid gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <x-ui.select name="promocion_id" label="Promoción" placeholder="Sin promoción" x-ref="promocion">
                            @foreach ($promociones->where('desde', '<=', $hoy) as $promo)
                                <option value="{{ $promo->id }}" :disabled="plan != {{ $promo->plan_id }}" x-show="plan == {{ $promo->plan_id }}">{{ $promo->nombre }} · {{ $promo->tipo === 'fijo' ? \App\Support\Dinero::formato($promo->valor) : $promo->valor.'%' }}</option>
                            @endforeach
                        </x-ui.select>
                        <p class="text-caption">Elige otro plan para cambiar al renovar. Para ingresar se exige {{ $politica->abono_minimo_porcentaje ? 'el '.$politica->abono_minimo_porcentaje.' % del total' : 'un primer abono' }}.
                            @if ($politica->plazo_saldo_dias)
                                El saldo vence al cumplir {{ $politica->plazo_saldo_dias }} días desde el inicio o la venta, lo que ocurra después.
                            @endif
                            @if ($politica->matricula_centimos)
                                Se suman {{ \App\Support\Dinero::formato($politica->matricula_centimos) }} de matrícula tras {{ $politica->matricula_tras_dias }} días sin contrato.
                            @endif
                            @if ($politica->tolerancia_dias)
                                Hasta {{ $politica->tolerancia_dias }} días después del vencimiento se conserva la continuidad si quedan días utilizables.
                            @endif
                        </p>
                    </div>
                    <x-ui.input name="periodos" label="Periodos" type="number" min="1" max="36" value="1" required />
                    <x-ui.input name="fecha_inicio" label="Inicio (opcional)" type="date" hint="Vacío = acumular días." />
                </fieldset>

                @if ($sedes->count() > 1)
                    <div>
                        <p class="mb-1.5 text-body-bold font-body-bold text-default-font">Sedes habilitadas</p>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($sedes as $s)
                                <label class="flex cursor-pointer items-center gap-2 rounded-pill bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font">
                                    <input type="checkbox" name="sede_ids[]" value="{{ $s->id }}" @checked((int) ($sedeActivaId ?? $sedes->first()?->id) === (int) $s->id) class="accent-brand-primary">
                                    <span>{{ $s->nombre }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'nueva-membresia')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Registrar membresía</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpush
@endpermiso
