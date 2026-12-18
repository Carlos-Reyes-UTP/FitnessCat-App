import test from 'node:test';
import assert from 'node:assert/strict';
import mediosPago, { centimos } from '../../resources/js/components/pagos.js';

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
