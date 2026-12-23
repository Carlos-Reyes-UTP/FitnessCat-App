@props(['id', 'titulo' => null])
<div
    x-data="{ abierto: false }"
    x-on:abrir-drawer.window="if ($event.detail === '{{ $id }}') abierto = true"
    x-on:cerrar-drawer.window="if (!$event.detail || $event.detail === '{{ $id }}') abierto = false"
    x-on:keydown.escape.window="abierto = false"
    x-cloak
    x-show="abierto"
    class="fixed inset-0 z-50 flex justify-end"
    role="dialog"
    aria-modal="true"
>
    <div x-show="abierto" x-transition.opacity.duration.180ms @click="abierto = false" class="fixed inset-0 bg-black/40"></div>

    <div x-show="abierto"
         x-transition:enter="transition ease-[var(--fc-spring)] duration-[220ms] motion-reduce:transition-none"
         x-transition:enter-start="translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-[var(--fc-spring)] duration-[180ms] motion-reduce:transition-none"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="translate-x-full"
         class="relative z-10 flex h-full w-full max-w-md flex-col bg-surface-lowest p-6 shadow-2xl">
        <div class="mb-4 flex items-center justify-between pb-3">
            <h3 class="text-title-large font-title-large text-default-font">{{ $titulo }}</h3>
            <button type="button" @click="abierto = false"
                    class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-pill bg-surface-low text-body-bold font-body-bold text-default-font transition hover:bg-surface-container active:scale-[0.96] motion-reduce:transition-none">
                ✕
            </button>
        </div>
        <div class="flex-1 overflow-y-auto">{{ $slot }}</div>
    </div>
</div>
