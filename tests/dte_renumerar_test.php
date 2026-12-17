<?php
/**
 * v1.107.0: «Renumerar y reenviar» (Opciones > Documentos > Pendientes de envío). Una boleta cuyo número interno ya lo usó
 * otro sistema en el mismo terminal (el proveedor responde "duplicado" sin timbre) recibe un número interno nuevo del
 * contador de ventas y se reenvía con él; la venta no cambia. Una pendiente por otra causa NO se puede renumerar.
 *
 * NO envía nada al proveedor real: igual que tests/dte_pendientes_test.php, con el proveedor de mentira (tests/dte_mock.php)
 * y la web en CI_ENV=testing con application/config/testing/caja.php apuntando a él.
 *   PRUEBA_PSQL="psql ... -d COPIA" php tests/dte_renumerar_test.php http://localhost:8002/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Solo contra una COPIA apuntada al proveedor de mentira, con PRUEBA_PSQL:\n  php tests/dte_renumerar_test.php URL COPIA\n";
	exit(1);
}
$ping = @file_get_contents('http://localhost:8098/newDte/');
if ($ping === false) { echo "Falta el proveedor de mentira: php -S localhost:8098 tests/dte_mock.php\n"; exit(1); }
function modo($m) { file_put_contents(sys_get_temp_dir() . '/dte_mock_modo', $m); }
function recibido() { return (int)@file_get_contents(sys_get_temp_dir() . '/dte_mock_ultimo'); }
function psql($q) { return trim((string)shell_exec('echo ' . escapeshellarg($q . ';') . ' | ' . getenv('PRUEBA_PSQL') . ' -At -X -q')); }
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
revisar('la migración dejó venta.folio_interno_web', psql("SELECT count(*) FROM information_schema.columns WHERE table_name = 'venta' AND column_name = 'folio_interno_web'") === '1');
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
revisar('hay boleta electrónica, efectivo y un producto', $boleta && $efectivo && $prod, json_encode(array(array_map(function ($d) { return array($d['cod_sii'] ?? null, $d['habilitado'] ?? null, $d['motivo'] ?? null); }, $cat['documentos'] ?? array()), (bool)$efectivo, (bool)$prod), JSON_UNESCAPED_UNICODE));
if (!$boleta || !$efectivo || !$prod) terminar('renumerar y reenviar');
$vender = function () use ($boleta, $efectivo, $prod) {
	return postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$boleta['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => '', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16))));
};
$doc = function ($id) {
	list(, $b) = pedir(BASE . '/Caja/documentosEmitidos?pendientes=1');
	foreach (json($b)['documentos'] ?? array() as $d) if ((int)$d['id_venta'] === $id) return $d;
	return null;
};

echo "El proveedor dice que el número interno ya se usó en el terminal:\n";
modo('duplicado');
list($c, $r) = $vender();
$v = (int)($r['id_venta'] ?? 0);
revisar('la venta se cobra y queda sin folio', $c === 200 && $v && empty($r['dte']['ok']), json_encode($r['dte'] ?? null, JSON_UNESCAPED_UNICODE));
// RESTO_DTE_FOLIO_INTERNO_BASE (.env) se suma a todo número interno: en este computador puede no ser 0
$base = 0;
foreach (@file(__DIR__ . '/../.env.php') ?: array() as $l) if (preg_match('/RESTO_DTE_FOLIO_INTERNO_BASE\D*(\d+)/', $l, $m)) $base = (int)$m[1];
// v1.108.2 / v1.114.0: en el primer envío, si el número está repetido se buscan otros saltando (el proveedor de mentira los rechaza todos)
revisar('el cobro buscó otros números: el último que fue es mayor que el de la venta', $v > 0 && recibido() > $v + $base, recibido() . ' vs ' . ($v + $base));
$d = $doc($v);
revisar('en Pendientes de envío sale con el motivo y «Renumerar y reenviar»', $d && !empty($d['reenviable']) && !empty($d['renumerable'])
	&& strpos($d['motivo_dte'], 'ya se envió antes en este terminal') !== false, json_encode($d, JSON_UNESCAPED_UNICODE));
$antesReenvio = recibido();
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v));
revisar('Reenviar busca otro número libre (aquí el terminal los tiene todos: sigue pendiente)', $c === 502 && recibido() > $antesReenvio, "código $c, recibido " . recibido() . " antes $antesReenvio");

echo "Renumerar y reenviar:\n";
$sigAntes = (int)psql("SELECT last_value FROM venta_id_venta_seq");
$antes = psql("SELECT total || '|' || id_caja || '|' || (SELECT count(*) FROM detalle_venta WHERE id_venta = $v) || '|' || (SELECT count(*) FROM pago_venta WHERE id_venta = $v) FROM venta WHERE id_venta = $v");
modo('ok');
list($c, $b) = pedir(BASE . '/Caja/renumerarDte', array('id_venta' => $v));
$rr = json($b);
$nuevo = (int)($rr['numero_interno'] ?? 0);
revisar('se emite con folio', $c === 200 && !empty($rr['ok']) && (int)$rr['folio'] >= 900000, "código $c: " . substr($b, 0, 300));
revisar('con un número interno nuevo, mayor que la venta y sacado del contador', $nuevo > $v && $nuevo > $sigAntes && recibido() === $nuevo + $base, "nuevo $nuevo, contador antes $sigAntes, recibido " . recibido());
revisar('queda guardado en la venta', (int)psql("SELECT folio_interno_web FROM venta WHERE id_venta = $v") === $nuevo);
revisar('la venta no cambió (total, caja, productos y pagos)', psql("SELECT total || '|' || id_caja || '|' || (SELECT count(*) FROM detalle_venta WHERE id_venta = $v) || '|' || (SELECT count(*) FROM pago_venta WHERE id_venta = $v) FROM venta WHERE id_venta = $v") === $antes);
revisar('el folio quedó en la venta', (int)psql("SELECT folio_dte FROM venta WHERE id_venta = $v") === (int)($rr['folio'] ?? -1));
list($c, $b) = pedir(BASE . '/Caja/renumerarDte', array('id_venta' => $v));
revisar('no se renumera una ya emitida', $c === 409 && strpos($b, 'ya fue emitido') !== false, "código $c: " . substr($b, 0, 200));
list($c2, $r2) = $vender();
$v2 = (int)($r2['id_venta'] ?? 0);
revisar('la venta siguiente no usa el número que se gastó', $v2 > $nuevo, "venta $v2, número $nuevo");

echo "Renumerada que vuelve a fallar: el reintento usa el MISMO número nuevo\n";
modo('duplicado');
list(, $r3) = $vender();
$v3 = (int)($r3['id_venta'] ?? 0);
list($c, $b) = pedir(BASE . '/Caja/renumerarDte', array('id_venta' => $v3));
$n3 = (int)psql("SELECT folio_interno_web FROM venta WHERE id_venta = $v3");
revisar('renumerada, el proveedor la vuelve a rechazar y queda pendiente', $c === 502 && $n3 > $v3 && recibido() === $n3 + $base, "código $c, número $n3, recibido " . recibido());
modo('fallar');
pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v3));
revisar('un Reenviar después usa el número nuevo guardado (no el de la venta)', recibido() === $n3 + $base, recibido() . " vs $n3");
$d3 = $doc($v3);
revisar('si el último rechazo no fue "número repetido", ya no ofrece renumerar', $d3 && !empty($d3['reenviable']) && empty($d3['renumerable']), json_encode($d3, JSON_UNESCAPED_UNICODE));
list($c, $b) = pedir(BASE . '/Caja/renumerarDte', array('id_venta' => $v3));
revisar('y el servidor tampoco deja (podría duplicar un documento emitido)', $c === 409 && strpos(json($b)['error'] ?? '', 'número interno repetido') !== false, "código $c: " . substr($b, 0, 200));
modo('ok');
list($c, $b) = pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v3));
revisar('Reenviar la emite con su número nuevo', $c === 200 && recibido() === $n3 + $base, "código $c, recibido " . recibido());

echo "Una pendiente por otra causa:\n";
modo('fallar');
list(, $r4) = $vender();
$v4 = (int)($r4['id_venta'] ?? 0);
list($c, $b) = pedir(BASE . '/Caja/renumerarDte', array('id_venta' => $v4));
revisar('no se puede renumerar', $c === 409 && (int)psql("SELECT COALESCE(folio_interno_web, 0) FROM venta WHERE id_venta = $v4") === 0, "código $c: " . substr($b, 0, 200));
modo('ok');
pedir(BASE . '/Caja/reenviarDte', array('id_venta' => $v4));
revisar('y Reenviar usa el número de la venta, como siempre', recibido() === $v4 + $base, recibido() . " vs $v4");
terminar('renumerar y reenviar');
