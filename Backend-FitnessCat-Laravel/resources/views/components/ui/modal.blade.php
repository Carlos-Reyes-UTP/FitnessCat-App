@props(['id', 'titulo' => null, 'subtitulo' => null, 'maxWidth' => 'max-w-[460px]'])
<div
    x-data="{ abierto: false }"
    x-on:abrir-modal.window="if ($event.detail === '{{ $id }}') abierto = true"
    x-on:cerrar-modal.window="if (!$event.detail || $event.detail === '{{ $id }}') abierto = false"
    x-on:keydown.escape.window="abierto = false"
    x-cloak
    x-show="abierto"
    class="fixed inset-0 z-50 flex items-center justify-center bg-surface-container/70 px-4 py-8 backdrop-blur-xs"
    role="dialog"
    aria-modal="true"
>
    <div x-show="abierto" x-transition.opacity @click="abierto = false" class="fixed inset-0"></div>

    <div x-show="abierto"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95 translate-y-2"
         x-transition:enter-end="opacity-100 scale-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95"
         class="relative z-10 flex w-full {{ $maxWidth }} flex-col items-start gap-5 rounded-modal bg-surface-lowest px-7 py-7 shadow-xl">
        <div class="flex w-full items-center justify-between gap-3">
            <div class="flex flex-col items-start gap-0.5">
                @if ($titulo)
                    <h2 class="text-title-large font-title-large text-default-font">{{ $titulo }}</h2>
                @endif
                @if ($subtitulo)
                    <span class="text-caption font-caption text-subtext-color">{{ $subtitulo }}</span>
                @endif
            </div>
            <button type="button" @click="abierto = false" aria-label="Cerrar"
                    class="flex h-9 w-9 flex-none cursor-pointer items-center justify-center rounded-pill bg-surface-low text-body-bold font-body-bold text-default-font hover:bg-surface-container">
                ✕
            </button>
        </div>

        <div class="w-full">{{ $slot }}</div>
    </div>
</div>
