@props(['id', 'titulo' => null, 'subtitulo' => null, 'maxWidth' => 'max-w-[460px]', 'autoFocusClose' => true])
<dialog id="{{ $id }}" x-data="{ abierto: false }"
    x-init="$watch('abierto', value => value ? $el.showModal() : $el.close())"
    x-on:abrir-modal.window="if ($event.detail === $el.id) abierto = true"
    x-on:cerrar-modal.window="if (!$event.detail || $event.detail === $el.id) abierto = false"
    x-on:close="abierto = false"
    aria-labelledby="{{ $id }}-titulo"
    @if ($subtitulo) aria-describedby="{{ $id }}-desc" @endif
    closedby="any"
    {{ $attributes->class(['fc-modal rounded-modal border border-solid border-surface-high bg-surface-lowest text-default-font shadow-[0_24px_56px_-32px_rgba(0,0,0,0.45)]', $maxWidth]) }}>
    <div class="sticky top-0 z-10 flex items-start justify-between gap-4 border-b border-solid border-surface-high bg-surface-lowest px-5 py-4 sm:px-6">
        <div class="min-w-0">
            <h2 id="{{ $id }}-titulo" class="text-title-large font-title-large leading-tight">{{ $titulo ?? 'Formulario' }}</h2>
            @if ($subtitulo)
                <p id="{{ $id }}-desc" class="mt-1 text-body text-subtext-color">{{ $subtitulo }}</p>
            @endif
        </div>
        <button type="button" @click="abierto = false" @if($autoFocusClose) autofocus @endif aria-label="Cerrar"
            class="flex size-10 shrink-0 cursor-pointer items-center justify-center rounded-lg text-subtext-color transition hover:bg-surface-low hover:text-default-font active:scale-[0.96]">
            <x-ui.icon name="close" class="text-[20px]" />
        </button>
    </div>
    <div class="px-5 py-5 sm:px-6">
        {{ $slot }}
    </div>
</dialog>
