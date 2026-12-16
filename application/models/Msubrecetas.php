<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Msubrecetas extends CI_Model
{
	public function disponible($db)
	{
		return $db->field_exists('id_subreceta_web', 'detalle_receta');
	}

	/** v1.104.0: ¿está la casilla «Actualizar las recetas que la usan» (migración 20261221100000)? */
	public function conVinculada($db)
	{
		return $this->disponible($db) && $db->field_exists('vinculada', 'subreceta_web');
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
		$vinculada = $this->conVinculada($db) ? 's.vinculada IS TRUE' : 'false';
		$subrecetas = $this->q($db, 'SELECT s.id_subreceta, s.nombre, s.rendimiento, rs.porciones, ' . $vinculada . ' AS vinculada,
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
		foreach ($subrecetas as &$fila) {
			$fila['vinculada'] = $fila['vinculada'] === true || $fila['vinculada'] === 't';
			if ($conInsumos) $fila['insumos'] = json_decode($fila['insumos'] ?? '[]', true, 512, JSON_THROW_ON_ERROR);
		}
		unset($fila);
		return $subrecetas;
	}

	public function obtener($db, $id)
	{
		if (!$this->disponible($db)) return null;
		$fila = $this->q($db, 'SELECT * FROM subreceta_web WHERE id_subreceta = ?', array($id))->row_array();
		if (!$fila) return null;
		$fila['insumos'] = $this->q($db, 'SELECT id_insumo, cantidad FROM detalle_subreceta_web
			WHERE id_subreceta = ? ORDER BY id_insumo', array($id))->result_array();
		$fila['vinculada'] = isset($fila['vinculada']) && ($fila['vinculada'] === true || $fila['vinculada'] === 't');
		$fila['recetas'] = (int)$this->q($db, 'SELECT count(*) AS n FROM receta_subreceta_web WHERE id_subreceta = ?', array($id))->row()->n;
		return $fila;
	}

	/** v1.104.0: subrecetas vinculadas de una receta (una línea cada una en el editor), con sus porciones e insumos. */
	public function deReceta($db, $idReceta)
	{
		if (!$this->disponible($db) || (int)$idReceta <= 0) return array();
		return array_values(array_filter($this->catalogo($db, (int)$idReceta, true), function ($s) { return $s['porciones'] !== null; }));
	}

	/**
	 * Guarda la subreceta. v1.104.0: devuelve ['id', 'actualizadas', 'desvinculadas'].
	 * - Vinculada (casilla «Actualizar las recetas que la usan»): las recetas que la usan se recalculan en la misma
	 *   transacción (insumos y costos). O se actualizan todas o ninguna.
	 * - Si se apaga la casilla: antes de aplicar el cambio, cada receta que la usaba se queda con los insumos que tenía,
	 *   como líneas normales, y deja de actualizarse.
	 */
	public function grabar($db, $id, $cabecera, $insumos)
	{
		if (!$this->disponible($db)) throw new RuntimeException('Vuelve a iniciar sesión para actualizar el módulo de Subrecetas.');
		$conVinculada = $this->conVinculada($db);
		$vinculada = $conVinculada && !empty($cabecera['vinculada']);
		$debug = $db->db_debug;
		$db->db_debug = false;
		$db->trans_begin();
		try {
			$this->bloquearEdicion($db);
			$actualizadas = 0;
			$desvinculadas = 0;
			if ($id > 0) {
				$antes = $this->q($db, 'SELECT ' . ($conVinculada ? 'vinculada IS TRUE' : 'false') . ' AS vinculada FROM subreceta_web
					WHERE id_subreceta = ? FOR UPDATE', array($id))->row();
				if (!$antes) throw new RuntimeException('La subreceta ya no existe.');
				$recetas = $this->recetasQueUsan($db, $id);
				if ($conVinculada && !$vinculada && $recetas) {
					$this->q($db, 'UPDATE detalle_receta SET id_subreceta_web = NULL WHERE id_subreceta_web = ?', array($id));
					$this->q($db, 'DELETE FROM receta_subreceta_web WHERE id_subreceta = ?', array($id));
					$desvinculadas = count($recetas);
				}
				$campos = 'nombre = ?, rendimiento = ?, preparacion = ?' . ($conVinculada ? ', vinculada = ?' : '');
				$valores = array($cabecera['nombre'], $cabecera['rendimiento'], $cabecera['preparacion']);
				if ($conVinculada) $valores[] = $vinculada ? 't' : 'f';
				$valores[] = $id;
				$this->q($db, "UPDATE subreceta_web SET $campos WHERE id_subreceta = ?", $valores);
			} else {
				$recetas = array();
				$id = (int)$this->q($db, 'INSERT INTO subreceta_web (nombre, rendimiento, preparacion' . ($conVinculada ? ', vinculada' : '') . ')
					VALUES (?, ?, ?' . ($conVinculada ? ', ?' : '') . ') RETURNING id_subreceta',
					array_merge(array($cabecera['nombre'], $cabecera['rendimiento'], $cabecera['preparacion']), $conVinculada ? array($vinculada ? 't' : 'f') : array()))->row()->id_subreceta;
			}
			$this->q($db, 'DELETE FROM detalle_subreceta_web WHERE id_subreceta = ?', array($id));
			foreach ($insumos as $idInsumo => $cantidad) {
				$r = $this->q($db, 'INSERT INTO detalle_subreceta_web (id_subreceta, id_insumo, cantidad)
					SELECT ?, id_insumo, ? FROM insumo WHERE id_insumo = ? AND vigente IS TRUE RETURNING id_insumo',
					array($id, $cantidad, $idInsumo));
				if (!$r->row()) throw new RuntimeException('Uno de los insumos no está vigente. Elige un insumo disponible.');
			}
			// Vinculada: las recetas que la usan toman el cambio (insumos y costos)
			if ($vinculada) {
				$this->load->model('Mrecetas');
				foreach ($recetas as $idReceta) {
					$this->actualizarInsumosReceta($db, $idReceta);
					$this->Mrecetas->recalcularCostos($db, $idReceta);
				}
				$actualizadas = count($recetas);
			}
			if (!$db->trans_commit()) throw new RuntimeException('No se pudo guardar la subreceta.');
			return array('id' => (int)$id, 'actualizadas' => $actualizadas, 'desvinculadas' => $desvinculadas);
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		} finally {
			$db->db_debug = $debug;
		}
	}

	/** v1.104.0: recetas que usan la subreceta como línea (ids). */
	public function recetasQueUsan($db, $idSubreceta)
	{
		return array_map('intval', array_column($this->q($db, 'SELECT id_receta FROM receta_subreceta_web WHERE id_subreceta = ? ORDER BY id_receta',
			array($idSubreceta))->result_array(), 'id_receta'));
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
			// v1.104.0: solo las vinculadas entran como línea (si alguien apagó la casilla mientras la receta estaba abierta, se avisa)
			$soloVinculadas = $this->conVinculada($db) ? ' AND vinculada IS TRUE' : '';
			$r = $this->q($db, 'INSERT INTO receta_subreceta_web (id_receta, id_subreceta, porciones)
				SELECT ?, id_subreceta, ? FROM subreceta_web WHERE id_subreceta = ?' . $soloVinculadas . ' RETURNING id_subreceta',
				array($idReceta, $porciones, $idSubreceta));
			if (!$r->row()) throw new RuntimeException('Una de las subrecetas ya no existe o ya no se actualiza sola. Cierra y vuelve a abrir la receta.');
		}
		$this->actualizarInsumosReceta($db, $idReceta);
	}

	/**
	 * Vuelve a armar las líneas de insumos que vienen de las subrecetas vinculadas de la receta (id_subreceta_web), con
	 * cantidad = cantidad de la subreceta x porciones / rendimiento. El stock, el costo, el Kardex, la app y el POS siguen
	 * leyendo detalle_receta como siempre; la pantalla de Recetas muestra una sola línea por subreceta.
	 */
	public function actualizarInsumosReceta($db, $idReceta)
	{
		$this->q($db, 'DELETE FROM detalle_receta WHERE id_receta = ? AND id_subreceta_web IS NOT NULL', array($idReceta));
		$this->alinearSecuenciaDetalle($db);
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

	/**
	 * v1.104.0: el POS y los scripts crean líneas de receta con número propio (máximo + 1) y el contador de la web puede
	 * quedar atrás: al insertar repetía un número («duplicate key pkdetallereceta») y la receta no se grababa. Antes de
	 * insertar se pone al día con el número más alto (nunca retrocede). Como Mgarzones con los usuarios.
	 */
	public function alinearSecuenciaDetalle($db)
	{
		$this->q($db, "SELECT setval(s, GREATEST((SELECT COALESCE(max(id_detalle_receta), 1) FROM detalle_receta), COALESCE(pg_sequence_last_value(s::regclass), 1)))
			FROM (SELECT COALESCE(pg_get_serial_sequence('public.detalle_receta', 'id_detalle_receta'),
				(SELECT substring(column_default from 'nextval\\(''([^'']+)''') FROM information_schema.columns
					WHERE table_schema = 'public' AND table_name = 'detalle_receta' AND column_name = 'id_detalle_receta')) AS s) x
			WHERE s IS NOT NULL");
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
