<?php

namespace App\Modules\Organizacion\Services;

use App\Modules\Auth\Models\AsignacionRol;
use App\Modules\Auth\Models\Usuario;
use App\Modules\Membresias\Models\ContratoServicio;
use App\Modules\Membresias\Models\OfertaComercial;
use App\Modules\Membresias\Services\PlanComercialService;
use App\Modules\Organizacion\Models\Organizacion;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use App\Modules\Personal\Models\PersonalSede;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RegistroOrganizacionService
{
    public function __construct(
        private readonly OrganizacionSetupService $setupService,
        private readonly PlanComercialService $planComercial,
    ) {}

    /**
     * Crea usuario propietario, organización, sede principal, roles y contrato de prueba (14 días).
     *
     * @return array{0: Usuario, 1: Personal, 2: Organizacion, 3: Sede}
     */
    public function registrar(array $data, string $hoyLima, string $zonaHorariaDefecto = 'America/Lima'): array
    {
        $ofertaPrueba = isset($data['oferta_id'])
            ? OfertaComercial::findOrFail($data['oferta_id'])
            : $this->planComercial->ofertaPruebaPorDefecto();

        if ($ofertaPrueba) {
            $ofertaPrueba = OfertaComercial::where('modalidad', $ofertaPrueba->modalidad)
                ->where('nivel', $ofertaPrueba->nivel)->orderByDesc('revision')->firstOrFail();
        }

        return DB::transaction(function () use ($data, $ofertaPrueba, $hoyLima, $zonaHorariaDefecto): array {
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

            // El trigger PostgreSQL `sede_principal` crea automáticamente el almacén Principal de la sede.
            $sede = Sede::create([
                'organizacion_id' => $organizacion->id,
                'codigo' => strtoupper($data['sede_codigo'] ?? 'CEN'),
                'nombre' => $data['sede_nombre'] ?? 'Sede Principal',
                'zona_horaria' => $data['zona_horaria'] ?? $zonaHorariaDefecto,
            ]);

            $this->setupService->crearEstructuraInicialSede($organizacion->id, $sede->id);

            $roles = $this->setupService->crearRolesPredeterminados($organizacion->id);

            $personal = Personal::create([
                'organizacion_id' => $organizacion->id,
                'usuario_id' => $usuario->id,
            ]);

            PersonalSede::create([
                'organizacion_id' => $organizacion->id,
                'sede_id' => $sede->id,
                'personal_id' => $personal->id,
            ]);

            // Asigna rol Propietario con alcance global de organización (sede_id NULL, area_id NULL).
            AsignacionRol::create([
                'organizacion_id' => $organizacion->id,
                'personal_id' => $personal->id,
                'rol_id' => $roles['Propietario']->id,
                'sede_id' => null,
                'area_id' => null,
            ]);

            if ($ofertaPrueba) {
                $inicioPrueba = Carbon::parse($hoyLima);
                ContratoServicio::create([
                    'organizacion_id' => $organizacion->id,
                    'modalidad' => $ofertaPrueba->modalidad,
                    'sede_id' => $ofertaPrueba->modalidad === 'local' ? $sede->id : null,
                    'oferta_inicial_id' => $ofertaPrueba->id,
                    'inicio_prueba' => $inicioPrueba->toDateString(),
                    'fin_prueba_exclusivo' => $inicioPrueba->copy()->addDays(14)->toDateString(),
                    'fundador' => 0,
                ]);
            }

            return [$usuario, $personal, $organizacion, $sede];
        });
    }
}
