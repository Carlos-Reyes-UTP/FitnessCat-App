@props(['id', 'titulo' => null, 'subtitulo' => null, 'maxWidth' => 'max-w-[460px]', 'autoFocusClose' => true])
<dialog id="{{ $id }}" x-data="{ abierto: false }"
    x-init="$watch('abierto', value => value ? $el.showModal() : $el.close())"
    x-on:abrir-modal.window="if ($event.detail === $el.id) abierto = true"
    x-on:cerrar-modal.window="if (!$event.detail || $event.detail === $el.id) abierto = false"
    x-on:close="abierto = false"
    aria-labelledby="{{ $id }}-titulo" closedby="any"
    {{ $attributes->class(['fc-modal rounded-modal bg-surface-lowest text-default-font p-7 shadow-xl', $maxWidth]) }}>
    <div class="mb-5 flex items-start justify-between gap-3">
        <div>
            <h2 id="{{ $id }}-titulo" class="text-title-large font-title-large">{{ $titulo ?? 'Formulario' }}</h2>
            @if ($subtitulo)
                <p class="text-caption text-subtext-color">{{ $subtitulo }}</p>
            @endif
        </div>
        <button type="button" @click="abierto = false" @if($autoFocusClose) autofocus @endif aria-label="Cerrar"
            class="h-11 w-11 shrink-0 cursor-pointer rounded-pill bg-surface-low text-default-font transition hover:bg-surface-container active:scale-[0.96]">✕</button>
    </div>
    {{ $slot }}
</dialog>
