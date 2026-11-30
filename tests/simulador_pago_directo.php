<?php
/**
 * Simulador de Mercado Pago Point y TUU para probar el envío directo (v1.55.0) sin cobrar nada real.
 *
 *   php -S 127.0.0.1:8099 tests/simulador_pago_directo.php
 *   y la web con RESTO_PAGO_DIRECTO_PRUEBA=http://127.0.0.1:8099 (Mpagodirecto solo acepta 127.0.0.1 o localhost)
 *
 * Credenciales válidas: Mercado Pago "Bearer TOKEN-OK" (terminal NEWLAND_N950__TEST), TUU "X-API-Key: KEY-OK".
 * La prueba decide qué pasa en la máquina con POST /_control {"resultado": "aprobar|rechazar|cancelar|nada",
 * "tuu_crear_500": true (TUU registra la solicitud pero responde 500)}. GET /_estado devuelve todo lo recibido.
 */
$archivo = sys_get_temp_dir() . '/simulador_pago_directo.json';
$e = is_file($archivo) ? json_decode(file_get_contents($archivo), true) : null;
if (!is_array($e)) $e = array('control' => array('resultado' => 'nada'), 'ordenes' => array(), 'tuu' => array(), 'peticiones' => array());

$metodo = $_SERVER['REQUEST_METHOD'];
$ruta = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$cuerpo = json_decode((string)file_get_contents('php://input'), true);
$h = function_exists('getallheaders') ? array_change_key_case(getallheaders(), CASE_LOWER) : array();
$e['peticiones'][] = array('metodo' => $metodo, 'ruta' => $ruta, 'cuerpo' => $cuerpo, 'idem' => $h['x-idempotency-key'] ?? null);

function responder($codigo, $datos)
{
	global $archivo, $e;
	file_put_contents($archivo, json_encode($e));
	http_response_code($codigo);
	header('Content-Type: application/json');
	echo json_encode($datos);
	exit;
}

if ($ruta === '/_control') {
	if ($metodo === 'DELETE') { @unlink($archivo); http_response_code(200); echo '{}'; exit; }
	$e['control'] = array_merge($e['control'], (array)$cuerpo);
	responder(200, $e['control']);
}
if ($ruta === '/_estado') responder(200, $e);

$res = $e['control']['resultado'] ?? 'nada';

// ---------------- Mercado Pago ----------------
if (strpos($ruta, '/v1/orders') === 0 || strpos($ruta, '/terminals/') === 0) {
	if (($h['authorization'] ?? '') !== 'Bearer TOKEN-OK') responder(401, array('message' => 'invalid access token'));
	if ($ruta === '/terminals/v1/list') {
		responder(200, array('data' => array('terminals' => array(array('id' => 'NEWLAND_N950__TEST', 'operating_mode' => 'PDV')))));
	}
	if ($ruta === '/v1/orders' && $metodo === 'POST') {
		$idem = $h['x-idempotency-key'] ?? '';
		foreach ($e['ordenes'] as $o) if ($o['_idem'] === $idem) responder(201, $o);   // misma clave = misma orden
		if (($cuerpo['config']['point']['terminal_id'] ?? '') !== 'NEWLAND_N950__TEST') responder(404, array('message' => 'terminal not found'));
		$id = 'ORD' . strtoupper(bin2hex(random_bytes(5)));
		$e['ordenes'][$id] = array('_idem' => $idem, '_consultas' => 0, 'id' => $id, 'status' => 'created', 'external_reference' => $cuerpo['external_reference'],
			'transactions' => array('payments' => array(array('amount' => $cuerpo['transactions']['payments'][0]['amount']))));
		responder(201, $e['ordenes'][$id]);
	}
	if (preg_match('#^/v1/orders/([A-Z0-9]+)(/cancel)?$#', $ruta, $m)) {
		if (!isset($e['ordenes'][$m[1]])) responder(404, array('message' => 'order not found'));
		$o =& $e['ordenes'][$m[1]];
		$final = in_array($o['status'], array('processed', 'canceled', 'failed', 'expired'), true);
		if (!empty($m[2])) {
			if ($final) responder(409, array('errors' => array(array('message' => 'order cannot be canceled'))));
			$o['status'] = 'canceled';
			responder(200, $o);
		}
		$o['_consultas']++;
		if (!$final && $o['_consultas'] >= 2) {
			if ($res === 'aprobar') { $o['status'] = 'processed'; $o['status_detail'] = 'accredited'; $o['transactions']['payments'][0]['reference_id'] = 'REF-MP-123'; }
			elseif ($res === 'rechazar') { $o['status'] = 'failed'; $o['status_detail'] = 'rejected_by_issuer'; }
			elseif ($res === 'cancelar') { $o['status'] = 'canceled'; }
			else $o['status'] = 'at_terminal';
		} elseif (!$final) {
			$o['status'] = 'at_terminal';
		}
		responder(200, $o);
	}
}

// ---------------- TUU ----------------
if (strpos($ruta, '/RemotePayment/v2/') === 0) {
	if (($h['x-api-key'] ?? '') !== 'KEY-OK') responder(401, array('code' => 'KEY-003', 'message' => 'Invalid API key'));
	if ($ruta === '/RemotePayment/v2/Create' && $metodo === 'POST') {
		$k = $cuerpo['idempotencyKey'] ?? '';
		if (isset($e['tuu'][$k])) responder(400, array('code' => 'MR-191', 'message' => 'Idempotency key already used'));
		if (($cuerpo['device'] ?? '') !== 'TUU-SERIE-1') responder(400, array('code' => 'MR-100', 'message' => 'Device not found'));
		$e['tuu'][$k] = array('idempotencyKey' => $k, 'status' => 'Pending', 'amount' => $cuerpo['amount'], 'paymentMethod' => $cuerpo['paymentMethod']);
		if (!empty($e['control']['tuu_crear_500'])) { $e['control']['tuu_crear_500'] = false; responder(500, array('message' => 'Internal error')); }
		responder(201, array('idempotencyKey' => $k, 'status' => 'Pending'));
	}
	if (preg_match('#^/RemotePayment/v2/GetPaymentRequest/([A-Za-z0-9_]+)$#', $ruta, $m)) {
		if (!isset($e['tuu'][$m[1]])) responder(404, array('message' => 'Not found'));
		$t =& $e['tuu'][$m[1]];
		if (!in_array($t['status'], array('Completed', 'Failed', 'Canceled'), true)) {
			if ($res === 'aprobar') { $t['status'] = 'Completed'; $t['sequenceNumber'] = '000123'; }
			elseif ($res === 'rechazar') { $t['status'] = 'Failed'; $t['sequenceNumber'] = '000124'; }
			elseif ($res === 'cancelar') $t['status'] = 'Canceled';
			else $t['status'] = 'Processing';
		}
		responder(200, $t);
	}
}
responder(404, array('message' => 'ruta desconocida en el simulador: ' . $ruta));
