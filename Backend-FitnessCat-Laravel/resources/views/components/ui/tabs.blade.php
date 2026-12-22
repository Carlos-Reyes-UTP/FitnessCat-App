@props(['tabs' => [], 'activo' => null, 'etiqueta' => 'Secciones'])
@php $inicial = $activo ?? array_key_first($tabs); @endphp
<div x-data="{
        tab: @js($inicial),
        claves: @js(array_keys($tabs)),
        seleccionar(i) {
            const idx = (i + this.claves.length) % this.claves.length;
            this.tab = this.claves[idx];
            this.$nextTick(() => this.$refs.listaTabs.querySelector('[aria-selected=true]')?.focus());
        },
        mover(paso) {
            this.seleccionar(this.claves.indexOf(this.tab) + paso);
        }
    }" x-id="['tab', 'panel']" {{ $attributes }}>
    <div x-ref="listaTabs" role="tablist" aria-label="{{ $etiqueta }}" class="fc-tablist mb-4">
        @foreach ($tabs as $key => $label)
            <button type="button"
                    role="tab"
                    :id="$id('tab', '{{ $key }}')"
                    :aria-controls="$id('panel', '{{ $key }}')"
                    :aria-selected="tab === '{{ $key }}' ? 'true' : 'false'"
                    :tabindex="tab === '{{ $key }}' ? 0 : -1"
                    @click="tab = '{{ $key }}'"
                    @focus="$el.scrollIntoView({ block: 'nearest', inline: 'nearest' })"
                    @keydown.arrow-right.prevent="mover(1)"
                    @keydown.arrow-left.prevent="mover(-1)"
                    @keydown.home.prevent="seleccionar(0)"
                    @keydown.end.prevent="seleccionar(claves.length - 1)"
                    class="fc-tab whitespace-nowrap text-caption font-body-bold">
                {{ $label }}
            </button>
        @endforeach
    </div>
    <div>{{ $slot }}</div>
</div>
