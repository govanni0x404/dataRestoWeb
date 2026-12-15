<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Filtros SQL por sucursal (multisucursal). Se carga con $this->load->helper('sucursal_empresa').
 *
 * Devuelven trozos de SQL (" AND ...") o expresiones para filtrar por sucursal. '' = sin filtro (una sola sucursal o
 * "Todas"); ' AND 1 = 0' = la persona no puede ver esa sucursal.
 */

/**
 * Condición SQL para mostrar solo lo de una sucursal: " AND COALESCE(<expr>, 0) IN (0, S)" (lo sin sucursal es de todas).
 * '' (todo, como antes) si la base tiene una sola sucursal o no se sabe la sucursal. $idSucursal null = sucursal_trabajo().
 * $soloPropias: sin el 0 (solo lo asignado a la sucursal).
 */
function sucursal_filtro_sql($db, $expr, $idSucursal = null, $soloPropias = false)
{
	if (!es_multisucursal($db)) return '';
	$s = $idSucursal === null ? sucursal_trabajo($db) : (int)$idSucursal;
	if (!puede_ver_todas_sucursales($db) && !in_array($s, sucursales_usuario_sesion($db), true)) return ' AND 1 = 0';
	if ($s <= 0) return '';
	return $soloPropias ? " AND COALESCE($expr, 0) = $s" : " AND COALESCE($expr, 0) IN (0, $s)";
}

/** v1.72.2: condición para la caja abierta del usuario (tabla caja con alias $alias): solo la de la sucursal elegida o sin sucursal. */
function caja_abierta_filtro_sql($db, $alias = 'c')
{
	$e = sucursal_caja_elegida($db);
	$suc = sucursal_caja_sql($db, $alias);
	if ($e > 0) return $suc === 'NULL' ? '' : " AND COALESCE($suc, 0) IN (0, $e)";
	if (es_multisucursal($db) && !puede_ver_todas_sucursales($db)) {
		$ids = sucursales_usuario_sesion($db);
		return !$ids || $suc === 'NULL' ? ' AND 1 = 0' : " AND COALESCE($suc, 0) IN (" . implode(',', array_map('intval', $ids)) . ')';
	}
	return '';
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

/** Sucursal de una caja (tabla caja con alias $alias) como expresión SQL: la de su caja de Control de cajas; 'NULL' sin las columnas. */
function sucursal_caja_sql($db, $alias = 'c')
{
	if (!suc_columna($db, 'caja', 'id_control_caja') || !suc_columna($db, 'control_caja', 'id_sucursal')) return 'NULL';
	return '(SELECT ' . control_caja_sucursal_sql($db, 'ccs') . " FROM control_caja ccs WHERE ccs.id_control_caja = $alias.id_control_caja)";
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
 * Filtro de reportes para lo grabado por una caja (id de la caja en $exprIdCaja, ej. 'v.id_caja'): solo lo de cajas de la
 * sucursal de los reportes. Lo de cajas sin sucursal (POS de escritorio, cajas sin Control de cajas) sale solo en "Todas",
 * así la suma de las sucursales cuadra con el total. '' = sin filtro (una sola sucursal o "Todas").
 */
function reporte_caja_filtro_sql($db, $exprIdCaja)
{
	$s = sucursal_reporte($db);
	if ($s <= 0) return es_multisucursal($db) && !puede_ver_todas_sucursales($db) ? ' AND 1 = 0' : '';
	return sucursal_filtro_sql($db, sucursal_de_id_caja_sql($db, $exprIdCaja), $s, true);
}

/** Filtro de reportes para lo de una bodega (id en $exprIdBodega): bodegas de la sucursal de los reportes y centrales. */
function reporte_bodega_filtro_sql($db, $exprIdBodega)
{
	$s = sucursal_reporte($db);
	if (!suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) return '';
	if ($s <= 0) return es_multisucursal($db) && !puede_ver_todas_sucursales($db) ? ' AND 1 = 0' : '';
	return " AND $exprIdBodega IN (SELECT brs.id_bodega FROM bodega brs WHERE 1 = 1" . sucursal_filtro_sql($db, 'brs.id_sucursal_intranet_web', $s) . ')';
}
