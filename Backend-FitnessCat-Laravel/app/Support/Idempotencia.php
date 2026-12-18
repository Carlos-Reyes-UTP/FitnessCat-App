<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Idempotencia
{
    /**
     * The reservation and business operation commit together. A concurrent retry waits
     * on the unique reservation and then reads its completed result.
     */
    public function ejecutar(int $organizacionId, int $personalId, string $operacion, array $datos, Closure $accion): int
    {
        return $this->ejecutarConEstado($organizacionId, $personalId, $operacion, $datos, $accion)[0];
    }

    /** @return array{int,bool} Identificador y si se creó en esta solicitud. */
    public function ejecutarConEstado(int $organizacionId, int $personalId, string $operacion, array $datos, Closure $accion): array
    {
        $clave = $datos['clave_solicitud'] ?? Str::uuid()->toString();
        unset($datos['clave_solicitud']);
        $huella = hash('sha256', json_encode($this->normalizar($datos), JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($organizacionId, $personalId, $operacion, $clave, $huella, $accion): array {
            $scope = ['organizacion_id' => $organizacionId, 'operacion' => $operacion, 'clave' => $clave];
            DB::table('solicitudes_idempotentes')->insertOrIgnore($scope + [
                'personal_id' => $personalId, 'huella' => $huella, 'creado_en' => now(),
            ]);
            $solicitud = DB::table('solicitudes_idempotentes')->where($scope)->lockForUpdate()->first();
            if ($solicitud->personal_id !== $personalId || ! hash_equals($solicitud->huella, $huella)) {
                throw ValidationException::withMessages(['clave_solicitud' => 'Esta solicitud ya se utilizó con otros datos. Recarga el formulario para iniciar una nueva operación.']);
            }
            if ($solicitud->resultado_id !== null) {
                return [(int) $solicitud->resultado_id, false];
            }
            $id = $accion($clave);
            DB::table('solicitudes_idempotentes')->where($scope)->update(['resultado_id' => $id]);

            return [$id, true];
        }, 3);
    }

    private function normalizar(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor === null ? null : (string) $valor;
        }
        if (! array_is_list($valor)) {
            ksort($valor);
        }

        return array_map(fn ($item) => $this->normalizar($item), $valor);
    }
}
