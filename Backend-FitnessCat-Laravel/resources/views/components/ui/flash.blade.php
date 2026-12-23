@foreach (['exito', 'error', 'aviso', 'info'] as $tipo)
    @if (session($tipo))
        <p data-flash="{{ $tipo }}" class="mb-3 rounded-2xl bg-surface-low p-4 text-default-font">{{ session($tipo) }}</p>
    @endif
@endforeach

@if (isset($errors) && $errors->any())

    <div class="error-shake mb-2 w-full rounded-card bg-error-bg px-5 py-3.5 text-body font-body text-error-text">
        <p class="text-body-bold font-body-bold">Revisa los campos marcados:</p>
        <ul class="mt-1 list-disc pl-5 text-caption font-caption">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
