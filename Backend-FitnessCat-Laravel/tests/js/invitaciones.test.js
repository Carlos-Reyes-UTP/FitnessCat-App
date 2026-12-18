import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { setImmediate } from 'node:timers/promises';

const vista = readFileSync(new URL('../../resources/views/personal/consulta.blade.php', import.meta.url), 'utf8');
const script = vista.split('<script>')[1].split('</script>')[0];

async function abrir(existente) {
    const elementos = {};
    const llamadas = [];
    const location = { hash: '#enlace', pathname: '/invitacion' };
    const document = {
        getElementById(id) {
            return elementos[id] ??= {
                hidden: true, disabled: true,
                addEventListener(evento, funcion) { this[evento] = funcion; },
                querySelectorAll: () => [],
                reset() {},
                append(item) { this.ultimo = item; }
            };
        },
        createElement: () => ({})
    };
    runInNewContext(script, {
        document, location,
        history: { replaceState(_, __, ruta) { location.hash = ''; location.pathname = ruta; } },
        confirm: () => true,
        FormData: class { constructor() { return [['contrasena_actual', 'privada']]; } },
        fetch: async (ruta, opciones) => {
            llamadas.push([ruta, JSON.parse(opciones.body)]);
            const datos = ruta.endsWith('consultar')
                ? { gimnasio: 'Centro', cuenta_existente: existente, vence_en: '2027-01-01T00:00:00Z', asignaciones: [{ rol: 'Ventas', sede: 'Norte' }] }
                : { estado: ruta.endsWith('aceptar') ? 'aceptada' : 'rechazada' };
            return { ok: true, status: 200, json: async () => datos };
        }
    });
    await setImmediate();
    assert.equal(location.hash, '');
    assert.equal(elementos.alcances.ultimo.textContent, 'Ventas · Norte');
    return { elementos, llamadas };
}

test('la cuenta existente confirma su clave una sola vez ante doble envío', async () => {
    const { elementos, llamadas } = await abrir(true);
    assert.equal(elementos.existente.disabled, false);
    elementos.respuesta.submit({ preventDefault() {} });
    elementos.respuesta.submit({ preventDefault() {} });
    await setImmediate();
    assert.equal(llamadas.length, 2);
    assert.deepEqual(llamadas[1], ['/api/invitaciones/aceptar', { token: 'enlace', contrasena_actual: 'privada' }]);
    assert.equal(elementos.ingresar.hidden, false);
});

test('rechazar no envía datos del formulario y consume el enlace', async () => {
    const { elementos, llamadas } = await abrir(false);
    assert.equal(elementos.nueva.disabled, false);
    elementos.rechazar.click();
    await setImmediate();
    elementos.rechazar.click();
    assert.equal(llamadas.length, 2);
    assert.deepEqual(llamadas[1], ['/api/invitaciones/rechazar', { token: 'enlace' }]);
    assert.equal(elementos.respuesta.hidden, true);
});
