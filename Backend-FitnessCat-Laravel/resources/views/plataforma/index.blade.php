<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FitnessCat · Administración comercial</title>
    @vite(['resources/css/app.css','resources/js/app.js'])
</head>
<body class="bg-background text-default-font font-body">
<main class="mx-auto max-w-6xl space-y-6 px-5 py-8">
    <header class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-caption text-subtext-color">FitnessCat · Plataforma</p>
            <h1 class="text-title-large font-title-large">Administración comercial</h1>
        </div>
        <a class="underline" href="{{ url('/dashboard') }}">Volver al panel</a>
    </header>
    @if ($errors->any() || session('error') || session('exito'))
        <p role="status" class="rounded-card bg-surface-lowest p-4">{{ $errors->first() ?: (session('error') ?: session('exito')) }}</p>
    @endif
    <div class="grid gap-4 md:grid-cols-3">
        <x-ui.stat titulo="Organizaciones" :valor="$total" />
        <x-ui.stat titulo="Suspendidas en nube" :valor="$suspendidas" />
        <x-ui.stat titulo="Cuotas de periodos vigentes" :valor="$cuotas->map(fn($c) => $c->moneda.' '.number_format($c->total/100,2))->join(' · ') ?: '—'" />
    </div>
    @php
        $campo = 'rounded-lg border bg-surface-lowest p-2 text-body';
        $fila = 'flex flex-wrap items-end gap-3 py-3';
    @endphp
    <details class="rounded-card bg-surface-lowest p-5">
        <summary class="cursor-pointer font-body-bold">Tarifas por plan · Publicar nueva revisión</summary>
        <p class="my-3 text-caption text-subtext-color">Deja un límite vacío para mantenerlo sin tope. Publicar crea una revisión nueva y conserva los contratos vigentes y las reservas anteriores.</p>
        @foreach ($ofertas as $o)
            <form method="POST" class="{{ $fila }}" action="{{ route('plataforma.revision',$o) }}">
                @csrf
                <span class="grow">{{ $o->nombre }} · v{{ $o->revision }} · {{ $o->moneda }}</span>
                <label>Alta en céntimos <input class="{{ $campo }} w-28" required type="number" min="0" name="alta_centimos" value="{{ $o->alta_centimos }}"></label>
                <label>Mes en céntimos <input class="{{ $campo }} w-28" required type="number" min="1" name="mensualidad_centimos" value="{{ $o->mensualidad_centimos }}"></label>
                @foreach (\App\Modules\Membresias\Services\CuotasService::RECURSOS as $clave => $nombre)
                    <label>{{ $nombre }} <input type="number" name="limite_{{ $clave }}" class="{{ $campo }} w-28" min="1" max="2147483647" value="{{ $o->limites()[$clave] }}" placeholder="Sin tope"></label>
                @endforeach
                <x-ui.button type="submit" variant="outlined">Publicar</x-ui.button>
            </form>
        @endforeach
    </details>
    <form class="flex gap-3">
        <input class="{{ $campo }} grow" name="q" value="{{ $busqueda }}" aria-label="Buscar gimnasio" placeholder="Nombre o identificador del gimnasio">
        <x-ui.button type="submit">Buscar</x-ui.button>
    </form>
    @forelse ($organizaciones as $org)
        <article class="space-y-4 rounded-card bg-surface-lowest p-5">
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div><h2 class="text-title-medium font-title-medium">{{ $org->nombre }}</h2>
                    <p class="text-caption text-subtext-color">{{ $org->identificador }} · {{ $org->suspendida_en ? 'Suspendida en nube' : 'Sin suspensión manual' }}</p>
                </div>
                <form method="POST" action="{{ route('plataforma.estado',$org) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="suspender" value="{{ $org->suspendida_en ? 0 : 1 }}">
                    <x-ui.button type="submit" variant="outlined">{{ $org->suspendida_en ? 'Reactivar nube' : 'Suspender nube' }}</x-ui.button>
                </form>
            </header>
            @php $uso = app(\App\Modules\Membresias\Services\CuotasService::class)->uso($org->id); @endphp
            @foreach ($org->contratosServicio as $contrato)
                @php
                    $actual = $contrato->periodos->filter(fn($p) => $p->fecha_inicio->toDateString() <= $hoy)->sortByDesc('fin_exclusivo')->first();
                    $licencia = $contrato->licenciaLocal;
                    $pendiente = $contrato->ofertaRenovacion;
                    $ultima = $contrato->periodos->sortByDesc('fin_exclusivo')->first()?->oferta ?? $contrato->ofertaInicial;
                    $opciones = $ofertas->where('modalidad', $contrato->modalidad);
                    $siguiente = $contrato->siguienteInicio();
                    $fin = $actual?->fin_exclusivo ?? $contrato->fin_prueba_exclusivo;
                @endphp
                <details class="rounded-lg bg-surface-low p-4">
                    <summary class="cursor-pointer font-body-bold">
                        #{{ $contrato->id }} · {{ ($actual?->oferta ?? $contrato->ofertaInicial)->nombre }}
                        @if ($contrato->modalidad === 'nube' && $contrato->revisado_saas_en)
                            · Última revisión {{ $contrato->revisado_saas_en->copy()->timezone('America/Lima')->format('d/m/Y H:i') }}
                            · {{ ucfirst(str_replace('_', ' ', $contrato->estado_saas)) }}
                            @if ($contrato->vigencia_saas_hasta)
                                · Fin de cobertura {{ $contrato->vigencia_saas_hasta->format('d/m/Y') }}
                            @endif
                            @if ($contrato->aviso_saas && ! $org->suspendida_en && $contrato->vigencia_saas_hasta->toDateString() >= $hoy)
                                <x-ui.badge tono="ambar">Vencimiento próximo</x-ui.badge>
                            @endif
                        @else
                            · {{ $actual ? 'Pagado' : 'Prueba' }} hasta {{ $fin->copy()->subDay()->format('d/m/Y') }}
                        @endif
                        {{ $contrato->fecha_cancelacion ? ' · Renovación cancelada' : '' }}
                    </summary>
                    @include('partials.cuotas-plan', ['titulo' => 'Uso de la organización frente a la oferta del contrato', 'limites' => ($actual?->oferta ?? $contrato->ofertaInicial)->limites()])
                    @foreach ($contrato->periodos->filter(fn ($p) => $p->fecha_inicio->toDateString() > $hoy) as $futuro)
                        @include('partials.cuotas-plan', ['titulo' => 'Periodo pagado · '.$futuro->oferta->nombre.' desde '.$futuro->fecha_inicio->format('d/m/Y'), 'limites' => $futuro->oferta->limites()])
                    @endforeach
                    @unless ($contrato->fecha_cancelacion)
                        <h3 class="font-body-bold">Cambio al renovar</h3>
                        <p class="text-caption">Desde {{ $siguiente }} al registrar el periodo pagado. Sin prorrateo. En Local se debe emitir e instalar una nueva licencia.</p>
                        <form class="{{ $fila }}" method="POST" action="{{ route('plataforma.cambio', [$org, $contrato]) }}">
                            @csrf
                            @if ($pendiente)
                                @method('DELETE')
                                <input type="hidden" name="oferta_id" value="{{ $pendiente->id }}">
                                @include('partials.cuotas-plan', ['titulo' => 'Reserva · '.$pendiente->nombre.' v'.$pendiente->revision, 'limites' => $pendiente->limites()])
                                <x-ui.button type="submit" variant="outlined">Retirar cambio</x-ui.button>
                            @else
                                <select class="{{ $campo }} max-w-full" name="oferta_id" aria-label="Plan de renovación" required>
                                    <option value="">Selecciona la próxima oferta</option>
                                    @foreach ($opciones as $o)
                                        @unless ($o->is($ultima))
                                            <option value="{{ $o->id }}">{{ $o->nombre }} v{{ $o->revision }} · {{ $o->moneda }} {{ number_format($o->mensualidad_centimos/100, 2) }} · Sedes {{ $o->limite_sedes ?? '∞' }} · Personal {{ $o->limite_personal ?? '∞' }} · Puntos {{ $o->limite_puntos_venta ?? '∞' }}</option>
                                        @endunless
                                    @endforeach
                                </select>
                                <x-ui.button type="submit" variant="outlined">Programar cambio</x-ui.button>
                            @endif
                        </form>
                    @endunless
                    @if ($contrato->fecha_cancelacion)
                        <form method="POST" class="{{ $fila }}" action="{{ route('plataforma.renovar',[$org,$contrato]) }}">
                            @csrf @method('PATCH')
                            <x-ui.button type="submit" variant="outlined">Habilitar renovación</x-ui.button>
                        </form>
                    @endif
                    @foreach ($contrato->periodos as $p)
                        <p class="mt-2 text-caption">{{ $p->comprobante }} · {{ $p->oferta->nombre }} · {{ $p->fecha_inicio->format('d/m/Y') }} al {{ $p->fin_exclusivo->copy()->subDay()->format('d/m/Y') }} · {{ $p->moneda }} {{ number_format($p->cuota_centimos/100,2) }}</p>
                    @endforeach
                    <form class="{{ $fila }}" method="POST" action="{{ route('plataforma.periodo',[$org,$contrato]) }}">
                        @csrf
                        <select class="{{ $campo }}" name="oferta_id" aria-label="Plan del periodo">
                            @foreach ($pendiente ? [$pendiente] : $opciones as $o)
                                <option value="{{ $o->id }}" @selected($pendiente || $o->nivel === $ultima->nivel)>{{ $o->nombre }} · {{ $o->moneda }} {{ number_format($o->mensualidad_centimos/100,2) }}</option>
                            @endforeach
                        </select>
                        <label>Inicio <input class="{{ $campo }}" type="date" name="fecha_inicio" @if ($pendiente) min="{{ $siguiente }}" value="{{ $siguiente }}" @endif required></label>
                        <label>Fin exclusivo <input class="{{ $campo }}" type="date" name="fin_exclusivo" required></label>
                        <input class="{{ $campo }}" name="comprobante" placeholder="Comprobante" required>
                        <x-ui.button type="submit">Registrar periodo pagado</x-ui.button>
                    </form>
                    @if ($contrato->modalidad === 'local')
                        <form class="{{ $fila }}" method="POST" action="{{ route('plataforma.emitir',[$org,$contrato]) }}">
                            @csrf
                            <label>Instalación <input class="{{ $campo }}" name="instalacion" required value="{{ $licencia?->identificador_instalacion }}"></label>
                            <label>Versión <input class="{{ $campo }} w-20" type="number" min="1" name="version" value="{{ ($licencia?->numero_version ?? 0)+1 }}" required></label>
                            <x-ui.button type="submit">Emitir y descargar .lic</x-ui.button>
                        </form>
                        @if ($licencia && !$licencia->revocada_en)
                            <form class="{{ $fila }}" method="POST" action="{{ route('plataforma.revocar',[$org,$contrato]) }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" variant="outlined">Revocar descarga</x-ui.button>
                                <span>Las copias offline siguen vigentes hasta su vencimiento.</span>
                            </form>
                        @endif
                    @endif
                </details>
            @endforeach
            <details>
                <summary class="cursor-pointer">Crear contrato</summary>
                <form class="{{ $fila }}" method="POST" action="{{ route('plataforma.contrato',$org) }}">
                    @csrf
                    <select class="{{ $campo }}" name="oferta_inicial_id" aria-label="Plan inicial">
                        @foreach ($ofertas as $o)
                            <option value="{{ $o->id }}">{{ $o->nombre }}</option>
                        @endforeach
                    </select>
                    <select class="{{ $campo }}" name="sede_id" aria-label="Sede para contrato local">
                        <option value="">Sin sede · Nube</option>
                        @foreach ($org->sedes as $sede)
                            <option value="{{ $sede->id }}">{{ $sede->nombre }}</option>
                        @endforeach
                    </select>
                    <x-ui.button type="submit">Crear contrato</x-ui.button>
                </form>
            </details>
        </article>
    @empty
        <p>No hay gimnasios que coincidan con la búsqueda.</p>
    @endforelse
    {{ $organizaciones->links() }}
</main>
</body>
</html>
