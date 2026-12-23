@props(['name', 'label' => null, 'value' => null, 'rows' => 3])
@php $id = \App\Support\IdCampo::para($name, $attributes->get('id')); @endphp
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
        {{ $attributes->except('id')->merge([
            'class' => 'block w-full rounded-control px-3.5 py-2.5 text-body font-body text-default-font outline-none',
        ]) }}
    >{{ old($name, $value) }}</textarea>
    <p id="{{ $id }}-error" data-field-error class="mt-1 text-caption text-error-text" aria-live="polite">{{ $errors->first($name) }}</p>
</div>
