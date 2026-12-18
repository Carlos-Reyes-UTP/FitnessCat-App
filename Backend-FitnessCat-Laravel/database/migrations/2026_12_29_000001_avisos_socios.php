<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avisos_socios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organizacion_id');
            $table->foreignId('socio_id');
            $table->foreignId('membresia_id');
            $table->foreign(['organizacion_id', 'socio_id', 'membresia_id'], 'aviso_membresia_fk')
                ->references(['organizacion_id', 'socio_id', 'id'])->on('membresias');
            $table->string('tipo', 20);
            $table->date('referencia');
            $table->boolean('simulacion');
            $table->unique(['organizacion_id', 'socio_id', 'membresia_id', 'tipo', 'referencia', 'simulacion'], 'aviso_socio_evento');
            $table->string('estado', 24)->default('pendiente');
            $table->integer('intentos')->default(0);
            $table->string('ultimo_error')->nullable();
            $table->timestamp('creado_en');
            $table->timestamp('actualizado_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos_socios');
    }
};
