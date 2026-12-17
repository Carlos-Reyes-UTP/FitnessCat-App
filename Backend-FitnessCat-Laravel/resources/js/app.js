import { iniciarAlpine } from './core/alpine';
import { Notyf } from 'notyf';
import 'notyf/notyf.min.css';
import Swal from 'sweetalert2';

iniciarAlpine();

const notyf = new Notyf({
    duration: 4500,
    position: { x: 'right', y: 'bottom' },
    dismissible: true,
    ripple: false,
    types: [
        {
            type: 'exito',
            background: '#14532d',
            className: 'fc-toast fc-toast-exito',
            icon: { className: 'material-symbols-rounded fc-toast-icon', tagName: 'span', text: 'check_circle' },
        },
        {
            type: 'error',
            background: '#7f1d1d',
            className: 'fc-toast fc-toast-error',
            icon: { className: 'material-symbols-rounded fc-toast-icon', tagName: 'span', text: 'error' },
        },
        {
            type: 'aviso',
            background: '#78350f',
            className: 'fc-toast fc-toast-aviso',
            icon: { className: 'material-symbols-rounded fc-toast-icon', tagName: 'span', text: 'warning' },
        },
        {
            type: 'info',
            background: '#18181b',
            className: 'fc-toast fc-toast-info',
            icon: { className: 'material-symbols-rounded fc-toast-icon', tagName: 'span', text: 'info' },
        },
    ],
});

window.Swal = Swal;

window.notificar = {
    exito: (message, duration = 4500) => notyf.open({ type: 'exito', message, duration }),
    error: (message, duration = 6000) => notyf.open({ type: 'error', message, duration }),
    aviso: (message, duration = 5500) => notyf.open({ type: 'aviso', message, duration }),
    info: (message, duration = 5000) => notyf.open({ type: 'info', message, duration }),
};

window.enviarQrPorWhatsApp = async ({ qrUrl, nombre, telefono, gimnasio }) => {
    let digitos = String(telefono || '').replace(/\D/g, '');
    if (digitos.length === 9 && digitos.startsWith('9')) {
        digitos = `51${digitos}`;
    }

    const nombreCliente = nombre || 'cliente';
    const texto = `Hola ${nombreCliente}, aquí tienes tu carnet QR de acceso a ${gimnasio || 'nuestro gimnasio'}. Preséntalo en recepción al ingresar.`;
    let copiado = false;

    if (qrUrl && navigator.clipboard && typeof ClipboardItem !== 'undefined') {
        try {
            const resp = await fetch(qrUrl, { credentials: 'same-origin' });
            if (resp.ok) {
                const blob = await resp.blob();
                await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
                copiado = true;
            }
        } catch (_) {
            copiado = false;
        }
    }

    if (copiado) {
        window.notificar.exito(`QR de "${nombreCliente}" copiado en el portapapeles · pega con Ctrl+V en WhatsApp`, 8000);
    } else {
        window.notificar.aviso(`Chat de WhatsApp abierto para "${nombreCliente}" · descarga el QR para adjuntarlo`, 7000);
    }

    const url = digitos.length >= 8
        ? `https://wa.me/${digitos}?text=${encodeURIComponent(texto)}`
        : `https://wa.me/?text=${encodeURIComponent(texto)}`;

    window.open(url, '_blank', 'noopener');

    return { copiado, conNumero: digitos.length >= 8 };
};

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirmar')) {
        return;
    }
    if (form.dataset.confirmado === '1') {
        return;
    }

    event.preventDefault();

    const titulo = form.dataset.confirmarTitulo || '¿Confirmar acción?';
    const texto = form.dataset.confirmar || 'Esta acción se aplicará de inmediato.';
    const boton = form.dataset.confirmarBoton || 'Sí, continuar';

    const resultado = await Swal.fire({
        title: titulo,
        text: texto,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: boton,
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
        buttonsStyling: false,
        customClass: {
            popup: 'fc-swal-popup',
            title: 'fc-swal-title',
            htmlContainer: 'fc-swal-text',
            confirmButton: 'fc-swal-confirm',
            cancelButton: 'fc-swal-cancel',
        },
    });

    if (resultado.isConfirmed) {
        form.dataset.confirmado = '1';
        form.submit();
    }
});

let supportsDisplayTransition;
function canTransitionDisplay() {
    if (supportsDisplayTransition !== undefined) return supportsDisplayTransition;
    if (!window.CSS?.supports?.('transition-behavior', 'allow-discrete') || !document.body) {
        return false;
    }
    const probe = document.createElement('div');
    probe.style.cssText = 'transition: display 1s allow-discrete !important; display: block;';
    document.body.appendChild(probe);
    getComputedStyle(probe).display;
    probe.style.display = 'none';
    supportsDisplayTransition = getComputedStyle(probe).display === 'block';
    probe.remove();
    return supportsDisplayTransition;
}

function supportsTopLayerExit() {
    return window.CSS?.supports?.('overlay', 'auto') && canTransitionDisplay();
}

window.closeTopLayer = async (element) => {
    if (!element || !element.open) return;
    if (!supportsTopLayerExit()) {
        element.setAttribute('data-closing', '');
        const animations = element.getAnimations({ subtree: true });
        if (animations.length > 0) {
            await Promise.race([
                Promise.allSettled(animations.map((a) => a.finished)),
                new Promise((r) => setTimeout(r, 400)),
            ]);
        }
        if (!element.hasAttribute('data-closing')) return;
        element.removeAttribute('data-closing');
    }
    element.close();
};

if (!('closedBy' in HTMLDialogElement.prototype)) {
    const outside = (e, dialog) => {
        const r = dialog.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
    };
    document.addEventListener('DOMContentLoaded', () => {
        for (const dialog of document.querySelectorAll('dialog[closedby="any"]')) {
            let pressedOutside = false;
            dialog.addEventListener('pointerdown', (e) => { pressedOutside = outside(e, dialog); });
            dialog.addEventListener('pointerup', (e) => {
                if (pressedOutside && outside(e, dialog)) window.closeTopLayer(dialog);
            });
        }
    });
}
