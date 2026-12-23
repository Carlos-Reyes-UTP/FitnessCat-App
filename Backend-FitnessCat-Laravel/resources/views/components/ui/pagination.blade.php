@props(['paginator'])
@if ($paginator->hasPages())
    <div class="flex flex-wrap items-center justify-between gap-3 text-caption font-caption text-subtext-color">
        <p>
            Mostrando <span class="text-default-font tabular-nums">{{ $paginator->firstItem() }} a {{ $paginator->lastItem() }}</span>
            de <span class="text-default-font tabular-nums">{{ $paginator->total() }}</span>
        </p>
        <div class="flex items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="rounded-pill bg-surface-low px-4 py-1.5 opacity-40">Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" class="rounded-pill bg-surface-low px-4 py-1.5 text-default-font transition hover:bg-surface-container active:scale-[0.98]">Anterior</a>
            @endif
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" class="rounded-pill bg-brand-primary px-4 py-1.5 text-on-brand-primary transition hover:opacity-90 active:scale-[0.98]">Siguiente</a>
            @else
                <span class="rounded-pill bg-surface-low px-4 py-1.5 opacity-40">Siguiente</span>
            @endif
        </div>
    </div>
@endif
