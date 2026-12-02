<?php
/**
 * Prueba del Kardex de insumos (v1.58.3, revisado en v1.58.5): cada operación que mueve el stock queda en
 * kardex_insumo_web con su origen, usuario, referencia y cantidad, y la pantalla (InsumosPorBodega/kardex) cuadra:
 *  - en cada fila: stock después - stock antes = entrada - salida;
 *  - entre filas seguidas de la misma bodega: el "antes" de una es el "después" de la anterior;
 *  - la fila más nueva de cada bodega termina en el stock actual.
 * Recorre: entrada de bodega, salida de bodega, ajuste de inventario, venta directa y anulación de la venta.
 *
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/kardex_test.php http://localhost:8002/index.php COPIA
 * ¡MUEVE STOCK Y GRABA VENTAS! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba mueve stock y graba ventas. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/kardex_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas del Kardex (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
}
function uno($q) { $f = sql($q); return $f ? $f[0][0] : null; }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
function caja() { list(, $b) = pedir(BASE . '/Caja/estado'); return json($b)['caja'] ?? null; }
/** Último movimiento del Kardex del insumo: [origen, id_usuario, referencia, cantidad, id_bodega]. */
function ultimo($ins) { $f = sql("SELECT origen, COALESCE(id_usuario, 0), COALESCE(referencia, 0), cantidad, COALESCE(id_bodega, 0) FROM kardex_insumo_web WHERE id_insumo = $ins ORDER BY id_movimiento DESC LIMIT 1"); return $f ? $f[0] : array('', 0, 0, 0, 0); }
function num($t) { $t = str_replace(array('+', '−'), '', trim($t)); return $t === '—' ? null : ($t === '' ? 0.0 : (float)str_replace(array('.', ','), array('', '.'), $t)); }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());
$yo = (int)uno("SELECT id_usuario FROM usuario ORDER BY id_usuario LIMIT 1");

echo "Preparar (solo en la COPIA):\n";
revisar('existe el Kardex (tabla y trigger)', uno("SELECT count(*) FROM pg_trigger WHERE tgname = 'trg_kardex_insumo_web'") === '1');
sql("UPDATE caja_venta_espera SET estado = 'anulada' WHERE estado = 'espera'");
if (!caja()) {
	list(, $bb) = pedir(BASE . '/Caja/estado');
	$ap = json($bb);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
revisar('hay una caja abierta', is_array(caja()));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$conReceta = array();
foreach (sql("SELECT p.id_producto, min(d.id_insumo) FROM producto p JOIN detalle_receta d ON d.id_receta = p.id_receta AND d.vigente = true
		WHERE COALESCE(p.id_receta, 0) > 0 AND d.cantidad > 0 GROUP BY p.id_producto") as $f) $conReceta[(int)$f[0]] = (int)$f[1];
$simple = function ($p) use ($esp) {
	return $p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && empty($p['exento'])
		&& !isset($esp[(int)$p['id_producto']]);
};
if (!array_filter($cat['productos'] ?? array(), function ($p) use ($simple, $conReceta) { return $simple($p) && isset($conReceta[(int)$p['id_producto']]); })) {
	// La copia no tiene productos con receta: se le pone una al primer producto simple (solo en la COPIA)
	$receta = (int)uno('SELECT min(id_receta) FROM detalle_receta WHERE vigente = true AND cantidad > 0');
	foreach ($cat['productos'] ?? array() as $p) {
		if ($receta && $simple($p)) {
			sql('UPDATE producto SET id_receta = ' . $receta . ' WHERE id_producto = ' . (int)$p['id_producto']);
			$conReceta[(int)$p['id_producto']] = (int)uno("SELECT min(id_insumo) FROM detalle_receta WHERE id_receta = $receta AND vigente = true AND cantidad > 0");
			echo "  (se le puso la receta $receta a {$p['nombre']})\n";
			break;
		}
	}
}
$prod = null;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && empty($p['exento'])
		&& !isset($esp[(int)$p['id_producto']]) && isset($conReceta[(int)$p['id_producto']])) { $prod = $p; break; }
}
$efectivo = null; $doc = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
revisar('hay un producto con receta, efectivo y un comprobante interno', $prod && $efectivo && $doc);
if (!$prod || !$efectivo || !$doc) terminar('Kardex de insumos');
$ins = $conReceta[(int)$prod['id_producto']];
echo "  (producto {$prod['nombre']}, insumo $ins)\n";
sql("UPDATE configuracion SET stock_al_enviar_comanda_web = false");
$desdeId = (int)uno('SELECT COALESCE(max(id_movimiento), 0) FROM kardex_insumo_web');

echo "Venta directa (2 x {$prod['nombre']}):\n";
$total = $prod['precio'] * 2;
list($c, $r, $bb) = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
	'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA KARDEX', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 2, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $total)), 'token' => bin2hex(random_bytes(16))));
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('la venta se registra', $c === 200 && $idVenta > 0, "código $c: " . substr($bb, 0, 200));
$venta = sql("SELECT origen, id_usuario, sum(cantidad) FROM kardex_insumo_web WHERE id_insumo = $ins AND referencia = $idVenta AND origen = 'venta' GROUP BY 1, 2");
revisar('queda como "venta" (salida) con el N° de venta y el usuario', $venta && (float)$venta[0][2] < 0 && (int)$venta[0][1] === $yo, json_encode($venta));
$salidaVenta = $venta ? -(float)$venta[0][2] : 0;
// La bodega donde la venta descontó el insumo: ahí se hacen también la entrada, la salida y el ajuste
$bod = (int)uno("SELECT COALESCE(id_bodega, 0) FROM kardex_insumo_web WHERE id_insumo = $ins AND referencia = $idVenta AND origen = 'venta' LIMIT 1");
revisar('la venta descontó en una bodega', $bod > 0);
if ($bod <= 0) terminar('Kardex de insumos');
echo "  (bodega $bod)\n";


echo "Entrada de bodega (+10):\n";
list(, $bb) = pedir(BASE . '/EntradaBodega/grabarEntradaBodega', array('el_json' => json_encode(array('id_bodega' => $bod, 'fecha' => date('Y-m-d'), 'observaciones' => 'PRUEBA KARDEX'))));
$idEs = (int)(json($bb)[0]['id_esbodega'] ?? 0);
list($c, $bb) = pedir(BASE . '/EntradaBodega/grabarDetalleEntradaBodega', array('id' => $idEs, 'id_bodega_stock' => $bod,
	'detalle' => array(array('id_insumo' => $ins, 'cantidad' => '10'))));
$u = ultimo($ins);
revisar('queda como "entrada_bodega" +10 con usuario y N° de movimiento', $u[0] === 'entrada_bodega' && (float)$u[3] == 10 && (int)$u[1] === $yo
	&& (int)$u[2] === $idEs && (int)$u[4] === $bod, json_encode($u) . ' / ' . substr($bb, 0, 150));

echo "Salida de bodega (-3):\n";
list(, $bb) = pedir(BASE . '/SalidaBodega/grabarSalidaBodega', array('el_json' => json_encode(array('id_bodega' => $bod, 'fecha' => date('Y-m-d'), 'observaciones' => 'PRUEBA KARDEX'))));
$idSal = (int)(json($bb)[0]['id_esbodega'] ?? 0);
pedir(BASE . '/SalidaBodega/grabarDetalleSalidaBodega', array('id' => $idSal, 'id_bodega_stock' => $bod,
	'detalle' => array(array('id_insumo' => $ins, 'cantidad' => '3'))));
$u = ultimo($ins);
revisar('queda como "salida_bodega" -3', $u[0] === 'salida_bodega' && (float)$u[3] == -3 && (int)$u[2] === $idSal, json_encode($u));

echo "Ajuste de inventario (contar 20):\n";
$stock = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bod");
list($c, $r, $bb) = postJson(BASE . '/Inventario/traspasar', array('id_bodega' => $bod, 'modo' => 'contar', 'observacion' => 'PRUEBA KARDEX',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => 20))));
$u = ultimo($ins);
revisar('queda como "inventario" con la diferencia (' . (20 - $stock) . ')', $u[0] === 'inventario' && abs((float)$u[3] - (20 - $stock)) < 0.0001
	&& (int)$u[2] === (int)($r['id_inventario'] ?? -1), json_encode($u) . ' / ' . substr($bb, 0, 150));

echo "Anular la venta:\n";
// Solo en la COPIA: anular sin clave de administrador, para poder probarlo sin la clave
if (uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'admin_anular_venta_web'") === '1') {
	sql('UPDATE configuracion SET admin_anular_venta_web = false');
}
$aut = getenv('PRUEBA_CLAVE_ADMIN') ? array('clave' => getenv('PRUEBA_CLAVE_ADMIN')) : '';
list($c, $bb) = pedir(BASE . '/Caja/anular', array('id_venta' => $idVenta, 'motivo' => 'Prueba Kardex', 'autorizacion' => $aut));
if ($c === 403) {
	echo "  (la empresa pide clave para anular: no se probó. Dala con PRUEBA_CLAVE_ADMIN=...)\n";
} else {
	$anul = uno("SELECT sum(cantidad) FROM kardex_insumo_web WHERE id_insumo = $ins AND referencia = $idVenta AND origen = 'anulacion_venta'");
	revisar('queda como "anulacion_venta" y devuelve lo mismo que salió', $c === 200 && $anul !== null && abs((float)$anul - $salidaVenta) < 0.000001,
		"código $c, devolvió $anul, salió $salidaVenta");
}

echo "Todo con origen:\n";
revisar('ningún movimiento de esta prueba queda como "Origen sin registrar"',
	(int)uno("SELECT count(*) FROM kardex_insumo_web WHERE id_movimiento > $desdeId AND origen = 'otro'") === 0);

echo "Pantalla del Kardex:\n";
foreach (array("insumo=$ins&bodega=$bod", "insumo=$ins&bodega=0", "insumo=$ins&todas=1") as $q) {
	list($c, $html) = abrirPagina(BASE . '/InsumosPorBodega/kardex?' . $q);
	revisar("abre ($q)", $c === 200, "código $c");
	$doc = new DOMDocument();
	@$doc->loadHTML('<?xml encoding="utf-8"?>' . $html);
	$filas = array();
	foreach ((new DOMXPath($doc))->query("//div[contains(@class,'kardex-tabla')]//tbody/tr") as $tr) {
		$td = array();
		foreach ($tr->getElementsByTagName('td') as $x) $td[] = trim($x->textContent);
		if (count($td) < 8) continue;
		$filas[] = array('bodega' => $td[2], 'antes' => num($td[4]), 'entrada' => num($td[5]), 'salida' => num($td[6]), 'despues' => num($td[7]));
	}
	revisar('muestra los movimientos (al menos 5)', count($filas) >= 5, count($filas) . ' filas');
	$malFila = 0; $malCadena = 0; $previa = array();
	foreach ($filas as $f) {   // de la más nueva a la más antigua
		if ($f['antes'] === null || $f['despues'] === null) continue;
		if (abs(($f['despues'] - $f['antes']) - ($f['entrada'] - $f['salida'])) > 0.0001) $malFila++;
		if (isset($previa[$f['bodega']]) && abs($previa[$f['bodega']] - $f['despues']) > 0.0001) $malCadena++;
		$previa[$f['bodega']] = $f['antes'];
	}
	revisar('en cada fila: después - antes = entrada - salida', $malFila === 0, "$malFila filas no cuadran");
	revisar('cada fila sigue a la anterior de su bodega', $malCadena === 0, "$malCadena saltos");
	$actual = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bod");
	$nombreBod = trim((string)uno("SELECT nombre_bodega FROM bodega WHERE id_bodega = $bod"));
	$primera = null;
	foreach ($filas as $f) if ($f['bodega'] === $nombreBod) { $primera = $f; break; }
	revisar("la fila más nueva termina en el stock actual ($actual)", $primera && abs($primera['despues'] - $actual) < 0.0001, json_encode($primera));
	// Resumen de arriba: stock actual de lo elegido
	$xp = new DOMXPath($doc);
	$stockResumen = $xp->query("//div[contains(@class,'kardex-dato')][1]/b");
	$esperado = strpos($q, "bodega=$bod") !== false ? $actual : (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins");
	revisar('el resumen muestra el stock actual (' . $esperado . ')', $stockResumen->length && abs(num($stockResumen->item(0)->textContent) - $esperado) < 0.001,
		$stockResumen->length ? $stockResumen->item(0)->textContent : 'sin resumen');
}

terminar('Kardex de insumos');
