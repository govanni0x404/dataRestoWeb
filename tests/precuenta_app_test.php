<?php
/**
 * Prueba v1.81.1 y v1.81.2 (pedido del usuario: "desde la API antigua no funciona el imprimir precuenta"): la app antigua (API2,
 * generarPrecuenta.php -> add_precuenta_api) deja la precuenta en la tabla precuenta (impreso = false). Con
 * Configuraciones > "Imprimir las comandas de la app de garzones" la Caja web la toma (Caja/comandasApp devuelve la mesa
 * en "precuentas"), la marca impresa y no la vuelve a dar. Apagada, no la toca (la imprime el POS de escritorio).
 * Cambia la COPIA y anula el pedido de prueba al final.
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/precuenta_app_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba cambia la base. Córrela solo contra una COPIA.\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede: no se corrió)\nOK: 0 pruebas de precuenta de la app (omitida)\n"; exit(0); }
function sql($q) { return trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}
function comandasApp() { list($c, $b) = pedir(BASE . '/Caja/comandasApp', array()); return array($c, json($b)); }

entrar();
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/mesas');
$mesa = 0;
foreach (json($b)['mesas'] ?? array() as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva']) && $m['id_recinto'] > 0) { $mesa = (int)$m['id_mesa']; break; }
revisar('hay una mesa libre', $mesa > 0);
if (!$mesa) terminar('precuenta de la app');
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$prod = null;
foreach (json($b)['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock'])) { $prod = $p; break; }
list($c) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(array(
	'id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'notas_agregados' => new stdClass(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('la mesa recibe un pedido', $c === 200);
$cot = (int)sql("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $mesa AND pagado IS NOT TRUE AND esanulado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
revisar('el pedido tiene cotización', $cot > 0);

// La app antigua pide la precuenta: lo mismo que hace API2/generarPrecuenta.php
sql("UPDATE configuracion SET imprimir_comandas_app = false");
sql("SELECT add_precuenta_api($cot, 1, 0)");
revisar('add_precuenta_api deja la precuenta pendiente', sql("SELECT count(*) FROM precuenta WHERE id_cotizacion = $cot AND impreso IS NOT TRUE") === '1');
list($c, $r) = comandasApp();
revisar('opción apagada: la Caja no la toma (la imprime el POS)', $c === 200 && empty($r['precuentas']) && sql("SELECT count(*) FROM precuenta WHERE id_cotizacion = $cot AND impreso IS NOT TRUE") === '1', json_encode($r));

sql("UPDATE configuracion SET imprimir_comandas_app = true");
sql("SELECT add_precuenta_api($cot, 1, 0)");   // dos pedidos de la misma mesa: sale una vez
list($c, $r) = comandasApp();
$pre = $r['precuentas'] ?? array();
revisar('opción encendida: la Caja devuelve la mesa para imprimir', $c === 200 && count($pre) === 1 && (int)$pre[0]['id_mesa'] === $mesa, json_encode($r));
revisar('con el nombre de la mesa', !empty($pre[0]['mesa']));
revisar('quedan marcadas impresas', sql("SELECT count(*) FROM precuenta WHERE id_cotizacion = $cot AND impreso IS NOT TRUE") === '0');
revisar('la mesa queda con precuenta impresa', sql("SELECT (precuenta_impresa IS TRUE) FROM cotizacion WHERE id_cotizacion = $cot") === 't');
list(, $r) = comandasApp();
revisar('no se imprime dos veces', empty($r['precuentas']), json_encode($r));
list($c, $b) = pedir(BASE . '/Caja/precuenta?id_mesa=' . $mesa . '&descuento=0');
revisar('la precuenta de la mesa se arma (la que imprime la pantalla)', $c === 200 && stripos($b, 'precuenta') !== false, "código $c");

// Una precuenta vieja (más de 3 horas) no sale al encender la opción
sql("SELECT add_precuenta_api($cot, 1, 0)");
// Un día atrás (no 5 horas): la columna no tiene zona horaria y psql y la web pueden trabajar en zonas distintas (UTC en
// el PostgreSQL 10 de Docker, Chile en la web después de la Cocina): con 5 horas la diferencia de 3 la dejaba "nueva"
sql("UPDATE precuenta SET fecha_movimiento = now() - interval '1 day' WHERE id_cotizacion = $cot AND impreso IS NOT TRUE");
list(, $r) = comandasApp();
revisar('una precuenta de hace más de 3 horas no sale', empty($r['precuentas']), json_encode($r));

// v1.81.2: comandas de la app 3.0 (API2 graba promos y agregados como la web). Mismas columnas que recibirNuevaCotizacion.php,
// con imprimir = 0 (impreso = true, sin fecha_hora_impresion): salen solo con "También los pedidos marcados sin imprimir"
$p1 = (int)$prod['id_producto'];
$ins = function ($extra) use ($cot, $p1) {
	$f = array_merge(array('id_cotizacion' => $cot, 'id_producto' => $p1, 'cantidad' => 1, 'bruto_un' => 1000, 'total_bruto' => 1000, 'subtotal' => 1000,
		'neto' => 840, 'iva' => 160, 'mensaje' => "''", 'desde_android' => 'true', 'impreso' => 'true', 'descuento' => 0, 'descuento_porcentual' => 0,
		'fecha_movimiento' => 'now()'), $extra);
	return (int)sql('INSERT INTO detalle_cotizacion (' . implode(', ', array_keys($f)) . ') VALUES (' . implode(', ', $f) . ') RETURNING id_detalle_cotizacion');
};
sql("UPDATE configuracion SET imprimir_comandas_app = true, imprimir_comandas_app_forzar = NULL");
$padre = $ins(array('es_promo_web' => 'true'));
$ins(array('es_detalle_promo_web' => 'true', 'id_detalle_promo_padre_web' => $padre, 'cantidad' => 2, 'mensaje' => "'sin mayo'"));
$ins(array('es_con_agregados_web' => 'true'));
$ins(array('es_agregado_web' => 'true', 'mensaje' => "'bien cocido'"));
list(, $r) = comandasApp();
revisar('imprimir = 0: sin "También los marcados sin imprimir" no sale', empty($r['comandas']), json_encode($r));
sql("UPDATE configuracion SET imprimir_comandas_app_forzar = true");
list(, $r) = comandasApp();
$com = $r['comandas'] ?? array();
revisar('con esa opción sale una comanda de la mesa', count($com) === 1 && (int)$com[0]['id_mesa'] === $mesa, json_encode($r));
list(, $h) = pedir(BASE . '/Caja/comanda?comanda_id=' . urlencode($com[0]['comanda_id'] ?? ''));
$t = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $h)))));
$n = $prod['nombre'];
revisar('la promo sale como título y su producto debajo', preg_match('/1 x ' . preg_quote($n, '/') . ' \+ 2 ' . preg_quote($n, '/') . '/u', $t) === 1, mb_substr($t, 0, 400));
revisar('el agregado sale pegado a su producto, con su nota', mb_stripos($t, '+ ' . $n . ' » bien cocido') !== false || mb_stripos($t, '+ ' . $n . ' » BIEN COCIDO') !== false, mb_substr($t, 0, 400));
revisar('sale 1 producto por la promo y 1 con agregado (no 4 sueltos)', preg_match('/TOTAL: 2 productos/u', $t) === 1, mb_substr($t, 0, 400));
list(, $r) = comandasApp();
revisar('la comanda no sale dos veces', empty($r['comandas']), json_encode($r));

// Limpieza: opción como venía, anular el pedido de prueba
sql("UPDATE precuenta SET impreso = true WHERE id_cotizacion = $cot");
sql("UPDATE configuracion SET imprimir_comandas_app = NULL, imprimir_comandas_app_forzar = NULL");
list($c) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $mesa, 'motivo' => 'prueba'));
terminar('precuenta de la app');
