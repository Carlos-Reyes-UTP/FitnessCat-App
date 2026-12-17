export default (key) => ({
    densidad: 'comodo',
    init() {
        try {
            const value = localStorage.getItem(`fc-densidad:${key}`);
            if (['compacto', 'comodo'].includes(value)) this.densidad = value;
        } catch (_) { /* Storage can be unavailable in private browsing. */ }
    },
    cambiar(value) {
        this.densidad = value;
        try { localStorage.setItem(`fc-densidad:${key}`, value); } catch (_) { /* Keep the in-memory preference. */ }
    },
});
