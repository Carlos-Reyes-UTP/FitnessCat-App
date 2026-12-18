@extends('layouts.guest')
@section('titulo', 'Registrar gimnasio')
@section('ancho', 'max-w-xl')

@section('contenido')
    <div x-data="{ paso: 1 }">
        <div class="mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-title-large font-title-large text-default-font">Crea tu organización</h1>
                <p class="mt-0.5 text-caption font-caption text-subtext-color">Paso <span x-text="paso"></span> de 2 · Tus 14 días de prueba empiezan al verificar tu correo.</p>
            </div>
            <div class="flex gap-1.5">
                <span :class="paso >= 1 ? 'bg-brand-primary' : 'bg-surface-container'" class="h-1.5 w-8 rounded-pill transition"></span>
                <span :class="paso >= 2 ? 'bg-brand-primary' : 'bg-surface-container'" class="h-1.5 w-8 rounded-pill transition"></span>
            </div>
        </div>

        <form method="POST" action="{{ route('registro.post') }}" class="space-y-4">
            @csrf

            <div x-show="paso === 1" class="space-y-4">
                <x-ui.input name="nombre" label="Tu nombre completo" required placeholder="Ej. Carla Mendoza" />
                <x-ui.input name="correo" label="Correo electrónico" type="email" required placeholder="carla@gimnasio.com" />
                <x-ui.input name="contrasena" label="Contraseña" type="password" required
                            hint="Mínimo 8 caracteres, mayúsculas, minúsculas, números y símbolo." />
                <x-ui.input name="contrasena_confirmation" label="Confirmar contraseña" type="password" required />

                <div class="flex justify-end pt-2">
                    <x-ui.button type="button" @click="paso = 2">
                        <span>Continuar</span>
                        <x-ui.icon name="arrow_right" class="text-[16px]" />
                    </x-ui.button>
                </div>
            </div>

            <div x-show="paso === 2" x-cloak class="space-y-4">
                <x-ui.input name="organizacion_nombre" label="Nombre del gimnasio" required placeholder="Ej. IronCat Gym" />
                <x-ui.input name="organizacion_identificador" label="Nombre corto del gimnasio" required
                            placeholder="ironcat-gym" hint="Solo letras, números y guiones (sin espacios)." />

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <x-ui.input name="sede_nombre" label="Primera sede" required value="Sede Principal" />
                    </div>
                    <x-ui.input name="sede_codigo" label="Código" required value="CEN" maxlength="20" />
                </div>

                @if ($ofertas->isNotEmpty())
                    <div>
                        <label for="oferta_id" class="mb-1.5 block text-body-bold font-body-bold text-default-font">Licencia de prueba (14 días)</label>
                        <select id="oferta_id" name="oferta_id"
                                class="w-full rounded-2xl border border-solid border-surface-high bg-surface-low px-4 py-2.5 text-body font-body text-default-font outline-none transition">
                            @foreach ($ofertas as $o)
                                <option value="{{ $o->id }}" @selected((int) old('oferta_id', $ofertaSeleccionadaId) === (int) $o->id)>
                                    {{ strtoupper($o->modalidad) }} · {{ $o->nombre }} ({{ \App\Support\Dinero::formato((int) $o->mensualidad_centimos) }}/mes)
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="flex items-center justify-between pt-2">
                    <x-ui.button type="button" variant="ghost" @click="paso = 1">
                        <x-ui.icon name="arrow_left" class="text-[16px]" />
                        <span>Atrás</span>
                    </x-ui.button>
                    <x-ui.button type="submit">Enviar verificación</x-ui.button>
                </div>
            </div>
        </form>

        <p class="mt-6 border-t border-solid border-surface-high pt-4 text-center text-caption font-caption text-subtext-color">
            ¿Ya tienes cuenta? <a href="{{ route('login') }}" class="text-default-font underline underline-offset-4">Inicia sesión</a>
        </p>
    </div>
@endsection
