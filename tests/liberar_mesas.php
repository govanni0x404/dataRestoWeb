<?php
/**
 * v1.65.4: paso de orden de tests/todas.php (no es una prueba). Las pruebas de mesas (doble comanda, agregados en la
 * mesa...) dejan pedidos abiertos; después de varias, la base de pruebas se queda sin mesa libre y las que vienen
 * (tablas de unión, stock al enviar la comanda, letra dibujada) fallaban con "no hay mesa libre" aunque el código esté bien.
 * Si no queda ninguna libre, anula las mesas con pedido con Caja > Mesas > Anular varias, como lo haría el cajero.
 * Solo con una COPIA:  php tests/liberar_mesas.php http://127.0.0.1:8011/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Solo con una COPIA de la base.\n"; exit(1); }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, $b);
}
entrar();
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/mesas');
$libres = 0;
$conPedido = array();
foreach ((json($b)['mesas'] ?? array()) as $m) {
	if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) $libres++;
	if (!empty($m['con_pedido'])) $conPedido[] = (int)$m['id_mesa'];
}
// 15-12-2026: se deja al menos 2 libres (garzones_test.php usa dos mesas a la vez)
if (($libres >= 2 && !getenv('LIBERAR_SIEMPRE')) || !$conPedido) { echo "Mesas libres: $libres (no hace falta liberar)\n"; exit(0); }
pedir(BASE . '/Configuraciones/guardar', array('mesas_anular_varias_web' => '1'));
$aut = autorizacion_admin();
list($c, $b) = postJson(BASE . '/Caja/anularVariasMesas', array('ids' => $conPedido, 'motivo' => 'Orden de las pruebas',
	'autorizacion' => $aut !== '' ? $aut : null));
echo $c === 200 ? "Quedaban $libres mesas libres: se anularon " . count($conPedido) . " mesas de pruebas anteriores\n"
	: "Sin mesas libres y no se pudieron anular (código $c): " . substr($b, 0, 300) . "\n";
exit($c === 200 ? 0 : 1);
