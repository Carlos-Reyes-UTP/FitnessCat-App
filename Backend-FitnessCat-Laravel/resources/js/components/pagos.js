export function centimos(valor) {
    const texto = String(valor).trim().replace(',', '.');
    if (!/^\d{1,12}(\.\d{1,2})?$/.test(texto)) return 0;
    const [soles, fraccion = ''] = texto.split('.');
    return Number(soles) * 100 + Number(fraccion.padEnd(2, '0'));
}

export default () => ({
    mixto: false,
    metodoUnico: 'Efectivo',
    parcial: false,
    documentoTotal: 0,
    membresia: false,
    abono: '',
    sedeId: '',
    turnoCajaId: '',
    turnos: [],
    get turnosSede() {
        return this.turnos.filter(t => String(t.sede_id) === this.sedeId);
    },
    docTitulo: '',
    docSubtitulo: '',
    seleccionarDocumento(opcion) {
        this.sedeId = opcion.dataset.sede || '';
        this.turnoCajaId = this.turnosSede.length === 1 ? String(this.turnosSede[0].id) : '';
        this.membresia = opcion.value.startsWith('membresia:');
        this.documentoTotal = Number(opcion.dataset.total || 0);
        this.parcial = false;
        this.abono = '';
        this.docTitulo = opcion.dataset?.titulo || opcion.textContent?.trim() || '';
        this.docSubtitulo = opcion.dataset?.subtitulo || '';
    },
    sincronizarDocumento(selectEl) {
        const opcion = selectEl?.selectedOptions?.[0];
        if (opcion) {
            this.seleccionarDocumento(opcion);
        }
    },
    seleccionarPorValor(selectEl, valor) {
        this.mixto = false;
        this.metodoUnico = 'Efectivo';
        this.parcial = false;
        this.abono = '';
        this.partes = [
            { medio: 'Efectivo', monto: '', referencia: '' },
            { medio: 'Yape', monto: '', referencia: '' },
        ];
        if (!selectEl) return;
        const referencia = selectEl.form?.elements.namedItem('referencia');
        if (referencia) referencia.value = '';
        selectEl.value = valor;
        this.sincronizarDocumento(selectEl);
    },
    fmt(c) {
        return 'S/ ' + (Math.max(0, Number(c) || 0) / 100).toFixed(2);
    },
    activarParcial(on) {
        this.parcial = Boolean(on);
        if (!this.parcial) {
            this.abono = '';
        }
    },
    aplicarPorcentaje(pct) {
        this.parcial = true;
        this.abono = (Math.round((this.documentoTotal * pct) / 100) / 100).toFixed(2);
    },
    get importeCobro() {
        return this.membresia && (this.parcial || this.abono !== '') ? centimos(this.abono) : this.documentoTotal;
    },
    metodos: ['Efectivo', 'Yape', 'Plin', 'Tarjeta', 'Transferencia'],
    partes: [{ medio: 'Efectivo', monto: '', referencia: '' }, { medio: 'Yape', monto: '', referencia: '' }],
    centimos,
    agregar() {
        const medio = this.metodos.find(m => !this.partes.some(p => p.medio === m));
        if (medio) this.partes.push({ medio, monto: '', referencia: '' });
    },
    dividirEquitativo(total) {
        const n = this.partes.length;
        if (total <= 0 || n === 0) return;
        const base = Math.floor(total / n);
        const resto = total - base * n;
        this.partes.forEach((parte, idx) => {
            parte.monto = ((base + (idx === 0 ? resto : 0)) / 100).toFixed(2);
        });
    },
    completarRestante(total) {
        const faltante = this.diferencia(total);
        if (faltante <= 0 || this.partes.length === 0) return;
        const target = this.partes.find(p => centimos(p.monto) === 0) || this.partes[this.partes.length - 1];
        target.monto = ((centimos(target.monto) + faltante) / 100).toFixed(2);
    },
    diferencia(total) {
        return total - this.partes.reduce((suma, p) => suma + centimos(p.monto), 0);
    },
    aviso(total) {
        if (!this.mixto) return '';
        if (new Set(this.partes.map(p => p.medio)).size !== this.partes.length) return 'Elige medios distintos.';
        const saldo = this.diferencia(total);
        if (saldo) return (saldo > 0 ? 'Falta ' : 'Exceso de ') + 'S/ ' + (Math.abs(saldo) / 100).toFixed(2);
        return this.partes.every(p => centimos(p.monto) > 0) ? '' : 'Ingresa un importe positivo por medio.';
    },
});

function normalizarBusqueda(texto) {
    return String(texto ?? '').trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
}

export function colaCobros(items = []) {
    return {
        items: Array.isArray(items) ? items : [],
        filtro: 'todos',
        q: '',
        coincide(tipo, texto) {
            if (this.filtro !== 'todos' && this.filtro !== tipo) return false;
            const termino = normalizarBusqueda(this.q);
            if (!termino) return true;
            return normalizarBusqueda(texto).includes(termino);
        },
        get visiblesCount() {
            return this.items.filter(item => this.coincide(item.tipo, item.texto)).length;
        },
        limpiar() {
            this.filtro = 'todos';
            this.q = '';
        },
    };
}

export function modalDevolucion({ turnos = [] } = {}) {
    return {
        turnos: Array.isArray(turnos) ? turnos : [],
        pagoId: '',
        sedeId: null,
        titulo: '',
        metodo: '',
        saldoCentimos: 0,
        turnoCajaId: '',
        importe: '',
        referencia: '',
        motivo: '',
        get turnosSede() {
            if (this.sedeId === null || this.sedeId === undefined) return this.turnos;
            return this.turnos.filter(t => Number(t.sede_id) === Number(this.sedeId));
        },
        get turnoUnico() {
            return this.turnosSede.length === 1 ? this.turnosSede[0] : null;
        },
        preparar(detalle = {}) {
            this.pagoId = detalle.pago_id ? String(detalle.pago_id) : '';
            this.sedeId = detalle.sede_id !== undefined && detalle.sede_id !== null ? Number(detalle.sede_id) : null;
            this.titulo = String(detalle.titulo || '');
            this.metodo = String(detalle.metodo || '');
            this.saldoCentimos = Math.max(0, Number(detalle.saldo_centimos || 0));
            this.importe = '';
            this.referencia = '';
            this.motivo = '';
            this.turnoCajaId = this.turnoUnico ? String(this.turnoUnico.id) : '';
        },
        get importeCentimos() {
            return this.importe.trim() === '' ? this.saldoCentimos : centimos(this.importe);
        },
        get avisoImporte() {
            if (this.importe.trim() === '') return '';
            const monto = centimos(this.importe);
            if (monto <= 0 || monto > this.saldoCentimos) {
                return `Ingresa un monto entre S/ 0.01 y ${this.fmt(this.saldoCentimos)}.`;
            }
            return '';
        },
        get puedeEnviar() {
            return Boolean(this.pagoId) && Boolean(this.turnoCajaId) && this.motivo.trim() !== '' && !this.avisoImporte;
        },
        fmt(c) {
            return 'S/ ' + (Math.max(0, Number(c) || 0) / 100).toFixed(2);
        },
    };
}

export function ventaMembresia({
    planes = [],
    turnos = [],
    sedeInicial = null,
    planInicial = '',
    periodosInicial = 1,
    cobrarInicial = false,
} = {}) {
    const planesLista = Array.isArray(planes) ? planes : [];
    const turnosLista = Array.isArray(turnos) ? turnos : [];
    const planDefault = planInicial !== null && planInicial !== undefined ? String(planInicial) : '';

    return {
        planes: planesLista,
        turnos: turnosLista,
        sedeId: sedeInicial !== null && sedeInicial !== undefined ? String(sedeInicial) : '',
        planId: planDefault,
        planDefaultId: planDefault,
        periodos: Math.max(1, Number(periodosInicial || 1)),
        precioOverride: '',
        cobrarAhora: Boolean(cobrarInicial),
        turnoCajaId: '',
        metodoPago: 'Efectivo',
        montoAbono: '',
        referenciaPago: '',
        mostrarAvanzado: false,
        socioPrefill: null,
        socio: null,
        resetPrefill() {
            this.socioPrefill = null;
            this.planId = this.planDefaultId;
            this.periodos = 1;
            this.cobrarAhora = false;
            this.montoAbono = '';
            this.referenciaPago = '';
            this.mostrarAvanzado = false;
        },
        prefillRenovar(detail = {}) {
            this.socioPrefill = { id: detail.socio_id, label: detail.socio_label };
            this.planId = detail.plan_id ? String(detail.plan_id) : this.planDefaultId;
            this.periodos = 1;
            this.cobrarAhora = false;
            this.montoAbono = '';
            this.referenciaPago = '';
            this.mostrarAvanzado = false;
        },
        seleccionarSocio(detail = null) {
            this.socio = detail;
            this.planId = this.planDefaultId;
            this.periodos = 1;
            this.cobrarAhora = false;
            this.montoAbono = '';
            this.referenciaPago = '';
        },
        init() {
            this.sincronizarTurno();
            this.$watch('sedeId', () => this.sincronizarTurno());
            this.$watch('cobrarAhora', (activo) => {
                if (activo) this.sincronizarTurno();
            });
        },
        sincronizarTurno() {
            const disponibles = this.turnosSede;
            if (disponibles.length === 0) {
                this.turnoCajaId = '';
                return;
            }
            const existe = disponibles.some((t) => String(t.id) === String(this.turnoCajaId));
            if (!existe) {
                this.turnoCajaId = String(disponibles[0].id);
            }
        },
        get turnosSede() {
            if (!this.sedeId) return this.turnos;
            const filtrados = this.turnos.filter((t) => Number(t.sede_id) === Number(this.sedeId));
            return filtrados.length > 0 ? filtrados : this.turnos;
        },
        get planSeleccionado() {
            const id = Number(this.planId);
            if (!id) return null;
            return this.planes.find((p) => Number(p.id) === id) || null;
        },
        get precioTotalCentimos() {
            if (String(this.precioOverride || '').trim() !== '') {
                return centimos(this.precioOverride);
            }
            if (!this.planSeleccionado) return 0;
            const unitario = Math.max(0, Number(this.planSeleccionado.precio_centimos || 0));
            const cant = Math.max(1, Number(this.periodos || 1));
            return unitario * cant;
        },
        get abonoCentimos() {
            if (!this.cobrarAhora) return 0;
            if (String(this.montoAbono || '').trim() === '') {
                return this.precioTotalCentimos;
            }
            return centimos(this.montoAbono);
        },
        get saldoRestanteCentimos() {
            return Math.max(0, this.precioTotalCentimos - this.abonoCentimos);
        },
        get avisoAbono() {
            if (!this.cobrarAhora || String(this.montoAbono || '').trim() === '') return '';
            const monto = this.abonoCentimos;
            if (monto <= 0) {
                return 'El abono debe ser mayor a S/ 0.00.';
            }
            if (this.precioTotalCentimos > 0 && monto > this.precioTotalCentimos) {
                return `El abono no puede superar ${this.fmt(this.precioTotalCentimos)}.`;
            }
            return '';
        },
        fmt(c) {
            return 'S/ ' + (Math.max(0, Number(c) || 0) / 100).toFixed(2);
        },
    };
}
