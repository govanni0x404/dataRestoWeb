<?php
/**
 * v1.55.0: envío directo a la máquina (Mercado Pago y TUU sin el programa ApiPagoElectronico).
 *
 * Usa el simulador (tests/simulador_pago_directo.php): no cobra nada real. Pasos:
 *   1. php -S 127.0.0.1:8099 tests/simulador_pago_directo.php
 *   2. la web de la COPIA con RESTO_PAGO_DIRECTO_PRUEBA=http://127.0.0.1:8099
 *   3. PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" PRUEBA_SIMULADOR=http://127.0.0.1:8099 \
 *        php tests/pago_directo_test.php http://localhost:8002/index.php COPIA
 *
 * Revisa: guardar la máquina con la casilla, probar conexión, que la API key no llegue a la Caja, cobrar aprobado /
 * rechazado / cancelado, no cobrar dos veces, máquina ocupada, datos mal configurados, TUU sin respuesta clara, el
 * registro (sin la API key) y registrar la venta del cobro aprobado. ¡Graba ventas! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba graba cobros y ventas. Córrela solo contra una COPIA de la base (ver el comentario del archivo).\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
$sim = rtrim(getenv('PRUEBA_SIMULADOR') ?: '', '/');
if ($psql === '' || $sim === '') { echo "Faltan PRUEBA_PSQL y PRUEBA_SIMULADOR (ver el comentario del archivo)\n"; exit(1); }

function sql($q)
{
	return trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1'));
}
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 120,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
function simulador($datos)
{
	$ch = curl_init($GLOBALS['sim'] . '/_control');
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $datos === null ? 'DELETE' : 'POST',
		CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 10));
	curl_exec($ch);
	curl_close($ch);
}
function simEstado()
{
	return json((string)file_get_contents($GLOBALS['sim'] . '/_estado'));
}
function estado($tx)
{
	list($c, $b) = pedir(BASE . '/Caja/pagoDirectoEstado?tx_id=' . urlencode($tx));
	return array($c, json($b), $b);
}
/** Pregunta el estado como la Caja, hasta un resultado final (máximo 6 veces). */
function esperarFinal($tx)
{
	for ($i = 0; $i < 6; $i++) {
		list($c, $j) = estado($tx);
		if ($c !== 200 || in_array($j['estado'] ?? '', array('APROBADO', 'RECHAZADO'), true)) return array($c, $j);
	}
	return array($c, $j);
}

simulador(null);
entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Base de datos (migración 20261130120000):\n";
$cols = sql("SELECT count(*) FROM information_schema.columns WHERE table_schema = 'public' AND ((table_name = 'pago_electronico_web' AND column_name = 'envio_directo')
	OR (table_name = 'pago_electronico_web_tx' AND column_name IN ('directo', 'id_externo')) OR (table_name = 'pago_electronico_web_log' AND column_name = 'detalle'))");
revisar('están las columnas y la tabla del registro', $cols === '4', $cols);
sql("UPDATE fpago SET pago_electronico_web = TRUE WHERE nombre_fpago IN ('TARJETA DEBITO', 'TARJETA CREDITO')");
$debito = (int)sql("SELECT id_fpago FROM fpago WHERE nombre_fpago = 'TARJETA DEBITO'");
$credito = (int)sql("SELECT id_fpago FROM fpago WHERE nombre_fpago = 'TARJETA CREDITO'");
revisar('hay tarjeta de débito y de crédito', $debito > 0 && $credito > 0);

echo "Mantención > Pago electrónico:\n";
$base = array('modelo' => 'MERCADOPAGO_N950', 'id_sucursal_pos' => '', 'nombre_caja_pos' => '', 'terminal_id' => 'NEWLAND_N950__TEST', 'timeout_seg' => 30, 'vigente' => 1);
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', $base + array('id' => 0, 'envio_directo' => 1, 'api_key' => ''));
revisar('directo sin API key no se guarda', $c === 400 && strpos($b, 'API key') !== false, "código $c: " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', $base + array('id' => 0, 'envio_directo' => 0, 'api_key' => 'TOKEN-OK'));
revisar('sin la casilla, sin sucursal ni caja no se guarda (como antes)', $c === 400, "código $c");
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', $base + array('id' => 0, 'envio_directo' => 1, 'api_key' => 'TOKEN-OK'));
$idMp = (int)(json($b)['id'] ?? 0);
revisar('Mercado Pago directo se guarda sin sucursal ni caja', $c === 200 && $idMp > 0, "código $c: " . substr($b, 0, 200));
$fila = null;
foreach (json($b)['maquinas'] ?? array() as $m) if ((int)$m['id'] === $idMp) $fila = $m;
revisar('y vuelve a aparecer marcada como directa', $fila && !empty($fila['directo']) && !isset($fila['api_key']));
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', array('id' => $idMp, 'modelo' => 'MERCADOPAGO_N950', 'terminal_id' => 'NEWLAND_N950__TEST',
	'timeout_seg' => 30, 'vigente' => 1, 'envio_directo' => 1, 'api_key' => ''));
revisar('al editar sin escribir la API key se mantiene la guardada', $c === 200 && sql("SELECT api_key FROM pago_electronico_web WHERE id_pago_electronico_web = $idMp") === 'TOKEN-OK', "código $c");
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', array('id' => 0, 'modelo' => 'TUU_PRO2', 'terminal_id' => 'TUU-SERIE-1',
	'timeout_seg' => 30, 'vigente' => 1, 'envio_directo' => 1, 'api_key' => 'KEY-OK'));
$idTuu = (int)(json($b)['id'] ?? 0);
revisar('TUU directo se guarda', $c === 200 && $idTuu > 0, "código $c: " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', array('id' => 0, 'modelo' => 'GETNET_A920PRO', 'id_sucursal_pos' => '1', 'nombre_caja_pos' => 'CAJA1',
	'terminal_id' => 'T1', 'timeout_seg' => 30, 'vigente' => 1, 'envio_directo' => 1));
$idGetnet = (int)(json($b)['id'] ?? 0);
revisar('Getnet no queda directa aunque llegue la casilla', $c === 200 && sql("SELECT COALESCE(envio_directo::text, 'null') FROM pago_electronico_web WHERE id_pago_electronico_web = $idGetnet") === 'null', "código $c");

list($c, $b) = pedir(BASE . '/PagoElectronico/probarDirecto', array('id' => $idMp, 'tipo' => 'MERCADOPAGO', 'terminal_id' => 'NEWLAND_N950__TEST'));
revisar('probar conexión Mercado Pago con la API key guardada: correcta', $c === 200 && json($b)['ok'] === true, "código $c: " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/PagoElectronico/probarDirecto', array('id' => 0, 'tipo' => 'MERCADOPAGO', 'terminal_id' => 'OTRO', 'api_key' => 'TOKEN-OK'));
revisar('un terminal que no es de la cuenta se avisa y nombra los de la cuenta', $c === 200 && json($b)['ok'] === false && strpos($b, 'NEWLAND_N950__TEST') !== false, substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/PagoElectronico/probarDirecto', array('id' => 0, 'tipo' => 'MERCADOPAGO', 'terminal_id' => 'NEWLAND_N950__TEST', 'api_key' => 'MALO'));
revisar('un access token malo se avisa', $c === 200 && json($b)['ok'] === false && strpos($b, 'token') !== false, substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/PagoElectronico/probarDirecto', array('id' => $idTuu, 'tipo' => 'HAULMER', 'terminal_id' => 'TUU-SERIE-1'));
revisar('probar conexión TUU: correcta', $c === 200 && json($b)['ok'] === true, "código $c: " . substr($b, 0, 200));

echo "Caja:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
$caja = json($b)['caja'] ?? null;
if (!$caja) {
	$ap = json($b);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '10.000', 'id_control_caja' => $control));
	list(, $b) = pedir(BASE . '/Caja/estado');
	$caja = json($b)['caja'] ?? null;
}
$idControl = (int)sql('SELECT COALESCE(id_control_caja, 0) FROM caja WHERE id_caja = ' . (int)($caja['id_caja'] ?? 0));
if ($idControl <= 0 && !empty($caja['id_caja'])) {
	// La caja abierta de la copia no tiene Control de cajas: se le asigna uno (el pago electrónico va por Control de cajas)
	$idControl = (int)sql('SELECT id_control_caja FROM control_caja ORDER BY id_control_caja LIMIT 1');
	if ($idControl <= 0) {
		sql("INSERT INTO control_caja (caja_n, nombre_caja, vigente) VALUES (99, 'CAJA PRUEBA DIRECTO', TRUE)");
		$idControl = (int)sql('SELECT max(id_control_caja) FROM control_caja');
	}
	if ($idControl > 0) sql('UPDATE caja SET id_control_caja = ' . $idControl . ' WHERE id_caja = ' . (int)$caja['id_caja']);
}
revisar('hay una caja abierta con control de caja', $idControl > 0, json_encode($caja));
if ($idControl <= 0) terminar('envío directo');
sql("UPDATE pago_electronico_web_tx SET estado = 'cancelado' WHERE id_control_caja = $idControl AND estado IN ('enviando', 'pendiente', 'aprobado')");
sql("UPDATE control_caja SET id_pago_electronico_web = $idMp WHERE id_control_caja = $idControl");

list($c, $b) = pedir(BASE . '/Caja/pagoElectronico');
$maq = json($b)['maquina'] ?? array();
revisar('la Caja ve la máquina como directa', !empty($maq['directo']), substr($b, 0, 300));
revisar('y la API key NO llega al navegador', !isset($maq['api_key']) && strpos($b, 'TOKEN-OK') === false);

list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$prod = null;
foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] >= 100 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento'])
	&& empty($p['menu']) && empty($p['sushi'])) { $prod = $p; break; }
$doc = null;
foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
revisar('hay un producto y un comprobante interno', $prod && $doc);
if (!$prod || !$doc) terminar('envío directo');

function venta($fpago, $monto = null)
{
	global $prod, $doc;
	$total = $monto ?? (int)$prod['precio'];
	return array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1, 'id_cliente' => 0,
		'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA PAGO DIRECTO', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => $fpago, 'monto' => $total)), 'token' => bin2hex(random_bytes(16)));
}
function iniciar($venta, $idMaquina)
{
	$monto = (int)$venta['pagos'][0]['monto'];
	list($c, $j, $b) = postJson(BASE . '/Caja/pagoElectronicoIniciar', array('monto' => $monto, 'descripcion' => 'Prueba directo', 'venta' => $venta, 'id_maquina' => $idMaquina));
	if ($c !== 200) echo "   (no se pudo iniciar: $c $b)\n";
	return (string)($j['tx_id'] ?? '');
}

echo "Mercado Pago, pago aprobado:\n";
simulador(array('resultado' => 'aprobar'));
$v = venta($debito);
$tx = iniciar($v, $idMp);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx, 'credito' => false));
revisar('el cobro sale y responde enseguida PENDIENTE', $c === 200 && ($j['estado'] ?? '') === 'PENDIENTE', "código $c: " . substr($b, 0, 300));
$orden = sql("SELECT id_externo FROM pago_electronico_web_tx WHERE tx_id = '$tx'");
revisar('queda guardado el id de la orden de Mercado Pago', strpos($orden, 'ORD') === 0, $orden);
$s = simEstado();
$pet = end($s['peticiones']);
$o = $s['ordenes'][$orden] ?? null;
revisar('Mercado Pago recibió el monto, el terminal y la clave de idempotencia mp_<cobro>',
	$o && $o['transactions']['payments'][0]['amount'] === (string)(int)$prod['precio'] && $o['_idem'] === 'mp_' . $tx && $o['external_reference'] === $tx, json_encode($o));
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx, 'credito' => false));
revisar('enviar dos veces el mismo cobro se rechaza (no cobra dos veces)', $c === 409, "código $c");
list($c, $j) = esperarFinal($tx);
revisar('al consultar, la máquina lo informa APROBADO con su referencia', $c === 200 && $j['estado'] === 'APROBADO' && $j['result']['authorization_code'] === 'REF-MP-123', json_encode($j));
revisar('el cobro queda aprobado en la base aunque la pantalla se cierre', sql("SELECT estado || '|' || codigo_autorizacion FROM pago_electronico_web_tx WHERE tx_id = '$tx'") === 'aprobado|REF-MP-123');
$vv = $v;
$vv['pago_electronico_tx'] = $tx;
list($c, $j, $b) = postJson(BASE . '/Caja/vender', $vv);
revisar('la venta se registra con el cobro aprobado', $c === 200 && (int)($j['id_venta'] ?? 0) > 0, "código $c: " . substr($b, 0, 300));
revisar('y el cobro queda "registrada" con su venta', sql("SELECT estado FROM pago_electronico_web_tx WHERE tx_id = '$tx'") === 'registrada');

echo "Mercado Pago, pago rechazado:\n";
simulador(array('resultado' => 'rechazar'));
$tx = iniciar(venta($debito), $idMp);
postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx));
list($c, $j) = esperarFinal($tx);
revisar('la máquina lo informa RECHAZADO con el motivo', $c === 200 && $j['estado'] === 'RECHAZADO' && strpos($j['result']['message'], 'rejected_by_issuer') !== false, json_encode($j));
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $tx, 'estado' => 'rechazado', 'mensaje' => $j['result']['message']));

echo "Mercado Pago, máquina ocupada y cancelar:\n";
simulador(array('resultado' => 'nada'));
$txA = iniciar(venta($debito), $idMp);
list($c, $j) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $txA));
revisar('el primer cobro sale', $c === 200);
list($c, $j) = estado($txA);
revisar('mientras el cliente no paga, sigue PENDIENTE', $c === 200 && $j['estado'] === 'PENDIENTE', json_encode($j));
$txB = iniciar(venta($debito), $idMp);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $txB));
revisar('otro cobro a la misma máquina se rechaza: tiene uno sin terminar', $c === 409 && strpos($b, 'otro cobro sin terminar') !== false, "código $c: " . substr($b, 0, 200));
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $txB, 'estado' => 'error', 'mensaje' => 'ocupada'));
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCancelar', array('tx_id' => $txA));
revisar('cancelar pide a Mercado Pago cancelar la orden', $c === 200 && $j['estado'] === 'CANCELANDO', "código $c: " . substr($b, 0, 200));
list($c, $j) = estado($txA);
revisar('y al consultar queda RECHAZADO (se canceló, no se cobró)', $c === 200 && $j['estado'] === 'RECHAZADO' && strpos($j['result']['message'], 'canceló') !== false, json_encode($j));
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $txA, 'estado' => 'rechazado', 'mensaje' => 'cancelado'));
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCancelar', array('tx_id' => $txA));
revisar('una orden ya cerrada no se puede volver a cancelar (se avisa)', $c === 409, "código $c");

echo "Mercado Pago, terminal mal configurado:\n";
sql("UPDATE pago_electronico_web SET terminal_id = 'MALO' WHERE id_pago_electronico_web = $idMp");
$tx = iniciar(venta($debito), $idMp);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx));
revisar('se avisa que no encuentra el terminal y que no se envió nada', $c === 400 && strpos($j['error'] ?? '', 'terminal') !== false && strpos($j['error'] ?? '', 'No se envió nada') !== false, "código $c: " . substr($b, 0, 200));
list($c) = estado($tx);
revisar('consultar ese cobro dice que no se envió (404: no se cobró)', $c === 404, "código $c");
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $tx, 'estado' => 'error', 'mensaje' => 'terminal'));
sql("UPDATE pago_electronico_web SET terminal_id = 'NEWLAND_N950__TEST' WHERE id_pago_electronico_web = $idMp");

echo "TUU:\n";
sql("UPDATE control_caja SET id_pago_electronico_web = $idTuu WHERE id_control_caja = $idControl");
simulador(array('resultado' => 'aprobar'));
$v = venta($credito);
$tx = iniciar($v, $idTuu);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx, 'credito' => true));
revisar('el cobro TUU sale', $c === 200 && $j['estado'] === 'PENDIENTE', "código $c: " . substr($b, 0, 200));
$clave = 'tuu_' . substr(sha1($tx), 0, 32);
$s = simEstado();
revisar('TUU recibe la clave tuu_+sha1, el monto y crédito (paymentMethod 1)', isset($s['tuu'][$clave]) && $s['tuu'][$clave]['paymentMethod'] === 1
	&& (int)$s['tuu'][$clave]['amount'] === (int)$prod['precio'], json_encode($s['tuu'] ?? null));
list($c, $j) = esperarFinal($tx);
revisar('TUU lo informa APROBADO con la secuencia', $c === 200 && $j['estado'] === 'APROBADO' && $j['result']['authorization_code'] === '000123', json_encode($j));
$vv = $v;
$vv['pago_electronico_tx'] = $tx;
list($c, $j, $b) = postJson(BASE . '/Caja/vender', $vv);
revisar('la venta TUU se registra', $c === 200 && (int)($j['id_venta'] ?? 0) > 0, "código $c: " . substr($b, 0, 300));

echo "TUU sin respuesta clara al crear:\n";
simulador(array('resultado' => 'nada', 'tuu_crear_500' => true));
$tx = iniciar(venta($debito), $idTuu);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx));
revisar('TUU respondió 500 pero sí la registró: se sigue esperando (PENDIENTE), sin crear otra', $c === 200 && $j['estado'] === 'PENDIENTE', "código $c: " . substr($b, 0, 200));
$creados = count(array_filter(simEstado()['peticiones'], function ($p) use ($tx) {
	return $p['ruta'] === '/RemotePayment/v2/Create' && ($p['cuerpo']['idempotencyKey'] ?? '') === 'tuu_' . substr(sha1($tx), 0, 32);
}));
revisar('se envió una sola vez a TUU', $creados === 1, "envíos: $creados");
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCancelar', array('tx_id' => $tx));
revisar('cancelar en TUU avisa que se cancela en la máquina', $c === 409 && strpos($b, 'Modo Integraci') !== false, "código $c: " . substr($b, 0, 200));
simulador(array('resultado' => 'cancelar'));
list($c, $j) = esperarFinal($tx);
revisar('cancelado en la máquina: la Caja lo ve RECHAZADO', $c === 200 && $j['estado'] === 'RECHAZADO', json_encode($j));
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $tx, 'estado' => 'rechazado', 'mensaje' => 'cancelado'));

echo "TUU, datos mal configurados:\n";
sql("UPDATE pago_electronico_web SET api_key = 'MALA' WHERE id_pago_electronico_web = $idTuu");
$tx = iniciar(venta($debito), $idTuu);
list($c, $j, $b) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx));
revisar('una API key mala se avisa (403) y no se envía nada', $c === 403 && strpos($b, 'API key') !== false, "código $c: " . substr($b, 0, 200));
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $tx, 'estado' => 'error', 'mensaje' => 'key'));
sql("UPDATE pago_electronico_web SET api_key = 'KEY-OK' WHERE id_pago_electronico_web = $idTuu");

echo "Registro (log):\n";
list($c, $b) = pedir(BASE . '/PagoElectronico/registro?id=' . $idMp);
$reg = json($b)['registro'] ?? array();
$eventos = array_unique(array_column($reg, 'evento'));
revisar('Mantención muestra el registro de la máquina', $c === 200 && in_array('crear_orden', $eventos, true) && in_array('consultar_estado', $eventos, true)
	&& in_array('cancelar_orden', $eventos, true) && in_array('probar_conexion', $eventos, true), implode(',', $eventos));
$filas = (int)sql("SELECT count(*) FROM pago_electronico_web_log");
$conClave = (int)sql("SELECT count(*) FROM pago_electronico_web_log WHERE detalle::text LIKE '%TOKEN-OK%' OR detalle::text LIKE '%KEY-OK%' OR mensaje LIKE '%TOKEN-OK%'");
revisar("ninguna fila del registro tiene la API key ($filas filas)", $filas > 0 && $conClave === 0, "con clave: $conClave");
$repetidas = (int)sql("SELECT count(*) FROM (SELECT tx_id, detalle->>'marca' m, count(*) FROM pago_electronico_web_log WHERE evento = 'consultar_estado'
	GROUP BY 1, 2 HAVING count(*) > 1) x");
revisar('las consultas repetidas con el mismo estado se anotan una sola vez', $repetidas === 0, "repetidas: $repetidas");

echo "Sin la casilla, todo sigue como antes:\n";
sql("UPDATE pago_electronico_web SET envio_directo = NULL WHERE id_pago_electronico_web = $idTuu");
list($c, $b) = pedir(BASE . '/Caja/pagoElectronico');
$maq = json($b)['maquina'] ?? array();
revisar('la Caja recibe la máquina para el programa (con API key, sin directo)', empty($maq['directo']) && ($maq['api_key'] ?? '') === 'KEY-OK', substr($b, 0, 200));
$tx = iniciar(venta($debito), $idTuu);
list($c) = postJson(BASE . '/Caja/pagoDirectoCobrar', array('tx_id' => $tx));
revisar('y el servidor no la envía directo', $c === 409, "código $c");
postJson(BASE . '/Caja/pagoElectronicoActualizar', array('tx_id' => $tx, 'estado' => 'cancelado', 'mensaje' => 'prueba'));

sql("UPDATE control_caja SET id_pago_electronico_web = NULL WHERE id_control_caja = $idControl");
salir();
list($c) = pedir(BASE . '/Caja/pagoDirectoEstado?tx_id=' . urlencode($tx));
revisar('sin sesión, consultar el estado pide volver a ingresar (401)', $c === 401, "código $c");

terminar('envío directo a la máquina');
