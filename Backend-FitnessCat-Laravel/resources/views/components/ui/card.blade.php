@props(['titulo' => null, 'subtitulo' => null, 'tonal' => false])
<div {{ $attributes->merge(['class' => 'card-enter flex flex-col items-start gap-4 rounded-card px-6 py-6 dark:border dark:border-solid dark:border-surface-high '.($tonal ? 'bg-surface-low' : 'bg-surface-lowest')]) }}>
    @if ($titulo || isset($acciones))
        <div class="flex w-full flex-wrap items-center justify-between gap-3">
            <div>
                @if ($titulo)
                    <h2 class="text-title-medium font-title-medium text-default-font">{{ $titulo }}</h2>
                @endif
                @if ($subtitulo)
                    <p class="mt-0.5 text-caption font-caption text-subtext-color">{{ $subtitulo }}</p>
                @endif
            </div>
            @isset($acciones)
                <div class="flex items-center gap-2">{{ $acciones }}</div>
            @endisset
        </div>
    @endif
    <div class="w-full">{{ $slot }}</div>
</div>
