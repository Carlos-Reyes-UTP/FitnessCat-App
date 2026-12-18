<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnos_caja', function (Blueprint $table) {
            $table->timestamp('alertado_en')->nullable();
        });
        DB::statement('CREATE INDEX turnos_pendientes_alerta ON turnos_caja (abierto_en) WHERE cerrado_en IS NULL AND alertado_en IS NULL');
        DB::statement('CREATE INDEX bitacora_turno_actividad ON bitacora_auditoria (turno_caja_id, registrado_en) WHERE turno_caja_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('bitacora_auditoria', function (Blueprint $table) {
            $table->dropIndex('bitacora_turno_actividad');
        });
        Schema::table('turnos_caja', function (Blueprint $table) {
            $table->dropIndex('turnos_pendientes_alerta');
            $table->dropColumn('alertado_en');
        });
    }
};
