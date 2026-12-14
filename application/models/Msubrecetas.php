<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Msubrecetas extends CI_Model
{
	public function disponible($db)
	{
		return $db->field_exists('id_subreceta_web', 'detalle_receta');
	}

	public function catalogo($db, $idReceta = 0, $conInsumos = false)
	{
		if (!$this->disponible($db)) return array();
		$costo = Mrecetas::SQL_COSTO_RECETA;
		$colInsumos = $conInsumos ? ', c.insumos' : '';
		$unidades = $conInsumos ? 'LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_receta' : '';
		$detalle = $conInsumos ? ", json_agg(json_build_object(
			'id_insumo', i.id_insumo, 'codigo', i.cbarra, 'nombre', i.nombre_insumo, 'unidad', u.nombre_umedida,
			'es_receta', i.esreceta IS TRUE,
			'cantidad_lote', d.cantidad, 'costo_unitario', $costo) ORDER BY i.nombre_insumo, d.id_insumo) AS insumos" : '';
		$subrecetas = $this->q($db, 'SELECT s.id_subreceta, s.nombre, s.rendimiento, rs.porciones,
				COALESCE(c.costo, 0) / s.rendimiento AS costo_porcion, COALESCE(c.costo, 0) AS costo_total,
				(SELECT count(*) FROM receta_subreceta_web v WHERE v.id_subreceta = s.id_subreceta) AS recetas' . $colInsumos . '
			FROM subreceta_web s
			LEFT JOIN receta_subreceta_web rs ON rs.id_subreceta = s.id_subreceta AND rs.id_receta = ?
			LEFT JOIN (
				SELECT d.id_subreceta, sum(d.cantidad * (' . $costo . ')) AS costo' . $detalle . '
				FROM detalle_subreceta_web d JOIN insumo i ON i.id_insumo = d.id_insumo ' . $unidades . '
				GROUP BY d.id_subreceta
			) c ON c.id_subreceta = s.id_subreceta
			ORDER BY s.nombre, s.id_subreceta', array($idReceta))->result_array();
		if ($conInsumos) {
			foreach ($subrecetas as &$fila) $fila['insumos'] = json_decode($fila['insumos'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
			unset($fila);
		}
		return $subrecetas;
	}

	public function obtener($db, $id)
	{
		if (!$this->disponible($db)) return null;
		$fila = $this->q($db, 'SELECT * FROM subreceta_web WHERE id_subreceta = ?', array($id))->row_array();
		if (!$fila) return null;
		$fila['insumos'] = $this->q($db, 'SELECT id_insumo, cantidad FROM detalle_subreceta_web
			WHERE id_subreceta = ? ORDER BY id_insumo', array($id))->result_array();
		return $fila;
	}

	public function grabar($db, $id, $cabecera, $insumos)
	{
		if (!$this->disponible($db)) throw new RuntimeException('Vuelve a iniciar sesión para actualizar el módulo de Subrecetas.');
		$debug = $db->db_debug;
		$db->db_debug = false;
		$db->trans_begin();
		try {
			$this->bloquearEdicion($db);
			if ($id > 0) {
				$r = $this->q($db, 'UPDATE subreceta_web SET nombre = ?, rendimiento = ?, preparacion = ?
					WHERE id_subreceta = ? RETURNING id_subreceta', array($cabecera['nombre'], $cabecera['rendimiento'], $cabecera['preparacion'], $id));
				if (!$r->row()) throw new RuntimeException('La subreceta ya no existe.');
			} else {
				$id = (int)$this->q($db, 'INSERT INTO subreceta_web (nombre, rendimiento, preparacion) VALUES (?, ?, ?) RETURNING id_subreceta',
					array($cabecera['nombre'], $cabecera['rendimiento'], $cabecera['preparacion']))->row()->id_subreceta;
			}
			$this->q($db, 'DELETE FROM detalle_subreceta_web WHERE id_subreceta = ?', array($id));
			foreach ($insumos as $idInsumo => $cantidad) {
				$r = $this->q($db, 'INSERT INTO detalle_subreceta_web (id_subreceta, id_insumo, cantidad)
					SELECT ?, id_insumo, ? FROM insumo WHERE id_insumo = ? AND vigente IS TRUE RETURNING id_insumo',
					array($id, $cantidad, $idInsumo));
				if (!$r->row()) throw new RuntimeException('Uno de los insumos no está vigente. Elige un insumo disponible.');
			}
			if (!$db->trans_commit()) throw new RuntimeException('No se pudo guardar la subreceta.');
			return $id;
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		} finally {
			$db->db_debug = $debug;
		}
	}

	/** Una receta y sus subrecetas pueden editarse desde pantallas distintas. Se sincronizan en la misma transacción. */
	public function bloquearEdicion($db)
	{
		$this->q($db, "SELECT pg_advisory_xact_lock(hashtext('resto.subrecetas_web'))");
	}

	public function reemplazarVinculos($db, $idReceta, $subrecetas)
	{
		$this->q($db, 'DELETE FROM receta_subreceta_web WHERE id_receta = ?', array($idReceta));
		foreach ($subrecetas as $idSubreceta => $porciones) {
			$r = $this->q($db, 'INSERT INTO receta_subreceta_web (id_receta, id_subreceta, porciones)
				SELECT ?, id_subreceta, ? FROM subreceta_web WHERE id_subreceta = ? RETURNING id_subreceta',
				array($idReceta, $porciones, $idSubreceta));
			if (!$r->row()) throw new RuntimeException('Una de las subrecetas ya no existe. Vuelve a abrir la receta.');
		}
		$this->actualizarInsumosReceta($db, $idReceta);
	}

	/**
	 * Conserva el formato de los clientes que todavía guardan vínculos y limpia sus filas anteriores cuando
	 * el editor nuevo guarda los insumos como líneas directas.
	 */
	private function actualizarInsumosReceta($db, $idReceta)
	{
		$this->q($db, 'DELETE FROM detalle_receta WHERE id_receta = ? AND id_subreceta_web IS NOT NULL', array($idReceta));
		$cantidad = '(d.cantidad * rs.porciones / s.rendimiento)';
		$costo = '(' . Mrecetas::SQL_COSTO_RECETA . ')';
		$this->q($db, "INSERT INTO detalle_receta (id_receta, id_insumo, cantidad, costo_pp, costo_total, es_receta, vigente, um_receta, id_subreceta_web)
			SELECT rs.id_receta, d.id_insumo, $cantidad, $costo, round($cantidad * $costo, 2), (i.esreceta IS TRUE), true, 0, rs.id_subreceta
			FROM receta_subreceta_web rs
			JOIN subreceta_web s ON s.id_subreceta = rs.id_subreceta
			JOIN detalle_subreceta_web d ON d.id_subreceta = rs.id_subreceta
			JOIN insumo i ON i.id_insumo = d.id_insumo
			WHERE rs.id_receta = ?", array($idReceta));
	}

	private function q($db, $sql, $binds = array())
	{
		$r = $db->query($sql, $binds);
		if ($r === false) {
			log_message('error', 'Subrecetas: ' . ($db->error()['message'] ?? 'Error de base de datos'));
			throw new RuntimeException('No se pudo guardar o consultar la subreceta. Intenta nuevamente.');
		}
		return $r;
	}
}
