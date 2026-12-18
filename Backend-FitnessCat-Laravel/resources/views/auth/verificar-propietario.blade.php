@extends('layouts.guest')
@section('titulo', 'Activar gimnasio')
@section('contenido')
    <h1 class="text-title-large font-title-large">Verifica tu correo</h1>
    <p id="estado" role="status" class="mt-3 text-body text-subtext-color">Confirma la contraseña que elegiste al registrarte. Hoy contará como el primer día de los 14 días de prueba, según la hora de Lima.</p>
    <noscript>Activa JavaScript y vuelve a abrir el enlace del correo.</noscript>
    <form id="activacion" method="POST" action="{{ route('registro.confirmar') }}" hidden class="mt-5 space-y-4">
        @csrf
        <x-ui.input name="contrasena" label="Contraseña del registro" type="password" autocomplete="current-password" maxlength="128" required />
        <p id="error-activacion" role="alert" class="text-caption text-error-text"></p>
        <x-ui.button type="submit" class="w-full">Verificar y activar mi gimnasio</x-ui.button>
    </form>
    <x-ui.button :href="route('registro.pendiente')" variant="ghost" class="mt-3 w-full">Solicitar otro enlace</x-ui.button>
    <a class="mt-4 block text-center text-caption text-brand-primary" href="{{ route('login') }}">Iniciar sesión</a>
    <script>
        (() => {
            let token = location.hash.slice(1);
            history.replaceState(null, '', location.pathname);
            const form = document.getElementById('activacion');
            const boton = form.querySelector('button[type="submit"]');
            const error = document.getElementById('error-activacion');
            const estado = document.getElementById('estado');
            if (!/^[a-f0-9]{64}$/.test(token)) {
                estado.textContent = 'Abre el enlace completo del correo o solicita uno nuevo.';
                return;
            }
            form.hidden = false;
            form.addEventListener('submit', async evento => {
                evento.preventDefault();
                if (!token || boton.disabled) return;
                boton.disabled = true;
                error.textContent = '';
                try {
                    const respuesta = await fetch(form.action, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                        body: JSON.stringify({token, ...Object.fromEntries(new FormData(form))})
                    });
                    const datos = await respuesta.json();
                    if (respuesta.ok && datos.estado === 'verificado') {
                        token = '';
                        form.reset();
                        location.replace('/dashboard');
                    } else if (datos.errors?.token) {
                        token = '';
                        form.reset();
                        form.hidden = true;
                        estado.textContent = datos.errors.token[0];
                    } else if (respuesta.status === 422) {
                        error.textContent = Object.values(datos.errors).flat().join(' ');
                    } else if (respuesta.status === 429) {
                        error.textContent = 'Demasiados intentos. Espera un minuto.';
                    } else throw new Error();
                } catch {
                    error.textContent = 'No se pudo confirmar el registro. Reabre el enlace del correo o intenta iniciar sesión.';
                } finally {
                    boton.disabled = false;
                }
            });
        })();
    </script>
@endsection
