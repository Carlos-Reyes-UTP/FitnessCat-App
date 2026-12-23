@props(['name', 'label', 'checked' => false, 'hint' => null])
@php
    $id = $attributes->get('id', $name);
    $estaMarcado = (bool) old($name, $checked);
@endphp
<label for="{{ $id }}" class="flex cursor-pointer items-center justify-between gap-3 rounded-control bg-surface-lowest px-3.5 py-3 transition-colors hover:bg-surface-container">
    <div>
        <span class="block text-body-bold font-body-bold text-default-font">{{ $label }}</span>
        @if ($hint)
            <span class="block text-caption font-caption text-subtext-color">{{ $hint }}</span>
        @endif
    </div>
    <input type="checkbox" switch id="{{ $id }}" name="{{ $name }}" value="1" @checked($estaMarcado)
           {{ $attributes->merge(['class' => 'fc-switch']) }}>
</label>
