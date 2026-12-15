<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 16-11-2026 (QA): entradas y salidas de bodega (esbodega + detalle_esbodega + stock_insumo).
 * Antes cada línea se grababa por su lado: las inválidas se saltaban sin avisar, una cabecera inexistente se aceptaba,
 * si fallaba una línea la anterior quedaba grabada y una salida podía dejar el saldo en negativo.
 * Ahora: se revisa todo antes, se graba todo o nada, y una salida no puede sacar más de lo que hay.
 */

/**
 * Revisa y graba el detalle de un movimiento de bodega.
 * $tipo: 'entrada' | 'salida'. $grabarLinea($miData, $dataUpdateStock) graba una línea (los modelos de siempre).
 * Devuelve array de resultados o array('error' => mensaje).
 */
function movimiento_bodega_grabar($db, $tipo, $idEsBodega, $idBodega, $detalle, $idUsuario, $grabarLinea)
{
	$db->db_debug = FALSE;
	$salida = $tipo === 'salida';

	if (!$db->query('SELECT 1 FROM bodega WHERE id_bodega = ?', array((int)$idBodega))->row()) {
		movimiento_bodega_borrar_vacio($db, $idEsBodega);
		return array('error' => 'La bodega elegida no existe');
	}
	// 05-12-2026 (multisucursal): no se mueve stock de una bodega de otra sucursal
	$CI = get_instance();
	$CI->load->helper('sucursal_empresa');
	if (!bodega_permitida($db, $idBodega)) {
		movimiento_bodega_borrar_vacio($db, $idEsBodega);
		return array('error' => 'La bodega elegida es de otra sucursal');
	}

	// Líneas: insumo existente y cantidad > 0. Se suman las repetidas para revisar el stock de una salida.
	$lineas = array();
	$porInsumo = array();
	foreach (array_values($detalle) as $n => $value) {
		$fila = $n + 1;
		$idInsumo = (int)($value['id_insumo'] ?? 0);
		// Igual que antes: la pantalla manda punto decimal y la coma es separador de miles
		$cantidad = (float)str_replace(',', '', (string)($value['cantidad'] ?? 0));
		$ins = $idInsumo > 0 ? $db->query('SELECT nombre_insumo, COALESCE(costo_neto_ppp, 0) AS costo FROM insumo WHERE id_insumo = ?', array($idInsumo))->row() : null;
		if (!$ins) {
			movimiento_bodega_borrar_vacio($db, $idEsBodega);
			return array('error' => "Línea $fila: el insumo no existe");
		}
		if (!($cantidad > 0)) {
			movimiento_bodega_borrar_vacio($db, $idEsBodega);
			return array('error' => 'Línea ' . $fila . ' (' . trim($ins->nombre_insumo) . '): la cantidad debe ser mayor que 0');
		}
		$lineas[] = array('id_insumo' => $idInsumo, 'cantidad' => $cantidad, 'nombre' => trim($ins->nombre_insumo), 'costo' => (float)$ins->costo);
		$porInsumo[$idInsumo] = ($porInsumo[$idInsumo] ?? 0) + $cantidad;
	}
	if (!$lineas) {
		movimiento_bodega_borrar_vacio($db, $idEsBodega);
		return array('error' => 'El movimiento no tiene insumos');
	}

	$valorizar = $db->field_exists('costo_total_web', 'detalle_esbodega');   // v1.91.0 (migración 20261220100000)
	$db->trans_begin();
	$nivel = error_reporting(0);   // un error de la base no sale como página HTML
	try {
		$cabecera = $db->query('SELECT id_bodega, entrada_a_bodega FROM esbodega WHERE id_esbodega = ? FOR UPDATE',
			array((int)$idEsBodega))->row();
		if (!$cabecera || (int)$cabecera->id_bodega !== (int)$idBodega
			|| in_array($cabecera->entrada_a_bodega, array(true, 't'), true) !== !$salida) {
			$db->trans_rollback();
			return array('error' => 'El movimiento de bodega no coincide con la bodega o el tipo indicado.');
		}
		if ($db->query('SELECT 1 FROM detalle_esbodega WHERE id_esbodega = ? LIMIT 1', array((int)$idEsBodega))->row()) {
			$db->trans_rollback();
			return array('error' => 'Este movimiento de bodega ya está registrado.');
		}
		kardex_contexto($db, $salida ? 'salida_bodega' : 'entrada_bodega', $idUsuario, $idEsBodega);
		// Saldo actual bloqueado hasta terminar: dos movimientos a la vez no se pisan
		$saldos = array();
		foreach (array_keys($porInsumo) as $idInsumo) {
			// v1.64.0: suma todas las filas del insumo en la bodega (antes solo la primera: con filas repetidas el aviso se equivocaba)
			$saldos[$idInsumo] = 0.0;
			foreach ($db->query('SELECT COALESCE(saldo, 0) AS saldo FROM stock_insumo WHERE id_insumo = ? AND id_bodega = ? FOR UPDATE',
				array($idInsumo, (int)$idBodega))->result() as $r) $saldos[$idInsumo] += (float)$r->saldo;
		}
		if ($salida) {
			foreach ($lineas as $l) {
				$pide = $porInsumo[$l['id_insumo']];
				if ($pide > $saldos[$l['id_insumo']] + 0.0005) {
					throw new Exception('Stock insuficiente de ' . $l['nombre'] . ': hay ' . rtrim(rtrim(number_format($saldos[$l['id_insumo']], 3, ',', '.'), '0'), ',')
						. ' y se quiere sacar ' . rtrim(rtrim(number_format($pide, 3, ',', '.'), '0'), ','));
				}
			}
		}
		$res = array();
		foreach ($lineas as $l) {
			$anterior = $saldos[$l['id_insumo']];
			$nuevo = $salida ? $anterior - $l['cantidad'] : $anterior + $l['cantidad'];
			$saldos[$l['id_insumo']] = $nuevo;   // el mismo insumo dos veces: la segunda parte del saldo de la primera
			$miData = array('id_esbodega' => (int)$idEsBodega, 'id_insumo' => $l['id_insumo'], 'cantidad' => $l['cantidad'],
				'stock_anterior' => $anterior, 'nuevo_stock' => $nuevo);
			$stock = $miData + array('id_bodega_stock' => (int)$idBodega);
			// v1.91.0: valorizado con el costo neto promedio del insumo en este momento (lo calcula el servidor)
			if ($valorizar) {
				$miData['costo_unitario_web'] = round($l['costo'], 6);
				$miData['costo_total_web'] = round($l['cantidad'] * $l['costo'], 2);
			}
			$res[] = $grabarLinea($miData, $stock);
			$e = $db->error();
			if (!empty($e['code'])) throw new Exception('No se pudo grabar ' . $l['nombre'] . ': ' . trim(preg_replace('/^ERROR:\s*/', '', (string)$e['message'])));
		}
		if (!$db->trans_status() || !$db->trans_commit()) {
			throw new RuntimeException('No se pudo guardar el movimiento de bodega');
		}
		return $res;
	} catch (Throwable $e) {
		log_message('error', 'movimiento_bodega: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
		$db->trans_rollback();
		movimiento_bodega_borrar_vacio($db, $idEsBodega);
		return array('error' => $e->getMessage() . '. No se grabó nada.');
	} finally {
		error_reporting($nivel);
	}
}

/** Cabecera sin ninguna línea (quedaba sola cuando fallaba el detalle): se borra. */
function movimiento_bodega_borrar_vacio($db, $idEsBodega)
{
	if ((int)$idEsBodega <= 0) return;
	$nivel = error_reporting(0);
	$db->trans_begin();
	try {
		$consulta = $db->query('SELECT id_bodega FROM esbodega WHERE id_esbodega = ? FOR UPDATE', array((int)$idEsBodega));
		$cabecera = $consulta ? $consulta->row() : null;
		get_instance()->load->helper('sucursal_empresa');
		// La limpieza de un detalle rechazado tampoco puede borrar cabeceras de otra sucursal.
		if (!$cabecera || !bodega_permitida($db, (int)$cabecera->id_bodega)) {
			$db->trans_rollback();
			return;
		}
		$borrada = $db->query('DELETE FROM esbodega e WHERE e.id_esbodega = ?
			AND NOT EXISTS (SELECT 1 FROM detalle_esbodega d WHERE d.id_esbodega = e.id_esbodega)', array((int)$idEsBodega));
		if (!$borrada || !$db->trans_commit()) $db->trans_rollback();
	} finally {
		error_reporting($nivel);
	}
}
