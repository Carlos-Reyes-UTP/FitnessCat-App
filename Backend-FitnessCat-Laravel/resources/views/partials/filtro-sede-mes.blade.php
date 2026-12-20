<search class="w-full">
    <div class="w-full rounded-card bg-surface-lowest px-4 py-3">
        <form method="get" class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2">
                <label for="filtro-sede" class="text-caption font-body-bold text-subtext-color">Sede</label>
                <select id="filtro-sede" name="sede_id" class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition">
                    @foreach ($sedes as $opcion)
                        <option value="{{ $opcion->id }}" @selected($opcion->id == $sede)>{{ $opcion->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <label for="filtro-mes" class="text-caption font-body-bold text-subtext-color">Mes</label>
                <input id="filtro-mes" class="rounded-pill border border-solid border-surface-high bg-surface-low px-3.5 py-1.5 text-caption font-caption text-default-font outline-none transition" type="month" name="mes" value="{{ $mes }}" required>
            </div>
            <button type="submit" class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-pill bg-surface-container px-4 py-1.5 text-caption font-body-bold text-default-font transition hover:bg-surface-high active:scale-[0.98]">
                <x-ui.icon name="search" class="text-[16px]" />
                <span>Consultar</span>
            </button>
            <span class="ml-auto hidden items-center gap-1.5 text-caption font-caption text-subtext-color sm:inline-flex">
                <x-ui.icon name="schedule" class="text-[16px]" />
                <span>Zona horaria: Lima</span>
            </span>
        </form>
        @if ($errors->any())
            <p role="alert" class="mt-2.5 rounded-2xl bg-error-bg px-3.5 py-2 text-caption font-body-bold text-error-text">{{ $errors->first() }}</p>
        @endif
    </div>
</search>
