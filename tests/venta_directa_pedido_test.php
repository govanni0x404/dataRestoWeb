<?php
/**
 * Prueba del pedido de la venta directa (v1.59.0): al cobrar una venta directa queda también su pedido (cotizacion y
 * detalle_cotizacion), como el de una mesa, en la mesa de Configuraciones > "Mesa venta directa", ya pagado.
 * Revisa que:
 *  - el pedido apunte a la venta (id_venta, id_caja, pagado, venta_directa) y sus totales sean los de la venta;
 *  - cada línea de la venta tenga su línea en el pedido (producto, cantidad, monto), marcada como impresa;
 *  - la venta siga igual: venta_directa = true, id_mesa = 0, y apunte a su pedido (folio_cotizacion);
 *  - la mesa de venta directa no quede ocupada y el stock no se descuente dos veces (trigger f_manejo_stock_menu,
 *    Kardex de insumos solo con la salida de la venta);
 *  - la Cocina muestre la venta una sola vez.
 * Al final mide cuánto tarda el cobro (mediana de varias ventas), para compararlo con la versión anterior.
 *
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/venta_directa_pedido_test.php http://localhost:8002/index.php COPIA
 * ¡GRABA VENTAS! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba graba ventas. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/venta_directa_pedido_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas del pedido de la venta directa (omitida)\n"; exit(0); }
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
function verdad($v) { return $v === 't' || $v === 'true' || $v === '1'; }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Preparar (solo en la COPIA):\n";
sql("UPDATE caja_venta_espera SET estado = 'anulada' WHERE estado = 'espera'");
sql("UPDATE configuracion SET stock_al_enviar_comanda_web = false");
if (!caja()) {
	list(, $bb) = pedir(BASE . '/Caja/estado');
	$ap = json($bb);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
$caja = caja();
revisar('hay una caja abierta', is_array($caja));
$mesaDirecta = (int)uno('SELECT COALESCE(id_mesa_venta_directa, 0) FROM configuracion LIMIT 1');
revisar('la configuración tiene la mesa de venta directa', $mesaDirecta > 0, "id_mesa_venta_directa = $mesaDirecta");
$mesaAntes = sql("SELECT disponible, COALESCE(id_cotizacion, 0) FROM mesa WHERE id_mesa = $mesaDirecta");

list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$prods = array();
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock']) && empty($p['exento'])
		&& !isset($esp[(int)$p['id_producto']])) $prods[] = $p;
	if (count($prods) === 2) break;
}
$efectivo = null; $doc = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
revisar('hay dos productos simples, efectivo y un comprobante interno', count($prods) === 2 && $efectivo && $doc);
if (count($prods) < 2 || !$efectivo || !$doc) terminar('pedido de la venta directa');

function vender($prods, $doc, $efectivo, $descuento = 0)
{
	$detalle = array();
	$total = 0;
	foreach ($prods as $i => $p) {
		$cant = $i === 0 ? 2 : 1;
		$total += $p['precio'] * $cant;
		$detalle[] = array('id_producto' => (int)$p['id_producto'], 'cantidad' => $cant, 'agregados' => array(), 'nota' => $i === 0 ? 'SIN SAL' : '',
			'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null);
	}
	$t0 = microtime(true);
	$res = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => $descuento, 'propina' => 0, 'observacion' => 'PRUEBA PEDIDO DIRECTO', 'retira' => '', 'delivery' => null,
		'id_delivery' => 0, 'factura' => null, 'detalle' => $detalle,
		'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $total - $descuento)), 'token' => bin2hex(random_bytes(16))));
	$res[] = (microtime(true) - $t0) * 1000;
	return $res;
}

/** Mide 15 cobros directos (mediana); con SOLO_TIEMPO=1 en el entorno solo mide (sirve para la versión anterior). */
function medirCobro($prods, $doc, $efectivo, $idVenta)
{
	echo "Tiempo del cobro (venta directa):\n";
	$tiempos = array();
	for ($i = 0; $i < 15; $i++) {
		list($c, $r, , $ms) = vender($prods, $doc, $efectivo);
		if ($c === 200) $tiempos[] = $ms;
	}
	sort($tiempos);
	$med = $tiempos ? $tiempos[(int)floor(count($tiempos) / 2)] : 0;
	echo '  mediana ' . round($med) . ' ms (de ' . count($tiempos) . ' ventas; mínimo ' . round($tiempos[0] ?? 0) . ' ms, máximo ' . round(end($tiempos) ?: 0) . " ms)\n";
	revisar('las 15 ventas se registran', count($tiempos) === 15);
	if (getenv('SOLO_TIEMPO')) return;
	revisar('las 15 ventas tienen su pedido', (int)uno("SELECT count(*) FROM venta v WHERE v.id_venta > $idVenta AND v.venta_directa
		AND COALESCE(v.mensaje_pedido, '') LIKE 'PRUEBA PEDIDO DIRECTO%' AND EXISTS (SELECT 1 FROM cotizacion c WHERE c.id_venta = v.id_venta)") === 15);
}

if (getenv('SOLO_TIEMPO')) { medirCobro($prods, $doc, $efectivo, 0); terminar('tiempo del cobro'); }

echo "Venta directa (2 x {$prods[0]['nombre']} + 1 x {$prods[1]['nombre']}, con descuento de \$100):\n";
$cotAntes = (int)uno('SELECT count(*) FROM cotizacion');
$histAntes = (int)uno('SELECT count(*) FROM historial_pedido_stock');
$kardexDesde = (int)uno('SELECT COALESCE(max(id_movimiento), 0) FROM kardex_insumo_web');
list($c, $r, $bb) = vender($prods, $doc, $efectivo, 100);
$idVenta = (int)($r['id_venta'] ?? 0);
revisar('la venta se registra', $c === 200 && $idVenta > 0, "código $c: " . substr($bb, 0, 200));
if (!$idVenta) terminar('pedido de la venta directa');

$v = sql("SELECT venta_directa, COALESCE(id_mesa, 0), COALESCE(folio_cotizacion, 0), subtotal, descuento, total, neto, iva, id_caja, id_usuario FROM venta WHERE id_venta = $idVenta")[0];
revisar('la venta sigue siendo directa y sin mesa', verdad($v[0]) && (int)$v[1] === 0, json_encode($v));
$cot = sql("SELECT id_cotizacion, pagado, venta_directa, id_mesa, id_caja, subtotal, descuento, total, neto, iva, id_usuario, vigente, esanulado
	FROM cotizacion WHERE id_venta = $idVenta");
revisar('queda un pedido (cotizacion) de la venta', count($cot) === 1, json_encode($cot));
revisar('solo se creó ese pedido', (int)uno('SELECT count(*) FROM cotizacion') === $cotAntes + 1);
if (count($cot) !== 1) terminar('pedido de la venta directa');
$cot = $cot[0];
$idCot = (int)$cot[0];
revisar('el pedido queda pagado, vigente y como venta directa', verdad($cot[1]) && verdad($cot[2]) && verdad($cot[11]) && !verdad($cot[12]), json_encode($cot));
revisar('el pedido va en la mesa de venta directa', (int)$cot[3] === $mesaDirecta, "mesa {$cot[3]}");
revisar('el pedido es de la caja de la venta', (int)$cot[4] === (int)$v[8]);
revisar('el pedido es del usuario que cobró', (int)$cot[10] === (int)$v[9]);
revisar('los totales del pedido son los de la venta (subtotal, descuento, neto, IVA)',
	(int)$cot[5] === (int)$v[3] && (int)$cot[6] === (int)$v[4] && (int)$cot[8] === (int)$v[6] && (int)$cot[9] === (int)$v[7],
	'pedido ' . json_encode(array_slice($cot, 5, 5)) . ' venta ' . json_encode(array_slice($v, 3, 5)));
revisar('la venta apunta a su pedido (folio_cotizacion)', (int)$v[2] === $idCot, "folio_cotizacion {$v[2]}, pedido $idCot");

$lv = sql("SELECT id_producto, cantidad, total_bruto FROM detalle_venta WHERE id_venta = $idVenta ORDER BY id_detalle_venta");
$lc = sql("SELECT id_producto, cantidad, total_bruto FROM detalle_cotizacion WHERE id_cotizacion = $idCot ORDER BY id_detalle_cotizacion");
$norm = function ($f) { return array_map(function ($x) { return array((int)$x[0], (float)$x[1], (int)$x[2]); }, $f); };
revisar('cada línea de la venta está en el pedido (producto, cantidad y monto)', $norm($lv) === $norm($lc), json_encode($lv) . ' / ' . json_encode($lc));
revisar('las líneas del pedido quedan impresas y vigentes (no se vuelven a imprimir)',
	(int)uno("SELECT count(*) FROM detalle_cotizacion WHERE id_cotizacion = $idCot AND impreso IS TRUE AND vigente IS NOT FALSE") === count($lc));
revisar('la nota de la línea pasa al pedido', uno("SELECT mensaje FROM detalle_cotizacion WHERE id_cotizacion = $idCot ORDER BY id_detalle_cotizacion LIMIT 1") === 'SIN SAL');

echo "Sin efectos dobles:\n";
revisar('la mesa de venta directa no queda ocupada', sql("SELECT disponible, COALESCE(id_cotizacion, 0) FROM mesa WHERE id_mesa = $mesaDirecta") === $mesaAntes);
revisar('el trigger de stock del pedido no descontó nada (historial_pedido_stock)', (int)uno('SELECT count(*) FROM historial_pedido_stock') === $histAntes);
revisar('el Kardex de insumos solo tiene la salida de la venta (nada del pedido)',
	(int)uno("SELECT count(*) FROM kardex_insumo_web WHERE id_movimiento > $kardexDesde AND NOT (origen = 'venta' AND referencia = $idVenta)") === 0);
list($cc, $b) = pedir(BASE . '/Cocina/pendientes');
$coc = json($b);
// Cada comanda de la Cocina tiene su clave: "v:N° venta:hora" (venta directa) o "c:N° pedido:hora" (mesa o delivery)
$deVenta = 0; $dePedido = 0;
foreach ($coc['comandas'] ?? array() as $cm) {
	if (strpos((string)($cm['clave'] ?? ''), "v:$idVenta:") === 0) $deVenta++;
	if (strpos((string)($cm['clave'] ?? ''), "c:$idCot:") === 0) $dePedido++;
}
revisar('la Cocina muestra la venta una sola vez (no también como pedido de mesa)', $cc === 200 && $deVenta === 1 && $dePedido === 0, "código $cc, venta $deVenta, pedido $dePedido: " . substr($b, 0, 200));

echo "Mesa normal (sigue igual):\n";
$libre = (int)uno("SELECT id_mesa FROM mesa WHERE vigente IS NOT FALSE AND disponible IS TRUE AND COALESCE(id_cotizacion, 0) = 0
	AND COALESCE(bloqueo_caja, false) = false AND COALESCE(bloqueo_pedido, false) = false AND id_mesa <> $mesaDirecta
	AND NOT EXISTS (SELECT 1 FROM cotizacion c WHERE c.id_mesa = mesa.id_mesa AND c.pagado IS NOT TRUE AND c.esanulado IS NOT TRUE AND c.vigente IS NOT FALSE)
	ORDER BY id_mesa LIMIT 1");
if ($libre) {
	list($c1, , $b1) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $libre, 'id_lprecio' => 1, 'detalle' => array(array('id_producto' => (int)$prods[1]['id_producto'],
		'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null))));
	$cotMesa = (int)uno("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $libre AND pagado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
	$antes = (int)uno('SELECT count(*) FROM cotizacion');
	list($c2, $r2, $b2) = postJson(BASE . '/Caja/vender', array('id_mesa' => $libre, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
		'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => '', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
		'detalle' => null, 'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prods[1]['precio'])), 'token' => bin2hex(random_bytes(16))));
	$idVm = (int)($r2['id_venta'] ?? 0);
	revisar('se cobra una mesa normal', $c1 === 200 && $c2 === 200 && $idVm > 0, "envío $c1 " . substr($b1, 0, 120) . " / cobro $c2 " . substr($b2, 0, 160));
	revisar('el cobro de la mesa no crea otro pedido (usa el de la mesa)', (int)uno('SELECT count(*) FROM cotizacion') === $antes
		&& (int)uno("SELECT COALESCE(folio_cotizacion, 0) FROM venta WHERE id_venta = $idVm") === $cotMesa);
} else {
	echo "  (no hay una mesa libre en la copia: se omite)\n";
}

medirCobro($prods, $doc, $efectivo, $idVenta);

terminar('pedido de la venta directa');
