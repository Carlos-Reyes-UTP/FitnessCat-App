import { centimos } from './pagos.js';

export default ({ endpoint, turno }) => ({
    productos: [],
    carrito: [],
    q: '',
    catId: '',
    pagina: 1,
    hayMas: false,
    cargando: false,
    error: '',
    efectivoRecibido: '',
    billetesRapidos: [1000, 2000, 5000, 10000],
    controller: null,
    timer: null,
    init() { this.buscar(); },
    destroy() { clearTimeout(this.timer); this.controller?.abort(); },
    programar() {
        this.destroy();
        this.timer = setTimeout(() => this.buscar(), 250);
    },
    buscarCodigo() { if (this.q.trim()) return this.buscar(1, this.q.trim()); },
    async buscar(pagina = 1, sku = null) {
        this.destroy();
        this.controller = new AbortController();
        const { signal } = this.controller;
        this.cargando = true;
        this.error = '';
        const url = new URL(endpoint, window.location.origin);
        url.searchParams.set('turno_caja_id', turno);
        if (sku !== null) url.searchParams.set('sku', sku);
        else {
            url.searchParams.set('q', this.q);
            url.searchParams.set('page', pagina);
            if (this.catId) url.searchParams.set('categoria_id', this.catId);
        }
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (signal.aborted) return;
            if (sku !== null) {
                if (!data.data.length) this.error = 'No existe ese SKU.';
                else if (!data.data[0].stock) this.error = 'Producto agotado.';
                else {
                    this.agregar(data.data[0]);
                    this.q = '';
                    const enfocar = () => this.$refs?.inputBusqueda?.focus?.();
                    if (typeof this.$nextTick === 'function') this.$nextTick(enfocar);
                    else enfocar();
                }
                return;
            }
            this.productos = data.data;
            this.pagina = data.current_page;
            this.hayMas = Boolean(data.next_page_url);
        } catch (error) {
            if (!signal.aborted) this.error = 'No se pudo consultar el catálogo.';
        } finally {
            if (!signal.aborted) this.cargando = false;
        }
    },
    agregar(p) {
        if (p.stock <= 0) return;
        const found = this.carrito.find(i => i.id === p.id);
        if (found) {
            if (found.cantidad < p.stock) found.cantidad++;
        } else {
            this.carrito.push({ id: p.id, nombre: p.nombre, precio: p.precio, cantidad: 1, stock: p.stock });
        }
    },
    cambiar(id, delta) {
        const item = this.carrito.find(i => i.id === id);
        if (!item) return;
        item.cantidad += delta;
        if (item.cantidad <= 0) this.carrito = this.carrito.filter(i => i.id !== id);
        if (item.cantidad > item.stock) item.cantidad = item.stock;
    },
    cantidadEnCarrito(id) {
        return this.carrito.find(i => i.id === id)?.cantidad ?? 0;
    },
    quitar(id) {
        this.carrito = this.carrito.filter(i => i.id !== id);
    },
    vaciar() {
        this.carrito = [];
        this.efectivoRecibido = '';
    },
    limpiarBusqueda() {
        this.q = '';
        this.catId = '';
        this.buscar(1);
    },
    aplicarEfectivo(valorCentimos) {
        this.efectivoRecibido = (Number(valorCentimos) / 100).toFixed(2);
    },
    aplicarEfectivoExacto() {
        if (this.total > 0) {
            this.efectivoRecibido = (this.total / 100).toFixed(2);
        }
    },
    get efectivoRecibidoCentimos() {
        return centimos(this.efectivoRecibido);
    },
    get vueltoCentimos() {
        return this.total > 0 && this.efectivoRecibidoCentimos >= this.total
            ? this.efectivoRecibidoCentimos - this.total
            : 0;
    },
    get faltaEfectivoCentimos() {
        return this.efectivoRecibido !== '' && this.total > 0 && this.efectivoRecibidoCentimos < this.total
            ? this.total - this.efectivoRecibidoCentimos
            : 0;
    },
    get unidadesTotal() { return this.carrito.reduce((s, i) => s + i.cantidad, 0); },
    get total() { return this.carrito.reduce((s, i) => s + i.precio * i.cantidad, 0); },
    fmt(c) { return 'S/ ' + (c / 100).toFixed(2); },
});
