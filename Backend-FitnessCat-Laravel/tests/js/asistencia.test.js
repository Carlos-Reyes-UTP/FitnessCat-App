import assert from 'node:assert/strict';
import test from 'node:test';
import horarioMasivo, {
    calcularDuracionMinutos,
    calcularPeriodo,
    calendarioHorarios,
    contarDiasProgramables,
    filtroJornadas,
    formPlantilla,
    resumirDiasSemana,
    sugerirNombreHorario,
    sumarHorasReloj,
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

test('sumarHorasReloj calcula salidas diurnas, nocturnas y fallback', () => {
    assert.equal(sumarHorasReloj('08:00', 4), '12:00');
    assert.equal(sumarHorasReloj('22:00', 8), '06:00');
    assert.equal(sumarHorasReloj('', 6), '14:00');
    assert.equal(sumarHorasReloj('09:30', 4.5), '14:00');
});

test('sugerirNombreHorario y resumirDiasSemana generan etiquetas claras sin duplicados', () => {
    assert.equal(sugerirNombreHorario('08:00', '13:00', [1, 2, 3, 4, 5, 6], []), 'Turno mañana');
    assert.equal(
        sugerirNombreHorario('08:00', '13:00', [1, 2, 3, 4, 5, 6], ['turno mañana']),
        'Turno mañana 08:00',
    );
    assert.equal(sugerirNombreHorario('08:00', '14:00', [6, 7], []), 'Fin de semana');
    assert.equal(sugerirNombreHorario('19:00', '23:00', [1, 2, 3, 4, 5], []), 'Turno noche');

    assert.equal(resumirDiasSemana([1, 2, 3, 4, 5]), 'Lun a Vie');
    assert.equal(resumirDiasSemana([1, 2, 3, 4, 5, 6]), 'Lun a Sáb');
    assert.equal(resumirDiasSemana([1, 2, 3, 4, 5, 6, 7]), 'Todos los días');
    assert.equal(resumirDiasSemana([6, 7]), 'Sáb y Dom');
    assert.equal(resumirDiasSemana([5, 1, 3]), 'Lun, Mié, Vie');
    assert.equal(resumirDiasSemana([]), 'Sin días');
});

test('calcularPeriodo incluye preset manana', () => {
    assert.deepEqual(calcularPeriodo('manana', '2027-02-03'), {
        desde: '2027-02-04',
        hasta: '2027-02-04',
    });
});

test('horarioMasivo soporta seleccion rapida sin horario, duracion y guardar plantilla en 1 paso', () => {
    const estado = horarioMasivo({
        hoy: '2027-02-01',
        desde: '2027-02-01',
        hasta: '2027-02-01',
        plantillas: [{ id: 1, nombre: 'Turno mañana', inicio: '09:00', fin: '13:00', dias: [1, 2, 3, 4, 5, 6] }],
        equipo: [
            { id: 1, nombre: 'Jeremy', rol: 'Propietario', jornadas_mes: 0 },
            { id: 2, nombre: 'Ana Torres', rol: 'Entrenador', jornadas_mes: 3 },
        ],
    });

    assert.equal(estado.todosSinHorarioSeleccionados, false);
    estado.seleccionarSinHorario();
    assert.deepEqual(estado.seleccionados, [1]);
    assert.equal(estado.todosSinHorarioSeleccionados, true);

    estado.usarHorarioPuntual();
    estado.inicio = '14:00';
    estado.aplicarDuracionPuntual(4);
    assert.equal(estado.fin, '18:00');
    assert.equal(estado.duracionCoincide(4), true);

    estado.guardarPlantilla = true;
    estado.nombrePlantilla = '';
    assert.equal(estado.puedeGuardar, false);
    assert.match(estado.avisoValidacion, /Escribe un nombre/);

    estado.alCambiarGuardarPlantilla();
    assert.equal(estado.nombrePlantilla, 'Turno tarde');
    assert.equal(estado.puedeGuardar, true);
    assert.equal(estado.avisoValidacion, '');
    assert.equal(estado.iniciales('Ana Torres'), 'AT');
    assert.equal(estado.iniciales('Jeremy'), 'JE');
});

test('formPlantilla deduplica presets, recalcula salida y detecta duplicados', () => {
    const modal = formPlantilla({
        existentes: ['Turno mañana'],
    });

    const presetManana = modal.presets.find(p => p.id === 'manana');
    modal.aplicarPreset(presetManana);
    assert.equal(modal.inicio, '08:00');
    assert.equal(modal.fin, '13:00');
    assert.equal(modal.nombre, 'Turno mañana 08:00');
    assert.equal(modal.nombreDuplicado, false);
    assert.equal(modal.puedeGuardar, true);

    modal.aplicarDuracion(8);
    assert.equal(modal.fin, '16:00');
    assert.equal(modal.duracionCoincide(8), true);

    modal.nombre = '  turno MAÑANA ';
    assert.equal(modal.nombreDuplicado, true);
    assert.equal(modal.puedeGuardar, false);
});

test('horarioMasivo filtra por rol, area, alcance, seleccionados, pagina en bloques y limita lotes de 200', () => {
    const equipo = Array.from({ length: 120 }, (_, i) => ({
        id: i + 1,
        nombre: `Trabajador ${i + 1}`,
        rol: i % 3 === 0 ? 'Entrenador' : 'Recepción',
        area: i % 2 === 0 ? 'Musculación' : 'Recepción',
        alcance: i % 5 === 0 ? 'multisede' : (i === 1 ? 'global' : 'exclusivo'),
        sedes_count: i % 5 === 0 ? 2 : (i === 1 ? 3 : 1),
        jornadas_mes: i < 20 ? 4 : 0,
        jornadas_otras_sedes: i % 5 === 0 ? 2 : 0,
    }));

    const estado = horarioMasivo({
        hoy: '2027-02-01',
        desde: '2027-02-01',
        hasta: '2027-02-01',
        plantillas: [{ id: 1, nombre: 'Mañana', inicio: '08:00', fin: '14:00', dias: [1, 2, 3, 4, 5, 6] }],
        equipo,
    });

    assert.equal(estado.visibles.length, 120);
    assert.equal(estado.visiblesPaginados.length, 50);
    assert.equal(estado.hayMasVisibles, true);
    assert.equal(estado.restantesVisibles, 70);

    estado.mostrarMas();
    assert.equal(estado.visiblesPaginados.length, 100);
    estado.mostrarTodos();
    assert.equal(estado.visiblesPaginados.length, 120);
    assert.equal(estado.hayMasVisibles, false);

    estado.filtroRol = 'Entrenador';
    estado.filtroArea = 'Musculación';
    estado.filtroAlcance = 'multisede';
    assert.equal(estado.tieneFiltrosActivos, true);
    assert.ok(estado.visibles.every(p => p.rol === 'Entrenador' && p.area === 'Musculación' && p.alcance !== 'exclusivo'));

    assert.equal(estado.etiquetaAlcance({ alcance: 'global', sedes_count: 3 }), 'Todas las sedes');
    assert.equal(estado.etiquetaAlcance({ alcance: 'multisede', sedes_count: 2 }), '2 sedes');
    assert.equal(estado.etiquetaAlcance({ alcance: 'exclusivo', sedes_count: 1 }), 'Solo esta sede');

    estado.seleccionarVisibles();
    assert.equal(estado.todosVisiblesSeleccionados, true);
    assert.equal(estado.algunosVisiblesSeleccionados, false);

    estado.filtroRol = '';
    estado.filtroArea = '';
    estado.filtroAlcance = '';
    assert.equal(estado.algunosVisiblesSeleccionados, true);

    estado.filtro = 'seleccionados';
    assert.equal(estado.visibles.length, estado.seleccionados.length);

    estado.limpiarFiltros();
    assert.equal(estado.tieneFiltrosActivos, false);
    assert.equal(estado.limiteVisible, 50);

    estado.seleccionados = Array.from({ length: 201 }, (_, i) => i + 1);
    assert.equal(estado.superaMaximoLote, true);
    assert.equal(estado.puedeGuardar, false);
    assert.match(estado.avisoValidacion, /200 colaboradores/);
});

test('horarioMasivo soporta presets integrados y vista previa fantasma semanal', () => {
    const estado = horarioMasivo({
        hoy: '2027-02-01',
        desde: '2027-02-01',
        hasta: '2027-02-07',
        modoPuntual: true,
        inicio: '06:00',
        fin: '14:00',
        dias: [1, 2, 3, 4, 5],
        plantillas: [],
        equipo: [
            { id: 10, nombre: 'Ana Ruiz', rol: 'Recepción', jornadas_semana: { '2027-02-01': { corto: '06-14' } } },
            { id: 20, nombre: 'Luis Vega', rol: 'Entrenador', jornadas_semana: {} },
        ],
        seleccionados: [10, 20],
    });

    assert.equal(estado.etiquetaTurnoCorto, '06-14');
    assert.equal(estado.nombreTurnoResumen, 'Mañana');
    assert.equal(estado.presetWorkspaceActivo(estado.presetsWorkspace[0]), true);
    assert.equal(estado.esDiaPreview({ id: 20 }, { fecha: '2027-02-03', iso: 3 }), true);
    assert.equal(estado.esDiaPreview({ id: 20 }, { fecha: '2027-02-06', iso: 6 }), false);

    estado.aplicarPresetWorkspace(estado.presetsWorkspace[1]);
    assert.equal(estado.inicio, '14:00');
    assert.equal(estado.fin, '22:00');
    assert.equal(estado.etiquetaTurnoCorto, '14-22');
    assert.equal(estado.nombreTurnoResumen, 'Tarde');

    estado.activarPersonalizado();
    assert.equal(estado.personalizadoAbierto, true);
    assert.equal(estado.nombreTurnoResumen, 'Personalizado');
});

test('calendarioHorarios formatea horas suaves y usa tonos pastel sin bordes ni anillos', () => {
    const cal = calendarioHorarios({ hoy: '2026-12-23' });

    assert.equal(cal.rangoSuave({ inicio: '06:00', fin: '14:00' }), '6:00 – 14:00');
    assert.equal(cal.rangoSuave({ inicio: '05:30', fin: '13:30' }), '5:30 – 13:30');
    assert.equal(cal.rangoSuave({ inicio: '14:00', fin: '22:00' }), '14:00 – 22:00');

    for (const tipo of ['manana', 'tarde', 'full', 'personalizado']) {
        for (const es_fijo of [true, false]) {
            const clase = cal.claseTurno({ tipo, es_fijo, otra_sede: false });
            assert.doesNotMatch(clase, /\bborder\b|\bborder-dashed\b|\bring-/);
        }
    }
});
