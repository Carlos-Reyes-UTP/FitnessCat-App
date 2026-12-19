<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE organizaciones
                ADD COLUMN tolerancia_dias integer NOT NULL DEFAULT 0 CHECK (tolerancia_dias BETWEEN 0 AND 365),
                ADD COLUMN matricula_tras_dias integer CHECK (matricula_tras_dias BETWEEN 1 AND 3650),
                ADD COLUMN matricula_centimos integer NOT NULL DEFAULT 0 CHECK (matricula_centimos BETWEEN 0 AND 99999999),
                ADD COLUMN abono_minimo_porcentaje integer NOT NULL DEFAULT 50 CHECK (abono_minimo_porcentaje BETWEEN 0 AND 100),
                ADD COLUMN plazo_saldo_dias integer DEFAULT 7 CHECK (plazo_saldo_dias BETWEEN 1 AND 3650),
                ADD CONSTRAINT matricula_tras_tolerancia CHECK (
                    (matricula_centimos = 0 AND matricula_tras_dias IS NULL) OR
                    (matricula_centimos > 0 AND matricula_tras_dias IS NOT NULL AND matricula_tras_dias > tolerancia_dias)
                );
            ALTER TABLE membresias
                ADD COLUMN matricula_centimos integer NOT NULL DEFAULT 0 CHECK (matricula_centimos BETWEEN 0 AND precio_centimos),
                ADD COLUMN abono_minimo_centimos bigint NOT NULL DEFAULT 0 CHECK (abono_minimo_centimos BETWEEN 0 AND precio_centimos),
                ADD COLUMN bloqueo_saldo_desde date;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE membresias DROP COLUMN matricula_centimos, DROP COLUMN abono_minimo_centimos, DROP COLUMN bloqueo_saldo_desde;
            ALTER TABLE organizaciones DROP CONSTRAINT matricula_tras_tolerancia,
                DROP COLUMN tolerancia_dias, DROP COLUMN matricula_tras_dias, DROP COLUMN matricula_centimos,
                DROP COLUMN abono_minimo_porcentaje, DROP COLUMN plazo_saldo_dias;
        SQL);
    }
};
