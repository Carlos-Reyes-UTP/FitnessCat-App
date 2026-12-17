<?php

namespace App\Modules\Acceso\Services;

use App\Modules\Membresias\Models\Membresia;
use App\Modules\Membresias\Models\MembresiaSede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Acceso\Models\RegistroAcceso;
use App\Modules\Socios\Models\Socio;
use Illuminate\Support\Str;

class AccesoService
{
    /**
     * Evalúa membresía y sede del socio (por código QR FITNESSCAT:SOCIO:{org}:{num}, número de socio o nombre)
     * y persiste el RegistroAcceso.
     *
     * @return array{encontrado: bool, mensaje?: string, registro?: RegistroAcceso}
     */
    public function registrarPorBusqueda(
        int $organizacionId,
        Personal $personalActual,
        int $sedeId,
        string $termino,
        string $hoy,
    ): array {
        $busqueda = trim($termino);

        if (preg_match('/^FITNESSCAT:SOCIO:(\d+):(.+)$/i', $busqueda, $m)) {
            if ((int) $m[1] !== $organizacionId) {
                return [
                    'encontrado' => false,
                    'mensaje' => 'El código QR pertenece a otro gimnasio.',
                ];
            }
            $busqueda = trim($m[2]);
        }

        $socio = Socio::where('organizacion_id', $organizacionId)
            ->where('numero_socio', $busqueda)
            ->first();

        if (! $socio) {
            $socio = Socio::where('organizacion_id', $organizacionId)
                ->where('nombre_completo', 'ilike', "%{$busqueda}%")
                ->first();
        }

        if (! $socio) {
            return [
                'encontrado' => false,
                'mensaje' => "No se encontró ningún socio con \"{$termino}\".",
            ];
        }

        $resultado = 'permitido';
        $motivo = null;
        $membresiaId = null;

        if ($socio->desactivado_en !== null) {
            $resultado = 'rechazado';
            $motivo = 'Socio desactivado';
        } else {
            $membresia = Membresia::where('organizacion_id', $organizacionId)
                ->where('socio_id', $socio->id)
                ->whereNull('cancelado_en')
                ->where('fecha_inicio', '<=', $hoy)
                ->where('fin_exclusivo', '>', $hoy)
                ->orderByDesc('fin_exclusivo')
                ->first();

            if (! $membresia) {
                $resultado = 'rechazado';
                $motivo = 'Sin membresía vigente';
            } else {
                $membresiaId = $membresia->id;
                $sedeIncluida = MembresiaSede::where('organizacion_id', $organizacionId)
                    ->where('membresia_id', $membresia->id)
                    ->where('sede_id', $sedeId)
                    ->exists();

                if (! $sedeIncluida) {
                    $resultado = 'rechazado';
                    $motivo = 'Sede no incluida en su membresía';
                }
            }
        }

        $registro = RegistroAcceso::create([
            'organizacion_id' => $organizacionId,
            'sede_id' => $sedeId,
            'personal_id' => $personalActual->id,
            'socio_id' => $socio->id,
            'membresia_id' => $membresiaId,
            'ocurrido_en' => now(),
            'clave_solicitud' => Str::uuid()->toString(),
            'resultado' => $resultado,
            'motivo' => $motivo,
        ]);

        return [
            'encontrado' => true,
            'registro' => $registro->load(['socio', 'sede', 'membresia.plan']),
        ];
    }
}
