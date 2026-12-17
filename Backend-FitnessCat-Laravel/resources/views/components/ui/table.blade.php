@props(['headers' => []])
<div {{ $attributes->merge(['class' => 'card-enter w-full overflow-hidden rounded-card bg-surface-lowest']) }}>
    @isset($filtros)
        <div class="border-b border-solid border-surface-high px-6 py-4">
            {{ $filtros }}
        </div>
    @endisset

    <div class="overflow-x-auto">
        <table class="w-full border-collapse text-left text-body font-body">
            @if (! empty($headers))
                <thead>
                    <tr class="border-b border-solid border-surface-high bg-surface-low text-label-medium font-label-medium uppercase text-subtext-color">
                        @foreach ($headers as $h)
                            <th class="px-6 py-3.5">{{ $h }}</th>
                        @endforeach
                    </tr>
                </thead>
            @endif
            <tbody class="divide-y divide-surface-high">
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @isset($pie)
        <div class="border-t border-solid border-surface-high px-6 py-4">
            {{ $pie }}
        </div>
    @endisset
</div>
