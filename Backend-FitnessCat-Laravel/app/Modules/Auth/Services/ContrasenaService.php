<?php

namespace App\Modules\Auth\Services;

use App\Modules\Auth\Mail\RecuperarContrasena;
use App\Modules\Auth\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Throwable;

class ContrasenaService
{
    public function solicitar(string $correo): void
    {
        $token = bin2hex(random_bytes(32));
        $huella = hash('sha256', $token);
        $destino = DB::transaction(function () use ($correo, $huella) {
            $cuentas = Usuario::whereRaw('lower(correo) = ?', [strtolower(trim($correo))])
                ->orderBy('id')->lockForUpdate()->limit(2)->get();
            if ($cuentas->count() !== 1) {
                return null;
            }

            $usuario = $cuentas->first();
            $reciente = DB::table('password_reset_tokens')->where('usuario_id', $usuario->id)
                ->where('created_at', '>', now()->subSeconds(config('auth.passwords.users.throttle')))->exists();
            if ($reciente) {
                return null;
            }

            DB::table('password_reset_tokens')->where('usuario_id', $usuario->id)
                ->orWhere('email', $usuario->correo)->delete();
            DB::table('password_reset_tokens')->insert([
                'email' => $usuario->correo, 'usuario_id' => $usuario->id,
                'token' => $huella, 'created_at' => now(),
            ]);

            return $usuario->correo;
        }, 3);

        if ($destino === null) {
            return;
        }

        $url = rtrim(config('app.url'), '/').route('password.reset', [], false).'#'.$token;
        try {
            $transporte = config('mail.mailers.'.config('mail.default').'.transport');
            $enviado = ! in_array($transporte, ['log', 'failover'], true)
                && Mail::to($destino)->send(new RecuperarContrasena($url, config('auth.passwords.users.expire'))) !== null;
        } catch (Throwable) {
            $enviado = false;
        }

        if (! $enviado) {
            DB::table('password_reset_tokens')->where('token', $huella)->delete();
            Log::warning('No se pudo entregar el correo de recuperación de contraseña.');
        }
    }

    public function restablecer(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $nueva): void
    {
        $huella = hash('sha256', $token);
        DB::transaction(function () use ($huella, $nueva) {
            $id = DB::table('password_reset_tokens')->where('token', $huella)->value('usuario_id');
            $usuario = $id ? Usuario::lockForUpdate()->find($id) : null;
            $vigente = $usuario && DB::table('password_reset_tokens')
                ->where('usuario_id', $usuario->id)->where('email', $usuario->correo)->where('token', $huella)
                ->where('created_at', '>', now()->subMinutes(config('auth.passwords.users.expire')))
                ->lockForUpdate()->first();
            if (! $vigente) {
                throw ValidationException::withMessages(['token' => 'El enlace venció o ya no es válido. Solicita uno nuevo.']);
            }

            $this->actualizar($usuario, $nueva);
        }, 3);
    }

    public function cambiar(Usuario $actor, #[\SensitiveParameter] string $actual, #[\SensitiveParameter] string $nueva): int
    {
        return DB::transaction(function () use ($actor, $actual, $nueva) {
            $usuario = Usuario::lockForUpdate()->findOrFail($actor->id);
            if (! Hash::check($actual, $usuario->contrasena)) {
                throw ValidationException::withMessages(['contrasena_actual' => 'La contraseña actual es incorrecta.']);
            }

            $token = $actor->currentAccessToken();
            $this->actualizar($usuario, $nueva, $token instanceof PersonalAccessToken ? $token->getKey() : null);
            $actor->setRawAttributes($usuario->getAttributes(), true);

            return $usuario->version_sesion;
        }, 3);
    }

    private function actualizar(Usuario $usuario, #[\SensitiveParameter] string $nueva, ?int $conservarToken = null): void
    {
        if (Hash::check($nueva, $usuario->contrasena)) {
            throw ValidationException::withMessages(['contrasena_nueva' => 'Elige una contraseña diferente de la actual.']);
        }
        $usuario->contrasena = Hash::make($nueva);
        $this->revocar($usuario, $conservarToken);
    }

    /** El llamador bloquea la cuenta en la misma transacción. */
    public function revocar(Usuario $usuario, ?int $conservarToken = null): void
    {
        $usuario->version_sesion++;
        $usuario->setRememberToken(null);
        $usuario->save();
        $tokens = $usuario->tokens();
        if ($conservarToken !== null) {
            $tokens->whereKeyNot($conservarToken);
        }
        $tokens->delete();
        DB::table('password_reset_tokens')->where('usuario_id', $usuario->id)->delete();
    }
}
