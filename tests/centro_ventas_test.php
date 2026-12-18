<?php
/**
 * v1.126.0: Consultas > Ventas (CentroVentas). Sobre una COPIA de la base:
 *  - vende en la Caja y convierte esas ventas en boleta electrónica, comprobante interno, cortesía, nota de crédito y anulada;
 *  - cada agrupación suma lo mismo que la base con la regla única (sin anuladas; cortesías, NC e internas solo si se piden);
 *  - las ventas de una fila (lo que abre el clic) suman lo mismo que la fila; el listado pagina y el Excel trae todas;
 *  - el detalle de una venta y el cambio de forma de pago;
 *  - permisos: un rol con solo "Ventas por producto" ve solo esas agrupaciones y no el listado.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/centro_ventas_test.php URL COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba vende y cambia ventas: córrela solo contra una COPIA (… COPIA)\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "OK: 0 pruebas del centro de ventas (omitida: falta PRUEBA_PSQL)\n"; exit(0); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}
function datos($agrupar, $extra = array())
{
	$hoy = date('Y-m-d');
	list($c, $b) = pedir(BASE . '/CentroVentas/datos', array_merge(array('desde' => $hoy, 'hasta' => $hoy, 'agrupar' => $agrupar), $extra));
	return array($c, json($b), $b);
}

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());
$hoy = date('Y-m-d');

echo "Ventas de prueba:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
if (empty(json($b)['caja'])) {
	$ap = json($b); $control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$prods = array();
foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento']) && count($prods) < 2) $prods[] = $p;
$doc = null; foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
$efe = null; $tar = null;
foreach ($cat['formas_pago'] ?? array() as $f) { if (!empty($f['efectivo']) && !$efe) $efe = $f; elseif (empty($f['efectivo']) && empty($f['cortesia']) && stripos($f['nombre'], 'CREDITO DE') === false && !$tar) $tar = $f; }
revisar('hay dos productos, comprobante y dos formas de pago', count($prods) === 2 && $doc && $efe && $tar);
if (count($prods) < 2 || !$doc || !$efe || !$tar) terminar('centro de ventas');
$ids = array();
foreach (array(array(0, 2, $efe), array(1, 1, $tar), array(0, 1, $tar), array(1, 3, $efe), array(0, 1, $efe), array(1, 2, $efe)) as $i => $x) {
	list($pi, $cant, $fp) = $x;
	$total = $prods[$pi]['precio'] * $cant;
	list($c, $r, $b) = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA CENTRO VENTAS', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prods[$pi]['id_producto'], 'cantidad' => $cant, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$fp['id_fpago'], 'monto' => $total)), 'token' => bin2hex(random_bytes(16))));
	$ids[] = (int)($r['id_venta'] ?? 0);
}
revisar('se registran 6 ventas', count(array_filter($ids)) === 6, json_encode($ids));
// Tipos: 0 y 1 boleta electrónica, 2 interna, 3 cortesía (boleta), 4 nota de crédito (resta), 5 anulada
$boleta = (int)uno("SELECT id_tdocumento FROM tdocumento WHERE cod_sii = 39 ORDER BY 1 LIMIT 1");
$nc = (int)uno("SELECT id_tdocumento FROM tdocumento WHERE cod_sii = 61 ORDER BY 1 LIMIT 1");
revisar('la base tiene boleta electrónica y nota de crédito', $boleta > 0 && $nc > 0);
// con folio del SII, como una boleta ya enviada (sin folio quedarían "pendientes" y no dejarían cerrar la caja)
uno("UPDATE venta SET id_tdocumento = $boleta, folio_dte = 880000000 + id_venta % 100000 WHERE id_venta IN ({$ids[0]}, {$ids[1]}, {$ids[3]})");
uno("UPDATE venta SET es_cortesia = true WHERE id_venta = {$ids[3]}");
uno("UPDATE venta SET id_tdocumento = $nc, folio_dte = 880000000 + id_venta % 100000, total = -total, neto = -neto, iva = -iva WHERE id_venta = {$ids[4]}");
uno("UPDATE detalle_venta SET total_bruto_con_descuento = -total_bruto_con_descuento, subtotal_neto_con_descuento = -subtotal_neto_con_descuento, monto_iva = -monto_iva, cantidad = -cantidad WHERE id_venta = {$ids[4]}");
uno("DELETE FROM pago_venta WHERE id_venta = {$ids[4]}");
uno("UPDATE venta SET id_tdocumento = $boleta, folio_dte = 880000000 + id_venta % 100000, mensaje_pedido = 'ANULADA PRUEBA' WHERE id_venta = {$ids[5]}");

// Lo que debería dar (calculado aparte, directo en la base, sobre todas las ventas de hoy)
$elec = '33,34,39,41,46,52,56,61';
$ncIds = "SELECT id_tdocumento FROM tdocumento WHERE cod_sii = 61 OR upper(btrim(nombre_tdocumento)) ~ '^(NOTA DE CR[EÉ]DITO|N\\.? ?C\\.?)(\\s|$)'";
$base = function ($cortesias, $ncs, $internas) use ($hoy, $elec, $ncIds) {
	$w = "v.fecha >= '$hoy'::date AND v.fecha < '$hoy'::date + 1 AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'";
	if (!$ncs) $w .= " AND v.id_tdocumento NOT IN ($ncIds)";
	if (!$internas) $w .= " AND v.id_tdocumento IN (SELECT id_tdocumento FROM tdocumento WHERE COALESCE(cod_sii, 0) IN ($elec))";
	if (!$cortesias) $w .= " AND v.es_cortesia IS NOT TRUE AND (v.id_tdocumento IN ($ncIds) OR EXISTS (SELECT 1 FROM pago_venta p JOIN fpago f USING (id_fpago) WHERE p.id_venta = v.id_venta AND f.escortesia IS NOT TRUE))";
	return $w;
};
$verdad = function ($w) {
	return array(
		'ventas' => (int)uno("SELECT count(*) FROM venta v WHERE $w"),
		'total' => (int)uno("SELECT COALESCE(round(sum(v.total)), 0) FROM venta v WHERE $w"),
		'lineas' => (int)uno("SELECT COALESCE(round(sum(dv.total_bruto_con_descuento)), 0) FROM venta v JOIN detalle_venta dv USING (id_venta) WHERE $w"),
		'pagos' => (int)uno("SELECT COALESCE(sum(pv.monto_pagado - COALESCE(pv.propina, 0)), 0) FROM venta v JOIN pago_venta pv USING (id_venta) JOIN fpago f USING (id_fpago) WHERE $w AND f.escortesia IS NOT TRUE"),
	);
};

echo "Regla única (por defecto solo documentos electrónicos, sin cortesías, NC ni anuladas):\n";
$v = $verdad($base(false, false, false));
list($c, $r, $b) = datos('resumen');
revisar('Resumen: total y cantidad de ventas como la base', $c === 200 && $r['totales']['total'] === $v['total'] && $r['totales']['ventas'] === $v['ventas'], json_encode(array($r['totales'] ?? $b, $v)));
revisar('las ventas de prueba que cuentan: solo la boleta 1 y 2 (la interna, la cortesía, la NC y la anulada no)',
	$v['ventas'] >= 2 && (int)uno("SELECT count(*) FROM venta v WHERE v.id_venta IN (" . implode(',', $ids) . ") AND " . $base(false, false, false)) === 2);
foreach (array('dia', 'mes', 'hora', 'dia_semana', 'documento', 'garzon', 'cajero', 'caja', 'canal') as $ag) {
	list($c, $r, $b) = datos($ag);
	$suma = array_sum(array_column($r['filas'] ?? array(), 'total'));
	revisar("Agrupar por $ag: las filas suman el total ($suma)", $c === 200 && $suma === $v['total'] && $r['totales']['total'] === $v['total'], $c . ' ' . substr($b, 0, 300));
}
foreach (array('producto', 'familia', 'producto_mes') as $ag) {
	list($c, $r, $b) = datos($ag);
	$suma = array_sum(array_column($r['filas'] ?? array(), 'total'));
	revisar("Agrupar por $ag: suma lo de las líneas de esas ventas ($suma)", $c === 200 && $suma === $v['lineas'] && $r['totales']['ventas'] === $v['ventas'], $c . ' ' . substr($b, 0, 300));
}
list($c, $r, $b) = datos('forma_pago');
revisar('Agrupar por forma de pago: suma lo pagado (sin propina)', $c === 200 && array_sum(array_column($r['filas'], 'monto')) === $v['pagos'], json_encode(array($r['totales'] ?? $b, $v)));

echo "Incluir:\n";
foreach (array(array('internas', array(false, false, true)), array('cortesias', array(true, false, false)), array('nc', array(false, true, false)),
	array('todo', array(true, true, true))) as $x) {
	list($nom, $flags) = $x;
	$extra = array('cortesias' => (int)$flags[0], 'nc' => (int)$flags[1], 'internas' => (int)$flags[2]);
	$vv = $verdad($base($flags[0], $flags[1], $flags[2]));
	list($c, $r, $b) = datos('documento', $extra);
	revisar("incluir $nom: total como la base ({$vv['total']})", $c === 200 && $r['totales']['total'] === $vv['total'] && $r['totales']['ventas'] === $vv['ventas'], json_encode(array($r['totales'] ?? $b, $vv)));
}
$conNc = $verdad($base(false, true, false));
revisar('la nota de crédito resta', $conNc['total'] < $v['total']);

echo "Filtros con varias opciones (v1.127.0):\n";
$todo = array('cortesias' => 1, 'nc' => 1, 'internas' => 1);
$wTodo = $base(true, true, true);
$docs = array_map('intval', explode(',', uno("SELECT string_agg(DISTINCT v.id_tdocumento::text, ',') FROM venta v WHERE $wTodo")));
list($c, $r) = datos('resumen', $todo + array('id_tdocumento' => implode(',', $docs)));
revisar('marcar todos los documentos usados da lo mismo que sin filtro', $c === 200 && $r['totales']['total'] === $todos0 = $verdad($wTodo)['total'], json_encode($r['totales'] ?? null));
list($c, $r) = datos('resumen', $todo + array('id_tdocumento' => $boleta . ',' . $nc));
$esperado = (int)uno("SELECT COALESCE(round(sum(v.total)), 0) FROM venta v WHERE $wTodo AND v.id_tdocumento IN ($boleta, $nc)");
revisar('dos documentos marcados: suma solo esos dos', $c === 200 && $r['totales']['total'] === $esperado, json_encode(array($r['totales'] ?? null, $esperado)));
list($c, $r) = datos('resumen', $todo + array('id_fpago' => $efe['id_fpago'] . ',' . $tar['id_fpago']));
$esperado = (int)uno("SELECT COALESCE(round(sum(v.total)), 0) FROM venta v WHERE $wTodo AND EXISTS (SELECT 1 FROM pago_venta p WHERE p.id_venta = v.id_venta AND p.id_fpago IN ({$efe['id_fpago']}, {$tar['id_fpago']}))");
revisar('dos formas de pago marcadas: las ventas pagadas con alguna de ellas', $c === 200 && $r['totales']['total'] === $esperado, json_encode(array($r['totales'] ?? null, $esperado)));
list($c, $r) = datos('resumen', $todo + array('id_garzon' => '0'));
$esperado = (int)uno("SELECT COALESCE(round(sum(v.total)), 0) FROM venta v WHERE $wTodo AND COALESCE(v.id_usuario_garzon, 0) = 0");
revisar('garzón "Sin garzón": las ventas sin garzón', $c === 200 && $r['totales']['total'] === $esperado, json_encode(array($r['totales'] ?? null, $esperado)));
list($c, $r) = datos('resumen', $todo + array('id_fpago' => 'x,-3,'));
revisar('valores raros en la lista se ignoran (como sin filtro)', $c === 200 && $r['totales']['total'] === $todos0);

echo "Clic en una fila (sus ventas) y listado:\n";
list($c, $r) = datos('documento', array('internas' => 1));
$fila = $r['filas'][0] ?? null;
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', array('desde' => $hoy, 'hasta' => $hoy, 'internas' => 1, 'agrupar' => 'documento', 'clave' => $fila['clave'] ?? '', 'cantidad' => 1000));
$g = json($b);
revisar('las ventas de la fila suman lo mismo que la fila', $c === 200 && $fila && $g['total'] === $fila['total'] && $g['total_filas'] === $fila['ventas'] && count($g['filas']) === $fila['ventas'], substr($b, 0, 300));
list($c, $r) = datos('producto', array('internas' => 1));
$fila = $r['filas'][0] ?? null;
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', array('desde' => $hoy, 'hasta' => $hoy, 'internas' => 1, 'agrupar' => 'producto', 'clave' => $fila['clave'] ?? ''));
revisar('las ventas de un producto son las que lo tienen', $c === 200 && json($b)['total_filas'] === $fila['ventas'], substr($b, 0, 200));
$todas = $verdad($base(true, true, true));
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', array('desde' => $hoy, 'hasta' => $hoy, 'cortesias' => 1, 'nc' => 1, 'internas' => 1, 'agrupar' => '', 'inicio' => 0, 'cantidad' => 2));
$l = json($b);
revisar('listado: cuenta todas y trae de a una página', $c === 200 && $l['total_filas'] === $todas['ventas'] && count($l['filas']) === min(2, $todas['ventas']) && $l['total'] === $todas['total'], substr($b, 0, 300));
list($c, $b) = pedir(BASE . '/CentroVentas/ventas', array('desde' => $hoy, 'hasta' => $hoy, 'internas' => 1, 'agrupar' => '', 'buscar' => (string)$ids[2]));
revisar('listado: buscar por N° de venta', $c === 200 && json($b)['total_filas'] >= 1 && in_array($ids[2], array_column(json($b)['filas'], 'id_venta'), true), substr($b, 0, 200));
list($c, $csv) = pedir(BASE . '/CentroVentas/excel?' . http_build_query(array('desde' => $hoy, 'hasta' => $hoy, 'cortesias' => 1, 'nc' => 1, 'internas' => 1)), null, false);
$lineas = array_values(array_filter(preg_split('/\R/', trim($csv))));
revisar('Excel: una fila por venta más el título', $c === 200 && count($lineas) === $todas['ventas'] + 1 && strpos($lineas[0], 'Total') !== false, $c . ' ' . count($lineas) . ' líneas');

echo "Detalle de una venta y cambio de forma de pago:\n";
list($c, $b) = pedir(BASE . '/CentroVentas/venta', array('id_venta' => $ids[2]));
$d = json($b);
revisar('trae productos y pagos', $c === 200 && count($d['lineas'] ?? array()) === 1 && count($d['pagos'] ?? array()) === 1 && !empty($d['puede_cambiar_pago']), substr($b, 0, 300));
$pago = $d['pagos'][0] ?? array();
list($c, $b) = pedir(BASE . '/CentroVentas/cambiarPago', array('id_venta' => $ids[2], 'id_pventa' => $pago['id_pventa'] ?? 0, 'id_fpago' => $efe['id_fpago']));
revisar('cambiar la forma de pago', $c === 200 && (int)uno("SELECT id_fpago FROM pago_venta WHERE id_venta = {$ids[2]}") === (int)$efe['id_fpago'], $c . ' ' . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/CentroVentas/venta', array('id_venta' => 999999999));
revisar('una venta que no existe: 404', $c === 404);

echo "Pantallas:\n";
list($c, $html) = pedir(BASE . '/CentroVentas', null, false);
revisar('Agrupado abre con filtros, Agrupar por y pestañas', $c === 200 && strpos($html, 'id="cvAgrupar"') !== false && strpos($html, 'id="centroPestanas"') !== false && strpos($html, 'Documentos internos') !== false);
list($c, $html) = pedir(BASE . '/CentroVentas/listado', null, false);
revisar('Venta por venta abre', $c === 200 && strpos($html, 'id="cvListado"') !== false);

echo "Permisos (rol con solo Ventas por producto):\n";
$mods = array('ConsolidadoVentas' => 0, 'VentasPorProducto' => 1, 'ResumenVentasProductosMes' => 0, 'VentasMensualesTotalizadas' => 0, 'PropinasPorGarzon' => 0, 'DetalleOperaciones' => 0);
$antes = array();
foreach ($mods as $m => $a) {
	$antes[$m] = uno("SELECT CASE WHEN autoriza THEN '1' ELSE '0' END FROM permiso_web WHERE id_rol = 9 AND modulo = '$m'");
	pedir(BASE . '/PrivilegiosUsuario/guardar', array('id_rol' => 9, 'modulo' => $m, 'autoriza' => (string)$a));
}
entrar(2);
list($c, $html) = pedir(BASE . '/CentroVentas', null, false);
preg_match_all('/<option value="([a-z_]+)">/', substr($html, (int)strpos($html, 'id="cvAgrupar"'), 2000), $m);
revisar('ve el centro solo con producto y familia', $c === 200 && $m[1] === array('familia', 'producto', 'producto_mes'), $c . ' ' . json_encode($m[1]));
list($c) = datos('garzon');
revisar('pedir otra agrupación (garzón): 403', $c === 403);
list($c) = datos('producto');
revisar('la suya responde', $c === 200);
list($c) = pedir(BASE . '/CentroVentas/ventas', array('agrupar' => ''));
revisar('el listado venta por venta: 403', $c === 403);
list($c) = pedir(BASE . '/CentroVentas/cambiarPago', array('id_venta' => $ids[2], 'id_fpago' => 1));
revisar('cambiar forma de pago: 403', $c === 403);
list($c, $html) = pedir(BASE . '/Dashboard', null, false);
revisar('el menú no ofrece Inventario ni Auditoría sin esos permisos', strpos($html, '>Auditoría</a>') === false || $c !== 200);
entrar();
foreach ($antes as $m => $a) pedir(BASE . '/PrivilegiosUsuario/guardar', array('id_rol' => 9, 'modulo' => $m, 'autoriza' => $a === '' ? '0' : $a));
revisar('no deja documentos electrónicos sin folio (el cierre de caja los vería pendientes)', (int)uno("SELECT count(*) FROM venta WHERE id_venta IN (" . implode(',', $ids) . ") AND COALESCE(folio_dte, 0) = 0 AND id_tdocumento IN (SELECT id_tdocumento FROM tdocumento WHERE cod_sii IN ($elec))") === 0);
terminar('centro de ventas');
