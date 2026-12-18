@extends('layouts.guest')
@section('titulo', 'Restablecer contraseña')
@section('contenido')
    <h1 class="text-title-large font-title-large">Elige una contraseña nueva</h1>
    <p id="estado" role="status" class="mt-2 text-body text-subtext-color">Se cerrarán todas las sesiones de tu cuenta en todos los gimnasios.</p>
    <noscript>Activa JavaScript y abre el enlace de tu correo.</noscript>
    <form id="restablecer" method="POST" hidden class="mt-5 space-y-4">
        <x-ui.input name="contrasena_nueva" label="Nueva contraseña" type="password" autocomplete="new-password"
                    hint="Mínimo 8 caracteres, con mayúsculas, minúsculas, números y símbolos." required minlength="8" maxlength="128" />
        <x-ui.input name="contrasena_nueva_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" required minlength="8" maxlength="128" />
        <p id="error-clave" role="alert" class="text-caption text-error-text"></p>
        <x-ui.button type="submit" class="w-full">Guardar contraseña</x-ui.button>
    </form>
    <div id="otro-enlace" hidden>
        <x-ui.button :href="route('password.request')" class="mt-4 w-full">Solicitar otro enlace</x-ui.button>
    </div>
    <x-ui.button :href="route('login')" variant="ghost" class="mt-3 w-full">Iniciar sesión</x-ui.button>
    <script>
        (() => {
            let token = location.hash.slice(1);
            history.replaceState(null, '', location.pathname);
            const form = document.getElementById('restablecer');
            const error = document.getElementById('error-clave');
            const boton = form.querySelector('button[type="submit"]');
            const terminar = (mensaje, reintentar) => {
                token = '';
                form.reset();
                form.hidden = true;
                document.getElementById('estado').textContent = mensaje;
                document.getElementById('otro-enlace').hidden = !reintentar;
            };
            if (!/^[a-f0-9]{64}$/.test(token)) {
                terminar('Abre el enlace completo de tu correo o solicita uno nuevo.', true);
                return;
            }
            form.hidden = false;
            form.addEventListener('submit', async evento => {
                evento.preventDefault();
                if (!token || boton.disabled) return;
                error.textContent = '';
                boton.disabled = true;
                try {
                    const respuesta = await fetch('/api/auth/restablecer-contrasena', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                        body: JSON.stringify({token, ...Object.fromEntries(new FormData(form))})
                    });
                    const datos = await respuesta.json();
                    if (respuesta.ok) terminar(datos.message, false);
                    else if (datos.errors?.token) terminar(datos.errors.token[0], true);
                    else if (respuesta.status === 429) error.textContent = 'Demasiados intentos. Espera un minuto.';
                    else if (respuesta.status === 422) error.textContent = Object.values(datos.errors).flat().join(' ');
                    else throw new Error();
                } catch {
                    error.textContent = 'No pudimos confirmar el cambio. Comprueba tu conexión e inténtalo otra vez.';
                } finally {
                    boton.disabled = false;
                }
            });
        })();
    </script>
@endsection
