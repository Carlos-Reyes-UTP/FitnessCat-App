import test from 'node:test';
import assert from 'node:assert/strict';
import mediosPago, { centimos, colaCobros, modalDevolucion, ventaMembresia } from '../../resources/js/components/pagos.js';

test('un abono mixto cubre solo la cuota elegida y se reinicia al seleccionar una venta', () => {
    const pago = mediosPago();
    pago.seleccionarDocumento({ value: 'membresia:5', dataset: { total: '6500' } });
    assert.equal(pago.importeCobro, 6500);
    pago.abono = '20,50';
    pago.mixto = true;
    pago.partes[0].monto = '10';
    pago.partes[1].monto = '10.50';
    assert.equal(pago.importeCobro, 2050);
    assert.equal(pago.aviso(pago.importeCobro), '');
    pago.seleccionarDocumento({ value: 'venta:8', dataset: { total: '9000' } });
    assert.equal(pago.importeCobro, 9000);
    assert.equal(pago.abono, '');
    assert.equal(pago.aviso(pago.importeCobro), 'Falta S/ 69.50');
});

test('convierte soles sin redondear fracciones de céntimo', () => {
    assert.equal(centimos('10.01'), 1001);
    assert.equal(centimos('0,1'), 10);
    for (const valor of ['2.555', '-3', '1e3', '', '1.2.3']) assert.equal(centimos(valor), 0);
});

test('el cobro mixto exige importes positivos y total exacto al cambiar el carrito', () => {
    const pago = mediosPago();
    assert.equal(pago.aviso(9000), '');
    pago.mixto = true;
    pago.partes[0].monto = '40';
    assert.equal(pago.aviso(9000), 'Falta S/ 50.00');
    pago.partes[1].monto = '50';
    assert.equal(pago.aviso(9000), '');
    assert.equal(pago.aviso(8999), 'Exceso de S/ 0.01');
    pago.agregar();
    assert.match(pago.aviso(9000), /positivo/);
    pago.partes[2].monto = '0.01';
    assert.equal(pago.aviso(9001), '');
    pago.partes[2].medio = 'Yape';
    assert.match(pago.aviso(9001), /distintos/);
});

test('abono parcial y division rapida calculan montos exactos sin redondeos errados', () => {
    const pago = mediosPago();
    pago.seleccionarDocumento({
        value: 'membresia:10',
        dataset: { total: '6000', titulo: 'Ana', subtitulo: 'Mensual · #10' },
    });
    assert.equal(pago.docTitulo, 'Ana');
    assert.equal(pago.parcial, false);
    assert.equal(pago.fmt(pago.documentoTotal), 'S/ 60.00');

    pago.aplicarPorcentaje(50);
    assert.equal(pago.parcial, true);
    assert.equal(pago.abono, '30.00');
    assert.equal(pago.importeCobro, 3000);

    pago.activarParcial(false);
    assert.equal(pago.parcial, false);
    assert.equal(pago.abono, '');
    assert.equal(pago.importeCobro, 6000);

    pago.mixto = true;
    pago.dividirEquitativo(1001);
    assert.equal(pago.partes[0].monto, '5.01');
    assert.equal(pago.partes[1].monto, '5.00');
    assert.equal(pago.aviso(1001), '');

    pago.partes[0].monto = '20';
    pago.partes[1].monto = '';
    pago.completarRestante(6000);
    assert.equal(pago.partes[1].monto, '40.00');
    assert.equal(pago.aviso(6000), '');
});

test('seleccionarPorValor reinicia estado mixto/parcial y selecciona el documento', () => {
    const pago = mediosPago();
    pago.mixto = true;
    pago.metodoUnico = 'Yape';
    pago.parcial = true;
    pago.abono = '15.00';

    const selectEl = {
        value: '',
        selectedOptions: [{ value: 'venta:42', dataset: { total: '3500' }, textContent: 'Venta #42' }],
    };

    pago.seleccionarPorValor(selectEl, 'venta:42');
    assert.equal(selectEl.value, 'venta:42');
    assert.equal(pago.mixto, false);
    assert.equal(pago.metodoUnico, 'Efectivo');
    assert.equal(pago.parcial, false);
    assert.equal(pago.abono, '');
    assert.equal(pago.membresia, false);
    assert.equal(pago.documentoTotal, 3500);
});

test('colaCobros filtra por tipo, texto y limpia filtros', () => {
    const cola = colaCobros([
        { documento: 'membresia:1', tipo: 'membresia', texto: 'Aaron Risco Plan Light' },
        { documento: 'venta:2', tipo: 'venta', texto: 'Venta #2 Caja Principal' },
    ]);

    assert.equal(cola.visiblesCount, 2);
    cola.filtro = 'membresia';
    assert.equal(cola.visiblesCount, 1);
    cola.q = 'venta';
    assert.equal(cola.visiblesCount, 0);
    cola.limpiar();
    assert.equal(cola.filtro, 'todos');
    assert.equal(cola.q, '');
    assert.equal(cola.visiblesCount, 2);
});

test('modalDevolucion filtra turnos por sede, autoselecciona turno único y valida importes', () => {
    const modal = modalDevolucion({
        turnos: [
            { id: 10, sede_id: 1, label: 'Turno #10 · Sede 1' },
            { id: 20, sede_id: 2, label: 'Turno #20 · Sede 2' },
        ],
    });

    modal.preparar({ pago_id: 55, sede_id: 1, titulo: 'Aaron Risco', metodo: 'Efectivo', saldo_centimos: 6000 });
    assert.equal(modal.turnoUnico.id, 10);
    assert.equal(modal.turnoCajaId, '10');
    assert.equal(modal.puedeEnviar, false);

    modal.motivo = 'Error de cobro';
    assert.equal(modal.puedeEnviar, true);

    modal.importe = '80.00';
    assert.match(modal.avisoImporte, /S\/ 60\.00/);
    assert.equal(modal.puedeEnviar, false);

    modal.importe = '25.50';
    assert.equal(modal.avisoImporte, '');
    assert.equal(modal.importeCentimos, 2550);
    assert.equal(modal.puedeEnviar, true);
});

test('ventaMembresia calcula total, abono, saldo restante y valida exceso', () => {
    const venta = ventaMembresia({
        planes: [
            { id: 1, precio_centimos: 12000 },
            { id: 2, precio_centimos: 20000 },
        ],
        turnos: [
            { id: 7, sede_id: 1, label: 'Caja · Turno #7' },
            { id: 8, sede_id: 2, label: 'Caja 2 · Turno #8' },
        ],
        sedeInicial: 1,
        planInicial: '1',
    });

    venta.sincronizarTurno();
    assert.equal(venta.turnoCajaId, '7');
    assert.equal(venta.precioTotalCentimos, 12000);
    assert.equal(venta.abonoCentimos, 0);

    venta.cobrarAhora = true;
    assert.equal(venta.abonoCentimos, 12000);
    assert.equal(venta.saldoRestanteCentimos, 0);
    assert.equal(venta.avisoAbono, '');

    venta.periodos = 2;
    assert.equal(venta.precioTotalCentimos, 24000);

    venta.montoAbono = '100.00';
    assert.equal(venta.abonoCentimos, 10000);
    assert.equal(venta.saldoRestanteCentimos, 14000);
    assert.equal(venta.avisoAbono, '');

    venta.montoAbono = '300.00';
    assert.match(venta.avisoAbono, /S\/ 240\.00/);
});
