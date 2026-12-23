import accesoScanner from '../components/acceso';
import horarioMasivo, { calendarioHorarios, filtroJornadas, formPlantilla } from '../components/asistencia';
import mediosPago, { colaCobros, modalDevolucion, ventaMembresia } from '../components/pagos';
import posCatalogo from '../components/pos';
import Alpine from 'alpinejs';
import temaStore from '../stores/tema';
import paletaBusqueda from '../components/paleta';
import comboboxRemoto from '../components/combobox';
import tablaDensidad from '../components/table';
import alertasCaja from '../components/alertas-caja';

// Sin CDN: Alpine va empaquetado para que funcione offline (modalidad local).
window.Alpine = Alpine;

Alpine.store('tema', temaStore);
Alpine.data('paletaBusqueda', paletaBusqueda);
Alpine.data('comboboxRemoto', comboboxRemoto);
Alpine.data('mediosPago', mediosPago);
Alpine.data('colaCobros', colaCobros);
Alpine.data('modalDevolucion', modalDevolucion);
Alpine.data('ventaMembresia', ventaMembresia);
Alpine.data('posCatalogo', posCatalogo);
Alpine.data('tablaDensidad', tablaDensidad);
Alpine.data('accesoScanner', accesoScanner);
Alpine.data('horarioMasivo', horarioMasivo);
Alpine.data('calendarioHorarios', calendarioHorarios);
Alpine.data('formPlantilla', formPlantilla);
Alpine.data('filtroJornadas', filtroJornadas);
Alpine.data('alertasCaja', alertasCaja);

export function iniciarAlpine() {
    Alpine.start();
}
