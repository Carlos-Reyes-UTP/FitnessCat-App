import Alpine from 'alpinejs';
import temaStore from '../stores/tema';
import paletaBusqueda from '../components/paleta';

// Sin CDN: Alpine va empaquetado para que funcione offline (modalidad local).
window.Alpine = Alpine;

Alpine.store('tema', temaStore);
Alpine.data('paletaBusqueda', paletaBusqueda);

export function iniciarAlpine() {
    Alpine.start();
}
