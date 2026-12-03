<?php
/**
 * Prueba v1.61.2: en la Caja no salen las mesas sin recinto (o con un recinto que ya no existe), salvo que tengan un
 * pedido abierto (para poder cobrarlo o anularlo). Cambia el recinto de 3 mesas en la COPIA y las deja como estaban.
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/mesas_sin_recinto_test.php http://localhost:8002/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba cambia mesas. Córrela solo contra una COPIA:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/mesas_sin_recinto_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede cambiar la base: no se corrió la prueba)\nOK: 0 pruebas de mesas sin recinto (omitida)\n"; exit(0); }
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
$antes = mesasCaja();
$libres = array_values(array_filter($antes, function ($m) { return $m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva']) && $m['id_recinto'] > 0; }));
revisar('hay 3 mesas libres con recinto para probar', count($libres) >= 3, count($libres) . ' libres');
if (count($libres) < 3) terminar('mesas sin recinto');
list($a, $bb, $cc) = array($libres[0]['id_mesa'], $libres[1]['id_mesa'], $libres[2]['id_mesa']);
$recintos = array();
foreach (sql("SELECT id_mesa, COALESCE(id_recinto::text, 'NULL') FROM mesa WHERE id_mesa IN ($a, $bb, $cc)") as $f) $recintos[(int)$f[0]] = $f[1];

// La mesa C recibe un pedido antes de quedar sin recinto
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$prod = null;
foreach (json($b)['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock'])) { $prod = $p; break; }
list($c) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $cc, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(array(
	'id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'notas_agregados' => new stdClass(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('la mesa C recibe un pedido', $c === 200);

sql("UPDATE mesa SET id_recinto = NULL WHERE id_mesa IN ($a, $cc)");
sql("UPDATE mesa SET id_recinto = 987654 WHERE id_mesa = $bb");
$m = mesasCaja();
revisar('la mesa sin recinto no sale en la Caja', !isset($m[$a]));
revisar('la mesa con un recinto que no existe no sale en la Caja', !isset($m[$bb]));
revisar('la mesa sin recinto CON pedido sí sale (para cobrarla), en "Sin recinto"', isset($m[$cc]) && $m[$cc]['con_pedido'] && $m[$cc]['id_recinto'] === 0 && $m[$cc]['recinto'] === 'Sin recinto',
	json_encode($m[$cc] ?? null, JSON_UNESCAPED_UNICODE));
$conRecinto = array_filter($antes, function ($x) use ($a, $bb, $cc) { return !in_array($x['id_mesa'], array($a, $bb, $cc), true); });
revisar('las demás mesas siguen igual', count(array_diff_key($conRecinto, $m)) === 0);

// Se anula el pedido de C: ya sin pedido, deja de salir
// Sin clave de administrador para anular (solo en la copia), como en comanda_dibujada_test
pedir(BASE . '/Configuraciones/guardar', array('admin_anular_pedido_mesa_web' => '0'));
list($c, , $b) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $cc, 'motivo' => 'prueba mesas sin recinto'));
$m = mesasCaja();
revisar('anulado el pedido, la mesa sin recinto deja de salir', in_array($c, array(200), true) && !isset($m[$cc]), "código $c: " . substr($b, 0, 200));

foreach ($recintos as $id => $r) sql("UPDATE mesa SET id_recinto = $r WHERE id_mesa = $id");
$m = mesasCaja();
revisar('con su recinto de vuelta, las tres mesas vuelven a salir', isset($m[$a], $m[$bb], $m[$cc]));
terminar('mesas sin recinto');
