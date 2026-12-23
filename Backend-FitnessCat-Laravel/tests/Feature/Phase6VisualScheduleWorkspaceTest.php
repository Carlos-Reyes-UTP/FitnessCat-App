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

    public function test_calendar_single_cell_replace_updates_future_shift_atomically(): void
    {
        $org = $this->registrarPropietario('p6-replace');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();
        $fecha = Carbon::now('America/Lima')->addDays(2)->toDateString();

        $this->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'desde' => $fecha,
            'hasta' => $fecha,
            'inicio' => '06:00',
            'fin' => '14:00',
        ])->assertRedirect();

        $jornadaId = (int) DB::table('jornadas_personal')->where('organizacion_id', $org->id)->value('id');
        $this->assertGreaterThan(0, $jornadaId);

        $this->from('/horarios')->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'reemplazar_jornada_id' => $jornadaId,
            'personal_id' => $owner->id,
            'desde' => $fecha,
            'hasta' => $fecha,
            'inicio' => '14:00',
            'fin' => '22:00',
        ])->assertRedirect('/horarios')->assertSessionHas('exito', 'Turno actualizado.');

        $this->assertDatabaseMissing('jornadas_personal', ['id' => $jornadaId]);
        $this->assertSame(1, DB::table('jornadas_personal')->where('organizacion_id', $org->id)->count());

        // Clocked-in shift cannot be replaced
        $nuevaId = (int) DB::table('jornadas_personal')->where('organizacion_id', $org->id)->value('id');
        DB::table('jornadas_personal')->where('id', $nuevaId)->update(['entrada' => now('UTC')]);

        $this->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'reemplazar_jornada_id' => $nuevaId,
            'personal_id' => $owner->id,
            'desde' => $fecha,
            'hasta' => $fecha,
            'inicio' => '08:00',
            'fin' => '17:00',
        ])->assertSessionHasErrors('inicio');
        $this->assertDatabaseHas('jornadas_personal', ['id' => $nuevaId]);
    }

    public function test_fixed_schedule_projects_future_weeks_and_materializes_on_attendance_and_clockin(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 07:30:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('p6-fixed');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();

        $this->from('/horarios')->post('/horarios/fijos', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'inicio' => '08:00',
            'fin' => '17:00',
            'dias' => [1, 2, 3, 4, 5],
        ])->assertRedirect('/horarios')->assertSessionHas('exito', 'Horario fijo guardado.');

        $this->assertDatabaseHas('horarios_fijos_personal', [
            'organizacion_id' => $org->id,
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'vigente_desde' => '2027-03-01',
        ]);

        // Projects 4 weeks ahead without needing re-assignment
        $this->get('/horarios?semana=2027-03-29')
            ->assertOk()
            ->assertSee('08-17')
            ->assertSee('2027-03-29')
            ->assertSee('resumen_dias', false);

        // Auto-materializes today (2027-03-01) on /asistencia and allows clock-in
        $this->get('/asistencia?mes=2027-03')->assertOk()->assertSee('2027-03-01 08:00');
        $this->assertSame(1, DB::table('jornadas_personal')->where('organizacion_id', $org->id)->count());

        $token = $this->postJson('/api/asistencia/terminal', ['sede_id' => $sede->id])->assertCreated()->json('token');
        $this->withHeader('X-Terminal', $token)
            ->postJson('/api/asistencia/marcar', ['sede_id' => $sede->id, 'tipo' => 'entrada'])
            ->assertOk()
            ->assertJsonPath('personal_id', $owner->id);
    }

    public function test_fixed_schedule_single_day_override_and_exclusion_do_not_create_absences(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 07:00:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('p6-excl');
        $sede = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();

        $this->post('/horarios/fijos', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'inicio' => '06:00',
            'fin' => '14:00',
            'dias' => [1, 2, 3, 4, 5],
        ])->assertRedirect();

        // Override Tuesday 2027-03-02 to Tarde (14:00-22:00)
        $this->post('/asistencia/horarios', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'desde' => '2027-03-02',
            'hasta' => '2027-03-02',
            'inicio' => '14:00',
            'fin' => '22:00',
        ])->assertRedirect();

        // Exclude Wednesday 2027-03-03 (day off)
        $this->post('/horarios/fijos/excluir', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-03',
        ])->assertRedirect()->assertSessionHas('exito', 'Día libre registrado.');

        // Advance to Friday 2027-03-05 15:00: Wednesday must NOT be materialized or counted as absent
        $this->travelTo(Carbon::parse('2027-03-05 15:00:00', 'America/Lima')->utc());
        $resp = $this->getJson('/api/asistencia?sede_id='.$sede->id.'&mes=2027-03')->assertOk();
        $fechas = collect($resp->json('jornadas'))->pluck('fecha')->all();
        $this->assertContains('2027-03-01', $fechas);
        $this->assertContains('2027-03-02', $fechas);
        $this->assertNotContains('2027-03-03', $fechas);

        // Next week's Tuesday (2027-03-09) remains fixed 06:00-14:00
        $this->get('/horarios?semana=2027-03-09')->assertOk()->assertSee('06-14');

        // Restore Tuesday 2027-03-16 after excluding it
        $this->post('/horarios/fijos/excluir', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-16',
        ])->assertRedirect();
        $this->assertDatabaseHas('horarios_fijos_exclusiones', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-16',
        ]);

        $this->post('/horarios/fijos/restaurar', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-16',
        ])->assertRedirect()->assertSessionHas('exito', 'Horario fijo restaurado para este día.');
        $this->assertDatabaseMissing('horarios_fijos_exclusiones', [
            'sede_id' => $sede->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-16',
        ]);
    }

    public function test_fixed_schedule_enforces_strict_sede_isolation(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 07:00:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('p6-iso');
        $sedeA = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $sedeBId = (int) $this->postJson('/api/sedes', [
            'nombre' => 'Sede Sur',
            'codigo' => 'SUR',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();

        // Assign concrete shift in Sede B on 2027-03-01
        $this->post('/asistencia/horarios', [
            'sede_id' => $sedeBId,
            'personal_id' => $owner->id,
            'desde' => '2027-03-01',
            'hasta' => '2027-03-01',
            'inicio' => '14:00',
            'fin' => '22:00',
        ])->assertRedirect();

        // Assign fixed schedule in Sede A (Mon-Fri 06:00-14:00)
        $this->post('/horarios/fijos', [
            'sede_id' => $sedeA->id,
            'personal_id' => $owner->id,
            'inicio' => '06:00',
            'fin' => '14:00',
            'dias' => [1, 2, 3, 4, 5],
        ])->assertRedirect();

        // Materializing Sede A on 2027-03-01..2027-03-02 must skip 2027-03-01 (occupied in Sede B) without throwing
        $this->travelTo(Carbon::parse('2027-03-02 07:00:00', 'America/Lima')->utc());
        $this->get('/asistencia?sede_id='.$sedeA->id.'&mes=2027-03')->assertOk();

        $this->assertDatabaseHas('jornadas_personal', [
            'sede_id' => $sedeBId,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-01',
        ]);
        $this->assertDatabaseMissing('jornadas_personal', [
            'sede_id' => $sedeA->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-01',
        ]);
        $this->assertDatabaseHas('jornadas_personal', [
            'sede_id' => $sedeA->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-02',
        ]);

        // Deleting fixed schedule in Sede A must NOT touch Sede B
        $this->delete("/horarios/fijos/{$owner->id}", ['sede_id' => $sedeA->id])
            ->assertRedirect();
        $this->assertDatabaseHas('jornadas_personal', [
            'sede_id' => $sedeBId,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-01',
        ]);
    }

    public function test_copy_previous_week_clones_manual_shifts_only_and_preserves_sede_isolation(): void
    {
        $this->travelTo(Carbon::parse('2027-03-08 07:00:00', 'America/Lima')->utc());
        $org = $this->registrarPropietario('p6-copy');
        $sedeA = Sede::where('organizacion_id', $org->id)->firstOrFail();
        $sedeBId = (int) $this->postJson('/api/sedes', [
            'nombre' => 'Sede Oeste',
            'codigo' => 'OES',
            'zona_horaria' => 'America/Lima',
        ])->assertCreated()->json('id');
        $owner = Personal::where('organizacion_id', $org->id)->firstOrFail();
        $rol = Rol::where('organizacion_id', $org->id)->where('nombre', 'Entrenador')->firstOrFail();

        $this->post('/personal', [
            'nombre' => 'Lucía Copy',
            'correo' => 'lucia.copy@fitnesscat.local',
            'contrasena' => 'Secreto123!',
            'rol_id' => $rol->id,
            'sede_ids' => [$sedeA->id, $sedeBId],
        ])->assertRedirect()->assertSessionHas('exito');
        $lucia = Personal::where('organizacion_id', $org->id)->where('id', '!=', $owner->id)->firstOrFail();

        // Week 1 (2027-03-08..14): manual shift for owner in Sede A, manual shift for Lucia in Sede B, and fixed rule for Lucia in Sede A
        $this->post('/asistencia/horarios', [
            'sede_id' => $sedeA->id,
            'personal_id' => $owner->id,
            'desde' => '2027-03-09',
            'hasta' => '2027-03-09',
            'inicio' => '14:00',
            'fin' => '22:00',
        ])->assertRedirect();

        $this->post('/asistencia/horarios', [
            'sede_id' => $sedeBId,
            'personal_id' => $lucia->id,
            'desde' => '2027-03-10',
            'hasta' => '2027-03-10',
            'inicio' => '08:00',
            'fin' => '17:00',
        ])->assertRedirect();

        $this->post('/horarios/fijos', [
            'sede_id' => $sedeA->id,
            'personal_id' => $lucia->id,
            'inicio' => '06:00',
            'fin' => '14:00',
            'dias' => [1, 2, 3, 4, 5],
        ])->assertRedirect();

        // Materialize Week 1 fixed shifts for Lucia in Sede A so both manual and fixed rows exist in Week 1
        $this->get('/asistencia?sede_id='.$sedeA->id.'&mes=2027-03')->assertOk();

        // Copy Week 1 -> Week 2 (2027-03-15) in Sede A
        $this->from('/horarios?semana=2027-03-15')->post('/horarios/copiar-semana', [
            'sede_id' => $sedeA->id,
            'semana_destino' => '2027-03-15',
        ])->assertRedirect('/horarios?semana=2027-03-15')
            ->assertSessionHas('exito', 'Semana copiada: 1 turno creado.');

        // Owner's manual shift cloned to 2027-03-16 in Sede A
        $this->assertDatabaseHas('jornadas_personal', [
            'sede_id' => $sedeA->id,
            'personal_id' => $owner->id,
            'fecha' => '2027-03-16',
            'horario_fijo_id' => null,
        ]);
        // Sede B shift NOT copied into Sede A
        $this->assertDatabaseMissing('jornadas_personal', [
            'sede_id' => $sedeA->id,
            'personal_id' => $lucia->id,
            'fecha' => '2027-03-17',
        ]);
        // Fixed shifts NOT duplicated as manual rows in Week 2
        $this->assertSame(0, DB::table('jornadas_personal')->where('sede_id', $sedeA->id)->where('personal_id', $lucia->id)->whereBetween('fecha', ['2027-03-15', '2027-03-21'])->count());

        // Re-running skips existing without throwing
        $this->from('/horarios?semana=2027-03-15')->post('/horarios/copiar-semana', [
            'sede_id' => $sedeA->id,
            'semana_destino' => '2027-03-15',
        ])->assertRedirect('/horarios?semana=2027-03-15')
            ->assertSessionHas('info');
    }
}
