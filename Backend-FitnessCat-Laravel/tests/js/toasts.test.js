import assert from 'node:assert/strict';
import test from 'node:test';
import {
    DURACION_DEFECTO,
    crearTemporizadorPausable,
    resolverDuracionToast,
} from '../../resources/js/core/toasts.js';

function relojSimulado() {
    let ahora = 0;
    let nextId = 1;
    const tareas = new Map();

    return {
        now: () => ahora,
        setTimeout(fn, ms) {
            const id = nextId++;
            tareas.set(id, { fn, vence: ahora + ms });
            return id;
        },
        clearTimeout(id) {
            tareas.delete(id);
        },
        avanzar(ms) {
            ahora += ms;
            for (const [id, tarea] of [...tareas.entries()]) {
                if (tarea.vence <= ahora) {
                    tareas.delete(id);
                    tarea.fn();
                }
            }
        },
        pendientes: () => tareas.size,
    };
}

test('resolverDuracionToast respeta defaults, duraciones personalizadas y modo persistente', () => {
    assert.equal(resolverDuracionToast('exito'), DURACION_DEFECTO.exito);
    assert.equal(resolverDuracionToast('error'), DURACION_DEFECTO.error);
    assert.equal(resolverDuracionToast('aviso'), DURACION_DEFECTO.aviso);
    assert.equal(resolverDuracionToast('info'), DURACION_DEFECTO.info);
    assert.equal(resolverDuracionToast('desconocido'), DURACION_DEFECTO.info);
    assert.equal(resolverDuracionToast('exito', 8000), 8000);
    assert.equal(resolverDuracionToast('error', 0), 0);
    assert.equal(resolverDuracionToast('aviso', Infinity), 0);
    assert.equal(resolverDuracionToast('exito', -100), DURACION_DEFECTO.exito);
});

test('crearTemporizadorPausable autocierra, pausa por hover/foco y reanuda con margen seguro', () => {
    const reloj = relojSimulado();
    let cierres = 0;
    const timer = crearTemporizadorPausable(4500, () => { cierres++; }, reloj);

    timer.iniciar();
    assert.equal(timer.activo, true);
    reloj.avanzar(2000);
    assert.equal(cierres, 0);
    assert.equal(timer.restante, 2500);

    timer.pausar();
    assert.equal(timer.activo, false);
    reloj.avanzar(10000);
    assert.equal(cierres, 0);
    assert.equal(timer.restante, 2500);

    timer.reanudar(1200);
    reloj.avanzar(2499);
    assert.equal(cierres, 0);
    reloj.avanzar(1);
    assert.equal(cierres, 1);
    assert.equal(timer.restante, 0);

    // Cancelar evita cierre futuro
    let cierresCancelados = 0;
    const timer2 = crearTemporizadorPausable(1500, () => { cierresCancelados++; }, reloj);
    timer2.iniciar();
    timer2.cancelar();
    reloj.avanzar(5000);
    assert.equal(cierresCancelados, 0);

    // Si quedaban menos de 1200ms al pausar, reanudar otorga el margen mínimo
    let cierresMargen = 0;
    const timer3 = crearTemporizadorPausable(1500, () => { cierresMargen++; }, reloj);
    timer3.iniciar();
    reloj.avanzar(1300);
    timer3.pausar();
    assert.equal(timer3.restante, 200);
    timer3.reanudar(1200);
    reloj.avanzar(1199);
    assert.equal(cierresMargen, 0);
    reloj.avanzar(1);
    assert.equal(cierresMargen, 1);

    // Persistente (duración 0) no programa timers
    const timer4 = crearTemporizadorPausable(0, () => {}, reloj);
    timer4.iniciar();
    assert.equal(reloj.pendientes(), 0);
});
