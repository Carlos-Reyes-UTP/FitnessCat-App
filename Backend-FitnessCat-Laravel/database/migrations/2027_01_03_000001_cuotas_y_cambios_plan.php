<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE ofertas_comerciales
                ADD COLUMN limite_sedes integer CHECK (limite_sedes > 0),
                ADD COLUMN limite_personal integer CHECK (limite_personal > 0),
                ADD COLUMN limite_puntos_venta integer CHECK (limite_puntos_venta > 0);
            ALTER TABLE contratos_servicio
                ADD COLUMN oferta_renovacion_id bigint,
                ADD COLUMN cambio_solicitado_en timestamp,
                ADD COLUMN cambio_solicitado_por bigint REFERENCES usuarios(id),
                ADD CONSTRAINT oferta_renovacion_modalidad FOREIGN KEY (modalidad, oferta_renovacion_id)
                    REFERENCES ofertas_comerciales(modalidad, id),
                ADD CONSTRAINT cambio_renovacion_completo CHECK (
                    num_nonnulls(oferta_renovacion_id, cambio_solicitado_en, cambio_solicitado_por) IN (0, 3)
                );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE contratos_servicio DROP COLUMN oferta_renovacion_id,
                DROP COLUMN cambio_solicitado_en, DROP COLUMN cambio_solicitado_por;
            ALTER TABLE ofertas_comerciales DROP COLUMN limite_sedes,
                DROP COLUMN limite_personal, DROP COLUMN limite_puntos_venta;
        SQL);
    }
};
