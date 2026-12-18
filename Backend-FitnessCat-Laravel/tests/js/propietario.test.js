import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/auth/verificar-propietario.blade.php', import.meta.url), 'utf8');
const script = vista.split('<script>')[1].split('</script>')[0];

function abrir(token, respuestas) {
    const llamadas = [];
    const elementos = {};
    const location = { hash: '#' + token, pathname: '/registro/verificar', replace(ruta) { this.pathname = ruta; } };
    const boton = { disabled: false };
    const document = {
        getElementById(id) {
            return elementos[id] ??= {
                hidden: true,
                action: '/registro/verificar',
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
            constructor() { return [['_token', 'csrf'], ['contrasena', 'clave']]; }
        },
        fetch: async (url, opciones) => {
            llamadas.push([url, opciones.method, JSON.parse(opciones.body)]);
            const [status, datos] = respuestas.shift();
            return { status, ok: status === 200, json: async () => datos };
        }
    });
    assert.equal(location.hash, '');
    assert.equal(llamadas.length, 0);
    return { elementos, llamadas, location, enviar: () => elementos.activacion.submit({ preventDefault() {} }) };
}

test('abrir el enlace no activa el gimnasio y un enlace incompleto oculta el formulario', () => {
    const { elementos } = abrir('incompleto', []);
    assert.equal(elementos.activacion.hidden, true);
    assert.match(elementos.estado.textContent, /enlace completo/);
});

test('el propietario corrige su contraseña y un doble clic confirma una sola vez', async () => {
    const token = 'f'.repeat(64);
    const { elementos, llamadas, location, enviar } = abrir(token, [
        [422, { errors: { contrasena: ['Clave incorrecta'] } }],
        [200, { estado: 'verificado' }]
    ]);
    await enviar();
    assert.equal(elementos['error-activacion'].textContent, 'Clave incorrecta');
    assert.equal(elementos.activacion.hidden, false);
    await Promise.all([enviar(), enviar()]);
    await enviar();
    assert.equal(llamadas.length, 2);
    assert.deepEqual(llamadas[1], ['/registro/verificar', 'POST', { token, _token: 'csrf', contrasena: 'clave' }]);
    assert.equal(elementos.activacion.limpio, true);
    assert.equal(location.pathname, '/dashboard');
});

test('un enlace vencido limpia el formulario y deja de admitirse', async () => {
    const { elementos, enviar, llamadas } = abrir('a'.repeat(64), [[422, { errors: { token: ['Enlace vencido'] } }]]);
    await enviar();
    await enviar();
    assert.equal(elementos.activacion.limpio, true);
    assert.equal(elementos.activacion.hidden, true);
    assert.equal(elementos.estado.textContent, 'Enlace vencido');
    assert.equal(llamadas.length, 1);
});
