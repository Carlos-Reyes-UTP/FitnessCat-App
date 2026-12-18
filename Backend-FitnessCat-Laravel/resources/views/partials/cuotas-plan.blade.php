<section class="my-3 space-y-2 rounded-2xl border border-surface-high p-4">
    <h3 class="text-body-bold font-body-bold">{{ $titulo }}</h3>
    <div class="grid gap-3 sm:grid-cols-3">
        @foreach (\App\Modules\Membresias\Services\CuotasService::RECURSOS as $clave => $nombre)
            @php
                $tope = $limites[$clave] ?? null;
                $cantidad = $uso[$clave];
            @endphp
            <div>
                <p class="text-caption text-subtext-color">{{ $nombre }}</p>
                <p class="font-body-bold tabular-nums">{{ $cantidad }} / {{ $tope ?? 'Sin tope' }}</p>
                @if ($tope !== null && $cantidad >= $tope)
                    <span class="text-caption text-alert-text">{{ $cantidad > $tope ? 'Exceso de '.($cantidad - $tope) : 'Sin cupo disponible' }}</span>
                @endif
            </div>
        @endforeach
    </div>
    <p class="text-caption text-subtext-color">Se cuenta al propietario. Si se alcanza un límite, se conservan los registros y se bloquean las altas y reactivaciones de ese recurso. Siguen vigentes las funciones del plan.</p>
</section>
