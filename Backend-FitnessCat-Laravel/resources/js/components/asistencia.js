function parsearFechaIso(iso) {
    if (typeof iso !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
    const [anio, mes, dia] = iso.split('-').map(Number);
    const fecha = new Date(Date.UTC(anio, mes - 1, dia));
    if (
        fecha.getUTCFullYear() !== anio ||
        fecha.getUTCMonth() !== mes - 1 ||
        fecha.getUTCDate() !== dia
    ) {
        return null;
    }
    return fecha;
}

function formatearFechaIso(fecha) {
    const anio = fecha.getUTCFullYear();
    const mes = String(fecha.getUTCMonth() + 1).padStart(2, '0');
    const dia = String(fecha.getUTCDate()).padStart(2, '0');
    return `${anio}-${mes}-${dia}`;
}

function sumarDiasUtc(fecha, dias) {
    return new Date(fecha.getTime() + dias * 86400000);
}

export function contarDiasProgramables(desde, hasta, diasIso) {
    const inicio = parsearFechaIso(desde);
    const fin = parsearFechaIso(hasta);
    if (!inicio || !fin || fin.getTime() < inicio.getTime()) {
        return { totalDias: 0, diasCoincidentes: 0, excedeLimite: false, rangoInvalido: true };
    }

    const totalDias = Math.round((fin.getTime() - inicio.getTime()) / 86400000) + 1;
    const excedeLimite = totalDias > 31;
    const permitidos = new Set((diasIso || []).map(Number));
    let diasCoincidentes = 0;

    if (!excedeLimite && permitidos.size > 0) {
        for (let i = 0; i < totalDias; i++) {
            const actual = sumarDiasUtc(inicio, i);
            const iso = ((actual.getUTCDay() + 6) % 7) + 1;
            if (permitidos.has(iso)) {
                diasCoincidentes++;
            }
        }
    }

    return { totalDias, diasCoincidentes, excedeLimite, rangoInvalido: false };
}

export function calcularDuracionMinutos(inicio, fin) {
    if (
        typeof inicio !== 'string' ||
        typeof fin !== 'string' ||
        !/^\d{2}:\d{2}$/.test(inicio) ||
        !/^\d{2}:\d{2}$/.test(fin) ||
        inicio === fin
    ) {
        return { minutos: 0, cruzaMedianoche: false, invalido: true };
    }

    const [hi, mi] = inicio.split(':').map(Number);
    const [hf, mf] = fin.split(':').map(Number);
    const minInicio = hi * 60 + mi;
    const minFin = hf * 60 + mf;
    const cruzaMedianoche = minFin < minInicio;
    const minutos = cruzaMedianoche ? 1440 - minInicio + minFin : minFin - minInicio;

    return { minutos, cruzaMedianoche, invalido: false };
}

export function calcularPeriodo(preset, hoyIso) {
    const hoy = parsearFechaIso(hoyIso);
    if (!hoy) return { desde: hoyIso, hasta: hoyIso };

    const isoHoy = ((hoy.getUTCDay() + 6) % 7) + 1;

    if (preset === 'hoy') {
        return { desde: hoyIso, hasta: hoyIso };
    }

    if (preset === 'semana') {
        return { desde: hoyIso, hasta: formatearFechaIso(sumarDiasUtc(hoy, 7 - isoHoy)) };
    }

    if (preset === 'proxima_semana') {
        const lunes = sumarDiasUtc(hoy, 8 - isoHoy);
        const domingo = sumarDiasUtc(hoy, 14 - isoHoy);
        return { desde: formatearFechaIso(lunes), hasta: formatearFechaIso(domingo) };
    }

    if (preset === 'resto_mes') {
        const finMes = new Date(Date.UTC(hoy.getUTCFullYear(), hoy.getUTCMonth() + 1, 0));
        const tope = sumarDiasUtc(hoy, 30);
        const hasta = finMes.getTime() > tope.getTime() ? tope : finMes;
        return { desde: hoyIso, hasta: formatearFechaIso(hasta) };
    }

    return { desde: hoyIso, hasta: hoyIso };
}

export default (config = {}) => {
    const plantillas = Array.isArray(config.plantillas) ? config.plantillas : [];
    const modoInicialPuntual = Boolean(config.modoPuntual);
    const plantillaInicialObj = !modoInicialPuntual
        ? (plantillas.find(p => Number(p.id) === Number(config.plantillaInicial)) || plantillas[0] || null)
        : null;
    const diasBase = config.dias
        ? config.dias
        : (plantillaInicialObj ? plantillaInicialObj.dias : [1, 2, 3, 4, 5, 6]);

    return {
        equipo: Array.isArray(config.equipo) ? config.equipo : [],
        plantillas,
        hoy: config.hoy || '',
        q: '',
        filtro: 'todos',
        seleccionados: Array.isArray(config.seleccionados)
            ? [...new Set(config.seleccionados.map(Number).filter(n => n > 0))]
            : [],
        modoPuntual: modoInicialPuntual,
        plantillaId: plantillaInicialObj ? Number(plantillaInicialObj.id) : null,
        desde: config.desde || config.hoy || '',
        hasta: config.hasta || config.hoy || '',
        inicio: config.inicio !== undefined && config.inicio !== ''
            ? config.inicio
            : (plantillaInicialObj ? plantillaInicialObj.inicio : ''),
        fin: config.fin !== undefined && config.fin !== ''
            ? config.fin
            : (plantillaInicialObj ? plantillaInicialObj.fin : ''),
        dias: [...new Set(diasBase.map(Number).filter(n => n >= 1 && n <= 7))].sort((a, b) => a - b),
        omitirConflictos: config.omitirConflictos !== undefined ? Boolean(config.omitirConflictos) : true,
        periodos: [
            { id: 'hoy', etiqueta: 'Hoy' },
            { id: 'semana', etiqueta: 'Esta semana' },
            { id: 'proxima_semana', etiqueta: 'Próxima semana' },
            { id: 'resto_mes', etiqueta: 'Resto del mes' },
        ],
        get plantillaActiva() {
            if (this.modoPuntual || !this.plantillaId) return null;
            return this.plantillas.find(p => Number(p.id) === Number(this.plantillaId)) || null;
        },
        seleccionarPlantilla(plantilla) {
            if (!plantilla) return;
            this.modoPuntual = false;
            this.plantillaId = Number(plantilla.id);
            this.inicio = plantilla.inicio;
            this.fin = plantilla.fin;
            this.dias = [...new Set((plantilla.dias || []).map(Number).filter(n => n >= 1 && n <= 7))].sort((a, b) => a - b);
        },
        usarHorarioPuntual() {
            this.modoPuntual = true;
            this.plantillaId = null;
        },
        usarPlantillas() {
            this.modoPuntual = false;
            if (!this.plantillaId && this.plantillas.length) {
                this.seleccionarPlantilla(this.plantillas[0]);
            }
        },
        get sinHorarioCount() {
            return this.equipo.filter(p => Number(p.jornadas_mes || 0) === 0).length;
        },
        get visibles() {
            const termino = this.q.trim().toLowerCase();
            return this.equipo.filter(p => {
                if (this.filtro === 'sin_horario' && Number(p.jornadas_mes || 0) > 0) return false;
                if (this.filtro !== 'todos' && this.filtro !== 'sin_horario' && p.rol !== this.filtro) return false;
                if (!termino) return true;
                return String(p.nombre || '').toLowerCase().includes(termino) ||
                    String(p.rol || '').toLowerCase().includes(termino);
            });
        },
        get todosVisiblesSeleccionados() {
            if (!this.visibles.length) return false;
            return this.visibles.every(p => this.seleccionados.includes(Number(p.id)));
        },
        estaSeleccionado(id) {
            return this.seleccionados.includes(Number(id));
        },
        togglePersona(id) {
            const num = Number(id);
            if (this.seleccionados.includes(num)) {
                this.seleccionados = this.seleccionados.filter(x => x !== num);
            } else {
                this.seleccionados = [...this.seleccionados, num];
            }
        },
        seleccionarVisibles() {
            const ids = new Set(this.seleccionados);
            for (const p of this.visibles) {
                ids.add(Number(p.id));
            }
            this.seleccionados = [...ids];
        },
        deseleccionarVisibles() {
            const ocultar = new Set(this.visibles.map(p => Number(p.id)));
            this.seleccionados = this.seleccionados.filter(id => !ocultar.has(id));
        },
        limpiarSeleccion() {
            this.seleccionados = [];
        },
        aplicarPeriodo(id) {
            const rango = calcularPeriodo(id, this.hoy);
            this.desde = rango.desde;
            this.hasta = rango.hasta;
        },
        periodoActivo(id) {
            const rango = calcularPeriodo(id, this.hoy);
            return this.desde === rango.desde && this.hasta === rango.hasta;
        },
        aplicarDias(lista) {
            this.dias = [...lista].sort((a, b) => a - b);
        },
        diasCoinciden(lista) {
            if (this.dias.length !== lista.length) return false;
            const set = new Set(this.dias);
            return lista.every(d => set.has(d));
        },
        toggleDia(num) {
            const dia = Number(num);
            if (this.dias.includes(dia)) {
                this.dias = this.dias.filter(d => d !== dia);
            } else {
                this.dias = [...this.dias, dia].sort((a, b) => a - b);
            }
        },
        get resumenRango() {
            return contarDiasProgramables(this.desde, this.hasta, this.dias);
        },
        get duracion() {
            return calcularDuracionMinutos(this.inicio, this.fin);
        },
        get duracionTexto() {
            if (this.duracion.invalido) return 'Elige una hora de entrada y salida distintas.';
            const h = Math.floor(this.duracion.minutos / 60);
            const m = this.duracion.minutos % 60;
            const texto = m > 0 ? `${h} h ${m} min` : `${h} h`;
            return this.duracion.cruzaMedianoche
                ? `${texto} por jornada · turno nocturno`
                : `${texto} por jornada`;
        },
        get totalJornadas() {
            return this.seleccionados.length * this.resumenRango.diasCoincidentes;
        },
        get avisoValidacion() {
            if (!this.modoPuntual && !this.plantillaActiva) {
                return 'Crea o selecciona un horario del gimnasio (o cambia a Horario puntual).';
            }
            if (!this.seleccionados.length) return 'Selecciona al menos un colaborador.';
            if (this.duracion.invalido) return 'Indica horas de entrada y salida válidas.';
            if (this.resumenRango.rangoInvalido) return 'Revisa el rango de fechas (Hasta no puede ser anterior a Desde).';
            if (this.resumenRango.excedeLimite) return 'El rango máximo es de 31 días por vez.';
            if (!this.dias.length) return 'Activa al menos un día de trabajo.';
            if (!this.resumenRango.diasCoincidentes) return 'Ningún día marcado cae dentro del rango elegido.';
            return '';
        },
        get puedeGuardar() {
            return this.totalJornadas > 0 && !this.avisoValidacion;
        },
    };
};

export function filtroJornadas() {
    return {
        q: '',
        estado: 'todas',
        coincide(nombre, estado) {
            const termino = this.q.trim().toLowerCase();
            if (termino && !String(nombre || '').toLowerCase().includes(termino)) {
                return false;
            }
            if (this.estado === 'todas') return true;
            if (this.estado === 'pendientes') return ['ausente', 'sin salida', 'tardanza'].includes(estado);
            if (this.estado === 'programadas') return ['programada', 'trabajando'].includes(estado);
            if (this.estado === 'completadas') return ['puntual', 'justificada', 'completada', 'asistió'].includes(estado);
            return true;
        },
    };
}
