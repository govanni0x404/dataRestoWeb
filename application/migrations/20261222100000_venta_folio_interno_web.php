<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261222100000
 * Timestamp: 2026-12-22 10:00:00
 *
 * v1.107.0 (pedido del usuario: "no quiero anularlas, ... la opción de ponerle folio 0 y reenviarlas para que tome el nuevo
 * folio y idseq"): una boleta pendiente cuyo número interno (el id de la venta) ya lo usó otro sistema en el mismo terminal
 * de facturación (ej. el POS del local, después de copiar la base) nunca se podía emitir.
 *
 * - venta.folio_interno_web  bigint  NULL = como siempre (al proveedor va el id de la venta).
 *                                     > 0 = número interno nuevo que le dio «Renumerar y reenviar» (Opciones > Documentos >
 *                                           Pendientes de envío), sacado del contador de ventas: se usa en ese envío y en
 *                                           sus reintentos (Mdte::numeroInterno). El id de la venta no cambia.
 *
 * Solo agrega una columna vacía: el POS de escritorio no la conoce y nada cambia para él.
 * IF NOT EXISTS: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_venta_folio_interno_web extends CI_Migration
{
	public function up()
	{
		if (!$this->tabla('venta')) return;
		$this->ejecutar('ALTER TABLE public.venta ADD COLUMN IF NOT EXISTS folio_interno_web bigint', 'ADD COLUMN venta.folio_interno_web');
		if (!$this->existe('venta', 'folio_interno_web')) {
			throw new RuntimeException(__METHOD__ . ': no se pudo crear venta.folio_interno_web. Se reintenta en la próxima ejecución.');
		}
	}

	public function down()
	{
		$this->db->query('ALTER TABLE public.venta DROP COLUMN IF EXISTS folio_interno_web');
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
