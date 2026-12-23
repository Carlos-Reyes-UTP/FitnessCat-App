@props(['name', 'label', 'endpoint', 'selected' => null, 'params' => [], 'required' => false, 'warehouseField' => null])
@php $id = $attributes->get('id', $name); @endphp
<div x-data="comboboxRemoto(@js(compact('name', 'endpoint', 'selected', 'params', 'warehouseField')))"
    x-id="['lista', 'opcion', 'buscador']" @click.outside="close()"
    @focusout="if (!$el.contains($event.relatedTarget)) close()" {{ $attributes->except('id')->class(['w-full']) }}>
    <label for="{{ $id }}" class="mb-1.5 block text-body-bold text-default-font">{{ $label }} @if($required)<span aria-hidden="true">*</span>@endif</label>
    <input type="hidden" name="{{ $name }}" :value="value" value="{{ $selected['id'] ?? '' }}">
    <input id="{{ $id }}" x-ref="input" type="text" x-model="query" autocomplete="off" role="combobox"
        aria-autocomplete="list" :aria-expanded="open" :aria-controls="$id('lista')"
        :aria-activedescendant="open && active >= 0 ? $id('opcion') + '-' + active : null"
        aria-describedby="{{ $id }}-error" data-validate @required($required)
        @input="changed()" @click="if (!open) search()" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
        @keydown.enter="enter($event)" @keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); close(); }"
        class="block w-full rounded-control px-3.5 py-2.5 text-body text-default-font outline-none"
        placeholder="Escribe para buscar…">
    <div x-ref="panel" x-show="open" x-cloak popover="manual" class="fc-combobox-panel rounded-xl border border-solid border-surface-high bg-surface-lowest p-1.5 text-default-font shadow-[var(--fc-popover-shadow)]">
        <p role="status" class="p-2 text-caption text-subtext-color" x-show="loading || error || !items.length" x-text="loading ? 'Buscando…' : (error || 'Sin resultados')"></p>
        <button type="button" x-show="error" @click="search()" class="rounded-control-sm bg-surface-low px-3 py-1.5 text-caption font-body-bold hover:bg-surface-container">Reintentar</button>
        <ul :id="$id('lista')" role="listbox" aria-label="{{ $label }}" :aria-busy="loading">
            <template x-for="(item, index) in items" :key="item.id">
                <li role="option" :id="$id('opcion') + '-' + index" :aria-selected="String(value) === String(item.id)"
                    @mousedown.prevent @click="choose(item)" @pointermove="active = index"
                    :class="active === index ? 'bg-secondary-container text-on-secondary-container' : 'hover:bg-surface-low'" class="cursor-pointer rounded-control-sm px-3 py-2 transition">
                    <span class="block text-body-bold" x-text="item.label"></span>
                    <span class="block text-caption text-subtext-color" x-text="item.description"></span>
                    <span class="block text-caption text-subtext-color" x-show="item.detail" x-text="item.detail"></span>
                </li>
            </template>
        </ul>
        <button type="button" x-show="more" :disabled="loading" @click="loadMore()" class="mt-1 w-full rounded-control-sm bg-surface-low px-3 py-1.5 text-caption font-body-bold hover:bg-surface-container">Cargar más resultados</button>
    </div>
    <p id="{{ $id }}-error" data-field-error class="mt-1 text-caption text-error-text" aria-live="polite">{{ $errors->first($name) }}</p>
    <noscript><p class="text-caption">Activa JavaScript para buscar y seleccionar {{ mb_strtolower($label) }}.</p></noscript>
</div>
