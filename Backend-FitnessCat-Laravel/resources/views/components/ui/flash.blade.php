@if (session('exito'))
    <script>
        document.addEventListener('DOMContentLoaded', () => window.notificar?.exito(@js(session('exito'))));
    </script>
@endif

@if (session('error'))
    <script>
        document.addEventListener('DOMContentLoaded', () => window.notificar?.error(@js(session('error'))));
    </script>
@endif

@if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', () => window.notificar?.error(@js($errors->first())));
    </script>
    <div class="error-shake mb-2 w-full rounded-card bg-error-bg px-5 py-3.5 text-body font-body text-error-text">
        <p class="text-body-bold font-body-bold">Revisa los campos marcados:</p>
        <ul class="mt-1 list-disc pl-5 text-caption font-caption">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
