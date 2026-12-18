<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Membresias\Services\SuscripcionService;
use App\Modules\Organizacion\Services\RegistroOrganizacionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegistroOrganizacionWebController extends Controller
{
    public function __construct(
        private readonly RegistroOrganizacionService $registroService,
    ) {}

    public function mostrar(Request $request): View
    {
        $ofertas = app(SuscripcionService::class)->listarOfertas()->where('modalidad', config('fitnesscat.modalidad'));

        return view('auth.registro', [
            'ofertas' => $ofertas,
            'ofertaSeleccionadaId' => $request->integer('oferta_id') ?: null,
        ]);
    }

    public function registrar(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', 'unique:usuarios,correo'],
            'contrasena' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
            'organizacion_nombre' => ['required', 'string', 'max:255'],
            'organizacion_identificador' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:organizaciones,identificador'],
            'sede_nombre' => ['required', 'string', 'max:255'],
            'sede_codigo' => ['required', 'string', 'max:20', 'alpha_num'],
            'oferta_id' => ['nullable', 'integer', 'exists:ofertas_comerciales,id'],
        ]);

        [$usuario, , $organizacion] = $this->registroService->registrar(
            $data,
            $this->hoyLima(),
            self::ZONA_HORARIA_NEGOCIO,
        );

        Auth::login($usuario);
        $request->session()->regenerate();
        $request->session()->put('organizacion_id', (int) $organizacion->id);

        return redirect()->route('dashboard')
            ->with('exito', "¡Bienvenido a FitnessCat! Tu organización {$organizacion->nombre} está lista con 14 días de prueba.");
    }
}
