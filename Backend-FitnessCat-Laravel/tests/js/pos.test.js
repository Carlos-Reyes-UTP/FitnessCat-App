import test from 'node:test';
import assert from 'node:assert/strict';
import posCatalogo from '../../resources/js/components/pos.js';

test('SKU barcode scan clears q and refocuses search input', async () => {
    globalThis.window = { location: { origin: 'http://localhost' } };
    let focused = false;
    globalThis.fetch = async () => ({
        ok: true,
        json: async () => ({
            data: [{ id: 10, nombre: 'Agua 600ml', precio: 400, stock: 5 }],
        }),
    });

    const pos = posCatalogo({ endpoint: '/buscar/productos', turno: 1 });
    pos.$refs = { inputBusqueda: { focus() { focused = true; } } };
    pos.$nextTick = fn => fn();
    pos.q = 'AGUA01';

    await pos.buscarCodigo();

    assert.equal(pos.q, '');
    assert.equal(focused, true);
    assert.equal(pos.carrito.length, 1);
    assert.equal(pos.carrito[0].cantidad, 1);
});

test('quick cash tender chips and live vuelto/falta calculations work accurately', () => {
    const pos = posCatalogo({ endpoint: '/buscar/productos', turno: 1 });
    pos.agregar({ id: 1, nombre: 'Barra', precio: 1250, stock: 10 });
    pos.agregar({ id: 1, nombre: 'Barra', precio: 1250, stock: 10 });

    assert.equal(pos.total, 2500);

    pos.aplicarEfectivo(5000);
    assert.equal(pos.efectivoRecibido, '50.00');
    assert.equal(pos.vueltoCentimos, 2500);
    assert.equal(pos.faltaEfectivoCentimos, 0);

    pos.aplicarEfectivo(2000);
    assert.equal(pos.vueltoCentimos, 0);
    assert.equal(pos.faltaEfectivoCentimos, 500);

    pos.aplicarEfectivoExacto();
    assert.equal(pos.efectivoRecibido, '25.00');
    assert.equal(pos.vueltoCentimos, 0);
    assert.equal(pos.faltaEfectivoCentimos, 0);

    pos.vaciar();
    assert.equal(pos.efectivoRecibido, '');
    assert.equal(pos.total, 0);
});
