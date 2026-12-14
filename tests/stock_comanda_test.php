<?php
/**
 * Prueba del stock de las mesas. v1.52.0: era opción de Configuraciones (migración 20261130100000). v1.94.0 (pedido del
 * usuario: "que no sea una opción, que sea así"): la casilla ya no existe y
 *  - venta directa: los insumos salen al pagar;
 *  - mesa: salen al enviar la comanda, el cobro no los vuelve a descontar y anular la mesa los devuelve;
 *  - mesa abierta antes de la actualización (línea sin consumo registrado): esa sale al cobrar; cada cosa una sola vez.
 *
 * Revisa la base directo con psql: PRUEBA_PSQL = comando que recibe el SQL por -c, por ejemplo
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/stock_comanda_test.php http://localhost:8002/index.php COPIA
 * ¡ENVÍA PEDIDOS, COBRA Y ANULA! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba envía pedidos, cobra y anula. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/stock_comanda_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar el stock: no se corrió la prueba)\nOK: 0 pruebas de stock al enviar la comanda (omitida)\n"; exit(0); }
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
entrar();
pedir(BASE . '/Login/postLoginWarmup', array());
$aut = getenv('PRUEBA_CLAVE_ADMIN') ?: '';
$autorizacion = $aut !== '' ? array('id_usuario' => 0, 'clave' => $aut) : null;

echo "Base y Configuraciones:\n";
revisar('existe configuracion.stock_al_enviar_comanda_web', uno("SELECT count(*) FROM information_schema.columns
	WHERE table_name = 'configuracion' AND column_name = 'stock_al_enviar_comanda_web'") === '1');
// v1.94.0: ya no es opción. La columna queda (sin uso): apagada, en las mesas igual se descuenta al enviar la comanda
sql("UPDATE configuracion SET stock_al_enviar_comanda_web = false");
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la casilla ya no aparece en Configuraciones', strpos($html, 'name="stock_al_enviar_comanda_web"') === false
	&& strpos($html, 'Descontar insumos al enviar la comanda</label>') === false);

echo "Preparar:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
// Producto simple con receta de insumos con cantidad, que no se venda "según stock" (para no depender del saldo)
$conReceta = array();
foreach (sql("SELECT p.id_producto, min(d.id_insumo) FROM producto p JOIN detalle_receta d ON d.id_receta = p.id_receta AND d.vigente = true
		WHERE COALESCE(p.id_receta, 0) > 0 AND d.cantidad > 0 GROUP BY p.id_producto") as $f) {
	$conReceta[(int)$f[0]] = (int)$f[1];
}
$prod = null;
if (!$conReceta) {
	// La copia no tiene productos con receta: se le pone una al primer producto simple (solo en la COPIA)
	$receta = (int)uno('SELECT min(id_receta) FROM detalle_receta WHERE vigente = true AND cantidad > 0');
	foreach ($cat['productos'] ?? array() as $p) {
		if ($receta && $p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && !isset($esp[(int)$p['id_producto']])) {
			sql('UPDATE producto SET id_receta = ' . $receta . ' WHERE id_producto = ' . (int)$p['id_producto']);
			$conReceta[(int)$p['id_producto']] = (int)uno("SELECT min(id_insumo) FROM detalle_receta WHERE id_receta = $receta AND vigente = true AND cantidad > 0");
			echo "  (se le puso la receta $receta a {$p['nombre']})\n";
			break;
		}
	}
}
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && !isset($esp[(int)$p['id_producto']]) && isset($conReceta[(int)$p['id_producto']])) { $prod = $p; break; }
}
revisar('hay un producto con receta para probar', $prod !== null);
if (!$prod) terminar('stock al enviar la comanda');
$insumo = $conReceta[(int)$prod['id_producto']];
echo "  (producto {$prod['nombre']}, insumo $insumo)\n";
$efectivo = null; $doc = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
revisar('hay efectivo y un documento para cobrar', $efectivo && $doc);

function stock() { return round((float)uno('SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = ' . $GLOBALS['insumo']), 6); }
function mesaLibre()
{
	list(, $b) = pedir(BASE . '/Caja/mesas');
	foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) return (int)$m['id_mesa'];
	return 0;
}
function enviar($idMesa)
{
	$p = $GLOBALS['prod'];
	return postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $idMesa, 'id_lprecio' => 1, 'observacion' => '',
		'detalle' => array(array('id_producto' => (int)$p['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
}
function cotizacion($idMesa)
{
	return (int)uno("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $idMesa AND pagado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
}
function cobrar($idMesa)
{
	$cot = cotizacion($idMesa);
	$total = (int)uno("SELECT COALESCE(sum(total_bruto),0) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND vigente IS NOT FALSE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE");
	return postJson(BASE . '/Caja/vender', array('id_mesa' => $idMesa, 'parcial' => null, 'id_tdocumento' => (int)$GLOBALS['doc']['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA AUTOMATICA', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(), 'pagos' => array(array('id_fpago' => (int)$GLOBALS['efectivo']['id_fpago'], 'monto' => $total)), 'token' => bin2hex(random_bytes(16))));
}
function anular($idMesa)
{
	return postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $idMesa, 'motivo' => 'Prueba automática', 'autorizacion' => $GLOBALS['autorizacion']));
}
function ventaDirecta()
{
	$p = $GLOBALS['prod'];
	return postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$GLOBALS['doc']['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA AUTOMATICA', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => array(array('id_producto' => (int)$p['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
		'pagos' => array(array('id_fpago' => (int)$GLOBALS['efectivo']['id_fpago'], 'monto' => $p['precio'])), 'token' => bin2hex(random_bytes(16))));
}

echo "Venta directa (al pagar, como siempre):\n";
$s0 = stock();
list($c, $r, $b) = ventaDirecta();
revisar('vender', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
$porUnidad = round($s0 - stock(), 6);
revisar('al pagar, el insumo sale del stock', $porUnidad > 0, "antes $s0, después " . stock());
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('el Kardex lo registra como venta', $idVenta > 0 && (float)uno(
	"SELECT COALESCE(sum(cantidad), 0) FROM kardex_insumo_web WHERE id_insumo = $insumo AND origen = 'venta' AND referencia = $idVenta") < 0);

echo "Mesa (siempre al enviar la comanda, aunque la columna antigua esté apagada):\n";
$mesa = mesaLibre();
revisar('hay una mesa libre', $mesa > 0);
if (!$mesa) terminar('stock al enviar la comanda');
$s0 = stock();
list($c, , $b) = enviar($mesa);
revisar('enviar la comanda', $c === 200, "código $c: " . substr($b, 0, 200));
revisar('al enviar, sale lo mismo que sale al pagar una venta directa', round($s0 - stock(), 6) === $porUnidad, "salió " . round($s0 - stock(), 6) . ", al pagar sale $porUnidad");
revisar('la línea queda con su consumo registrado', uno('SELECT count(*) FROM detalle_cotizacion WHERE id_cotizacion = ' . cotizacion($mesa) . ' AND stock_comanda_web IS NOT NULL') === '1');
$pedido = cotizacion($mesa);
$kardex = uno("SELECT sum(cantidad) FROM kardex_insumo_web
	WHERE id_insumo = $insumo AND origen = 'comanda' AND referencia = $pedido AND id_usuario > 0");
revisar('el Kardex identifica el descuento de la comanda y su usuario', $kardex !== null && round(-(float)$kardex, 6) === $porUnidad);
$s1 = stock();
list($c, $r, $b) = cobrar($mesa);
revisar('cobrar la mesa', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
revisar('al cobrar, no se descuenta otra vez', stock() === $s1, "antes $s1, después " . stock());
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('el Kardex no registra otra salida al cobrar esa comanda', $idVenta > 0 && uno(
	"SELECT count(*) FROM kardex_insumo_web WHERE id_insumo = $insumo AND origen = 'venta' AND referencia = $idVenta") === '0');

$mesa = mesaLibre();
$s0 = stock();
enviar($mesa);
list($c, , $b) = anular($mesa);
if ($c === 403 && stripos($b, 'autorizacion') !== false) echo "  (la empresa pide clave para anular la mesa: dala con PRUEBA_CLAVE_ADMIN=...)\n";
else revisar('anular la mesa devuelve los insumos', $c === 200 && stock() === $s0, "código $c, antes $s0, después " . stock());

echo "Mesa abierta antes de la actualización (una línea sin consumo registrado):\n";
$mesa = mesaLibre();
$s0 = stock();
enviar($mesa);
// Se simula una comanda enviada con la versión anterior (sin descontar): se devuelve lo descontado y se borra su registro
$cot = cotizacion($mesa);
sql("UPDATE detalle_cotizacion SET stock_comanda_web = NULL WHERE id_cotizacion = $cot");
$bodega = (int)uno("SELECT id_bodega FROM kardex_insumo_web WHERE id_insumo = $insumo AND origen = 'comanda' AND referencia = $cot ORDER BY id_movimiento DESC LIMIT 1");
sql("UPDATE stock_insumo SET cantidad_salida = cantidad_salida - $porUnidad, saldo = saldo + $porUnidad
	WHERE id_stock_insumo = (SELECT min(id_stock_insumo) FROM stock_insumo WHERE id_bodega = $bodega AND id_insumo = $insumo)");
revisar('(simulada: el stock quedó como antes de enviar)', stock() === $s0, "antes $s0, ahora " . stock());
enviar($mesa);
revisar('la comanda nueva descuenta al enviar', round($s0 - stock(), 6) === $porUnidad, 'salió ' . round($s0 - stock(), 6));
list($c, $r, $b) = cobrar($mesa);
revisar('cobrar la mesa', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
revisar('al cobrar, la línea antigua sale ahí: cada unidad una sola vez (2 en total)', round($s0 - stock(), 6) === round(2 * $porUnidad, 6), 'salió ' . round($s0 - stock(), 6) . ', esperado ' . (2 * $porUnidad));

terminar('stock al enviar la comanda');
$s0 = stock();
list($c, , $b) = enviar($mesa);
revisar('enviar la comanda', $c === 200, "código $c: " . substr($b, 0, 200));
revisar('al enviar, el stock no cambia', stock() === $s0, "antes $s0, después " . stock());
revisar('la línea queda sin consumo registrado', uno('SELECT count(*) FROM detalle_cotizacion WHERE id_cotizacion = ' . cotizacion($mesa) . ' AND stock_comanda_web IS NOT NULL') === '0');
list($c, $r, $b) = cobrar($mesa);
revisar('cobrar la mesa', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
$porUnidad = round($s0 - stock(), 6);
revisar('al cobrar, el insumo sale del stock', $porUnidad > 0, "antes $s0, después " . stock());

$mesa = mesaLibre();
$s0 = stock();
enviar($mesa);
list($c, , $b) = anular($mesa);
if ($c === 403 && stripos($b, 'autorizacion') !== false) echo "  (la empresa pide clave para anular la mesa: dala con PRUEBA_CLAVE_ADMIN=...)\n";
else revisar('anular la mesa sin cobrar no mueve el stock', $c === 200 && stock() === $s0, "código $c, antes $s0, después " . stock());

echo "Marcada (al enviar la comanda):\n";
opcion(true);
revisar('se guarda encendida', uno('SELECT (stock_al_enviar_comanda_web IS TRUE)::text FROM configuracion LIMIT 1') === 'true');
$mesa = mesaLibre();
$s0 = stock();
list($c, , $b) = enviar($mesa);
revisar('enviar la comanda', $c === 200, "código $c: " . substr($b, 0, 200));
revisar('al enviar, sale lo mismo que salía al cobrar', round($s0 - stock(), 6) === $porUnidad, "salió " . round($s0 - stock(), 6) . ", al cobrar salía $porUnidad");
revisar('la línea queda con su consumo registrado', uno('SELECT count(*) FROM detalle_cotizacion WHERE id_cotizacion = ' . cotizacion($mesa) . ' AND stock_comanda_web IS NOT NULL') === '1');
$pedido = cotizacion($mesa);
$kardex = uno("SELECT sum(cantidad) FROM kardex_insumo_web
	WHERE id_insumo = $insumo AND origen = 'comanda' AND referencia = $pedido AND id_usuario > 0");
revisar('el Kardex identifica el descuento de la comanda y su usuario', $kardex !== null && round(-(float)$kardex, 6) === $porUnidad);
$s1 = stock();
list($c, $r, $b) = cobrar($mesa);
revisar('cobrar la mesa', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
revisar('al cobrar, no se descuenta otra vez', stock() === $s1, "antes $s1, después " . stock());
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('el Kardex no registra otra salida al cobrar esa comanda', $idVenta > 0 && uno(
	"SELECT count(*) FROM kardex_insumo_web WHERE id_insumo = $insumo AND origen = 'venta' AND referencia = $idVenta") === '0');

$mesa = mesaLibre();
$s0 = stock();
enviar($mesa);
list($c, , $b) = anular($mesa);
if ($c === 403 && stripos($b, 'autorizacion') !== false) echo "  (la empresa pide clave para anular la mesa: dala con PRUEBA_CLAVE_ADMIN=...)\n";
else revisar('anular la mesa devuelve los insumos', $c === 200 && stock() === $s0, "código $c, antes $s0, después " . stock());

echo "Mesa mixta (se cambia la opción con la mesa abierta):\n";
opcion(false);
$mesa = mesaLibre();
$s0 = stock();
enviar($mesa);
opcion(true);
enviar($mesa);
revisar('solo la segunda comanda descontó', round($s0 - stock(), 6) === $porUnidad, 'salió ' . round($s0 - stock(), 6));
opcion(false);
list($c, $r, $b) = cobrar($mesa);
revisar('cobrar la mesa', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
revisar('al cobrar, cada unidad salió una sola vez (2 en total)', round($s0 - stock(), 6) === round(2 * $porUnidad, 6), 'salió ' . round($s0 - stock(), 6) . ', esperado ' . (2 * $porUnidad));

opcion(false);
terminar('stock al enviar la comanda');
