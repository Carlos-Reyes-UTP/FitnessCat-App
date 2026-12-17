@props(['tabs' => [], 'activo' => null])
@php $inicial = $activo ?? array_key_first($tabs); @endphp
<div x-data="{ tab: '{{ $inicial }}' }" {{ $attributes }}>
    <div class="mb-4 inline-flex flex-wrap gap-1 rounded-pill bg-surface-low p-1">
        @foreach ($tabs as $key => $label)
            <button type="button"
                    @click="tab = '{{ $key }}'"
                    :class="tab === '{{ $key }}' ? 'bg-brand-primary text-on-brand-primary' : 'text-subtext-color hover:text-default-font'"
                    class="rounded-pill px-4 py-1.5 text-caption font-caption transition">
                {{ $label }}
            </button>
        @endforeach
    </div>
    <div>{{ $slot }}</div>
</div>
