@extends('layouts.guest')
@section('titulo', 'Iniciar sesión')

@section('fullbleed')
@include('partials.saltar-contenido')
<div class="flex min-h-screen w-full items-stretch gap-2 bg-background mobile:flex-col-reverse">
    {{-- Panel izquierdo: exactamente la estética de Subframe Login.tsx (sin logo ni tarjetas bento, según pediste) --}}
    <div class="flex w-1/2 flex-col items-start justify-between border-r border-solid border-surface-high bg-surface-low px-14 py-12 mobile:w-full mobile:border-r-0 mobile:px-6 mobile:py-8">
        <nav aria-label="Planes de FitnessCat" class="flex w-full justify-end">
            <a href="{{ route('planes.saas') }}" class="rounded-pill border border-solid border-surface-high bg-surface-lowest px-4 py-2 text-caption font-caption text-default-font hover:bg-surface-container">
                Ver planes de FitnessCat
            </a>
        </nav>

        <div class="my-auto flex w-full max-w-[560px] flex-col items-start gap-4">
            <p class="text-display-hero font-display-hero text-default-font">
                Cada rutina nace de un buen control
            </p>
            <p class="text-body-large font-body-large text-subtext-color">
                Centraliza membresías, accesos QR, tienda y horarios en una interfaz pensada para operar sin fricción.
            </p>
        </div>

        <span class="text-caption font-caption text-subtext-color">
            FitnessCat v{{ config('fitnesscat.version') }} · modalidad {{ config('fitnesscat.modalidad') }}
        </span>
    </div>

    {{-- Panel derecho: Subframe Login.tsx 1:1 --}}
    <div class="flex w-1/2 flex-col items-start justify-between bg-surface-lowest px-12 py-12 mobile:w-full mobile:flex-none mobile:px-6 mobile:py-6">
        <div class="flex w-full items-center justify-between">
            <span class="text-title-medium font-title-medium text-default-font">FitnessCat</span>
            <div class="flex items-center gap-3">
                <span class="text-caption font-caption text-subtext-color">v{{ config('fitnesscat.version') }}</span>
                <button type="button" x-data @click="$store.tema.alternar()"
                        :aria-pressed="$store.tema.esOscuroActual() ? 'true' : 'false'"
                        class="inline-flex size-8 items-center justify-center rounded-pill bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font"
                        title="Cambiar tema" aria-label="Cambiar tema">
                    <span class="material-symbols-rounded text-[16px]" aria-hidden="true" x-text="$store.tema.esOscuroActual() ? 'light_mode' : 'dark_mode'">dark_mode</span>
                </button>
            </div>
        </div>

        <main id="contenido-principal" class="flex w-full max-w-[380px] flex-col items-start gap-5 self-center py-8">
            <div class="flex w-full flex-col items-start gap-1.5">
                <h1 class="w-full text-headline-medium font-headline-medium text-default-font">Iniciar sesión</h1>
                <p class="w-full text-body font-body text-subtext-color">Bienvenido de nuevo. Ingresa tus datos para continuar.</p>
            </div>

            <x-ui.flash />

            <form method="POST" action="{{ route('login.post') }}" class="flex w-full flex-col items-start gap-4" x-data="{ cargando: false }" @submit="cargando = true">
                @csrf
                <div class="flex w-full flex-col items-start gap-1.5">
                    <label for="correo" class="w-full text-body-bold font-body-bold text-default-font">Correo electrónico</label>
                    <input id="correo" name="correo" type="email" value="{{ old('correo') }}" autocomplete="email" required autofocus
                           placeholder="nombre@tufitnessapp.com"
                           class="w-full rounded-[8px] border border-solid border-surface-high bg-surface-low px-3.5 py-2.5 text-body font-body text-default-font outline-none placeholder:text-subtext-color focus:border-brand-primary">
                </div>

                <div class="flex w-full flex-col items-start gap-1.5" x-data="{ ver: false }">
                    <label for="contrasena" class="text-body-bold font-body-bold text-default-font">Contraseña</label>
                    <div class="relative w-full">
                        <input id="contrasena" name="contrasena" :type="ver ? 'text' : 'password'" autocomplete="current-password" required
                               placeholder="••••••••"
                               class="w-full rounded-[8px] border border-solid border-surface-high bg-surface-low py-2.5 pl-3.5 pr-20 text-body font-body text-default-font outline-none placeholder:text-subtext-color focus:border-brand-primary">
                        <button type="button" @click="ver = !ver"
                                class="absolute right-1.5 top-1/2 -translate-y-1/2 inline-flex min-h-9 items-center rounded-[6px] px-2.5 text-caption font-caption text-subtext-color cursor-pointer hover:text-default-font"
                                x-text="ver ? 'Ocultar' : 'Mostrar'">Mostrar</button>
                    </div>
                </div>

                <a href="{{ route('password.request') }}" class="inline-flex min-h-8 items-center py-1 text-caption font-body-bold text-brand-primary hover:underline">¿Olvidaste tu contraseña?</a>
                <label class="flex min-h-8 cursor-pointer items-center gap-2 py-1 text-caption font-caption text-subtext-color">
                    <input type="checkbox" name="recordar" value="1" class="size-4 rounded border-surface-high accent-brand-primary">
                    <span>Mantener sesión iniciada</span>
                </label>

                <button type="submit" :disabled="cargando"
                        class="flex h-11 w-full items-center justify-center rounded-[8px] bg-brand-primary px-5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90 disabled:bg-surface-high disabled:text-subtext-color disabled:opacity-100">
                    <span x-text="cargando ? 'Ingresando…' : 'Iniciar sesión'">Iniciar sesión</span>
                </button>
            </form>

            <a href="{{ route('planes.saas') }}"
               class="flex h-10 w-full items-center justify-center rounded-[8px] border border-solid border-surface-high bg-surface-low px-5 text-caption font-caption text-default-font hover:bg-surface-container">
                Explorar planes y precios
            </a>
        </main>

        <span class="w-full text-caption font-caption text-subtext-color">
            © {{ date('Y') }} FitnessCat · Multi-sede, Caja POS y Control QR
        </span>
    </div>
</div>
@endsection
