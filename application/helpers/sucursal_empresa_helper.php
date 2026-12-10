<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sucursal de la caja para los documentos (11-11-2026, Configuraciones > Datos de la Empresa).
 *
 * La caja abierta con una caja de Control de cajas (caja.id_control_caja) pertenece a una sucursal de la intranet
 * (control_caja.id_sucursal = empresa_sucursal.id_sucursal_intranet). Boletas, facturas y tickets de esa caja llevan la
 * dirección, comuna, teléfono y código SII de esa sucursal. Emite siempre la empresa principal (la primera de la tabla
 * empresa, como antes): si la sucursal es de otra empresa, el documento queda con los datos de la empresa, como antes.
 * Sin la migración 20261111200000, sin caja de Control de cajas o sin dirección en la sucursal: todo como antes.
 */

/**
 * Sucursal de la intranet de una caja de Control de cajas, como expresión SQL: control_caja.id_sucursal_intranet
 * (migración 20261112090000); sin esa columna, control_caja.id_sucursal, donde se guardaba antes. $alias = alias de control_caja.
 */
function control_caja_sucursal_sql($db, $alias = 'cc')
{
	static $hay = array();
	$k = spl_object_hash($db);
	if (!isset($hay[$k])) {
		$r = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'control_caja'
			AND column_name = 'id_sucursal_intranet'");
		$hay[$k] = $r && $r->row();
	}
	$p = $alias !== '' ? $alias . '.' : '';
	return $hay[$k] ? "COALESCE({$p}id_sucursal_intranet, {$p}id_sucursal)" : "{$p}id_sucursal";
}

/** ¿Están las columnas para ligar caja -> control_caja -> empresa_sucursal? (una vez por conexión) */
function sucursal_empresa_disponible($db)
{
	static $hay = array();
	$k = spl_object_hash($db);
	if (!isset($hay[$k])) {
		$r = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public'
			AND ((table_name = 'caja' AND column_name = 'id_control_caja')
				OR (table_name = 'control_caja' AND column_name = 'id_sucursal')
				OR (table_name = 'empresa_sucursal' AND column_name IN ('id_sucursal_intranet', 'id_empresa', 'direccion', 'codigo_sii_manual')))");
		$f = $r ? $r->row() : null;
		$hay[$k] = $f && (int)$f->n === 6;
	}
	return $hay[$k];
}

/**
 * Sucursal (de la empresa principal) de la caja $idCaja, o null.
 * @return object|null nombre_sucursal, direccion, comuna, telefono, codigo_sii (el de la intranet o el completado aquí)
 */
function sucursal_de_caja($db, $idCaja)
{
	$idCaja = (int)$idCaja;
	if ($idCaja <= 0 || !sucursal_empresa_disponible($db)) return null;
	$suc = control_caja_sucursal_sql($db, 'cc');
	$r = $db->query("SELECT COALESCE(es.nombre_sucursal, '') AS nombre_sucursal, trim(COALESCE(es.direccion, '')) AS direccion,
			trim(COALESCE(co.nombre_comuna, es.comuna, '')) AS comuna, trim(COALESCE(es.telefono, '')) AS telefono,
			COALESCE(NULLIF(es.codigo_sii, 0), es.codigo_sii_manual, 0) AS codigo_sii
		FROM caja c
		JOIN control_caja cc ON cc.id_control_caja = c.id_control_caja
		JOIN empresa_sucursal es ON es.id_sucursal_intranet = $suc AND es.vigente IS NOT FALSE
		LEFT JOIN comuna co ON co.id_comuna = es.id_comuna AND es.id_comuna > 0
		WHERE c.id_caja = ? AND COALESCE($suc, 0) > 0
			AND es.id_empresa = (SELECT min(id_empresa) FROM empresa)
		ORDER BY es.id_empresa_sucursal LIMIT 1", array($idCaja));
	$s = $r ? $r->row() : null;
	if (!$s) return null;
	$s->codigo_sii = (int)$s->codigo_sii;
	return $s;
}

/**
 * La fila de empresa para imprimir, con la dirección / comuna / teléfono de la sucursal (si la sucursal tiene dirección).
 * No cambia el objeto recibido. Agrega codigo_sii_sucursal y nombre_sucursal_documento.
 */
function empresa_con_sucursal($empresa, $sucursal)
{
	if (!$empresa || !$sucursal) return $empresa;
	$e = clone $empresa;
	$e->codigo_sii_sucursal = (int)$sucursal->codigo_sii;
	$e->nombre_sucursal_documento = (string)$sucursal->nombre_sucursal;
	if ($sucursal->direccion !== '') {
		$e->direccion_empresa = $sucursal->direccion;
		// Sin comuna en la sucursal queda la de la empresa, igual que en el documento electrónico (CmnaOrigen)
		if ($sucursal->comuna !== '') $e->comuna = $sucursal->comuna;
	}
	if ($sucursal->telefono !== '') $e->telefono = $sucursal->telefono;
	return $e;
}

// ============================================================================================================
// Multisucursal (05-12-2026). Las sucursales vienen de la intranet: las de esta base están en empresa_sucursal
// (id_sucursal_intranet, la sincroniza Mempresas). Con UNA sola sucursal vigente (o sin la tabla) todo funciona como
// antes: ningún filtro se aplica. Con varias, cada cosa física (recinto, bodega, caja, agente de impresión) es de una
// sucursal o de todas (vacío), y cada pantalla trabaja con la "sucursal de trabajo" (sucursal_trabajo()).
// ============================================================================================================

/** ¿Existe la columna? Una vez por conexión. */
function suc_columna($db, $tabla, $columna)
{
	static $c = array();
	$k = spl_object_hash($db) . '|' . $tabla . '|' . $columna;
	if (!array_key_exists($k, $c)) {
		$r = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
			array((string)$tabla, (string)$columna));
		$c[$k] = (bool)($r && $r->row());
	}
	return $c[$k];
}

/** Sucursales vigentes de esta base (de la intranet): id_sucursal_intranet => nombre. Casa matriz primero. */
function sucursales_base($db)
{
	static $m = array();
	$k = spl_object_hash($db);
	if (!isset($m[$k])) {
		$m[$k] = array();
		if (suc_columna($db, 'empresa_sucursal', 'id_sucursal_intranet')) {
			$vig = suc_columna($db, 'empresa_sucursal', 'vigente') ? ' AND vigente IS NOT FALSE' : '';
			$matriz = suc_columna($db, 'empresa_sucursal', 'casa_matriz') ? 'bool_or(casa_matriz IS TRUE)' : 'false';
			$nombre = suc_columna($db, 'empresa_sucursal', 'nombre_sucursal') ? "max(NULLIF(trim(nombre_sucursal), ''))" : 'NULL';
			$r = $db->query("SELECT id_sucursal_intranet AS id, COALESCE($nombre, 'Sucursal ' || id_sucursal_intranet) AS nombre, $matriz AS matriz
				FROM empresa_sucursal WHERE COALESCE(id_sucursal_intranet, 0) > 0$vig
				GROUP BY id_sucursal_intranet ORDER BY 3 DESC, 2, 1");
			foreach ($r ? $r->result() : array() as $f) $m[$k][(int)$f->id] = (string)$f->nombre;
		}
	}
	return $m[$k];
}

/** ¿Tiene esta base más de una sucursal vigente? Con una sola, todo como antes. */
function es_multisucursal($db)
{
	return count(sucursales_base($db)) > 1;
}

/** Nombre de una sucursal de esta base ('' si no es de esta base). */
function nombre_sucursal_base($db, $idSucursal)
{
	$s = sucursales_base($db);
	return isset($s[(int)$idSucursal]) ? $s[(int)$idSucursal] : '';
}

/**
 * v1.72.2 (pedido del usuario: "tengo una caja para cada sucursal"): quien puede cambiar de sucursal en el menú puede tener
 * una caja abierta en cada sucursal; la Caja usa la de la sucursal elegida. Devuelve esa sucursal elegida (> 0) o 0 =
 * como antes (una sola caja abierta por usuario: una sola sucursal, sin elegir o sin permiso para elegir).
 */
function sucursal_caja_elegida($db)
{
	$CI = get_instance();
	$e = (int)$CI->session->userdata('id_sucursal_trabajo');
	if ($e <= 0 || !es_multisucursal($db) || !isset(sucursales_base($db)[$e]) || !puede_elegir_sucursal($db)) return 0;
	return $e;
}

/** v1.72.2: condición para la caja abierta del usuario (tabla caja con alias $alias): solo la de la sucursal elegida o sin sucursal. */
function caja_abierta_filtro_sql($db, $alias = 'c')
{
	$e = sucursal_caja_elegida($db);
	if ($e <= 0) return '';
	$suc = sucursal_caja_sql($db, $alias);
	return $suc === 'NULL' ? '' : " AND COALESCE($suc, 0) IN (0, $e)";
}

/** Sucursal (intranet) de la caja abierta del usuario en la Caja web, con caja de Control de cajas; 0 si no hay. */
function sucursal_caja_abierta($db, $idUsuario)
{
	$idUsuario = (int)$idUsuario;
	if ($idUsuario <= 0 || !suc_columna($db, 'caja', 'id_control_caja') || !suc_columna($db, 'control_caja', 'id_sucursal')) return 0;
	$suc = control_caja_sucursal_sql($db, 'cc');
	$r = $db->query("SELECT COALESCE($suc, 0) AS s FROM caja c JOIN control_caja cc ON cc.id_control_caja = c.id_control_caja
		WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = 'CAJA WEB' AND c.id_usuario = ?" . caja_abierta_filtro_sql($db, 'c') . " ORDER BY c.id_caja DESC LIMIT 1", array($idUsuario));
	$f = $r ? $r->row() : null;
	return $f ? (int)$f->s : 0;
}

/** Sucursal (intranet) de una caja de Control de cajas; 0 si no se sabe. */
function sucursal_control_caja($db, $idControlCaja)
{
	$idControlCaja = (int)$idControlCaja;
	if ($idControlCaja <= 0 || !suc_columna($db, 'control_caja', 'id_sucursal')) return 0;
	$r = $db->query('SELECT COALESCE(' . control_caja_sucursal_sql($db, 'cc') . ', 0) AS s FROM control_caja cc WHERE cc.id_control_caja = ?', array($idControlCaja));
	$f = $r ? $r->row() : null;
	return $f ? (int)$f->s : 0;
}

/**
 * Sucursal elegida por el usuario en el menú (solo administradores, ver SucursalTrabajo) o, si no eligió, la de la
 * intranet con que inició sesión. Solo si es una sucursal de esta base. 0 si no se sabe.
 */
function sucursal_sesion($db)
{
	$CI = get_instance();
	$suc = sucursales_base($db);
	// "Todas las sucursales" (-1, administradores o con el permiso de Privilegios): sin filtro, como antes
	if ((int)$CI->session->userdata('id_sucursal_trabajo') < 0 && count($suc) > 1 && puede_ver_todas_sucursales($db)) return 0;
	// 05-12-2026 (decisión 4): con sucursales asignadas en DataRestoWeb (usuario_sucursal_web), solo esas
	$propias = count($suc) > 1 ? usuario_sucursales($db, (int)$CI->session->userdata('id_usuario')) : array();
	foreach (array('id_sucursal_trabajo', 'id_sucursal') as $clave) {
		$s = (int)$CI->session->userdata($clave);
		if ($s > 0 && isset($suc[$s]) && (!$propias || in_array($s, $propias, true) || puede_ver_todas_sucursales($db))) return $s;
	}
	if ($propias) return $propias[0];
	return count($suc) === 1 ? (int)key($suc) : 0;
}

/**
 * Sucursal de trabajo: la de la caja abierta del usuario (Control de cajas); si no tiene, la elegida en el menú o la de la
 * intranet (sucursal_sesion). 0 = no se sabe: las pantallas muestran todo, como antes.
 */
function sucursal_trabajo($db)
{
	$CI = get_instance();
	$s = sucursal_caja_abierta($db, (int)$CI->session->userdata('id_usuario'));
	// Una caja de una sucursal que ya no es de esta base (o no vigente) no manda: se sigue con la de la sesión
	if ($s > 0 && isset(sucursales_base($db)[$s])) return $s;
	return sucursal_sesion($db);
}

/**
 * Condición SQL para mostrar solo lo de una sucursal: " AND COALESCE(<expr>, 0) IN (0, S)" (lo sin sucursal es de todas).
 * '' (todo, como antes) si la base tiene una sola sucursal o no se sabe la sucursal. $idSucursal null = sucursal_trabajo().
 * $soloPropias: sin el 0 (solo lo asignado a la sucursal).
 */
function sucursal_filtro_sql($db, $expr, $idSucursal = null, $soloPropias = false)
{
	if (!es_multisucursal($db)) return '';
	$s = $idSucursal === null ? sucursal_trabajo($db) : (int)$idSucursal;
	if ($s <= 0) return '';
	return $soloPropias ? " AND COALESCE($expr, 0) = $s" : " AND COALESCE($expr, 0) IN (0, $s)";
}

/**
 * v1.74.0 (pedido del usuario: "las mesas se deben poder manejar por sucursal"): sucursal de una mesa (alias $m, con su
 * recinto $r en LEFT JOIN) como expresión SQL: la de su recinto; sin recinto, la propia de la mesa (mesa.id_sucursal_intranet_web,
 * la sucursal donde se creó). NULL = de todas las sucursales.
 */
function sucursal_mesa_sql($db, $m = 'm', $r = 'r')
{
	$rec = suc_columna($db, 'recinto', 'id_sucursal_intranet_web') ? "$r.id_sucursal_intranet_web" : 'NULL';
	if (!suc_columna($db, 'mesa', 'id_sucursal_intranet_web')) return $rec;
	return "(CASE WHEN $r.id_recinto IS NOT NULL THEN $rec ELSE $m.id_sucursal_intranet_web END)";
}

/**
 * v1.74.0: sucursal para lo que se crea por sucursal (recintos, mesas): la de trabajo si la base tiene varias sucursales;
 * null = de todas (una sola sucursal, "Todas las sucursales" o sin sucursal conocida).
 */
function sucursal_para_nuevo($db)
{
	if (!es_multisucursal($db)) return null;
	$s = sucursal_trabajo($db);
	return $s > 0 ? $s : null;
}

/** v1.74.0: para las pantallas: {multi, id, nombre} de la sucursal que se está viendo (id 0 = todas). */
function sucursal_pantalla($db)
{
	if (!es_multisucursal($db)) return array('multi' => false, 'id' => 0, 'nombre' => '');
	$s = sucursal_trabajo($db);
	return array('multi' => true, 'id' => $s, 'nombre' => $s > 0 ? nombre_sucursal_base($db, $s) : 'Todas las sucursales');
}

/** Sucursal de una caja (tabla caja con alias $alias) como expresión SQL: la de su caja de Control de cajas; 'NULL' sin las columnas. */
function sucursal_caja_sql($db, $alias = 'c')
{
	if (!suc_columna($db, 'caja', 'id_control_caja') || !suc_columna($db, 'control_caja', 'id_sucursal')) return 'NULL';
	return '(SELECT ' . control_caja_sucursal_sql($db, 'ccs') . " FROM control_caja ccs WHERE ccs.id_control_caja = $alias.id_control_caja)";
}

/** Filtro de bodegas de una sucursal: las suyas y las centrales (sin sucursal). '' = todas (como antes). */
function bodega_filtro_sql($db, $alias = 'b', $idSucursal = null)
{
	if (!suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) return '';
	$p = $alias !== '' ? $alias . '.' : '';
	return sucursal_filtro_sql($db, $p . 'id_sucursal_intranet_web', $idSucursal);
}

/** id_bodega => sucursal de la bodega (0 = central). Vacío sin la columna. */
function bodegas_por_sucursal($db)
{
	static $m = array();
	$k = spl_object_hash($db);
	if (!isset($m[$k])) {
		$m[$k] = array();
		if (suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) {
			$r = $db->query('SELECT id_bodega, COALESCE(id_sucursal_intranet_web, 0) AS s FROM bodega');
			foreach ($r ? $r->result() : array() as $f) $m[$k][(int)$f->id_bodega] = (int)$f->s;
		}
	}
	return $m[$k];
}

/**
 * Configuración de una sucursal (Configuraciones > Sucursales). 0 = sin valor propio (se usa el de Configuraciones).
 * @return array id_bodega_venta, id_bodega_compra, id_bodega_merma, id_lprecio, id_dimpresion_caja
 */
function sucursal_config($db, $idSucursal)
{
	static $m = array();
	$vacio = array('id_bodega_venta' => 0, 'id_bodega_compra' => 0, 'id_bodega_merma' => 0, 'id_lprecio' => 0, 'id_dimpresion_caja' => 0);
	$idSucursal = (int)$idSucursal;
	if ($idSucursal <= 0 || !suc_columna($db, 'sucursal_config_web', 'id_sucursal_intranet')) return $vacio;
	$k = spl_object_hash($db) . '|' . $idSucursal;
	if (!isset($m[$k])) {
		$r = $db->query('SELECT COALESCE(id_bodega_venta, 0) AS id_bodega_venta, COALESCE(id_bodega_compra, 0) AS id_bodega_compra,
				COALESCE(id_bodega_merma, 0) AS id_bodega_merma, COALESCE(id_lprecio, 0) AS id_lprecio, COALESCE(id_dimpresion_caja, 0) AS id_dimpresion_caja
			FROM sucursal_config_web WHERE id_sucursal_intranet = ?', array($idSucursal));
		$f = $r ? $r->row_array() : null;
		$m[$k] = $f ? array_map('intval', $f) : $vacio;
	}
	return $m[$k];
}

/**
 * Bodega que descuenta una línea con varias sucursales (la regla del plan multisucursal):
 *  1) la del producto o receta, si es de la sucursal o central (o no se sabe de quién es);
 *  2) si es de OTRA sucursal: la bodega de venta de la sucursal (Configuraciones > Sucursales);
 *  3) sin bodega de venta en la sucursal: la del producto, como antes (Configuraciones > Sucursales lo avisa).
 * Con una sola sucursal o sin sucursal conocida devuelve la del producto, sin cambios.
 */
function bodega_para_sucursal($db, $idBodegaProducto, $idSucursal)
{
	$id = (int)$idBodegaProducto;
	$idSucursal = (int)$idSucursal;
	if ($idSucursal <= 0 || !es_multisucursal($db)) return $id;
	$mapa = bodegas_por_sucursal($db);
	$deQuien = isset($mapa[$id]) ? $mapa[$id] : 0;
	if ($id > 0 && ($deQuien === 0 || $deQuien === $idSucursal)) return $id;
	// 05-12-2026 (decisión 3): bodegas independientes. En esta sucursal, lo de la bodega $id sale de su equivalente
	// (Configuraciones > Sucursales > Bodegas equivalentes), si sigue siendo de la sucursal o central
	$eq = bodega_equivalente($db, $id, $idSucursal);
	if ($eq > 0 && (!isset($mapa[$eq]) || $mapa[$eq] === 0 || $mapa[$eq] === $idSucursal)) return $eq;
	$cfg = sucursal_config($db, $idSucursal);
	if ($cfg['id_bodega_venta'] > 0) return $cfg['id_bodega_venta'];
	return $id;
}

/**
 * ¿Puede este usuario ver todas las sucursales (elegir cualquiera en el menú, y "Todas las sucursales" en los reportes)?
 * Gerencia (rol 1), usuario administrador o un rol con "Ver todas las sucursales" en Privilegios (decisión 7). El permiso
 * se exige marcado (permiso_web_explicito): sin la tabla permiso_web nadie más lo tiene.
 */
function puede_ver_todas_sucursales($db)
{
	static $m = array();
	$CI = get_instance();
	$id = (int)$CI->session->userdata('id_usuario');
	$idRol = (int)$CI->session->userdata('id_rol');
	$k = spl_object_hash($db) . '|' . $id . '|' . $idRol;
	if (isset($m[$k])) return $m[$k];
	if ($idRol === 1) return $m[$k] = true;
	if ($id <= 0) return $m[$k] = false;
	$r = $db->query("SELECT 1 FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
		WHERE u.id_usuario = ? AND (u.esadmin IS TRUE OR r.nombre_rol ILIKE '%ADMIN%' OR r.nombre_rol ILIKE '%GERENCIA%') LIMIT 1", array($id));
	if ($r && $r->row()) return $m[$k] = true;
	$CI->load->helper('permisos_web');
	return $m[$k] = permiso_web_explicito($CI, 'TodasLasSucursales', $idRol);
}

/**
 * 05-12-2026 (decisión 4): sucursales del usuario asignadas en DataRestoWeb (Configuraciones > Sucursales > Usuarios,
 * tabla usuario_sucursal_web), solo las vigentes de esta base. Vacío = sin restricción (la de la intranet, como antes).
 */
function usuario_sucursales($db, $idUsuario)
{
	static $m = array();
	$idUsuario = (int)$idUsuario;
	if ($idUsuario <= 0 || !suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet')) return array();
	$k = spl_object_hash($db) . '|' . $idUsuario;
	if (!isset($m[$k])) {
		$m[$k] = array();
		$base = sucursales_base($db);
		$r = $db->query('SELECT id_sucursal_intranet AS s FROM usuario_sucursal_web WHERE id_usuario = ? ORDER BY id_sucursal_intranet', array($idUsuario));
		foreach ($r ? $r->result() : array() as $f) if (isset($base[(int)$f->s])) $m[$k][] = (int)$f->s;
		// En el orden de la lista de sucursales (casa matriz primero)
		$orden = array_flip(array_keys($base));
		usort($m[$k], function ($a, $b) use ($orden) { return $orden[$a] - $orden[$b]; });
	}
	return $m[$k];
}

/**
 * Sucursales que el usuario puede elegir en el menú: todas (si puede verlas todas) o las asignadas en DataRestoWeb (si son
 * más de una). id => nombre. Vacío = no elige.
 */
function sucursales_elegibles($db)
{
	if (!es_multisucursal($db)) return array();
	$base = sucursales_base($db);
	if (puede_ver_todas_sucursales($db)) return $base;
	$propias = usuario_sucursales($db, (int)get_instance()->session->userdata('id_usuario'));
	if (count($propias) < 2) return array();
	$res = array();
	foreach ($propias as $s) $res[$s] = $base[$s];
	return $res;
}

/**
 * ¿Puede el usuario trabajar en la sucursal $idSucursal (abrir caja, elegirla)? Sin sucursales asignadas en DataRestoWeb
 * o pudiendo ver todas: cualquiera de la base. Con una sola sucursal: siempre.
 */
function usuario_en_sucursal($db, $idSucursal)
{
	if (!es_multisucursal($db) || puede_ver_todas_sucursales($db)) return true;
	$propias = usuario_sucursales($db, (int)get_instance()->session->userdata('id_usuario'));
	return !$propias || in_array((int)$idSucursal, $propias, true);
}

/**
 * 05-12-2026 (decisión 3): bodega de la sucursal $idSucursal que reemplaza a la bodega $idBodega (de otra sucursal), según
 * bodega_equivalente_web. 0 = sin equivalente (se usa la bodega de venta de la sucursal).
 */
function bodega_equivalente($db, $idBodega, $idSucursal)
{
	static $m = array();
	if (!suc_columna($db, 'bodega_equivalente_web', 'id_bodega_sucursal')) return 0;
	$k = spl_object_hash($db);
	if (!isset($m[$k])) {
		$m[$k] = array();
		$r = $db->query('SELECT id_bodega, id_sucursal_intranet, id_bodega_sucursal FROM bodega_equivalente_web WHERE COALESCE(id_bodega_sucursal, 0) > 0');
		foreach ($r ? $r->result() : array() as $f) $m[$k][(int)$f->id_bodega . ':' . (int)$f->id_sucursal_intranet] = (int)$f->id_bodega_sucursal;
	}
	$c = (int)$idBodega . ':' . (int)$idSucursal;
	return isset($m[$k][$c]) ? $m[$k][$c] : 0;
}

/** ¿Puede este usuario elegir la sucursal de trabajo en el menú? Quien ve todas, o quien tiene más de una asignada. */
function puede_elegir_sucursal($db)
{
	return count(sucursales_elegibles($db)) > 0;
}

/**
 * Sucursal de la caja cuyo id es $exprIdCaja (expresión SQL, ej. 'v.id_caja'): la de su caja de Control de cajas.
 * 'NULL' sin las columnas. Para filtrar ventas, esperas, delivery y cierres por sucursal.
 */
function sucursal_de_id_caja_sql($db, $exprIdCaja)
{
	if (!suc_columna($db, 'caja', 'id_control_caja') || !suc_columna($db, 'control_caja', 'id_sucursal')) return 'NULL';
	return '(SELECT ' . control_caja_sucursal_sql($db, 'ccs') . " FROM caja cjs JOIN control_caja ccs ON ccs.id_control_caja = cjs.id_control_caja
		WHERE cjs.id_caja = $exprIdCaja)";
}

/**
 * Sucursal de un pedido (cotizacion con alias $c, su mesa con recinto $r) como la entiende el monitor de cocina: la del
 * recinto; si no tiene, la de su caja; si no, la guardada en el pedido (cotizacion.id_sucursal_intranet_web).
 */
function sucursal_pedido_sql($db, $c = 'c', $r = 'r')
{
	$partes = array();
	if (suc_columna($db, 'recinto', 'id_sucursal_intranet_web')) $partes[] = "NULLIF($r.id_sucursal_intranet_web, 0)";
	$caja = sucursal_de_id_caja_sql($db, "$c.id_caja");
	if ($caja !== 'NULL') $partes[] = "NULLIF($caja, 0)";
	if (suc_columna($db, 'cotizacion', 'id_sucursal_intranet_web')) $partes[] = "NULLIF($c.id_sucursal_intranet_web, 0)";
	return $partes ? 'COALESCE(' . implode(', ', $partes) . ', 0)' : '0';
}

/**
 * ¿Se puede usar la bodega $idBodega en la sucursal de trabajo? Con una sola sucursal (o sin la columna), siempre. Con
 * varias, sus bodegas y las centrales; no las de otra sucursal (salvo sin sucursal de trabajo conocida).
 */
function bodega_permitida($db, $idBodega, $idSucursal = null)
{
	$f = bodega_filtro_sql($db, 'b', $idSucursal);
	if ($f === '') return true;
	$r = $db->query("SELECT 1 FROM bodega b WHERE b.id_bodega = ?$f", array((int)$idBodega));
	return (bool)($r && $r->row());
}

/**
 * Sucursal de los reportes: la elegida en el menú por un administrador ("Todas las sucursales" = 0: sin filtro); si no
 * eligió, la de trabajo (caja abierta o intranet). 0 = todas (como antes).
 */
function sucursal_reporte($db)
{
	if (!es_multisucursal($db)) return 0;
	$CI = get_instance();
	$elegida = (int)$CI->session->userdata('id_sucursal_trabajo');
	if ($elegida < 0 && puede_ver_todas_sucursales($db)) return 0;
	if ($elegida > 0 && isset(sucursales_elegibles($db)[$elegida])) return $elegida;
	return sucursal_trabajo($db);
}

/**
 * Filtro de reportes para lo grabado por una caja (id de la caja en $exprIdCaja, ej. 'v.id_caja'): solo lo de cajas de la
 * sucursal de los reportes. Lo de cajas sin sucursal (POS de escritorio, cajas sin Control de cajas) sale solo en "Todas",
 * así la suma de las sucursales cuadra con el total. '' = sin filtro (una sola sucursal o "Todas").
 */
function reporte_caja_filtro_sql($db, $exprIdCaja)
{
	$s = sucursal_reporte($db);
	if ($s <= 0) return '';
	return sucursal_filtro_sql($db, sucursal_de_id_caja_sql($db, $exprIdCaja), $s, true);
}

/** Filtro de reportes para lo de una bodega (id en $exprIdBodega): bodegas de la sucursal de los reportes y centrales. */
function reporte_bodega_filtro_sql($db, $exprIdBodega)
{
	$s = sucursal_reporte($db);
	if ($s <= 0 || !suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) return '';
	return " AND $exprIdBodega IN (SELECT brs.id_bodega FROM bodega brs WHERE 1 = 1" . sucursal_filtro_sql($db, 'brs.id_sucursal_intranet_web', $s) . ')';
}
