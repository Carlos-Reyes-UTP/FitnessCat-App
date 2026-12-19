<form method="get" class="flex flex-wrap items-end gap-3">
    <label>Sede
        <select name="sede_id" class="rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font">
            @foreach ($sedes as $opcion)
                <option value="{{ $opcion->id }}" @selected($opcion->id == $sede)>{{ $opcion->nombre }}</option>
            @endforeach
        </select>
    </label>
    <label>Mes <input class="rounded-xl border border-surface-high bg-surface-low px-3 py-2 text-default-font" type="month" name="mes" value="{{ $mes }}" required></label>
    <x-ui.button type="submit" variant="outlined">Consultar</x-ui.button>
</form>
@if ($errors->any())
    <p role="alert" class="text-error-text">{{ $errors->first() }}</p>
@endif
