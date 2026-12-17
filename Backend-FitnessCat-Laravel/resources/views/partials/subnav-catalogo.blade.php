<div class="flex w-full flex-wrap items-center gap-2">
    <a href="{{ route('productos.index') }}"
       @class([
           'rounded-pill px-4 py-2 text-caption font-caption transition',
           'bg-brand-primary text-on-brand-primary' => request()->routeIs('productos.*'),
           'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('productos.*'),
       ])>
        Productos
    </a>
    <a href="{{ route('categorias.index') }}"
       @class([
           'rounded-pill px-4 py-2 text-caption font-caption transition',
           'bg-brand-primary text-on-brand-primary' => request()->routeIs('categorias.*'),
           'bg-surface-lowest text-subtext-color hover:bg-surface-container' => ! request()->routeIs('categorias.*'),
       ])>
        Categorías
    </a>
    <span class="flex items-center gap-1.5 rounded-pill bg-surface-lowest px-4 py-2 text-caption font-caption text-subtext-color opacity-60"
          title="Disponible próximamente">
        Existencias
        <span class="rounded-pill bg-surface-high px-1.5 py-0.5 text-[10px] font-label-medium uppercase">Pronto</span>
    </span>
</div>
