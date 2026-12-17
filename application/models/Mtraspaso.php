<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Bodega > Traspasos (multisucursal, 05-12-2026): mueve insumos de una bodega a otra (central -> sucursal, o entre
 * sucursales). Tablas propias traspaso_bodega_web y detalle_traspaso_bodega_web (migración 20261205100000): las
 * transferencia_bodega del POS de escritorio pueden tener triggers propios en algunas bases.
 *
 *  - Origen: una bodega de la sucursal de trabajo o central. Destino: cualquier otra bodega (también de otra sucursal).
 *  - Todo o nada, en una transacción. Las filas de stock del origen se bloquean (FOR UPDATE) y no se deja saldo negativo.
 *  - El kardex de cada bodega lo registra el trigger de stock_insumo con el origen "traspaso" (kardex_contexto).
 *  - Cantidades en la unidad de inventario del insumo, con punto decimal.
 */
class Mtraspaso extends CI_Model
{
	const MAX_LINEAS = 200;

	private function db()
	{
		$this->load->helper(array('tenant', 'sucursal_empresa', 'kardex'));
		$db = get_tenant_db($this);
		$db->db_debug = FALSE;
		return $db;
	}

	private function q($db, $sql, $binds = array())
	{
		$r = $db->query($sql, $binds);
		if ($r === false) {
			$e = $db->error();
			log_message('error', 'Mtraspaso: ' . (isset($e['message']) ? $e['message'] : '') . ' | ' . preg_replace('/\s+/', ' ', $sql));
			throw new Exception('No se pudo completar la operación en la base de datos', 500);
		}
		return $r;
	}

	public function disponible($db = null)
	{
		$db = $db ?: $this->db();
		return suc_columna($db, 'traspaso_bodega_web', 'id_bodega_origen') && suc_columna($db, 'detalle_traspaso_bodega_web', 'cantidad');
	}

	/** Bodegas para elegir: origen (de la sucursal de trabajo y centrales) y destino (todas, con su sucursal). */
	public function bodegas()
	{
		$db = $this->db();
		$suc = sucursales_base($db);
		$conSuc = suc_columna($db, 'bodega', 'id_sucursal_intranet_web');
		$origen = array();
		$destino = array();
		$permitidas = array();
		foreach ($this->q($db, 'SELECT b.id_bodega FROM bodega b WHERE 1 = 1' . bodega_filtro_sql($db, 'b'))->result() as $b) $permitidas[(int)$b->id_bodega] = true;
		foreach ($this->q($db, 'SELECT b.id_bodega, b.nombre_bodega, ' . ($conSuc ? 'COALESCE(b.id_sucursal_intranet_web, 0)' : '0') . ' AS s
				FROM bodega b ORDER BY b.nombre_bodega, b.id_bodega')->result() as $b) {
			$s = (int)$b->s;
			$fila = array('id' => (int)$b->id_bodega, 'nombre' => (string)$b->nombre_bodega, 'id_sucursal' => $s,
				'sucursal' => $s > 0 ? (isset($suc[$s]) ? $suc[$s] : 'Sucursal ' . $s) : 'Central');
			$destino[] = $fila;
			if (isset($permitidas[(int)$b->id_bodega])) $origen[] = $fila;
		}
		$s = sucursal_trabajo($db);
		return array('disponible' => $this->disponible($db), 'origen' => $origen, 'destino' => $destino,
			'sucursal' => $s > 0 ? nombre_sucursal_base($db, $s) : '', 'multisucursal' => es_multisucursal($db));
	}

	/** Insumos vigentes por nombre, código de barras o id, con su stock en la bodega de origen. */
	/**
	 * v1.115.3 (pedido del usuario: "añade el buscador en el select" y el botón verde): con $todos = true devuelve todos los
	 * insumos vigentes (con su stock en la bodega de origen, código y grupo) para el combo con buscador y el buscador de
	 * insumos; sin él, como antes, los que coinciden con el texto (hasta 30).
	 */
	public function buscarInsumos($texto, $idBodega, $todos = false)
	{
		$db = $this->db();
		if ((int)$idBodega > 0 && !bodega_permitida($db, $idBodega)) return array();
		$texto = trim((string)$texto);
		if ($texto === '' && !$todos) return array();
		$binds = array((int)$idBodega);
		$donde = array('i.vigente IS NOT FALSE');
		if ($texto !== '') {
			foreach (array_slice(preg_split('/\s+/', mb_strtolower($texto)), 0, 5) as $p) {
				$donde[] = "(lower(i.nombre_insumo) LIKE ? OR lower(COALESCE(i.cbarra, '')) LIKE ? OR i.id_insumo::text = ?)";
				array_push($binds, '%' . $p . '%', '%' . $p . '%', $p);
			}
		}
		$res = array();
		foreach ($this->q($db, "SELECT i.id_insumo, i.nombre_insumo, COALESCE(i.cbarra, '') AS cbarra, COALESCE(g.nombre_grupo_insumo, '') AS grupo,
				COALESCE(u.nombre_umedida, '') AS umedida,
				trunc(round(COALESCE((SELECT sum(s.saldo) FROM stock_insumo s WHERE s.id_insumo = i.id_insumo AND s.id_bodega = ?), 0)::numeric, 9), 3) AS stock
			FROM insumo i LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_inventario
				LEFT JOIN grupo_insumo g ON g.id_grupo_insumo = i.id_grupo_insumo
			WHERE " . implode(' AND ', $donde) . '
			ORDER BY i.nombre_insumo, i.id_insumo LIMIT ' . ($todos ? 5000 : 30), $binds)->result() as $r) {
			$res[] = array('id' => (int)$r->id_insumo, 'nombre' => (string)$r->nombre_insumo, 'umedida' => (string)$r->umedida, 'stock' => (float)$r->stock,
				'cbarra' => (string)$r->cbarra, 'grupo' => (string)$r->grupo);
		}
		return $res;
	}

	/**
	 * Graba el traspaso. $lineas = [{id_insumo, cantidad}] (cantidad con punto decimal, unidad de inventario).
	 * @return array {ok, id_traspaso}
	 */
	public function grabar($idOrigen, $idDestino, $lineas, $observacion, $idUsuario)
	{
		$db = $this->db();
		if (!$this->disponible($db)) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		$idOrigen = (int)$idOrigen;
		$idDestino = (int)$idDestino;
		if ($idOrigen <= 0 || $idDestino <= 0) throw new Exception('Elige la bodega de origen y la de destino', 400);
		if ($idOrigen === $idDestino) throw new Exception('La bodega de origen y la de destino deben ser distintas', 400);
		foreach (array($idOrigen, $idDestino) as $b) {
			if (!$this->q($db, 'SELECT 1 FROM bodega WHERE id_bodega = ?', array($b))->row()) throw new Exception('Una de las bodegas ya no existe. Recarga la página.', 404);
		}
		if (!bodega_permitida($db, $idOrigen)) throw new Exception('La bodega de origen es de otra sucursal: el traspaso lo hace esa sucursal', 400);
		if (!is_array($lineas) || !$lineas) throw new Exception('Agrega al menos un insumo', 400);
		if (count($lineas) > self::MAX_LINEAS) throw new Exception('Máximo ' . self::MAX_LINEAS . ' insumos por traspaso', 400);
		// Se juntan los repetidos y se revisa todo antes de grabar
		$porInsumo = array();
		foreach (array_values($lineas) as $n => $l) {
			$fila = $n + 1;
			$id = (int)(isset($l['id_insumo']) ? $l['id_insumo'] : 0);
			$txt = self::numeroChile(isset($l['cantidad']) ? $l['cantidad'] : '');   // v1.64.0: la coma es decimal (1,5 = uno y medio)
			if ($id <= 0 || !is_numeric($txt) || (float)$txt <= 0 || (float)$txt >= 100000000) {
				throw new Exception("Línea $fila: elige el insumo y una cantidad mayor que 0", 400);
			}
			$porInsumo[$id] = round((isset($porInsumo[$id]) ? $porInsumo[$id] : 0) + (float)$txt, 6);
		}
		$nombres = array();
		foreach ($this->q($db, 'SELECT id_insumo, nombre_insumo FROM insumo WHERE id_insumo IN ?', array(array_keys($porInsumo)))->result() as $r) {
			$nombres[(int)$r->id_insumo] = (string)$r->nombre_insumo;
		}
		foreach (array_keys($porInsumo) as $id) if (!isset($nombres[$id])) throw new Exception('Un insumo ya no existe. Recarga la página.', 404);

		$db->trans_begin();
		try {
			$cab = $this->q($db, 'INSERT INTO traspaso_bodega_web (fecha, id_bodega_origen, id_bodega_destino, id_usuario, id_sucursal_intranet, observacion)
				VALUES (now(), ?, ?, ?, ?, ?) RETURNING id_traspaso',
				array($idOrigen, $idDestino, (int)$idUsuario, sucursal_trabajo($db) ?: null, mb_substr(trim((string)$observacion), 0, 250)))->row();
			$idTraspaso = (int)$cab->id_traspaso;
			kardex_contexto($db, 'traspaso', $idUsuario, $idTraspaso);
			ksort($porInsumo);   // siempre el mismo orden de bloqueo: dos traspasos a la vez no se traban
			foreach ($porInsumo as $id => $cant) {
				$filas = $this->q($db, 'SELECT id_stock_insumo, COALESCE(saldo, 0) AS saldo FROM stock_insumo WHERE id_insumo = ? AND id_bodega = ?
					ORDER BY id_stock_insumo FOR UPDATE', array($id, $idOrigen))->result();
				$saldo = 0.0;
				foreach ($filas as $f) $saldo += (float)$f->saldo;
				if (!$filas || $saldo + 0.0000001 < $cant) {
					throw new Exception('No alcanza el stock de ' . $nombres[$id] . ' en la bodega de origen (hay ' . decimales_max3($saldo) . ', se pide ' . decimales_max3($cant) . ')', 409);
				}
				// v1.64.0: con filas repetidas (mismo insumo y bodega) se descuenta de cada una hasta su saldo, para que ninguna
				// quede negativa (antes todo salía de la primera aunque el saldo se revisara sumando todas)
				$falta = $cant;
				foreach ($filas as $i => $f) {
					$quita = ($i === count($filas) - 1) ? $falta : min($falta, max(0.0, (float)$f->saldo));
					if ($quita <= 0) continue;
					$this->q($db, 'UPDATE stock_insumo SET cantidad_salida = COALESCE(cantidad_salida, 0) + ?,
							saldo = COALESCE(cantidad_entrada, 0) - (COALESCE(cantidad_salida, 0) + ?) WHERE id_stock_insumo = ?',
						array($quita, $quita, (int)$f->id_stock_insumo));
					$falta = round($falta - $quita, 6);
					if ($falta <= 0) break;
				}
				$dest = $this->q($db, 'SELECT id_stock_insumo FROM stock_insumo WHERE id_insumo = ? AND id_bodega = ? ORDER BY id_stock_insumo LIMIT 1 FOR UPDATE',
					array($id, $idDestino))->row();
				if ($dest) {
					$this->q($db, 'UPDATE stock_insumo SET cantidad_entrada = COALESCE(cantidad_entrada, 0) + ?,
							saldo = COALESCE(cantidad_entrada, 0) + ? - COALESCE(cantidad_salida, 0) WHERE id_stock_insumo = ?',
						array($cant, $cant, (int)$dest->id_stock_insumo));
				} else {
					$this->q($db, 'INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo) VALUES (?, ?, ?, 0, ?)',
						array($id, $idDestino, $cant, $cant));
				}
				$costo = $this->q($db, 'SELECT COALESCE(costo_neto_ppp, 0) AS c FROM insumo WHERE id_insumo = ?', array($id))->row();
				$this->q($db, 'INSERT INTO detalle_traspaso_bodega_web (id_traspaso, id_insumo, cantidad, costo_unitario) VALUES (?, ?, ?, ?)',
					array($idTraspaso, $id, $cant, $costo ? (float)$costo->c : 0));
			}
			if ($db->trans_status() === false) throw new Exception('No se pudo grabar el traspaso', 500);
			$db->trans_commit();
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		}
		log_message('info', "[TRASPASO] $idTraspaso: bodega $idOrigen -> $idDestino, " . count($porInsumo) . " insumo(s), usuario $idUsuario");
		return array('ok' => true, 'id_traspaso' => $idTraspaso);
	}

	/** Últimos traspasos que tocan bodegas de la sucursal de trabajo (o todos, con una sola sucursal). */
	public function historial($limite = 50)
	{
		$db = $this->db();
		if (!$this->disponible($db)) return array();
		$f = bodega_filtro_sql($db, 'bs');
		$donde = $f !== '' ? " WHERE (t.id_bodega_origen IN (SELECT bs.id_bodega FROM bodega bs WHERE 1 = 1$f)
			OR t.id_bodega_destino IN (SELECT bs.id_bodega FROM bodega bs WHERE 1 = 1$f))" : '';
		$res = array();
		foreach ($this->q($db, "SELECT t.id_traspaso, to_char(t.fecha, 'DD/MM/YYYY HH24:MI') AS fecha, COALESCE(bo.nombre_bodega, '') AS origen,
				COALESCE(bd.nombre_bodega, '') AS destino, COALESCE(u.nombre_usuario, '') AS usuario, COALESCE(t.observacion, '') AS observacion,
				(SELECT string_agg(i.nombre_insumo || ': ' || rtrim(rtrim(trunc(round(d.cantidad::numeric, 9), 3)::text, '0'), '.'), ', ' ORDER BY i.nombre_insumo)
					FROM detalle_traspaso_bodega_web d JOIN insumo i ON i.id_insumo = d.id_insumo WHERE d.id_traspaso = t.id_traspaso) AS detalle
			FROM traspaso_bodega_web t
			LEFT JOIN bodega bo ON bo.id_bodega = t.id_bodega_origen
			LEFT JOIN bodega bd ON bd.id_bodega = t.id_bodega_destino
			LEFT JOIN usuario u ON u.id_usuario = t.id_usuario
			$donde
			ORDER BY t.id_traspaso DESC LIMIT " . max(1, min(200, (int)$limite)))->result() as $r) {
			$res[] = array('id' => (int)$r->id_traspaso, 'fecha' => $r->fecha, 'origen' => $r->origen, 'destino' => $r->destino,
				'usuario' => $r->usuario, 'observacion' => $r->observacion, 'detalle' => (string)$r->detalle);
		}
		return $res;
	}

	/**
	 * v1.64.0: cantidad escrita como en Chile: la coma es decimal ("1,5" = 1.5) y el punto separa miles ("1.250,5").
	 * Sin coma, el punto es decimal ("1.5", como lo manda un input numérico). Devuelve el texto listo para is_numeric.
	 */
	public static function numeroChile($v)
	{
		$t = str_replace(' ', '', trim((string)$v));
		if (strpos($t, ',') !== false) $t = str_replace(',', '.', str_replace('.', '', $t));
		return $t;
	}
}
