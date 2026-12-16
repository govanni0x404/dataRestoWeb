<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261221100000
 * Timestamp: 2026-12-21 10:00:00
 *
 * v1.104.0 (pedido del usuario: "que se cargue como una línea de subreceta solamente, así si cambio un insumo de la
 * subreceta, al grabar la edición las recetas se actualizan automáticamente"; "quiero que estén las 2 opciones").
 *
 * - subreceta_web.vinculada  true  = en la receta entra como UNA línea (receta_subreceta_web, con sus porciones) y al
 *                                    grabar la subreceta se actualizan sola las recetas que la usan.
 *                            false = como antes: en la receta se copian sus insumos y la receta queda independiente.
 *
 * Las subrecetas que ya tienen recetas enlazadas (formato anterior de receta_subreceta_web) quedan como vinculadas:
 * ya funcionaban así. Las demás quedan en false: nada cambia para ellas.
 * IF NOT EXISTS: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_subreceta_vinculada_web extends CI_Migration
{
	public function up()
	{
		if (!$this->tabla('subreceta_web')) return;
		$this->ejecutar('ALTER TABLE public.subreceta_web ADD COLUMN IF NOT EXISTS vinculada boolean NOT NULL DEFAULT false',
			'ADD COLUMN subreceta_web.vinculada');
		if (!$this->existe('subreceta_web', 'vinculada')) {
			throw new RuntimeException(__METHOD__ . ': no se pudo crear subreceta_web.vinculada. Se reintenta en la próxima ejecución.');
		}
		if ($this->tabla('receta_subreceta_web')) {
			$this->ejecutar('UPDATE public.subreceta_web s SET vinculada = true WHERE vinculada IS NOT TRUE
				AND EXISTS (SELECT 1 FROM public.receta_subreceta_web r WHERE r.id_subreceta = s.id_subreceta)',
				'UPDATE subreceta_web.vinculada (recetas ya enlazadas)');
		}
	}

	public function down()
	{
		$this->db->query('ALTER TABLE public.subreceta_web DROP COLUMN IF EXISTS vinculada');
	}

	private function ejecutar($sql, $etiqueta)
	{
		$tag = __CLASS__;
		$resultado = null;
		$errorSql = '';
		try {
			$resultado = $this->db->query($sql);
		} catch (Throwable $e) {
			$resultado = false;
			$errorSql = $e->getMessage();
		}
		if ($resultado === false) {
			if ($errorSql === '' && method_exists($this->db, 'error')) {
				$err = $this->db->error();
				$errorSql = is_array($err) && !empty($err['message']) ? $err['message'] : 'sin detalle';
			}
			throw new RuntimeException("$tag: $etiqueta no se aplicó: $errorSql");
		}
		return $resultado;
	}

	private function tabla($tabla)
	{
		$q = $this->db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?", array($tabla));
		$fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
		return $fila && (int)$fila->n > 0;
	}

	private function existe($tabla, $columna)
	{
		$q = $this->db->query(
			"SELECT count(*) AS n FROM information_schema.columns
			  WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
			array($tabla, $columna));
		$fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
		return $fila && (int)$fila->n > 0;
	}
}
