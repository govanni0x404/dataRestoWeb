<?php
/**
 * Prueba v1.81.5 (pedido del usuario): la venta directa de la Caja exige Configuraciones > Mesa de venta directa (una mesa
 * que exista), porque su pedido queda en esa mesa. Revisa también "Imprimir comprobante al anular": con la casilla
 * apagada, anular una venta no imprime comprobante; marcada, sí.
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/mesa_venta_directa_test.php http://127.0.0.1:8020/index.php COPIA
 * ¡GRABA VENTAS! Solo con una COPIA (deja la configuración como estaba).
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba graba ventas. Córrela solo contra una COPIA.\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se corrió)\nOK: 0 pruebas de la mesa de venta directa (omitida)\n"; exit(0); }
function sql($q) { return trim(preg_replace('/\R?UPDATE \d+$/', '', trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')))); }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}

entrar();
sql("UPDATE configuracion SET modo_caja_web = 'ambos', admin_anular_venta_web = false");
list(, $b) = pedir(BASE . '/Caja/estado');
if (empty(json($b)['caja'])) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$prod = null; $efectivo = null; $doc = null;
foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && empty($p['exento'])) { $prod = $p; break; }
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
revisar('hay producto, efectivo y comprobante interno', $prod && $efectivo && $doc);
if (!$prod || !$efectivo || !$doc) terminar('mesa de venta directa');
$vender = function () use ($prod, $efectivo, $doc) {
	return postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => '', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16))));
};
$antes = sql('SELECT COALESCE(id_mesa_venta_directa::text, \'NULL\') || \'|\' || COALESCE(imprimir_comprobante_anulacion::text, \'NULL\') FROM configuracion LIMIT 1');
list($mesaAntes, $anulAntes) = explode('|', $antes);
$ventas0 = (int)sql('SELECT count(*) FROM venta');

// 1. Sin mesa de venta directa: no vende
sql('UPDATE configuracion SET id_mesa_venta_directa = NULL');
list($c, $r) = $vender();
revisar('sin mesa de venta directa: no vende (409)', $c === 409 && strpos($r['error'] ?? '', 'Falta la mesa de venta directa') !== false, "$c " . json_encode($r));
$noExiste = (int)sql('SELECT COALESCE(max(id_mesa), 0) + 1000 FROM mesa');
sql("UPDATE configuracion SET id_mesa_venta_directa = $noExiste");
list($c, $r) = $vender();
revisar('con una mesa que no existe: no vende', $c === 409 && strpos($r['error'] ?? '', 'no existe') !== false, "$c " . json_encode($r));
revisar('no quedó ninguna venta grabada', (int)sql('SELECT count(*) FROM venta') === $ventas0);

// 2. Configuraciones no deja grabar una mesa que no existe
list(, $b) = pedir(BASE . '/Configuraciones/guardar', array('id_mesa_venta_directa' => (string)$noExiste));
revisar('Configuraciones rechaza una mesa que no existe', (json($b)['status'] ?? '') === 'error' && strpos(json($b)['mensaje'] ?? '', 'no existe') !== false, $b);
list(, $b) = pedir(BASE . '/Configuraciones/guardar', array('id_mesa_venta_directa' => '0'));
revisar('Configuraciones rechaza 0', (json($b)['status'] ?? '') === 'error', $b);
$mesaOk = (int)sql('SELECT min(id_mesa) FROM mesa');
list(, $b) = pedir(BASE . '/Configuraciones/guardar', array('id_mesa_venta_directa' => (string)$mesaOk));
revisar('Configuraciones graba una mesa que existe', in_array(json($b)['status'] ?? '', array('success', 'parcial'), true) && (int)sql('SELECT id_mesa_venta_directa FROM configuracion') === $mesaOk, $b);

// 3. Con la mesa: vende, y el pedido queda en esa mesa
list($c, $r) = $vender();
$idVenta = (int)($r['id_venta'] ?? $r['venta']['id_venta'] ?? 0);
if (!$idVenta) $idVenta = (int)sql('SELECT max(id_venta) FROM venta');
revisar('con la mesa: vende', $c === 200, "$c " . substr(json_encode($r), 0, 300));
revisar('el pedido queda en la mesa de venta directa', (int)sql("SELECT id_mesa FROM cotizacion WHERE id_venta = $idVenta AND venta_directa IS TRUE ORDER BY id_cotizacion DESC LIMIT 1") === $mesaOk);

// 4. Imprimir comprobante al anular
sql('UPDATE configuracion SET imprimir_comprobante_anulacion = false');
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $idVenta, 'motivo' => 'prueba', 'autorizacion' => ''));
revisar('casilla apagada: anula sin imprimir comprobante', $c === 200 && !array_key_exists('impresion', json($b) ?: array()), "$c $b");
list($c, $r) = $vender();
$idVenta2 = (int)sql('SELECT max(id_venta) FROM venta');
sql('UPDATE configuracion SET imprimir_comprobante_anulacion = true');
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $idVenta2, 'motivo' => 'prueba', 'autorizacion' => ''));
revisar('casilla marcada: anula e imprime comprobante', $c === 200 && array_key_exists('impresion', json($b) ?: array()), "$c $b");

sql("UPDATE configuracion SET id_mesa_venta_directa = $mesaAntes, imprimir_comprobante_anulacion = $anulAntes");
terminar('mesa de venta directa');
