<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE invitaciones_personal ADD COLUMN respuesta varchar(10), ADD COLUMN respondida_en timestamp');
        DB::statement("ALTER TABLE invitaciones_personal ADD CONSTRAINT respuesta_coherente CHECK (
            (respuesta IS NULL AND respondida_en IS NULL) OR
            (respuesta IS NOT NULL AND respuesta IN ('aceptada', 'rechazada') AND respondida_en IS NOT NULL
                AND cancelada_en IS NULL AND huella IS NULL)
        )");
        DB::statement('DROP INDEX invitaciones_abiertas');
        DB::statement('CREATE UNIQUE INDEX invitaciones_abiertas ON invitaciones_personal (organizacion_id, lower(correo)) WHERE cancelada_en IS NULL AND respuesta IS NULL');
    }

    public function down(): void
    {
        DB::statement('UPDATE invitaciones_personal SET respuesta = NULL, cancelada_en = respondida_en, respondida_en = NULL WHERE respuesta IS NOT NULL');
        DB::statement('DROP INDEX invitaciones_abiertas');
        DB::statement('ALTER TABLE invitaciones_personal DROP COLUMN respuesta, DROP COLUMN respondida_en');
        DB::statement('CREATE UNIQUE INDEX invitaciones_abiertas ON invitaciones_personal (organizacion_id, lower(correo)) WHERE cancelada_en IS NULL');
    }
};
