<?php

namespace App\Modules\Membresias\Services;

use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Models\PeriodoServicio;
use Illuminate\Support\Carbon;

class PlanComercialService
{
    public const ZONA_HORARIA_NEGOCIO = 'America/Lima';

    /**
     * Devuelve la oferta por defecto para la prueba gratuita de 14 días (nube + plus).
     */
    public function ofertaPruebaPorDefecto(): ?OfertaComercial
    {
        return OfertaComercial::where('modalidad', 'nube')
            ->where('nivel', 'plus')
            ->orderByDesc('revision')
            ->first();
    }

    /**
     * Obtiene los códigos de funciones habilitadas para una organización según sus contratos vigentes
     * o su clave local verificada offline en modalidad local.
     *
     * @return list<string>
     */
    public function funcionesActivas(int $organizacionId): array
    {
        $hoy = Carbon::now(self::ZONA_HORARIA_NEGOCIO)->toDateString();

        $contratos = ContratoServicio::with([
            'ofertaInicial.funciones',
            'periodos.oferta.funciones',
        ])
            ->where('organizacion_id', $organizacionId)
            ->get();

        $funciones = [];

        foreach ($contratos as $contrato) {
            $ofertaActiva = $this->resolverOfertaActivaContrato($contrato, $hoy);

            if (! $ofertaActiva) {
                continue;
            }

            foreach ($ofertaActiva->funciones as $funcion) {
                $funciones[$funcion->funcion] = true;
            }
        }

        $licenciaVigente = $this->resolverLicenciaLocalVigente($organizacionId);
        if ($licenciaVigente !== null && is_array($licenciaVigente['funciones'] ?? null)) {
            foreach ($licenciaVigente['funciones'] as $fn) {
                $funciones[(string) $fn] = true;
            }
        }

        return array_keys($funciones);
    }

    public function tieneFuncion(int $organizacionId, string $funcion): bool
    {
        return in_array($funcion, $this->funcionesActivas($organizacionId), true);
    }

    /**
     * Devuelve un resumen del plan comercial activo para exponer en /auth/login y /auth/me.
     *
     * @return array{nivel: ?string, modalidad: ?string, en_prueba: bool, funciones: list<string>}
     */
    public function resumen(int $organizacionId): array
    {
        $hoy = Carbon::now(self::ZONA_HORARIA_NEGOCIO)->toDateString();

        $contratos = ContratoServicio::with([
            'ofertaInicial.funciones',
            'periodos.oferta.funciones',
        ])
            ->where('organizacion_id', $organizacionId)
            ->orderByDesc('id')
            ->get();

        $nivel = null;
        $modalidad = null;
        $enPrueba = false;
        $funciones = [];

        foreach ($contratos as $contrato) {
            $periodoActivo = $this->periodoVigente($contrato, $hoy);
            if ($periodoActivo && $periodoActivo->oferta) {
                $oferta = $periodoActivo->oferta;
                $nivel = $nivel ?? $oferta->nivel;
                $modalidad = $modalidad ?? $oferta->modalidad;
                foreach ($oferta->funciones as $f) {
                    $funciones[$f->funcion] = true;
                }

                continue;
            }

            if ($this->pruebaVigente($contrato, $hoy) && $contrato->ofertaInicial) {
                $oferta = $contrato->ofertaInicial;
                $nivel = $nivel ?? $oferta->nivel;
                $modalidad = $modalidad ?? $oferta->modalidad;
                $enPrueba = true;
                foreach ($oferta->funciones as $f) {
                    $funciones[$f->funcion] = true;
                }
            }
        }

        $licenciaVigente = $this->resolverLicenciaLocalVigente($organizacionId);
        if ($licenciaVigente !== null) {
            $nivel = ! empty($licenciaVigente['nivel']) ? (string) $licenciaVigente['nivel'] : $nivel;
            $modalidad = 'local';
            $enPrueba = false;
            foreach ($licenciaVigente['funciones'] ?? [] as $fn) {
                $funciones[(string) $fn] = true;
            }
        }

        return [
            'nivel' => $nivel,
            'modalidad' => $modalidad,
            'en_prueba' => $enPrueba,
            'funciones' => array_keys($funciones),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolverLicenciaLocalVigente(int $organizacionId): ?array
    {
        if (config('fitnesscat.modalidad') !== 'local') {
            return null;
        }

        return app(LicenciaLocalService::class)->licenciaFirmadaVigente($organizacionId);
    }

    private function resolverOfertaActivaContrato(ContratoServicio $contrato, string $hoy): ?OfertaComercial
    {
        $periodo = $this->periodoVigente($contrato, $hoy);
        if ($periodo && $periodo->oferta) {
            return $periodo->oferta;
        }

        if ($this->pruebaVigente($contrato, $hoy)) {
            return $contrato->ofertaInicial;
        }

        return null;
    }

    private function periodoVigente(ContratoServicio $contrato, string $hoy): ?PeriodoServicio
    {
        return $contrato->periodos
            ->first(static fn (PeriodoServicio $p): bool => $p->fecha_inicio->toDateString() <= $hoy
                && $p->fin_exclusivo->toDateString() > $hoy);
    }

    private function pruebaVigente(ContratoServicio $contrato, string $hoy): bool
    {
        if ($contrato->fecha_cancelacion !== null && $contrato->fecha_cancelacion->toDateString() <= $hoy) {
            return false;
        }

        return $contrato->inicio_prueba->toDateString() <= $hoy
            && $contrato->fin_prueba_exclusivo->toDateString() > $hoy;
    }
}
