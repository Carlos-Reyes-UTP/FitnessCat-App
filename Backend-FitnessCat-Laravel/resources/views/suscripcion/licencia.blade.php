@extends('layouts.app')
@section('titulo', 'Emisión de licencia local')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div>
            <x-ui.breadcrumbs :items="[
                ['label' => 'Suscripción', 'url' => route('suscripcion.index')],
                ['label' => 'Licencia local'],
            ]" />
            <h1 class="text-headline-small font-headline-small text-default-font">Emisión de licencia local</h1>
            <p class="mt-0.5 text-caption font-caption text-subtext-color">
                Contrato #{{ $contrato->id }} · {{ $contrato->organizacion?->nombre }} · {{ $contrato->sede?->nombre ?? 'Instalación local' }}
            </p>
        </div>

        <x-ui.button variant="outlined" :href="route('suscripcion.periodos', $contrato->id)">
            Ver periodos
        </x-ui.button>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-gimnasio')

    @php
        $licencia = $licenciaEmitida['licencia'] ?? $contrato->licenciaLocal;
        $claveMostrar = $claveRecienEmitida ?? ($licenciaEmitida['clave_firmada'] ?? null);
        $expiraMostrar = $licenciaEmitida['expira_en'] ?? ($vigenciaHasta ?? '—');
    @endphp

    <div class="grid w-full grid-cols-12 items-start gap-6 mobile:grid-cols-1">
        {{-- Columna izquierda: emitir licencia --}}
        <div class="col-span-5 mobile:col-span-1">
            <x-ui.card titulo="Emitir licencia firmada" subtitulo="Genera una clave Ed25519 vinculada al contrato y su vigencia">
                <form method="POST" action="{{ route('suscripcion.licencia.emitir', $contrato->id) }}" class="space-y-4">
                    @csrf

                    <x-ui.input name="identificador_instalacion"
                                label="Identificador de instalación"
                                :value="$licencia?->identificador_instalacion"
                                placeholder="Ej. GYM-SEDE-01-SRV"
                                hint="Identificador único del servidor o equipo local del cliente."
                                required />

                    <x-ui.input name="numero_version"
                                label="Número de versión"
                                type="number"
                                min="1"
                                step="1"
                                :value="$licencia?->numero_version ?? 1"
                                hint="Incrementa el número de versión cada vez que reemitas la clave."
                                required />

                    <div class="pt-2">
                        <x-ui.button type="submit" class="w-full">Emitir licencia firmada</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Columna derecha: estado y visor de clave --}}
        <div class="col-span-7 mobile:col-span-1">
            <x-ui.card titulo="Estado de la licencia local" subtitulo="Datos firmados y descarga del archivo .lic">
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    @if ($claveRecienEmitida)
                        <x-ui.badge tono="verde">Clave emitida recientemente</x-ui.badge>
                    @elseif ($licencia)
                        <x-ui.badge tono="azul">Licencia registrada</x-ui.badge>
                    @else
                        <x-ui.badge tono="gris">Pendiente de emisión</x-ui.badge>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-3 mobile:grid-cols-1">
                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Identificador de instalación</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ $licencia?->identificador_instalacion ?? 'Sin emitir' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Número de versión</dt>
                        <dd class="mt-0.5 font-mono text-caption tabular-nums text-default-font">
                            {{ $licencia?->numero_version ? 'v'.$licencia->numero_version : '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Emitida el</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ $licencia?->emitida_en ? \Illuminate\Support\Carbon::parse($licencia->emitida_en)->format('d/m/Y H:i') : '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Expira el</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ $expiraMostrar }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-5 border-t border-solid border-surface-high pt-4">
                    @if ($claveMostrar)
                        <div x-data="{ copiada: false }" class="space-y-3">
                            <label for="clave-firmada-local" class="block text-body-bold font-body-bold text-default-font">
                                Clave firmada (FC1)
                            </label>
                            <textarea id="clave-firmada-local"
                                      x-ref="claveLicencia"
                                      readonly
                                      rows="4"
                                      class="block w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-3 font-mono text-caption text-default-font outline-none focus:border-brand-primary">{{ $claveMostrar }}</textarea>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-ui.button type="button"
                                             variant="outlined"
                                             @click="navigator.clipboard?.writeText($refs.claveLicencia.value).then(() => { copiada = true; setTimeout(() => copiada = false, 2000); })">
                                    <span x-text="copiada ? 'Copiada' : 'Copiar clave'">Copiar clave</span>
                                </x-ui.button>

                                <x-ui.button :href="route('suscripcion.licencia.descargar', $contrato->id)">
                                    Descargar archivo .lic
                                </x-ui.button>
                            </div>
                        </div>
                    @else
                        <x-ui.empty-state icono="shield"
                                          titulo="Aún no hay una clave emitida"
                                          descripcion="Ingresa el identificador de instalación y presiona «Emitir licencia firmada» para generar la clave Ed25519 y el archivo .lic." />
                    @endif
                </div>
            </x-ui.card>
        </div>
    </div>
@endsection
