<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitaciones_personal', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('organizacion_id');
            $table->bigInteger('invitador_id');
            $table->foreign(['organizacion_id', 'invitador_id'])->references(['organizacion_id', 'id'])->on('personal');
            $table->string('correo');
            $table->jsonb('asignaciones');
            $table->char('huella', 64)->nullable()->unique();
            $table->timestamp('vence_en');
            $table->timestamp('cancelada_en')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX invitaciones_abiertas ON invitaciones_personal (organizacion_id, lower(correo)) WHERE cancelada_en IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('invitaciones_personal');
    }
};
