<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\ConfirmarPropietarioRequest;
use App\Modules\Organizacion\Services\RegistroOrganizacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

use function Illuminate\Support\defer;

class RegistroOrganizacionWebController extends Controller
{
    public function __construct(
        private readonly RegistroOrganizacionService $registroService,
    ) {}

    public function reenviar(Request $request): RedirectResponse|JsonResponse
    {
        $correo = $request->validate(['correo' => ['required', 'string', 'email', 'max:255']])['correo'];
        defer(fn () => $this->registroService->reenviar($correo));
        $mensaje = RegistroOrganizacionService::MENSAJE_REENVIO;

        return $request->is('api/*') ? response()->json(['message' => $mensaje], 202)
            : redirect()->route('registro.pendiente')->with('correo_registro', $correo)->with('exito', $mensaje);
    }

    public function verificar(ConfirmarPropietarioRequest $request): RedirectResponse|JsonResponse
    {
        [$usuario, , $organizacion] = $this->registroService->confirmar($request->validated('token'), $request->validated('contrasena'));

        Auth::login($usuario);
        $request->session()->regenerate();
        $request->session()->put('organizacion_id', (int) $organizacion->id);

        $request->session()->flash('exito', 'Correo verificado. Hoy empiezan tus 14 días de prueba.');

        return $request->expectsJson() ? response()->json(['estado' => 'verificado']) : redirect()->route('dashboard');
    }
}
