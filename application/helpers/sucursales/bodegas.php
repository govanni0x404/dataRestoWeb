<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Bodegas por sucursal (multisucursal). Se carga con $this->load->helper('sucursal_empresa').
 *
 * Cada bodega es de una sucursal o central (sin sucursal). Las ventas descuentan de la bodega del producto si es de la
 * sucursal o central; si es de otra, de su equivalente o de la bodega de venta de la sucursal (Configuraciones > Sucursales).
 */

/** Filtro de bodegas de una sucursal: las suyas y las centrales (sin sucursal). '' = todas (como antes). */
function bodega_filtro_sql($db, $alias = 'b', $idSucursal = null)
{
	if (!suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) return '';
	$p = $alias !== '' ? $alias . '.' : '';
	return sucursal_filtro_sql($db, $p . 'id_sucursal_intranet_web', $idSucursal);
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
