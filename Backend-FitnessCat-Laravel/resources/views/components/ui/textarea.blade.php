@props(['name', 'label' => null, 'value' => null, 'rows' => 3])
@php $id = $attributes->get('id', $name); @endphp
<div class="w-full">
    @if ($label)
        <label for="{{ $id }}" class="mb-1.5 block text-body-bold font-body-bold text-default-font">{{ $label }}</label>
    @endif
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        data-validate aria-invalid="{{ $errors->has($name) ? 'true' : 'false' }}"
        aria-describedby="{{ $id }}-error"
        rows="{{ $rows }}"
        {{ $attributes->merge([
            'class' => 'block w-full rounded-2xl border border-solid bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3] transition focus:border-brand-primary '.
                ($errors->has($name) ? 'border-error-text' : 'border-surface-high'),
        ]) }}
    >{{ old($name, $value) }}</textarea>
    <p id="{{ $id }}-error" data-field-error class="mt-1 text-caption text-error-text" aria-live="polite">{{ $errors->first($name) }}</p>
</div>
