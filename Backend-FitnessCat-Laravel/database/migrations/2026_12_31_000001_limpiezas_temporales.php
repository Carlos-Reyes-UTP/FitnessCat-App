<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('limpiezas_temporales', function (Blueprint $table) {
            $table->id();
            $table->date('periodo');
            $table->boolean('simulacion');
            $table->timestamp('inicio_en');
            $table->timestamp('fin_en')->nullable();
            $table->jsonb('totales')->nullable();
            $table->unique(['periodo', 'simulacion']);
        });
        Schema::table('solicitudes_idempotentes', function (Blueprint $table) {
            $table->index('creado_en');
        });
        Schema::table('invitaciones_personal', function (Blueprint $table) {
            $table->index('vence_en');
        });
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
        Schema::table('invitaciones_personal', function (Blueprint $table) {
            $table->dropIndex(['vence_en']);
        });
        Schema::table('solicitudes_idempotentes', function (Blueprint $table) {
            $table->dropIndex(['creado_en']);
        });
        Schema::dropIfExists('limpiezas_temporales');
    }
};
