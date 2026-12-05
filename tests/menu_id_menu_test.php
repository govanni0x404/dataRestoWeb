<?php
/**
 * Prueba de la v1.61.8 (pedido del usuario: "el id_menu de detalle_cotizacion debe hacer referencia, incluido el plato
 * del menú, al id de la línea del plato principal", como el POS de escritorio):
 *  - al enviar un MENÚ a la mesa: la línea principal tiene id_menu = su propio id_detalle_cotizacion y cada plato
 *    elegido id_menu = ese mismo id; id_detalle_menu_web queda vacío;
 *  - la mesa muestra los platos unidos a su menú; al anular una parte, la copia del menú y de sus platos se apuntan entre sí;
 *  - un pedido antiguo (número del menú de la Carta + id_detalle_menu_web) se sigue leyendo bien y la migración
 *    20261204100000 lo pasa a la forma nueva;
 *  - la mesa se cobra.
 *
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/menu_id_menu_test.php http://localhost:8002/index.php COPIA
 * ¡ENVÍA PEDIDOS, VUELVE A CORRER UNA MIGRACIÓN Y COBRA! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba envía pedidos, vuelve a correr una migración y cobra. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/menu_id_menu_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base)\nOK: 0 pruebas de id_menu (omitida)\n"; exit(0); }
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

echo "Preparar:\n";
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$menu = null;
foreach ($cat['menus'] ?? array() as $m) {
	if ((int)($m['id_menu'] ?? 0) > 0 && empty($m['promo']) && !empty($m['categorias'])) { $menu = $m; break; }
}
revisar('la Caja ofrece un menú de la Carta (con su número de menú y categorías)', $menu !== null);
if (!$menu) terminar('id_menu como el POS');
$sel = array();
foreach ($menu['categorias'] as $k) if (!empty($k['opciones'])) $sel[] = array('id' => $k['opciones'][0]['id'], 'cantidad' => max(1, (int)$k['min']));
$idMenuProd = (int)$menu['id_producto'];
$idMenuCarta = (int)$menu['id_menu'];

list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/mesas');
$mesa = 0;
foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) { $mesa = (int)$m['id_mesa']; break; }
revisar('hay una mesa libre', $mesa > 0);
if (!$mesa) terminar('id_menu como el POS');

echo "Enviar el menú:\n";
list($c, , $b) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(
	array('id_producto' => $idMenuProd, 'cantidad' => 2, 'agregados' => array(), 'nota' => '', 'menu' => $sel, 'sushi' => null))));
revisar('enviar a la mesa 2 menús con sus platos', $c === 200, "código $c: " . substr($b, 0, 300));
$cot = (int)uno("SELECT id_cotizacion FROM mesa WHERE id_mesa = $mesa");
$filas = function () use ($cot) {
	$r = array();
	foreach (sql("SELECT id_detalle_cotizacion, (es_menu IS TRUE)::int, (es_detalle_menu IS TRUE)::int, COALESCE(id_menu,0), COALESCE(id_detalle_menu_web,0),
			(esanulado IS TRUE OR vigente IS FALSE)::int, cantidad FROM detalle_cotizacion WHERE id_cotizacion = $cot ORDER BY id_detalle_cotizacion") as $f)
		$r[] = array('id' => (int)$f[0], 'menu' => (int)$f[1], 'plato' => (int)$f[2], 'id_menu' => (int)$f[3], 'web' => (int)$f[4], 'anulado' => (int)$f[5], 'cant' => (float)$f[6]);
	return $r;
};
$fs = $filas();
$cab = null; $platos = array();
foreach ($fs as $f) { if ($f['anulado']) continue; if ($f['menu']) $cab = $f; elseif ($f['plato']) $platos[] = $f; }
revisar('la línea principal del menú: id_menu = su propio id_detalle_cotizacion', $cab && $cab['id_menu'] === $cab['id'], json_encode($fs));
$okPlatos = count($platos) === count($sel);
foreach ($platos as $p) $okPlatos = $okPlatos && $p['id_menu'] === $cab['id'] && $p['web'] === 0;
revisar('cada plato del menú: id_menu = el id de la línea principal, sin id_detalle_menu_web', $cab && $okPlatos, json_encode($fs));
if (!$cab) terminar('id_menu como el POS');

$unidos = function () use ($mesa) {
	list(, $b) = pedir(BASE . '/Caja/detalleMesa?id_mesa=' . $mesa);
	$cabs = array(); $hijos = array();
	foreach (json($b)['lineas'] ?? array() as $l) {
		if (!empty($l['es_menu'])) $cabs[(int)$l['id_detalle']] = $l;
		elseif (!empty($l['es_detalle_menu'])) $hijos[] = $l;
	}
	$ok = count($cabs) > 0 && count($hijos) > 0;
	foreach ($hijos as $h) $ok = $ok && isset($cabs[(int)$h['menu_de']]);
	return array($ok, $cabs, $hijos);
};
list($ok) = $unidos();
revisar('la mesa muestra los platos unidos a su menú', $ok);

echo "Anular 1 de los 2 menús:\n";
list($c, , $b) = postJson(BASE . '/Caja/anularLineaMesa', array('id_mesa' => $mesa, 'id_detalle' => $cab['id'], 'cantidad' => 1, 'motivo' => 'Prueba automática', 'autorizacion' => $aut));
if ($c === 403 || ($c >= 400 && stripos($b, 'clave') !== false)) {
	echo "  (la empresa pide clave de administrador para anular: no se probó la copia. Dala con PRUEBA_CLAVE_ADMIN=...)\n";
} else {
	revisar('anular 1 menú (una parte)', $c === 200, "código $c: " . substr($b, 0, 200));
	$fs = $filas();
	$cabCopia = null; $platosCopia = array();
	foreach ($fs as $f) { if ($f['menu'] && $f['id'] !== $cab['id']) $cabCopia = $f; }
	foreach ($fs as $f) if ($f['plato'] && $cabCopia && $f['id_menu'] === $cabCopia['id']) $platosCopia[] = $f;
	revisar('la copia anulada del menú apunta a sí misma y sus platos a ella', $cabCopia && $cabCopia['id_menu'] === $cabCopia['id']
		&& count($platosCopia) === count($sel), json_encode($fs));
	list($ok) = $unidos();
	revisar('el menú que queda sigue con sus platos unidos', $ok);
}

echo "Pedido antiguo y migración:\n";
// Se deja el pedido como lo grababa la web antes: número del menú de la Carta + id_detalle_menu_web
sql("UPDATE detalle_cotizacion SET id_menu = $idMenuCarta, id_detalle_menu_web = NULL WHERE id_cotizacion = $cot AND es_menu IS TRUE AND esanulado IS NOT TRUE");
sql("UPDATE detalle_cotizacion SET id_menu = $idMenuCarta, id_detalle_menu_web = {$cab['id']} WHERE id_cotizacion = $cot AND es_detalle_menu IS TRUE AND esanulado IS NOT TRUE");
list($ok) = $unidos();
revisar('un pedido en la forma antigua se sigue mostrando con los platos unidos a su menú', $ok);
$version = uno("SELECT version FROM migrations_resto LIMIT 1");
sql("UPDATE migrations_resto SET version = 20261202150000");
entrar();
list(, $b) = pedir(BASE . '/Login/postLoginWarmup', array());
revisar('la migración vuelve a correr', strpos($b, '"ok":true') !== false, substr($b, 0, 200));
$fs = $filas();
$okMig = true;
foreach ($fs as $f) {
	if ($f['anulado']) continue;
	if ($f['menu']) $okMig = $okMig && $f['id_menu'] === $f['id'];
	if ($f['plato']) $okMig = $okMig && $f['id_menu'] === $cab['id'];
}
revisar('la migración pasó el pedido antiguo a la forma del POS (menú = su id, platos = id del menú)', $okMig, json_encode($fs));
revisar('la versión de migraciones quedó al día', uno("SELECT version FROM migrations_resto LIMIT 1") === $version);
list($ok) = $unidos();
revisar('y se sigue mostrando unido', $ok);

echo "Cobrar la mesa:\n";
$efectivo = null; $doc = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
$total = (int)uno("SELECT COALESCE(sum(total_bruto),0) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND vigente IS NOT FALSE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE");
list($c, $r, $b) = postJson(BASE . '/Caja/vender', array('id_mesa' => $mesa, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
	'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA AUTOMATICA', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(), 'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $total)), 'token' => bin2hex(random_bytes(16))));
revisar('se cobra la mesa con el menú', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 300));
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('la venta lleva el menú y sus platos', (int)uno("SELECT count(*) FROM detalle_venta WHERE id_venta = $idVenta AND (es_menu IS TRUE OR es_detalle_menu IS TRUE)") === 1 + count($sel));
terminar('id_menu como el POS');
