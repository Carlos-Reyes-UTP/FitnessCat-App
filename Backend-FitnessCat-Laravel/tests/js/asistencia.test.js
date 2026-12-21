import assert from 'node:assert/strict';
import test from 'node:test';
import horarioMasivo, {
    calcularDuracionMinutos,
    calcularPeriodo,
    contarDiasProgramables,
    filtroJornadas,
} from '../../resources/js/components/asistencia.js';

test('una tardanza con salida está completada y solo las incidencias abiertas requieren revisión', () => {
    const filtro = filtroJornadas();
    const estados = ['tardanza', 'puntual', 'justificada', 'ausente', 'sin salida', 'programada', 'trabajando'];
    const visibles = () => estados.filter(estado => filtro.coincide('Ana', estado));

    filtro.estado = 'pendientes';
    assert.deepEqual(visibles(), ['ausente', 'sin salida']);
    filtro.estado = 'completadas';
    assert.deepEqual(visibles(), ['tardanza', 'puntual', 'justificada']);
    filtro.q = 'Luis';
    assert.deepEqual(visibles(), []);
});

test('contarDiasProgramables filtra días laborables, detecta exceso de 31 días y rangos invertidos', () => {
    const semana = contarDiasProgramables('2027-02-01', '2027-02-07', [1, 2, 3, 4, 5]);
    assert.deepEqual(semana, {
        totalDias: 7,
        diasCoincidentes: 5,
        excedeLimite: false,
        rangoInvalido: false,
    });

    const exceso = contarDiasProgramables('2027-02-01', '2027-03-05', [1, 2, 3, 4, 5, 6, 7]);
    assert.equal(exceso.excedeLimite, true);
    assert.equal(exceso.diasCoincidentes, 0);

    const invertido = contarDiasProgramables('2027-02-10', '2027-02-05', [1, 2, 3]);
    assert.equal(invertido.rangoInvalido, true);
    assert.equal(invertido.totalDias, 0);
});

test('calcularDuracionMinutos resuelve turno diurno, nocturno e igualdad inválida', () => {
    assert.deepEqual(calcularDuracionMinutos('08:00', '17:00'), {
        minutos: 540,
        cruzaMedianoche: false,
        invalido: false,
    });

    assert.deepEqual(calcularDuracionMinutos('22:00', '06:00'), {
        minutos: 480,
        cruzaMedianoche: true,
        invalido: false,
    });

    assert.equal(calcularDuracionMinutos('08:00', '08:00').invalido, true);
});

test('calcularPeriodo calcula presets sin desfase de zona horaria', () => {
    // 2027-02-03 es miércoles (ISO 3)
    assert.deepEqual(calcularPeriodo('hoy', '2027-02-03'), {
        desde: '2027-02-03',
        hasta: '2027-02-03',
    });
    assert.deepEqual(calcularPeriodo('semana', '2027-02-03'), {
        desde: '2027-02-03',
        hasta: '2027-02-07',
    });
    assert.deepEqual(calcularPeriodo('proxima_semana', '2027-02-03'), {
        desde: '2027-02-08',
        hasta: '2027-02-14',
    });
    assert.deepEqual(calcularPeriodo('resto_mes', '2027-02-03'), {
        desde: '2027-02-03',
        hasta: '2027-02-28',
    });
});

test('horarioMasivo usa plantillas propias del gimnasio sin turnos fijos', () => {
    const apertura = { id: 10, nombre: 'Apertura Gym', inicio: '05:30', fin: '13:30', dias: [1, 2, 3, 4, 5, 6] };
    const cierre = { id: 11, nombre: 'Cierre Nocturno', inicio: '21:00', fin: '04:00', dias: [1, 2, 3, 4, 5] };

    const estado = horarioMasivo({
        hoy: '2027-02-01',
        desde: '2027-02-01',
        hasta: '2027-02-07',
        plantillas: [apertura, cierre],
        equipo: [
            { id: 1, nombre: 'Ana Ruiz', rol: 'Entrenador', jornadas_mes: 0 },
            { id: 2, nombre: 'Luis Prado', rol: 'Recepción', jornadas_mes: 0 },
            { id: 3, nombre: 'Sofía Vega', rol: 'Entrenador', jornadas_mes: 4 },
        ],
    });

    assert.equal('turnos' in estado, false);
    assert.equal(estado.plantillaId, 10);
    assert.equal(estado.inicio, '05:30');
    assert.equal(estado.fin, '13:30');
    assert.deepEqual(estado.dias, [1, 2, 3, 4, 5, 6]);

    estado.seleccionarPlantilla(cierre);
    assert.equal(estado.plantillaId, 11);
    assert.equal(estado.inicio, '21:00');
    assert.equal(estado.fin, '04:00');
    assert.deepEqual(estado.dias, [1, 2, 3, 4, 5]);
    assert.match(estado.duracionTexto, /nocturno/);

    estado.filtro = 'sin_horario';
    assert.deepEqual(estado.visibles.map(p => p.id), [1, 2]);
    estado.seleccionarVisibles();

    estado.filtro = 'Entrenador';
    estado.q = 'sof';
    assert.deepEqual(estado.visibles.map(p => p.id), [3]);
    estado.seleccionarVisibles();

    assert.deepEqual(estado.seleccionados, [1, 2, 3]);
    assert.equal(estado.totalJornadas, 15);
    assert.equal(estado.puedeGuardar, true);
    assert.equal(estado.avisoValidacion, '');

    estado.usarHorarioPuntual();
    assert.equal(estado.modoPuntual, true);
    assert.equal(estado.plantillaId, null);
    assert.equal(estado.plantillaActiva, null);
});

test('horarioMasivo sin plantillas exige crear horario o usar horario puntual', () => {
    const estado = horarioMasivo({
        hoy: '2027-02-01',
        plantillas: [],
        equipo: [{ id: 1, nombre: 'Ana Ruiz', rol: 'Entrenador', jornadas_mes: 0 }],
        seleccionados: [1],
    });

    assert.equal(estado.puedeGuardar, false);
    assert.match(estado.avisoValidacion, /Crea o selecciona un horario/);
});
