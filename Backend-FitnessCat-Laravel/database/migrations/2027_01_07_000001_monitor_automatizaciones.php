<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estado_automatizaciones', function (Blueprint $table): void {
            $table->string('proceso', 30)->primary();
            $table->timestampTz('ultima_senal');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estado_automatizaciones');
    }
};
