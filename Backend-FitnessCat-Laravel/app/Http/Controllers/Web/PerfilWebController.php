<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PerfilWebController extends Controller
{
    public function mostrar(Request $request): View
    {
        $usuario = $request->user();
        $personal = $request->attributes->get('personal_actual');

        return view('perfil.index', [
            'usuario' => $usuario,
            'personal' => $personal,
        ]);
    }

    public function actualizar(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', Rule::unique('usuarios', 'correo')->ignore($usuario->id)],
        ]);

        $usuario->update($data);

        return back()->with('exito', 'Perfil actualizado correctamente.');
    }

    public function cambiarContrasena(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        $data = $request->validate([
            'contrasena_actual' => ['required', 'string', 'max:128'],
            'contrasena_nueva' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ]);

        if (! Hash::check($data['contrasena_actual'], $usuario->contrasena)) {
            throw ValidationException::withMessages([
                'contrasena_actual' => 'La contraseña actual es incorrecta.',
            ]);
        }

        $usuario->update([
            'contrasena' => $data['contrasena_nueva'],
        ]);

        return back()->with('exito', 'Contraseña actualizada correctamente.');
    }
}
