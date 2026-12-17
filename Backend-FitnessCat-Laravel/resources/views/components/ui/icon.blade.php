@props(['name', 'class' => ''])

@php
    $glyph = \App\Support\Iconos::glifo($name);
@endphp

<span {{ $attributes->merge(['class' => "material-symbols-rounded {$class}", 'aria-hidden' => 'true']) }}>{{ $glyph }}</span>
