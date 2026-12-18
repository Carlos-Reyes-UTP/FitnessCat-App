<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE ventas ADD COLUMN serie_ticket text,
                ADD COLUMN correlativo_ticket bigint CHECK (correlativo_ticket > 0),
                ADD COLUMN cabecera_ticket jsonb;
            ALTER TABLE detalles_venta ADD COLUMN nombre_ticket text;
            UPDATE detalles_venta d SET nombre_ticket = p.nombre FROM productos p WHERE p.id = d.producto_id;

            CREATE TABLE series_tickets (
                organizacion_id bigint NOT NULL,
                sede_id bigint NOT NULL,
                punto_venta_id bigint PRIMARY KEY,
                serie text NOT NULL,
                ultimo bigint NOT NULL CHECK (ultimo > 0),
                UNIQUE (organizacion_id, serie),
                FOREIGN KEY (organizacion_id, sede_id, punto_venta_id)
                    REFERENCES puntos_venta (organizacion_id, sede_id, id)
            );

            CREATE FUNCTION cabecera_venta(v ventas) RETURNS jsonb
            LANGUAGE sql STABLE SET search_path FROM CURRENT AS $$
                SELECT jsonb_build_object('organizacion', o.nombre, 'moneda', o.moneda,
                    'sede', s.nombre, 'punto', pv.nombre, 'cajero', u.nombre, 'cliente', c.nombre_completo)
                FROM organizaciones o
                JOIN sedes s ON s.organizacion_id = o.id AND s.id = v.sede_id
                JOIN puntos_venta pv ON pv.sede_id = s.id AND pv.id = v.punto_venta_id
                JOIN personal p ON p.organizacion_id = o.id AND p.id = v.personal_id
                JOIN usuarios u ON u.id = p.usuario_id
                LEFT JOIN socios c ON c.organizacion_id = o.id AND c.id = v.socio_id
                WHERE o.id = v.organizacion_id
            $$;

            WITH historico AS (
                SELECT id, row_number() OVER (PARTITION BY punto_venta_id ORDER BY vendido_en, id) AS numero
                FROM ventas
            )
            UPDATE ventas v SET correlativo_ticket = h.numero, cabecera_ticket = cabecera_venta(v),
                serie_ticket = 'T' || lpad(v.punto_venta_id::text, greatest(3, length(v.punto_venta_id::text)), '0')
            FROM historico h WHERE v.id = h.id;
            INSERT INTO series_tickets
                SELECT organizacion_id, sede_id, punto_venta_id, serie_ticket, max(correlativo_ticket)
                FROM ventas GROUP BY organizacion_id, sede_id, punto_venta_id, serie_ticket;
            ALTER TABLE ventas ALTER COLUMN serie_ticket SET NOT NULL,
                ALTER COLUMN correlativo_ticket SET NOT NULL, ALTER COLUMN cabecera_ticket SET NOT NULL,
                ADD UNIQUE (organizacion_id, serie_ticket, correlativo_ticket);

            CREATE FUNCTION numerar_ticket() RETURNS trigger LANGUAGE plpgsql SET search_path FROM CURRENT AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF (NEW.organizacion_id, NEW.sede_id, NEW.punto_venta_id, NEW.serie_ticket, NEW.correlativo_ticket, NEW.cabecera_ticket)
                        IS DISTINCT FROM
                       (OLD.organizacion_id, OLD.sede_id, OLD.punto_venta_id, OLD.serie_ticket, OLD.correlativo_ticket, OLD.cabecera_ticket) THEN
                        RAISE EXCEPTION 'No se puede reasignar un ticket emitido' USING ERRCODE = '23514';
                    END IF;
                    RETURN NEW;
                END IF;
                INSERT INTO series_tickets (organizacion_id, sede_id, punto_venta_id, serie, ultimo)
                VALUES (NEW.organizacion_id, NEW.sede_id, NEW.punto_venta_id,
                    'T' || lpad(NEW.punto_venta_id::text, greatest(3, length(NEW.punto_venta_id::text)), '0'), 1)
                ON CONFLICT (punto_venta_id) DO UPDATE SET ultimo = series_tickets.ultimo + 1
                RETURNING serie, ultimo INTO NEW.serie_ticket, NEW.correlativo_ticket;
                NEW.cabecera_ticket := cabecera_venta(NEW);
                RETURN NEW;
            END $$;
            CREATE TRIGGER ticket_venta BEFORE INSERT OR UPDATE ON ventas
                FOR EACH ROW EXECUTE FUNCTION numerar_ticket();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER ticket_venta ON ventas;
            DROP FUNCTION numerar_ticket();
            DROP FUNCTION cabecera_venta(ventas);
            DROP TABLE series_tickets;
            ALTER TABLE detalles_venta DROP COLUMN nombre_ticket;
            ALTER TABLE ventas DROP COLUMN cabecera_ticket, DROP COLUMN correlativo_ticket, DROP COLUMN serie_ticket;
        SQL);
    }
};
