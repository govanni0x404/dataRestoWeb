<?php
/**
 * v1.126.0 (pedido del usuario: "que si consulto datos de 1 año no se quede cargando"): tiempos de Consultas > Ventas con
 * los 12 meses que terminan en la última venta de la base, todo incluido. Cada consulta debe responder en menos de
 * MAX_SEG segundos (pensado para una base grande; con pocas ventas responde al tiro).
 *
 *   PRUEBA_VOLUMEN=baseGrande bash tests/bateria_copia.sh --solo centro_ventas_tiempos_test.php
 * Con PRUEBA_VOLUMEN (una base local con muchas ventas, aunque sea del POS de escritorio) primero copia a la COPIA de la
 * batería las ventas de su último año, con sus líneas y pagos (ids desplazados; productos, documentos, formas de pago y
 * caja llevados a los de la copia). De esa base solo se lee.
 */
require __DIR__ . '/lib_pruebas.php';
const MAX_SEG = 15;
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "OK: 0 pruebas de tiempos del centro de ventas (omitida: falta PRUEBA_PSQL)\n"; exit(0); }
function uno_todo($q) { return trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());
$origen = getenv('PRUEBA_VOLUMEN') ?: '';
if ($origen !== '') {
	if (($argv[2] ?? '') !== 'COPIA') { echo "Con PRUEBA_VOLUMEN la prueba carga ventas: solo contra una COPIA (… COPIA)\n"; exit(1); }
	if (!preg_match('/^[A-Za-z0-9_.]+$/', $origen)) { echo "PRUEBA_VOLUMEN inválida\n"; exit(1); }
	$leer = 'psql -h localhost -U postgres -X -q -d ' . escapeshellarg($origen);
	$o = function ($q) use ($leer) { return trim((string)shell_exec($leer . ' -At -c ' . escapeshellarg($q))); };
	$OFF = 50000000;
	$hastaO = $o("SELECT max(fecha)::date FROM venta");
	$desdeO = $o("SELECT ('$hastaO'::date - 365)::text");
	// Documentos: el de la copia con el mismo cod_sii (o el comprobante interno)
	$docCopia = array();
	foreach (explode("\n", uno_todo("SELECT COALESCE(cod_sii, 0) || ':' || min(id_tdocumento) FROM tdocumento GROUP BY 1")) as $l) { $x = explode(':', $l); if (count($x) === 2) $docCopia[(int)$x[0]] = (int)$x[1]; }
	$interno = $docCopia[1] ?? $docCopia[0] ?? reset($docCopia);
	$casoDoc = 'CASE';
	foreach (explode("\n", $o("SELECT id_tdocumento || ':' || COALESCE(cod_sii, 0) FROM tdocumento")) as $l) {
		$x = explode(':', $l); if (count($x) !== 2) continue;
		$casoDoc .= ' WHEN id_tdocumento = ' . (int)$x[0] . ' THEN ' . (int)($docCopia[(int)$x[1]] ?? $interno);
	}
	$casoDoc .= " ELSE $interno END";
	$caja = (int)uno("SELECT max(id_caja) FROM caja");
	$fpagos = uno("SELECT string_agg(id_fpago::text, ',' ORDER BY id_fpago) FROM fpago WHERE escortesia IS NOT TRUE");
	$prods = uno("SELECT string_agg(id_producto::text, ',' ORDER BY id_producto) FROM producto");
	$nf = count(explode(',', $fpagos)); $np = count(explode(',', $prods));
	$escribir = $GLOBALS['psql'] . ' -X -q -v ON_ERROR_STOP=1';
	$pasar = function ($select, $tabla, $cols) use ($leer, $escribir) {
		$select = preg_replace('/\s+/', ' ', $select);   // \copy va en una sola línea
		$err = tempnam(sys_get_temp_dir(), 'vol');
		$cmd = $leer . ' -c ' . escapeshellarg("\\copy ($select) TO STDOUT") . ' 2>' . escapeshellarg($err) . ' | ' . $escribir
			. ' -c ' . escapeshellarg('SET session_replication_role = replica') . ' -c ' . escapeshellarg("\\copy $tabla($cols) FROM STDIN") . ' 2>&1';
		$r = trim((string)shell_exec($cmd)) . trim((string)file_get_contents($err));   // también los errores al leer
		unlink($err);
		return $r;
	};
	$t = microtime(true);
	$w = "fecha >= '$desdeO' AND fecha < '$hastaO'::date + 1";
	$e1 = $pasar("SELECT id_venta + $OFF, $casoDoc, 1, fecha, fecha_transaccion, round(COALESCE(subtotal, 0))::int, round(COALESCE(descuento, 0))::int, COALESCE(neto, 0), round(COALESCE(iva, 0))::int, round(COALESCE(ila, 0))::int, round(COALESCE(total, 0))::int,
			$caja, round(folio)::int, 1, round(COALESCE(valor_propina, 0))::int, round(COALESCE(descuento, 0))::int, NULL::varchar, false, round(folio_dte)::int FROM venta WHERE $w",
		'venta', 'id_venta, id_tdocumento, id_usuario, fecha, fecha_transaccion, subtotal, descuento, neto, iva, ila, total, id_caja, folio, id_usuario_garzon, valor_propina, monto_descuento, mensaje_pedido, es_cortesia, folio_dte');
	$e2 = $pasar("SELECT dv.id_detalle_venta + $OFF, dv.id_venta + $OFF, (ARRAY[$prods])[1 + abs(dv.id_producto) % $np], COALESCE(dv.cantidad, 0), round(dv.bruto_un)::int, round(COALESCE(dv.subtotal, 0))::int, round(COALESCE(dv.descuento, 0))::int, COALESCE(dv.descuento_porcentual, 0), dv.total_bruto,
			dv.subtotal_neto_con_descuento, dv.monto_iva, dv.total_bruto_con_descuento FROM detalle_venta dv JOIN venta v ON v.id_venta = dv.id_venta WHERE v.$w",
		'detalle_venta', 'id_detalle_venta, id_venta, id_producto, cantidad, bruto_un, subtotal, descuento, descuento_porcentual, total_bruto, subtotal_neto_con_descuento, monto_iva, total_bruto_con_descuento');
	$e3 = $pasar("SELECT pv.id_pventa + $OFF, pv.id_venta + $OFF, (ARRAY[$fpagos])[1 + abs(pv.id_fpago) % $nf], round(pv.monto_pagado)::int, round(COALESCE(pv.propina, 0))::int, round(COALESCE(pv.valor_compra, pv.monto_pagado, 0))::int FROM pago_venta pv JOIN venta v ON v.id_venta = pv.id_venta WHERE v.$w",
		'pago_venta', 'id_pventa, id_venta, id_fpago, monto_pagado, propina, valor_compra');
	uno('ANALYZE venta'); uno('ANALYZE detalle_venta'); uno('ANALYZE pago_venta');
	$cargadas = (int)uno("SELECT count(*) FROM venta WHERE id_venta > $OFF");
	revisar(sprintf('se cargan %s ventas del último año de %s (%.0f s)', number_format($cargadas, 0, ',', '.'), $origen, microtime(true) - $t), $cargadas > 1000 && $e1 . $e2 . $e3 === '', substr($e1 . $e2 . $e3, 0, 300));
}
$hasta = uno("SELECT COALESCE(max(fecha)::date, current_date)::text FROM venta");
$desde = date('Y-m-d', strtotime($hasta . ' -1 year +1 day'));
$z = 'America/Santiago';   // la zona de la web (index.php)
$n = (int)uno("SELECT count(*) FROM venta WHERE fecha >= ('$desde'::date::timestamp AT TIME ZONE '$z') AND fecha < (('$hasta'::date + 1)::timestamp AT TIME ZONE '$z') AND COALESCE(mensaje_pedido, '') NOT LIKE 'ANULADA%'");
echo "Período $desde a $hasta: " . number_format($n, 0, ',', '.') . " ventas\n";
$f = array('desde' => $desde, 'hasta' => $hasta, 'cortesias' => 1, 'nc' => 1, 'internas' => 1);
$total = null;
foreach (array('resumen', 'dia', 'mes', 'hora', 'dia_semana', 'documento', 'forma_pago', 'familia', 'producto', 'producto_mes', 'garzon', 'cajero', 'caja', 'canal') as $ag) {
	$t = microtime(true);
	list($c, $b) = pedir(BASE . '/CentroVentas/datos', $f + array('agrupar' => $ag));
	$s = microtime(true) - $t;
	$r = json($b);
	if ($ag === 'resumen') $total = $r['totales']['total'] ?? null;
	$cuadra = !in_array($ag, array('dia', 'mes', 'documento', 'caja'), true) || array_sum(array_column($r['filas'] ?? array(), 'total')) === $total;
	revisar(sprintf('%-13s %6.2f s, %5d filas', $ag, $s, count($r['filas'] ?? array())), $c === 200 && $s < MAX_SEG && $cuadra, $c . ' ' . substr($b, 0, 200));
}
// Con los filtros por defecto (sin cortesías, NC ni internas): revisa los pagos de cada venta para sacar las cortesías
$fd = array('desde' => $desde, 'hasta' => $hasta);
foreach (array('resumen', 'forma_pago', 'familia', 'producto', 'producto_mes') as $ag) {
	$t = microtime(true);
	list($c, $b) = pedir(BASE . '/CentroVentas/datos', $fd + array('agrupar' => $ag));
	$s = microtime(true) - $t;
	revisar(sprintf('por defecto: %-13s %6.2f s', $ag, $s), $c === 200 && $s < MAX_SEG, $c . ' ' . substr($b, 0, 200));
}
$t = microtime(true);
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', $f + array('agrupar' => '', 'inicio' => 0, 'cantidad' => 50));
$s = microtime(true) - $t;
revisar(sprintf('listado (1ª página) %.2f s', $s), $c === 200 && $s < MAX_SEG && json($b)['total_filas'] === $n, $c . ' ' . substr($b, 0, 200));
$t = microtime(true);
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', $f + array('agrupar' => '', 'inicio' => max(0, $n - 50), 'cantidad' => 50));
$s = microtime(true) - $t;
revisar(sprintf('listado (última página) %.2f s', $s), $c === 200 && $s < MAX_SEG, $c);
$t = microtime(true);
list($c, $csv) = pedir(BASE . '/CentroVentas/excel?' . http_build_query($f), null, false);
$s = microtime(true) - $t;
$filas = substr_count($csv, "\n") - 1;
revisar(sprintf('Excel de todo el año %.1f s, %s filas, %.1f MB', $s, number_format($filas, 0, ',', '.'), strlen($csv) / 1048576), $c === 200 && $filas === $n && $s < 120, "$c $filas de $n");
terminar('tiempos del centro de ventas');
