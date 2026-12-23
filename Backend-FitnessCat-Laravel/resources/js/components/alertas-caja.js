export default () => ({
    turnos: null,
    total: 0,
    timer: null,
    controller: null,
    actividad: null,
    ultimaActividad: 0,

    init() {
        this.total = Number(this.$el.dataset.total || 0);
        this.ultimaActividad = Date.now();
        this.actividad = () => {
            const reanudar = Date.now() - this.ultimaActividad >= 300000;
            this.ultimaActividad = Date.now();
            if (reanudar) this.actualizar();
        };
        for (const evento of ['pointerdown', 'keydown', 'focus']) {
            window.addEventListener(evento, this.actividad);
        }
        this.timer = setInterval(() => this.actualizar(), 60000);
    },

    destroy() {
        clearInterval(this.timer);
        this.controller?.abort();
        for (const evento of ['pointerdown', 'keydown', 'focus']) {
            window.removeEventListener(evento, this.actividad);
        }
    },

    get titulo() {
        return this.total ? 'Revisión de caja pendiente' : '';
    },

    get detalle() {
        const texto = this.total === 1 ? 'Un turno sigue abierto' : this.total + ' turnos siguen abiertos';
        return this.total ? texto + ' tras un periodo de inactividad.' : '';
    },

    fecha(id, inicial) {
        return this.turnos === null ? inicial : this.turnos[id] || '';
    },

    async actualizar() {
        // Evitar mantener indefinidamente la sesión de una terminal desatendida.
        if (document.hidden || this.controller || Date.now() - this.ultimaActividad >= 300000) return;
        const { url, org } = this.$el.dataset;
        this.controller = new AbortController();
        try {
            const respuesta = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                keepalive: true,
                signal: this.controller.signal,
            });
            if ([401, 403, 419].includes(respuesta.status)) {
                this.turnos = {};
                this.total = 0;
                this.destroy();
                return;
            }
            if (!respuesta.ok) return;
            const datos = await respuesta.json();
            if (String(datos.organizacion) !== org) {
                this.turnos = {};
                this.total = 0;
                this.destroy();
                return;
            }
            this.turnos = datos.turnos;
            this.total = Object.keys(this.turnos).length;
        } catch {
            // Conservar el último resultado hasta la siguiente consulta.
        } finally {
            this.controller = null;
        }
    },
});
