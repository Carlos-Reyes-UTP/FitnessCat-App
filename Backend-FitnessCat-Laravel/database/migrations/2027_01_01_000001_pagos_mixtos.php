<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE pagos ADD COLUMN grupo uuid, ADD COLUMN referencia varchar(100);
            CREATE INDEX pagos_grupo ON pagos (organizacion_id, grupo) WHERE grupo IS NOT NULL;
            ALTER TABLE devoluciones ADD COLUMN importe_centimos bigint, ADD COLUMN referencia varchar(100);
            UPDATE devoluciones d SET importe_centimos = p.importe_centimos FROM pagos p WHERE p.id = d.pago_id;
            ALTER TABLE devoluciones ALTER COLUMN importe_centimos SET NOT NULL,
                ADD CHECK (importe_centimos > 0), DROP CONSTRAINT devoluciones_pago_id_key;
            CREATE INDEX devoluciones_por_pago ON devoluciones (pago_id);
            COMMENT ON TABLE devoluciones IS 'Reembolsos totales o parciales por pago original.';
            CREATE FUNCTION validar_saldo_devolucion() RETURNS trigger LANGUAGE plpgsql SET search_path FROM CURRENT AS $$
            DECLARE cobrado bigint;
            BEGIN
                SELECT importe_centimos INTO STRICT cobrado FROM pagos WHERE id = NEW.pago_id FOR UPDATE;
                IF NEW.importe_centimos + (SELECT coalesce(sum(importe_centimos), 0) FROM devoluciones
                    WHERE pago_id = NEW.pago_id AND id <> NEW.id) > cobrado THEN
                    RAISE EXCEPTION 'El reembolso supera el saldo del pago' USING ERRCODE='23514';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER saldo_devolucion BEFORE INSERT OR UPDATE OF pago_id, importe_centimos ON devoluciones
                FOR EACH ROW EXECUTE FUNCTION validar_saldo_devolucion();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            LOCK TABLE pagos, devoluciones IN ACCESS EXCLUSIVE MODE;
            DO $$ BEGIN
                IF EXISTS (SELECT 1 FROM pagos WHERE grupo IS NOT NULL OR referencia IS NOT NULL)
                    OR EXISTS (SELECT 1 FROM devoluciones d JOIN pagos p ON p.id = d.pago_id
                        WHERE d.importe_centimos <> p.importe_centimos OR d.referencia IS NOT NULL) THEN
                    RAISE EXCEPTION 'Existen pagos mixtos, referencias o reembolsos parciales incompatibles con la versión anterior';
                END IF;
            END $$;
            DROP TRIGGER saldo_devolucion ON devoluciones;
            DROP FUNCTION validar_saldo_devolucion();
            DROP INDEX devoluciones_por_pago;
            ALTER TABLE devoluciones DROP COLUMN importe_centimos, DROP COLUMN referencia, ADD UNIQUE (pago_id);
            ALTER TABLE pagos DROP COLUMN grupo, DROP COLUMN referencia;
            COMMENT ON TABLE devoluciones IS 'Reembolso íntegro de un pago.';
        SQL);
    }
};
