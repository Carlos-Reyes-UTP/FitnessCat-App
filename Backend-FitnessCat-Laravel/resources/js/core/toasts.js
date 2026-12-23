export const DURACION_DEFECTO = {
    exito: 4500,
    info: 5000,
    aviso: 6500,
    error: 8000,
};

const MAX_TOASTS_VISIBLES = 4;
const MIN_REANUDAR_MS = 1200;

const ICONOS = {
    exito: 'check_circle',
    error: 'cancel',
    aviso: 'warning',
    info: 'info',
};

const ETIQUETAS = {
    exito: 'Éxito',
    error: 'Error',
    aviso: 'Aviso',
    info: 'Información',
};

export function resolverDuracionToast(type, duration) {
    if (duration === 0 || duration === Infinity) return 0;
    if (typeof duration === 'number' && Number.isFinite(duration) && duration > 0) {
        return duration;
    }
    return DURACION_DEFECTO[type] ?? DURACION_DEFECTO.info;
}

export function crearTemporizadorPausable(duracion, alTerminar, timers = {}) {
    const now = timers.now || (() => Date.now());
    const setTimer = timers.setTimeout || ((fn, ms) => globalThis.setTimeout(fn, ms));
    const clearTimer = timers.clearTimeout || ((id) => globalThis.clearTimeout(id));

    let restante = Number.isFinite(duracion) && duracion > 0 ? duracion : 0;
    let inicio = 0;
    let timerId = null;
    let cerrado = false;

    const programar = (ms) => {
        if (cerrado || ms <= 0) return;
        inicio = now();
        timerId = setTimer(() => {
            timerId = null;
            restante = 0;
            if (!cerrado) {
                cerrado = true;
                alTerminar();
            }
        }, ms);
    };

    return {
        iniciar() {
            if (cerrado || timerId !== null || restante <= 0) return;
            programar(restante);
        },
        pausar() {
            if (cerrado || timerId === null) return;
            clearTimer(timerId);
            timerId = null;
            restante = Math.max(0, restante - (now() - inicio));
        },
        reanudar(minimoMs = MIN_REANUDAR_MS) {
            if (cerrado || timerId !== null || duracion <= 0 || !Number.isFinite(duracion)) return;
            restante = Math.max(minimoMs, restante);
            programar(restante);
        },
        cancelar() {
            if (timerId !== null) {
                clearTimer(timerId);
                timerId = null;
            }
            cerrado = true;
        },
        get restante() {
            if (cerrado) return 0;
            if (timerId === null) return restante;
            return Math.max(0, restante - (now() - inicio));
        },
        get activo() {
            return timerId !== null;
        },
    };
}

if (typeof window !== 'undefined' && typeof document !== 'undefined') {
    const queue = [];
    const activeToasts = new Set();
    let origin = null;

    async function dismissToast(toast, region) {
        if (!toast || toast.hasAttribute('data-closing')) return;
        toast.setAttribute('data-closing', '');
        const entry = toast._fcToastEntry;
        if (entry) {
            entry.timer.cancelar();
            activeToasts.delete(entry);
        }

        const focused = toast.contains(document.activeElement);
        const animations = typeof toast.getAnimations === 'function' ? toast.getAnimations() : [];
        if (animations.length > 0) {
            await Promise.race([
                Promise.allSettled(animations.map(a => a.finished)),
                new Promise(r => setTimeout(r, 260)),
            ]);
        }

        toast.remove();
        if (focused) {
            const nextBtn = region.querySelector('.fc-notification:not([data-closing]) .fc-notification-close');
            (nextBtn || origin)?.focus?.();
        }
        if (!region.children.length) {
            origin = null;
            if ('hidePopover' in region) {
                try { region.hidePopover(); } catch (_) {}
            }
        }
    }

    function flush() {
        const region = document.querySelector('[data-toast-region]');
        if (!region || document.querySelector('dialog[open]')) return;

        while (queue.length) {
            const { type, message, duration } = queue.shift();
            const visibles = [...region.querySelectorAll('.fc-notification:not([data-closing])')];
            if (visibles.length >= MAX_TOASTS_VISIBLES) {
                dismissToast(visibles[0], region);
            }

            const duracionMs = resolverDuracionToast(type, duration);
            const toast = document.createElement('div');
            toast.className = `fc-notification fc-notification-${type}`;
            toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

            const icon = document.createElement('span');
            icon.className = 'material-symbols-rounded fc-notification-icon';
            icon.setAttribute('aria-hidden', 'true');
            icon.textContent = ICONOS[type] || ICONOS.info;

            const text = document.createElement('p');
            const label = ETIQUETAS[type] || ETIQUETAS.info;
            const fullText = `${label}: ${message}`;
            text.textContent = fullText;

            const close = document.createElement('button');
            close.type = 'button';
            close.className = 'fc-notification-close';
            close.setAttribute('aria-label', 'Cerrar notificación');
            const closeIcon = document.createElement('span');
            closeIcon.className = 'material-symbols-rounded text-[16px]';
            closeIcon.setAttribute('aria-hidden', 'true');
            closeIcon.textContent = 'close';
            close.appendChild(closeIcon);

            const timer = crearTemporizadorPausable(duracionMs, () => dismissToast(toast, region));
            const entry = { toast, timer, hovered: false, focused: false };
            toast._fcToastEntry = entry;
            activeToasts.add(entry);

            const syncPause = () => {
                if (entry.hovered || entry.focused || document.hidden) {
                    timer.pausar();
                } else {
                    timer.reanudar(MIN_REANUDAR_MS);
                }
            };

            toast.addEventListener('pointerenter', () => {
                entry.hovered = true;
                syncPause();
            });
            toast.addEventListener('pointerleave', () => {
                entry.hovered = false;
                syncPause();
            });
            toast.addEventListener('focusin', () => {
                entry.focused = true;
                syncPause();
            });
            toast.addEventListener('focusout', (e) => {
                if (!toast.contains(e.relatedTarget)) {
                    entry.focused = false;
                    syncPause();
                }
            });
            close.addEventListener('click', () => dismissToast(toast, region));

            toast.append(icon, text, close);
            if (duracionMs > 0) {
                const progress = document.createElement('span');
                progress.className = 'fc-toast-progress';
                progress.setAttribute('aria-hidden', 'true');
                progress.style.setProperty('--fc-toast-duration', `${duracionMs}ms`);
                toast.appendChild(progress);
            }

            if (!region.children.length) origin = document.activeElement;
            region.appendChild(toast);
            if ('showPopover' in region && !region.matches(':popover-open')) {
                try { region.showPopover(); } catch (_) {}
            }
            if (duracionMs > 0 && !document.hidden) {
                timer.iniciar();
            }

            if (typeof document.ariaNotify === 'function') {
                document.ariaNotify(fullText);
            } else {
                const live = document.querySelector('[data-toast-live]');
                if (live) live.textContent = fullText;
            }
        }
    }

    window.notificar = Object.fromEntries(
        ['exito', 'error', 'aviso', 'info'].map(type => [
            type,
            (message, duration) => {
                queue.push({ type, message, duration });
                flush();
            },
        ]),
    );

    document.addEventListener('visibilitychange', () => {
        for (const entry of activeToasts) {
            if (document.hidden) {
                entry.timer.pausar();
            } else if (!entry.hovered && !entry.focused) {
                entry.timer.reanudar(MIN_REANUDAR_MS);
            }
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-flash]').forEach(el => {
            const type = el.dataset.flash;
            if (window.notificar[type]) {
                window.notificar[type](el.textContent.trim());
            }
            el.hidden = true;
        });
        flush();
    });

    document.addEventListener('close', flush, true);
}
