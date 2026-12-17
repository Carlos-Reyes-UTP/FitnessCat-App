@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => 'Selecciona…', 'size' => 'md'])
@php $id = $attributes->get('id', $name); $seleccionado = (string) old($name, $value ?? ''); @endphp
<div class="w-full">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-body-bold font-body-bold text-default-font">{{ $label }}</label>
    @endif
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        data-validate aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        aria-describedby="{{ $id }}-error"
        {{ $attributes->merge([
            'class' => ($size === 'sm' ? 'fc-select fc-select-sm rounded-pill ' : 'fc-select rounded-2xl ').'block w-full border border-solid bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none transition focus:border-brand-primary '.
                ($errors->has($name) ? 'border-error-text' : 'border-surface-high'),
        ]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optVal => $optLabel)
            <option value="{{ $optVal }}" @selected($seleccionado === (string) $optVal)>{{ $optLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>
    <p id="{{ $id }}-error" data-field-error class="mt-1 text-caption text-error-text" aria-live="polite">{{ $errors->first($name) }}</p>
</div>
