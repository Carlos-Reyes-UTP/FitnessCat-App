@extends('layouts.guest')
@section('titulo', 'Verificación pendiente')
@section('contenido')
    <h1 class="text-title-large font-title-large">Revisa tu correo</h1>
    <p class="mt-3 text-body text-subtext-color">Abre el enlace de FitnessCat y confirma tu contraseña para crear el gimnasio. Tus 14 días de prueba empezarán al verificar el correo.</p>
    <p class="mt-3 text-caption text-subtext-color">El enlace vence en {{ config('fitnesscat.verificacion_propietario_horas') }} horas. Si no lo encuentras, revisa la carpeta de spam. Puedes pedir otro después de un minuto. Usa siempre el último correo.</p>
    <form method="POST" action="{{ route('registro.reenviar') }}" class="mt-5 space-y-4">
        @csrf
        <x-ui.input name="correo" type="email" label="Correo del registro" :value="session('correo_registro')" autocomplete="email" maxlength="255" required />
        <x-ui.button type="submit" class="w-full">Reenviar enlace</x-ui.button>
    </form>
    <x-ui.button :href="route('login')" variant="ghost" class="mt-3 w-full">Volver al inicio de sesión</x-ui.button>
@endsection
