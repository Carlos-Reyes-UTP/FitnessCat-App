@props(['icono' => 'box', 'titulo' => 'Sin registros', 'descripcion' => null])
<div {{ $attributes->merge(['class' => 'flex w-full flex-col items-center justify-center rounded-2xl bg-surface-low px-6 py-8 text-center']) }}>
    <span class="mb-2.5 grid size-10 place-items-center rounded-pill bg-surface-container text-subtext-color">
        <x-ui.icon :name="$icono" class="text-[20px]" />
    </span>
    <p class="text-body-bold font-body-bold text-default-font">{{ $titulo }}</p>
    @if ($descripcion)
        <p class="mt-1 max-w-sm text-caption font-caption text-subtext-color">{{ $descripcion }}</p>
    @endif
    @isset($accion)
        <div class="mt-4">{{ $accion }}</div>
    @endisset
</div>
