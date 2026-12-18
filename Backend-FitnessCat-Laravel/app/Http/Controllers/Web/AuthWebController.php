<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modules\Auth\Models\Usuario;
use App\Modules\Personal\Models\Personal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthWebController extends Controller
{
    private const COOKIE_ULTIMA_ORG = 'fitnesscat_ultima_org';

    public function mostrarLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string', 'max:128'],
        ]);

        $usuario = DB::transaction(function () use ($data, $request): Usuario {
            $usuario = Usuario::where('correo', $data['correo'])->lockForUpdate()->first();

            if (! $usuario || ! Hash::check($data['contrasena'], $usuario->contrasena)) {
                throw ValidationException::withMessages(['correo' => 'Credenciales inválidas.']);
            }

            $activas = $usuario->personalActivo()->count();

            if ($activas === 0) {
                throw ValidationException::withMessages([
                    'correo' => 'Tu cuenta no tiene una organización activa asignada.',
                ]);
            }

            Auth::login($usuario, $request->boolean('recordar'));

            return $usuario;
        });
        $request->session()->regenerate();
        $request->session()->forget(['organizacion_id', 'sede_activa_id']);

        // Recordar la última organización usada si sigue activa para este usuario.
        $ultimaOrgId = $request->cookie(self::COOKIE_ULTIMA_ORG);
        if (is_numeric($ultimaOrgId)) {
            $tieneAcceso = $usuario->personalActivo()
                ->where('organizacion_id', (int) $ultimaOrgId)
                ->exists();

            if ($tieneAcceso) {
                $request->session()->put('organizacion_id', (int) $ultimaOrgId);
            }
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function seleccionarOrganizacion(Request $request): View|RedirectResponse
    {
        $personales = Personal::with(['organizacion', 'asignacionesRoles.rol'])
            ->where('usuario_id', $request->user()->id)
            ->whereNull('desactivado_en')
            ->get();

        if ($personales->count() === 1) {
            $orgId = (int) $personales->first()->organizacion_id;
            $request->session()->put('organizacion_id', $orgId);
            $request->session()->forget('sede_activa_id');

            return redirect()->route('dashboard')
                ->withCookie(Cookie::make(self::COOKIE_ULTIMA_ORG, (string) $orgId, 60 * 24 * 30));
        }

        return view('auth.seleccionar-organizacion', ['personales' => $personales]);
    }

    public function guardarOrganizacion(Request $request): RedirectResponse
    {
        $data = $request->validate(['organizacion_id' => ['required', 'integer']]);

        $existe = Personal::where('usuario_id', $request->user()->id)
            ->where('organizacion_id', $data['organizacion_id'])
            ->whereNull('desactivado_en')
            ->exists();

        if (! $existe) {
            throw ValidationException::withMessages(['organizacion_id' => 'No tienes acceso a esa organización.']);
        }

        $orgId = (int) $data['organizacion_id'];
        $request->session()->put('organizacion_id', $orgId);
        $request->session()->forget('sede_activa_id');

        return redirect()->route('dashboard')
            ->withCookie(Cookie::make(self::COOKIE_ULTIMA_ORG, (string) $orgId, 60 * 24 * 30));
    }

    public function seleccionarSede(Request $request): RedirectResponse
    {
        $data = $request->validate(['sede_id' => ['nullable', 'integer']]);
        /** @var Personal $personal */
        $personal = $request->attributes->get('personal_actual');

        if (empty($data['sede_id'])) {
            if (! $personal->tieneAccesoATodasLasSedes()) {
                return back()->with('error', 'Debes seleccionar una sede asignada.');
            }
            $request->session()->forget('sede_activa_id');

            return back()->with('exito', 'Mostrando todas las sedes.');
        }

        $sedeId = (int) $data['sede_id'];
        $sedesPermitidas = $personal->tieneAccesoATodasLasSedes()
            ? $personal->organizacion->sedes->pluck('id')->all()
            : $personal->sedeIdsPermitidas();

        if (! in_array($sedeId, $sedesPermitidas, true)) {
            return back()->with('error', 'No tienes acceso a la sede seleccionada.');
        }

        $request->session()->put('sede_activa_id', $sedeId);

        return back()->with('exito', 'Sede activa actualizada.');
    }
}
