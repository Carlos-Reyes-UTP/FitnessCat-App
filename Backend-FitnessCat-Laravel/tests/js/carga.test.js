import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const vista = readFileSync(new URL('../../resources/views/partials/carga.blade.php', import.meta.url), 'utf8');
const script = vista.split('<script>')[1].split('</script>')[0];

function cargar(sessionStorage) {
    const clases = new Set();
    const timers = new Map();
    const carga = {
        classList: new Set(),
        parentNode: { removeChild() { carga.parentNode = null; } },
    };
    const document = {
        readyState: 'loading',
        documentElement: { classList: { add: c => clases.add(c), remove: c => clases.delete(c) } },
        getElementById: () => carga,
        addEventListener(evento, accion) { this[evento] = accion; },
    };
    runInNewContext(script, {
        document, sessionStorage, window: { setTimeout: (fn, ms) => timers.set(ms, fn) },
    });

    return { document, carga, timers, visible: () => clases.has('fc-carga-on') };
}

test('la primera carga se libera al parsear el DOM y las siguientes omiten la pantalla', () => {
    const storage = { getItem(key) { return this[key]; }, setItem(key, value) { this[key] = value; } };
    const primera = cargar(storage);
    assert.ok(primera.visible());
    primera.document.DOMContentLoaded();
    assert.equal(primera.visible(), false);
    const siguiente = cargar(storage);
    assert.equal(siguiente.visible(), false);
    assert.equal(siguiente.carga.parentNode, null);
});

test('sin almacenamiento ni evento de DOM la pantalla conserva su salida de emergencia', () => {
    const pagina = cargar(undefined);
    assert.ok(pagina.visible());
    pagina.timers.get(1500)();
    assert.equal(pagina.visible(), false);
    pagina.document.DOMContentLoaded();
    assert.equal(pagina.visible(), false);
});
