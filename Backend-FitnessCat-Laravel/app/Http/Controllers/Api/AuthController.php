<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Organizacion;
use App\Models\Personal;
use App\Models\PersonalSede;
use App\Models\Sede;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'correo' => ['required', 'email'],
            'contrasena' => ['required', 'string', 'max:128'],
        ]);

        $usuario = Usuario::where('correo', $data['correo'])->first();

        if (! $usuario || ! Hash::check($data['contrasena'], $usuario->contrasena)) {
            return response()->json(['message' => 'Credenciales inválidas.'], 401);
        }

        $todosPersonal = $usuario->personal()->with(['organizacion.sedes', 'sedes'])->get();
        $personalActivo = $todosPersonal->whereNull('desactivado_en')->values();

        if ($todosPersonal->isNotEmpty() && $personalActivo->isEmpty()) {
            return response()->json([
                'message' => 'Tu cuenta de personal está desactivada en todas las organizaciones.',
            ], 403);
        }

        $token = $usuario->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'usuario' => $this->formatearUsuario($usuario),
            'organizaciones' => $this->formatearMembresias($personalActivo),
        ]);
    }

    public function registerOrganizacion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', 'unique:usuarios,correo'],
            'contrasena' => ['required', 'string', 'max:128', Password::defaults()],
            'organizacion_nombre' => ['required', 'string', 'max:255'],
            'organizacion_identificador' => ['required', 'string', 'max:100', 'alpha_dash', 'unique:organizaciones,identificador'],
            'moneda' => ['sometimes', 'string', 'size:3'],
            'sede_nombre' => ['sometimes', 'string', 'max:255'],
            'sede_codigo' => ['sometimes', 'string', 'max:20'],
            'zona_horaria' => ['sometimes', 'string', 'max:64'],
        ]);

        $resultado = DB::transaction(function () use ($data) {
            $usuario = Usuario::create([
                'nombre' => $data['nombre'],
                'correo' => $data['correo'],
                'contrasena' => $data['contrasena'],
            ]);

            $organizacion = Organizacion::create([
                'nombre' => $data['organizacion_nombre'],
                'identificador' => strtolower($data['organizacion_identificador']),
                'moneda' => strtoupper($data['moneda'] ?? 'PEN'),
            ]);

            $sede = Sede::create([
                'organizacion_id' => $organizacion->id,
                'codigo' => strtoupper($data['sede_codigo'] ?? 'CEN'),
                'nombre' => $data['sede_nombre'] ?? 'Sede Principal',
                'zona_horaria' => $data['zona_horaria'] ?? 'America/Lima',
            ]);

            $personal = Personal::create([
                'organizacion_id' => $organizacion->id,
                'usuario_id' => $usuario->id,
                'rol' => 'propietario',
            ]);

            PersonalSede::create([
                'organizacion_id' => $organizacion->id,
                'sede_id' => $sede->id,
                'personal_id' => $personal->id,
            ]);

            return [$usuario, $personal->load(['organizacion.sedes', 'sedes'])];
        });

        /** @var Usuario $usuario */
        [$usuario, $personal] = $resultado;
        $token = $usuario->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'usuario' => $this->formatearUsuario($usuario),
            'organizaciones' => $this->formatearMembresias(collect([$personal])),
        ], 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function me(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $membresias = $usuario->personalActivo()->with(['organizacion.sedes', 'sedes'])->get();

        return response()->json([
            'usuario' => $this->formatearUsuario($usuario),
            'organizaciones' => $this->formatearMembresias($membresias),
        ]);
    }

    public function actualizarPerfil(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $data = $request->validate([
            'nombre' => ['sometimes', 'required', 'string', 'max:255'],
            'correo' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('usuarios', 'correo')->ignore($usuario->id)],
        ]);

        $usuario->update($data);

        return response()->json([
            'message' => 'Perfil actualizado correctamente.',
            'usuario' => $this->formatearUsuario($usuario->fresh()),
        ]);
    }

    public function cambiarContrasena(Request $request): JsonResponse
    {
        $usuario = $request->user();

        $data = $request->validate([
            'contrasena_actual' => ['required', 'string', 'max:128'],
            'contrasena_nueva' => ['required', 'string', 'max:128', Password::defaults(), 'confirmed'],
        ]);

        if (! Hash::check($data['contrasena_actual'], $usuario->contrasena)) {
            return response()->json(['message' => 'La contraseña actual es incorrecta.'], 422);
        }

        $tokenActual = $usuario->currentAccessToken();

        DB::transaction(function () use ($usuario, $data, $tokenActual): void {
            $usuario->update([
                'contrasena' => $data['contrasena_nueva'],
            ]);

            // Revoca el resto de tokens activos para invalidar sesiones previas tras el cambio de clave.
            $tokens = $usuario->tokens();
            if ($tokenActual instanceof PersonalAccessToken) {
                $tokens->whereKeyNot($tokenActual->getKey());
            }
            $tokens->delete();
        });

        return response()->json(['message' => 'Contraseña actualizada correctamente.']);
    }

    private function formatearUsuario(Usuario $usuario): array
    {
        return [
            'id' => $usuario->id,
            'nombre' => $usuario->nombre,
            'correo' => $usuario->correo,
            'correo_verificado_en' => $usuario->correo_verificado_en,
            'creado_en' => $usuario->creado_en,
        ];
    }

    private function formatearMembresias($membresias): array
    {
        return $membresias->map(fn (Personal $p) => [
            'personal_id' => $p->id,
            'rol' => $p->rol,
            'organizacion' => [
                'id' => $p->organizacion->id,
                'nombre' => $p->organizacion->nombre,
                'identificador' => $p->organizacion->identificador,
                'moneda' => $p->organizacion->moneda,
                'ruta_logo' => $p->organizacion->ruta_logo,
            ],
            'sedes' => ($p->tieneAccesoATodasLasSedes() ? $p->organizacion->sedes : $p->sedes)
                ->map(fn (Sede $s) => [
                    'id' => $s->id,
                    'codigo' => $s->codigo,
                    'nombre' => $s->nombre,
                    'zona_horaria' => $s->zona_horaria,
                ])->values(),
        ])->values()->all();
    }
}
