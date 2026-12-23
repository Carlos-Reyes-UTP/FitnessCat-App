@props(['activo' => false, 'cantidad' => null, 'href' => null])
@php $classes = 'fc-chip inline-flex min-h-9 cursor-pointer items-center gap-2 rounded-pill border px-3 py-1.5 text-caption transition-[background-color,border-color,color,transform] duration-[160ms] ease-[var(--fc-spring)] active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100 '.($activo ? 'border-brand-primary bg-secondary-container text-on-secondary-container' : 'border-transparent bg-surface-low text-default-font'); @endphp
@if ($href)
    <a href="{{ $href }}" @if($activo) aria-current="true" @endif {{ $attributes->class([$classes]) }}>
        @if($activo)<span aria-hidden="true">✓</span>@endif {{ $slot }} @if($cantidad !== null)<span>{{ $cantidad }}</span>@endif
    </a>
@else
    <button type="button" aria-pressed="{{ $activo ? 'true' : 'false' }}" {{ $attributes->class([$classes]) }}>
        @if($activo)<span aria-hidden="true">✓</span>@endif {{ $slot }} @if($cantidad !== null)<span>{{ $cantidad }}</span>@endif
    </button>
@endif
