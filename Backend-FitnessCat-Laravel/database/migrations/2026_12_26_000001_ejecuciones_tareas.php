<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ejecuciones_tareas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizacion_id')->constrained('organizaciones')->cascadeOnDelete();
            $table->string('tarea', 80);
            $table->date('periodo');
            $table->unique(['organizacion_id', 'tarea', 'periodo']);
            $table->string('estado', 20)->default('pendiente');
            $table->integer('intentos')->default(0);
            $table->timestamp('programada_en')->useCurrent();
            $table->timestamp('inicio_en')->nullable();
            $table->timestamp('fin_en')->nullable();
            $table->string('resultado')->nullable();
            $table->string('ultimo_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ejecuciones_tareas');
    }
};
