const queue = [];
let origin;

function flush() {
    const region = document.querySelector('[data-toast-region]');
    if (!region || document.querySelector('dialog[open]')) return;
    while (queue.length) {
        const { type, message } = queue.shift();
        const toast = document.createElement('div');
        toast.className = `fc-notification fc-notification-${type}`;
        const text = document.createElement('p');
        const labels = { exito: 'Éxito', error: 'Error', aviso: 'Aviso', info: 'Información' };
        text.textContent = `${labels[type]}: ${message}`;
        const close = document.createElement('button');
        close.type = 'button';
        close.textContent = '✕';
        close.setAttribute('aria-label', 'Cerrar notificación');
        if (!region.children.length) origin = document.activeElement;
        close.addEventListener('click', () => {
            const focused = toast.contains(document.activeElement);
            toast.remove();
            if (focused) (region.querySelector('button') || origin)?.focus();
            if (!region.children.length && 'hidePopover' in region) region.hidePopover();
        });
        toast.append(text, close);
        region.appendChild(toast);
        if ('showPopover' in region && !region.matches(':popover-open')) region.showPopover();
        if (typeof document.ariaNotify === 'function') document.ariaNotify(text.textContent);
        else document.querySelector('[data-toast-live]').textContent = text.textContent;
    }
}

window.notificar = Object.fromEntries(['exito', 'error', 'aviso', 'info'].map(type => [type, message => {
    queue.push({ type, message });
    flush();
}]));
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-flash]').forEach(el => {
        window.notificar[el.dataset.flash](el.textContent.trim());
        el.hidden = true;
    });
    flush();
});
document.addEventListener('close', flush, true);
