<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Migration_subrecetas_web extends CI_Migration
{
	public function up()
	{
		$this->db->trans_begin();
		try {
			$this->ejecutar('CREATE TABLE IF NOT EXISTS public.subreceta_web (
				id_subreceta serial PRIMARY KEY,
				nombre varchar(100) NOT NULL,
				rendimiento numeric(14,6) NOT NULL CHECK (rendimiento > 0),
				preparacion varchar(10000) NOT NULL DEFAULT \'\'
			)');
			$this->ejecutar('CREATE TABLE IF NOT EXISTS public.detalle_subreceta_web (
				id_subreceta integer NOT NULL REFERENCES public.subreceta_web (id_subreceta),
				id_insumo integer NOT NULL REFERENCES public.insumo (id_insumo),
				cantidad numeric(14,6) NOT NULL CHECK (cantidad > 0),
				PRIMARY KEY (id_subreceta, id_insumo)
			)');
			$this->ejecutar('CREATE TABLE IF NOT EXISTS public.receta_subreceta_web (
				id_receta integer NOT NULL REFERENCES public.receta (id_receta) ON DELETE CASCADE,
				id_subreceta integer NOT NULL REFERENCES public.subreceta_web (id_subreceta),
				porciones numeric(14,6) NOT NULL CHECK (porciones > 0),
				PRIMARY KEY (id_receta, id_subreceta)
			)');
			$this->ejecutar('CREATE INDEX IF NOT EXISTS receta_subreceta_web_sub_idx ON public.receta_subreceta_web (id_subreceta)');
			$this->ejecutar('ALTER TABLE public.detalle_receta ADD COLUMN IF NOT EXISTS id_subreceta_web integer');
			$this->ejecutar('CREATE INDEX IF NOT EXISTS detalle_receta_subreceta_web_idx ON public.detalle_receta (id_receta) WHERE id_subreceta_web IS NOT NULL');
			if (!$this->db->trans_commit()) throw new RuntimeException('No se pudo confirmar la migración de subrecetas');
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
		log_message('info', __METHOD__ . ': se conservan las subrecetas y sus insumos.');
	}
}
