<?php
/**
 * Prueba de la v1.57.0 (pedido del usuario: "no se puede cerrar la caja con mesas abiertas", migración 20261130140000):
 *  Configuraciones > Cierre de caja > "No cerrar la caja con mesas abiertas" (apagada por defecto: como hasta ahora)
 *  - marcada: con una mesa con pedido la caja no se cierra (y el aviso dice cuál); al cobrarla, sí;
 *  - sin marcar: se cierra igual y la mesa sigue abierta para el turno siguiente (como antes).
 *
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/cierre_mesas_test.php http://localhost:8002/index.php COPIA
 * ¡ENVÍA PEDIDOS, COBRA Y CIERRA LA CAJA! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba envía pedidos, cobra y cierra la caja. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/cierre_mesas_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de cierre con mesas abiertas (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
}
function uno($q) { $f = sql($q); return $f ? $f[0][0] : null; }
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
function caja() { list(, $b) = pedir(BASE . '/Caja/estado'); return json($b)['caja'] ?? null; }
function abrirCaja()
{
	if (caja()) return;
	list(, $b) = pedir(BASE . '/Caja/estado');
	$ap = json($b);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
function cerrar()
{
	$cf = caja();
	$declarado = array();
	foreach ($cf['por_forma_pago'] ?? array() as $f) if (empty($f['efectivo'])) $declarado[(int)$f['id_fpago']] = (int)$f['monto'] + (int)$f['propina'];
	return pedir(BASE . '/Caja/cerrar', array('efectivo_contado' => max(0, (int)($cf['efectivo_esperado'] ?? 0)), 'declarado' => $declarado, 'fondo_siguiente' => ''));
}
function mesasConPedido()
{
	list(, $b) = pedir(BASE . '/Caja/mesas');
	return array_values(array_filter(json($b)['mesas'] ?? array(), function ($m) { return !empty($m['con_pedido']); }));
}
function mesaLibre()
{
	list(, $b) = pedir(BASE . '/Caja/mesas');
	foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) return (int)$m['id_mesa'];
	return 0;
}
function opcion($on) { pedir(BASE . '/Configuraciones/guardar', array('cierre_sin_mesas_abiertas_web' => $on ? '1' : '0')); }
function cobrar($idMesa)
{
	$cot = (int)uno("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $idMesa AND pagado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
	$total = (int)uno("SELECT COALESCE(sum(total_bruto),0) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND vigente IS NOT FALSE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE");
	return postJson(BASE . '/Caja/vender', array('id_mesa' => $idMesa, 'parcial' => null, 'id_tdocumento' => (int)$GLOBALS['doc']['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA AUTOMATICA', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(), 'pagos' => array(array('id_fpago' => (int)$GLOBALS['efectivo']['id_fpago'], 'monto' => $total)), 'token' => bin2hex(random_bytes(16))));
}

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Base y Configuraciones:\n";
revisar('existe configuracion.cierre_sin_mesas_abiertas_web', uno("SELECT count(*) FROM information_schema.columns
	WHERE table_name = 'configuracion' AND column_name = 'cierre_sin_mesas_abiertas_web'") === '1');
revisar('viene apagada (sigue como hasta ahora)', uno('SELECT (cierre_sin_mesas_abiertas_web IS TRUE)::text FROM configuracion LIMIT 1') === 'false');
opcion(true);   // se marca para probarla; al final se deja apagada
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la casilla aparece en Configuraciones', strpos($html, 'name="cierre_sin_mesas_abiertas_web"') !== false);

echo "Preparar (solo en la COPIA):\n";
// Lo que pueda trabar el cierre por otro motivo: ventas en espera e inventario al cierre
sql("UPDATE caja_venta_espera SET estado = 'anulada' WHERE estado = 'espera'");
sql('UPDATE configuracion SET inventario_cierre_caja = false');
abrirCaja();
revisar('hay una caja abierta', is_array(caja()));
// Mesas que ya tenía la copia con pedido: se cobran después; para la prueba se parte sin ninguna
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$efectivo = null; $doc = null; $prod = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
}
revisar('hay efectivo, documento y un producto simple', $efectivo && $doc && $prod);
revisar('la Caja recibe la opción', !empty($cat['config']['cierre_sin_mesas']));
foreach (mesasConPedido() as $m) cobrar((int)$m['id_mesa']);
revisar('se parte sin mesas con pedido', count(mesasConPedido()) === 0);

$mesa = mesaLibre();
revisar('hay una mesa libre', $mesa > 0);
list($c, , $bb) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '',
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('se envía un pedido a la mesa', $c === 200, "código $c: " . substr($bb, 0, 200));
$conPedido = mesasConPedido();
revisar('la mesa queda con pedido', count($conPedido) === 1);
$nombre = $conPedido ? ($conPedido[0]['nombre'] ?: ($conPedido[0]['nombre_tipo'] ?: 'Mesa ' . $mesa)) : '';

echo "Opción marcada:\n";
opcion(true);
list($c, $bb) = cerrar();
revisar('no deja cerrar con la mesa abierta (409)', $c === 409, "código $c: " . substr($bb, 0, 200));
revisar('el aviso dice qué mesa es', strpos(json($bb)['error'] ?? '', $nombre) !== false, json($bb)['error'] ?? $bb);
revisar('la caja sigue abierta', is_array(caja()));
list($c, , $bb) = cobrar($mesa);
revisar('se cobra la mesa', $c === 200, "código $c: " . substr($bb, 0, 200));
list($c, $bb) = cerrar();
revisar('sin mesas abiertas sí se cierra', $c === 200 && !empty(json($bb)['id_caja']), "código $c: " . substr($bb, 0, 200));

echo "Opción sin marcar (como antes):\n";
abrirCaja();
$mesa = mesaLibre();
postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '',
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('otra mesa con pedido', count(mesasConPedido()) === 1);
opcion(false);
list($c, $bb) = cerrar();
revisar('se cierra igual', $c === 200 && !empty(json($bb)['id_caja']), "código $c: " . substr($bb, 0, 200));
// Con la caja cerrada la Caja no lista mesas: se revisa en la base
revisar('y la mesa sigue con su pedido para el próximo turno', (int)uno("SELECT count(*) FROM cotizacion WHERE id_mesa = $mesa
	AND pagado IS NOT TRUE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE AND vigente IS NOT FALSE") === 1);
opcion(false);
// Deja la copia ordenada para las otras pruebas: se cobra la mesa que quedó abierta
abrirCaja();
foreach (mesasConPedido() as $m) cobrar((int)$m['id_mesa']);

terminar('cierre con mesas abiertas');
