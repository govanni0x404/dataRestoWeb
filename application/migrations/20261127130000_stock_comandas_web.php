<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_stock_comandas_web extends CI_Migration
{
	public function up()
	{
		$this->db->trans_begin();
		try {
			$this->ejecutar('ALTER TABLE public.detalle_cotizacion ADD COLUMN IF NOT EXISTS stock_comanda_web jsonb');
			$this->ejecutar('ALTER TABLE public.detalle_venta ADD COLUMN IF NOT EXISTS stock_comanda_web jsonb');
			$this->ejecutar('ALTER TABLE public.detalle_venta ADD COLUMN IF NOT EXISTS id_detalle_venta_origen_stock_web integer');
			// Se conserva la función instalada del POS y su comportamiento para filas sin consumo registrado.
			$this->ejecutar(<<<'SQL'
DO $$
DECLARE
	t record;
	definicion text;
BEGIN
	FOR t IN
		SELECT tg.tgname, tg.tgenabled, tg.tgtype, pg_get_triggerdef(tg.oid) AS definicion
		FROM pg_trigger tg JOIN pg_proc p ON p.oid = tg.tgfoid
		WHERE tg.tgrelid = 'public.detalle_venta'::regclass AND NOT tg.tgisinternal AND p.proname = 'f_addconsolidado'
	LOOP
		IF position('new.stock_comanda_web IS NULL' IN t.definicion) > 0 THEN
			CONTINUE;
		END IF;
		IF (t.tgtype & 1) = 0 OR (t.tgtype & 40) <> 0 THEN
			RAISE EXCEPTION 'El trigger % de detalle_venta tiene eventos incompatibles con el consumo de comandas', t.tgname;
		END IF;
		IF position(' WHEN (' IN t.definicion) > 0 THEN
			definicion := regexp_replace(t.definicion, ' WHEN \((.*)\) EXECUTE ', ' WHEN (NEW.stock_comanda_web IS NULL AND (\1)) EXECUTE ');
		ELSE
			definicion := regexp_replace(t.definicion, ' EXECUTE (FUNCTION|PROCEDURE) ', ' WHEN (NEW.stock_comanda_web IS NULL) EXECUTE \1 ');
		END IF;
		IF definicion = t.definicion THEN
			RAISE EXCEPTION 'No se pudo agregar la condición de stock al trigger %', t.tgname;
		END IF;
		EXECUTE format('DROP TRIGGER %I ON public.detalle_venta', t.tgname);
		EXECUTE definicion;
		CASE t.tgenabled
			WHEN 'D' THEN EXECUTE format('ALTER TABLE public.detalle_venta DISABLE TRIGGER %I', t.tgname);
			WHEN 'R' THEN EXECUTE format('ALTER TABLE public.detalle_venta ENABLE REPLICA TRIGGER %I', t.tgname);
			WHEN 'A' THEN EXECUTE format('ALTER TABLE public.detalle_venta ENABLE ALWAYS TRIGGER %I', t.tgname);
			ELSE NULL;
		END CASE;
	END LOOP;
END
$$
SQL
			);
			if (!$this->db->trans_commit()) throw new RuntimeException('No se pudo confirmar la migración de stock de comandas');
		} catch (Throwable $e) {
			$this->db->trans_rollback();
			throw $e;
		}
	}

	private function ejecutar($sql)
	{
		if ($this->db->query($sql) === false) {
			$error = $this->db->error();
			throw new RuntimeException(__CLASS__ . ': ' . ($error['message'] ?? 'Error de base de datos'));
		}
	}

	public function down()
	{
		// Las comandas abiertas y las ventas necesitan el registro para devolver sus insumos.
		log_message('info', __METHOD__ . ': se conserva el consumo registrado.');
	}
}
