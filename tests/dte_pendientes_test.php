<?php
/**
 * Prueba de los documentos pendientes de envío al SII (v1.61.0): registro de envíos (dte_envio_web), "Ver envíos",
 * reenvío (uno y desde Documentos), y Configuraciones > Cierre de caja > "No cerrar la caja con documentos pendientes".
 *
 * NO envía nada al proveedor real: la copia debe apuntar al proveedor de mentira (tests/dte_mock.php).
 *   1. php -S localhost:8098 tests/dte_mock.php
 *   2. application/config/testing/caja.php (no va al repositorio) con:
 *        $config['caja_dte_url'] = 'http://localhost:8098/newDte/';
 *        $config['caja_dte_url_datamaule'] = 'http://localhost:8098';
 *   3. CI_ENV=testing RESTO_BASE_URL=http://localhost:8002/ MIPDV_DB_LOCALHOST_PORT=5440 ... php -S localhost:8002 router.php
 *   4. php tests/dte_pendientes_test.php http://localhost:8002/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba vende boletas y cambia Configuraciones. Córrela solo contra una COPIA apuntada al proveedor de mentira:\n"
		. "  php tests/dte_pendientes_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$ping = @file_get_contents('http://localhost:8098/newDte/');
if ($ping === false || strpos($ping, 'MOCK') === false && strpos($ping, 'TED') === false) {
	echo "Falta el proveedor de mentira: php -S localhost:8098 tests/dte_mock.php\n";
	exit(1);
}
function modo($m) { file_put_contents(sys_get_temp_dir() . '/dte_mock_modo', $m); }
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

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Configuraciones:\n";
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la casilla "No cerrar la caja con documentos pendientes de envío al SII" está en Configuraciones', strpos($html, 'name="cierre_sin_dte_pendiente_web"') !== false);
// v1.125.3 (pedido del usuario): viene encendida por defecto (migración 20261229130000)
revisar('y viene marcada por defecto', (bool)preg_match('/name="cierre_sin_dte_pendiente_web" value="1"\s+checked/', $html));
if ($ps = getenv('PRUEBA_PSQL')) {
	$def = trim((string)shell_exec($ps . " -At -c \"SELECT column_default FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'cierre_sin_dte_pendiente_web'\" 2>&1"));
	revisar('la columna nace encendida (DEFAULT true)', $def === 'true', $def);
}
pedir(BASE . '/Configuraciones/guardar', array('cierre_sin_dte_pendiente_web' => '0'));

list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$boleta = null; $efectivo = null; $prod = null;
foreach ($cat['documentos'] ?? array() as $d) if ((int)($d['cod_sii'] ?? 0) === 39 && !empty($d['habilitado'])) { $boleta = $d; break; }
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
}
revisar('hay boleta electrónica, efectivo y un producto', $boleta && $efectivo && $prod, json_encode(array_column($cat['documentos'] ?? array(), 'cod_sii')));
if (!$boleta || !$efectivo || !$prod) terminar('documentos pendientes de envío');
$vender = function () use ($boleta, $efectivo, $prod) {
	return postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$boleta['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => '', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16))));
};

echo "El proveedor falla: dos boletas quedan pendientes\n";
modo('fallar');
list($c1, $r1, $b1) = $vender();
list($c2, $r2, $b2) = $vender();
$v1 = (int)($r1['id_venta'] ?? 0); $v2 = (int)($r2['id_venta'] ?? 0);
revisar('las dos ventas se cobran igual', $c1 === 200 && $c2 === 200 && $v1 && $v2, substr($b1 . ' | ' . $b2, 0, 300));
revisar('la Caja avisa que no tomó folio, con lo que respondió el proveedor', isset($r1['dte']['ok']) && !$r1['dte']['ok'] && strpos($r1['dte']['mensaje'], 'MOCK') !== false, json_encode($r1['dte'] ?? null));
list(, $b) = pedir(BASE . '/Caja/ventas');
$ventas = array();
foreach (json($b)['ventas'] ?? array() as $v) $ventas[(int)$v['id_venta']] = $v;
revisar('en Ventas salen "Pendiente SII" con el motivo', !empty($ventas[$v1]['pendiente_dte']) && strpos($ventas[$v1]['motivo_dte'] ?? '', 'MOCK') === 0, json_encode($ventas[$v1] ?? null, JSON_UNESCAPED_UNICODE));
list(, $b) = pedir(BASE . '/Caja/dtePendientes');
$ids = array_column(json($b)['pendientes'] ?? array(), 'id_venta');
revisar('"Reenviar pendientes" las encuentra a las dos', in_array($v1, $ids, true) && in_array($v2, $ids, true), json_encode($ids));
list($c, $b) = pedir(BASE . '/Caja/enviosDte?id_venta=' . $v1);
$e = json($b);
revisar('"Ver envíos" muestra el intento al cobrar, con la respuesta del proveedor', $c === 200 && count($e['envios'] ?? array()) === 1
	&& $e['envios'][0]['origen'] === 'emision' && !$e['envios'][0]['ok'] && $e['envios'][0]['http'] === 200
	&& strpos($e['envios'][0]['respuesta'], '"status":1') !== false && !$e['emitido'], substr($b, 0, 300));

echo "Cierre con la opción marcada:\n";
pedir(BASE . '/Configuraciones/guardar', array('cierre_sin_dte_pendiente_web' => '1'));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
revisar('la Caja sabe que la opción está marcada', !empty(json($b)['config']['cierre_sin_dte']));
list($c, $b) = pedir(BASE . '/Caja/cerrar', array('efectivo_contado' => '0', 'fondo_siguiente' => '0'));
revisar('no deja cerrar la caja con documentos pendientes', $c === 409 && strpos(json($b)['error'] ?? '', 'pendientes de envío al SII') !== false, "código $c: " . substr($b, 0, 300));
list(, $b) = pedir(BASE . '/Caja/estado');
revisar('la caja sigue abierta', strpos($b, '"caja":null') === false);

echo "El proveedor vuelve: reenvío\n";
modo('ok');
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v1));
$r = json($b);
revisar('reenviar emite el documento con folio', $c === 200 && !empty($r['ok']) && (int)$r['folio'] >= 900000, "código $c: " . substr($b, 0, 300));
list(, $b) = pedir(BASE . '/Caja/enviosDte?id_venta=' . $v1);
$e = json($b);
revisar('"Ver envíos" muestra el reenvío exitoso arriba y el intento fallido abajo', count($e['envios'] ?? array()) === 2 && $e['envios'][0]['origen'] === 'reenvio'
	&& $e['envios'][0]['ok'] && $e['envios'][0]['folio'] === (int)$r['folio'] && !$e['envios'][1]['ok'] && $e['emitido'], substr($b, 0, 400));
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v1));
revisar('no se puede emitir dos veces', $c === 409 && strpos($b, 'ya fue emitido') !== false, "código $c: " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/Caja/ticketLocal', array('id_venta' => $v1));
revisar('se puede imprimir después de reenviar (con el folio nuevo)', $c === 200 && !empty(json($b)['operaciones']) && strpos($b, (string)$r['folio']) !== false, "código $c: " . substr($b, 0, 200));

echo "Opciones > Documentos (de cualquier caja):\n";
list(, $b) = pedir(BASE . '/Caja/documentosEmitidos?fecha=' . date('Y-m-d'));
$docs = array();
foreach (json($b)['documentos'] ?? array() as $d) $docs[$d['id_venta']] = $d;
revisar('el pendiente sale con Reenviar y su motivo; el emitido ya no', !empty($docs[$v2]['reenviable']) && strpos($docs[$v2]['motivo_dte'], 'MOCK') === 0
	&& empty($docs[$v1]['pendiente_sii']) && empty($docs[$v1]['reenviable']), json_encode(array($docs[$v1] ?? null, $docs[$v2] ?? null), JSON_UNESCAPED_UNICODE));
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v2));
revisar('se reenvía el segundo', $c === 200 && !empty(json($b)['ok']), substr($b, 0, 200));
list(, $b) = pedir(BASE . '/Caja/dtePendientes');
$ids = array_column(json($b)['pendientes'] ?? array(), 'id_venta');
revisar('ya no quedan pendientes de esta prueba', !in_array($v1, $ids, true) && !in_array($v2, $ids, true), json_encode($ids));

echo "Una venta que emite al cobrar también queda registrada:\n";
list($c, $r3) = $vender();
$v3 = (int)($r3['id_venta'] ?? 0);
list(, $b) = pedir(BASE . '/Caja/enviosDte?id_venta=' . $v3);
$e = json($b);
revisar('emitida al cobrar, con un envío "Al cobrar" exitoso', !empty($r3['dte']['ok']) && count($e['envios'] ?? array()) === 1 && $e['envios'][0]['ok'] && $e['envios'][0]['origen'] === 'emision', substr($b, 0, 300));

echo "Cierro la caja con un documento pendiente (v1.61.1): se encuentra después\n";
pedir(BASE . '/Configuraciones/guardar', array('cierre_sin_dte_pendiente_web' => '0'));
pedir(BASE . '/Configuraciones/guardar', array('inventario_cierre_caja' => '0'));
modo('fallar');
list(, $r4) = $vender();
$v4 = (int)($r4['id_venta'] ?? 0);
list(, $b) = pedir(BASE . '/Caja/dteResumen');
$res = json($b);
revisar('el indicador cuenta el pendiente en esta caja y en total', ($res['caja'] ?? 0) >= 1 && ($res['total'] ?? 0) >= ($res['caja'] ?? 0), $b);
$totalAntes = (int)($res['total'] ?? 0);
list($c, $b) = pedir(BASE . '/Caja/cerrar', array('efectivo_contado' => '0', 'declarado' => array(), 'fondo_siguiente' => ''));
revisar('con la opción apagada, la caja se cierra igual', $c === 200, "código $c: " . substr($b, 0, 300));
list(, $b) = pedir(BASE . '/Caja/dteResumen');
$res = json($b);
revisar('sin caja abierta, el indicador sigue contando el pendiente (aviso en la apertura)', (int)($res['total'] ?? 0) === $totalAntes && (int)($res['caja'] ?? -1) === 0, $b);
pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/dteResumen');
$res = json($b);
revisar('en la caja nueva: 0 en Ventas, pero el total sigue en Documentos', (int)($res['caja'] ?? -1) === 0 && (int)($res['total'] ?? 0) === $totalAntes, $b);
list(, $b) = pedir(BASE . '/Caja/documentosEmitidos?pendientes=1');
$lista = json($b)['documentos'] ?? array();
$el = null;
foreach ($lista as $d) if ($d['id_venta'] === $v4) $el = $d;
revisar('Documentos > "Pendientes de envío" lo muestra (de la caja cerrada), con fecha y Reenviar', $el && !empty($el['reenviable']) && preg_match('#^\d\d/\d\d \d\d:\d\d$#', $el['hora'])
	&& count($lista) === $totalAntes, json_encode($el, JSON_UNESCAPED_UNICODE) . ' de ' . count($lista));
modo('ok');
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v4));
revisar('se reenvía desde la caja nueva', $c === 200 && !empty(json($b)['ok']), "código $c: " . substr($b, 0, 200));
list(, $b) = pedir(BASE . '/Caja/dteResumen');
revisar('el indicador baja en uno', (int)(json($b)['total'] ?? -1) === $totalAntes - 1, $b);

modo('fallar');
terminar('documentos pendientes de envío al SII');
