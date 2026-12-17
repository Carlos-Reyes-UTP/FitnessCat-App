<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_idempotentes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->cascadeOnDelete();
            $table->foreignId('personal_id')->constrained('personal');
            $table->string('operacion', 40);
            $table->string('clave', 120);
            $table->string('huella', 64);
            $table->unsignedBigInteger('resultado_id')->nullable();
            $table->timestamp('creado_en');
            $table->unique(['organizacion_id', 'operacion', 'clave'], 'solicitudes_idempotentes_clave_unica');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_idempotentes');
    }
};
