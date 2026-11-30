<?php
defined('BASEPATH') or exit('No direct script access allowed');

/** Kardex por insumo. PostgreSQL 10. El saldo y su auditoría se graban juntos. */
class Migration_kardex_insumo_web extends CI_Migration
{
    public function up()
    {
        $this->db->trans_begin();
        try {
            $this->ejecutar("SET LOCAL lock_timeout = '2s'");
            $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kardex_insumo_web (
                id_movimiento bigserial PRIMARY KEY,
                fecha timestamp without time zone NOT NULL DEFAULT (clock_timestamp() AT TIME ZONE 'America/Santiago'),
                id_insumo integer NOT NULL,
                id_bodega integer,
                id_usuario integer,
                usuario text,
                origen text NOT NULL,
                referencia integer,
                cantidad numeric NOT NULL
            )");
            $this->ejecutar("CREATE INDEX IF NOT EXISTS idx_kardex_insumo_web_fecha
                ON public.kardex_insumo_web (id_insumo, fecha DESC, id_movimiento DESC)");
            $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kardex_corte_web (
                fuente text PRIMARY KEY, ultimo_id bigint NOT NULL
            )");

            // Acota el historial anterior por ID. Una fecha de compra puede venir atrasada.
            foreach (array(
                'detalle_esbodega' => 'id_detalle_esbodega',
                'detalle_compra' => 'id_detalle_compra',
                'produccion' => 'id_produccion',
                'detalle_inventario' => 'id_detalle_inventario',
                'detalle_inventario_turno' => 'id_detalle_inventario_turno',
            ) as $tabla => $id) {
                $existe = $this->ejecutar('SELECT to_regclass(?) AS tabla', array('public.' . $tabla))->row();
                if (!$existe->tabla) continue;
                $this->ejecutar("LOCK TABLE public.$tabla IN SHARE MODE");
                $this->ejecutar("INSERT INTO public.kardex_corte_web (fuente, ultimo_id)
                    SELECT ?, COALESCE(max($id), 0) FROM public.$tabla ON CONFLICT (fuente) DO NOTHING", array($tabla));
            }

            $this->ejecutar(<<<'SQL'
CREATE OR REPLACE FUNCTION public.f_kardex_insumo_web() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog AS $$
-- @migracion 20261130170000
DECLARE
    contexto jsonb := NULLIF(current_setting('resto.kardex', true), '')::jsonb;
    origen text := COALESCE(contexto->>'origen', 'otro');
    anterior numeric := 0;
    nuevo numeric := 0;
    insumo integer;
    bodega integer;
    actor integer := NULLIF((contexto->>'usuario')::integer, 0);
BEGIN
    IF TG_OP <> 'INSERT' THEN
        anterior := COALESCE(OLD.saldo, 0)::numeric;
        insumo := OLD.id_insumo;
        bodega := OLD.id_bodega;
    END IF;
    IF TG_OP <> 'DELETE' THEN
        nuevo := COALESCE(NEW.saldo, 0)::numeric;
        insumo := NEW.id_insumo;
        bodega := NEW.id_bodega;
    END IF;

    -- Al reasignar una fila se retira el saldo de su ubicación original y se anota en la nueva.
    IF TG_OP = 'UPDATE' AND (OLD.id_insumo, OLD.id_bodega) IS DISTINCT FROM (NEW.id_insumo, NEW.id_bodega) THEN
        IF OLD.id_insumo IS NOT NULL AND anterior <> 0 THEN
            INSERT INTO public.kardex_insumo_web (id_insumo, id_bodega, origen, cantidad)
            VALUES (OLD.id_insumo, OLD.id_bodega, 'otro', -anterior);
        END IF;
        anterior := 0;
    END IF;

    IF insumo IS NOT NULL AND (round(nuevo - anterior, 9) <> 0 OR origen = 'cierre') THEN
        INSERT INTO public.kardex_insumo_web (id_insumo, id_bodega, id_usuario, usuario, origen, referencia, cantidad)
        VALUES (insumo, bodega, actor, (SELECT nombre_usuario FROM public.usuario WHERE id_usuario = actor),
            origen, (contexto->>'referencia')::integer, round(nuevo - anterior, 9));
    END IF;
    RETURN NULL;
END;
$$
SQL
            );
            $this->ejecutar('DROP TRIGGER IF EXISTS trg_kardex_insumo_web ON public.stock_insumo');
            $this->ejecutar('CREATE TRIGGER trg_kardex_insumo_web AFTER INSERT OR UPDATE OF saldo, id_insumo, id_bodega OR DELETE
                ON public.stock_insumo FOR EACH ROW EXECUTE PROCEDURE public.f_kardex_insumo_web()');
            $trigger = $this->ejecutar("SELECT 1 FROM pg_trigger WHERE tgname = 'trg_kardex_insumo_web'
                AND tgrelid = 'public.stock_insumo'::regclass AND tgenabled = 'O'")->row();
            if (!$trigger || !$this->db->trans_status() || !$this->db->trans_commit()) {
                throw new RuntimeException('No se pudo instalar el registro de movimientos del Kardex.');
            }
        } catch (Throwable $e) {
            $this->db->trans_rollback();
            throw $e;
        }
    }

    private function ejecutar($sql, $parametros = array())
    {
        $resultado = $this->db->query($sql, $parametros);
        if ($resultado === false) {
            throw new RuntimeException(__CLASS__ . ': ' . ($this->db->error()['message'] ?? 'Error SQL'));
        }
        return $resultado;
    }

    public function down()
    {
        // Se conserva el historial de stock.
    }
}
