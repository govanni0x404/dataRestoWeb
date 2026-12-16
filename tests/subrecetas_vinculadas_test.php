<?php
/**
 * Prueba de la v1.104.0 (pedido del usuario: "que en la receta se cargue como una línea de subreceta solamente, así si
 * cambio un insumo de la subreceta, al grabar la edición las recetas se actualizan automáticamente"; "quiero que estén
 * las 2 opciones"):
 *  - la casilla «Actualizar las recetas que la usan» (subreceta_web.vinculada); sin marcar, como antes (se copian);
 *  - la receta guarda la vinculada como UNA línea con porciones y por detrás sus insumos (para stock, costo y el POS);
 *  - al grabar la subreceta se actualizan todas las recetas que la usan (insumos y costo) y lo avisa;
 *  - una comanda ya enviada devuelve al anular lo que se descontó, aunque después cambie la subreceta;
 *  - la venta descuenta los insumos de la subreceta con la cantidad nueva;
 *  - al apagar la casilla las recetas se quedan con los insumos que tenían, como líneas normales, y ya no cambian;
 *  - una subreceta sin la casilla no entra como línea.
 *
 * ¡CREA INSUMOS, SUBRECETAS, RECETAS, STOCK, UNA COMANDA Y UNA VENTA! Solo con una COPIA de la base y PRUEBA_PSQL:
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/subrecetas_vinculadas_test.php http://localhost:8002/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba crea insumos, subrecetas, recetas y ventas. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"psql ... -d copia\" php tests/subrecetas_vinculadas_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de subrecetas vinculadas (omitida)\n"; exit(0); }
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
function cerca($a, $b) { return abs((float)$a - (float)$b) < 0.0001; }
entrar();
pedir(BASE . '/Login/postLoginWarmup', array());
$autorizacion = autorizacion_admin() ?: null;
$sufijo = substr((string)time(), -6);

echo "Base:\n";
revisar('existe subreceta_web.vinculada (migración 20261221100000)', uno("SELECT count(*) FROM information_schema.columns
	WHERE table_name = 'subreceta_web' AND column_name = 'vinculada'") === '1');

echo "Insumos ficticios:\n";
list(, $b) = pedir(BASE . '/Umedida/equivalencias');
$un = 1;
foreach ((array)json($b) as $u) if ($u['tipo'] === 'unidad') { $un = (int)$u['id_umedida']; break; }
list(, $b) = pedir(BASE . '/Insumos/llenarCboGrupoInsumo', array());
$grupo = (int)(json($b)[0]['id_grupo_insumo'] ?? 0);
function insumoNuevo($nombre, $codigo, $costo)
{
	$d = array('id_insumo' => 0, 'cbarra' => $codigo . $GLOBALS['sufijo'], 'nombre_insumo' => $nombre . ' ' . $GLOBALS['sufijo'], 'id_grupo_insumo' => $GLOBALS['grupo'],
		'id_impto_iva' => 1, 'id_impto_adicional' => 0, 'umedida_inventario' => 1, 'id_umedida_inventario' => $GLOBALS['un'], 'umedida_receta' => 1,
		'id_umedida_receta' => $GLOBALS['un'], 'costo_neto_ppp' => $costo, 'costo_bruto_ppp' => round($costo * 1.19), 'precio_ucompra' => 0, 'observaciones' => '', 'inv_cierre' => 0);
	list(, $b) = pedir(BASE . '/Insumos/grabarInsumo', array('prod' => $d));
	return (int)(json($b)['id_insumo'] ?? 0);
}
$A = insumoNuevo('TOMATE SUBRECETA DEMO', 'SVA', 100);
$B = insumoNuevo('ACEITE SUBRECETA DEMO', 'SVB', 50);
$D = insumoNuevo('AJO SUBRECETA DEMO', 'SVD', 10);
revisar('se crean 3 insumos ($100, $50 y $10 la unidad)', $A > 0 && $B > 0 && $D > 0);
if (!$A || !$B || !$D) terminar('subrecetas vinculadas');

function guardarSub($id, $nombre, $rinde, $vinculada, $insumos)
{
	$post = array('id_subreceta' => $id, 'nombre' => $nombre, 'rendimiento' => $rinde, 'preparacion' => '', 'id_insumo' => array_keys($insumos), 'cantidad' => array_values($insumos));
	if ($vinculada) $post['vinculada'] = '1';
	list($c, $b) = pedir(BASE . '/Subrecetas/guardar', $post);
	return array($c, json($b), $b);
}
function lineas($idReceta)
{
	$r = array();
	foreach (sql("SELECT id_insumo, COALESCE(id_subreceta_web, 0), cantidad FROM detalle_receta WHERE id_receta = $idReceta AND vigente = true ORDER BY id_insumo, COALESCE(id_subreceta_web, 0), cantidad") as $f) {
		$r[] = array((int)$f[0], (int)$f[1], (float)$f[2]);
	}
	return $r;
}
function costo($idReceta) { return (float)uno("SELECT costo_insumos FROM receta WHERE id_receta = $idReceta"); }

echo "Subrecetas:\n";
list($c, $r, $b) = guardarSub(0, 'SALSA VINCULADA DEMO ' . $sufijo, 2, true, array($A => 4, $B => 2));
$S = (int)($r['id_subreceta'] ?? 0);
revisar('se guarda la subreceta con la casilla marcada (4 tomates y 2 aceites, rinde 2 porciones)', $c === 200 && $S > 0, substr($b, 0, 200));
revisar('queda vinculada en la base', uno("SELECT vinculada FROM subreceta_web WHERE id_subreceta = $S") === 't');
list($c, $r, $b) = guardarSub(0, 'SALSA COPIADA DEMO ' . $sufijo, 1, false, array($A => 2));
$C = (int)($r['id_subreceta'] ?? 0);
revisar('sin la casilla queda como antes (no vinculada)', $C > 0 && uno("SELECT vinculada FROM subreceta_web WHERE id_subreceta = $C") === 'f');
list(, $b) = pedir(BASE . '/Subrecetas/listado');
$lista = array();
foreach ((json($b)['data'] ?? array()) as $f) $lista[(int)$f['id_subreceta']] = $f;
revisar('el listado dice cuál se actualiza sola', !empty($lista[$S]['vinculada']) && isset($lista[$C]) && empty($lista[$C]['vinculada']));
list(, $b) = pedir(BASE . '/Subrecetas/catalogo');
$cat = array();
foreach ((json($b)['subrecetas'] ?? array()) as $f) $cat[(int)$f['id_subreceta']] = $f;
revisar('el catálogo de la receta trae la marca y el costo por porción ($250)', !empty($cat[$S]['vinculada']) && empty($cat[$C]['vinculada'])
	&& cerca($cat[$S]['costo_porcion'] ?? 0, 250), json_encode($cat[$S] ?? null));
list(, $b) = pedir(BASE . '/Subrecetas?id=' . $S, null, true, array('Accept: application/json'));
$ficha = json($b);
revisar('al abrir la subreceta viene marcada y usada en 0 recetas', !empty($ficha['vinculada']) && (int)($ficha['recetas'] ?? -1) === 0, substr($b, 0, 200));

echo "Recetas con la subreceta en una línea:\n";
list(, $b) = pedir(BASE . '/Recetas/llenarFamiliaReceta', array());
$fam = (int)(json($b)[0]['id_familia_receta'] ?? 0);
list(, $b) = pedir(BASE . '/Recetas/llenarSeccionReceta', array());
$sec = (int)(json($b)[0]['id_seccion'] ?? 0);
function grabarReceta($id, $nombre, $directos, $subrecetas)
{
	$det = array();
	foreach ($directos as $idInsumo => $cant) $det[] = array('id_detalle_receta' => 0, 'id_insumo' => $idInsumo, 'cantidad' => $cant, 'costo_pp' => 1, 'costo_total' => 1, 'es_receta' => 'NO');
	$sub = array();
	foreach ($subrecetas as $idSub => $porciones) $sub[] = array('id_subreceta' => $idSub, 'porciones' => (string)$porciones);
	list($c, $b) = pedir(BASE . '/Recetas/grabarReceta', array(
		'prod' => array('id_receta' => $id, 'nombre_receta' => $nombre, 'rendimiento' => 1, 'precio_venta' => 5950, 'id_umedida' => $GLOBALS['un'],
			'id_familia_receta' => $GLOBALS['fam'], 'id_seccion' => $GLOBALS['sec'], 'preparacion' => ''),
		'detalleReceta' => $det, 'reemplazar_insumos' => '1', 'subrecetas' => json_encode($sub)));
	return array($c, json($b), $b);
}
list(, $r, $b) = grabarReceta(0, 'PIZZA DEMO ' . $sufijo, array($B => 1), array($S => 1.5));
$R1 = (int)($r['id_receta'] ?? 0);
revisar('receta 1: 1 aceite suelto + 1,5 porciones de la salsa', ($r['status'] ?? '') === 'success' && $R1 > 0, substr($b, 0, 200));
list(, $r, $b) = grabarReceta(0, 'PASTA DEMO ' . $sufijo, array(), array($S => 1));
$R2 = (int)($r['id_receta'] ?? 0);
revisar('receta 2: solo 1 porción de la salsa (sin insumos sueltos)', ($r['status'] ?? '') === 'success' && $R2 > 0, substr($b, 0, 200));
if (!$R1 || !$R2) terminar('subrecetas vinculadas');
list(, $b) = pedir(BASE . '/Recetas/getInsumosReceta', array('id_receta' => $R1, 'editor' => '1'));
$ed = json($b);
$sueltos = array_map(function ($l) { return (int)$l['id_insumo']; }, $ed['insumos'] ?? array());
revisar('al abrir la receta 1 se ve el aceite suelto y la salsa en UNA línea (1,5 porciones)', $sueltos === array($B)
	&& count($ed['subrecetas'] ?? array()) === 1 && (int)$ed['subrecetas'][0]['id_subreceta'] === $S && cerca($ed['subrecetas'][0]['porciones'], 1.5), substr($b, 0, 300));
revisar('por detrás la receta 1 lleva 1 aceite suelto, 3 tomates y 1,5 aceites de la salsa',
	lineas($R1) === array(array($A, $S, 3.0), array($B, 0, 1.0), array($B, $S, 1.5)), json_encode(lineas($R1)));
revisar('costo de la receta 1: $50 + $300 + $75 = $425', cerca(costo($R1), 425), (string)costo($R1));
revisar('costo de la receta 2: $250', cerca(costo($R2), 250), (string)costo($R2));
list(, $r, $b) = grabarReceta(0, 'NO DEBE GRABARSE ' . $sufijo, array($B => 1), array($C => 1));
revisar('una subreceta sin la casilla no entra como línea (lo avisa)', ($r['status'] ?? '') === 'error' && strpos($r['message'] ?? '', 'ya no se actualiza sola') !== false, substr($b, 0, 200));

echo "Producto, stock y comanda:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$catCaja = json($b);
$esp = array();
foreach (array_merge($catCaja['menus'] ?? array(), $catCaja['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$prod = null;
foreach ($catCaja['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
}
$efectivo = null; $doc = null;
foreach ($catCaja['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($catCaja['documentos'] ?? array() as $dd) if (empty($dd['electronico']) && empty($dd['requiere_cliente']) && !empty($dd['habilitado'])) { $doc = $dd; break; }
revisar('hay un producto simple, efectivo y un documento', $prod && $efectivo && $doc);
if (!$prod || !$efectivo || !$doc) terminar('subrecetas vinculadas');
$idProd = (int)$prod['id_producto'];
$recetaAntes = uno("SELECT COALESCE(id_receta, 0) FROM producto WHERE id_producto = $idProd");
$segunAntes = uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'producto' AND column_name = 'venta_segun_stock'") === '1'
	? uno("SELECT COALESCE(venta_segun_stock, false) FROM producto WHERE id_producto = $idProd") : null;
sql("UPDATE producto SET id_receta = $R1 WHERE id_producto = $idProd");
if ($segunAntes !== null) sql("UPDATE producto SET venta_segun_stock = false WHERE id_producto = $idProd");
register_shutdown_function(function () use ($idProd, $recetaAntes, $segunAntes) {
	sql("UPDATE producto SET id_receta = NULLIF($recetaAntes, 0) WHERE id_producto = $idProd");
	if ($segunAntes !== null) sql("UPDATE producto SET venta_segun_stock = " . ($segunAntes === 't' ? 'true' : 'false') . " WHERE id_producto = $idProd");
});
echo "  (producto {$prod['nombre']} con la receta 1 mientras dura la prueba)\n";
// 100 de cada insumo en cada bodega
list(, $b) = pedir(BASE . '/Bodegas/ListadoDeBodegas', array());
foreach ((json($b)['aaData'] ?? array()) as $bo) {
	list(, $b2) = pedir(BASE . '/EntradaBodega/grabarEntradaBodega', array('el_json' => json_encode(array('id_bodega' => (int)$bo['id_bodega'], 'fecha' => date('Y-m-d'), 'observaciones' => 'Prueba subrecetas'))));
	$es = (int)(json($b2)[0]['id_esbodega'] ?? 0);
	pedir(BASE . '/EntradaBodega/grabarDetalleEntradaBodega', array('id' => $es, 'id_bodega_stock' => (int)$bo['id_bodega'],
		'detalle' => array(array('id_insumo' => $A, 'cantidad' => 100), array('id_insumo' => $B, 'cantidad' => 100), array('id_insumo' => $D, 'cantidad' => 100))));
}
function stock($id) { return round((float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $id"), 6); }
revisar('hay stock de los insumos', stock($A) >= 100 && stock($B) >= 100 && stock($D) >= 100);
$mesa = 0;
list(, $b) = pedir(BASE . '/Caja/mesas');
foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) { $mesa = (int)$m['id_mesa']; break; }
revisar('hay una mesa libre', $mesa > 0);
$a0 = stock($A);
list($c, , $b) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '',
	'detalle' => array(array('id_producto' => $idProd, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('se envía la comanda', $c === 200, "código $c: " . substr($b, 0, 200));
revisar('al enviar salen 3 tomates (1,5 porciones x 2)', cerca($a0 - stock($A), 3), "antes $a0, después " . stock($A));

echo "Cambiar la subreceta actualiza las recetas:\n";
list($c, $r, $b) = guardarSub($S, 'SALSA VINCULADA DEMO ' . $sufijo, 2, true, array($A => 6, $B => 2, $D => 4));
revisar('al guardar avisa: «Se actualizaron 2 recetas»', $c === 200 && (int)($r['actualizadas'] ?? 0) === 2 && strpos($r['mensaje'] ?? '', 'Se actualizaron 2 recetas') !== false, substr($b, 0, 300));
revisar('la receta 1 tiene ahora 4,5 tomates, 1,5 aceites y 3 ajos de la salsa (el aceite suelto no cambia)',
	lineas($R1) === array(array($A, $S, 4.5), array($B, 0, 1.0), array($B, $S, 1.5), array($D, $S, 3.0)), json_encode(lineas($R1)));
revisar('costo de la receta 1: $50 + $450 + $75 + $30 = $605', cerca(costo($R1), 605), (string)costo($R1));
revisar('la receta 2 también: 3 tomates, 1 aceite y 2 ajos = $370', cerca(costo($R2), 370) && count(lineas($R2)) === 3, json_encode(lineas($R2)) . ' ' . costo($R2));
list($c, , $b) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $mesa, 'motivo' => 'Prueba automática', 'autorizacion' => $autorizacion));
revisar('anular la comanda enviada antes del cambio devuelve los 3 tomates que salieron (no 4,5)', $c === 200 && cerca(stock($A), $a0), "código $c, stock " . stock($A) . " (antes $a0)");
$a1 = stock($A); $b1 = stock($B); $d1 = stock($D);
list($c, $rv, $b) = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
	'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA AUTOMATICA', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => $idProd, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16))));
revisar('venta directa del producto', $c === 200 && !empty($rv['id_venta']), "código $c: " . substr($b, 0, 200));
revisar('la venta descuenta con la subreceta nueva: 4,5 tomates, 2,5 aceites y 3 ajos',
	cerca($a1 - stock($A), 4.5) && cerca($b1 - stock($B), 2.5) && cerca($d1 - stock($D), 3), json_encode(array($a1 - stock($A), $b1 - stock($B), $d1 - stock($D))));

echo "Apagar la casilla:\n";
list(, $b) = pedir(BASE . '/Subrecetas?id=' . $S, null, true, array('Accept: application/json'));
revisar('la subreceta dice que la usan 2 recetas', (int)(json($b)['recetas'] ?? 0) === 2);
$antes1 = lineas($R1);
list($c, $r, $b) = guardarSub($S, 'SALSA VINCULADA DEMO ' . $sufijo, 2, false, array($A => 20, $B => 2));
revisar('al apagarla avisa que 2 recetas quedaron con los insumos copiados', $c === 200 && (int)($r['desvinculadas'] ?? 0) === 2
	&& strpos($r['mensaje'] ?? '', '2 recetas quedaron con los insumos copiados') !== false, substr($b, 0, 300));
$sinSub = function ($ls) { $r = array_map(function ($l) { return array($l[0], $l[2]); }, $ls); sort($r); return $r; };
revisar('la receta 1 se queda con los mismos insumos que tenía (ahora sueltos)', $sinSub(lineas($R1)) === $sinSub($antes1) && !array_filter(lineas($R1), function ($l) { return $l[1] !== 0; }), json_encode(lineas($R1)));
revisar('y su costo no cambia ($605)', cerca(costo($R1), 605), (string)costo($R1));
revisar('ya no quedan recetas enlazadas a la subreceta', uno("SELECT count(*) FROM receta_subreceta_web WHERE id_subreceta = $S") === '0');
list(, $b) = pedir(BASE . '/Recetas/getInsumosReceta', array('id_receta' => $R1, 'editor' => '1'));
$ed = json($b);
revisar('al abrir la receta 1 ya no hay línea de subreceta; están sus insumos', empty($ed['subrecetas']) && count($ed['insumos'] ?? array()) === 4, substr($b, 0, 200));
list($c, $r, $b) = guardarSub($S, 'SALSA VINCULADA DEMO ' . $sufijo, 2, false, array($A => 30, $B => 2));
revisar('si se cambia otra vez, las recetas ya no cambian', $c === 200 && (int)($r['actualizadas'] ?? -1) === 0 && cerca(costo($R1), 605), substr($b, 0, 200));

echo "Quitar la línea de la receta:\n";
list($c, $r, $b) = guardarSub($S, 'SALSA VINCULADA DEMO ' . $sufijo, 2, true, array($A => 4, $B => 2));
list(, $r, $b) = grabarReceta($R2, 'PASTA DEMO ' . $sufijo, array(), array($S => 2));
revisar('con la casilla de nuevo, la receta 2 vuelve a usarla (2 porciones = $500)', ($r['status'] ?? '') === 'success' && cerca(costo($R2), 500), substr($b, 0, 200) . ' ' . costo($R2));
list(, $r, $b) = grabarReceta($R2, 'PASTA DEMO ' . $sufijo, array($D => 1), array());
revisar('al quitar la línea de la receta, quedan solo sus insumos sueltos ($10)', ($r['status'] ?? '') === 'success' && lineas($R2) === array(array($D, 0, 1.0)) && cerca(costo($R2), 10),
	json_encode(lineas($R2)));

echo "Validaciones de la receta:\n";
list(, $r, $b) = grabarReceta(0, 'NO DEBE GRABARSE 2 ' . $sufijo, array(), array($S => 0));
revisar('0 porciones se rechaza', ($r['status'] ?? '') === 'error' && strpos($r['message'] ?? '', 'mayor que 0') !== false, substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/Recetas/grabarReceta', array(
	'prod' => array('id_receta' => 0, 'nombre_receta' => 'NO DEBE GRABARSE 3 ' . $sufijo, 'rendimiento' => 1, 'precio_venta' => 5950, 'id_umedida' => $un,
		'id_familia_receta' => $fam, 'id_seccion' => $sec, 'preparacion' => ''),
	'reemplazar_insumos' => '1', 'subrecetas' => json_encode(array(array('id_subreceta' => $S, 'porciones' => '1'), array('id_subreceta' => $S, 'porciones' => '2')))));
revisar('la misma subreceta dos veces se rechaza', (json($b)['status'] ?? '') === 'error' && strpos(json($b)['message'] ?? '', 'una sola vez') !== false, substr($b, 0, 200));
list(, $r, $b) = grabarReceta(0, 'NO DEBE GRABARSE 4 ' . $sufijo, array(), array());
revisar('una receta sin insumos ni subrecetas se rechaza', ($r['status'] ?? '') === 'error', substr($b, 0, 200));
revisar('ninguna de las recetas rechazadas quedó grabada', uno("SELECT count(*) FROM receta WHERE nombre_receta LIKE 'NO DEBE GRABARSE%$sufijo'") === '0');

echo "Dos subrecetas en una receta:\n";
list($c, $r, $b) = guardarSub(0, 'MASA VINCULADA DEMO ' . $sufijo, 4, true, array($D => 8));
$S2 = (int)($r['id_subreceta'] ?? 0);
revisar('se guarda otra subreceta marcada (8 ajos, rinde 4: 2 por porción)', $S2 > 0, substr($b, 0, 200));
list(, $r, $b) = grabarReceta(0, 'CALZONE DEMO ' . $sufijo, array($A => 1), array($S => 1, $S2 => 2));
$R3 = (int)($r['id_receta'] ?? 0);
revisar('receta 3: 1 tomate suelto + 1 porción de salsa + 2 de masa', $R3 > 0, substr($b, 0, 200));
revisar('por detrás: 1 tomate suelto, 2 tomates y 1 aceite de la salsa, 4 ajos de la masa',
	lineas($R3) === array(array($A, 0, 1.0), array($A, $S, 2.0), array($B, $S, 1.0), array($D, $S2, 4.0)), json_encode(lineas($R3)));
revisar('costo $100 + $200 + $50 + $40 = $390', cerca(costo($R3), 390), (string)costo($R3));
list(, $b) = pedir(BASE . '/Recetas/getInsumosReceta', array('id_receta' => $R3, 'editor' => '1'));
$ed = json($b);
revisar('al abrirla: 1 insumo suelto y 2 líneas de subreceta', count($ed['insumos'] ?? array()) === 1 && count($ed['subrecetas'] ?? array()) === 2, substr($b, 0, 200));
list($c, $r, $b) = guardarSub($S2, 'MASA VINCULADA DEMO ' . $sufijo, 4, true, array($D => 12));
revisar('cambiar la masa actualiza solo 1 receta', (int)($r['actualizadas'] ?? 0) === 1 && strpos($r['mensaje'] ?? '', 'Se actualizó 1 receta') !== false, substr($b, 0, 200));
revisar('en la receta 3 cambian solo los ajos de la masa (6); la salsa queda igual',
	lineas($R3) === array(array($A, 0, 1.0), array($A, $S, 2.0), array($B, $S, 1.0), array($D, $S2, 6.0)) && cerca(costo($R3), 410), json_encode(lineas($R3)) . ' ' . costo($R3));

echo "El costo de un insumo cambia (por ejemplo, por una compra):\n";
sql("UPDATE insumo SET costo_neto_ppp = 200 WHERE id_insumo = $D");
list(, $b) = pedir(BASE . '/Subrecetas/catalogo');
$m = null;
foreach ((json($b)['subrecetas'] ?? array()) as $f) if ((int)$f['id_subreceta'] === $S2) $m = $f;
revisar('la subreceta muestra su costo nuevo por porción (3 ajos x $200 = $600)', $m && cerca($m['costo_porcion'], 600), json_encode($m));
list($c, $r, $b) = guardarSub($S2, 'MASA VINCULADA DEMO ' . $sufijo, 4, true, array($D => 12));
revisar('al guardarla, la receta 3 toma el costo nuevo ($100 + $200 + $50 + 6 x $200 = $1.550)', cerca(costo($R3), 1550), (string)costo($R3));
list(, $b) = pedir(BASE . '/Recetas/listadoRecetas');
$fila = null;
foreach ((json($b)['aaData'] ?? array()) as $x) if ((int)$x['id_receta'] === $R3) $fila = $x;
revisar('el listado de recetas muestra ese costo', $fila && cerca($fila['costo_insumos'], 1550), json_encode($fila ? $fila['costo_insumos'] : null));

echo "Subreceta copiada (como siempre):\n";
// La pantalla copia sus insumos como líneas normales (1 porción de la copiada = 2 tomates)
list(, $r, $b) = grabarReceta(0, 'ENSALADA DEMO ' . $sufijo, array($A => 2), array());
$R4 = (int)($r['id_receta'] ?? 0);
revisar('receta 4 con los insumos copiados de la subreceta sin casilla', $R4 > 0 && lineas($R4) === array(array($A, 0, 2.0)), json_encode(lineas($R4)));
list($c, $r, $b) = guardarSub($C, 'SALSA COPIADA DEMO ' . $sufijo, 1, false, array($A => 5));
revisar('cambiar la subreceta copiada no toca ninguna receta', $c === 200 && (int)($r['actualizadas'] ?? -1) === 0 && ($r['mensaje'] ?? '') === 'Subreceta guardada.'
	&& lineas($R4) === array(array($A, 0, 2.0)), substr($b, 0, 200));

echo "Contador de líneas atrasado (el POS crea líneas con número propio):\n";
$atrasar = function () {
	$seq = uno("SELECT COALESCE(pg_get_serial_sequence('public.detalle_receta', 'id_detalle_receta'), 'detalle_receta_id_detalle_receta_seq')");
	sql("SELECT setval('$seq', 1)");
	return (int)uno("SELECT max(id_detalle_receta) FROM detalle_receta") > 2;
};
revisar('el contador queda atrás del número más alto', $atrasar());
list(, $r, $b) = grabarReceta(0, 'LASAÑA DEMO ' . $sufijo, array($B => 1), array($S => 1));
revisar('igual se graba una receta con insumos y subreceta', ($r['status'] ?? '') === 'success' && (int)($r['id_receta'] ?? 0) > 0, substr($b, 0, 200));
$atrasar();
list($c, $r, $b) = guardarSub($S, 'SALSA VINCULADA DEMO ' . $sufijo, 2, true, array($A => 4, $B => 4));
revisar('e igual se guarda la subreceta y actualiza sus recetas', $c === 200 && (int)($r['actualizadas'] ?? 0) >= 2, substr($b, 0, 200));
terminar('subrecetas vinculadas');
