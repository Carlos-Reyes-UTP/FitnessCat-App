import { test } from 'node:test';
import assert from 'node:assert/strict';
import combobox from '../../resources/js/components/combobox.js';
import table from '../../resources/js/components/table.js';

function control() {
    const state = combobox({ name: 'producto_id', endpoint: '/buscar/productos' });
    state.$refs = { input: { setCustomValidity() {} }, panel: {} };
    state.$dispatch = () => {};
    state.show = () => { state.open = true; };
    state.position = () => {};
    state.$nextTick = fn => fn();
    return state;
}

test('late search response cannot replace newer results', async () => {
    globalThis.window = { location: { origin: 'http://localhost' } };
    const requests = [];
    globalThis.fetch = () => new Promise(resolve => requests.push(resolve));
    const state = control();
    state.query = 'antiguo';
    const first = state.search();
    state.query = 'nuevo';
    const second = state.search();
    requests[1]({ ok: true, json: async () => ({ data: [{ id: 3000 }], next_page_url: null }) });
    await second;
    requests[0]({ ok: true, json: async () => ({ data: [{ id: 1 }], next_page_url: null }) });
    await first;
    assert.deepEqual(state.items, [{ id: 3000 }]);
});

test('editing clears a selected identifier immediately', () => {
    const state = control();
    state.value = 42;
    state.query = 'otro';
    state.changed();
    assert.equal(state.value, '');
    clearTimeout(state.timer);
});

test('closing during a request does not reopen results', async () => {
    let resolve;
    globalThis.fetch = () => new Promise(done => { resolve = done; });
    const state = control();
    const request = state.search();
    state.close();
    resolve({ ok: true, json: async () => ({ data: [{ id: 42 }] }) });
    await request;
    assert.equal(state.open, false);
    assert.deepEqual(state.items, []);
});

test('comfortable density survives unavailable or corrupt storage', () => {
    globalThis.localStorage = { getItem: () => 'invalid', setItem: () => { throw new Error('blocked'); } };
    const state = table('inventario');
    state.init();
    assert.equal(state.densidad, 'comodo');
    state.cambiar('compacto');
    assert.equal(state.densidad, 'compacto');
});
