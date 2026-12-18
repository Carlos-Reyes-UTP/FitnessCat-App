import { test } from 'node:test';
import assert from 'node:assert/strict';
import alertasCaja from '../../resources/js/components/alertas-caja.js';

function pantalla(t, respuestas) {
    const eventos = new Map();
    globalThis.document = { hidden: false };
    globalThis.window = {
        addEventListener: (tipo, accion) => eventos.set(tipo, accion),
        removeEventListener: tipo => eventos.delete(tipo),
    };
    const llamadas = [];
    globalThis.fetch = async (url) => {
        llamadas.push(url);
        const respuesta = respuestas.shift();
        if (respuesta instanceof Error) throw respuesta;
        return { ok: !respuesta.status, status: respuesta.status || 200, json: async () => respuesta };
    };
    const panel = alertasCaja();
    panel.$el = { dataset: { org: '1', url: '/caja/alertas?sede_id=3' } };
    panel.init();
    t.after(() => {
        panel.destroy();
        delete globalThis.document;
        delete globalThis.window;
    });
    return { panel, llamadas, eventos };
}

test('actualiza el aviso en pantalla y lo retira al cerrar', async t => {
    const { panel, llamadas } = pantalla(t, [
        { organizacion: 1, turnos: { 9: '01/02/2027 06:00' } },
        new Error('Sin conexión'),
        { organizacion: 1, turnos: [] },
    ]);
    assert.equal(panel.fecha(9, 'inicial'), 'inicial');
    await panel.actualizar();
    assert.equal(llamadas[0], '/caja/alertas?sede_id=3');
    assert.equal(panel.fecha(9, ''), '01/02/2027 06:00');
    assert.match(panel.detalle, /Un turno/);
    await panel.actualizar();
    assert.equal(panel.total, 1);
    await panel.actualizar();
    assert.equal(panel.fecha(9, 'inicial'), '');
    assert.equal(panel.titulo, '');
});

test('no consulta en segundo plano ni prolonga sesiones inactivas', async t => {
    const { panel, llamadas } = pantalla(t, []);
    document.hidden = true;
    await panel.actualizar();
    document.hidden = false;
    panel.ultimaActividad = Date.now() - 300001;
    await panel.actualizar();
    assert.equal(llamadas.length, 0);
});

for (const [motivo, respuesta] of [
    ['cambio de gimnasio', { organizacion: 2, turnos: { 10: 'otra sede' } }],
    ['pérdida de acceso', { status: 403 }],
]) {
    test('retira los datos y detiene la consulta por ' + motivo, async t => {
        const { panel, eventos } = pantalla(t, [respuesta]);
        panel.total = 1;
        await panel.actualizar();
        assert.equal(panel.total, 0);
        assert.equal(panel.fecha(10, ''), '');
        assert.equal(eventos.size, 0);
    });
}
