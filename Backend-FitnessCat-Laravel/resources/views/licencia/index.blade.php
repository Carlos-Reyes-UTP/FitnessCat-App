@extends('layouts.app')
@section('titulo', 'Estado de licencia')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Configuración · Instalación local</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Estado de licencia</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @php $uso = app(\App\Modules\Membresias\Services\CuotasService::class)->uso($organizacion->id); @endphp
    @include('partials.cuotas-plan', ['titulo' => 'Uso del plan actual', 'limites' => $plan['limites']])

    @php
        $estadoCodigo = (string) ($estadoLicencia['estado'] ?? 'sin_licencia');
        [$estadoLabel, $estadoTono] = match ($estadoCodigo) {
            'vigente' => ['Vigente', 'verde'],
            'por_vencer' => ['Por vencer', 'ambar'],
            'prueba' => ['Prueba activa', 'azul'],
            'vencida' => ['Vencida', 'rojo'],
            'invalida' => ['Inválida', 'rojo'],
            default => ['Sin licencia', 'gris'],
        };

        $firmaValida = ! empty($estadoLicencia['firma_valida']);
        $diasRestantes = $estadoLicencia['dias_restantes'] ?? null;
        if ($diasRestantes === null) {
            $vigenciaDetalle = 'Sin fecha de expiración';
            $vigenciaTono = 'gris';
        } elseif ((int) $diasRestantes < 0) {
            $diasAbs = abs((int) $diasRestantes);
            $vigenciaDetalle = 'Vencida hace '.$diasAbs.' '.($diasAbs === 1 ? 'día' : 'días');
            $vigenciaTono = 'rojo';
        } elseif ((int) $diasRestantes === 0) {
            $vigenciaDetalle = 'Vence hoy';
            $vigenciaTono = 'ambar';
        } else {
            $vigenciaDetalle = 'Quedan '.$diasRestantes.' '.((int) $diasRestantes === 1 ? 'día' : 'días');
            $vigenciaTono = ! empty($estadoLicencia['aviso_vencimiento_proximo']) ? 'ambar' : 'verde';
        }

        $funcionesActivas = ! empty($estadoLicencia['funciones'])
            ? $estadoLicencia['funciones']
            : ($plan['funciones'] ?? []);

        $nivelMostrar = $estadoLicencia['nivel'] ?? ($plan['nivel'] ?? null);
    @endphp

    @if (! empty($estadoLicencia['aviso_vencimiento_proximo']) && empty($estadoLicencia['modo_solo_lectura']))
        <div role="status" class="flex w-full items-center gap-3 rounded-card bg-alert-bg px-5 py-3.5 text-alert-text">
            <x-ui.icon name="warning" class="flex-none text-[20px]" />
            <p class="text-caption font-caption">
                <span class="font-body-bold">Tu licencia local vence pronto</span>
                <span class="tabular-nums"> · Quedan {{ $estadoLicencia['dias_restantes'] ?? 0 }} días ({{ $estadoLicencia['expira_en'] ?? '—' }}). Carga una clave renovada para evitar el modo solo lectura.</span>
            </p>
        </div>
    @endif

    {{-- 3 KPIs --}}
    <div class="grid w-full grid-cols-3 items-stretch gap-4 mobile:grid-cols-1">
        <x-ui.stat titulo="Estado"
                   :valor="$estadoLabel"
                   :detalle="$firmaValida ? 'Firma verificada sin internet' : 'Pendiente de archivo de licencia'"
                   :detalleTono="$estadoTono" />

        <x-ui.stat titulo="Vigencia hasta"
                   :valor="$estadoLicencia['expira_en'] ?? '—'"
                   :detalle="$vigenciaDetalle"
                   :detalleTono="$vigenciaTono" />

        <x-ui.stat titulo="Versión instalada"
                   :valor="'v'.($estadoLicencia['version_app'] ?? config('fitnesscat.version'))"
                   :detalle="! empty($estadoLicencia['numero_version']) ? 'Licencia v'.$estadoLicencia['numero_version'] : 'Sin versión de licencia'"
                   detalleTono="texto" />
    </div>

    <div class="grid w-full grid-cols-12 items-start gap-6 mobile:grid-cols-1">
        {{-- Izquierda: estado y verificación offline --}}
        <div class="col-span-6 mobile:col-span-1">
            <x-ui.card titulo="Licencia instalada" subtitulo="Verificación criptográfica sin conexión (Ed25519)">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.badge :tono="$estadoTono">{{ $estadoLabel }}</x-ui.badge>
                    @if ($firmaValida)
                        <x-ui.badge tono="verde">Firma verificada sin internet</x-ui.badge>
                    @else
                        <x-ui.badge tono="gris">Pendiente de archivo de licencia</x-ui.badge>
                    @endif
                    @if (! empty($estadoLicencia['modo_solo_lectura']))
                        <x-ui.badge tono="rojo">Modo solo lectura</x-ui.badge>
                    @endif
                </div>

                @if (! empty($estadoLicencia['error_firma']))
                    <div class="mt-4 rounded-2xl bg-error-bg px-4 py-3 text-caption font-caption text-error-text">
                        {{ $estadoLicencia['error_firma'] }}
                    </div>
                @endif

                <dl class="mt-4 grid grid-cols-2 gap-3 mobile:grid-cols-1">
                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Organización</dt>
                        <dd class="mt-0.5 text-body-bold font-body-bold text-default-font">
                            {{ $organizacion->nombre }}
                            <span class="block font-mono text-caption font-normal text-subtext-color">{{ $organizacion->identificador }}</span>
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Nivel de plan</dt>
                        <dd class="mt-0.5 text-body-bold font-body-bold text-default-font">
                            {{ $nivelMostrar ? ucfirst((string) $nivelMostrar) : '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">ID de instalación</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ $estadoLicencia['identificador_instalacion'] ?: '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Número de versión</dt>
                        <dd class="mt-0.5 font-mono text-caption tabular-nums text-default-font">
                            {{ $estadoLicencia['numero_version'] ? 'v'.$estadoLicencia['numero_version'] : '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Emitida el</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ ! empty($estadoLicencia['emitida_en']) ? \Illuminate\Support\Carbon::parse($estadoLicencia['emitida_en'])->format('d/m/Y H:i') : '—' }}
                        </dd>
                    </div>

                    <div class="rounded-2xl bg-surface-low px-4 py-3">
                        <dt class="text-caption font-caption text-subtext-color">Vigencia hasta</dt>
                        <dd class="mt-0.5 font-mono text-caption text-default-font">
                            {{ $estadoLicencia['expira_en'] ?? '—' }}
                        </dd>
                    </div>
                </dl>

                <div class="mt-5 border-t border-solid border-surface-high pt-4">
                    <p class="mb-2 text-label-medium font-label-medium uppercase text-subtext-color">Funciones habilitadas</p>
                    @if (! empty($funcionesActivas))
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($funcionesActivas as $fn)
                                <x-ui.badge tono="azul">{{ \App\Support\Etiquetas::funcion((string) $fn) }}</x-ui.badge>
                            @endforeach
                        </div>
                    @else
                        <p class="text-caption font-caption text-subtext-color">Sin funciones habilitadas actualmente.</p>
                    @endif
                </div>
            </x-ui.card>
        </div>

        {{-- Derecha: cargar o renovar clave --}}
        <div class="col-span-6 mobile:col-span-1">
            <x-ui.card titulo="Cargar o renovar clave de licencia" subtitulo="Pega el código firmado FC1... o sube tu archivo .lic">
                <form method="POST" action="{{ route('licencia.activar') }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <x-ui.textarea name="clave_licencia"
                                   label="Clave de licencia firmada"
                                   rows="4"
                                   placeholder="FC1...." />

                    <div class="w-full">
                        <label for="archivo_licencia" class="mb-1.5 block text-body-bold font-body-bold text-default-font">
                            O subir archivo de licencia (.lic / .txt)
                        </label>
                        <input id="archivo_licencia"
                               type="file"
                               name="archivo_licencia"
                               accept=".lic,.txt"
                               aria-invalid="{{ $errors->has('archivo_licencia') ? 'true' : 'false' }}"
                               class="block w-full rounded-control px-3.5 py-2 text-caption font-caption text-default-font outline-none">
                        <p class="mt-1 text-caption font-caption text-subtext-color">
                            La verificación de firma Ed25519 se realiza localmente sin requerir acceso a internet.
                        </p>
                        @error('archivo_licencia')
                            <p class="mt-1 text-caption font-caption text-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex justify-end pt-2">
                        <x-ui.button type="submit">Verificar y activar sin conexión</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>
@endsection
