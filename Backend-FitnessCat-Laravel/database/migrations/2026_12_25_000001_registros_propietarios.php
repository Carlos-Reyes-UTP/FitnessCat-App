<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_propietarios', function (Blueprint $table) {
            $table->string('correo')->primary();
            $table->jsonb('datos');
            $table->string('contrasena_hash');
            $table->char('huella', 64)->nullable()->unique();
            $table->timestamp('enviado_en')->nullable();
            $table->timestamp('vence_en')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_propietarios');
    }
};
