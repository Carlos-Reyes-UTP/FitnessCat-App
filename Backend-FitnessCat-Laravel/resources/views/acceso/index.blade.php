@extends('layouts.app')
@section('titulo', 'Control de acceso QR')

@section('encabezado')
    <header class="flex w-full items-center justify-between mobile:flex-col mobile:items-start mobile:gap-3">
        <div class="flex flex-col items-start gap-0.5">
            <span class="text-caption font-caption text-subtext-color">Operación · Recepción</span>
            <h1 class="text-headline-small font-headline-small text-default-font">Control de acceso QR</h1>
        </div>
    </header>
@endsection

@section('contenido')
    @include('partials.subnav-acceso')

    @php $ultimo = session('ultimo_acceso'); @endphp

    {{-- Resultado grande PERMITIDO / RECHAZADO --}}
    @if ($ultimo)
        @if ($ultimo['resultado'] === 'salida')
            <p role="status" class="rounded-card bg-success-bg p-4 text-success-text">Salida registrada · {{ $ultimo['socio'] }} · {{ $ultimo['sede'] }}</p>
        @elseif ($ultimo['resultado'] === 'permitido')
            <div class="card-enter flex w-full items-center justify-between gap-4 rounded-card bg-success-bg px-7 py-6 text-success-text mobile:flex-col mobile:items-start">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-pill bg-surface-lowest text-success-text">
                        <x-ui.icon name="check" class="text-[32px]" />
                    </span>
                    <div>
                        <p class="text-headline-medium font-headline-medium">PERMITIDO</p>
                        <p class="text-body-large font-body-large">
                            {{ $ultimo['socio'] }} (N° {{ $ultimo['numero_socio'] }})
                        </p>
                        <p class="text-caption font-caption">
                            {{ $ultimo['plan'] ?? 'Membresía vigente' }} · hasta {{ \Illuminate\Support\Carbon::parse($ultimo['fin'])->subDay()->format('d/m/Y') }} · {{ $ultimo['sede'] }}
                        </p>
                    </div>
                </div>
            </div>
        @elseif ($ultimo['resultado'] === 'rechazado')
            <div class="error-shake flex w-full items-center justify-between gap-4 rounded-card bg-error-bg px-7 py-6 text-error-text mobile:flex-col mobile:items-start">
                <div class="flex items-center gap-4">
                    <span class="grid size-14 shrink-0 place-items-center rounded-pill bg-surface-lowest text-error-text">
                        <x-ui.icon name="error" class="text-[32px]" />
                    </span>
                    <div>
                        <p class="text-headline-medium font-headline-medium">RECHAZADO</p>
                        <p class="text-body-large font-body-large">
                            {{ $ultimo['socio'] }} (N° {{ $ultimo['numero_socio'] }})
                        </p>
                        <p class="text-body-bold font-body-bold">
                            Motivo: {{ $ultimo['motivo'] }} · {{ $ultimo['sede'] }}
                        </p>
                    </div>
                </div>
            </div>
        @else
            <div class="error-shake flex w-full items-center gap-3 rounded-card bg-alert-bg px-6 py-5 text-alert-text">
                <x-ui.icon name="warning" class="text-[26px]" />
                <p class="text-body-bold font-body-bold">{{ $ultimo['mensaje'] }}</p>
            </div>
        @endif
    @endif

    <div class="grid w-full grid-cols-1 items-start gap-6 xl:grid-cols-12">
        {{-- Escáner / Ingreso manual --}}
        <div class="xl:col-span-5"
             x-data="{
                 camaraActiva: false,
                 errorCamara: null,
                 stream: null,
                 rafId: null,
                 detector: null,
                 init() {
                     this.$nextTick(() => this.$refs.inputBusqueda?.focus());
                 },
                 async toggleCamara() {
                     if (this.camaraActiva) {
                         this.detenerCamara();
                         return;
                     }
                     this.errorCamara = null;
                     if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                         this.errorCamara = 'Tu navegador no permite abrir la cámara en esta dirección (usa HTTPS o localhost).';
                         return;
                     }
                     if (!('BarcodeDetector' in window)) {
                         this.errorCamara = 'Tu navegador no soporta lectura QR por cámara. Usa Chrome/Edge o un lector USB.';
                         return;
                     }
                     try {
                         this.detector = new BarcodeDetector({ formats: ['qr_code'] });
                         this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                         this.camaraActiva = true;
                         this.$nextTick(() => {
                             const video = this.$refs.video;
                             if (video) {
                                 video.srcObject = this.stream;
                                 video.play();
                                 this.escanearFrame();
                             }
                         });
                     } catch (e) {
                         this.errorCamara = 'No se pudo acceder a la cámara. Revisa los permisos del navegador.';
                         this.detenerCamara();
                     }
                 },
                 async escanearFrame() {
                     if (!this.camaraActiva) return;
                     const video = this.$refs.video;
                     if (video && video.readyState >= 2 && this.detector) {
                         try {
                             const codes = await this.detector.detect(video);
                             if (codes.length > 0 && codes[0].rawValue) {
                                 const codigo = codes[0].rawValue.trim();
                                 this.detenerCamara();
                                 this.$refs.inputBusqueda.value = codigo;
                                 this.$refs.formAcceso.submit();
                                 return;
                             }
                         } catch (_) {}
                     }
                     this.rafId = requestAnimationFrame(() => this.escanearFrame());
                 },
                 detenerCamara() {
                     this.camaraActiva = false;
                     if (this.rafId) {
                         cancelAnimationFrame(this.rafId);
                         this.rafId = null;
                     }
                     if (this.stream) {
                         this.stream.getTracks().forEach(t => t.stop());
                         this.stream = null;
                     }
                 }
             }"
             x-on:beforeunload.window="detenerCamara()">
            <x-ui.card titulo="Registrar entrada o salida" subtitulo="Escanea el carnet QR o escribe el número/nombre del socio">
                <form x-ref="formAcceso" method="POST" action="{{ route('acceso.registrar') }}" class="space-y-4">
                    @csrf
                    <input type="hidden" name="clave_solicitud" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <fieldset class="space-y-1.5">
                        <legend class="sr-only">Tipo de registro</legend>
                        <div class="flex flex-wrap gap-2">
                            <label class="fc-choice-pill text-caption font-body-bold">
                                <input type="radio" name="tipo" value="entrada" checked>
                                <span>Entrada</span>
                            </label>
                            <label class="fc-choice-pill text-caption font-body-bold">
                                <input type="radio" name="tipo" value="salida">
                                <span>Salida</span>
                            </label>
                        </div>
                    </fieldset>
                    @if ($sedes->count() > 1)
                        <x-ui.select name="sede_id" label="Sede de ingreso" :value="$sedeActivaId" required>
                            @foreach ($sedes as $s)
                                <option value="{{ $s->id }}" @selected((int) $sedeActivaId === (int) $s->id)>{{ $s->nombre }} ({{ $s->codigo }})</option>
                            @endforeach
                        </x-ui.select>
                    @else
                        <input type="hidden" name="sede_id" value="{{ $sedeActivaId }}">
                    @endif

                    <div class="flex flex-col gap-1.5">
                        <label for="busqueda_acceso" class="text-body-bold font-body-bold text-default-font">Código QR, N° de socio o nombre</label>
                        <input id="busqueda_acceso"
                               x-ref="inputBusqueda"
                               name="busqueda"
                               type="text"
                               placeholder="Escanea o escribe aquí..."
                               required
                               autofocus
                               class="w-full rounded-pill border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none focus:border-brand-primary">
                    </div>

                    <div x-show="camaraActiva" x-cloak class="relative overflow-hidden rounded-2xl bg-black">
                        <video x-ref="video" autoplay playsinline muted class="aspect-video w-full object-cover"></video>
                        <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div class="size-36 rounded-2xl border-2 border-dashed border-white/80"></div>
                        </div>
                        <span class="absolute bottom-2 left-3 rounded-pill bg-black/60 px-2.5 py-0.5 text-[11px] text-white">
                            Apunta el carnet QR a la cámara...
                        </span>
                    </div>

                    <p x-show="errorCamara" x-cloak x-text="errorCamara" class="rounded-2xl bg-alert-bg px-3.5 py-2 text-caption font-caption text-alert-text"></p>

                    <div class="grid grid-cols-[repeat(auto-fit,minmax(min(100%,10rem),1fr))] gap-2">
                        <button type="button"
                                @click="toggleCamara()"
                                class="flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-pill bg-surface-container px-4 py-3 text-body-bold font-body-bold text-default-font cursor-pointer hover:bg-surface-high">
                            <x-ui.icon name="qr" class="text-[18px]" />
                            <span x-text="camaraActiva ? 'Cerrar cámara' : 'Usar cámara'"></span>
                        </button>

                        <x-ui.button type="submit" class="w-full whitespace-nowrap py-3">
                            <span>Registrar acceso</span>
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>

        {{-- Últimos accesos de hoy --}}
        <div class="space-y-4 xl:col-span-7">
            <x-ui.card :titulo="'Aforo de hoy · '.$aforo['total'].' presentes'" subtitulo="Entradas sin salida desde medianoche, hora de Lima">
                <div class="flex flex-wrap gap-2">
                    @foreach ($sedes as $s)
                        <x-ui.badge tono="gris">{{ $s->nombre }} · {{ $aforo['sedes'][$s->id] ?? 0 }}</x-ui.badge>
                    @endforeach
                </div>
            </x-ui.card>
            <x-ui.card titulo="Últimos ingresos de hoy" subtitulo="Actualizado tras cada validación">
                @forelse ($recientes as $a)
                    <div class="mb-2 flex items-center justify-between rounded-2xl bg-surface-low px-4 py-3 last:mb-0">
                        <div>
                            <p class="text-body-bold font-body-bold text-default-font">
                                {{ $a->socio?->nombre_completo }} (N° {{ $a->socio?->numero_socio }})
                            </p>
                            <p class="text-caption font-caption text-subtext-color">
                                {{ $a->sede?->nombre }} · {{ \Illuminate\Support\Carbon::parse($a->ocurrido_en)->timezone('America/Lima')->format('H:i') }}
                                @if ($a->motivo) · {{ $a->motivo }} @endif
                            </p>
                        </div>
                        @if ($a->resultado === 'permitido')
                            <x-ui.badge tono="verde">Permitido</x-ui.badge>
                            @if ($a->salida_en)
                                <span class="text-caption">Salida {{ $a->salida_en->copy()->timezone('America/Lima')->format('H:i') }}</span>
                            @endif
                        @else
                            <x-ui.badge tono="rojo">Rechazado</x-ui.badge>
                        @endif
                    </div>
                @empty
                    <x-ui.empty-state icono="qr" titulo="Sin ingresos hoy" descripcion="Aún no se han registrado asistencias el día de hoy." />
                @endforelse
            </x-ui.card>
        </div>
    </div>
@endsection
