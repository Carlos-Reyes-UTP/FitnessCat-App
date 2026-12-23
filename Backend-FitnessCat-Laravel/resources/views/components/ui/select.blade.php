@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => 'Selecciona…', 'size' => 'md'])
@php $id = \App\Support\IdCampo::para($name, $attributes->get('id')); $seleccionado = (string) old($name, $value ?? ''); @endphp
<div class="w-full">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-body-bold font-body-bold text-default-font">{{ $label }}</label>
    @endif
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        data-validate aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        aria-describedby="{{ $id }}-error"
        {{ $attributes->except('id')->merge([
            'class' => ($size === 'sm' ? 'fc-select fc-select-sm rounded-control-sm ' : 'fc-select rounded-control ').'w-full px-3.5 py-2.5 text-body font-body text-default-font outline-none',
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
