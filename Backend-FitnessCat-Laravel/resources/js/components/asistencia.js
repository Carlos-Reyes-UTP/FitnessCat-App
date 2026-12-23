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

const ETIQUETAS_DIAS = {
    1: 'Lun',
    2: 'Mar',
    3: 'Mié',
    4: 'Jue',
    5: 'Vie',
    6: 'Sáb',
    7: 'Dom',
};

const PRESETS_HORARIO_RAPIDOS = [
    { id: 'apertura', nombre: 'Turno apertura', etiqueta: 'Apertura', inicio: '06:00', fin: '14:00', dias: [1, 2, 3, 4, 5, 6] },
    { id: 'manana', nombre: 'Turno mañana', etiqueta: 'Mañana', inicio: '08:00', fin: '13:00', dias: [1, 2, 3, 4, 5, 6] },
    { id: 'tarde', nombre: 'Turno tarde', etiqueta: 'Tarde', inicio: '14:00', fin: '22:00', dias: [1, 2, 3, 4, 5, 6] },
    { id: 'completo', nombre: 'Jornada completa', etiqueta: 'Completo', inicio: '09:00', fin: '18:00', dias: [1, 2, 3, 4, 5] },
    { id: 'finde', nombre: 'Fin de semana', etiqueta: 'Fin de semana', inicio: '08:00', fin: '14:00', dias: [6, 7] },
];

const PRESETS_PLANTILLA_MODAL = [
    ...PRESETS_HORARIO_RAPIDOS,
    { id: 'noche', nombre: 'Turno noche', etiqueta: 'Noche', inicio: '18:00', fin: '23:00', dias: [1, 2, 3, 4, 5, 6] },
];

function normalizarDias(dias) {
    return [...new Set((dias || []).map(Number).filter(n => n >= 1 && n <= 7))].sort((a, b) => a - b);
}

function deduplicarNombre(base, inicio, existentes = []) {
    const ocupados = new Set(
        (existentes || [])
            .map(n => String(n || '').trim().toLowerCase())
            .filter(Boolean),
    );
    const candidatoBase = String(base || '').trim() || 'Nuevo horario';
    if (!ocupados.has(candidatoBase.toLowerCase())) {
        return candidatoBase;
    }

    if (typeof inicio === 'string' && /^\d{2}:\d{2}$/.test(inicio)) {
        const conHora = `${candidatoBase} ${inicio}`;
        if (!ocupados.has(conHora.toLowerCase())) {
            return conHora;
        }
    }

    for (let n = 2; n <= 99; n++) {
        const conIndice = `${candidatoBase} (${n})`;
        if (!ocupados.has(conIndice.toLowerCase())) {
            return conIndice;
        }
    }

    return `${candidatoBase} ${Date.now()}`;
}

export function sumarHorasReloj(inicio, horas) {
    const base = typeof inicio === 'string' && /^\d{2}:\d{2}$/.test(inicio) ? inicio : '08:00';
    const [h, m] = base.split(':').map(Number);
    const delta = Math.round(Number(horas) * 60);
    const total = (((h * 60 + m + delta) % 1440) + 1440) % 1440;
    const hf = String(Math.floor(total / 60)).padStart(2, '0');
    const mf = String(total % 60).padStart(2, '0');
    return `${hf}:${mf}`;
}

export function sugerirNombreHorario(inicio, fin, dias = [], existentes = []) {
    const diasOrdenados = normalizarDias(dias);
    const baseHora = typeof inicio === 'string' && /^\d{2}:\d{2}$/.test(inicio) ? inicio : '08:00';
    const horaInicio = Number(baseHora.split(':')[0]);
    const duracion = calcularDuracionMinutos(baseHora, fin);

    let nombreBase;
    if (diasOrdenados.length > 0 && diasOrdenados.every(d => d === 6 || d === 7)) {
        nombreBase = 'Fin de semana';
    } else if (horaInicio < 7) {
        nombreBase = 'Turno apertura';
    } else if (horaInicio < 12) {
        nombreBase = !duracion.invalido && duracion.minutos >= 420 ? 'Jornada mañana' : 'Turno mañana';
    } else if (horaInicio < 18) {
        nombreBase = 'Turno tarde';
    } else {
        nombreBase = 'Turno noche';
    }

    return deduplicarNombre(nombreBase, baseHora, existentes);
}

export function resumirDiasSemana(dias = []) {
    const ordenados = normalizarDias(dias);
    if (ordenados.length === 0) return 'Sin días';
    const clave = ordenados.join(',');
    if (clave === '1,2,3,4,5') return 'Lun a Vie';
    if (clave === '1,2,3,4,5,6') return 'Lun a Sáb';
    if (clave === '1,2,3,4,5,6,7') return 'Todos los días';
    if (clave === '6,7') return 'Sáb y Dom';
    return ordenados.map(d => ETIQUETAS_DIAS[d] || String(d)).join(', ');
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

    if (preset === 'manana') {
        const manana = formatearFechaIso(sumarDiasUtc(hoy, 1));
        return { desde: manana, hasta: manana };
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
        filtroRol: '',
        filtroArea: '',
        filtroAlcance: '',
        limiteVisible: Math.max(1, Number(config.limiteVisible || 50)),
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
        dias: normalizarDias(diasBase),
        omitirConflictos: config.omitirConflictos !== undefined ? Boolean(config.omitirConflictos) : true,
        guardarPlantilla: Boolean(config.guardarPlantilla),
        nombrePlantilla: String(config.nombrePlantilla || ''),
        nombrePlantillaManual: Boolean(config.nombrePlantilla),
        personalizadoAbierto: Boolean(config.personalizadoAbierto),
        rangoPersonalizadoAbierto: Boolean(config.rangoPersonalizadoAbierto),
        presetsWorkspace: [
            { id: 'manana', nombre: 'Mañana', rango: '06-14', inicio: '06:00', fin: '14:00' },
            { id: 'tarde', nombre: 'Tarde', rango: '14-22', inicio: '14:00', fin: '22:00' },
            { id: 'full', nombre: 'Full', rango: '08-17', inicio: '08:00', fin: '17:00' },
        ],
        presetsRapidos: PRESETS_HORARIO_RAPIDOS,
        periodos: [
            { id: 'hoy', etiqueta: 'Hoy' },
            { id: 'manana', etiqueta: 'Mañana' },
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
            this.personalizadoAbierto = false;
            this.plantillaId = Number(plantilla.id);
            this.inicio = plantilla.inicio;
            this.fin = plantilla.fin;
            this.dias = [...new Set((plantilla.dias || []).map(Number).filter(n => n >= 1 && n <= 7))].sort((a, b) => a - b);
        },
        aplicarPresetWorkspace(preset) {
            if (!preset) return;
            this.modoPuntual = true;
            this.plantillaId = null;
            this.inicio = preset.inicio;
            this.fin = preset.fin;
            this.personalizadoAbierto = false;
        },
        presetWorkspaceActivo(preset) {
            if (!preset) return false;
            return this.modoPuntual && !this.personalizadoAbierto && this.inicio === preset.inicio && this.fin === preset.fin;
        },
        activarPersonalizado() {
            this.modoPuntual = true;
            this.plantillaId = null;
            this.personalizadoAbierto = true;
            if (!this.inicio || !/^\d{2}:\d{2}$/.test(this.inicio)) {
                this.inicio = '08:00';
            }
            if (!this.fin || !/^\d{2}:\d{2}$/.test(this.fin) || this.fin === this.inicio) {
                this.fin = '17:00';
            }
        },
        editarHorasManual() {
            this.modoPuntual = true;
            this.plantillaId = null;
        },
        get etiquetaTurnoCorto() {
            if (this.duracion.invalido) return '';
            return `${this.inicio.slice(0, 2)}-${this.fin.slice(0, 2)}`;
        },
        get nombreTurnoResumen() {
            if (this.plantillaActiva) return this.plantillaActiva.nombre;
            const match = this.presetsWorkspace.find(p => this.presetWorkspaceActivo(p));
            return match ? match.nombre : 'Personalizado';
        },
        jornadaEnDia(persona, fecha) {
            return (persona && persona.jornadas_semana && persona.jornadas_semana[fecha]) || null;
        },
        rangoCompacto(jornada) {
            if (!jornada) return '';
            const fmt = (h) => {
                if (typeof h !== 'string') return '';
                return h.endsWith(':00') ? String(Number(h.slice(0, 2))) : h.replace(/^0/, '');
            };
            return `${fmt(jornada.inicio)}–${fmt(jornada.fin)}h`;
        },
        esDiaPreview(persona, dia) {
            if (!persona || !dia) return false;
            if (!this.estaSeleccionado(persona.id)) return false;
            if (this.duracion.invalido) return false;
            if (!this.dias.includes(Number(dia.iso))) return false;
            if (!this.desde || !this.hasta) return false;
            return dia.fecha >= this.desde && dia.fecha <= this.hasta;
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
        get todosSinHorarioSeleccionados() {
            const sinHorario = this.equipo.filter(p => Number(p.jornadas_mes || 0) === 0);
            if (!sinHorario.length) return false;
            return sinHorario.every(p => this.seleccionados.includes(Number(p.id)));
        },
        seleccionarSinHorario() {
            const ids = new Set(this.seleccionados);
            for (const p of this.equipo) {
                if (Number(p.jornadas_mes || 0) === 0) {
                    ids.add(Number(p.id));
                }
            }
            this.seleccionados = [...ids];
        },
        iniciales(nombre) {
            const partes = String(nombre || '').trim().split(/\s+/).filter(Boolean);
            if (!partes.length) return '?';
            if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase();
            return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
        },
        resumenDias(lista) {
            return resumirDiasSemana(lista);
        },
        aplicarDuracionPuntual(horas) {
            if (typeof this.inicio !== 'string' || !/^\d{2}:\d{2}$/.test(this.inicio)) {
                this.inicio = '08:00';
            }
            this.fin = sumarHorasReloj(this.inicio, horas);
            if (this.guardarPlantilla && !this.nombrePlantillaManual) {
                this.nombrePlantilla = sugerirNombreHorario(
                    this.inicio,
                    this.fin,
                    this.dias,
                    this.plantillas.map(p => p.nombre),
                );
            }
        },
        duracionCoincide(horas) {
            return !this.duracion.invalido && this.duracion.minutos === Number(horas) * 60;
        },
        aplicarPresetPuntual(preset) {
            if (!preset) return;
            this.modoPuntual = true;
            this.plantillaId = null;
            this.inicio = preset.inicio;
            this.fin = preset.fin;
            this.aplicarDias(preset.dias);
            if (!this.nombrePlantillaManual) {
                this.nombrePlantilla = deduplicarNombre(
                    preset.nombre,
                    preset.inicio,
                    this.plantillas.map(p => p.nombre),
                );
            }
        },
        iniciarCreacionDirecta() {
            this.usarHorarioPuntual();
            if (!this.inicio || !/^\d{2}:\d{2}$/.test(this.inicio)) {
                this.inicio = '08:00';
            }
            if (!this.fin || !/^\d{2}:\d{2}$/.test(this.fin) || this.fin === this.inicio) {
                this.fin = sumarHorasReloj(this.inicio, 6);
            }
            this.guardarPlantilla = true;
            this.alCambiarGuardarPlantilla();
        },
        alCambiarGuardarPlantilla() {
            if (this.guardarPlantilla && !this.nombrePlantilla.trim()) {
                this.nombrePlantilla = sugerirNombreHorario(
                    this.inicio || '08:00',
                    this.fin || '14:00',
                    this.dias,
                    this.plantillas.map(p => p.nombre),
                );
            }
        },
        get visibles() {
            const termino = this.q.trim().toLowerCase();
            return this.equipo.filter(p => {
                if (this.filtro === 'sin_horario' && Number(p.jornadas_mes || 0) > 0) return false;
                if (this.filtro === 'seleccionados' && !this.seleccionados.includes(Number(p.id))) return false;
                if (
                    this.filtro !== 'todos' &&
                    this.filtro !== 'sin_horario' &&
                    this.filtro !== 'seleccionados' &&
                    p.rol !== this.filtro
                ) {
                    return false;
                }
                if (this.filtroRol && p.rol !== this.filtroRol) return false;
                if (this.filtroArea && (p.area || '') !== this.filtroArea) return false;
                if (this.filtroAlcance === 'exclusivo' && p.alcance !== 'exclusivo') return false;
                if (this.filtroAlcance === 'multisede' && p.alcance !== 'multisede' && p.alcance !== 'global') return false;
                if (!termino) return true;
                return String(p.nombre || '').toLowerCase().includes(termino) ||
                    String(p.rol || '').toLowerCase().includes(termino) ||
                    String(p.area || '').toLowerCase().includes(termino);
            });
        },
        get visiblesPaginados() {
            return this.visibles.slice(0, this.limiteVisible);
        },
        get hayMasVisibles() {
            return this.visibles.length > this.limiteVisible;
        },
        get restantesVisibles() {
            return Math.max(0, this.visibles.length - this.limiteVisible);
        },
        mostrarMas() {
            this.limiteVisible += 50;
        },
        mostrarTodos() {
            this.limiteVisible = Math.max(this.visibles.length, this.limiteVisible);
        },
        get todosVisiblesSeleccionados() {
            if (!this.visibles.length) return false;
            return this.visibles.every(p => this.seleccionados.includes(Number(p.id)));
        },
        get algunosVisiblesSeleccionados() {
            if (!this.visibles.length || this.todosVisiblesSeleccionados) return false;
            return this.visibles.some(p => this.seleccionados.includes(Number(p.id)));
        },
        toggleVisibles() {
            if (this.todosVisiblesSeleccionados) {
                this.deseleccionarVisibles();
            } else {
                this.seleccionarVisibles();
            }
        },
        get tieneFiltrosActivos() {
            return Boolean(
                this.q.trim() ||
                this.filtro !== 'todos' ||
                this.filtroRol ||
                this.filtroArea ||
                this.filtroAlcance,
            );
        },
        limpiarFiltros() {
            this.q = '';
            this.filtro = 'todos';
            this.filtroRol = '';
            this.filtroArea = '';
            this.filtroAlcance = '';
            this.limiteVisible = 50;
        },
        etiquetaAlcance(p) {
            if (!p) return 'Solo esta sede';
            if (p.alcance === 'global') return 'Todas las sedes';
            if (p.alcance === 'multisede') return `${Number(p.sedes_count || 2)} sedes`;
            return 'Solo esta sede';
        },
        get superaMaximoLote() {
            return this.seleccionados.length > 200;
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
                ? `${texto} por jornada, turno nocturno`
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
            if (this.superaMaximoLote) return 'Puedes asignar hasta 200 colaboradores por lote.';
            if (this.duracion.invalido) return 'Indica horas de entrada y salida válidas.';
            if (this.modoPuntual && this.guardarPlantilla && !this.nombrePlantilla.trim()) {
                return 'Escribe un nombre para guardar este horario en la sede.';
            }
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

export function formPlantilla(config = {}) {
    const nombresOriginales = Array.isArray(config.existentes) ? config.existentes : [];
    const existentes = nombresOriginales
        .map(n => String(n || '').trim().toLowerCase())
        .filter(Boolean);

    return {
        nombre: String(config.nombre || ''),
        nombreManual: Boolean(config.nombre),
        inicio: config.inicio || '08:00',
        fin: config.fin || '14:00',
        dias: normalizarDias(config.dias || [1, 2, 3, 4, 5, 6]),
        nombresOriginales,
        existentes,
        presets: PRESETS_PLANTILLA_MODAL,
        aplicarPreset(preset) {
            if (!preset) return;
            this.inicio = preset.inicio;
            this.fin = preset.fin;
            this.dias = normalizarDias(preset.dias);
            const sugerido = preset.nombre && !this.existentes.includes(String(preset.nombre).trim().toLowerCase())
                ? String(preset.nombre).trim()
                : sugerirNombreHorario(preset.inicio, preset.fin, preset.dias, this.nombresOriginales);
            this.nombre = sugerido;
            this.nombreManual = false;
        },
        presetActivo(preset) {
            if (!preset) return false;
            return this.inicio === preset.inicio && this.fin === preset.fin && this.diasCoinciden(preset.dias);
        },
        aplicarDuracion(horas) {
            if (typeof this.inicio !== 'string' || !/^\d{2}:\d{2}$/.test(this.inicio)) {
                this.inicio = '08:00';
            }
            this.fin = sumarHorasReloj(this.inicio, horas);
            if (!this.nombreManual) {
                this.nombre = sugerirNombreHorario(this.inicio, this.fin, this.dias, this.nombresOriginales);
            }
        },
        duracionCoincide(horas) {
            return !this.duracion.invalido && this.duracion.minutos === Number(horas) * 60;
        },
        aplicarDias(lista) {
            this.dias = normalizarDias(lista);
        },
        diasCoinciden(lista) {
            const target = normalizarDias(lista);
            if (this.dias.length !== target.length) return false;
            const set = new Set(this.dias);
            return target.every(d => set.has(d));
        },
        toggleDia(num) {
            const dia = Number(num);
            if (this.dias.includes(dia)) {
                this.dias = this.dias.filter(d => d !== dia);
            } else {
                this.dias = [...this.dias, dia].sort((a, b) => a - b);
            }
        },
        get resumenDias() {
            return resumirDiasSemana(this.dias);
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
                ? `${texto}, turno nocturno`
                : `${texto}`;
        },
        get nombreDuplicado() {
            const limpio = this.nombre.trim().toLowerCase();
            return limpio !== '' && this.existentes.includes(limpio);
        },
        get puedeGuardar() {
            return this.nombre.trim() !== '' && !this.nombreDuplicado && !this.duracion.invalido && this.dias.length > 0;
        },
    };
}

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
            if (this.estado === 'sin_salida') return estado === 'sin salida';
            if (this.estado === 'pendientes') return ['ausente', 'sin salida'].includes(estado);
            if (this.estado === 'programadas') return ['programada', 'trabajando'].includes(estado);
            if (this.estado === 'completadas') return ['puntual', 'tardanza', 'justificada', 'completada', 'asistió'].includes(estado);
            return true;
        },
    };
}

export function calendarioHorarios(config = {}) {
    const equipo = Array.isArray(config.equipo) ? config.equipo : [];
    const plantillas = Array.isArray(config.plantillas) ? config.plantillas : [];
    const hoy = config.hoy || '';
    const semanaInicio = config.semanaInicio || hoy;
    const semanaFin = config.semanaFin || hoy;
    const semanaDias = Array.isArray(config.semanaDias) ? config.semanaDias : [];
    const viernesSemana = config.viernesSemana || hoy;

    return {
        equipo,
        plantillas,
        hoy,
        semanaInicio,
        semanaFin,
        semanaDias,
        viernesSemana,
        q: '',
        filtro: 'todos',
        filtroRol: '',
        diaMovil: (semanaDias.find(d => d.es_hoy) || semanaDias.find(d => !d.es_pasado) || semanaDias[0] || {}).fecha || hoy,
        get diaMovilInfo() {
            return this.semanaDias.find(d => d.fecha === this.diaMovil) || null;
        },
        get agendaDia() {
            const fecha = this.diaMovil;
            return [...this.visibles].sort((a, b) => {
                const ja = this.jornadaEnDia(a, fecha);
                const jb = this.jornadaEnDia(b, fecha);
                if (ja && !jb) return -1;
                if (!ja && jb) return 1;
                if (ja && jb && ja.inicio !== jb.inicio) return ja.inicio < jb.inicio ? -1 : 1;
                return String(a.nombre || '').localeCompare(String(b.nombre || ''));
            });
        },
        minutosPersona(persona) {
            if (!persona || !persona.jornadas_semana) return 0;
            let total = 0;
            for (const j of Object.values(persona.jornadas_semana)) {
                if (!j || j.otra_sede) continue;
                const dur = calcularDuracionMinutos(j.inicio, j.fin);
                if (!dur.invalido) total += dur.minutos;
            }
            return total;
        },
        get minutosSemana() {
            return this.equipo.reduce((acc, p) => acc + this.minutosPersona(p), 0);
        },
        get minutosVisibles() {
            return this.visibles.reduce((acc, p) => acc + this.minutosPersona(p), 0);
        },
        get turnosSemana() {
            let total = 0;
            for (const p of this.equipo) {
                for (const j of Object.values(p.jornadas_semana || {})) {
                    if (j && !j.otra_sede) total++;
                }
            }
            return total;
        },
        get conFijoCount() {
            return this.equipo.filter(p => p.horario_fijo).length;
        },
        get semanaContieneHoy() {
            return this.semanaDias.some(d => d.es_hoy);
        },
        get turnosHoy() {
            return this.equipo.filter(p => {
                const j = this.jornadaEnDia(p, this.hoy);
                return j && !j.otra_sede;
            }).length;
        },
        minutosEnFecha(fecha) {
            let total = 0;
            for (const p of this.visibles) {
                const j = this.jornadaEnDia(p, fecha);
                if (!j || j.otra_sede) continue;
                const dur = calcularDuracionMinutos(j.inicio, j.fin);
                if (!dur.invalido) total += dur.minutos;
            }
            return total;
        },
        formatearHoras(minutos) {
            const total = Number(minutos) || 0;
            if (total === 0) return '0 h';
            const h = Math.floor(total / 60);
            const m = total % 60;
            return m > 0 ? `${h} h ${m} min` : `${h} h`;
        },
        etiquetaJornada(jornada) {
            if (!jornada) return '';
            if (jornada.otra_sede) return `${jornada.etiqueta} · Otra sede`;
            if (jornada.es_excepcion) return `${jornada.etiqueta} · Cambio`;
            return jornada.etiqueta;
        },
        turno: {
            tipoModal: 'nuevo',
            personalId: null,
            nombre: '',
            fecha: '',
            iso: 1,
            diaLabel: '',
            jornadaId: null,
            inicio: '06:00',
            fin: '14:00',
            etiqueta: 'Mañana',
            plantillaId: null,
            repetir: false,
            alcance: 'dia',
            dias: [1, 2, 3, 4, 5],
            esFijo: false,
            esExcepcion: false,
            tieneFijo: false,
            otraSede: false,
            cancelable: true,
            cancelarUrl: '',
            diaInicio: '06:00',
            diaFin: '14:00',
            fijoInicio: '06:00',
            fijoFin: '14:00',
            fijoDias: [1, 2, 3, 4, 5],
        },
        get sinHorarioCount() {
            return this.equipo.filter(p => Number(p.jornadas_mes || 0) === 0 && !p.horario_fijo).length;
        },
        get visibles() {
            const termino = this.q.trim().toLowerCase();
            return this.equipo.filter(p => {
                if (this.filtro === 'sin_horario' && (Number(p.jornadas_mes || 0) > 0 || p.horario_fijo)) return false;
                if (this.filtroRol && p.rol !== this.filtroRol) return false;
                if (!termino) return true;
                return String(p.nombre || '').toLowerCase().includes(termino) ||
                    String(p.rol || '').toLowerCase().includes(termino) ||
                    String(p.area || '').toLowerCase().includes(termino);
            });
        },
        get esGuardadoFijo() {
            return this.turno.tipoModal === 'fijo_persona'
                || (this.turno.tipoModal === 'nuevo' && this.turno.repetir)
                || (this.turno.tipoModal === 'editar' && this.turno.esFijo && this.turno.alcance === 'fijo');
        },
        get tituloTurnoModal() {
            if (this.turno.tipoModal === 'fijo_persona') {
                return this.turno.tieneFijo ? 'Editar horario fijo' : 'Configurar horario fijo';
            }
            if (this.turno.tipoModal === 'editar') {
                return 'Editar turno';
            }
            return 'Nuevo turno';
        },
        get duracionTurno() {
            return calcularDuracionMinutos(this.turno.inicio, this.turno.fin);
        },
        get duracionTurnoTexto() {
            if (this.duracionTurno.invalido) return 'Elige horas distintas';
            const h = Math.floor(this.duracionTurno.minutos / 60);
            const m = this.duracionTurno.minutos % 60;
            const base = m > 0 ? `${h} h ${m} min` : `${h} h`;
            return this.duracionTurno.cruzaMedianoche ? `${base} · nocturno` : base;
        },
        diaEsPasadoEnSemana(iso) {
            const encontrado = this.semanaDias.find(d => Number(d.iso) === Number(iso));
            return Boolean(encontrado && encontrado.es_pasado);
        },
        diaDeshabilitado(iso) {
            return !this.esGuardadoFijo && this.turno.tipoModal === 'nuevo' && this.diaEsPasadoEnSemana(iso);
        },
        get diasEfectivos() {
            if (this.esGuardadoFijo) {
                return normalizarDias(this.turno.dias);
            }
            if (this.turno.tipoModal === 'nuevo') {
                return normalizarDias(this.turno.dias).filter(d => !this.diaEsPasadoEnSemana(d));
            }
            return [Number(this.turno.iso)];
        },
        get desdeEnvio() {
            if (!this.esGuardadoFijo && this.turno.tipoModal === 'nuevo' && this.diasEfectivos.length > 1) {
                return this.semanaInicio < this.hoy ? this.hoy : this.semanaInicio;
            }
            return this.turno.fecha;
        },
        get hastaEnvio() {
            if (!this.esGuardadoFijo && this.turno.tipoModal === 'nuevo' && this.diasEfectivos.length > 1) {
                return this.semanaFin;
            }
            return this.turno.fecha;
        },
        get resumenProgramacion() {
            if (this.esGuardadoFijo) {
                return `Horario fijo permanente · Todos los ${resumirDiasSemana(this.turno.dias)}`;
            }
            if (this.diasEfectivos.length <= 1) {
                return `Solo el ${this.turno.diaLabel} (no se repite)`;
            }
            return `Solo esta semana · ${this.diasEfectivos.length} turnos (${resumirDiasSemana(this.diasEfectivos)})`;
        },
        get textoBotonGuardarTurno() {
            if (this.esGuardadoFijo) return 'Guardar horario fijo';
            if (this.turno.tipoModal === 'editar') return 'Guardar cambios';
            if (this.diasEfectivos.length > 1) return `Guardar ${this.diasEfectivos.length} turnos`;
            return 'Guardar turno';
        },
        get puedeGuardarTurno() {
            return !this.duracionTurno.invalido && this.diasEfectivos.length > 0;
        },
        horasSemana(persona) {
            const totalMin = this.minutosPersona(persona);
            if (totalMin === 0) return '0 h';
            const h = Math.floor(totalMin / 60);
            const m = totalMin % 60;
            return m > 0 ? `${h}h ${m}m` : `${h} h`;
        },
        turnosEnFecha(fecha) {
            let count = 0;
            for (const p of this.visibles) {
                if (this.jornadaEnDia(p, fecha)) count++;
            }
            return count;
        },
        iniciales(nombre) {
            const partes = String(nombre || '').trim().split(/\s+/).filter(Boolean);
            if (!partes.length) return '?';
            if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase();
            return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
        },
        jornadaEnDia(persona, fecha) {
            return (persona && persona.jornadas_semana && persona.jornadas_semana[fecha]) || null;
        },
        rangoCompacto(jornada) {
            if (!jornada) return '';
            const fmt = (h) => {
                if (typeof h !== 'string') return '';
                return h.endsWith(':00') ? String(Number(h.slice(0, 2))) : h.replace(/^0/, '');
            };
            return `${fmt(jornada.inicio)}–${fmt(jornada.fin)}h`;
        },
        rangoSuave(jornada) {
            if (!jornada) return '';
            const limpiar = (h) => typeof h === 'string' ? h.replace(/^0(\d:)/, '$1') : '';
            return `${limpiar(jornada.inicio)} – ${limpiar(jornada.fin)}`;
        },
        claseTurno(jornada) {
            if (!jornada) return 'bg-surface-container/75 text-default-font';
            if (jornada.otra_sede) {
                return 'bg-surface-container/55 text-subtext-color opacity-75';
            }
            if (jornada.tipo === 'manana') {
                return 'bg-secondary-container/85 text-on-secondary-container dark:bg-secondary-container';
            }
            if (jornada.tipo === 'tarde') {
                return 'bg-alert-bg text-alert-text';
            }
            if (jornada.tipo === 'full') {
                return 'bg-success-bg text-success-text';
            }
            return 'bg-surface-container/75 text-default-font dark:bg-surface-container';
        },
        abrirNuevoTurno(persona, dia) {
            if (!persona || !dia) return;
            const iso = Number(dia.iso);
            this.turno = {
                tipoModal: 'nuevo',
                personalId: persona.id,
                nombre: persona.nombre,
                fecha: dia.fecha,
                iso,
                diaLabel: `${dia.etiqueta} ${dia.dia}`,
                jornadaId: null,
                inicio: '06:00',
                fin: '14:00',
                etiqueta: 'Mañana',
                plantillaId: null,
                repetir: false,
                alcance: 'dia',
                dias: [iso],
                esFijo: false,
                esExcepcion: false,
                tieneFijo: Boolean(persona.horario_fijo),
                otraSede: false,
                cancelable: true,
                cancelarUrl: '',
                diaInicio: '06:00',
                diaFin: '14:00',
                fijoInicio: '06:00',
                fijoFin: '14:00',
                fijoDias: [iso],
            };
            this.$dispatch('abrir-modal', 'turno-modal');
        },
        abrirFijoPersona(persona) {
            if (!persona) return;
            const fijo = persona.horario_fijo || null;
            const inicio = fijo ? fijo.inicio : '06:00';
            const fin = fijo ? fijo.fin : '14:00';
            const dias = fijo && Array.isArray(fijo.dias) && fijo.dias.length ? [...fijo.dias] : [1, 2, 3, 4, 5];
            this.turno = {
                tipoModal: 'fijo_persona',
                personalId: persona.id,
                nombre: persona.nombre,
                fecha: this.hoy,
                iso: 1,
                diaLabel: 'Horario fijo semanal',
                jornadaId: null,
                inicio,
                fin,
                etiqueta: fijo ? fijo.etiqueta : 'Mañana',
                plantillaId: null,
                repetir: true,
                alcance: 'fijo',
                dias,
                esFijo: Boolean(fijo),
                esExcepcion: false,
                tieneFijo: Boolean(fijo),
                otraSede: false,
                cancelable: true,
                cancelarUrl: '',
                diaInicio: inicio,
                diaFin: fin,
                fijoInicio: inicio,
                fijoFin: fin,
                fijoDias: [...dias],
            };
            this.$dispatch('abrir-modal', 'turno-modal');
        },
        abrirEditarTurno(persona, dia, jornada) {
            if (!persona || !dia || !jornada) return;
            const fijo = persona.horario_fijo || null;
            const diaInicio = jornada.inicio;
            const diaFin = jornada.fin;
            const fijoInicio = fijo ? fijo.inicio : jornada.inicio;
            const fijoFin = fijo ? fijo.fin : jornada.fin;
            const fijoDias = fijo && Array.isArray(fijo.dias) && fijo.dias.length ? [...fijo.dias] : [1, 2, 3, 4, 5];
            this.turno = {
                tipoModal: 'editar',
                personalId: persona.id,
                nombre: persona.nombre,
                fecha: dia.fecha,
                iso: Number(dia.iso),
                diaLabel: `${dia.etiqueta} ${dia.dia}`,
                jornadaId: jornada.id,
                inicio: diaInicio,
                fin: diaFin,
                etiqueta: jornada.etiqueta || 'Turno',
                plantillaId: null,
                repetir: false,
                alcance: 'dia',
                dias: [...fijoDias],
                esFijo: Boolean(jornada.es_fijo),
                esExcepcion: Boolean(jornada.es_excepcion),
                tieneFijo: Boolean(fijo),
                otraSede: Boolean(jornada.otra_sede),
                cancelable: Boolean(jornada.cancelable),
                cancelarUrl: jornada.cancelar_url || '',
                diaInicio,
                diaFin,
                fijoInicio,
                fijoFin,
                fijoDias: [...fijoDias],
            };
            this.$dispatch('abrir-modal', 'turno-modal');
        },
        cambiarAlcance(nuevo) {
            if (this.turno.alcance === nuevo) return;
            if (this.turno.alcance === 'dia') {
                this.turno.diaInicio = this.turno.inicio;
                this.turno.diaFin = this.turno.fin;
            } else {
                this.turno.fijoInicio = this.turno.inicio;
                this.turno.fijoFin = this.turno.fin;
                this.turno.fijoDias = [...this.turno.dias];
            }
            this.turno.alcance = nuevo;
            this.turno.plantillaId = null;
            if (nuevo === 'dia') {
                this.turno.inicio = this.turno.diaInicio;
                this.turno.fin = this.turno.diaFin;
            } else {
                this.turno.inicio = this.turno.fijoInicio;
                this.turno.fin = this.turno.fijoFin;
                this.turno.dias = [...this.turno.fijoDias];
            }
        },
        elegirPresetTurno(inicio, fin, plantillaId = null) {
            this.turno.inicio = inicio;
            this.turno.fin = fin;
            this.turno.plantillaId = plantillaId;
        },
        presetTurnoActivo(inicio, fin) {
            return this.turno.inicio === inicio && this.turno.fin === fin;
        },
        toggleDiaTurno(num) {
            const d = Number(num);
            if (this.diaDeshabilitado(d)) return;
            if (this.turno.dias.includes(d)) {
                if (this.turno.dias.length === 1) return;
                this.turno.dias = this.turno.dias.filter(x => x !== d);
            } else {
                this.turno.dias = [...this.turno.dias, d].sort((a, b) => a - b);
            }
        },
        aplicarDiasTurno(lista) {
            if (!this.esGuardadoFijo && this.turno.tipoModal === 'nuevo') {
                const filtrados = normalizarDias(lista).filter(d => !this.diaEsPasadoEnSemana(d));
                this.turno.dias = filtrados.length ? filtrados : [Number(this.turno.iso)];
                return;
            }
            this.turno.dias = [...lista].sort((a, b) => a - b);
        },
        diasTurnoCoinciden(lista) {
            const comparacion = (!this.esGuardadoFijo && this.turno.tipoModal === 'nuevo')
                ? this.diasEfectivos
                : this.turno.dias;
            return comparacion.length === lista.length && lista.every(d => comparacion.includes(d));
        },
    };
}
