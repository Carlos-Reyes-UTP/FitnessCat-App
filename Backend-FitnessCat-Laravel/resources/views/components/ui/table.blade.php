@props(['headers' => [], 'label' => 'Tabla de resultados', 'densityKey' => null, 'responsive' => false])
<div {{ $attributes->class(['fc-table card-enter w-full overflow-hidden rounded-card bg-surface-lowest dark:border dark:border-solid dark:border-surface-high']) }}>
    @isset($filtros)
        <div class="border-b border-surface-high px-5 py-3.5">{{ $filtros }}</div>
    @endisset
    <div class="{{ $responsive ? 'fc-table-responsive' : 'fc-table-scroll' }} cursor-default" tabindex="0" role="region" aria-label="{{ $label }}">
        <table class="w-full text-left text-body font-body">
            @if (! empty($headers))
                <thead class="bg-surface-low text-label-medium uppercase text-subtext-color">
                    <tr>
                        @foreach ($headers as $h)
                            <th scope="col" class="px-5 py-3">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody class="divide-y divide-surface-high">{{ $slot }}</tbody>
        </table>
    </div>
    @isset($pie)
        <div class="border-t border-surface-high px-5 py-3.5">{{ $pie }}</div>
    @endisset
</div>
