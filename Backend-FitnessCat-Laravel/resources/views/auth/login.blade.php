@extends('layouts.guest')
@section('titulo', 'Iniciar sesión')

@section('fullbleed')
<div class="flex min-h-screen w-full items-stretch gap-2 bg-background mobile:flex-col">
    {{-- Panel izquierdo: exactamente la estética de Subframe Login.tsx (sin logo ni tarjetas bento, según pediste) --}}
    <div class="flex w-1/2 flex-col items-start justify-between border-r border-solid border-surface-high bg-surface-low px-14 py-12 mobile:w-full mobile:border-r-0 mobile:px-6 mobile:py-8">
        <div class="flex w-full justify-end">
            <a href="{{ route('planes.saas') }}" class="rounded-pill bg-surface-lowest px-4 py-2 text-caption font-caption text-default-font hover:bg-surface-container">
                Ver licencias de FitnessCat
            </a>
        </div>

        <div class="my-auto flex w-full max-w-[560px] flex-col items-start gap-4">
            <h2 class="text-display-hero font-display-hero text-default-font">
                Cada rutina nace de un buen control
            </h2>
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
                        class="inline-flex size-8 items-center justify-center rounded-pill bg-surface-low text-subtext-color hover:bg-surface-container hover:text-default-font"
                        title="Cambiar tema" aria-label="Cambiar tema">
                    <x-ui.icon name="moon" class="text-[16px]" />
                </button>
            </div>
        </div>

        <div class="flex w-full max-w-[380px] flex-col items-start gap-5 self-center py-8">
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
                           class="w-full rounded-[8px] border border-solid border-surface-high bg-surface-low px-3.5 py-2.5 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3] focus:border-brand-primary">
                </div>

                <div class="flex w-full flex-col items-start gap-1.5" x-data="{ ver: false }">
                    <div class="flex w-full items-center justify-between">
                        <label for="contrasena" class="text-body-bold font-body-bold text-default-font">Contraseña</label>
                        <button type="button" @click="ver = !ver" class="text-caption font-caption text-subtext-color hover:text-default-font" x-text="ver ? 'Ocultar' : 'Mostrar'"></button>
                    </div>
                    <input id="contrasena" name="contrasena" :type="ver ? 'text' : 'password'" autocomplete="current-password" required
                           placeholder="••••••••"
                           class="w-full rounded-[8px] border border-solid border-surface-high bg-surface-low px-3.5 py-2.5 text-body font-body text-default-font outline-none placeholder:text-[#a3a3a3] focus:border-brand-primary">
                </div>

                <a href="{{ route('password.request') }}" class="text-caption font-body-bold text-brand-primary hover:underline">¿Olvidaste tu contraseña?</a>
                <label class="flex cursor-pointer items-center gap-2 text-caption font-caption text-subtext-color">
                    <input type="checkbox" name="recordar" value="1" class="size-4 rounded border-surface-high accent-brand-primary">
                    <span>Mantener sesión iniciada</span>
                </label>

                <button type="submit" :disabled="cargando"
                        class="flex h-11 w-full items-center justify-center rounded-[8px] bg-brand-primary px-5 text-body-bold font-body-bold text-on-brand-primary cursor-pointer hover:opacity-90 disabled:opacity-50">
                    <span x-text="cargando ? 'Ingresando…' : 'Iniciar sesión'">Iniciar sesión</span>
                </button>
            </form>

            <a href="{{ route('registro') }}"
               class="flex h-10 w-full items-center justify-center rounded-[8px] border border-solid border-surface-high bg-surface-low px-5 text-caption font-caption text-default-font hover:bg-surface-container">
                Registrar nueva organización (14 días gratis)
            </a>
            <a href="{{ route('registro.pendiente') }}" class="text-caption font-body-bold text-brand-primary hover:underline">Reenviar verificación de registro</a>
        </div>

        <span class="w-full text-caption font-caption text-subtext-color">
            © {{ date('Y') }} FitnessCat · Multi-sede, Caja POS y Control QR
        </span>
    </div>
</div>
@endsection
