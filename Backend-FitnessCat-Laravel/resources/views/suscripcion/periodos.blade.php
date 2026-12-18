@extends('layouts.app')
@section('titulo', 'Periodos de servicio')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div>
            <x-ui.breadcrumbs :items="[
                ['label' => 'Suscripción', 'url' => route('suscripcion.index')],
                ['label' => 'Periodos de servicio'],
            ]" />
            <h1 class="text-headline-small font-headline-small text-default-font">Periodos de servicio</h1>
            <p class="mt-0.5 text-caption font-caption text-subtext-color">
                Contrato #{{ $contrato->id }} · {{ $contrato->modalidad === 'local' ? 'Local · '.($contrato->sede?->nombre ?? 'Sede') : 'Nube (SaaS)' }}
            </p>
        </div>

        @if ($contrato->modalidad === 'local' && auth()->user()->can('administrar-plataforma') && Route::has('suscripcion.licencia'))
            <x-ui.button variant="outlined" :href="route('suscripcion.licencia', $contrato->id)">
                Licencia local
            </x-ui.button>
        @endif
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-gimnasio')

    @php
        $estadoVigencia = (string) ($vigenciaActual['estado'] ?? 'Sin vigencia');
        $estadoTono = match (mb_strtolower($estadoVigencia)) {
            'activo', 'vigente' => 'verde',
            'en prueba', 'prueba' => 'azul',
            'cancelado', 'vencido' => 'rojo',
            default => 'ambar',
        };

        $periodosDesc = $contrato->periodos
            ->sortByDesc(fn ($p) => [$p->fecha_inicio?->toDateString() ?? '', (int) $p->id])
            ->values();

        $diaDefecto = ! empty($proximoInicio)
            ? \Illuminate\Support\Carbon::parse($proximoInicio)->day
            : 1;
    @endphp

    {{-- 3 KPIs --}}
    <div class="grid w-full grid-cols-3 items-stretch gap-4 mobile:grid-cols-1">
        <x-ui.stat titulo="Oferta actual"
                   :valor="$vigenciaActual['oferta_nombre'] ?? ($contrato->ofertaInicial?->nombre ?? '—')"
                   :detalle="$estadoVigencia"
                   :detalleTono="$estadoTono" />

        <x-ui.stat titulo="Vigencia hasta"
                   :valor="$vigenciaActual['hasta'] ?? '—'"
                   :detalle="'Prueba: '.$contrato->inicio_prueba?->format('d/m/Y').' al '.$contrato->fin_prueba_exclusivo?->copy()->subDay()->format('d/m/Y')"
                   detalleTono="texto" />

        <x-ui.stat titulo="Periodos registrados"
                   :valor="$contrato->periodos->count()"
                   :detalle="$contrato->fecha_cancelacion ? 'Cancelado el '.$contrato->fecha_cancelacion->format('d/m/Y') : 'Renovación activa'"
                   :detalleTono="$contrato->fecha_cancelacion ? 'rojo' : 'verde'" />
    </div>

    <div class="grid w-full grid-cols-12 items-start gap-6 mobile:grid-cols-1">
        {{-- Columna izquierda: formulario y tarjeta futura --}}
        <div class="col-span-5 space-y-6 mobile:col-span-1">
            @can('administrar-plataforma')
<x-ui.card titulo="Registrar periodo de servicio" subtitulo="Agrega una mensualidad o periodo pagado sin solapar fechas">
                <form method="POST" action="{{ route('suscripcion.periodos.store', $contrato->id) }}" class="space-y-4">
                    @csrf

                    <x-ui.select name="oferta_id"
                                 label="Oferta comercial"
                                 :value="$ofertaPreseleccionadaId ?? $contrato->oferta_inicial_id"
                                 required>
                        @foreach ($ofertasModalidad as $oferta)
                            <option value="{{ $oferta->id }}" @selected((string) old('oferta_id', $ofertaPreseleccionadaId ?? $contrato->oferta_inicial_id) === (string) $oferta->id)>
                                {{ $oferta->nombre }} · {{ \App\Support\Dinero::formato((int) $oferta->mensualidad_centimos, $oferta->moneda ?? null) }}/mes
                            </option>
                        @endforeach
                    </x-ui.select>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="fecha_inicio"
                                    label="Fecha de inicio"
                                    type="date"
                                    :value="$proximoInicio"
                                    required />

                        <x-ui.input name="fin_exclusivo"
                                    label="Fin exclusivo"
                                    type="date"
                                    :value="$proximoFin"
                                    hint="Primer día no cubierto."
                                    required />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.input name="dia_facturacion"
                                    label="Día de facturación"
                                    type="number"
                                    min="1"
                                    max="31"
                                    step="1"
                                    :value="$diaDefecto"
                                    required />

                        <x-ui.input name="comprobante"
                                    label="Comprobante"
                                    placeholder="FAC-2026-0001"
                                    required />
                    </div>

                    <div class="flex justify-end pt-2">
                        <x-ui.button type="submit" class="w-full">Registrar periodo</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
@else
<p>Para renovar o cambiar de plan, contacta al equipo de FitnessCat.</p>
@endcan

            <x-ui.card tonal
                       titulo="Pasarela de pago y suspensión automática por impago (próximamente)"
                       subtitulo="Automatización planificada">
                <p class="text-caption font-caption text-subtext-color">
                    Próximamente podrás conectar cobros automáticos con tarjeta y configurar reglas de suspensión automática cuando un periodo venza sin renovación. Mientras tanto, registra aquí los comprobantes validados para extender la vigencia del contrato.
                </p>
            </x-ui.card>
        </div>

        {{-- Columna derecha: historial de periodos --}}
        <div class="col-span-7 mobile:col-span-1">
            <x-ui.table :headers="['Vigencia', 'Oferta', 'Alta', 'Cuota', 'Comprobante', 'Registrado por']">
                @forelse ($periodosDesc as $periodo)
                    <tr>
                        <td class="px-6 py-4 whitespace-nowrap">
                            <span class="block font-mono text-caption text-default-font">
                                {{ $periodo->fecha_inicio?->format('d/m/Y') }} → {{ $periodo->fin_exclusivo?->copy()->subDay()->format('d/m/Y') }}
                            </span>
                            <span class="block font-mono text-caption text-subtext-color">
                                Fin excl.: {{ $periodo->fin_exclusivo?->format('d/m/Y') }} · Día {{ $periodo->dia_facturacion }}
                            </span>
                        </td>

                        <td class="px-6 py-4 text-body-bold font-body-bold text-default-font">
                            {{ $periodo->oferta?->nombre ?? 'Oferta #'.$periodo->oferta_id }}
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap text-caption font-caption text-subtext-color">
                            <x-ui.money :centimos="(int) $periodo->alta_centimos" :moneda="$periodo->moneda" />
                        </td>

                        <td class="px-6 py-4 whitespace-nowrap">
                            <x-ui.money :centimos="(int) $periodo->cuota_centimos" :moneda="$periodo->moneda" class="text-body-bold font-body-bold text-default-font" />
                        </td>

                        <td class="px-6 py-4 font-mono text-caption text-default-font whitespace-nowrap">
                            {{ $periodo->comprobante }}
                        </td>

                        <td class="px-6 py-4">
                            <span class="block text-caption font-caption text-default-font">
                                {{ $periodo->registradoPor?->nombre ?? 'Sistema' }}
                            </span>
                            <span class="block font-mono text-caption text-subtext-color">
                                {{ $periodo->registrado_en ? \Illuminate\Support\Carbon::parse($periodo->registrado_en)->format('d/m/Y H:i') : '—' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="p-6">
                            <x-ui.empty-state icono="receipt"
                                              titulo="Sin periodos registrados"
                                              descripcion="Aquí aparecerán los periodos confirmados por FitnessCat." />
                        </td>
                    </tr>
                @endforelse
            </x-ui.table>
        </div>
    </div>
@endsection
