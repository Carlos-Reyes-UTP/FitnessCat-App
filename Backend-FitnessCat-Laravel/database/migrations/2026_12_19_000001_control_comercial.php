<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizaciones', function (Blueprint $table) {
            $table->timestamp('suspendida_en')->nullable();
            $table->date('ultima_fecha_licencia')->nullable();
            $table->integer('version_licencia')->nullable();
            $table->string('instalacion_licencia')->nullable();
        });
        Schema::table('licencias_locales', function (Blueprint $table) {
            $table->timestamp('revocada_en')->nullable();
            $table->text('clave_firmada')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('licencias_locales', fn (Blueprint $table) => $table->dropColumn(['revocada_en', 'clave_firmada']));
        Schema::table('organizaciones', fn (Blueprint $table) => $table->dropColumn(['suspendida_en', 'ultima_fecha_licencia', 'version_licencia', 'instalacion_licencia']));
    }
};
