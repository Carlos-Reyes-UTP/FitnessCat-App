<?php

namespace Tests\Feature;

use App\Modules\Auth\Models\Rol;
use App\Modules\Organizacion\Models\Sede;
use App\Modules\Personal\Models\Personal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase6VisualScheduleWorkspaceTest extends TestCase
{
    use DatabaseTransactions, RegistraGymUi;

    public function test_zero_template_instant_start_renders_built_in_presets_and_weekly_grid(): void
    {
        $this->registrarPropietario('p6-zero');

        $this->get('/horarios')
            ->assertOk()
            ->assertSee('Horarios del equipo')
            ->assertSee('1. Turno y días')
            ->assertSee('Mañana')
            ->assertSee('06-14')
            ->assertSee('Tarde')
            ->assertSee('14-22')
            ->assertSee('Full')
            ->assertSee('08-17')
            ->assertSee('Personalizado')
            ->assertSee('Plantillas (0)')
            ->assertSee('Aplicar horario')
            ->assertSee('Omitir conflictos existentes');
    }

    public function test_multi_staff_bulk_assignment_and_conflict_skip_update_weekly_grid(): void
    {
        $org = $this->registrarPropietario('p6-bulk');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();
        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', 'Entrenador')->firstOrFail();

        $this->post('/personal', [
            'nombre' => 'Ana Ruiz P6',
            'correo' => 'ana.p6@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rol->id,
            'sede_ids' => [$sede->id],
        ])->assertRedirect()->assertSessionHas('exito');

        $staffIds = Personal::where('organizacion_id', $org->id)->orderBy('id')->pluck('id')->all();
        $this->assertCount(2, $staffIds);

        $lunes = Carbon::now('America/Lima')->startOfWeek(Carbon::MONDAY)->addWeek()->toDateString();
        $viernes = Carbon::parse($lunes, 'America/Lima')->addDays(4)->toDateString();
        $sabado = Carbon::parse($lunes, 'America/Lima')->addDays(5)->toDateString();

        // Bulk assign Mon-Fri (06:00-14:00) with 0 saved templates
        $this->from("/horarios?semana={$lunes}")->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'personal_ids' => $staffIds,
            'desde' => $lunes,
            'hasta' => $viernes,
            'inicio' => '06:00',
            'fin' => '14:00',
            'seleccion_dias' => 1,
            'dias' => [1, 2, 3, 4, 5],
            'omitir_conflictos' => 1,
        ])->assertRedirect("/horarios?semana={$lunes}")
            ->assertSessionHas('exito', fn ($m) => str_contains($m, '10 jornadas para 2 trabajadores'));

        $this->assertSame(10, DB::table('jornadas_personal')->where('organizacion_id', $org->id)->count());

        // Conflict skip: try assigning Mon-Sat (14:00-22:00); Mon-Fri conflict (10 skipped), Sat is created (2 new)
        $this->from("/horarios?semana={$lunes}")->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'personal_ids' => $staffIds,
            'desde' => $lunes,
            'hasta' => $sabado,
            'inicio' => '14:00',
            'fin' => '22:00',
            'seleccion_dias' => 1,
            'dias' => [1, 2, 3, 4, 5, 6],
            'omitir_conflictos' => 1,
        ])->assertRedirect("/horarios?semana={$lunes}")
            ->assertSessionHas('exito', fn ($m) => str_contains($m, '2 jornadas para 2 trabajadores') && str_contains($m, '10 días omitidos'));

        $this->assertSame(12, DB::table('jornadas_personal')->where('organizacion_id', $org->id)->count());

        $this->get("/horarios?semana={$lunes}")
            ->assertOk()
            ->assertSee('06-14')
            ->assertSee('14-22')
            ->assertSee('Ana Ruiz P6');
    }

    public function test_week_switcher_computes_requested_monday_to_sunday_range(): void
    {
        $this->registrarPropietario('p6-week');

        // 2027-02-03 is Wednesday -> week 1-7 feb 2027
        $this->get('/horarios?semana=2027-02-03')
            ->assertOk()
            ->assertSee('1–7 feb 2027')
            ->assertSee('Esta semana');
    }
}
