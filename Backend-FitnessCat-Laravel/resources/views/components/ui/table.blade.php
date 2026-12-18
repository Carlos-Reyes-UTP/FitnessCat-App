@props(['headers' => [], 'label' => 'Tabla de resultados', 'densityKey' => null])
<div x-data="tablaDensidad(@js($densityKey ?? request()->route()?->getName() ?? 'tabla'))"
    :data-density="densidad" data-density="comodo"
    {{ $attributes->class(['fc-table card-enter w-full overflow-hidden rounded-card bg-surface-lowest']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-surface-high px-4 py-3">
        <span class="text-caption text-subtext-color">{{ $label }}</span>
        <div role="group" aria-label="Densidad de la tabla" class="flex gap-1">
            <button type="button" @click="cambiar('compacto')" :aria-pressed="densidad === 'compacto'" class="rounded-pill bg-surface-low px-3 py-2 text-caption">Compacto</button>
            <button type="button" @click="cambiar('comodo')" :aria-pressed="densidad === 'comodo'" class="rounded-pill bg-surface-low px-3 py-2 text-caption">Cómodo</button>
        </div>
    </div>
    @isset($filtros)
        <div class="border-b border-surface-high px-6 py-4">{{ $filtros }}</div>
    @endisset
    <div class="fc-table-scroll" tabindex="0" role="region" aria-label="{{ $label }}">
        <table class="w-full text-left text-body font-body">
            @if (! empty($headers))
                <thead class="bg-surface-low text-label-medium uppercase text-subtext-color">
                    <tr>
                        @foreach ($headers as $h)
                            <th scope="col" class="px-6 py-3.5">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody class="divide-y divide-surface-high">{{ $slot }}</tbody>
        </table>
    </div>
    @isset($pie)
        <div class="border-t border-surface-high px-6 py-4">{{ $pie }}</div>
    @endisset
</div>
