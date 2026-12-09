<?php
/**
 * v1.66.17 (pregunta del usuario: "¿los créditos están funcionando bien? el monto tope del cliente, el pago, las
 * anulaciones de pago de crédito, o anular una boleta o comprobante que se vendió a crédito"): créditos de clientes
 * (fiado) de punta a punta en la Caja, como lo usa el cajero.
 *
 * ¡GRABA VENTAS, PAGOS Y UN CLIENTE DE PRUEBA! Úsala SOLO en una COPIA de la base:
 *   PRUEBA_PSQL="psql -h 127.0.0.1 -p 5440 -U postgres -d DataRestoWeb" php tests/creditos_test.php http://127.0.0.1:8094/index.php COPIA
 *
 * Revisa:
 *  - crédito sin cliente: se rechaza;
 *  - tope (cliente.creditomaximo): dentro del tope se vende y queda la deuda; pasado el tope se rechaza sin grabar nada;
 *    justo el disponible sí; tope 0 = sin límite;
 *  - pago mixto (efectivo + crédito): la deuda es solo la parte a crédito;
 *  - no se puede pagar de más con crédito (quedaría una deuda mayor que la venta);
 *  - anular una venta a crédito sin pagos: sale la deuda y vuelve el cupo;
 *  - pagar créditos: la deuda queda en 0, el efectivo entra a la caja, no se paga dos veces, no se paga una venta anulada;
 *  - anular una venta a crédito ya pagada: se rechaza (se usa Devolver);
 *  - plazo vencido: con un crédito vencido no se le da más crédito;
 *  - devolución de una venta a crédito impaga: se devuelve "a crédito" y baja la deuda; en efectivo se rechaza.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba graba ventas y pagos de crédito. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"psql -h 127.0.0.1 -p 5440 -U postgres -d DataRestoWeb\" php tests/creditos_test.php http://127.0.0.1:8094/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la deuda: no se corrió la prueba)\nOK: 0 pruebas de créditos (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
}
function uno($q) { $f = sql($q); return $f ? $f[0][0] : null; }
function caja() { list(, $b) = pedir(BASE . '/Caja/estado'); return json($b)['caja'] ?? null; }
function vender($venta)
{
	$ch = curl_init(BASE . '/Caja/vender');
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($venta), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
function devolver($cuerpo)
{
	$ch = curl_init(BASE . '/Caja/devolver');
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($cuerpo), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
entrar();
pedir(BASE . '/Login/postLoginWarmup', array());   // aplica las migraciones pendientes en la copia

echo "Preparar (solo en la COPIA):\n";
// Sin clave de administrador para anular ni devolver (la prueba no la conoce)
foreach (array('admin_anular_venta_web', 'admin_devolucion_web', 'admin_anulacion_eliminacion') as $col) {
	if (uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = '$col'") === '1') sql("UPDATE configuracion SET $col = false");
}
$c0 = caja();
if (!$c0) {
	list(, $b) = pedir(BASE . '/Caja/estado');
	$ap = json($b);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '10000', 'id_control_caja' => $control));
	$c0 = caja();
}
revisar('hay una caja abierta', is_array($c0));
// La forma de pago de crédito de Configuraciones puede estar desactivada en la base de pruebas: en la COPIA se activa
if (uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'fpago' AND column_name = 'vigente'") === '1') {
	sql('UPDATE fpago SET vigente = true WHERE id_fpago = (SELECT id_fpago_creditodirecto FROM configuracion LIMIT 1)');
}
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$especiales = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $especiales[(int)$x['id_producto']] = true;
$prod = null;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento']) && !isset($especiales[(int)$p['id_producto']])) { $prod = $p; break; }
}
$efectivo = $credito = null;
foreach ($cat['formas_pago'] ?? array() as $f) {
	if (!empty($f['efectivo']) && !$efectivo) $efectivo = $f;
	if (!empty($f['credito']) && !$credito) $credito = $f;
}
$doc = null;
foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
revisar('hay un producto, efectivo, crédito y un comprobante interno', $prod && $efectivo && $credito && $doc,
	'producto ' . ($prod ? 'sí' : 'no') . ', efectivo ' . ($efectivo ? 'sí' : 'no') . ', crédito ' . ($credito ? 'sí' : 'no') . ', documento ' . ($doc ? 'sí' : 'no'));
if (!$prod || !$efectivo || !$credito || !$doc || !$c0) terminar('créditos');
$precio = (int)$prod['precio'];
// Cliente de prueba: cupo para 3 unidades, plazo 30 días
$cupo = $precio * 3;
$rut = 77000000 + random_int(1, 999999);
$idCliente = (int)uno("INSERT INTO cliente (nombre_cliente, rut, dv, direccion, telefono, mail, creditomaximo, plazo_credito) VALUES ('CLIENTE PRUEBA CREDITO', $rut, '0', 'SIN DIRECCION', '', '', $cupo, 30) RETURNING id_cliente");
revisar("cliente de prueba con cupo \$$cupo (3 x \$$precio)", $idCliente > 0);
if ($idCliente <= 0) terminar('créditos');

function venta($cant, $pagos, $idCliente)
{
	global $prod, $doc;
	return array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1, 'id_cliente' => $idCliente,
		'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA CREDITO', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => $cant, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => $pagos, 'token' => bin2hex(random_bytes(16)));
}
function deuda($idCliente)
{
	return (int)uno("SELECT COALESCE(sum(cc.monto - COALESCE(cc.pagado, 0)), 0) FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
		WHERE cc.id_cliente = $idCliente AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'");
}
function ventasCliente($idCliente) { return (int)uno("SELECT count(*) FROM venta WHERE id_cliente = $idCliente"); }
$cr = function ($m) use ($credito) { return array('id_fpago' => (int)$credito['id_fpago'], 'monto' => $m); };
$ef = function ($m) use ($efectivo) { return array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $m); };

echo "Venta a crédito y tope del cliente:\n";
list($c, , $b) = vender(venta(1, array($cr($precio)), 0));
revisar('a crédito sin cliente se rechaza', $c >= 400 && $c < 500, "código $c: " . substr($b, 0, 150));
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
$v1 = (int)($r['id_venta'] ?? 0);
revisar('dentro del tope se vende a crédito', $c === 200 && $v1 > 0, "código $c: " . substr($b, 0, 200));
revisar("y queda la deuda (\$$precio)", deuda($idCliente) === $precio, 'deuda ' . deuda($idCliente));
revisar('una sola línea de deuda por la venta (ni el trigger ni la web la anotan dos veces)', (int)uno("SELECT count(*) FROM ctacte_cliente WHERE id_venta = $v1") === 1);
$antes = ventasCliente($idCliente);
list($c, , $b) = vender(venta(3, array($cr($precio * 3)), $idCliente));
revisar('pasado el tope se rechaza (debe 1, pide 3, cupo 3)', $c === 409 && strpos($b, 'cupo') !== false, "código $c: " . substr($b, 0, 200));
revisar('y no graba nada', ventasCliente($idCliente) === $antes && deuda($idCliente) === $precio);
list($c, $r, $b) = vender(venta(2, array($cr($precio * 2)), $idCliente));
$v2 = (int)($r['id_venta'] ?? 0);
revisar('justo lo disponible sí se vende (2 más)', $c === 200 && $v2 > 0, "código $c: " . substr($b, 0, 200));
revisar('la deuda llega al tope', deuda($idCliente) === $cupo, 'deuda ' . deuda($idCliente));
list($c, , $b) = vender(venta(1, array($cr($precio)), $idCliente));
revisar('con el cupo lleno, no se vende ni uno más a crédito', $c === 409 && strpos($b, 'cupo') !== false, "código $c: " . substr($b, 0, 150));

echo "Pago mixto y pagar de más:\n";
sql("UPDATE cliente SET creditomaximo = 0 WHERE id_cliente = $idCliente");
list($c, $r, $b) = vender(venta(2, array($ef($precio), $cr($precio)), $idCliente));
$v3 = (int)($r['id_venta'] ?? 0);
revisar('tope 0 = sin límite: se vende aunque ya debía el cupo anterior', $c === 200 && $v3 > 0, "código $c: " . substr($b, 0, 200));
revisar('en un pago mixto (efectivo + crédito) la deuda es solo la parte a crédito', (int)uno("SELECT COALESCE(sum(monto), 0) FROM ctacte_cliente WHERE id_venta = $v3") === $precio,
	'deuda de la venta ' . uno("SELECT COALESCE(sum(monto), 0) FROM ctacte_cliente WHERE id_venta = $v3"));
$antes = ventasCliente($idCliente);
list($c, $r, $b) = vender(venta(1, array($cr($precio * 5)), $idCliente));
$vMas = (int)($r['id_venta'] ?? 0);
revisar('no se puede pagar de más con crédito (la deuda sería mayor que la venta)', $c >= 400 || ($vMas > 0 && (int)uno("SELECT COALESCE(sum(monto), 0) FROM ctacte_cliente WHERE id_venta = $vMas") === $precio),
	"código $c, deuda de la venta " . ($vMas ? uno("SELECT COALESCE(sum(monto), 0) FROM ctacte_cliente WHERE id_venta = $vMas") : '-'));
if ($vMas > 0) pedir(BASE . '/Caja/anular', array('id_venta' => $vMas, 'motivo' => 'prueba'));
sql("UPDATE cliente SET creditomaximo = $cupo WHERE id_cliente = $idCliente");

echo "Pestaña Créditos:\n";
list($c, $b) = pedir(BASE . '/Caja/creditosCliente?id_cliente=' . $idCliente);
$cc = json($b);
$deudaTotal = deuda($idCliente);
revisar('muestra la deuda del cliente', $c === 200 && (int)($cc['cliente']['deuda'] ?? -1) === $deudaTotal, "pantalla " . ($cc['cliente']['deuda'] ?? '?') . ", base $deudaTotal");
revisar('y una línea por venta pendiente (3)', count($cc['pendientes'] ?? array()) === 3, count($cc['pendientes'] ?? array()) . ' líneas');
list($c, $b) = pedir(BASE . '/Caja/clientesConDeuda');
$lista = json($b)['clientes'] ?? array();
$enLista = array_values(array_filter($lista, function ($x) use ($idCliente) { return (int)$x['id_cliente'] === $idCliente; }));
revisar('sale en la lista de clientes con deuda, con el mismo monto', $enLista && (int)$enLista[0]['deuda'] === $deudaTotal);

echo "Anular una venta a crédito sin pagos:\n";
$ca = caja();
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $v2, 'motivo' => 'prueba de crédito'));
revisar('se anula', $c === 200 && !empty(json($b)['ok']), "código $c: " . substr($b, 0, 200));
revisar('su deuda desaparece', (int)uno("SELECT count(*) FROM ctacte_cliente WHERE id_venta = $v2") === 0 && deuda($idCliente) === $deudaTotal - $precio * 2,
	'deuda ' . deuda($idCliente));
$cb = caja();
revisar('y sale de las ventas de la caja', (int)$cb['ventas'] === (int)$ca['ventas'] - $precio * 2, "antes {$ca['ventas']}, después {$cb['ventas']}");
// el tope vuelve a tener espacio: debe 1 (v1) + 1 (crédito de v3) = 2 de 3
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
$v4 = (int)($r['id_venta'] ?? 0);
revisar('el cupo liberado se puede volver a usar', $c === 200 && $v4 > 0, "código $c: " . substr($b, 0, 200));

echo "Pagar créditos:\n";
list(, $b) = pedir(BASE . '/Caja/creditosCliente?id_cliente=' . $idCliente);
$pend = json($b)['pendientes'] ?? array();
$porVenta = array();
foreach ($pend as $x) $porVenta[(int)$x['id_venta']] = $x;
revisar('la venta anulada ya no sale como pendiente', !isset($porVenta[$v2]));
$ca = caja();
$aPagar = array($porVenta[$v1]['id_ctacte'] ?? 0, $porVenta[$v3]['id_ctacte'] ?? 0);
$montoPago = ($porVenta[$v1]['saldo'] ?? 0) + ($porVenta[$v3]['saldo'] ?? 0);
list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $idCliente, 'id_fpago' => (int)$efectivo['id_fpago'], 'ids' => $aPagar,
	'paga_con' => $montoPago + 1000, 'observacion' => 'prueba'));
$pago = json($b)['pago'] ?? array();
revisar("se pagan 2 ventas en efectivo (\$$montoPago, paga con \$" . ($montoPago + 1000) . ')', $c === 200 && (int)($pago['monto'] ?? 0) === $montoPago, "código $c: " . substr($b, 0, 200));
revisar('el vuelto es $1.000', (int)($pago['vuelto'] ?? -1) === 1000);
revisar('esas ventas quedan pagadas', (int)uno("SELECT COALESCE(sum(monto - COALESCE(pagado, 0)), 0) FROM ctacte_cliente WHERE id_venta IN ($v1, $v3)") === 0);
revisar('la deuda baja a la que queda (la venta de recién)', deuda($idCliente) === $precio, 'deuda ' . deuda($idCliente));
$cb = caja();
revisar('el efectivo del pago entra a la caja (sin el vuelto)', (int)$cb['efectivo_esperado'] === (int)$ca['efectivo_esperado'] + $montoPago,
	"antes {$ca['efectivo_esperado']}, después {$cb['efectivo_esperado']}");
list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $idCliente, 'id_fpago' => (int)$efectivo['id_fpago'], 'ids' => $aPagar, 'paga_con' => $montoPago));
revisar('pagar otra vez lo mismo se rechaza', $c === 409, "código $c");
revisar('y no entra otra vez a la caja', (int)caja()['efectivo_esperado'] === (int)$cb['efectivo_esperado']);
list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $idCliente, 'id_fpago' => (int)$credito['id_fpago'], 'ids' => array($porVenta[$v4]['id_ctacte'] ?? 0)));
revisar('un crédito no se paga con crédito', $c === 400, "código $c");
list($c, $b) = pedir(BASE . '/Caja/reimprimirPagoCredito', array('id_pago' => (int)($pago['id_pago'] ?? 0)));
revisar('el comprobante del pago se puede reimprimir', $c === 200, "código $c: " . substr($b, 0, 150));
$pc = sql('SELECT id_pago_credito, paga_con FROM pago_credito_cliente WHERE id_pago_credito = ' . (int)($pago['id_pago'] ?? 0));
revisar('el pago queda registrado', $pc && (int)$pc[0][1] === $montoPago + 1000);

echo "Anular una venta a crédito ya pagada:\n";
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $v1, 'motivo' => 'prueba'));
revisar('se rechaza (se usa Devolver)', $c === 409 && strpos($b, 'Devolver') !== false, "código $c: " . substr($b, 0, 200));
revisar('y la venta sigue vigente', strpos((string)uno("SELECT COALESCE(mensaje_pedido, '') FROM venta WHERE id_venta = $v1"), 'ANULADA') !== 0);

echo "Pagar una venta anulada:\n";
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
$v5 = (int)($r['id_venta'] ?? 0);
$idCc5 = (int)uno("SELECT id_ctacte_cliente FROM ctacte_cliente WHERE id_venta = $v5");
pedir(BASE . '/Caja/anular', array('id_venta' => $v5, 'motivo' => 'prueba'));
list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $idCliente, 'id_fpago' => (int)$efectivo['id_fpago'], 'ids' => array($idCc5), 'paga_con' => $precio));
revisar('una venta anulada no se puede pagar', $c >= 400, "código $c");

echo "Devolución de una venta a crédito impaga:\n";
$lineas = sql("SELECT id_detalle_venta FROM detalle_venta WHERE id_venta = $v4 AND cantidad > 0 ORDER BY 1");
$linea = $lineas ? (int)$lineas[0][0] : 0;
list($c, , $b) = devolver(array('id_venta' => $v4, 'lineas' => array(array('id_detalle_venta' => $linea, 'cantidad' => 1)), 'id_fpago' => (int)$efectivo['id_fpago'], 'motivo' => 'prueba'));
revisar('devolverla en efectivo se rechaza (el cliente aún la debe)', $c === 409, "código $c: " . substr($b, 0, 200));
$d0 = deuda($idCliente);
list($c, , $b) = devolver(array('id_venta' => $v4, 'lineas' => array(array('id_detalle_venta' => $linea, 'cantidad' => 1)), 'id_fpago' => (int)$credito['id_fpago'], 'motivo' => 'prueba'));
revisar('devolverla "a crédito" se registra', $c === 200, "código $c: " . substr($b, 0, 300));
revisar("y la deuda baja \$$precio", deuda($idCliente) === $d0 - $precio, "antes $d0, después " . deuda($idCliente));
list($c, , $b) = devolver(array('id_venta' => $v4, 'lineas' => array(array('id_detalle_venta' => $linea, 'cantidad' => 1)), 'id_fpago' => (int)$credito['id_fpago'], 'motivo' => 'prueba'));
revisar('no se puede devolver dos veces lo mismo', $c >= 400, "código $c");

echo "Venta a crédito anulada fuera de la web (POS de escritorio) con su deuda guardada:\n";
// El POS puede marcar la venta ANULADA sin borrar su línea de ctacte_cliente: la pestaña Créditos ya no la cuenta, el tope tampoco debe
$deudaAntes = deuda($idCliente);
sql("UPDATE cliente SET creditomaximo = " . ($deudaAntes + $precio) . " WHERE id_cliente = $idCliente");
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
$vPos = (int)($r['id_venta'] ?? 0);
sql("UPDATE venta SET mensaje_pedido = 'ANULADA EN EL POS' WHERE id_venta = $vPos");
revisar('la deuda de esa venta sigue guardada (como la deja el POS)', (int)uno("SELECT count(*) FROM ctacte_cliente WHERE id_venta = $vPos") === 1);
list(, $b) = pedir(BASE . '/Caja/creditosCliente?id_cliente=' . $idCliente);
revisar('la pestaña Créditos no la cuenta', (int)(json($b)['cliente']['deuda'] ?? -1) === $deudaAntes);
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
revisar('y el tope tampoco: el cliente puede volver a usar ese cupo', $c === 200, "código $c: " . substr($b, 0, 200));
if (!empty($r['id_venta'])) pedir(BASE . '/Caja/anular', array('id_venta' => (int)$r['id_venta'], 'motivo' => 'prueba'));
sql("UPDATE cliente SET creditomaximo = $cupo WHERE id_cliente = $idCliente");

echo "Plazo vencido:\n";
list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
$v6 = (int)($r['id_venta'] ?? 0);
sql("UPDATE venta SET fecha_transaccion = fecha_transaccion - interval '40 days' WHERE id_venta = $v6");
list($c, , $b) = vender(venta(1, array($cr($precio)), $idCliente));
revisar('con un crédito vencido (40 días, plazo 30) no se le da más crédito', $c === 409 && strpos($b, 'vencidos') !== false, "código $c: " . substr($b, 0, 200));
list($c, , $b) = vender(venta(1, array($ef($precio)), $idCliente));
revisar('pero sí puede comprar pagando en efectivo', $c === 200, "código $c");
sql("UPDATE venta SET fecha_transaccion = fecha_transaccion + interval '40 days' WHERE id_venta = $v6");

// ============ v1.67.0: anular pagos de crédito ============
$otra = null;   // forma de pago que no es efectivo ni crédito ni cortesía (transferencia, tarjeta)
foreach ($cat['formas_pago'] ?? array() as $f) if (empty($f['efectivo']) && empty($f['credito']) && empty($f['cortesia']) && !$otra) $otra = $f;
function pendientes($idCliente)
{
	list(, $b) = pedir(BASE . '/Caja/creditosCliente?id_cliente=' . $idCliente);
	return json($b);
}
function idCtacte($idVenta) { return (int)uno("SELECT id_ctacte_cliente FROM ctacte_cliente WHERE id_venta = $idVenta"); }
function pagar($idCliente, $idFpago, $ventas, $pagaCon = 0)
{
	$ids = array();
	foreach ($ventas as $v) $ids[] = idCtacte($v);
	list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $idCliente, 'id_fpago' => $idFpago, 'ids' => $ids, 'paga_con' => $pagaCon, 'observacion' => 'prueba'));
	return array($c, json($b)['pago'] ?? array(), $b);
}
function anularPago($id, $motivo = 'prueba')
{
	list($c, $b) = pedir(BASE . '/Caja/anularPagoCredito', array('id_pago' => $id, 'motivo' => $motivo));
	return array($c, json($b), $b);
}
function fpagoCaja($caja, $idFpago)
{
	foreach ($caja['por_forma_pago'] ?? array() as $f) if ((int)$f['id_fpago'] === (int)$idFpago) return (int)$f['monto'];
	return 0;
}

echo "Anular un pago de crédito en efectivo:\n";
$tieneAnulado = uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'pago_credito_cliente' AND column_name = 'anulado'") === '1';
revisar('la base tiene la columna del pago anulado (migración aplicada al entrar)', $tieneAnulado);
sql("UPDATE cliente SET creditomaximo = 0 WHERE id_cliente = $idCliente");
list($c, $r, $b) = vender(venta(2, array($cr($precio * 2)), $idCliente));
$va = (int)($r['id_venta'] ?? 0);
$deudaAntes = deuda($idCliente);
$ca = caja();
list($c, $pagoA, $b) = pagar($idCliente, (int)$efectivo['id_fpago'], array($va), $precio * 2 + 500);
$idPagoA = (int)($pagoA['id_pago'] ?? 0);
revisar('se paga la venta en efectivo', $c === 200 && $idPagoA > 0, "código $c: " . substr($b, 0, 200));
$cb = caja();
list($c, , $b) = anularPago($idPagoA, '');
revisar('sin motivo no se anula', $c === 400, "código $c");
$antesLista = pendientes($idCliente);
$filaPago = array_values(array_filter($antesLista['pagos'] ?? array(), function ($x) use ($idPagoA) { return $x['id'] === $idPagoA; }));
revisar('en Últimos pagos sale con el botón Anular (vigente y caja abierta)', $filaPago && !empty($filaPago[0]['anulable']) && empty($filaPago[0]['anulado']) && !empty($filaPago[0]['efectivo']));
list($c, $r, $b) = anularPago($idPagoA, 'se cobró al cliente equivocado');
revisar('se anula', $c === 200 && !empty($r['ok']), "código $c: " . substr($b, 0, 300));
revisar('la venta vuelve a deber exactamente lo que se pagó', deuda($idCliente) === $deudaAntes, 'deuda ' . deuda($idCliente) . ", esperada $deudaAntes");
$cc = caja();
revisar('el efectivo sale de la caja (vuelve a lo de antes del pago)', (int)$cc['efectivo_esperado'] === (int)$ca['efectivo_esperado'],
	"antes del pago {$ca['efectivo_esperado']}, con el pago {$cb['efectivo_esperado']}, anulado {$cc['efectivo_esperado']}");
revisar('los ingresos de la caja y los pagos de crédito vuelven a lo de antes', (int)$cc['ingresos'] === (int)$ca['ingresos'] && (int)$cc['pagos_credito'] === (int)$ca['pagos_credito'],
	"ingresos {$ca['ingresos']} -> {$cc['ingresos']}, pagos {$ca['pagos_credito']} -> {$cc['pagos_credito']}");
$lista = pendientes($idCliente);
$filaPago = array_values(array_filter($lista['pagos'] ?? array(), function ($x) use ($idPagoA) { return $x['id'] === $idPagoA; }));
revisar('en Últimos pagos queda ANULADO con su motivo y sin el botón', $filaPago && !empty($filaPago[0]['anulado']) && empty($filaPago[0]['anulable'])
	&& $filaPago[0]['motivo_anulacion'] === 'se cobró al cliente equivocado');
revisar('la venta vuelve a salir como pendiente', in_array($va, array_column($lista['pendientes'] ?? array(), 'id_venta'), true));
list($c, , $b) = anularPago($idPagoA);
revisar('anular dos veces el mismo pago se rechaza', $c === 409, "código $c");
revisar('y no cambia nada', deuda($idCliente) === $deudaAntes && (int)caja()['efectivo_esperado'] === (int)$cc['efectivo_esperado']);
list($c, $b) = pedir(BASE . '/Caja/reimprimirPagoCredito', array('id_pago' => $idPagoA));
revisar('el comprobante anulado se puede reimprimir', $c === 200, "código $c");
list($c, $r, $b) = vender(venta(1, array($ef($precio)), $idCliente));   // movimiento cualquiera entre medio
list($c, $pagoB, $b) = pagar($idCliente, (int)$efectivo['id_fpago'], array($va), $precio * 2);
revisar('la venta se puede volver a pagar', $c === 200 && (int)($pagoB['monto'] ?? 0) === $precio * 2, "código $c: " . substr($b, 0, 200));
revisar('y queda pagada', (int)uno("SELECT monto - COALESCE(pagado, 0) FROM ctacte_cliente WHERE id_venta = $va") === 0);
list($c, $r) = anularPago((int)$pagoB['id_pago']);
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $va, 'motivo' => 'prueba'));
revisar('con su pago anulado, la venta se puede anular', $c === 200, "código $c: " . substr($b, 0, 200));

echo "Anular un pago con otra forma de pago (" . ($otra['nombre'] ?? 'no hay') . "):\n";
if ($otra) {
	list($c, $r, $b) = vender(venta(1, array($cr($precio)), $idCliente));
	$vb = (int)($r['id_venta'] ?? 0);
	$ca = caja();
	list($c, $pagoC, $b) = pagar($idCliente, (int)$otra['id_fpago'], array($vb));
	$cb = caja();
	revisar('el pago suma en su forma de pago del cierre', fpagoCaja($cb, $otra['id_fpago']) === fpagoCaja($ca, $otra['id_fpago']) + $precio);
	list($c, $r, $b) = anularPago((int)($pagoC['id_pago'] ?? 0));
	$cc = caja();
	revisar('anulado, deja de sumar en esa forma de pago y en los pagos de crédito', $c === 200 && fpagoCaja($cc, $otra['id_fpago']) === fpagoCaja($ca, $otra['id_fpago'])
		&& (int)$cc['pagos_credito'] === (int)$ca['pagos_credito'] && (int)$cc['pagos_credito_otros'] === (int)$ca['pagos_credito_otros'], "código $c");
	revisar('y no toca el efectivo', (int)$cc['efectivo_esperado'] === (int)$ca['efectivo_esperado']);
	// pago de una caja cerrada: no se anula
	$cerrada = (int)uno('SELECT id_caja FROM caja WHERE cerrada IS TRUE ORDER BY id_caja DESC LIMIT 1');
	if ($cerrada > 0) {
		list($c, $pagoD) = pagar($idCliente, (int)$otra['id_fpago'], array($vb));
		$idD = (int)($pagoD['id_pago'] ?? 0);
		sql("UPDATE pago_credito_cliente SET id_caja = $cerrada WHERE id_pago_credito = $idD");
		list($c, , $b) = anularPago($idD);
		revisar('un pago de una caja ya cerrada no se anula', $c === 409 && strpos($b, 'cerrada') !== false, "código $c: " . substr($b, 0, 200));
		revisar('y su venta sigue pagada', (int)uno("SELECT monto - COALESCE(pagado, 0) FROM ctacte_cliente WHERE id_venta = $vb") === 0);
		sql("UPDATE pago_credito_cliente SET id_caja = {$c0['id_caja']} WHERE id_pago_credito = $idD");
		anularPago($idD);
	}
	pedir(BASE . '/Caja/anular', array('id_venta' => $vb, 'motivo' => 'prueba'));
}

// ============ Un mes de créditos: al pagar todo no puede quedar ni un peso de diferencia ============
echo "Un mes de créditos de un cliente (ventas, anulaciones, devoluciones, pagos y pagos anulados):\n";
$rut2 = 76000000 + random_int(1, 999999);
$cli2 = (int)uno("INSERT INTO cliente (nombre_cliente, rut, dv, direccion, telefono, mail, creditomaximo, plazo_credito)
	VALUES ('CLIENTE PRUEBA MES', $rut2, '0', 'SIN DIRECCION', '', '', 0, 0) RETURNING id_cliente");
$saldo = array();        // id_venta => lo que debe según la prueba
$pagadoVigente = 0;      // suma de pagos vigentes (no anulados)
$efectivoVigente = 0;    // de esos, los en efectivo
$errores = array();
$caja0 = caja();
$chequear = function ($paso) use (&$saldo, &$errores, $cli2) {
	$esperado = array_sum($saldo);
	$p = pendientes($cli2);
	$pant = (int)($p['cliente']['deuda'] ?? -1);
	$suma = 0;
	foreach ($p['pendientes'] ?? array() as $x) {
		$suma += $x['saldo'];
		if (!isset($saldo[$x['id_venta']]) || $saldo[$x['id_venta']] !== (int)$x['saldo']) $errores[] = "$paso: venta {$x['id_venta']} pantalla {$x['saldo']}, esperado " . ($saldo[$x['id_venta']] ?? 'nada');
	}
	foreach ($saldo as $v => $m) if ($m > 0 && !in_array($v, array_column($p['pendientes'] ?? array(), 'id_venta'), true)) $errores[] = "$paso: falta la venta $v ($m)";
	list(, $b) = pedir(BASE . '/Caja/clientesConDeuda');
	$enLista = 0;
	foreach (json($b)['clientes'] ?? array() as $x) if ((int)$x['id_cliente'] === $cli2) $enLista = (int)$x['deuda'];
	$base = deuda($cli2);
	if ($pant !== $esperado || $suma !== $esperado || $enLista !== $esperado || $base !== $esperado) {
		$errores[] = "$paso: esperado $esperado, pantalla $pant, suma de líneas $suma, lista $enLista, base $base";
	}
};
// 15 ventas a crédito de 1 a 3 unidades; 3 de ellas mixtas (una unidad en efectivo)
$ventasMes = array();
for ($i = 0; $i < 15; $i++) {
	$cant = 1 + $i % 3;
	$mixta = $i % 5 === 4 && $cant > 1;
	$pagos = $mixta ? array($ef($precio), $cr($precio * ($cant - 1))) : array($cr($precio * $cant));
	list($c, $r, $b) = vender(venta($cant, $pagos, $cli2));
	if ($c !== 200) { $errores[] = "venta $i: código $c " . substr($b, 0, 120); continue; }
	$v = (int)$r['id_venta'];
	$ventasMes[] = $v;
	$saldo[$v] = $precio * ($mixta ? $cant - 1 : $cant);
}
$chequear('después de 15 ventas');
// anular 3 ventas sin pagos
foreach (array($ventasMes[1], $ventasMes[6], $ventasMes[11]) as $v) {
	list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $v, 'motivo' => 'prueba mes'));
	if ($c !== 200) $errores[] = "anular $v: código $c"; else unset($saldo[$v]);
}
$chequear('después de anular 3 ventas');
// devolver "a crédito" 1 unidad de 2 ventas de 3 unidades (baja la deuda de esa venta)
foreach (array($ventasMes[2], $ventasMes[8]) as $v) {
	$lin = (int)uno("SELECT id_detalle_venta FROM detalle_venta WHERE id_venta = $v AND cantidad > 0 ORDER BY 1 LIMIT 1");
	list($c, , $b) = devolver(array('id_venta' => $v, 'lineas' => array(array('id_detalle_venta' => $lin, 'cantidad' => 1)), 'id_fpago' => (int)$credito['id_fpago'], 'motivo' => 'prueba mes'));
	if ($c !== 200) $errores[] = "devolver $v: código $c " . substr($b, 0, 150); else $saldo[$v] -= $precio;
}
$chequear('después de 2 devoluciones a crédito');
// pago pequeño en efectivo de una venta; pago de 3 ventas en efectivo; anular ese pago de 3
list($c, $pg1) = pagar($cli2, (int)$efectivo['id_fpago'], array($ventasMes[0]), $saldo[$ventasMes[0]]);
if ($c === 200) { $pagadoVigente += $pg1['monto']; $efectivoVigente += $pg1['monto']; $saldo[$ventasMes[0]] = 0; } else $errores[] = "pago 1: $c";
$chequear('después de un pago pequeño');
$tres = array($ventasMes[2], $ventasMes[3], $ventasMes[4]);
list($c, $pg2) = pagar($cli2, (int)$efectivo['id_fpago'], $tres, 999999);
$antesAnular = array();
foreach ($tres as $v) $antesAnular[$v] = $saldo[$v];
if ($c === 200) { foreach ($tres as $v) $saldo[$v] = 0; } else $errores[] = "pago 2: $c";
$chequear('después de pagar 3 ventas');
if ((int)($pg2['vuelto'] ?? -1) !== 999999 - array_sum($antesAnular)) $errores[] = 'pago 2: vuelto ' . ($pg2['vuelto'] ?? '?');
list($c) = anularPago((int)($pg2['id_pago'] ?? 0));
if ($c === 200) { foreach ($antesAnular as $v => $m) $saldo[$v] = $m; } else $errores[] = "anular pago 2: $c";
$chequear('después de anular el pago de 3 ventas');
// pago con otra forma de pago de 2 ventas, y se anula
if ($otra) {
	list($c, $pg3) = pagar($cli2, (int)$otra['id_fpago'], array($ventasMes[5], $ventasMes[7]));
	$guardar = array($ventasMes[5] => $saldo[$ventasMes[5]], $ventasMes[7] => $saldo[$ventasMes[7]]);
	if ($c === 200) { $saldo[$ventasMes[5]] = 0; $saldo[$ventasMes[7]] = 0; } else $errores[] = "pago 3: $c";
	$chequear('después de pagar con ' . $otra['nombre']);
	list($c) = anularPago((int)($pg3['id_pago'] ?? 0));
	if ($c === 200) { foreach ($guardar as $v => $m) $saldo[$v] = $m; } else $errores[] = "anular pago 3: $c";
	$chequear('después de anular el pago con ' . $otra['nombre']);
}
// devolución después de anular el pago: la venta vuelve a poder devolverse
$lin = (int)uno("SELECT id_detalle_venta FROM detalle_venta WHERE id_venta = {$ventasMes[4]} AND cantidad > 0 ORDER BY 1 LIMIT 1");
list($c, , $b) = devolver(array('id_venta' => $ventasMes[4], 'lineas' => array(array('id_detalle_venta' => $lin, 'cantidad' => 1)), 'id_fpago' => (int)$credito['id_fpago'], 'motivo' => 'prueba mes'));
if ($c === 200) $saldo[$ventasMes[4]] -= $precio; else $errores[] = "devolver tras anular el pago: código $c " . substr($b, 0, 150);
$chequear('después de devolver una venta cuyo pago se anuló');
// una venta más a fin de mes, y se paga TODO lo pendiente en efectivo
list($c, $r) = vender(venta(2, array($cr($precio * 2)), $cli2));
if ($c === 200) $saldo[(int)$r['id_venta']] = $precio * 2;
$chequear('antes de pagar todo');
$p = pendientes($cli2);
$ids = array_column($p['pendientes'] ?? array(), 'id_ctacte');
$total = array_sum($saldo);
list($c, $b) = pedir(BASE . '/Caja/pagarCredito', array('id_cliente' => $cli2, 'id_fpago' => (int)$efectivo['id_fpago'], 'ids' => $ids, 'paga_con' => $total));
$pgT = json($b)['pago'] ?? array();
revisar("se paga todo lo pendiente de una vez (\$$total)", $c === 200 && (int)($pgT['monto'] ?? 0) === $total, "código $c, pagó " . ($pgT['monto'] ?? '?') . ': ' . substr($b, 0, 150));
if ($c === 200) { $pagadoVigente += $total; $efectivoVigente += $total; foreach ($saldo as $v => $m) $saldo[$v] = 0; }
$chequear('después de pagar todo');
revisar('en cada paso del mes la deuda cuadró (pantalla, líneas, lista de clientes y base)', !$errores, implode("\n            ", array_slice($errores, 0, 8)));
revisar('al final no debe nada ni tiene ventas pendientes', deuda($cli2) === 0 && !(pendientes($cli2)['pendientes'] ?? array()));
revisar('el comprobante del pago dice deuda pendiente $0', (int)($pgT['deuda_restante'] ?? -1) === 0);
$vig = (int)uno("SELECT COALESCE(sum(monto), 0) FROM pago_credito_cliente WHERE id_cliente = $cli2 AND anulado IS NOT TRUE");
$debido = (int)uno("SELECT COALESCE(sum(cc.monto), 0) FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
	WHERE cc.id_cliente = $cli2 AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'");
$devuelto = (int)uno("SELECT COALESCE(sum(cc.pagado), 0) FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
	WHERE cc.id_cliente = $cli2 AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'") - $vig;
revisar('lo pagado (sin los pagos anulados) + lo devuelto = todo lo vendido a crédito', $vig === $pagadoVigente && $vig + $devuelto === $debido,
	"pagos vigentes $vig (prueba $pagadoVigente), devuelto $devuelto, vendido a crédito $debido");
$cajaF = caja();
revisar('la caja suma solo los pagos vigentes', (int)$cajaF['pagos_credito'] - (int)$caja0['pagos_credito'] === $pagadoVigente,
	'pagos de crédito en la caja +' . ((int)$cajaF['pagos_credito'] - (int)$caja0['pagos_credito']) . ", esperado +$pagadoVigente");
$efVentas = (int)$cajaF['efectivo_ventas'] - (int)$caja0['efectivo_ventas'];
revisar('y el efectivo de la caja sube justo lo cobrado en efectivo (ventas mixtas + pagos vigentes)',
	(int)$cajaF['efectivo_esperado'] - (int)$caja0['efectivo_esperado'] === $efVentas + $efectivoVigente,
	'efectivo +' . ((int)$cajaF['efectivo_esperado'] - (int)$caja0['efectivo_esperado']) . ", esperado +" . ($efVentas + $efectivoVigente));

terminar('créditos');
