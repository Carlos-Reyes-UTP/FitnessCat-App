<?php

namespace App\Http\Controllers;

use App\Modules\Auth\Services\ContrasenaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

use function Illuminate\Support\defer;

class RecuperacionController extends Controller
{
    public function solicitar(Request $request, ContrasenaService $servicio): JsonResponse|RedirectResponse
    {
        $correo = $request->validate(['correo' => ['required', 'string', 'email', 'max:255']])['correo'];
        defer(static fn () => $servicio->solicitar($correo));
        $mensaje = 'Si existe una cuenta con ese correo, recibirás un enlace para restablecer tu contraseña.';

        return $request->is('api/*') ? response()->json(['message' => $mensaje]) : back()->with('exito', $mensaje);
    }

    public function restablecer(Request $request, ContrasenaService $servicio): JsonResponse
    {
        $datos = $request->validate([
            'token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'contrasena_nueva' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ]);
        $servicio->restablecer($datos['token'], $datos['contrasena_nueva']);

        return response()->json(['message' => 'Contraseña actualizada. Inicia sesión con tu nueva contraseña.']);
    }
}
