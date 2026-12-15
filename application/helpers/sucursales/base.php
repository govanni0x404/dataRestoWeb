<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Sucursales de esta base (multisucursal). Se carga con $this->load->helper('sucursal_empresa').
 *
 * Las sucursales vienen de la intranet: las de esta base están en empresa_sucursal (id_sucursal_intranet, la sincroniza
 * Mempresas). Con UNA sola sucursal vigente (o sin la tabla) todo funciona como antes: ningún filtro se aplica.
 */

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
