@props(['name', 'label' => null, 'options' => [], 'value' => null, 'placeholder' => null])
@php $id = $attributes->get('id', $name); $seleccionado = (string) old($name, $value ?? ''); @endphp
<div class="w-full">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-body-bold font-body-bold text-default-font">{{ $label }}</label>
    @endif
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        {{ $attributes->merge([
            'class' => 'block w-full rounded-2xl border border-solid bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none transition focus:border-brand-primary '.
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
    @error($name)
        <p class="mt-1 text-caption font-caption text-error-text">{{ $message }}</p>
    @enderror
</div>
