import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/auth/restablecer.blade.php', import.meta.url), 'utf8');
const script = vista.split('<script>')[1].split('</script>')[0];

function abrir(token, respuestas) {
    const llamadas = [];
    const elementos = {};
    const location = { hash: '#' + token, pathname: '/restablecer-contrasena' };
    const boton = { disabled: false };
    const document = {
        getElementById(id) {
            return elementos[id] ??= {
                hidden: true,
                addEventListener(nombre, listener) { this[nombre] = listener; },
                querySelector: () => boton,
                reset() { this.limpio = true; }
            };
        }
    };
    runInNewContext(script, {
        document, location,
        history: { replaceState(_, __, ruta) { location.hash = ''; location.pathname = ruta; } },
        FormData: class {
            constructor() { return [['contrasena_nueva', 'clave'], ['contrasena_nueva_confirmation', 'clave']]; }
        },
        fetch: async (url, opciones) => {
            llamadas.push([url, opciones.method, JSON.parse(opciones.body)]);
            const [status, datos] = respuestas.shift();
            return { status, ok: status === 200, json: async () => datos };
        }
    });
    assert.equal(location.hash, '');
    assert.equal(llamadas.length, 0);
    return { elementos, llamadas, enviar: () => elementos.restablecer.submit({ preventDefault() {} }) };
}

test('un enlace incompleto permite pedir otro sin enviar credenciales', () => {
    const { elementos } = abrir('incompleto', []);
    assert.equal(elementos.restablecer.hidden, true);
    assert.equal(elementos['otro-enlace'].hidden, false);
});

test('la recuperación permite corregir la clave y evita el doble envío', async () => {
    const token = 'a'.repeat(64);
    const { elementos, llamadas, enviar } = abrir(token, [
        [422, { errors: { contrasena_nueva: ['Clave no válida'] } }],
        [200, { message: 'Actualizada' }]
    ]);
    await enviar();
    assert.equal(elementos['error-clave'].textContent, 'Clave no válida');
    assert.equal(elementos.restablecer.hidden, false);
    await Promise.all([enviar(), enviar()]);
    await enviar();
    assert.equal(llamadas.length, 2);
    assert.deepEqual(llamadas[1], ['/api/auth/restablecer-contrasena', 'POST', {
        token, contrasena_nueva: 'clave', contrasena_nueva_confirmation: 'clave'
    }]);
    assert.equal(elementos.restablecer.limpio, true);
    assert.equal(elementos.restablecer.hidden, true);
    assert.equal(elementos.estado.textContent, 'Actualizada');
});

test('un enlace vencido limpia el formulario y ofrece volver a solicitarlo', async () => {
    const { elementos, enviar } = abrir('b'.repeat(64), [[422, { errors: { token: ['Enlace vencido'] } }]]);
    await enviar();
    assert.equal(elementos.restablecer.limpio, true);
    assert.equal(elementos['otro-enlace'].hidden, false);
    assert.equal(elementos.estado.textContent, 'Enlace vencido');
});
