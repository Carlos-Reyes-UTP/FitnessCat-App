export function centimos(valor) {
    const texto = String(valor).trim().replace(',', '.');
    if (!/^\d{1,12}(\.\d{1,2})?$/.test(texto)) return 0;
    const [soles, fraccion = ''] = texto.split('.');
    return Number(soles) * 100 + Number(fraccion.padEnd(2, '0'));
}

export default () => ({
    mixto: false,
    documentoTotal: 0,
    membresia: false,
    abono: '',
    seleccionarDocumento(opcion) {
        this.membresia = opcion.value.startsWith('membresia:');
        this.documentoTotal = Number(opcion.dataset.total || 0);
        this.abono = '';
    },
    get importeCobro() {
        return this.membresia && this.abono !== '' ? centimos(this.abono) : this.documentoTotal;
    },
    metodos: ['Efectivo', 'Yape', 'Plin', 'Tarjeta', 'Transferencia'],
    partes: [{ medio: 'Efectivo', monto: '', referencia: '' }, { medio: 'Yape', monto: '', referencia: '' }],
    centimos,
    agregar() {
        const medio = this.metodos.find(m => !this.partes.some(p => p.medio === m));
        if (medio) this.partes.push({ medio, monto: '', referencia: '' });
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
