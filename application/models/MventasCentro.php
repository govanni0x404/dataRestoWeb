<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.126.0 (pedido del usuario: juntar las consultas de ventas en una vista con filtros y modales): Consultas > Ventas.
 * Una sola regla para todas las agrupaciones (antes cada pantalla tenía la suya y los totales no cuadraban entre ellas):
 *  - siempre fuera: las ventas anuladas;
 *  - fuera salvo que se pidan: cortesías, notas de crédito y documentos internos (no electrónicos);
 *  - el día "hasta" completo, en la zona horaria del sistema (antes algunas pantallas cortaban a las 00:00 del último día);
 *  - solo las cajas de la sucursal de los reportes.
 * Las consultas usan el índice de venta.fecha (migración 20261119130000) y agrupan en la base: un año de un local grande
 * (unas 120 mil ventas) responde en un par de segundos.
 */
class MventasCentro extends CI_Model
{
	/** Documentos electrónicos ante el SII (los demás son internos). Igual que Mcaja::COD_SII_ELECTRONICOS. */
	const COD_SII_ELECTRONICOS = array(33, 34, 39, 41, 46, 52, 56, 61);
	/** Máximo de filas del listado de ventas de un grupo (el detalle se abre venta por venta). */
	const MAX_VENTAS_GRUPO = 1000;

	/** Agrupaciones: clave => [nombre, nivel]. Nivel: venta, linea (productos) o pago (formas de pago). */
	public static function agrupaciones()
	{
		return array(
			'resumen' => array('Resumen del período', 'venta'),
			'dia' => array('Día', 'venta'),
			'mes' => array('Mes', 'venta'),
			'hora' => array('Hora del día', 'venta'),
			'dia_semana' => array('Día de la semana', 'venta'),
			'documento' => array('Tipo de documento', 'venta'),
			'forma_pago' => array('Forma de pago', 'pago'),
			'familia' => array('Familia', 'linea'),
			'producto' => array('Producto', 'linea'),
			'producto_mes' => array('Producto por mes', 'linea'),
			'garzon' => array('Garzón (con propinas)', 'venta'),
			'cajero' => array('Cajero', 'venta'),
			'caja' => array('Caja (turno)', 'venta'),
			'canal' => array('Canal de venta', 'venta'),
		);
	}

	private $db2;

	private function db()
	{
		if (!$this->db2) {
			$this->load->helper(array('tenant', 'sucursal_empresa'));
			$this->db2 = get_tenant_db($this);
		}
		return $this->db2;
	}

	/** Filtros que llegan del navegador, ya limpios. */
	public function filtros($in)
	{
		$fecha = function ($f, $def) {
			return is_string($f) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $f, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $f : $def;
		};
		$hoy = date('Y-m-d');
		$f = array(
			'desde' => $fecha($in['desde'] ?? '', $hoy),
			'hasta' => $fecha($in['hasta'] ?? '', $hoy),
			// v1.127.0: cada filtro es una lista ("3,5,8" o arreglo); vacía = todas (no filtra). En garzón el 0 es "sin garzón".
			'id_caja' => self::ids($in['id_caja'] ?? ''),
			'id_usuario' => self::ids($in['id_usuario'] ?? ''),
			'id_garzon' => self::ids($in['id_garzon'] ?? '', true),
			'id_fpago' => self::ids($in['id_fpago'] ?? ''),
			'id_tdocumento' => self::ids($in['id_tdocumento'] ?? ''),
			'id_familia' => self::ids($in['id_familia'] ?? ''),
			'cortesias' => !empty($in['cortesias']) && $in['cortesias'] !== '0' && $in['cortesias'] !== 'false',
			'nc' => !empty($in['nc']) && $in['nc'] !== '0' && $in['nc'] !== 'false',
			'internas' => !empty($in['internas']) && $in['internas'] !== '0' && $in['internas'] !== 'false',
		);
		if ($f['desde'] > $f['hasta']) list($f['desde'], $f['hasta']) = array($f['hasta'], $f['desde']);
		return $f;
	}

	/** Tipos de documento: [notas de crédito, internos] (ids). */
	private function tiposDocumento()
	{
		$nc = $internos = array();
		foreach ($this->db()->query('SELECT id_tdocumento, COALESCE(cod_sii, 0) AS cod, upper(COALESCE(nombre_tdocumento, \'\')) AS nombre FROM tdocumento')->result() as $t) {
			$id = (int)$t->id_tdocumento;
			// NC: la electrónica (61) y la interna de la Caja web ("NOTA DE CREDITO INTERNA") o del POS ("NC. INTERNA")
			if ((int)$t->cod === 61 || preg_match('/^(NOTA DE CR[EÉ]DITO|N\.? ?C\.?)(\s|$)/u', trim($t->nombre))) $nc[] = $id;
			if (!in_array((int)$t->cod, self::COD_SII_ELECTRONICOS, true)) $internos[] = $id;
		}
		return array($nc, $internos);
	}

	/** "3,5,8" o [3,5,8] → [3,5,8] (sin repetidos; a lo más 2000). */
	private static function ids($v, $conCero = false)
	{
		if (is_string($v) || is_numeric($v)) $v = explode(',', (string)$v);
		if (!is_array($v)) return array();
		$r = array();
		foreach ($v as $x) {
			if (!is_scalar($x) || !preg_match('/^\s*\d+\s*$/', (string)$x)) continue;
			$x = (int)$x;
			if ($x > 0 || ($conCero && $x === 0)) $r[$x] = $x;
		}
		return array_slice(array_values($r), 0, 2000);
	}

	private static function lista($ids)
	{
		return $ids ? implode(',', array_map('intval', $ids)) : '0';
	}

	/**
	 * WHERE de las ventas que entran (alias v), con sus parámetros. $sinFamilia: la familia se filtra en las líneas
	 * (agrupaciones por producto), no exigiendo que la venta tenga un producto de ella.
	 */
	private function donde($f, $sinFamilia = false)
	{
		$db = $this->db();
		$zona = date_default_timezone_get();
		$w = "v.fecha >= (?::date::timestamp AT TIME ZONE ?) AND v.fecha < ((?::date + 1)::timestamp AT TIME ZONE ?)
			AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'";
		$p = array($f['desde'], $zona, $f['hasta'], $zona);
		list($nc, $internos) = $this->tiposDocumento();
		if (!$f['nc']) $w .= ' AND v.id_tdocumento NOT IN (' . self::lista($nc) . ')';
		if (!$f['internas']) $w .= ' AND v.id_tdocumento NOT IN (' . self::lista($internos) . ')';
		if (!$f['cortesias']) {
			// Cortesía: marcada como tal o pagada solo con formas de pago de cortesía (las NC no tienen pagos: no se miran)
			$w .= ' AND v.es_cortesia IS NOT TRUE AND (v.id_tdocumento IN (' . self::lista($nc) . ') OR EXISTS (SELECT 1 FROM pago_venta pvc
				JOIN fpago fpc ON fpc.id_fpago = pvc.id_fpago WHERE pvc.id_venta = v.id_venta AND fpc.escortesia IS NOT TRUE))';
		}
		// Sucursal de los reportes: las cajas permitidas se calculan una vez (no una subconsulta por venta)
		$suc = reporte_caja_filtro_sql($db, 'cjf.id_caja');
		if ($suc !== '') $w .= " AND v.id_caja IN (SELECT cjf.id_caja FROM caja cjf WHERE 1 = 1$suc)";
		foreach (array('id_caja' => 'v.id_caja', 'id_usuario' => 'v.id_usuario', 'id_tdocumento' => 'v.id_tdocumento') as $k => $col) {
			if ($f[$k]) $w .= " AND $col IN (" . self::lista($f[$k]) . ')';
		}
		if ($f['id_garzon']) {
			$sinGarzon = in_array(0, $f['id_garzon'], true) ? ' OR COALESCE(v.id_usuario_garzon, 0) = 0' : '';
			$w .= ' AND (v.id_usuario_garzon IN (' . self::lista($f['id_garzon']) . ")$sinGarzon)";
		}
		if ($f['id_fpago']) $w .= ' AND EXISTS (SELECT 1 FROM pago_venta pvf WHERE pvf.id_venta = v.id_venta AND pvf.id_fpago IN (' . self::lista($f['id_fpago']) . '))';
		if ($f['id_familia'] && !$sinFamilia) {
			$w .= ' AND EXISTS (SELECT 1 FROM detalle_venta dvf JOIN producto pf ON pf.id_producto = dvf.id_producto WHERE dvf.id_venta = v.id_venta AND pf.id_familia IN (' . self::lista($f['id_familia']) . '))';
		}
		return array($w, $p);
	}

	/** Expresión y nombre visible del grupo, según la agrupación (alias v, td, p, f, fp, u, ug, cv). */
	private function grupo($agrupar)
	{
		$zona = $this->db()->escape(date_default_timezone_get());
		$local = "(v.fecha AT TIME ZONE $zona)";
		switch ($agrupar) {
			case 'dia': return array("to_char($local, 'YYYY-MM-DD')", "to_char($local, 'DD/MM/YYYY')");
			case 'mes': return array("to_char($local, 'YYYY-MM')", "to_char($local, 'MM/YYYY')");
			// La hora en que se registró (fecha_transaccion; las antiguas sin ella, la de la venta)
			case 'hora': return array("EXTRACT(HOUR FROM COALESCE(v.fecha_transaccion, v.fecha) AT TIME ZONE $zona)::int",
				"lpad(EXTRACT(HOUR FROM COALESCE(v.fecha_transaccion, v.fecha) AT TIME ZONE $zona)::int::text, 2, '0') || ':00 a ' || lpad(EXTRACT(HOUR FROM COALESCE(v.fecha_transaccion, v.fecha) AT TIME ZONE $zona)::int::text, 2, '0') || ':59'");
			case 'dia_semana': return array("EXTRACT(ISODOW FROM $local)::int",
				"(ARRAY['Lunes','Martes','Miércoles','Jueves','Viernes','Sábado','Domingo'])[EXTRACT(ISODOW FROM $local)::int]");
			case 'documento': return array('v.id_tdocumento', "COALESCE(NULLIF(btrim(td.nombre_tdocumento), ''), 'Sin tipo de documento')");
			case 'garzon': return array('COALESCE(v.id_usuario_garzon, 0)', "COALESCE(NULLIF(btrim(ug.nombre_usuario), ''), 'Sin garzón')");
			case 'cajero': return array('COALESCE(v.id_usuario, 0)', "COALESCE(NULLIF(btrim(u.nombre_usuario), ''), 'Sin usuario')");
			case 'caja': return array('COALESCE(v.id_caja, 0)', "'Caja N° ' || COALESCE(v.id_caja, 0)");
			case 'canal': return array('COALESCE(v.id_canal_venta, 0)', "COALESCE(NULLIF(btrim(cv.nombre_canal_venta), ''), 'Sin canal asignado')");
			case 'familia': return array('COALESCE(p.id_familia, 0)', "COALESCE(NULLIF(btrim(f.nombre_familia), ''), 'Sin familia')");
			case 'producto': return array('dv.id_producto', "COALESCE(NULLIF(btrim(p.nombre_producto), ''), 'Producto ' || dv.id_producto)");
			case 'producto_mes': return array("dv.id_producto || '|' || to_char($local, 'YYYY-MM')",
				"to_char($local, 'MM/YYYY') || ' · ' || COALESCE(NULLIF(btrim(p.nombre_producto), ''), 'Producto ' || dv.id_producto)");
			case 'forma_pago': return array('pv.id_fpago', "COALESCE(NULLIF(btrim(fp.nombre_fpago), ''), 'Forma de pago ' || pv.id_fpago)");
			default: return array("'total'", "'Total del período'");
		}
	}

	/** ¿Existe la tabla? (canal_venta no está en todas las bases). */
	private function hayTabla($t)
	{
		return (bool)$this->db()->query('SELECT 1 FROM information_schema.tables WHERE table_schema = current_schema() AND table_name = ?', array($t))->row();
	}

	/**
	 * Filas agrupadas y totales. Cada fila: clave (para abrir sus ventas), nombre, ventas, y montos según el nivel:
	 *  venta: neto, iva, descuento, propina, total; linea: cantidad (unidades), neto, iva, total; pago: monto, propina.
	 */
	public function agrupado($f, $agrupar)
	{
		$ag = self::agrupaciones();
		if (!isset($ag[$agrupar])) $agrupar = 'resumen';
		$nivel = $ag[$agrupar][1];
		list($clave, $nombre) = $this->grupo($agrupar);
		list($w, $p) = $this->donde($f, $nivel === 'linea');
		$db = $this->db();
		$joins = '';
		if ($agrupar === 'documento') $joins .= ' LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento';
		if ($agrupar === 'garzon') $joins .= ' LEFT JOIN usuario ug ON ug.id_usuario = v.id_usuario_garzon';
		if ($agrupar === 'cajero') $joins .= ' LEFT JOIN usuario u ON u.id_usuario = v.id_usuario';
		if ($agrupar === 'canal') {
			if ($this->hayTabla('canal_venta')) $joins .= ' LEFT JOIN canal_venta cv ON cv.id_canal_venta = v.id_canal_venta';
			else $nombre = "'Sin canal asignado'";
		}
		if ($nivel === 'linea') {
			$famLinea = '';
			if ($f['id_familia']) $famLinea = ' AND p.id_familia IN (' . self::lista($f['id_familia']) . ')';
			$sql = "SELECT $clave AS clave, min($nombre) AS nombre, count(DISTINCT v.id_venta) AS ventas,
					COALESCE(sum(dv.cantidad), 0) AS cantidad, COALESCE(round(sum(dv.subtotal_neto_con_descuento)), 0) AS neto,
					COALESCE(round(sum(dv.monto_iva)), 0) AS iva, COALESCE(round(sum(dv.total_bruto_con_descuento)), 0) AS total
				FROM venta v JOIN detalle_venta dv ON dv.id_venta = v.id_venta
				LEFT JOIN producto p ON p.id_producto = dv.id_producto LEFT JOIN familia f ON f.id_familia = p.id_familia
				WHERE $w$famLinea GROUP BY 1";
			$orden = $agrupar === 'producto_mes' ? 'clave' : 'total DESC';
		} elseif ($nivel === 'pago') {
			$sinCortesia = $f['cortesias'] ? '' : ' AND fp.escortesia IS NOT TRUE';
			if ($f['id_fpago']) $sinCortesia .= ' AND pv.id_fpago IN (' . self::lista($f['id_fpago']) . ')';
			$sql = "SELECT $clave AS clave, min($nombre) AS nombre, count(DISTINCT v.id_venta) AS ventas,
					COALESCE(sum(pv.monto_pagado - COALESCE(pv.propina, 0)), 0) AS monto, COALESCE(sum(pv.propina), 0) AS propina
				FROM venta v JOIN pago_venta pv ON pv.id_venta = v.id_venta JOIN fpago fp ON fp.id_fpago = pv.id_fpago
				WHERE $w$sinCortesia GROUP BY 1";
			$orden = 'monto DESC';
		} else {
			$sql = "SELECT $clave AS clave, min($nombre) AS nombre, count(*) AS ventas,
					COALESCE(round(sum(v.neto)), 0) AS neto, COALESCE(round(sum(v.iva)), 0) AS iva,
					COALESCE(round(sum(v.monto_descuento)), 0) AS descuento, COALESCE(round(sum(v.valor_propina)), 0) AS propina,
					COALESCE(round(sum(v.total)), 0) AS total
				FROM venta v$joins WHERE $w GROUP BY 1";
			$orden = in_array($agrupar, array('dia', 'mes', 'hora', 'dia_semana', 'caja'), true) ? 'clave' : 'total DESC';
		}
		$filas = $db->query("SELECT * FROM ($sql) g ORDER BY $orden, nombre", $p)->result_array();
		$num = array('ventas', 'cantidad', 'neto', 'iva', 'descuento', 'propina', 'total', 'monto');
		$totales = array_fill_keys($num, 0);
		foreach ($filas as &$r) {
			foreach ($num as $k) {
				if (!array_key_exists($k, $r)) continue;
				$r[$k] = $k === 'cantidad' ? round((float)$r[$k], 3) : (int)$r[$k];
				$totales[$k] += $r[$k];
			}
			$r['clave'] = (string)$r['clave'];
		}
		unset($r);
		// En líneas y pagos una venta cae en varias filas: el total de ventas es el de las ventas, no la suma
		if ($nivel !== 'venta') $totales['ventas'] = $this->contarVentas($f);
		$totales['cantidad'] = round($totales['cantidad'], 3);
		return array('agrupar' => $agrupar, 'nivel' => $nivel, 'filas' => $filas, 'totales' => $totales);
	}

	private function contarVentas($f)
	{
		list($w, $p) = $this->donde($f);
		return (int)$this->db()->query("SELECT count(*) AS n FROM venta v WHERE $w", $p)->row()->n;
	}

	/** Condición de una fila del agrupado (para listar sus ventas). */
	private function condicionGrupo($agrupar, $clave, &$p)
	{
		if ($agrupar === 'resumen' || $clave === '') return '';
		$zona = date_default_timezone_get();
		$local = 'v.fecha AT TIME ZONE ?';
		switch ($agrupar) {
			case 'dia': $p[] = $zona; $p[] = $clave; return " AND to_char($local, 'YYYY-MM-DD') = ?";
			case 'mes': $p[] = $zona; $p[] = $clave; return " AND to_char($local, 'YYYY-MM') = ?";
			case 'hora': $p[] = $zona; $p[] = (int)$clave; return ' AND EXTRACT(HOUR FROM COALESCE(v.fecha_transaccion, v.fecha) AT TIME ZONE ?)::int = ?';
			case 'dia_semana': $p[] = $zona; $p[] = (int)$clave; return " AND EXTRACT(ISODOW FROM $local)::int = ?";
			case 'documento': $p[] = (int)$clave; return ' AND v.id_tdocumento = ?';
			case 'garzon': $p[] = (int)$clave; return ' AND COALESCE(v.id_usuario_garzon, 0) = ?';
			case 'cajero': $p[] = (int)$clave; return ' AND COALESCE(v.id_usuario, 0) = ?';
			case 'caja': $p[] = (int)$clave; return ' AND COALESCE(v.id_caja, 0) = ?';
			case 'canal': $p[] = (int)$clave; return ' AND COALESCE(v.id_canal_venta, 0) = ?';
			case 'forma_pago': $p[] = (int)$clave; return ' AND EXISTS (SELECT 1 FROM pago_venta pvg WHERE pvg.id_venta = v.id_venta AND pvg.id_fpago = ?)';
			case 'familia': $p[] = (int)$clave;
				return ' AND EXISTS (SELECT 1 FROM detalle_venta dvg JOIN producto pg ON pg.id_producto = dvg.id_producto WHERE dvg.id_venta = v.id_venta AND COALESCE(pg.id_familia, 0) = ?)';
			case 'producto': $p[] = (int)$clave; return ' AND EXISTS (SELECT 1 FROM detalle_venta dvg WHERE dvg.id_venta = v.id_venta AND dvg.id_producto = ?)';
			case 'producto_mes':
				$partes = explode('|', $clave);
				$p[] = (int)$partes[0]; $p[] = $zona; $p[] = (string)($partes[1] ?? '');
				return " AND EXISTS (SELECT 1 FROM detalle_venta dvg WHERE dvg.id_venta = v.id_venta AND dvg.id_producto = ?) AND to_char($local, 'YYYY-MM') = ?";
		}
		return '';
	}

	/**
	 * Ventas una por una. Con $agrupar/$clave, las de esa fila del agrupado. Paginado (inicio, cantidad) con búsqueda
	 * por folio o número; devuelve también cuántas hay y su total.
	 */
	public function ventas($f, $agrupar = '', $clave = '', $inicio = 0, $cantidad = 50, $buscar = '')
	{
		$db = $this->db();
		list($w, $p) = $this->donde($f);
		$w .= $this->condicionGrupo($agrupar, (string)$clave, $p);
		$buscar = trim((string)$buscar);
		if ($buscar !== '' && ctype_digit($buscar)) {
			$w .= ' AND (v.folio = ? OR v.id_venta = ? OR v.folio_dte = ?)';
			$n = min((int)$buscar, 2147483647);
			array_push($p, $n, $n, $n);
		}
		$t = $db->query("SELECT count(*) AS n, COALESCE(round(sum(v.total)), 0) AS total FROM venta v WHERE $w", $p)->row();
		$zona = $db->escape(date_default_timezone_get());
		$filas = $db->query("SELECT v.id_venta, to_char(v.fecha AT TIME ZONE $zona, 'DD/MM/YYYY HH24:MI') AS fecha,
				COALESCE(td.nombre_tdocumento, '') AS documento, COALESCE(NULLIF(v.folio_dte, 0), v.folio, 0) AS folio,
				COALESCE(v.id_caja, 0) AS caja, COALESCE(u.nombre_usuario, '') AS cajero, COALESCE(ug.nombre_usuario, '') AS garzon,
				COALESCE(round(v.valor_propina), 0) AS propina, COALESCE(round(v.total), 0) AS total, (v.es_cortesia IS TRUE) AS cortesia,
				(SELECT string_agg(DISTINCT fpl.nombre_fpago, ', ') FROM pago_venta pvl JOIN fpago fpl ON fpl.id_fpago = pvl.id_fpago WHERE pvl.id_venta = v.id_venta) AS formas_pago
			FROM venta v LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN usuario u ON u.id_usuario = v.id_usuario LEFT JOIN usuario ug ON ug.id_usuario = v.id_usuario_garzon
			WHERE $w ORDER BY v.fecha DESC, v.id_venta DESC LIMIT ? OFFSET ?",
			array_merge($p, array(max(1, min(self::MAX_VENTAS_GRUPO, (int)$cantidad)), max(0, (int)$inicio))))->result_array();
		foreach ($filas as &$r) {
			foreach (array('id_venta', 'folio', 'caja', 'propina', 'total') as $k) $r[$k] = (int)$r[$k];
			$r['cortesia'] = $r['cortesia'] === 't' || $r['cortesia'] === true;
			$r['formas_pago'] = (string)$r['formas_pago'];
		}
		unset($r);
		return array('total_filas' => (int)$t->n, 'total' => (int)$t->total, 'filas' => $filas);
	}

	/**
	 * Ventas para el Excel, de a $cantidad, avanzando desde la última leída ($cursor = [fecha, id_venta] de la anterior;
	 * null = desde el comienzo). Sin OFFSET ni totales: cada parte tarda lo mismo aunque el año tenga 150 mil ventas.
	 * Devuelve [filas, cursor siguiente o null si no hay más].
	 */
	public function lote($f, $cursor, $cantidad)
	{
		$db = $this->db();
		list($w, $p) = $this->donde($f);
		if ($cursor) { $w .= ' AND (v.fecha, v.id_venta) < (?::timestamptz, ?)'; $p[] = $cursor[0]; $p[] = (int)$cursor[1]; }
		$zona = $db->escape(date_default_timezone_get());
		$filas = $db->query("SELECT v.id_venta, v.fecha::text AS fecha_orden, to_char(v.fecha AT TIME ZONE $zona, 'DD/MM/YYYY HH24:MI') AS fecha,
				COALESCE(td.nombre_tdocumento, '') AS documento, COALESCE(NULLIF(v.folio_dte, 0), v.folio, 0) AS folio,
				COALESCE(v.id_caja, 0) AS caja, COALESCE(u.nombre_usuario, '') AS cajero, COALESCE(ug.nombre_usuario, '') AS garzon,
				COALESCE(round(v.valor_propina), 0) AS propina, COALESCE(round(v.total), 0) AS total,
				(SELECT string_agg(DISTINCT fpl.nombre_fpago, ', ') FROM pago_venta pvl JOIN fpago fpl ON fpl.id_fpago = pvl.id_fpago WHERE pvl.id_venta = v.id_venta) AS formas_pago
			FROM venta v LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN usuario u ON u.id_usuario = v.id_usuario LEFT JOIN usuario ug ON ug.id_usuario = v.id_usuario_garzon
			WHERE $w ORDER BY v.fecha DESC, v.id_venta DESC LIMIT ?", array_merge($p, array(max(1, (int)$cantidad))))->result_array();
		$ultima = end($filas);
		return array($filas, count($filas) < $cantidad || !$ultima ? null : array($ultima['fecha_orden'], (int)$ultima['id_venta']));
	}

	/** Listas para los filtros. */
	public function catalogos()
	{
		$db = $this->db();
		$suc = reporte_caja_filtro_sql($db, 'c.id_caja');
		return array(
			'documentos' => $db->query("SELECT id_tdocumento AS id, nombre_tdocumento AS nombre FROM tdocumento WHERE para_venta IS TRUE OR cod_sii = 61
				OR upper(nombre_tdocumento) LIKE 'N%C%' ORDER BY nombre_tdocumento")->result_array(),
			'formas_pago' => $db->query('SELECT id_fpago AS id, nombre_fpago AS nombre FROM fpago ORDER BY nombre_fpago')->result_array(),
			'familias' => $db->query('SELECT id_familia AS id, nombre_familia AS nombre FROM familia ORDER BY nombre_familia')->result_array(),
			'usuarios' => $db->query('SELECT id_usuario AS id, nombre_usuario AS nombre FROM usuario ORDER BY nombre_usuario')->result_array(),
			'cajas' => $db->query("SELECT c.id_caja AS id, 'Caja N° ' || c.id_caja || ' · ' || to_char(c.fecha, 'DD/MM/YYYY') AS nombre
				FROM caja c WHERE c.fecha >= now() - interval '120 days'$suc ORDER BY c.id_caja DESC LIMIT 300")->result_array(),
		);
	}
}
