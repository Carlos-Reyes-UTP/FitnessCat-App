export default {
    modo: localStorage.getItem('fitnesscat-theme') || 'light',

    init() {
        this.aplicar();
    },

    alternar() {
        this.modo = this.esOscuroActual() ? 'light' : 'dark';
        localStorage.setItem('fitnesscat-theme', this.modo);
        this.aplicar();
    },

    esOscuroActual() {
        return this.modo === 'dark';
    },

    aplicar() {
        document.documentElement.classList.toggle('dark', this.modo === 'dark');
    },
};
