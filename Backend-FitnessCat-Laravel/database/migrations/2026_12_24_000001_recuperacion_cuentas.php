<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->bigInteger('version_sesion')->default(0);
        });
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->foreignId('usuario_id')->nullable()->unique()->constrained('usuarios')->cascadeOnDelete();
            $table->index('token');
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_tokens', function (Blueprint $table) {
            $table->dropIndex(['token']);
            $table->dropConstrainedForeignId('usuario_id');
        });
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('version_sesion');
        });
    }
};
