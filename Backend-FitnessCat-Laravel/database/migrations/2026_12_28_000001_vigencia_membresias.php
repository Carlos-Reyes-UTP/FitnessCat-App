<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('membresias', function (Blueprint $table) {
            $table->string('estado_vigencia', 16)->nullable();
            $table->date('proximo_cambio')->nullable();
            $table->index(['organizacion_id', 'proximo_cambio'], 'membresias_proximo_cambio');
        });
    }

    public function down(): void
    {
        Schema::table('membresias', function (Blueprint $table) {
            $table->dropIndex('membresias_proximo_cambio');
            $table->dropColumn(['estado_vigencia', 'proximo_cambio']);
        });
    }
};
