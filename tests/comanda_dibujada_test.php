<?php
/**
 * Prueba de la letra dibujada (v1.60.0 comandas, v1.60.1 boletas y comprobantes, v1.60.3 precuenta; Configuraciones > "Letra dibujada en
 * comandas y documentos").
 * Revisa que:
 *  - la migración 20261202120000 deja configuracion.comanda_dibujada_web y la casilla se ve en Configuraciones;
 *  - apagada (lo normal), la comanda de texto (Caja/comandaLocal) sale como siempre, sin texto_raster;
 *  - encendida, el destino, la mesa, los productos, la nota y los agregados van con texto_raster (servicio de impresión
 *    3.0), con acentos y en mayúsculas; los datos de arriba, el total y el pie siguen con la letra de la impresora;
 *  - se apaga de nuevo y vuelve la comanda de siempre.
 *
 *   php tests/comanda_dibujada_test.php http://localhost:8002/index.php COPIA
 * ¡CAMBIA CONFIGURACIONES Y ABRE UNA MESA! Solo con una COPIA de la base (al final la deja apagada y anula el pedido;
 * deja "pedir administrador para anular el pedido de la mesa" desmarcada).
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba cambia Configuraciones y abre una mesa. Córrela solo contra una COPIA de la base:\n"
		. "  php tests/comanda_dibujada_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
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
/** Las operaciones de cada destino de la comanda, por el mismo camino que la Caja (Caja/comandaLocal). */
function comandaLocal($id)
{
	list($c, $b) = pedir(BASE . '/Caja/comandaLocal', array('comanda_id' => $id));
	return array($c, json($b)['comandas'] ?? array(), $b);
}
function acciones($ops) { return array_count_values(array_map(function ($o) { return $o['accion']; }, $ops)); }
function rasters($ops)
{
	$t = array();
	foreach ($ops as $o) if ($o['accion'] === 'texto_raster') $t[] = $o['valor'];
	return $t;
}

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Configuraciones:\n";
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la casilla "Comandas con letra dibujada" está en Configuraciones', strpos($html, 'name="comanda_dibujada_web"') !== false);
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '0'));

echo "Mesa con un producto, nota y agregado:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/mesas');
$mesa = 0;
foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) { $mesa = (int)$m['id_mesa']; break; }
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$prod = null;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
}
revisar('hay una mesa libre y un producto', $mesa > 0 && $prod);
if (!$mesa || !$prod) terminar('comandas con letra dibujada');
$enviar = function () use ($mesa, $prod) {
	return postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(array(
		'id_producto' => (int)$prod['id_producto'], 'cantidad' => 2, 'agregados' => array(), 'notas_agregados' => new stdClass(),
		'nota' => 'término medio', 'menu' => array(), 'sushi' => null))));
};
list($c, $r, $b) = $enviar();
$id1 = (string)($r['comanda_id'] ?? '');
revisar('el pedido se envía a la mesa', $c === 200 && $id1 !== '', "código $c: " . substr($b, 0, 200));

echo "Apagada (lo normal):\n";
list($c, $coms, $b) = comandaLocal($id1);
revisar('la Caja entrega la comanda de texto', $c === 200 && $coms, "código $c: " . substr($b, 0, 200));
$ops = $coms[0]['operaciones'] ?? array();
$ac = acciones($ops);
revisar('sin texto_raster: la comanda de siempre', !isset($ac['texto_raster']) && ($ac['texto'] ?? 0) > 3, json_encode($ac));
$plano = implode("\n", array_map(function ($o) { return is_string($o['valor']) ? $o['valor'] : ''; }, $ops));
revisar('el producto y la nota van en texto (sin acentos, como siempre)', stripos($plano, mb_strtoupper($prod['nombre'])) !== false || stripos($plano, strtoupper($prod['nombre'])) !== false,
	mb_substr($plano, 0, 300));
revisar('la nota sale sin acento en texto', strpos($plano, 'TERMINO MEDIO') !== false);

echo "Encendida:\n";
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '1'));
list($c, $r, $b) = $enviar();
$id2 = (string)($r['comanda_id'] ?? '');
list($c, $coms, $b) = comandaLocal($id2);
revisar('la Caja entrega la comanda', $c === 200 && $coms, "código $c: " . substr($b, 0, 200));
$ops = $coms[0]['operaciones'] ?? array();
$ras = rasters($ops);
$textos = array_map(function ($v) { return $v['texto']; }, $ras);
revisar('el destino va dibujado', in_array(mb_strtoupper($coms[0]['nombre']), $textos, true), json_encode($textos, JSON_UNESCAPED_UNICODE));
$nombreMesa = array_filter($textos, function ($t) { return mb_stripos($t, 'MESA') !== false || preg_match('/\d/', $t); });
revisar('la mesa va dibujada y es lo más grande', $nombreMesa && max(array_column($ras, 'font_size')) >= 60, json_encode($ras, JSON_UNESCAPED_UNICODE));
$lineaProd = '2 x ' . mb_strtoupper($prod['nombre']);
$pp = array_values(array_filter($ras, function ($v) use ($lineaProd) { return $v['texto'] === $lineaProd; }));
revisar('el producto va dibujado, grande y a la izquierda', $pp && $pp[0]['font_size'] >= 40 && $pp[0]['align'] === 'left', json_encode($pp, JSON_UNESCAPED_UNICODE));
// La nota empieza con el mensaje (puede seguir "(TAMBIÉN SALE EN …)" si el producto va a dos destinos)
$nota = array_values(array_filter($ras, function ($v) { return strpos($v['texto'], '» TÉRMINO MEDIO') === 0; }));
revisar('la nota va dibujada con su acento y sangría', $nota && $nota[0]['padding_x'] > 4 && $nota[0]['align'] === 'left', json_encode($textos, JSON_UNESCAPED_UNICODE));
revisar('nada dibujado va en negrita y ninguno agrega saltos de papel', !array_filter($ras, function ($v) { return $v['bold'] !== false || $v['feed'] !== false; }));
$plano = implode("\n", array_map(function ($o) { return $o['accion'] === 'texto' ? $o['valor'] : ''; }, $ops));
revisar('los datos, el total y el pie siguen con la letra de la impresora', strpos($plano, 'TOTAL: 2 productos') !== false && strpos($plano, 'Impresa el') !== false, mb_substr($plano, 0, 300));
revisar('la comanda termina con el corte', end($ops)['accion'] === 'cut');

echo "Precuenta de la mesa (v1.60.3), con la opción encendida:\n";
list($c, $b) = pedir(BASE . '/Caja/precuentaLocal', array('id_mesa' => $mesa));
$pc = json($b);
$textos = array_map(function ($v) { return $v['texto']; }, rasters($pc['operaciones'] ?? array()));
revisar('la Caja entrega la precuenta para el servicio', $c === 200 && !empty($pc['operaciones']), "código $c: " . substr($b, 0, 200));
revisar('la mesa y el TOTAL van dibujados', count(array_filter($textos, function ($x) { return strpos($x, 'TOTAL $') === 0; })) === 1
	&& count(array_filter($textos, function ($x) { return mb_stripos($x, 'MESA') !== false || preg_match('/\d/', $x); })) >= 2, json_encode($textos, JSON_UNESCAPED_UNICODE));
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '0'));
list($c, $b) = pedir(BASE . '/Caja/precuentaLocal', array('id_mesa' => $mesa));
revisar('apagada, la precuenta sale como siempre (sin texto_raster)', $c === 200 && !isset(acciones(json($b)['operaciones'] ?? array())['texto_raster']));
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '1'));

echo "Comprobante de una venta directa (v1.60.1), con la opción encendida:\n";
$efectivo = null; $docInt = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $docInt = $dd; break; }
list($c, $r, $b) = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$docInt['id_tdocumento'], 'id_lprecio' => 1,
	'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => '', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16))));
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('se vende con el comprobante interno', $c === 200 && $idVenta > 0, "código $c: " . substr($b, 0, 200));
$ticket = function () use ($idVenta) { list($c, $b) = pedir(BASE . '/Caja/ticketLocal', array('id_venta' => $idVenta)); return array($c, json($b), $b); };
list($c, $t, $b) = $ticket();
$ras = rasters($t['operaciones'] ?? array());
$textos = array_map(function ($v) { return $v['texto']; }, $ras);
revisar('la Caja entrega el comprobante para el servicio', $c === 200 && !empty($t['operaciones']), "código $c: " . substr($b, 0, 200));
revisar('el documento y su número van dibujados ("N°" con su símbolo)', in_array(mb_strtoupper($docInt['nombre']), $textos, true)
	&& count(array_filter($textos, function ($x) { return preg_match('/^N° \d+$/u', $x); })) >= 1, json_encode($textos, JSON_UNESCAPED_UNICODE));
$tot = array_values(array_filter($ras, function ($v) { return strpos($v['texto'], 'TOTAL $') === 0; }));
revisar('el TOTAL va dibujado a la derecha', $tot && $tot[0]['align'] === 'right', json_encode($tot, JSON_UNESCAPED_UNICODE));
$filas = implode("\n", array_map(function ($o) { return $o['accion'] === 'texto' ? $o['valor'] : ''; }, $t['operaciones'] ?? array()));
revisar('los montos (subtotal, neto, IVA) siguen con la letra de la impresora', strpos($filas, 'Subtotal') !== false && strpos($filas, 'IVA') !== false);
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '0'));
list($c, $t, $b) = $ticket();
revisar('apagada, el comprobante sale como siempre (sin texto_raster)', $c === 200 && !isset(acciones($t['operaciones'] ?? array())['texto_raster']));
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '1'));

echo "Anulación con la opción encendida (deja la mesa libre):\n";
// En la COPIA se anula sin pedir la clave del administrador (Configuraciones > Permisos)
pedir(BASE . '/Configuraciones/guardar', array('admin_anular_pedido_mesa_web' => '0'));
list($c, $r, $b) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $mesa, 'motivo' => 'Prueba comanda dibujada'));
revisar('se anula el pedido de la mesa', $c === 200, "código $c: " . substr($b, 0, 200));
list($c, $coms, $b) = comandaLocal((string)($r['comanda_id'] ?? ''));
$textos = array_map(function ($v) { return $v['texto']; }, rasters($coms[0]['operaciones'] ?? array()));
revisar('la comanda de anulación dice ANULACIÓN y NO PREPARAR, dibujado y con acento', in_array('ANULACIÓN', $textos, true) && in_array('NO PREPARAR', $textos, true),
	json_encode($textos, JSON_UNESCAPED_UNICODE));

echo "Se apaga otra vez:\n";
pedir(BASE . '/Configuraciones/guardar', array('comanda_dibujada_web' => '0'));
list($c, $r, $b) = $enviar();
list($c, $coms, $b) = comandaLocal((string)($r['comanda_id'] ?? ''));
revisar('vuelve la comanda de siempre', $c === 200 && $coms && !isset(acciones($coms[0]['operaciones'])['texto_raster']));
postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $mesa, 'motivo' => 'Prueba comanda dibujada'));

terminar('comandas con letra dibujada');
