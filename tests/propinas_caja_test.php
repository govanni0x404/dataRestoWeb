<?php
/**
 * v1.85.0: Configuraciones > Propinas > "Las propinas con tarjeta se pagan en efectivo desde la caja".
 * Marcada (como siempre): todas las propinas salen del efectivo. Desmarcada: solo las de efectivo; las de tarjeta se pagan
 * aparte, el efectivo esperado no queda negativo, se puede retirar y el cierre cuadra. Un cierre hecho no cambia si
 * después se cambia la opción.
 * ¡GRABA VENTAS Y CIERRA LA CAJA! SOLO EN UNA COPIA:
 *   php tests/propinas_caja_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) { echo "Graba ventas y cierra la caja: córrela solo contra una COPIA (segundo argumento COPIA y PRUEBA_PSQL).\n"; exit(1); }
function sql($q) { return trim((string)shell_exec(getenv('PRUEBA_PSQL') . ' -Atqc ' . escapeshellarg($q) . ' 2>&1')); }
entrar();
list(, $b) = pedir(BASE . '/Login/postLoginWarmup', array());
revisar('se aplican las migraciones', !empty(json($b)['ok']), $b);

function caja() { list(, $b) = pedir(BASE . '/Caja/estado'); return json($b)['caja'] ?? null; }
function vender($venta)
{
	$ch = curl_init(BASE . '/Caja/vender');
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($venta), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}
function opcion($valor) { pedir(BASE . '/Configuraciones/guardar', array('propinas_tarjeta_desde_caja' => $valor ? '1' : '0')); }
function cerrar($cf, $contado)
{
	$declarado = array();
	foreach ($cf['por_forma_pago'] ?? array() as $f) if (empty($f['efectivo'])) $declarado[(int)$f['id_fpago']] = (int)$f['monto'] + (int)$f['propina'];
	list($c, $b) = pedir(BASE . '/Caja/cerrar', array('efectivo_contado' => $contado, 'declarado' => $declarado));
	return array($c, json($b), $b);
}

echo "La opción:\n";
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('Configuraciones muestra la casilla, marcada', (bool)preg_match('/name="propinas_tarjeta_desde_caja" value="1" checked/', $html));
// En la COPIA: sin inventario al cierre (lo prueba otra prueba), con propina en venta directa y sin mesas abiertas
pedir(BASE . '/Configuraciones/guardar', array('inventario_cierre_caja' => '0', 'propina_en_venta_directa' => '1'));
sql("UPDATE mesa SET disponible = true, id_cotizacion = NULL, bloqueo_caja = false, bloqueo_pedido = false");
sql("UPDATE cotizacion SET pagado = true WHERE COALESCE(id_mesa, 0) > 0 AND pagado IS NOT TRUE");
opcion(true);

// Caja nueva con fondo $0 (si quedó una abierta en la copia, se cierra antes)
$c0 = caja();
if ($c0) { list($c) = cerrar($c0, max(0, (int)$c0['efectivo_esperado'])); revisar('se cierra la caja que estaba abierta en la copia', $c === 200, "código $c"); }
list(, $b) = pedir(BASE . '/Caja/estado');
$ap = json($b); $control = 0;
foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
list($c, $b) = pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
revisar('se abre la caja con fondo $0', $c === 200 && caja(), "código $c " . substr($b, 0, 200));

list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b); $esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$prod = null; foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
$efectivo = $tarjeta = null;
foreach ($cat['formas_pago'] ?? array() as $f) {
	if (!empty($f['efectivo'])) { if (!$efectivo) $efectivo = $f; }
	elseif (!$tarjeta && empty($f['credito']) && empty($f['cortesia'])) $tarjeta = $f;
}
$doc = null; foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
revisar('hay producto, efectivo, tarjeta y comprobante', $prod && $efectivo && $tarjeta && $doc);
if (!$prod || !$efectivo || !$tarjeta || !$doc) terminar('propinas y caja');
$T = (int)$prod['precio'] * 10;   // 10 unidades: alcanza para el retiro
function venta($fpago, $propina, $T)
{
	global $prod, $doc;
	return array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1, 'id_cliente' => 0,
		'descuento' => 0, 'propina' => $propina, 'observacion' => 'PRUEBA PROPINAS', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 10, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$fpago, 'monto' => $T + $propina)), 'token' => bin2hex(random_bytes(16)));
}
echo "Ventas: una con {$tarjeta['nombre']} (\$$T + propina \$5.000) y una en efectivo (\$$T + propina \$100):\n";
list($c, , $b) = vender(venta($tarjeta['id_fpago'], 5000, $T)); revisar('venta con tarjeta y propina', $c === 200, "código $c " . substr($b, 0, 200));
list($c, , $b) = vender(venta($efectivo['id_fpago'], 100, $T)); revisar('venta en efectivo y propina', $c === 200, "código $c " . substr($b, 0, 200));

echo "Marcada (como siempre):\n";
$r = caja();
revisar('las propinas son $5.100', (int)$r['propinas'] === 5100, $r['propinas']);
revisar("el efectivo esperado descuenta todas las propinas (\$$T + 100 - 5.100)", (int)$r['efectivo_esperado'] === $T + 100 - 5100, $r['efectivo_esperado']);
list($c, $b) = pedir(BASE . '/Caja/movimiento', array('tipo' => 'retiro', 'monto' => $T, 'observacion' => 'prueba'));
revisar("un retiro de \$$T no se deja (no alcanza)", $c === 400, "código $c " . substr($b, 0, 150));

echo "Desmarcada:\n";
opcion(false);
$r = caja();
revisar("el efectivo esperado solo descuenta la propina en efectivo (\$$T)", (int)$r['efectivo_esperado'] === $T, $r['efectivo_esperado']);
revisar('informa las propinas que se pagan aparte ($5.000)', (int)($r['propinas_aparte'] ?? -1) === 5000 && ($r['propinas_tarjeta_caja'] ?? null) === false);
$fT = null; foreach ($r['por_forma_pago'] as $f) if ((int)$f['id_fpago'] === (int)$tarjeta['id_fpago']) $fT = $f;
revisar('la tarjeta sigue con su propina (para cuadrar con los vouchers)', $fT && (int)$fT['monto'] + (int)$fT['propina'] === $T + 5000);
list($c, $b) = pedir(BASE . '/Caja/movimiento', array('tipo' => 'retiro', 'monto' => 1000, 'observacion' => 'prueba'));
revisar('ahora el retiro de $1.000 se hace', $c === 200, "código $c " . substr($b, 0, 150));
$r = caja();
revisar('y el esperado baja $1.000', (int)$r['efectivo_esperado'] === $T - 1000, $r['efectivo_esperado']);

echo "Cerrar contando lo esperado:\n";
list($c, $rc, $b) = cerrar($r, $T - 1000);
$idCaja = (int)($rc['id_caja'] ?? 0);
revisar('la caja se cierra', $c === 200 && $idCaja > 0, "código $c " . substr($b, 0, 200));
revisar('sin diferencia (la propina de tarjeta no se cuenta como sobrante)', isset($rc['diferencia']) && (int)$rc['diferencia'] === 0, $b);
revisar('la caja guarda la regla con que se cerró', sql("SELECT propinas_tarjeta_desde_caja FROM caja WHERE id_caja = $idCaja") === 'f');
$esperadoTxt = '$' . number_format($T - 1000, 0, ',', '.');
list($c, $html) = pedir(BASE . '/Caja/cierreTicket/' . $idCaja, null, false);
revisar("el ticket de cierre dice efectivo esperado $esperadoTxt", strpos($html, $esperadoTxt) !== false);

echo "Se vuelve a marcar la opción después:\n";
opcion(true);
list($c, $html) = pedir(BASE . '/Caja/cierreTicket/' . $idCaja, null, false);
revisar('el cierre ya hecho no cambia', strpos($html, $esperadoTxt) !== false);
terminar('propinas y caja');
