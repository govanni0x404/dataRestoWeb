<?php
/**
 * 05-12-2026 (combos, agrandar y bebidas, como rossipizzeria.cl/pedir): tamaños, topes y mínimos de agregados por
 * categoría en cada producto, y menús/promos y tamaños en el tótem (ApiTotem con capacidades=opciones).
 *
 * ¡CAMBIA LA CARTA, VENDE Y CREA UN TÓTEM! Úsala SOLO en una COPIA de prueba de la base:
 *   1) web apuntando a la copia:   MIPDV_DB_LOCALHOST_PORT=5440 php -S localhost:8002 router.php
 *   2) en otra consola:            php tests/combos_tamanos_test.php http://localhost:8002/index.php COPIA
 * La base de la copia se lee de RESTO_DEV_BASE y MIPDV_DB_LOCALHOST_* (del entorno o del .env.php, como la web).
 * Usa los productos de la pizzería de prueba (PIZZA CARNE - MEDIANA / FAMILIAR, BEBIDA LATA...) y
 * RESTO_INTEGRACION_SECRET de prueba en el servidor para vincular el tótem.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba cambia la carta, vende y crea un tótem. Córrela solo contra una COPIA de la base:\n"
		. "  php tests/combos_tamanos_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}

// ---- base de la copia (para preparar los datos) ----
foreach (@file(dirname(__DIR__) . '/.env.php', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array() as $lin) {
	if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $lin, $m) && getenv($m[1]) === false) putenv($m[1] . '=' . trim($m[2], " \t\"'"));
}
$pg = @pg_connect(sprintf("host=%s port=%s dbname=%s user=%s password=%s", getenv('MIPDV_DB_LOCALHOST_HOSTNAME') ?: '127.0.0.1',
	getenv('MIPDV_DB_LOCALHOST_PORT') ?: '5432', getenv('RESTO_DEV_BASE') ?: 'dataRestoWeb', getenv('MIPDV_DB_LOCALHOST_USERNAME') ?: 'postgres',
	getenv('MIPDV_DB_LOCALHOST_PASSWORD') ?: ''));
if (!$pg) { echo "No pude conectarme a la base de la copia (RESTO_DEV_BASE / MIPDV_DB_LOCALHOST_*)\n"; exit(1); }
function sql($q, $p = array())
{
	$r = pg_query_params($GLOBALS['pg'], $q, $p);
	if ($r === false) { echo "SQL: " . pg_last_error($GLOBALS['pg']) . "\n$q\n"; exit(1); }
	return pg_fetch_all($r) ?: array();
}
function uno($q, $p = array()) { $r = sql($q, $p); return $r ? reset($r[0]) : null; }
function idProducto($nombre) { return (int)uno('SELECT id_producto FROM producto WHERE nombre_producto = $1 AND vigente IS TRUE ORDER BY id_producto LIMIT 1', array($nombre)); }
function postJson($url, $datos, $cab = array())
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array_merge(array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token']), $cab)));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
function api($metodo, $ruta, $clave, $datos = null)
{
	$ch = curl_init(BASE . '/ApiTotem/' . $ruta);
	$o = array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Resto-Key: ' . $clave));
	if ($metodo === 'POST') { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = json_encode($datos); }
	curl_setopt_array($ch, $o);
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}

entrar();
list($c, $b) = pedir(BASE . '/Login/postLoginWarmup', array());
$actualizada = $c === 200 && uno("SELECT to_regclass('public.variante_grupo_web') IS NOT NULL") === 't';
revisar('la copia se actualiza antes de preparar la carta', $actualizada, "código $c: $b");
if (!$actualizada) terminar('combos y tamaños');

$mediana = idProducto('PIZZA CARNE - MEDIANA');
$familiar = idProducto('PIZZA CARNE - FAMILIAR');
$pollo = idProducto('PIZZA POLLO - MEDIANA');
$lata = idProducto('BEBIDA LATA');
$vidrio = idProducto('BEBIDA VIDRIO 350CC');
$litro = idProducto('BEBIDA 15 L');
$salame = idProducto('SALAME');
$chorizo = idProducto('CHORIZO ANGUS');
$cebolla = idProducto('CEBOLLA MORADA');
if (!$mediana || !$familiar || !$pollo || !$lata || !$vidrio || !$litro || !$salame || !$chorizo || !$cebolla) {
	echo "Faltan los productos de la pizzería de prueba (PIZZA CARNE - MEDIANA, BEBIDA LATA, SALAME...)\n";
	exit(1);
}
$lista = (int)uno('SELECT id_lpreciopublico FROM configuracion LIMIT 1');
$precio = function ($id) use ($lista) { return (int)uno('SELECT COALESCE(NULLIF((SELECT total FROM detalle_lprecio WHERE id_producto = $1 AND id_lprecio = $2 LIMIT 1), 0), precio_bruto) FROM producto WHERE id_producto = $1', array($id, $lista)); };

echo "Preparar la carta (categorías de agregados, agregados y un menú):\n";
sql("UPDATE categoria_agregado_web SET eliminado = true, vigente = false WHERE nombre IN ('PRUEBA CARNES', 'PRUEBA BEBIDA')");
$catCarnes = (int)uno("INSERT INTO categoria_agregado_web (nombre, orden) VALUES ('PRUEBA CARNES', 1) RETURNING id_categoria_agregado");
$catBebida = (int)uno("INSERT INTO categoria_agregado_web (nombre, orden) VALUES ('PRUEBA BEBIDA', 2) RETURNING id_categoria_agregado");
sql('UPDATE producto SET id_categoria_agregado_web = $1 WHERE id_producto IN ($2, $3)', array($catCarnes, $salame, $chorizo));
sql('UPDATE producto SET id_categoria_agregado_web = $1 WHERE id_producto = $2', array($catBebida, $lata));
foreach (array($mediana, $familiar) as $m) {
	if (!uno('SELECT 1 FROM agregados WHERE id_producto_maestro = $1 AND id_producto = $2 AND eliminado IS NOT TRUE', array($m, $lata))) {
		sql('INSERT INTO agregados (id_producto, cantidad, vigente, id_producto_maestro, valor) VALUES ($1, 1, true, $2, 1500)', array($lata, $m));
	}
	sql('UPDATE agregados SET valor = 1500, vigente = true WHERE id_producto_maestro = $1 AND id_producto = $2', array($m, $lata));
	sql('UPDATE producto SET varios_agregados_web = true, con_agregado = false, max_agregados_web = NULL, extras_web = false WHERE id_producto = $1', array($m));
}
$agDe = function ($maestro, $prod) { return (int)uno('SELECT id_agregado FROM agregados WHERE id_producto_maestro = $1 AND id_producto = $2 AND eliminado IS NOT TRUE AND vigente IS NOT FALSE ORDER BY id_agregado LIMIT 1', array($maestro, $prod)); };
revisar('las dos pizzas tienen salame, chorizo, cebolla y la lata como agregados', $agDe($mediana, $salame) && $agDe($mediana, $chorizo) && $agDe($mediana, $cebolla) && $agDe($mediana, $lata)
	&& $agDe($familiar, $salame) && $agDe($familiar, $lata));

// Menú «PRUEBA PIZZA + BEBIDA»: Pizza (elige 1: carne mediana o pollo +$1.000), Bebida (elige 1: lata o vidrio +$500) y la de 1,5 L fija
sql("UPDATE producto SET vigente = false WHERE nombre_producto = 'PRUEBA PIZZA + BEBIDA'");
$idMenu = (int)uno("INSERT INTO menu (nombre_menu, vigente) VALUES ('PRUEBA PIZZA + BEBIDA', true) RETURNING id_menu");
$catPizza = (int)uno('INSERT INTO categoria_menu (id_menu, nombre_categoria_menu, cantidad_minima, cantidad_maxima, orden, vigente, estricto) VALUES ($1, $2, 1, 1, 1, true, true) RETURNING id_categoria_menu', array($idMenu, 'PIZZA'));
$catBeb = (int)uno('INSERT INTO categoria_menu (id_menu, nombre_categoria_menu, cantidad_minima, cantidad_maxima, orden, vigente, estricto) VALUES ($1, $2, 1, 1, 2, true, true) RETURNING id_categoria_menu', array($idMenu, 'BEBIDA'));
$catFija = (int)uno('INSERT INTO categoria_menu (id_menu, nombre_categoria_menu, cantidad_minima, cantidad_maxima, orden, vigente, estricto) VALUES ($1, $2, 1, 1, 3, true, true) RETURNING id_categoria_menu', array($idMenu, 'BEBIDA GRANDE'));
$opCarne = (int)uno('INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta) VALUES ($1, $2, 0) RETURNING id_detalle_categoria_menu', array($catPizza, $mediana));
$opPollo = (int)uno('INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta) VALUES ($1, $2, 1000) RETURNING id_detalle_categoria_menu', array($catPizza, $pollo));
$opLata = (int)uno('INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta) VALUES ($1, $2, 0) RETURNING id_detalle_categoria_menu', array($catBeb, $lata));
$opVidrio = (int)uno('INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta) VALUES ($1, $2, 500) RETURNING id_detalle_categoria_menu', array($catBeb, $vidrio));
$opFija = (int)uno('INSERT INTO detalle_categoria_menu (id_categoria_menu, id_producto, costo_adicional_venta) VALUES ($1, $2, 0) RETURNING id_detalle_categoria_menu', array($catFija, $litro));
$idPromo = (int)uno("INSERT INTO producto (nombre_producto, cbarra, impto_iva, impto_ila, valor_ila, id_familia, id_umedida, precio_bruto, id_dimpresion, id_bodega,
		vigente, venta_publico, inventariable, permitir_venta_sin_precio, es_menu, id_menu, id_subfamilia, id_receta)
	SELECT 'PRUEBA PIZZA + BEBIDA', 'PRB' || $1, impto_iva, impto_ila, valor_ila, id_familia, id_umedida, 9990, id_dimpresion, id_bodega,
		true, true, false, false, true, $2, 0, 0 FROM producto WHERE id_producto = $3 RETURNING id_producto", array(substr((string)time(), -8), $idMenu, $mediana));
sql('INSERT INTO detalle_lprecio (id_producto, id_lprecio, total, neto, iva, ila) SELECT $1, id_lprecio, 9990, 8395, 1595, 0 FROM lprecio
	WHERE NOT EXISTS (SELECT 1 FROM detalle_lprecio d WHERE d.id_producto = $1 AND d.id_lprecio = lprecio.id_lprecio)', array($idPromo));
sql('UPDATE detalle_lprecio SET total = 9990, neto = 8395, iva = 1595, ila = 0 WHERE id_producto = $1', array($idPromo));
revisar('el menú de prueba quedó como producto con su precio', $idPromo > 0 && $precio($idPromo) === 9990);

echo "Carta > Agregados del producto: mínimo y máximo por categoría:\n";
$regla = function ($prod, $cat, $min, $max) {
	return pedir(BASE . '/Productos/opcionesAgregados', array('id_producto' => $prod, 'accion' => 'regla_cat', 'id_categoria' => $cat, 'minimo' => $min, 'maximo' => $max));
};
foreach (array($mediana, $familiar) as $m) {
	list($c, $b) = $regla($m, $catCarnes, 1, 2);
	revisar("PRUEBA CARNES: elige de 1 a 2 en el producto $m", $c === 200 && !empty(json($b)['ok']), "código $c: $b");
	list($c, $b) = $regla($m, $catBebida, 0, 1);
	revisar("PRUEBA BEBIDA: una sola, opcional, en el producto $m", $c === 200 && !empty(json($b)['ok']), "código $c: $b");
}
list($c, $b) = $regla($mediana, $catCarnes, 3, 2);
revisar('un mínimo mayor que el máximo se rechaza', $c === 400 && strpos((string)(json($b)['error'] ?? ''), 'mínimo') !== false, "código $c: $b");
list($c, $b) = pedir(BASE . '/Productos/opcionesAgregados', array('id_producto' => $mediana));
$o = json($b);
revisar('la ventana lee las reglas del producto', !empty($o['reglas_disponibles']) && (int)($o['reglas'][$catCarnes]['min'] ?? 0) === 1
	&& (int)($o['reglas'][$catCarnes]['max'] ?? 0) === 2 && (int)($o['reglas'][$catBebida]['max'] ?? 0) === 1, substr($b, 0, 300));
list($c, $b) = $regla($pollo, $catCarnes, 0, 0);
revisar('con mínimo y máximo en 0 la regla no queda', $c === 200 && !uno('SELECT 1 FROM producto_categoria_agregado_web WHERE id_producto = $1', array($pollo)));

echo "Carta > Tamaños:\n";
foreach (sql("SELECT id_variante_grupo FROM variante_grupo_web WHERE eliminado IS NOT TRUE AND nombre = 'PIZZA CARNE'") as $g) {
	pedir(BASE . '/Productos/eliminarTamano', array('id' => $g['id_variante_grupo']));
}
list($c, $b) = pedir(BASE . '/Productos/tamanos');
$t = json($b);
$sug = null;
foreach ($t['sugeridos'] ?? array() as $s) if ($s['nombre'] === 'PIZZA CARNE') $sug = $s;
revisar('sugiere «PIZZA CARNE» con Mediana y Familiar', $sug && count($sug['productos']) === 2 && $sug['productos'][0]['variante'] === 'Mediana'
	&& $sug['productos'][1]['variante'] === 'Familiar', json_encode($sug));
list($c, $b) = pedir(BASE . '/Productos/grabarTamano', array('id' => 0, 'nombre' => 'PIZZA CARNE', 'titulo' => 'Tamaño', 'vigente' => 1,
	'items' => array(array('id_producto' => $mediana, 'variante' => 'Mediana'))));
revisar('un grupo con un solo producto se rechaza', $c === 400, "código $c: $b");
list($c, $b) = pedir(BASE . '/Productos/grabarTamano', array('id' => 0, 'nombre' => 'PIZZA CARNE', 'titulo' => 'Tamaño', 'vigente' => 1,
	'items' => array(array('id_producto' => $mediana, 'variante' => 'Mediana'), array('id_producto' => $familiar, 'variante' => 'Familiar'))));
$idGrupo = (int)(json($b)['id'] ?? 0);
revisar('se crea el grupo PIZZA CARNE (Mediana y Familiar)', $c === 200 && $idGrupo > 0, "código $c: $b");
revisar('cada pizza queda con su tamaño y su orden', uno('SELECT variante_web FROM producto WHERE id_producto = $1', array($familiar)) === 'Familiar'
	&& (int)uno('SELECT orden_variante_web FROM producto WHERE id_producto = $1', array($familiar)) === 2
	&& (int)uno('SELECT id_variante_grupo_web FROM producto WHERE id_producto = $1', array($mediana)) === $idGrupo);

echo "Caja: catálogo:\n";
list($c, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=' . $lista);
$cat = json($b);
$deCat = function ($id) use ($cat) { foreach ($cat['productos'] ?? array() as $p) if ((int)$p['id_producto'] === $id) return $p; return null; };
revisar('el catálogo trae el grupo de tamaños', in_array($idGrupo, array_map(function ($g) { return (int)$g['id']; }, $cat['variantes'] ?? array()), true), json_encode($cat['variantes'] ?? null));
revisar('y cada tamaño con su grupo y su etiqueta', ($deCat($familiar)['id_variante_grupo'] ?? 0) === $idGrupo && ($deCat($familiar)['variante'] ?? '') === 'Familiar');
revisar('los topes y mínimos del producto', (int)($cat['reglas_agregados'][$mediana][$catCarnes]['min'] ?? 0) === 1 && (int)($cat['reglas_agregados'][$mediana][$catBebida]['max'] ?? 0) === 1);
revisar('cada agregado dice su producto (tótem y stock)', (function () use ($cat, $agDe, $mediana, $lata) {
	foreach ($cat['agregados'] as $a) if ((int)$a['id_agregado'] === $agDe($mediana, $lata)) return (int)$a['id_producto'] === $lata;
	return false; })());
revisar('el menú de prueba está en la Caja', (bool)array_filter($cat['menus'] ?? array(), function ($m) use ($idPromo) { return (int)$m['id_producto'] === $idPromo; }));

echo "Caja: vender con los mínimos y máximos del producto:\n";
// Con una caja web ya abierta, se entra con su usuario (la copia trae la caja del día abierta)
$abierta = sql("SELECT id_usuario FROM caja WHERE cerrada IS NOT TRUE AND nombre_computador = 'CAJA WEB' ORDER BY id_caja DESC LIMIT 1");
if ($abierta) entrar((int)$abierta[0]['id_usuario']);
// Venta directa permitida en la copia (si estaba «solo mesas»); se deja como estaba al final
$modoAntes = uno("SELECT modo_caja_web FROM configuracion LIMIT 1");
sql("UPDATE configuracion SET modo_caja_web = 'ambos'");
list(, $b) = pedir(BASE . '/Caja/estado');
if (empty(json($b)['caja'])) {
	$control = (int)uno('SELECT id_control_caja FROM control_caja WHERE vigente IS NOT FALSE ORDER BY id_control_caja LIMIT 1');
	list($c, $b) = pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
	revisar('se abre la caja', $c === 200, "código $c: " . substr($b, 0, 200));
}
$doc = (int)uno('SELECT id_tdocumento FROM tdocumento WHERE COALESCE(cod_sii, 0) NOT IN (33, 34, 39, 41, 46, 52, 56, 61) ORDER BY id_tdocumento LIMIT 1');
$efectivo = (int)uno("SELECT id_fpago FROM fpago WHERE nombre_fpago ILIKE 'EFECTIVO%' ORDER BY id_fpago LIMIT 1");
$venta = function ($detalle, $monto) use ($doc, $lista, $efectivo) {
	return array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => $doc, 'id_lprecio' => $lista, 'id_cliente' => 0, 'descuento' => 0, 'propina' => 0,
		'observacion' => 'PRUEBA COMBOS', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null, 'detalle' => $detalle,
		'pagos' => array(array('id_fpago' => $efectivo, 'monto' => $monto)), 'token' => bin2hex(random_bytes(16)));
};
$linea = function ($id, $ags, $menu = array()) { return array('id_producto' => $id, 'cantidad' => 1, 'agregados' => $ags, 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => $menu, 'sushi' => null); };
list($c, $r, $b) = postJson(BASE . '/Caja/vender', $venta(array($linea($mediana, array($agDe($mediana, $lata)))), 50000));
revisar('sin elegir de PRUEBA CARNES (mínimo 1) no se vende', $c === 400 && strpos($b, 'PRUEBA CARNES') !== false && strpos($b, 'hay que elegir') !== false, "código $c: $b");
list($c, $r, $b) = postJson(BASE . '/Caja/vender', $venta(array($linea($mediana, array($agDe($mediana, $salame), $agDe($mediana, $chorizo), $agDe($mediana, $lata)))), 50000));
$idVentaVarios = (int)($r['id_venta'] ?? 0);
revisar('con 2 carnes y la lata se vende (la lata cobra $1.500)', $c === 200 && $idVentaVarios > 0, "código $c: " . substr($b, 0, 300));
revisar('el total es la pizza + $1.500', (int)uno('SELECT total FROM venta WHERE id_venta = $1', array($idVentaVarios)) === $precio($mediana) + 1500);
// Tercera carne: el chorizo y el salame son las únicas de la categoría; se agrega otra a la categoría para probar el máximo
sql('UPDATE producto SET id_categoria_agregado_web = $1 WHERE id_producto = $2', array($catCarnes, $cebolla));
list($c, $r, $b) = postJson(BASE . '/Caja/vender', $venta(array($linea($mediana, array($agDe($mediana, $salame), $agDe($mediana, $chorizo), $agDe($mediana, $cebolla)))), 50000));
revisar('con 3 de PRUEBA CARNES (máximo 2) no se vende', $c === 400 && strpos($b, 'hasta 2') !== false, "código $c: $b");
sql('UPDATE producto SET id_categoria_agregado_web = 0 WHERE id_producto = $1', array($cebolla));
list($c, $r, $b) = postJson(BASE . '/Caja/vender', $venta(array($linea($idPromo, array(), array(array('id' => $opPollo, 'cantidad' => 1), array('id' => $opVidrio, 'cantidad' => 1), array('id' => $opFija, 'cantidad' => 1)))), 50000));
$idVentaMenu = (int)($r['id_venta'] ?? 0);
revisar('el menú se vende con pollo (+$1.000) y vidrio (+$500)', $c === 200 && (int)uno('SELECT total FROM venta WHERE id_venta = $1', array($idVentaMenu)) === 9990 + 1500, "código $c: " . substr($b, 0, 300));

sql('UPDATE configuracion SET modo_caja_web = $1', array($modoAntes));
entrar();   // gerencia: Herramientas > Integraciones

echo "Tótem (ApiTotem): vincular y carta con opciones:\n";
sql('UPDATE configuracion SET usar_integraciones_web = true');
sql("UPDATE integracion_web SET revocado = now(), activo = false WHERE nombre = 'Tótem prueba combos' AND revocado IS NULL");
list($c, $b) = pedir(BASE . '/Integraciones/generarCodigo', array('tipo' => 'totem', 'id_sucursal' => 0, 'nombre' => 'Tótem prueba combos'));
$codigo = json($b)['codigo'] ?? '';
revisar('se genera el código del tótem', $codigo !== '', "código $c: $b");
list($c, $r, $b) = api('POST', 'vincular', '', array('codigo' => $codigo));
$clave = (string)($r['clave'] ?? '');
$idInt = (int)($r['integracion']['id'] ?? $r['integracion']['id_integracion'] ?? 0);
revisar('el tótem canjea el código y recibe su clave', $clave !== '', "código $c: $b");
if ($clave === '') terminar('combos y tamaños');
if (!$idInt) $idInt = (int)uno("SELECT id_integracion FROM integracion_web WHERE nombre = 'Tótem prueba combos' AND revocado IS NULL ORDER BY id_integracion DESC LIMIT 1");
$usuario = (int)uno('SELECT id_usuario FROM usuario WHERE vigente IS NOT FALSE ORDER BY id_usuario LIMIT 1');
sql('UPDATE integracion_web SET id_usuario_web = $1 WHERE id_integracion = $2', array($usuario, $idInt));
list($c, $b) = pedir(BASE . '/Integraciones/guardarTotem', array('activo' => 1, 'id_lprecio' => $lista, 'id_tdocumento' => $doc, 'fpago_debito' => $efectivo,
	'fpago_credito' => 0, 'fpago_qr' => 0, 'pago_caja' => 1));
revisar('se activa el tótem', $c === 200, "código $c: " . substr($b, 0, 200));

list($c, $r, $b) = api('GET', 'catalogo?capacidades=opciones', $clave);
$prods = array();
foreach ($r['productos'] ?? array() as $p) $prods[(int)$p['id']] = $p;
$grupo = function ($p, $prefijo) { foreach ($p['grupos'] ?? array() as $g) if (strpos((string)$g['id'], $prefijo) === 0) return $g; return null; };
$pz = $prods[$mediana] ?? null;
revisar('la pizza va una sola vez, con el nombre del grupo', $pz && $pz['nombre'] === 'PIZZA CARNE' && !isset($prods[$familiar]), json_encode($pz));
$tam = $pz ? $grupo($pz, 'var-') : null;
revisar('con «Tamaño» obligatorio: Mediana $0 y Familiar con la diferencia', $tam && $tam['nombre'] === 'Tamaño' && (int)$tam['min'] === 1 && (int)$tam['max'] === 1
	&& $tam['opciones'][0]['id'] === 'v' . $mediana && (int)$tam['opciones'][1]['precio'] === $precio($familiar) - $precio($mediana), json_encode($tam));
$gCarnes = $pz ? $grupo($pz, 'ag-' . $mediana . '-c' . $catCarnes) : null;
$gBebida = $pz ? $grupo($pz, 'ag-' . $mediana . '-c' . $catBebida) : null;
revisar('PRUEBA CARNES: de 1 a 2', $gCarnes && (int)$gCarnes['min'] === 1 && (int)$gCarnes['max'] === 2, json_encode($gCarnes));
revisar('PRUEBA BEBIDA: opcional, 1, la lata a $1.500', $gBebida && (int)$gBebida['min'] === 0 && (int)$gBebida['max'] === 1 && (int)$gBebida['opciones'][0]['precio'] === 1500, json_encode($gBebida));
$mn = $prods[$idPromo] ?? null;
$gPizza = $mn ? $grupo($mn, 'mn-' . $idPromo . '-' . $catPizza) : null;
revisar('el menú va con «PIZZA» y «BEBIDA» para elegir (la fija no se pregunta)', $mn && $gPizza && $grupo($mn, 'mn-' . $idPromo . '-' . $catBeb) && !$grupo($mn, 'mn-' . $idPromo . '-' . $catFija)
	&& $gPizza['opciones'][1]['id'] === 'm' . $opPollo && (int)$gPizza['opciones'][1]['precio'] === 1000, json_encode($mn));

list($c, $r, $b) = api('GET', 'catalogo', $clave);
$viejo = array();
foreach ($r['productos'] ?? array() as $p) $viejo[(int)$p['id']] = $p;
revisar('sin capacidades (TotemOne anterior), como antes: tamaños separados, sin el menú y un solo grupo de agregados',
	isset($viejo[$mediana], $viejo[$familiar]) && !isset($viejo[$idPromo]) && count($viejo[$mediana]['grupos']) === 1 && $viejo[$mediana]['grupos'][0]['id'] === 'ag-' . $mediana);

echo "Tótem: validar lo elegido:\n";
$val = function ($detalle) use ($clave) { return api('POST', 'validar', $clave, array('detalle' => $detalle, 'pago' => '')); };
list($c, $r, $b) = $val(array(array('id_producto' => $mediana, 'cantidad' => 1, 'agregados' => array($agDe($mediana, $salame), $agDe($mediana, $lata)), 'nota' => '', 'opciones' => array('v' . $familiar))));
revisar('agrandar a Familiar: cobra la familiar + la lata, con los agregados de la familiar', $c === 200 && (int)($r['total'] ?? 0) === $precio($familiar) + 1500
	&& (int)($r['lineas'][0]['id_producto'] ?? 0) === $familiar, "código $c: $b");
list($c, $r, $b) = $val(array(array('id_producto' => $mediana, 'cantidad' => 1, 'agregados' => array($agDe($mediana, $lata)), 'nota' => '', 'opciones' => array('v' . $mediana))));
revisar('sin carnes (mínimo 1) el tótem no puede cobrar', $c === 400 && strpos($b, 'hay que elegir') !== false, "código $c: $b");
list($c, $r, $b) = $val(array(array('id_producto' => $idPromo, 'cantidad' => 2, 'agregados' => array(), 'nota' => '', 'opciones' => array('m' . $opPollo, 'm' . $opVidrio))));
revisar('menú: pollo + vidrio (la de 1,5 L se completa sola) = 2 × $11.490', $c === 200 && (int)($r['total'] ?? 0) === 2 * (9990 + 1500), "código $c: $b");
list($c, $r, $b) = $val(array(array('id_producto' => $idPromo, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'opciones' => array('m' . $opPollo))));
revisar('menú sin bebida: hay que elegirla', $c === 400 && strpos($b, 'BEBIDA') !== false, "código $c: $b");
list($c, $r, $b) = $val(array(array('id_producto' => $idPromo, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'opciones' => array('m999999'))));
revisar('una opción que ya no existe pide sincronizar la carta', $c === 409 && strpos($b, 'sincroniza') !== false, "código $c: $b");
list($c, $r, $b) = $val(array(array('id_producto' => $mediana, 'cantidad' => 1, 'agregados' => array($agDe($mediana, $salame)), 'nota' => '', 'opciones' => array('v' . $pollo))));
revisar('un tamaño de otro grupo se rechaza', $c === 409, "código $c: $b");

echo "Monitor de cocina: los agregados van dentro de su producto:\n";
sql('UPDATE configuracion SET usar_monitor_cocina_web = true');
$kds = (int)uno("SELECT id_kds_config FROM kds_config_web WHERE id_sucursal_intranet = 0 LIMIT 1");
if (!$kds) {
	sql("INSERT INTO kds_config_web (id_sucursal_intranet, activo, url_api, clave_cifrada, activo_desde) VALUES (0, true, 'http://127.0.0.1:9/api', 'x', now() - interval '1 hour')");
} else {
	sql("UPDATE kds_config_web SET activo = true, url_api = 'http://127.0.0.1:9/api', clave_cifrada = COALESCE(clave_cifrada, 'x'), activo_desde = now() - interval '1 hour' WHERE id_kds_config = $1", array($kds));
}
$destino = (int)uno('SELECT COALESCE(NULLIF(p.id_dimpresion, 0), NULLIF(f.id_dimpresion, 0), 0) FROM producto p LEFT JOIN familia f ON f.id_familia = p.id_familia WHERE p.id_producto = $1', array($mediana));
revisar('la pizza tiene destino de impresión', $destino > 0);
sql('UPDATE dimpresion SET kds_activo_web = true WHERE id_dimpresion = $1', array($destino));
// Que la lata salga en el mismo destino que la pizza (si no, va aparte con «Para:»)
sql('UPDATE producto SET id_dimpresion = $1 WHERE id_producto IN ($2, $3, $4)', array($destino, $salame, $chorizo, $lata));
$php = escapeshellarg(PHP_BINARY);
$raiz = escapeshellarg(dirname(__DIR__));
$salida = (string)shell_exec("cd $raiz && $php index.php KdsCli una localhost " . escapeshellarg(getenv('RESTO_DEV_BASE') ?: 'dataRestoWeb') . ' 2>&1');
revisar('el monitor de cocina lee las comandas sin error', strpos($salida, 'error ') === false || strpos($salida, 'errores') !== false, $salida);
$cuerpo = json_decode((string)uno("SELECT cuerpo::text FROM kds_comanda_web WHERE origen = 'v' AND grupo = $1", array($idVentaVarios)), true);
$items = $cuerpo['items'] ?? array();
$mods = array_map(function ($m) { return $m['name']; }, $items[0]['modifiers'] ?? array());
revisar('la pizza es un solo plato (sus agregados no van aparte)', count($items) === 1, json_encode($items));
revisar('con «PRUEBA CARNES: SALAME», «PRUEBA CARNES: CHORIZO ANGUS» y «PRUEBA BEBIDA: BEBIDA LATA»', in_array('PRUEBA CARNES: SALAME', $mods, true)
	&& in_array('PRUEBA CARNES: CHORIZO ANGUS', $mods, true) && in_array('PRUEBA BEBIDA: BEBIDA LATA', $mods, true), json_encode($mods));
$segundoDestino = (int)uno('SELECT id_dimpresion FROM dimpresion WHERE id_dimpresion <> $1 ORDER BY id_dimpresion LIMIT 1', array($destino));
if ($segundoDestino) {
	sql("UPDATE dimpresion SET kds_activo_web = true, kds_estacion_web = 'EXTRA' WHERE id_dimpresion = $1", array($segundoDestino));
	sql('UPDATE producto SET id_dimpresion2_web = $1 WHERE id_producto = $2', array($segundoDestino, $salame));
	shell_exec("cd $raiz && $php index.php KdsCli una localhost " . escapeshellarg(getenv('RESTO_DEV_BASE') ?: 'dataRestoWeb') . ' 2>&1');
	$cuerpo = json_decode((string)uno("SELECT cuerpo::text FROM kds_comanda_web WHERE origen = 'v' AND grupo = $1", array($idVentaVarios)), true);
	$extra = array_filter($cuerpo['items'] ?? array(), function ($it) {
		return ($it['name'] ?? '') === 'SALAME' && ($it['station'] ?? '') === 'EXTRA';
	});
	revisar('un agregado con segundo destino sigue llegando a su propia estación', count($extra) === 1, json_encode($cuerpo['items'] ?? array()));
	sql('UPDATE producto SET id_dimpresion2_web = NULL WHERE id_producto = $1', array($salame));
}

echo "Tótem: pedido con pago en caja y reintento:\n";
$detalleTotem = array($linea($mediana, array($agDe($mediana, $salame), $agDe($mediana, $lata))));
$pedido = array('uuid' => 'prueba-' . bin2hex(random_bytes(12)), 'numero' => 'PRB-CAJA', 'pago' => 'caja', 'detalle' => $detalleTotem, 'entrega' => 'llevar');
list($c, $r, $b) = api('POST', 'pedido', $clave, $pedido);
$espera = (int)($r['id_venta_espera'] ?? 0);
revisar('el pedido para pagar en caja queda en espera', $c === 200 && $espera > 0, "código $c: $b");
list($c, $r, $b) = api('POST', 'pedido', $clave, $pedido);
revisar('el reintento conserva una sola venta en espera', $c === 200 && !empty($r['duplicado']) && ($r['id_venta_espera'] ?? 0) === $espera, "código $c: $b");

if ($simulador = getenv('PRUEBA_SIMULADOR')) {
	echo "Tótem: cobro directo con Mercado Pago simulado:\n";
	$controlSim = stream_context_create(array('http' => array('method' => 'POST', 'header' => 'Content-Type: application/json',
		'content' => '{"resultado":"aprobar"}', 'timeout' => 5)));
	$simActivo = file_get_contents(rtrim($simulador, '/') . '/_control', false, $controlSim) !== false;
	revisar('el simulador de pagos está activo', $simActivo);
	if (!$simActivo) terminar('combos y tamaños');
	list($c, $b) = pedir(BASE . '/PagoElectronico/guardar', array('id' => 0, 'modelo' => 'MERCADOPAGO_N950',
		'terminal_id' => 'NEWLAND_N950__TEST', 'timeout_seg' => 30, 'vigente' => 1, 'envio_directo' => 1, 'api_key' => 'TOKEN-OK'));
	$maquina = (int)(json($b)['id'] ?? 0);
	revisar('se guarda la máquina ficticia', $c === 200 && $maquina > 0, "código $c: $b");
	sql('UPDATE integracion_web SET id_pago_electronico_web = $1 WHERE id_integracion = $2', array($maquina, $idInt));
	list($c, $cot, $b) = api('POST', 'validar', $clave, array('detalle' => $detalleTotem, 'pago' => 'pagado'));
	revisar('se valida el monto antes de iniciar', $c === 200 && !empty($cot['cotizacion_token']), "código $c: $b");
	$cobro = array('uuid' => 'prueba-' . bin2hex(random_bytes(12)), 'numero' => 'PRB-PAGO', 'medio' => 'debito', 'detalle' => $detalleTotem,
		'monto' => $cot['total'] ?? 0, 'cotizacion_token' => $cot['cotizacion_token'] ?? '', 'entrega' => 'servir');
	list($c, $r, $b) = api('POST', 'cobro', $clave, $cobro);
	revisar('el cobro inicia pendiente y todavía no crea una venta', $c === 200 && ($r['cobro']['estado'] ?? '') === 'pendiente' && empty($r['pedido']), "código $c: $b");
	list($c, $r, $b) = api('POST', 'cobro', $clave, $cobro);
	revisar('repetir el inicio conserva una sola transacción', $c === 200 && ($r['cobro']['estado'] ?? '') === 'pendiente'
		&& (int)uno("SELECT count(*) FROM pago_electronico_web_tx WHERE venta->>'totem' = $1", array($cobro['uuid'])) === 1, "código $c: $b");
	list($c, $r, $b) = api('GET', 'cobro/' . $cobro['uuid'], $clave);
	revisar('la primera consulta sigue pendiente', $c === 200 && ($r['cobro']['estado'] ?? '') === 'pendiente', "código $c: $b");
	list($c, $r, $b) = api('GET', 'cobro/' . $cobro['uuid'], $clave);
	$idVentaTotem = (int)($r['pedido']['id_venta'] ?? 0);
	revisar('la aprobación registra una venta por el monto validado', $c === 200 && ($r['cobro']['estado'] ?? '') === 'aprobado'
		&& $idVentaTotem > 0 && ($r['pedido']['total'] ?? 0) === $cobro['monto'], "código $c: " . substr($b, 0, 600));
	list($c, $r, $b) = api('GET', 'cobro/' . $cobro['uuid'], $clave);
	revisar('consultar de nuevo devuelve la misma venta', $c === 200 && $idVentaTotem > 0 && ($r['pedido']['id_venta'] ?? 0) === $idVentaTotem, "código $c: " . substr($b, 0, 600));
}

// Deja la copia como estaba en lo que molesta a otras pruebas: el tótem revocado y el monitor apagado
sql("UPDATE integracion_web SET revocado = now(), activo = false WHERE id_integracion = $1", array($idInt));
sql("UPDATE kds_config_web SET activo = false WHERE url_api = 'http://127.0.0.1:9/api'");
terminar('combos y tamaños');
