function normalizar(texto) {
    return (texto || '')
        .toString()
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
}

export default function paletaBusqueda(destinos = [], buscarSocios = false, urlSocios = '') {
    return {
        abierto: false,
        consulta: '',
        indice: 0,
        cargando: false,
        destinos,
        socios: [],
        buscarSocios,
        urlSocios,
        controlador: null,

        get lista() {
            const consulta = normalizar(this.consulta.trim());
            const vistas = consulta === ''
                ? this.destinos
                : this.destinos.filter((destino) => normalizar(`${destino.titulo} ${destino.grupo}`).includes(consulta));

            return [...this.socios, ...vistas];
        },

        abrir() {
            this.abierto = true;
            this.consulta = '';
            this.socios = [];
            this.indice = 0;
            this.$nextTick(() => this.$refs.campo?.focus());
        },

        cerrar() {
            this.abierto = false;
        },

        alternar() {
            if (this.abierto) {
                this.cerrar();
            } else {
                this.abrir();
            }
        },

        mover(paso) {
            const total = this.lista.length;

            if (total === 0) {
                return;
            }

            this.indice = (this.indice + paso + total) % total;
        },

        ir(posicion = null) {
            const destino = this.lista[posicion ?? this.indice];

            if (destino) {
                window.location.href = destino.url;
            }
        },

        async buscar() {
            this.indice = 0;
            const consulta = this.consulta.trim();

            if (! this.buscarSocios || ! this.urlSocios || consulta.length < 2) {
                this.socios = [];
                return;
            }

            this.controlador?.abort();
            this.controlador = new AbortController();
            this.cargando = true;

            try {
                const respuesta = await fetch(`${this.urlSocios}?q=${encodeURIComponent(consulta)}`, {
                    headers: { Accept: 'application/json' },
                    signal: this.controlador.signal,
                });

                if (! respuesta.ok) {
                    this.socios = [];
                    return;
                }

                const datos = await respuesta.json();

                this.socios = datos.map((socio) => ({
                    titulo: socio.nombre,
                    grupo: `Socio N° ${socio.numero}`,
                    glifo: 'person',
                    url: socio.url,
                }));
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.socios = [];
                }
            } finally {
                this.cargando = false;
            }
        },
    };
}
