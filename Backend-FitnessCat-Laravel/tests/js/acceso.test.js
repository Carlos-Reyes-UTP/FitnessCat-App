import test from 'node:test';
import assert from 'node:assert/strict';
import accesoScanner from '../../resources/js/components/acceso.js';

test('FITNESSCAT QR prefix bypasses typeahead fetch and Enter submits raw scanner value', () => {
    let fetched = false;
    globalThis.fetch = () => {
        fetched = true;
        return Promise.resolve({ ok: true, json: async () => ({ data: [] }) });
    };

    const scanner = accesoScanner({ endpoint: '/buscar/socios' });
    scanner.busqueda = 'FITNESSCAT:SOCIO:1:A01';
    scanner.alEscribir();

    assert.equal(fetched, false);
    assert.equal(scanner.abierto, false);

    let prevented = false;
    scanner.alEnter({ preventDefault() { prevented = true; } });
    assert.equal(prevented, false);
});

test('typeahead fetches matching members, supports arrow navigation, and selects numero_socio', async () => {
    globalThis.window = { location: { origin: 'http://localhost' } };
    let focused = false;
    globalThis.fetch = async (url) => {
        assert.match(String(url), /\/buscar\/socios\?q=Carla/);
        return {
            ok: true,
            json: async () => ({
                data: [
                    { id: 1, label: 'Carla Mendoza', numero_socio: 'SOC-01', description: 'N° SOC-01' },
                    { id: 2, label: 'Carlos Ruiz', numero_socio: 'SOC-02', description: 'N° SOC-02' },
                ],
            }),
        };
    };

    const scanner = accesoScanner({ endpoint: '/buscar/socios' });
    scanner.$refs = { inputBusqueda: { focus() { focused = true; } } };
    scanner.$nextTick = fn => fn();
    scanner.busqueda = 'Carla';

    await scanner.buscarSocios();
    assert.equal(scanner.abierto, true);
    assert.equal(scanner.sugerencias.length, 2);

    scanner.mover(1);
    assert.equal(scanner.indiceActivo, 0);

    let prevented = false;
    scanner.alEnter({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(scanner.busqueda, 'SOC-01');
    assert.equal(scanner.abierto, false);
    assert.equal(focused, true);
});
