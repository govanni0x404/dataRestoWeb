<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sucursal de trabajo de la sesión (multisucursal). Se carga con $this->load->helper('sucursal_empresa').
 *
 * Cada pantalla trabaja con la "sucursal de trabajo": la de la caja abierta del usuario o, si no tiene, la elegida en
 * el menú o la de la intranet. Los reportes usan sucursal_reporte() (que además admite "Todas").
 */

/**
 * Sucursal elegida en el menú por DATAMAULE, gerencia o un administrador de la empresa (ver SucursalTrabajo) o, si no eligió, la de la
 * intranet con que inició sesión. Solo si es una sucursal de esta base. 0 si no se sabe.
 */
function sucursal_sesion($db)
{
	$CI = get_instance();
	$suc = sucursales_base($db);
	if (count($suc) <= 1) return count($suc) === 1 ? (int)key($suc) : 0;
	if (!puede_ver_todas_sucursales($db)) {
		$propias = sucursales_usuario_sesion($db);
		return $propias ? $propias[0] : 0;
	}
	$elegida = (int)$CI->session->userdata('id_sucursal_trabajo');
	if ($elegida < 0) return 0;
	foreach (array('id_sucursal_trabajo', 'id_sucursal') as $clave) {
		$id = (int)$CI->session->userdata($clave);
		if (isset($suc[$id])) return $id;
	}
	return 0;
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
