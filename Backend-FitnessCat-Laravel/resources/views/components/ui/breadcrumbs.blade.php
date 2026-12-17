@props(['items' => []])
@php
    $volverUrl = collect($items)->reverse()->first(fn ($item) => ! empty($item['url']))['url'] ?? null;
@endphp
<div class="mb-2 flex flex-wrap items-center gap-2.5">
    @if ($volverUrl)
        <a href="{{ $volverUrl }}"
           class="inline-flex items-center gap-1 rounded-pill bg-surface-container px-3 py-1 text-caption font-body-bold text-default-font transition hover:bg-surface-high">
            <span aria-hidden="true">←</span>
            <span>Volver</span>
        </a>
    @endif
    <nav aria-label="Breadcrumb" class="flex flex-wrap items-center gap-1.5 text-caption font-caption text-subtext-color">
        @foreach ($items as $item)
            @if (! $loop->first)
                <span>/</span>
            @endif
            @if (! empty($item['url']) && ! $loop->last)
                <a href="{{ $item['url'] }}" class="hover:text-default-font">{{ $item['label'] }}</a>
            @else
                <span class="{{ $loop->last ? 'text-default-font font-medium' : '' }}">{{ $item['label'] }}</span>
            @endif
        @endforeach
    </nav>
</div>
