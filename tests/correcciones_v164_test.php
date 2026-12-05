<?php
/**
 * Prueba de las correcciones de la v1.64.0. ¡GRABA! Úsala SOLO con una COPIA de la base:
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/correcciones_v164_test.php http://localhost:8011/index.php COPIA
 *
 * Revisa:
 *  - Inventario > sumar: se puede restar (cantidad negativa), pero el stock no puede quedar bajo 0;
 *  - Traspasos: "1,5" es uno y medio (coma decimal, como en Chile), no 15;
 *  - Traspasos con filas de stock repetidas (mismo insumo y bodega): ninguna fila queda negativa;
 *  - Impuestos: nombre vacío y tasa fuera de rango se rechazan; modificar ya no borra "recuperable";
 *  - Moneda: un nombre repetido se rechaza con un aviso claro;
 *  - Entrada a bodega con cantidad_entrada NULL en la fila de stock: el saldo no queda vacío.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba graba. Córrela solo contra una COPIA de la base y con PRUEBA_PSQL apuntando a esa copia:\n"
		. "  PRUEBA_PSQL=\"psql -h localhost -U postgres -d copia\" php tests/correcciones_v164_test.php http://localhost:8011/index.php COPIA\n";
	exit(1);
}
function sql($q)
{
	$out = shell_exec(getenv('PRUEBA_PSQL') . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	return trim((string)$out);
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
	return array($c, $b);
}
function stock($insumo, $bodega) { return (float)sql("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $insumo AND id_bodega = $bodega"); }

entrar();
$ins = (int)sql('SELECT min(id_insumo) FROM insumo WHERE vigente IS TRUE');
$bA = (int)sql('SELECT min(id_bodega) FROM bodega');
$bB = (int)sql("SELECT id_bodega FROM bodega WHERE nombre_bodega = 'BODEGA PRUEBA V164' LIMIT 1");
if (!$bB) $bB = (int)sql("INSERT INTO bodega (nombre_bodega) VALUES ('BODEGA PRUEBA V164') RETURNING id_bodega");
if ($ins <= 0 || $bA <= 0 || $bB <= 0) { echo "No encontré insumo y bodegas en la copia ($ins, $bA, $bB)\n"; exit(1); }

echo "Inventario (sumar con cantidad negativa):\n";
list($c, $b) = postJson(BASE . '/Inventario/traspasar', array('id_bodega' => $bA, 'modo' => 'contar', 'observacion' => 'PRUEBA V164',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => 10))));
revisar('contar deja 10 en la bodega', $c === 200 && abs(stock($ins, $bA) - 10) < 0.0001, "$c $b / stock " . stock($ins, $bA));
list($c, $b) = postJson(BASE . '/Inventario/traspasar', array('id_bodega' => $bA, 'modo' => 'sumar', 'observacion' => 'PRUEBA V164',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => -50))));
revisar('restar 50 de 10 se rechaza (409) con aviso', $c === 409 && strpos($b, 'hay 10') !== false, "$c $b");
revisar('el stock sigue en 10', abs(stock($ins, $bA) - 10) < 0.0001, 'stock ' . stock($ins, $bA));
list($c, $b) = postJson(BASE . '/Inventario/traspasar', array('id_bodega' => $bA, 'modo' => 'sumar', 'observacion' => 'PRUEBA V164',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => -3))));
revisar('restar 3 sí se puede y queda 7', $c === 200 && abs(stock($ins, $bA) - 7) < 0.0001, "$c $b / stock " . stock($ins, $bA));

echo "Traspasos (coma decimal y filas repetidas):\n";
$antesB = stock($ins, $bB);
list($c, $b) = pedir(BASE . '/TraspasoBodega/grabar', array('origen' => $bA, 'destino' => $bB, 'observacion' => 'PRUEBA V164',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => '1,5'))));
revisar('"1,5" se traspasa como uno y medio', $c === 200 && abs(stock($ins, $bA) - 5.5) < 0.0001 && abs(stock($ins, $bB) - $antesB - 1.5) < 0.0001,
	"$c " . substr($b, 0, 200) . ' / origen ' . stock($ins, $bA) . ' destino ' . stock($ins, $bB));
// Fila repetida del mismo insumo y bodega (pasa en bases antiguas): 5,5 en la primera + 2 en la nueva = 7,5
sql("INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo) VALUES ($ins, $bA, 2, 0, 2)");
list($c, $b) = pedir(BASE . '/TraspasoBodega/grabar', array('origen' => $bA, 'destino' => $bB, 'observacion' => 'PRUEBA V164',
	'lineas' => array(array('id_insumo' => $ins, 'cantidad' => '6,5'))));
$minFila = (float)sql("SELECT min(saldo) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bA");
revisar('con filas repetidas se traspasa 6,5 de 7,5 y ninguna fila queda negativa', $c === 200 && abs(stock($ins, $bA) - 1) < 0.0001 && $minFila >= -0.0000001,
	"$c " . substr($b, 0, 200) . ' / stock ' . stock($ins, $bA) . ", fila mínima $minFila");

echo "Entrada a bodega con cantidad_entrada NULL en la fila de stock:\n";
sql("UPDATE stock_insumo SET cantidad_entrada = NULL WHERE id_stock_insumo = (SELECT min(id_stock_insumo) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bB)");
list($c, $b) = pedir(BASE . '/EntradaBodega/grabarEntradaBodega', array('el_json' => json_encode(array('id_bodega' => $bB, 'fecha' => date('Y-m-d'), 'observaciones' => 'PRUEBA V164'))));
$idEs = (int)(json($b)[0]['id_esbodega'] ?? 0);
list($c, $b) = pedir(BASE . '/EntradaBodega/grabarDetalleEntradaBodega', array('id' => $idEs, 'id_bodega_stock' => $bB,
	'detalle' => array(array('id_insumo' => $ins, 'cantidad' => '3', 'stock_anterior' => '0'))));
$nulos = (int)sql("SELECT count(*) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bB AND (saldo IS NULL OR cantidad_entrada IS NULL)");
revisar('la entrada se graba y el saldo no queda vacío (antes quedaba NULL)', $idEs > 0 && $c === 200 && empty(json($b)['error']) && $nulos === 0,
	"id $idEs, $c " . substr($b, 0, 200) . ", filas con NULL: $nulos");

echo "Impuestos:\n";
list($c, $b) = pedir(BASE . '/Impuestos/grabarNuevoImpuesto', array('prod' => array('id_impuesto' => 0, 'nombre_impuesto' => '  ', 'valor' => '10', 'observacion' => '', 'codigo_sii' => '0')));
revisar('nombre vacío se rechaza', $c === 400 && strpos($b, 'nombre') !== false, "$c $b");
list($c, $b) = pedir(BASE . '/Impuestos/grabarNuevoImpuesto', array('prod' => array('id_impuesto' => 0, 'nombre_impuesto' => 'PRUEBA', 'valor' => '150', 'observacion' => '', 'codigo_sii' => '0')));
revisar('tasa 150 se rechaza', $c === 400 && strpos($b, 'tasa') !== false, "$c $b");
$imp = sql('SELECT id_impuesto || \'|\' || nombre_impuesto || \'|\' || valor || \'|\' || COALESCE(codigo_sii, 0) FROM impuesto ORDER BY id_impuesto LIMIT 1');
list($idImp, $nomImp, $valImp, $sii) = explode('|', $imp);
sql("UPDATE impuesto SET recuperable = true WHERE id_impuesto = $idImp");
list($c, $b) = pedir(BASE . '/Impuestos/grabarNuevoImpuesto', array('prod' => array('id_impuesto' => $idImp, 'nombre_impuesto' => $nomImp, 'valor' => $valImp, 'observacion' => '', 'codigo_sii' => $sii)));
revisar('modificar un impuesto no borra "recuperable"', $c === 200 && sql("SELECT recuperable FROM impuesto WHERE id_impuesto = $idImp") === 't', "$c $b");
sql("UPDATE impuesto SET recuperable = false WHERE id_impuesto = $idImp");

echo "Moneda:\n";
$nom = 'MONEDA PRUEBA V164';
if (sql("SELECT count(*) FROM moneda WHERE nombre_moneda = '$nom'") === '0') {
	list($c, $b) = pedir(BASE . '/Moneda/grabarNuevaMoneda', array('prod' => array('id_moneda' => 0, 'nombre_moneda' => $nom)));
	revisar('se crea una moneda nueva', $c === 200, "$c $b");
}
list($c, $b) = pedir(BASE . '/Moneda/grabarNuevaMoneda', array('prod' => array('id_moneda' => 0, 'nombre_moneda' => strtolower($nom))));
revisar('el mismo nombre (aunque sea en minúsculas) se rechaza', $c === 409 && strpos($b, 'Ya existe') !== false, "$c $b");
list($c, $b) = pedir(BASE . '/Moneda/grabarNuevaMoneda', array('prod' => array('id_moneda' => 0, 'nombre_moneda' => '')));
revisar('nombre vacío se rechaza', $c === 400, "$c $b");

terminar('correcciones de la v1.64.0');
