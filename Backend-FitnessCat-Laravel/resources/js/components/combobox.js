export default (config) => ({
    query: config.selected?.label || '', value: config.selected?.id || '',
    items: [], active: -1, open: false, loading: false, error: '', page: 1, more: false,
    controller: null, sequence: 0, timer: null,
    init() { this.$nextTick(() => this.mount()); },
    mount() {
        this.$refs.input.style.setProperty('anchor-name', `--${this.$id('buscador')}`);
        this.$refs.panel.style.setProperty('position-anchor', `--${this.$id('buscador')}`);
        this.onPosition = () => this.position();
        window.addEventListener('resize', this.onPosition);
        document.addEventListener('scroll', this.onPosition, true);
        this.onReset = () => this.$nextTick(() => {
            this.query = config.selected?.label || '';
            this.value = config.selected?.id || '';
            this.close();
            this.validate();
        });
        this.$refs.input.form?.addEventListener('reset', this.onReset);
        this.validate();
    },
    destroy() {
        clearTimeout(this.timer);
        this.controller?.abort();
        window.removeEventListener('resize', this.onPosition);
        document.removeEventListener('scroll', this.onPosition, true);
        this.$refs.input?.form?.removeEventListener('reset', this.onReset);
    },
    validate() {
        this.$refs.input.setCustomValidity(this.query && !this.value ? 'Selecciona un resultado de la lista.' : '');
    },
    changed() {
        this.value = '';
        this.validate();
        this.$dispatch('combobox-change', { name: config.name, item: null });
        this.controller?.abort();
        this.sequence++;
        this.items = [];
        this.active = -1;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.search(), 250);
    },
    async search(append = false) {
        clearTimeout(this.timer);
        this.controller?.abort();
        const sequence = ++this.sequence;
        this.controller = new AbortController();
        this.loading = true;
        this.error = '';
        if (!append) { this.items = []; this.active = -1; this.page = 1; }
        this.show();
        const url = new URL(config.endpoint, window.location.origin);
        Object.entries(config.params || {}).forEach(([key, value]) => {
            if (value !== null && value !== '') url.searchParams.set(key, value);
        });
        if (config.warehouseField) {
            const warehouse = this.$refs.input.form?.elements.namedItem(config.warehouseField)?.value;
            if (warehouse) url.searchParams.set('almacen_id', warehouse);
        }
        url.searchParams.set('q', this.query);
        url.searchParams.set('page', String(this.page));
        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: this.controller.signal });
            if (!response.ok) throw new Error('search');
            const data = await response.json();
            if (sequence !== this.sequence) return;
            this.items = append ? [...this.items, ...data.data] : data.data;
            this.more = Boolean(data.next_page_url);
        } catch (error) {
            if (error.name !== 'AbortError' && sequence === this.sequence) {
                this.error = 'No se pudo buscar. Inténtalo de nuevo.';
            }
        } finally {
            if (sequence === this.sequence) { this.loading = false; this.$nextTick(() => this.position()); }
        }
    },
    show() {
        this.open = true;
        this.$nextTick(() => {
            if (!this.open) return;
            const panel = this.$refs.panel;
            if ('showPopover' in panel && !panel.matches(':popover-open')) panel.showPopover();
            this.position();
        });
    },
    close() {
        this.open = false;
        this.active = -1;
        clearTimeout(this.timer);
        this.controller?.abort();
        this.sequence++;
        this.loading = false;
        const panel = this.$refs.panel;
        if ('hidePopover' in panel && panel.matches(':popover-open')) panel.hidePopover();
    },
    position() {
        if (!this.open) return;
        const rect = this.$refs.input.getBoundingClientRect();
        const panel = this.$refs.panel;
        panel.style.width = `${Math.min(rect.width, window.innerWidth - 16)}px`;
        if (CSS.supports('position-area: block-end') && CSS.supports('position-try-fallbacks: flip-block') && 'showPopover' in panel) return;
        const below = window.innerHeight - rect.bottom - 8;
        const above = rect.top - 8;
        const up = below < 200 && above > below;
        panel.style.maxHeight = `${Math.max(80, Math.min(320, up ? above : below))}px`;
        panel.style.left = `${Math.max(8, Math.min(rect.left, window.innerWidth - panel.offsetWidth - 8))}px`;
        panel.style.top = `${up ? Math.max(8, rect.top - panel.offsetHeight - 4) : rect.bottom + 4}px`;
    },
    move(step) {
        if (!this.open) { this.search(); return; }
        if (!this.items.length) return;
        this.active = Math.max(0, Math.min(this.items.length - 1, this.active + step));
        this.$nextTick(() => document.getElementById(`${this.$id('opcion')}-${this.active}`)?.scrollIntoView({ block: 'nearest' }));
    },
    choose(item) {
        this.value = item.id;
        this.query = item.label;
        this.$refs.input.value = item.label;
        this.validate();
        this.close();
        this.$refs.input.dispatchEvent(new Event('change', { bubbles: true }));
        this.$dispatch('combobox-change', { name: config.name, item });
    },
    enter(event) {
        if (event.isComposing || !this.open) return;
        event.preventDefault();
        if (this.active >= 0 && this.items[this.active]) this.choose(this.items[this.active]);
    },
    loadMore() { if (!this.loading && this.more) { this.page++; this.search(true); } },
});
