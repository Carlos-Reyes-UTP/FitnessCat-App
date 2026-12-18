@extends('layouts.guest')
@section('titulo', 'Invitación al equipo')
@section('contenido')
    <h1 id="gimnasio" class="text-title-large font-title-large">Invitación al equipo</h1>
    <p id="resultado" role="status" class="mt-3 text-body text-subtext-color">Comprobando la invitación…</p>
    <noscript>Activa JavaScript para responder a tu invitación.</noscript>
    <form id="respuesta" hidden method="post" class="mt-4 space-y-4">
        <ul id="alcances" class="space-y-1 rounded-card bg-surface-low p-4 text-caption"></ul>
        <fieldset id="nueva" disabled hidden class="space-y-3">
            <legend class="mb-2 font-body-bold">Crea tu cuenta</legend>
            <x-ui.input name="nombre" label="Nombre completo" autocomplete="name" maxlength="255" required />
            <x-ui.input name="contrasena" label="Nueva contraseña" type="password" autocomplete="new-password"
                        hint="Al menos 8 caracteres con mayúsculas, minúsculas, números y símbolos." maxlength="128" required />
            <x-ui.input name="contrasena_confirmation" label="Repite la contraseña" type="password" autocomplete="new-password" maxlength="128" required />
        </fieldset>
        <fieldset id="existente" disabled hidden class="space-y-3">
            <p class="text-body">Confirma la contraseña de la cuenta que recibió el correo. Conservarás tus accesos a los demás gimnasios.</p>
            <x-ui.input name="contrasena_actual" label="Contraseña actual" type="password" autocomplete="current-password" maxlength="128" required />
        </fieldset>
        <p id="error-invitacion" role="alert" class="text-caption text-error-text"></p>
        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit">Aceptar invitación</x-ui.button>
            <x-ui.button id="rechazar" variant="ghost">Rechazar</x-ui.button>
        </div>
    </form>
    <a id="ingresar" hidden href="{{ route('login') }}" class="mt-4 text-brand-primary font-body-bold">Iniciar sesión</a>
    <script>
        (() => {
            let token = location.hash.slice(1);
            history.replaceState(null, '', location.pathname);
            const porId = id => document.getElementById(id);
            const formulario = porId('respuesta');
            const resultado = porId('resultado');
            const error = porId('error-invitacion');
            let ocupado = false;

            async function responder(accion) {
                if (ocupado || !token) return;
                ocupado = true;
                error.textContent = '';
                const datos = accion === 'aceptar' ? Object.fromEntries(new FormData(formulario)) : {};
                formulario.querySelectorAll('button').forEach(b => b.disabled = true);
                try {
                    const respuesta = await fetch('/api/invitaciones/' + accion, {
                        method: 'POST',
                        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
                        body: JSON.stringify({token, ...datos})
                    });
                    if (respuesta.status === 410) {
                        formulario.hidden = true;
                        formulario.reset();
                        token = '';
                        resultado.textContent = 'El enlace venció, ya se utilizó o fue cancelado. Solicita otra invitación al gimnasio.';
                        return;
                    }
                    const contenido = await respuesta.json();
                    if (!respuesta.ok) {
                        const mensaje = {
                            403: 'El gimnasio ya no puede conceder estos permisos. Contacta al administrador.',
                            409: 'No se pudo identificar la cuenta. Contacta al administrador.',
                            422: Object.values(contenido.errors || {}).flat().join(' '),
                            429: 'Demasiados intentos. Espera un minuto antes de volver a probar.'
                        }[respuesta.status];
                        throw new Error(mensaje || 'No se pudo procesar la invitación. Vuelve a abrir el enlace del correo.');
                    }
                    if (accion === 'consultar') {
                        porId('gimnasio').textContent = 'Únete a ' + contenido.gimnasio;
                        const fecha = new Date(contenido.vence_en).toLocaleString('es-PE', {timeZone: 'America/Lima'});
                        resultado.textContent = 'La invitación vence el ' + fecha + ' (Lima).';
                        for (const fila of contenido.asignaciones) {
                            const item = document.createElement('li');
                            item.textContent = [fila.rol, fila.sede, fila.area].filter(Boolean).join(' · ');
                            porId('alcances').append(item);
                        }
                        const campos = porId(contenido.cuenta_existente ? 'existente' : 'nueva');
                        campos.hidden = campos.disabled = formulario.hidden = false;
                        return;
                    }
                    token = '';
                    formulario.reset();
                    formulario.hidden = true;
                    const aceptada = contenido.estado === 'aceptada';
                    porId('gimnasio').textContent = aceptada ? 'Invitación aceptada' : 'Invitación rechazada';
                    resultado.textContent = aceptada ? 'Ya puedes acceder al gimnasio con el correo que recibió la invitación.' : 'No se ha creado ningún vínculo con el gimnasio.';
                    porId('ingresar').hidden = !aceptada;
                } catch (e) {
                    (formulario.hidden ? resultado : error).textContent = e instanceof TypeError || e instanceof SyntaxError
                        ? 'No se pudo confirmar el resultado. Vuelve a abrir el enlace del correo.' : e.message;
                } finally {
                    ocupado = false;
                    formulario.querySelectorAll('button').forEach(b => b.disabled = false);
                }
            }
            formulario.addEventListener('submit', evento => {
                evento.preventDefault();
                responder('aceptar');
            });
            porId('rechazar').addEventListener('click', () => {
                if (confirm('¿Rechazar esta invitación? El enlace dejará de funcionar.')) responder('rechazar');
            });
            if (token) responder('consultar');
            else resultado.textContent = 'Abre el enlace completo que recibiste por correo.';
        })();
    </script>
@endsection
