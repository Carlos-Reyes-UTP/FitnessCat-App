export default ({ endpoint }) => ({
    busqueda: '',
    sugerencias: [],
    abierto: false,
    cargando: false,
    indiceActivo: -1,
    timer: null,
    controller: null,
    camaraActiva: false,
    errorCamara: null,
    stream: null,
    rafId: null,
    detector: null,
    init() {
        if (typeof this.$nextTick === 'function') {
            this.$nextTick(() => this.$refs?.inputBusqueda?.focus?.());
        }
    },
    destroy() {
        clearTimeout(this.timer);
        this.controller?.abort();
        this.detenerCamara();
    },
    alEscribir() {
        clearTimeout(this.timer);
        this.controller?.abort();
        this.indiceActivo = -1;

        const termino = this.busqueda.trim();
        if (termino.length < 2 || termino.toUpperCase().startsWith('FITNESSCAT:')) {
            this.sugerencias = [];
            this.abierto = false;
            this.cargando = false;
            return;
        }

        this.timer = setTimeout(() => this.buscarSocios(), 250);
    },
    async buscarSocios() {
        const termino = this.busqueda.trim();
        if (termino.length < 2 || termino.toUpperCase().startsWith('FITNESSCAT:')) return;

        this.controller?.abort();
        this.controller = new AbortController();
        const { signal } = this.controller;
        this.cargando = true;

        try {
            const url = new URL(endpoint, window.location.origin);
            url.searchParams.set('q', termino);
            const response = await fetch(url, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal,
            });
            if (!response.ok) throw new Error();
            const data = await response.json();
            if (signal.aborted) return;
            this.sugerencias = Array.isArray(data.data) ? data.data.slice(0, 8) : [];
            this.abierto = this.sugerencias.length > 0;
            this.indiceActivo = -1;
        } catch (_) {
            if (!signal.aborted) {
                this.sugerencias = [];
                this.abierto = false;
            }
        } finally {
            if (!signal.aborted) this.cargando = false;
        }
    },
    mover(delta) {
        if (!this.abierto || this.sugerencias.length === 0) return;
        const total = this.sugerencias.length;
        this.indiceActivo = this.indiceActivo < 0
            ? (delta > 0 ? 0 : total - 1)
            : (this.indiceActivo + delta + total) % total;
    },
    alEnter(event) {
        if (this.abierto && this.indiceActivo >= 0 && this.sugerencias[this.indiceActivo]) {
            event.preventDefault();
            this.seleccionar(this.sugerencias[this.indiceActivo]);
        }
    },
    seleccionar(item) {
        this.busqueda = item.numero_socio || item.label || '';
        this.sugerencias = [];
        this.abierto = false;
        this.indiceActivo = -1;
        if (typeof this.$nextTick === 'function') {
            this.$nextTick(() => this.$refs?.inputBusqueda?.focus?.());
        } else {
            this.$refs?.inputBusqueda?.focus?.();
        }
    },
    cerrarSugerencias() {
        this.abierto = false;
        this.indiceActivo = -1;
    },
    async toggleCamara() {
        if (this.camaraActiva) {
            this.detenerCamara();
            return;
        }
        this.errorCamara = null;
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            this.errorCamara = 'Tu navegador no permite abrir la cámara en esta dirección (usa HTTPS o localhost).';
            return;
        }
        if (!('BarcodeDetector' in window)) {
            this.errorCamara = 'Tu navegador no soporta lectura QR por cámara. Usa Chrome/Edge o un lector USB.';
            return;
        }
        try {
            this.detector = new BarcodeDetector({ formats: ['qr_code'] });
            this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            this.camaraActiva = true;
            this.$nextTick(() => {
                const video = this.$refs.video;
                if (video) {
                    video.srcObject = this.stream;
                    video.play();
                    this.escanearFrame();
                }
            });
        } catch (_) {
            this.errorCamara = 'No se pudo acceder a la cámara. Revisa los permisos del navegador.';
            this.detenerCamara();
        }
    },
    async escanearFrame() {
        if (!this.camaraActiva) return;
        const video = this.$refs.video;
        if (video && video.readyState >= 2 && this.detector) {
            try {
                const codes = await this.detector.detect(video);
                if (codes.length > 0 && codes[0].rawValue) {
                    const codigo = codes[0].rawValue.trim();
                    this.detenerCamara();
                    this.busqueda = codigo;
                    if (this.$refs.inputBusqueda) {
                        this.$refs.inputBusqueda.value = codigo;
                    }
                    this.$refs.formAcceso.submit();
                    return;
                }
            } catch (_) {}
        }
        this.rafId = requestAnimationFrame(() => this.escanearFrame());
    },
    detenerCamara() {
        this.camaraActiva = false;
        if (this.rafId) {
            cancelAnimationFrame(this.rafId);
            this.rafId = null;
        }
        if (this.stream) {
            this.stream.getTracks().forEach(t => t.stop());
            this.stream = null;
        }
    },
});
