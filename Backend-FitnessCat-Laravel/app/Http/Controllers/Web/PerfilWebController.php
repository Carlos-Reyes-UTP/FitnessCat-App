<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Services\ContrasenaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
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

    public function cambiarContrasena(Request $request, ContrasenaService $servicio): RedirectResponse
    {
        $usuario = $request->user();

        $data = $request->validate([
            'contrasena_actual' => ['required', 'string', 'max:128'],
            'contrasena_nueva' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ]);

        $version = $servicio->cambiar($usuario, $data['contrasena_actual'], $data['contrasena_nueva']);
        $request->session()->regenerate(true);
        $request->session()->put('version_sesion', $version);

        return back()->with('exito', 'Contraseña actualizada correctamente.');
    }
}
