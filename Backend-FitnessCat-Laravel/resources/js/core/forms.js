const pending = new Map();

function unlock(form) {
    const state = pending.get(form);
    if (!state) return;
    for (const [button, html, minWidth] of state.buttons) {
        button.disabled = false;
        button.innerHTML = html;
        button.style.minWidth = minWidth;
        button.removeAttribute('aria-busy');
    }
    state.submitter?.remove();
    form.removeAttribute('aria-busy');
    pending.delete(form);
}

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method === 'dialog') return;
    if (form.hasAttribute('data-confirmar') && form.dataset.confirmado !== '1') return;
    if (pending.has(form)) { event.preventDefault(); return; }
    if (event.defaultPrevented) return;
    const buttons = [...form.elements].filter(el => el.matches('button[data-submit-lock]') && !el.disabled);
    if (!buttons.length) return;
    let submitter;
    if (event.submitter?.name) {
        submitter = document.createElement('input');
        submitter.type = 'hidden';
        submitter.name = event.submitter.name;
        submitter.value = event.submitter.value;
        form.appendChild(submitter);
    }
    const state = { buttons: buttons.map(button => [button, button.innerHTML, button.style.minWidth]), submitter };
    pending.set(form, state);
    form.setAttribute('aria-busy', 'true');
    for (const button of buttons) {
        const ancho = button.offsetWidth;
        if (ancho > 0) button.style.minWidth = `${ancho}px`;
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        const spinner = document.createElement('span');
        spinner.className = 'fc-spinner fc-spinner-sm';
        spinner.setAttribute('aria-hidden', 'true');
        if (button.hasAttribute('data-loading-icon-only')) {
            button.replaceChildren(spinner);
        } else {
            const texto = document.createElement('span');
            texto.textContent = button.dataset.loadingText || 'Procesando…';
            button.replaceChildren(spinner, texto);
        }
    }
    queueMicrotask(() => { if (event.defaultPrevented) unlock(form); });
});

window.addEventListener('pageshow', () => [...pending.keys()].forEach(unlock));
document.addEventListener('form-complete', event => unlock(event.target));

function validate(field) {
    if (!(field instanceof HTMLElement) || !field.matches('[data-validate]')) return;
    const message = document.getElementById(`${field.id}-error`);
    if (!message) return;
    message.textContent = field.validity.valid ? '' : field.validationMessage;
    field.setAttribute('aria-invalid', String(!field.validity.valid));
}
document.addEventListener('input', event => {
    const field = event.target;
    if (field.matches('[data-validate]')) {
        field.dataset.edited = 'true';
        if (field.validity.valid) validate(field);
    }
});
document.addEventListener('change', event => { if (event.target.validity?.valid) validate(event.target); });
document.addEventListener('focusout', event => {
    if (event.target.dataset.edited) validate(event.target);
});
let shakeScheduled = false;
document.addEventListener('invalid', (event) => {
    const field = event.target;
    validate(field);
    if (shakeScheduled || !(field instanceof HTMLElement)) return;
    shakeScheduled = true;
    queueMicrotask(() => { shakeScheduled = false; });
    if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        field.classList.remove('error-shake');
        void field.offsetWidth;
        field.classList.add('error-shake');
        field.addEventListener('animationend', () => field.classList.remove('error-shake'), { once: true });
    }
}, true);
