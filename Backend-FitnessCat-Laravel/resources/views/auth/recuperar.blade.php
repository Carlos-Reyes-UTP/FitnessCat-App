@extends('layouts.guest')
@section('titulo', 'Recuperar contraseña')
@section('contenido')
    <h1 class="text-title-large font-title-large">Recupera tu contraseña</h1>
    <p class="mt-2 text-body text-subtext-color">Ingresa el correo de tu cuenta de FitnessCat. El enlace estará disponible durante {{ config('auth.passwords.users.expire') }} minutos.</p>
    <form method="POST" action="{{ route('password.email') }}" class="mt-5 space-y-4">
        @csrf
        <x-ui.input name="correo" type="email" label="Correo electrónico" autocomplete="email" maxlength="255" required autofocus />
        <x-ui.button type="submit" class="w-full">Enviar enlace</x-ui.button>
    </form>
    <x-ui.button :href="route('login')" variant="ghost" class="mt-3 w-full">Volver al inicio de sesión</x-ui.button>
@endsection
