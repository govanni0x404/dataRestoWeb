<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261223100000
 * Timestamp: 2026-12-23 10:00:00
 *
 * v1.108.0 (pedido del usuario: "que en la migración vea el seq id, y al consultar folios configurando se aumente para
 * empezar a vender de inmediato"): al subir la base de un cliente que vendía con el POS, el POS siguió mandando números
 * internos (el id de la venta) al mismo terminal de facturación después de copiar la base. La web empezaba con esos mismos
 * números y el proveedor rechazaba cada boleta ("ya se envió antes en este terminal").
 *
 * - ajuste_contador_venta_web: una sola fila (id = 1).
 *     contador_al_migrar  el contador de ventas (venta_id_venta_seq) cuando la base llegó a la web.
 *     pendiente           true si la base todavía no emitió nada desde la Caja web (recién subida). Mientras siga así,
 *                         Configuraciones > Facturación electrónica > Consultar folios adelanta el contador según los
 *                         folios que el POS usó después de la copia (Mdte::ajustarContadorVentas). Se apaga con la
 *                         primera boleta emitida desde la Caja web.
 *     usados              {cod_sii: documentos que el proveedor emitió después del último folio que trae la base}.
 *     contador_ajustado, ajustado_en, detalle: el último ajuste hecho (para mostrarlo y revisarlo).
 *
 * Una base que ya vende en la web queda con pendiente = false: no se le toca el contador.
 * Solo crea una tabla nueva: el POS de escritorio no la conoce y nada cambia para él.
 * IF NOT EXISTS / ON CONFLICT DO NOTHING: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_ajuste_contador_venta_web extends CI_Migration
{
	public function up()
	{
		if (!$this->tabla('venta')) return;
		$this->ejecutar("
			CREATE TABLE IF NOT EXISTS public.ajuste_contador_venta_web (
				id smallint PRIMARY KEY DEFAULT 1 CHECK (id = 1),
				contador_al_migrar bigint NOT NULL DEFAULT 0,
				pendiente boolean NOT NULL DEFAULT true,
				usados text NOT NULL DEFAULT '{}',
				contador_ajustado bigint,
				ajustado_en timestamp without time zone,
				detalle text,
				creado_en timestamp without time zone NOT NULL DEFAULT now()
			)
		", 'CREATE TABLE ajuste_contador_venta_web');
		// El contador de hoy (o la última venta, si el contador nunca se usó). Pendiente solo si la Caja web no emitió nada.
		$this->ejecutar("
			INSERT INTO public.ajuste_contador_venta_web (id, contador_al_migrar, pendiente)
			SELECT 1,
				GREATEST(COALESCE((SELECT max(id_venta) FROM public.venta), 0),
					COALESCE(pg_sequence_last_value(pg_get_serial_sequence('public.venta', 'id_venta')::regclass), 0)),
				NOT EXISTS (SELECT 1 FROM public.venta WHERE nombre_computador = 'CAJA WEB' AND COALESCE(folio_dte, 0) > 0)
			ON CONFLICT (id) DO NOTHING
		", 'INSERT ajuste_contador_venta_web');
		$q = $this->db->query('SELECT count(*) AS n FROM public.ajuste_contador_venta_web WHERE id = 1');
		$fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
		if (!$fila || (int)$fila->n !== 1) {
			throw new RuntimeException(__METHOD__ . ': ajuste_contador_venta_web quedó sin su fila. Se reintenta en la próxima ejecución.');
		}
	}

	public function down()
	{
		$this->db->query('DROP TABLE IF EXISTS public.ajuste_contador_venta_web');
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
}
