@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'hint' => null])
@php $id = $attributes->get('id', $name); @endphp
<div class="w-full">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-body-bold font-body-bold text-default-font">{{ $label }}</label>
    @endif
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        {{ $attributes->merge([
            'class' => 'block w-full rounded-2xl border border-solid bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3] transition focus:border-brand-primary '.
                ($errors->has($name) ? 'border-error-text' : 'border-surface-high'),
        ]) }}
    >
    @if ($hint && ! $errors->has($name))
        <p class="mt-1 text-caption font-caption text-subtext-color">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="mt-1 text-caption font-caption text-error-text">{{ $message }}</p>
    @enderror
</div>
