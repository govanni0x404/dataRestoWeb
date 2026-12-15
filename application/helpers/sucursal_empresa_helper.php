<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sucursales de la empresa (multisucursal). Este archivo solo carga las partes, ordenadas por tema, en
 * application/helpers/sucursales/. Se usa como siempre: $this->load->helper('sucursal_empresa').
 *
 *   base.php         sucursales de esta base, si es multisucursal, nombres y configuración de cada sucursal
 *   acceso.php       quién puede ver qué sucursal (DATAMAULE, gerencia, administradores, demás roles)
 *   trabajo.php      sucursal de trabajo de la sesión, de la caja abierta y de los reportes
 *   filtros_sql.php  trozos de SQL para filtrar mesas, cajas, pedidos y reportes por sucursal
 *   bodegas.php      bodegas de cada sucursal, equivalentes y bodega que descuenta una venta
 *   documentos.php   dirección y datos de la sucursal en boletas, facturas y tickets
 */
foreach (array('base', 'acceso', 'trabajo', 'filtros_sql', 'bodegas', 'documentos') as $__parte) {
	require_once __DIR__ . '/sucursales/' . $__parte . '.php';
}
unset($__parte);
