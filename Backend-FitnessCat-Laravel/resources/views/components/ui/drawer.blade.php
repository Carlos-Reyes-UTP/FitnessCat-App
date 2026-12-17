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
    <div x-show="abierto" x-transition.opacity @click="abierto = false" class="fixed inset-0 bg-black/40"></div>

    <div x-show="abierto"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="translate-x-full"
         class="relative z-10 flex h-full w-full max-w-md flex-col bg-surface-lowest p-6 shadow-2xl">
        <div class="mb-4 flex items-center justify-between border-b border-solid border-surface-high pb-3">
            <h3 class="text-title-large font-title-large text-default-font">{{ $titulo }}</h3>
            <button type="button" @click="abierto = false"
                    class="flex h-9 w-9 items-center justify-center rounded-pill bg-surface-low text-body-bold font-body-bold text-default-font hover:bg-surface-container">
                ✕
            </button>
        </div>
        <div class="flex-1 overflow-y-auto">{{ $slot }}</div>
    </div>
</div>
