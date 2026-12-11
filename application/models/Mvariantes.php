<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 05-12-2026 (pedido de Carlos: combos, agrandar y bebidas, como rossipizzeria.cl/pedir): Carta > Tamaños.
 *
 * Un grupo de tamaños junta productos que son el mismo plato en distinto tamaño (ej. «Pizza Pepperoni»: Mediana y
 * Familiar). Cada tamaño SIGUE SIENDO un producto propio, con su precio por lista, receta, stock, impresora y DTE: nada
 * de eso cambia. El grupo solo sirve para elegir: en la Caja la grilla muestra una tarjeta por grupo y al tocarla se
 * elige el tamaño; en el tótem sale un producto con «Tamaño» para elegir (agrandar).
 *
 * Tablas (migración 20261205220000): variante_grupo_web (nombre, titulo = «Tamaño», vigente, eliminado) y en producto:
 * id_variante_grupo_web, variante_web (la etiqueta, ej. «Familiar») y orden_variante_web.
 */
class Mvariantes extends CI_Model
{
	const MAX_ITEMS = 8;

	/** Palabras que suelen ser el tamaño al final del nombre (para sugerir grupos) */
	const TAMANOS = '(?:\d+(?:[.,]\d+)?\s*(?:CM|CMS|CC|ML|LT|LTS|L|LITROS?|GR|G|KG|OZ)|PERSONAL|INDIVIDUAL|MEDIANA|MEDIANO|FAMILIAR|CHICA|CHICO|GRANDE|MEGA|JUMBO|XXL|XL|L|M|S|SIMPLE|DOBLE|TRIPLE|MINI|1\/2|MEDIA|ENTERA|PORCI[OÓ]N|UNIDAD)';

	private function db()
	{
		$this->load->helper('tenant');
		return get_tenant_db($this);
	}

	private function ok($r)
	{
		if ($r === false) throw new Exception('Error de base de datos');
		return $r;
	}

	public function disponible($db = null)
	{
		$db = $db ?: $this->db();
		$r = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public'
			AND ((table_name = 'variante_grupo_web' AND column_name = 'titulo') OR (table_name = 'producto' AND column_name IN ('id_variante_grupo_web', 'variante_web', 'orden_variante_web')))")->row();
		return $r && (int)$r->n === 4;
	}

	/** Precio de la lista pública (Configuraciones) o el del producto, como en Promos. */
	private function sqlPrecio()
	{
		return "COALESCE(NULLIF((SELECT dl.total FROM detalle_lprecio dl WHERE dl.id_producto = p.id_producto
			AND dl.id_lprecio = (SELECT id_lpreciopublico FROM configuracion LIMIT 1) LIMIT 1), 0), p.precio_bruto, 0)";
	}

	/** Los grupos con sus tamaños, los productos que se pueden poner y los grupos sugeridos por el nombre. */
	public function datos()
	{
		$db = $this->db();
		if (!$this->disponible($db)) return array('disponible' => false, 'grupos' => array(), 'productos' => array(), 'sugeridos' => array());
		$grupos = array();
		foreach ($db->query('SELECT id_variante_grupo, nombre, titulo, (vigente IS TRUE) AS vigente FROM variante_grupo_web
			WHERE eliminado IS NOT TRUE ORDER BY nombre')->result() as $g) {
			$grupos[(int)$g->id_variante_grupo] = array('id' => (int)$g->id_variante_grupo, 'nombre' => (string)$g->nombre, 'titulo' => (string)$g->titulo,
				'vigente' => $g->vigente === 't' || $g->vigente === true, 'productos' => array());
		}
		$productos = array();
		foreach ($db->query("SELECT p.id_producto, p.nombre_producto AS nombre, COALESCE(f.nombre_familia, '') AS familia, COALESCE(p.id_familia, 0) AS id_familia,
				" . $this->sqlPrecio() . " AS precio, COALESCE(p.id_variante_grupo_web, 0) AS grupo, COALESCE(p.variante_web, '') AS variante,
				COALESCE(p.orden_variante_web, 0) AS orden
			FROM producto p LEFT JOIN familia f ON f.id_familia = p.id_familia
			WHERE p.vigente IS TRUE AND COALESCE(p.id_menu, 0) = 0
			ORDER BY p.nombre_producto")->result() as $r) {
			$fila = array('id_producto' => (int)$r->id_producto, 'nombre' => (string)$r->nombre, 'familia' => (string)$r->familia,
				'id_familia' => (int)$r->id_familia, 'precio' => (int)$r->precio, 'grupo' => isset($grupos[(int)$r->grupo]) ? (int)$r->grupo : 0);
			$productos[] = $fila;
			if ($fila['grupo'] > 0) {
				$grupos[$fila['grupo']]['productos'][] = array('id_producto' => $fila['id_producto'], 'nombre' => $fila['nombre'], 'precio' => $fila['precio'],
					'variante' => (string)$r->variante, 'orden' => (int)$r->orden);
			}
		}
		foreach ($grupos as $k => $g) {
			usort($grupos[$k]['productos'], function ($a, $b) { return ($a['orden'] - $b['orden']) ?: ($a['precio'] - $b['precio']); });
		}
		return array('disponible' => true, 'grupos' => array_values($grupos), 'productos' => $productos, 'sugeridos' => $this->sugeridos($productos));
	}

	/**
	 * Grupos sugeridos por el nombre: productos de la misma familia, sin grupo, cuyo nombre es igual salvo el tamaño al
	 * final («PIZZA PEPPERONI - FAMILIAR», «PEPPERONI (32 CM)», «COCA COLA 1,5 LT»). Solo con 2 o más tamaños distintos.
	 */
	private function sugeridos($productos)
	{
		$por = array();
		foreach ($productos as $p) {
			if ($p['grupo'] > 0) continue;
			$n = trim(preg_replace('/\s+/u', ' ', mb_strtoupper($p['nombre'])));
			$base = $etq = '';
			if (preg_match('/^(.+?)\s*[-–]\s*([^-–]{1,30})$/u', $n, $m)) { $base = $m[1]; $etq = $m[2]; }
			elseif (preg_match('/^(.+?)\s*\(([^()]{1,30})\)$/u', $n, $m)) { $base = $m[1]; $etq = $m[2]; }
			elseif (preg_match('/^(.+?)\s+(' . self::TAMANOS . ')$/u', $n, $m)) { $base = $m[1]; $etq = $m[2]; }
			$base = trim($base); $etq = trim($etq);
			if ($base === '' || $etq === '' || mb_strlen($base) < 3) continue;
			// El tamaño no puede quedar cortado dentro de un paréntesis (ej. «HANROLL (CAMARON-QUESO - CEBOLLIN)»)
			if (substr_count($base, '(') !== substr_count($base, ')') || strpbrk($etq, '()') !== false) continue;
			$k = $p['id_familia'] . '|' . $base;
			if (!isset($por[$k])) $por[$k] = array('nombre' => $base, 'productos' => array());
			$por[$k]['productos'][] = array('id_producto' => $p['id_producto'], 'nombre' => $p['nombre'], 'precio' => $p['precio'],
				'variante' => mb_substr(mb_convert_case(mb_strtolower($etq), MB_CASE_TITLE), 0, 30));
		}
		$res = array();
		foreach ($por as $g) {
			$etqs = array_unique(array_map(function ($x) { return $x['variante']; }, $g['productos']));
			if (count($g['productos']) < 2 || count($etqs) !== count($g['productos']) || count($g['productos']) > self::MAX_ITEMS) continue;
			usort($g['productos'], function ($a, $b) { return $a['precio'] - $b['precio']; });
			$g['nombre'] = mb_substr($g['nombre'], 0, 60);
			$res[] = $g;
		}
		usort($res, function ($a, $b) { return strcmp($a['nombre'], $b['nombre']); });
		return $res;
	}

	/**
	 * Crea o edita un grupo: {id, nombre, titulo, vigente, items: [{id_producto, variante}]} (el orden de items es el orden
	 * en la Caja). Un producto que estaba en otro grupo se cambia a este; los que salen de este quedan sin grupo.
	 */
	public function grabar($d)
	{
		$db = $this->db();
		if (!$this->disponible($db)) return array('error' => 'Falta actualizar la base: cierra sesión y vuelve a entrar.');
		$id = (int)($d['id'] ?? 0);
		$nombre = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($d['nombre'] ?? ''))), 0, 60);
		$titulo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($d['titulo'] ?? ''))), 0, 30);
		if ($titulo === '') $titulo = 'Tamaño';
		$vigente = !isset($d['vigente']) || in_array((string)$d['vigente'], array('1', 'true', 't'), true);
		if ($nombre === '') return array('error' => 'Escribe el nombre del grupo (ej. Pizza Pepperoni)');
		$items = array();
		foreach (is_array($d['items'] ?? null) ? $d['items'] : array() as $it) {
			$ip = (int)($it['id_producto'] ?? 0);
			if ($ip <= 0 || isset($items[$ip])) continue;
			$etq = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($it['variante'] ?? ''))), 0, 30);
			if ($etq === '') return array('error' => 'Escribe el tamaño de cada producto (ej. Mediana, Familiar)');
			$items[$ip] = $etq;
		}
		if (count($items) < 2) return array('error' => 'Un grupo de tamaños necesita al menos 2 productos');
		if (count($items) > self::MAX_ITEMS) return array('error' => 'Un grupo puede tener hasta ' . self::MAX_ITEMS . ' tamaños');
		if (count(array_unique(array_map('mb_strtoupper', $items))) !== count($items)) return array('error' => 'Cada producto del grupo necesita un tamaño distinto');
		$ids = array_keys($items);
		$vigentes = $db->query('SELECT id_producto, nombre_producto, COALESCE(id_menu, 0) AS id_menu FROM producto WHERE vigente IS TRUE AND id_producto IN ('
			. implode(',', array_map('intval', $ids)) . ')')->result();
		if (count($vigentes) !== count($ids)) return array('error' => 'Algún producto ya no existe o no está vigente. Recarga la página.');
		foreach ($vigentes as $v) {
			if ((int)$v->id_menu > 0) return array('error' => $v->nombre_producto . ' es un menú: no puede ser un tamaño');
		}
		$db->trans_begin();
		try {
			if ($id > 0) {
				if (!$db->query('SELECT 1 FROM variante_grupo_web WHERE id_variante_grupo = ? AND eliminado IS NOT TRUE FOR UPDATE', array($id))->row()) {
					throw new Exception('El grupo ya no existe. Recarga la página.');
				}
				$this->ok($db->query('UPDATE variante_grupo_web SET nombre = ?, titulo = ?, vigente = ? WHERE id_variante_grupo = ?', array($nombre, $titulo, $vigente ? 't' : 'f', $id)));
			} else {
				$r = $db->query('INSERT INTO variante_grupo_web (nombre, titulo, vigente) VALUES (?, ?, ?) RETURNING id_variante_grupo', array($nombre, $titulo, $vigente ? 't' : 'f'))->row();
				if (!$r) throw new Exception('No se pudo crear el grupo');
				$id = (int)$r->id_variante_grupo;
			}
			// Los que salen del grupo quedan sin grupo
			$this->ok($db->query('UPDATE producto SET id_variante_grupo_web = NULL, variante_web = NULL, orden_variante_web = NULL
				WHERE id_variante_grupo_web = ? AND id_producto NOT IN (' . implode(',', array_map('intval', $ids)) . ')', array($id)));
			$orden = 0;
			foreach ($items as $ip => $etq) {
				$orden++;
				$this->ok($db->query('UPDATE producto SET id_variante_grupo_web = ?, variante_web = ?, orden_variante_web = ? WHERE id_producto = ?', array($id, $etq, $orden, $ip)));
			}
			if ($db->trans_status() === false) throw new Exception('No se pudo grabar el grupo');
			$db->trans_commit();
		} catch (Exception $e) {
			log_message('error', 'Mvariantes: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
			$db->trans_rollback();
			return array('error' => $e->getMessage());
		}
		return array('ok' => true, 'id' => $id);
	}

	/** Borra un grupo: sus productos quedan como productos sueltos (como antes de juntarlos). */
	public function eliminar($id)
	{
		$db = $this->db();
		if (!$this->disponible($db)) return array('error' => 'Falta actualizar la base: cierra sesión y vuelve a entrar.');
		$db->trans_begin();
		try {
			$this->ok($db->query('UPDATE producto SET id_variante_grupo_web = NULL, variante_web = NULL, orden_variante_web = NULL WHERE id_variante_grupo_web = ?', array((int)$id)));
			$this->ok($db->query('UPDATE variante_grupo_web SET eliminado = true, vigente = false WHERE id_variante_grupo = ?', array((int)$id)));
			if ($db->trans_status() === false) throw new Exception('No se pudo borrar el grupo');
			$db->trans_commit();
		} catch (Exception $e) {
			log_message('error', 'Mvariantes: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
			$db->trans_rollback();
			return array('error' => $e->getMessage());
		}
		return array('ok' => true);
	}
}
