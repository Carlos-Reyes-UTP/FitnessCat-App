@props(['activo' => false, 'cantidad' => null, 'href' => null])
@php $classes = 'inline-flex min-h-9 items-center gap-2 rounded-pill border px-3 py-1.5 text-caption '.($activo ? 'border-brand-primary bg-secondary-container text-on-secondary-container' : 'border-surface-high bg-surface-low text-default-font'); @endphp
@if ($href)
    <a href="{{ $href }}" @if($activo) aria-current="true" @endif {{ $attributes->class([$classes]) }}>
        @if($activo)<span aria-hidden="true">✓</span>@endif {{ $slot }} @if($cantidad !== null)<span>{{ $cantidad }}</span>@endif
    </a>
@else
    <button type="button" aria-pressed="{{ $activo ? 'true' : 'false' }}" {{ $attributes->class([$classes]) }}>
        @if($activo)<span aria-hidden="true">✓</span>@endif {{ $slot }} @if($cantidad !== null)<span>{{ $cantidad }}</span>@endif
    </button>
@endif
