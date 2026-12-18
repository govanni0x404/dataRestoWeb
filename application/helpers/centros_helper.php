<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.126.0 (pedido del usuario: "hay muchas consultas que se podrían juntar en una vista, con filtros y modales"):
 * Consultas se junta en tres centros con pestañas. Cada pestaña se ve si el rol tiene el permiso de la pantalla de
 * antes (Privilegios de Usuario sigue con los mismos módulos: no cambia lo que cada rol puede ver).
 *  - Ventas: Agrupado (consolidado, documento, horario, familia, producto, día, mes, garzón...) y Venta por venta.
 *  - Inventario: Stock, Kardex y Movimientos (entradas y salidas de bodega en una sola tabla).
 *  - Auditoría: Caja, Anulación de ventas, Anulaciones en mesas y Tótem.
 * Lo usan el menú (views/menuTop.php), el encabezado con pestañas (views/centros/pestanas.php) y hooks/Permisos.php.
 */
function centros_definicion()
{
	return array(
		'ventas' => array('titulo' => 'Ventas', 'icono' => 'fa-line-chart', 'pestanas' => array(
			'agrupado' => array('nombre' => 'Agrupado', 'icono' => 'fa-pie-chart', 'url' => 'CentroVentas',
				'modulos' => array('ConsolidadoVentas', 'VentasPorProducto', 'ResumenVentasProductosMes', 'VentasMensualesTotalizadas', 'PropinasPorGarzon')),
			'listado' => array('nombre' => 'Venta por venta', 'icono' => 'fa-list', 'url' => 'CentroVentas/listado',
				'modulos' => array('DetalleOperaciones')),
		)),
		'inventario' => array('titulo' => 'Inventario', 'icono' => 'fa-cubes', 'pestanas' => array(
			'stock' => array('nombre' => 'Stock', 'icono' => 'fa-cubes', 'url' => 'InsumosPorBodega', 'modulos' => array('InsumosPorBodega')),
			'kardex' => array('nombre' => 'Kardex', 'icono' => 'fa-history', 'url' => 'InsumosPorBodega/kardex', 'modulos' => array('InsumosPorBodega')),
			'movimientos' => array('nombre' => 'Movimientos', 'icono' => 'fa-exchange', 'url' => 'ResumenEntradaBodega',
				'modulos' => array('ResumenEntradaBodega', 'ResumenSalidaBodega')),
		)),
		'auditoria' => array('titulo' => 'Auditoría', 'icono' => 'fa-search', 'pestanas' => array(
			'caja' => array('nombre' => 'Caja', 'icono' => 'fa-search', 'url' => 'AuditoriaCaja', 'modulos' => array('AuditoriaCaja')),
			'anulaciones' => array('nombre' => 'Anulación de ventas', 'icono' => 'fa-times-circle', 'url' => 'AnulacionVentas', 'modulos' => array('AnulacionVentas')),
			'mesas' => array('nombre' => 'Anulaciones en mesas', 'icono' => 'fa-ban', 'url' => 'ResumenAnulaciones', 'modulos' => array('ResumenAnulaciones')),
			'totem' => array('nombre' => 'Tótem', 'icono' => 'fa-tablet', 'url' => 'AuditoriaTotem', 'modulos' => array('AuditoriaTotem')),
		)),
	);
}

/** ¿El rol de la sesión tiene alguno de estos módulos? (gerencia: todos). */
function centros_algun_modulo($CI, $modulos)
{
	$CI->load->helper('permisos_web');
	foreach ($modulos as $m) {
		if ($m === 'AuditoriaTotem' && modulo_apagado($CI, 'AuditoriaTotem') !== null) continue;   // tótem apagado en Configuraciones
		if (permiso_web($CI, $m)) return true;
	}
	return false;
}

/** Pestañas que el rol puede ver, en orden: clave => definición. */
function centros_pestanas($CI, $centro)
{
	$def = centros_definicion();
	if (!isset($def[$centro])) return array();
	$res = array();
	foreach ($def[$centro]['pestanas'] as $k => $p) if (centros_algun_modulo($CI, $p['modulos'])) $res[$k] = $p;
	return $res;
}

/** Dirección del centro para el menú: la primera pestaña que el rol puede ver ('' = ninguna, el centro no se muestra). */
function centros_url($CI, $centro)
{
	$p = centros_pestanas($CI, $centro);
	return $p ? site_url(reset($p)['url']) : '';
}
