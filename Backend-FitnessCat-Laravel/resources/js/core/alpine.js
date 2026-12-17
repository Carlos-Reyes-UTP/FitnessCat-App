import posCatalogo from '../components/pos';
import Alpine from 'alpinejs';
import temaStore from '../stores/tema';
import paletaBusqueda from '../components/paleta';
import comboboxRemoto from '../components/combobox';
import tablaDensidad from '../components/table';

// Sin CDN: Alpine va empaquetado para que funcione offline (modalidad local).
window.Alpine = Alpine;

Alpine.store('tema', temaStore);
Alpine.data('paletaBusqueda', paletaBusqueda);
Alpine.data('comboboxRemoto', comboboxRemoto);
Alpine.data('posCatalogo', posCatalogo);
Alpine.data('tablaDensidad', tablaDensidad);

export function iniciarAlpine() {
    Alpine.start();
}
