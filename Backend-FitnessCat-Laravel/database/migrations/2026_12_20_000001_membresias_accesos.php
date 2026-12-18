<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['planes', 'membresias'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->integer('sesiones')->nullable();
                $table->time('hora_inicio')->nullable();
                $table->time('hora_fin')->nullable();
            });
            DB::statement("ALTER TABLE {$tabla} ADD CHECK (sesiones IS NULL OR sesiones > 0), ADD CHECK ((hora_inicio IS NULL AND hora_fin IS NULL) OR (hora_inicio IS NOT NULL AND hora_fin IS NOT NULL AND hora_fin > hora_inicio))");
        }
        Schema::create('pausas_membresia', function (Blueprint $t) {
            $t->id();
            $t->foreignId('organizacion_id');
            $t->foreignId('socio_id');
            $t->foreignId('membresia_id');
            $t->foreignId('personal_id');
            $t->date('fecha_inicio');
            $t->date('fin_exclusivo');
            $t->string('motivo');
            $t->timestamp('registrado_en');
            $t->foreign(['organizacion_id', 'socio_id', 'membresia_id'], 'pausa_membresia_fk')->references(['organizacion_id', 'socio_id', 'id'])->on('membresias');
            $t->foreign(['organizacion_id', 'personal_id'], 'pausa_personal_fk')->references(['organizacion_id', 'id'])->on('personal');
            $t->unique(['membresia_id', 'fecha_inicio']);
        });
        DB::statement('ALTER TABLE pausas_membresia ADD CHECK (fin_exclusivo > fecha_inicio)');
        Schema::table('registros_acceso', function (Blueprint $t) {
            $t->timestamp('salida_en')->nullable();
            $t->foreignId('salida_personal_id')->nullable();
            $t->foreign(['organizacion_id', 'salida_personal_id'], 'salida_personal_fk')->references(['organizacion_id', 'id'])->on('personal');
            $t->index(['organizacion_id', 'socio_id', 'ocurrido_en'], 'acceso_socio_fecha');
            $t->index(['membresia_id', 'resultado'], 'acceso_sesiones');
        });
        DB::statement("ALTER TABLE registros_acceso ADD CHECK ((salida_en IS NULL AND salida_personal_id IS NULL) OR (resultado='permitido' AND salida_en IS NOT NULL AND salida_personal_id IS NOT NULL AND salida_en >= ocurrido_en))");
    }

    public function down(): void
    {
        Schema::table('registros_acceso', function (Blueprint $t) {
            $t->dropIndex('acceso_socio_fecha');
            $t->dropIndex('acceso_sesiones');
            $t->dropColumn(['salida_en', 'salida_personal_id']);
        });
        Schema::dropIfExists('pausas_membresia');
        foreach (['planes', 'membresias'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn(['sesiones', 'hora_inicio', 'hora_fin']));
        }
    }
};
