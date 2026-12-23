@extends('layouts.app')
@section('titulo', $socio->nombre_completo)

@php
    $partesNombre = preg_split('/\s+/', trim($socio->nombre_completo)) ?: [];
    $inicialesSocio = strtoupper(mb_substr($partesNombre[0] ?? '?', 0, 1).mb_substr($partesNombre[1] ?? '', 0, 1));
    $asistenciasPermitidas = $socio->registrosAcceso->where('resultado', 'permitido')->count();
    $ultimoAcceso = $socio->registrosAcceso->first();

    $diasTotales = 0;
    $diasRestantes = 0;
    $progresoPorcentaje = 0;
    if ($membresiaVigente) {
        $inicioCarbon = \Illuminate\Support\Carbon::parse($membresiaVigente->fecha_inicio)->startOfDay();
        $finCarbon = \Illuminate\Support\Carbon::parse($membresiaVigente->fin_exclusivo)->startOfDay();
        $hoyCarbon = \Illuminate\Support\Carbon::parse($hoy)->startOfDay();
        $diasTotales = max(1, (int) $inicioCarbon->diffInDays($finCarbon));
        $diasRestantes = max(0, (int) $hoyCarbon->diffInDays($finCarbon, false));
        $diasTranscurridos = max(0, min($diasTotales, $diasTotales - $diasRestantes));
        $progresoPorcentaje = (int) round(($diasTranscurridos / $diasTotales) * 100);
    }
@endphp

@section('encabezado')
    <header class="flex w-full flex-col gap-3">
        <x-ui.breadcrumbs :items="[['label' => 'Socios', 'url' => route('socios.index')], ['label' => $socio->nombre_completo]]" />

        <div class="flex w-full flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-3.5">
                <span class="grid size-11 shrink-0 place-items-center rounded-pill bg-brand-primary text-body-bold font-body-bold text-on-brand-primary">
                    {{ $inicialesSocio }}
                </span>
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-headline-small font-headline-small text-default-font">{{ $socio->nombre_completo }}</h1>
                        @if ($socio->desactivado_en === null)
                            <x-ui.badge tono="verde">Activo</x-ui.badge>
                        @else
                            <x-ui.badge tono="rojo">Inactivo</x-ui.badge>
                        @endif
                    </div>
                    <p class="whitespace-nowrap text-caption font-caption text-subtext-color tabular-nums">
                        Socio N° {{ $socio->numero_socio }} · Alta {{ \Illuminate\Support\Carbon::parse($socio->fecha_alta)->format('d/m/Y') }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @permiso('socios.registrar')
                    <button type="button" @click="$dispatch('abrir-modal', 'editar-socio')"
                            class="whitespace-nowrap rounded-pill bg-surface-container px-4 py-2 text-caption font-body-bold text-default-font transition cursor-pointer hover:bg-surface-high active:scale-[0.98]">
                        Editar datos
                    </button>
                    <form method="POST" action="{{ route('socios.estado', $socio->id) }}"
                          @if ($socio->desactivado_en === null)
                              data-confirmar="El socio dejará de poder ingresar hasta que lo reactives."
                              data-confirmar-titulo="¿Desactivar a {{ $socio->nombre_completo }}?"
                              data-confirmar-boton="Sí, desactivar"
                          @endif>
                        @csrf
                        @method('PATCH')
                        <button type="submit" data-submit-lock
                                @class([
                                    'whitespace-nowrap rounded-pill border border-solid px-4 py-2 text-caption font-body-bold transition cursor-pointer active:scale-[0.98]',
                                    'border-error-bg bg-surface-lowest text-error-text hover:bg-error-bg' => $socio->desactivado_en === null,
                                    'border-surface-high bg-surface-lowest text-default-font hover:bg-surface-low' => $socio->desactivado_en !== null,
                                ])>
                            {{ $socio->desactivado_en === null ? 'Desactivar' : 'Reactivar' }}
                        </button>
                    </form>
                @endpermiso
                @permiso('membresias.renovar')
                    <x-ui.button @click="$dispatch('abrir-modal', 'renovar-ficha')" class="whitespace-nowrap active:scale-[0.98]">
                        Renovar membresía
                    </x-ui.button>
                @endpermiso
            </div>
        </div>
    </header>
@endsection

@section('contenido')
    @permiso('membresias.renovar')
        @if (request()->query('abrir') === 'asignar-membresia')
            <div x-data x-init="$nextTick(() => $dispatch('abrir-modal', 'renovar-ficha'))" class="hidden"></div>
        @endif
    @endpermiso
    @if ($membresiaVigente && $membresiaVigente->saldo_centimos > 0)
        @php
            $textoSaldo = ($membresiaVigente->precio_centimos > 0 && $membresiaVigente->saldo_centimos === $membresiaVigente->precio_centimos)
                ? 'Ingreso pendiente del primer abono'
                : ($membresiaVigente->impedimentoPago($hoy) ?? 'Saldo pendiente');
        @endphp
        <div role="alert" class="flex w-full flex-wrap items-center justify-between gap-3 rounded-2xl bg-alert-bg px-4 py-2.5 text-alert-text">
            <div class="flex flex-wrap items-center gap-2 text-caption">
                <x-ui.icon name="warning" class="shrink-0 text-[18px]" />
                <span class="font-body-bold">{{ $textoSaldo }}</span>
                <span class="tabular-nums">· Saldo {{ \App\Support\Dinero::formato((int) $membresiaVigente->saldo_centimos) }}</span>
            </div>
            @permiso('membresias.cobrar')
                @funcion('pagos')
                    <a href="{{ route('pagos.index', ['cobrar' => 'membresia:'.$membresiaVigente->id, 'volver' => 'socio:'.$socio->id]) }}"
                       class="shrink-0 whitespace-nowrap rounded-pill bg-brand-primary px-3.5 py-1 text-caption font-body-bold text-on-brand-primary transition hover:opacity-90">
                        Cobrar saldo
                    </a>
                @endfuncion
            @endpermiso
        </div>
    @endif

    <x-ui.tabs etiqueta="Ficha del socio" :tabs="['resumen' => 'Resumen y Carnet QR', 'membresias' => 'Historial de membresías', 'accesos' => 'Historial de accesos', 'avisos' => 'Avisos']" class="w-full">
        {{-- Pestaña 1: Superficie única de detalle + Credencial QR equilibrada --}}
        <div x-show="tab === 'resumen'" role="tabpanel" :id="$id('panel', 'resumen')" :aria-labelledby="$id('tab', 'resumen')" class="grid items-stretch gap-5 lg:grid-cols-12">
            {{-- Columna izquierda: 3 bandas separadas por divisores sutiles (sin tarjetas anidadas) --}}
            <section class="flex flex-col justify-between divide-y divide-surface-high/60 rounded-card bg-surface-lowest dark:border dark:border-solid dark:border-surface-high lg:col-span-8">
                {{-- Banda 1: Membresía vigente --}}
                <div class="p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-caption font-caption text-subtext-color">Membresía actual</p>
                            @if ($membresiaVigente)
                                <h2 class="mt-1 text-title-large font-title-large text-default-font">{{ $membresiaVigente->es_prueba ? 'Pase de prueba · ' : '' }}{{ $membresiaVigente->plan?->nombre }}</h2>
                                @if ($membresiaVigente->saldo_centimos > 0)
                                    <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                        <span class="rounded-pill bg-alert-bg px-2.5 py-0.5 text-caption font-body-bold text-alert-text tabular-nums">
                                            Saldo pendiente · {{ \App\Support\Dinero::formato((int) $membresiaVigente->saldo_centimos) }}
                                        </span>
                                    </div>
                                @endif
                                <p class="mt-1 text-caption font-caption text-subtext-color tabular-nums">
                                    {{ \Illuminate\Support\Carbon::parse($membresiaVigente->fecha_inicio)->format('d/m/Y') }}
                                    → {{ \Illuminate\Support\Carbon::parse($membresiaVigente->fin_exclusivo)->subDay()->format('d/m/Y') }}
                                </p>
                            @else
                                <h2 class="mt-1 text-title-medium font-title-medium text-default-font">Sin membresía vigente</h2>
                                <p class="mt-1 text-caption font-caption text-subtext-color">Asigna una tarifa para habilitar el ingreso con QR.</p>
                            @endif
                        </div>

                        @if ($membresiaVigente)
                            <div class="text-right tabular-nums">
                                <span class="text-kpi-value font-kpi-value text-default-font">{{ $diasRestantes }}</span>
                                <span class="block text-caption font-caption text-subtext-color">{{ $diasRestantes === 1 ? 'día restante' : 'días restantes' }}</span>
                            </div>
                        @elseif (\Illuminate\Support\Facades\Route::has('membresias.store'))
                            @permiso('membresias.renovar')
                                <button type="button" @click="$dispatch('abrir-modal', 'renovar-ficha')"
                                        class="rounded-pill bg-brand-primary px-4 py-2 text-caption font-body-bold text-on-brand-primary transition cursor-pointer hover:opacity-90 active:scale-[0.98]">
                                    Asignar plan
                                </button>
                            @endpermiso
                        @endif
                    </div>

                    @if ($membresiaVigente)
                        <div class="mt-4 h-1.5 w-full overflow-hidden rounded-pill bg-surface-low" aria-hidden="true">
                            <div class="h-full rounded-pill bg-success-text transition-all" style="width: {{ $progresoPorcentaje }}%"></div>
                        </div>
                    @endif
                </div>

                {{-- Banda 2: Métricas inline --}}
                <div class="grid grid-cols-3 divide-x divide-surface-high/60 mobile:grid-cols-1 mobile:divide-x-0 mobile:divide-y">
                    <div class="px-6 py-4">
                        <p class="text-caption font-caption text-subtext-color">Asistencias</p>
                        <p class="mt-0.5 text-title-medium font-title-medium text-default-font tabular-nums">{{ $asistenciasPermitidas }}</p>
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-caption font-caption text-subtext-color">Último ingreso</p>
                        <p class="mt-0.5 text-body-bold font-body-bold text-default-font tabular-nums">
                            {{ $ultimoAcceso ? \Illuminate\Support\Carbon::parse($ultimoAcceso->ocurrido_en)->timezone('America/Lima')->format('d/m/Y H:i') : 'Sin registros' }}
                        </p>
                    </div>
                    <div class="px-6 py-4">
                        <p class="text-caption font-caption text-subtext-color">Membresías</p>
                        <p class="mt-0.5 text-title-medium font-title-medium text-default-font tabular-nums">{{ $socio->membresias->count() }}</p>
                    </div>
                </div>

                {{-- Banda 3: Contacto --}}
                <dl class="grid gap-6 p-6 sm:grid-cols-2">
                    <div>
                        <dt class="text-caption font-caption text-subtext-color">Teléfono</dt>
                        <dd class="mt-1 text-body-bold font-body-bold text-default-font tabular-nums">
                            {{ $socio->telefono ?: 'No registrado' }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-caption font-caption text-subtext-color">Correo electrónico</dt>
                        <dd class="mt-1 break-all text-body-bold font-body-bold text-default-font">
                            {{ $socio->correo ?: 'No registrado' }}
                        </dd>
                    </div>
                </dl>
            </section>

            {{-- Columna derecha: Credencial QR sin doble caja intermedia --}}
            <aside class="flex flex-col justify-between gap-5 rounded-card bg-surface-lowest p-6 dark:border dark:border-solid dark:border-surface-high lg:col-span-4"
                   x-data="{
                       async enviarWhatsApp() {
                           await window.enviarQrPorWhatsApp({
                               qrUrl: @js(route('socios.qr', $socio->id)),
                               nombre: @js($socio->nombre_completo),
                               telefono: @js($socio->telefono ?? ''),
                               gimnasio: @js($organizacionActual->nombre ?? config('app.name', 'FitnessCat')),
                           });
                       }
                   }">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <h2 class="text-title-medium font-title-medium text-default-font">Credencial QR</h2>
                        <p class="text-caption font-caption text-subtext-color">Escanea en recepción</p>
                    </div>
                    <span class="rounded-pill bg-surface-low px-2.5 py-1 text-[11px] font-caption text-default-font tabular-nums">
                        N° {{ $socio->numero_socio }}
                    </span>
                </div>

                <div class="flex justify-center py-1">
                    <img src="{{ route('socios.qr', $socio->id) }}"
                         alt="Carnet QR {{ $socio->numero_socio }}"
                         class="size-44 rounded-2xl border border-solid border-surface-high bg-white p-2.5">
                </div>

                <div class="flex flex-col gap-2">
                    <button type="button" @click="enviarWhatsApp()"
                            class="w-full whitespace-nowrap rounded-pill bg-success-bg px-4 py-2.5 text-caption font-body-bold text-success-text transition cursor-pointer hover:opacity-90 active:scale-[0.98]">
                        Enviar por WhatsApp
                    </button>
                    <div class="grid grid-cols-2 gap-2">
                        <a href="{{ route('socios.qr', ['id' => $socio->id, 'descargar' => 1]) }}"
                           class="flex items-center justify-center whitespace-nowrap rounded-pill bg-surface-low px-3 py-2 text-caption font-caption text-default-font transition hover:bg-surface-container active:scale-[0.98]">
                            Descargar QR
                        </a>
                        <button type="button" onclick="window.print()"
                                class="flex items-center justify-center whitespace-nowrap rounded-pill bg-surface-low px-3 py-2 text-caption font-caption text-default-font transition cursor-pointer hover:bg-surface-container active:scale-[0.98]">
                            Imprimir
                        </button>
                    </div>
                </div>
            </aside>
        </div>

        {{-- Pestaña 2: Historial de membresías en lista compacta --}}
        <div x-show="tab === 'membresias'" role="tabpanel" :id="$id('panel', 'membresias')" :aria-labelledby="$id('tab', 'membresias')" x-cloak>
            @if ($socio->membresias->isEmpty())
                <div class="rounded-card bg-surface-lowest p-6">
                    <x-ui.empty-state icono="card" titulo="Sin historial de membresías" descripcion="Aún no se le ha asignado ninguna membresía." />
                </div>
            @else
                <ul class="w-full overflow-hidden rounded-card bg-surface-lowest divide-y divide-surface-high/60 dark:border dark:border-solid dark:border-surface-high">
                    @foreach ($socio->membresias as $m)
                        @php
                            $inicioStr = $m->fecha_inicio->toDateString();
                            $finStr = $m->fin_exclusivo->toDateString();
                            $esVigente = $m->cancelado_en === null && $inicioStr <= $hoy && $finStr > $hoy;
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="text-body-bold font-body-bold text-default-font">{{ $m->es_prueba ? 'Pase de prueba · ' : '' }}{{ $m->plan?->nombre }}</p>
                                <p class="text-caption">#{{ $m->id }} · Saldo {{ \App\Support\Dinero::formato($m->saldo_centimos) }}</p>
                                <p class="text-caption font-caption text-subtext-color tabular-nums">
                                    {{ \Illuminate\Support\Carbon::parse($m->fecha_inicio)->format('d/m/Y') }} →
                                    {{ \Illuminate\Support\Carbon::parse($m->fin_exclusivo)->subDay()->format('d/m/Y') }}
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-3">
                                <x-ui.money :centimos="(int) $m->precio_centimos" class="text-body-bold font-body-bold text-default-font tabular-nums" />
                                @if ($m->cancelado_en === null && $m->saldo_centimos > 0)
                                    @permiso('membresias.cobrar')
                                        @funcion('pagos')
                                            <a href="{{ route('pagos.index', ['cobrar' => 'membresia:'.$m->id, 'volver' => 'socio:'.$socio->id]) }}"
                                               class="rounded-pill bg-brand-primary px-3 py-1 text-caption font-body-bold text-on-brand-primary transition hover:opacity-90">
                                                Cobrar
                                            </a>
                                        @endfuncion
                                    @endpermiso
                                @endif
                                @if ($m->cancelado_en !== null)
                                    <x-ui.badge tono="rojo">Cancelada</x-ui.badge>
                                @elseif ($esVigente && $m->pausada($hoy))
                            <x-ui.badge tono="ambar">Pausada</x-ui.badge>
                        @elseif ($esVigente)
                                    <x-ui.badge tono="verde">Vigente</x-ui.badge>
                                @elseif ($inicioStr > $hoy)
                                    <x-ui.badge tono="azul">Programada</x-ui.badge>
                                @else
                                    <x-ui.badge tono="gris">Vencida</x-ui.badge>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        {{-- Pestaña 3: Historial de accesos en lista compacta --}}
        <div x-show="tab === 'accesos'" role="tabpanel" :id="$id('panel', 'accesos')" :aria-labelledby="$id('tab', 'accesos')" x-cloak>
            @if ($socio->registrosAcceso->isEmpty())
                <div class="rounded-card bg-surface-lowest p-6">
                    <x-ui.empty-state icono="qr" titulo="Sin accesos registrados" descripcion="Los ingresos de este socio aparecerán aquí." />
                </div>
            @else
                <ul class="w-full overflow-hidden rounded-card bg-surface-lowest divide-y divide-surface-high/60 dark:border dark:border-solid dark:border-surface-high">
                    @foreach ($socio->registrosAcceso as $a)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                            <div class="min-w-0">
                                <p class="text-body-bold font-body-bold text-default-font tabular-nums">
                                    {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('d/m/Y H:i') }}
                                </p>
                                <p class="text-caption font-caption text-subtext-color">
                                    {{ $a->sede?->nombre ?? 'Sede' }} · {{ $a->motivo ?? ($a->membresia?->plan?->nombre ?? 'Validación QR') }}
                                </p>
                            </div>
                            @if ($a->resultado === 'permitido')
                                <x-ui.badge tono="verde">Permitido</x-ui.badge>
                            @else
                                <x-ui.badge tono="rojo">Rechazado</x-ui.badge>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
        <div x-show="tab === 'avisos'" role="tabpanel" :id="$id('panel', 'avisos')" :aria-labelledby="$id('tab', 'avisos')" x-cloak class="space-y-3">
            <p class="text-caption text-subtext-color">
                Últimos 20 avisos por correo · Hora de Lima
                @if (! config('fitnesscat.avisos_socios_enviar'))
                    · Simulación activa. Los mensajes se generan sin enviarlos al socio.
                @endif
            </p>
            @if (! $socio->correo)
                <p class="text-caption text-alert-text">Falta registrar el correo del socio.</p>
            @endif
            <ul class="overflow-hidden rounded-card bg-surface-lowest divide-y divide-surface-high/60 dark:border dark:border-solid dark:border-surface-high">
                @forelse ($avisos as $aviso)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                        <div>
                            <p class="text-body-bold font-body-bold text-default-font">
                                {{ $aviso->tipo === 'vencimiento' ? 'Vencimiento de membresía' : 'Inactividad' }}
                            </p>
                            <p class="text-caption text-subtext-color">
                                {{ \Illuminate\Support\Carbon::parse($aviso->actualizado_en, 'UTC')->timezone('America/Lima')->format('d/m/Y H:i') }}
                                · {{ $aviso->intentos }} {{ $aviso->intentos === 1 ? 'intento' : 'intentos' }}
                                @if ($aviso->simulacion) · Simulación @endif
                            </p>
                        </div>
                        <x-ui.badge :tono="match ($aviso->estado) {
                            'enviado' => 'verde', 'fallido' => 'rojo', 'simulado' => 'azul', 'omitido' => 'gris', default => 'ambar',
                        }">{{ ucfirst($aviso->estado) }}</x-ui.badge>
                    </li>
                @empty
                    <li class="p-5 text-caption text-subtext-color">Todavía no hay avisos para este socio.</li>
                @endforelse
            </ul>
        </div>
    </x-ui.tabs>
@endsection

@push('modales')
    @permiso('socios.registrar')
        <x-ui.modal id="editar-socio" titulo="Editar socio" subtitulo="N° {{ $socio->numero_socio }}">
            <form method="POST" action="{{ route('socios.update', $socio->id) }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-ui.input id="editar-socio-numero" name="numero_socio" label="Número de socio" :value="$socio->numero_socio" required />
                <x-ui.input id="editar-socio-nombre" name="nombre_completo" label="Nombre completo" :value="$socio->nombre_completo" autocomplete="name" required />
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-ui.input id="editar-socio-telefono" name="telefono" label="Teléfono" type="tel" inputmode="tel" autocomplete="tel" :value="$socio->telefono" />
                    <x-ui.input id="editar-socio-correo" name="correo" label="Correo" type="email" autocomplete="email" :value="$socio->correo" />
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'editar-socio')">Cancelar</x-ui.button>
                    <x-ui.button type="submit">Guardar</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpermiso

    @permiso('membresias.renovar')
        @php
            $planesFichaJs = $planes->map(static fn ($p): array => [
                'id' => (int) $p->id,
                'precio_centimos' => (int) $p->precio_centimos,
            ])->values();
            $turnosFichaJs = $turnosAbiertos->map(static fn ($t): array => [
                'id' => (int) $t->id,
                'sede_id' => (int) $t->sede_id,
                'label' => ($t->puntoVenta?->nombre ?? 'Caja').' · Turno #'.$t->id,
            ])->values();
            $planFichaDefaultId = (string) ($planes->first()?->id ?? '');
        @endphp
        <x-ui.modal id="renovar-ficha" titulo="Renovar / Asignar Membresía" subtitulo="{{ $socio->nombre_completo }}">
            <form x-data="ventaMembresia({
                      planes: @js($planesFichaJs),
                      turnos: @js($turnosFichaJs),
                      sedeInicial: @js($sedeActivaId ?? $sedes->first()?->id),
                      planInicial: @js($planFichaDefaultId)
                  })"
                  method="POST" action="{{ route('membresias.store') }}" class="space-y-4">
                @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                <input type="hidden" name="volver" value="socio:{{ $socio->id }}">
                <input type="hidden" name="socio_id" value="{{ $socio->id }}">
                <input type="hidden" name="sede_id" value="{{ $sedeActivaId ?? $sedes->first()?->id }}">

                <x-ui.select id="renovar-ficha-plan" name="plan_id" label="Tarifa del gimnasio" x-model="planId" required>
                    @foreach ($planes as $plan)
                        <option value="{{ $plan->id }}">
                            {{ $plan->nombre }} · {{ \App\Support\Dinero::formato((int) $plan->precio_centimos) }} ({{ $plan->duracion }} {{ $plan->unidad }})
                        </option>
                    @endforeach
                </x-ui.select>

                <x-ui.input id="renovar-ficha-periodos" name="periodos" label="Periodos" type="number" min="1" max="36" value="1" x-model.number="periodos" required />

                @include('partials.cobro-membresia-modal', ['turnosAbiertos' => $turnosAbiertos])

                <div class="flex justify-end gap-2 pt-2">
                    <x-ui.button type="button" variant="ghost" @click="$dispatch('cerrar-modal', 'renovar-ficha')">Cancelar</x-ui.button>
                    <x-ui.button type="submit" x-text="cobrarAhora ? 'Registrar y cobrar' : 'Registrar membresía'">Registrar membresía</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endpermiso
@endpush
