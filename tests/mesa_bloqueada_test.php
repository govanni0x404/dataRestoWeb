<?php
/**
 * Prueba v1.71.1 (pedido del usuario: "hay una mesa así y no puedo liberarla"): una mesa con pedido que la app de garzones
 * o el POS dejaron bloqueada (mesa.bloqueo_caja / bloqueo_pedido = true) se puede desbloquear desde la Caja con Liberar:
 * el pedido se conserva y la mesa queda ocupada, para cobrarlo o anularlo. Sin pedido, Liberar la deja libre como antes.
 * Cambia mesas de la COPIA y deja la mesa como estaba (anula el pedido de prueba).
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/mesa_bloqueada_test.php http://127.0.0.1:8097/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba cambia mesas. Córrela solo contra una COPIA:\n"
		. "  PRUEBA_PSQL=\"psql -h localhost -U postgres -d copia\" php tests/mesa_bloqueada_test.php http://127.0.0.1:8097/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede cambiar la base: no se corrió la prueba)\nOK: 0 pruebas de mesa bloqueada (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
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
function mesasCaja()
{
	list(, $b) = pedir(BASE . '/Caja/mesas');
	$m = array();
	foreach (json($b)['mesas'] ?? array() as $x) $m[(int)$x['id_mesa']] = $x;
	return $m;
}

entrar();
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
$libres = array_values(array_filter(mesasCaja(), function ($m) { return $m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva']) && $m['id_recinto'] > 0; }));
revisar('hay 2 mesas libres para probar', count($libres) >= 2, count($libres) . ' libres');
if (count($libres) < 2) terminar('mesa bloqueada');
$id = (int)$libres[0]['id_mesa'];
$sin = (int)$libres[1]['id_mesa'];

// 1. Mesa con pedido que queda bloqueada (como la dejan la app de garzones o el POS si se cierran de golpe)
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$prod = null;
foreach (json($b)['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock'])) { $prod = $p; break; }
list($c) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $id, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(array(
	'id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'notas_agregados' => new stdClass(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('la mesa recibe un pedido', $c === 200);
sql("UPDATE mesa SET bloqueo_caja = true, bloqueo_pedido = true WHERE id_mesa = $id");
$m = mesasCaja();
revisar('la mesa sale bloqueada y con pedido', isset($m[$id]) && $m[$id]['estado'] === 'bloqueada' && $m[$id]['con_pedido'], json_encode($m[$id] ?? null, JSON_UNESCAPED_UNICODE));
$total = (int)($m[$id]['total'] ?? 0);

list($c, $j, $b) = postJson(BASE . '/Caja/liberarMesa', array('id_mesa' => $id));
revisar('Liberar en una mesa bloqueada con pedido quita el bloqueo (antes: 409 "tiene un pedido abierto")', $c === 200 && !empty($j['desbloqueada']), "código $c: " . substr($b, 0, 200));
$m = mesasCaja();
revisar('la mesa queda ocupada, con el mismo pedido y total', isset($m[$id]) && $m[$id]['estado'] === 'ocupada' && $m[$id]['con_pedido'] && (int)$m[$id]['total'] === $total,
	json_encode($m[$id] ?? null, JSON_UNESCAPED_UNICODE));
$f = sql("SELECT bloqueo_caja, bloqueo_pedido FROM mesa WHERE id_mesa = $id");
revisar('en la base ya no tiene bloqueo', ($f[0][0] ?? '') === 'f' && ($f[0][1] ?? '') === 'f', json_encode($f));

list($c, , $b) = postJson(BASE . '/Caja/liberarMesa', array('id_mesa' => $id));
revisar('sin bloqueo y con pedido, Liberar sigue pidiendo cobrarlo o anularlo (409)', $c === 409 && strpos($b, 'pedido abierto') !== false, "código $c: " . substr($b, 0, 200));

// Ahora se puede anular el pedido (antes no: la mesa bloqueada no se podía abrir ni elegir para anular)
pedir(BASE . '/Configuraciones/guardar', array('admin_anular_pedido_mesa_web' => '0'));
list($c, , $b) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $id, 'motivo' => 'prueba mesa bloqueada'));
$m = mesasCaja();
revisar('desbloqueada, su pedido se puede anular y la mesa queda libre', $c === 200 && isset($m[$id]) && $m[$id]['estado'] === 'libre', "código $c: " . substr($b, 0, 200));

// 2. Bloqueada SIN pedido: Liberar la deja libre, como antes
sql("UPDATE mesa SET bloqueo_caja = true WHERE id_mesa = $sin");
$m = mesasCaja();
revisar('mesa bloqueada sin pedido sale bloqueada', isset($m[$sin]) && $m[$sin]['estado'] === 'bloqueada' && empty($m[$sin]['con_pedido']));
list($c, $j) = postJson(BASE . '/Caja/liberarMesa', array('id_mesa' => $sin));
$m = mesasCaja();
revisar('Liberar la deja libre (como antes)', $c === 200 && empty($j['desbloqueada']) && isset($m[$sin]) && $m[$sin]['estado'] === 'libre');
terminar('mesa bloqueada');
