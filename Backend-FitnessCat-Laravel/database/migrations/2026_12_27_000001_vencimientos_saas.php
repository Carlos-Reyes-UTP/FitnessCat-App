<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contratos_servicio', function (Blueprint $table) {
            $table->string('estado_saas', 24)->nullable();
            $table->date('vigencia_saas_hasta')->nullable();
            $table->boolean('aviso_saas')->nullable();
            $table->timestamp('revisado_saas_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contratos_servicio', function (Blueprint $table) {
            $table->dropColumn(['estado_saas', 'vigencia_saas_hasta', 'aviso_saas', 'revisado_saas_en']);
        });
    }
};
