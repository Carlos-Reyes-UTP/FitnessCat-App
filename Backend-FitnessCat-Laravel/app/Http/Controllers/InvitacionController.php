<?php

namespace App\Http\Controllers;

use App\Http\Requests\InvitarPersonalRequest;
use App\Modules\Personal\Services\InvitacionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvitacionController extends Controller
{
    public function __construct(private readonly InvitacionService $servicio) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->servicio->abiertas($request->attributes->get('personal_actual'))]);
    }

    public function store(InvitarPersonalRequest $request): JsonResponse|RedirectResponse
    {
        $invitacion = $this->servicio->enviar($request->attributes->get('personal_actual'), $request->validated());

        return $request->is('api/*') ? response()->json($invitacion, 201) : back()->with('exito', 'Invitación enviada.');
    }

    public function reenviar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $invitacion = $this->servicio->enviar($request->attributes->get('personal_actual'), [], $id);

        return $request->is('api/*') ? response()->json($invitacion) : back()->with('exito', 'Invitación reenviada. El enlace anterior ya no es válido.');
    }

    public function cancelar(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $invitacion = $this->servicio->cancelar($request->attributes->get('personal_actual'), $id);

        return $request->is('api/*') ? response()->json($invitacion) : back()->with('exito', 'Invitación cancelada.');
    }

    private function token(Request $request): string
    {
        $token = $request->json('token');

        return is_string($token) ? $token : '';
    }

    public function consultar(Request $request): JsonResponse
    {
        return response()->json($this->servicio->consultar($this->token($request)));
    }

    public function aceptar(Request $request): JsonResponse
    {
        $estado = $this->servicio->responder($this->token($request), true, $request->json()->all());

        return response()->json(['estado' => $estado]);
    }

    public function rechazar(Request $request): JsonResponse
    {
        return response()->json(['estado' => $this->servicio->responder($this->token($request), false, [])]);
    }
}
