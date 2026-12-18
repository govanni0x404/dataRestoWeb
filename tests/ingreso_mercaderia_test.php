<?php
/**
 * v1.122.0 (pedido del usuario: "un módulo en la caja para que el cajero pueda realizar ingreso de mercancía, para
 * cuando llega, que sume el stock que llegó y dé la opción de imprimir un comprobante"). Revisa:
 *  - la migración 20261227100000 (configuracion.caja_ingreso_mercaderia_web y esbodega.id_caja_web);
 *  - Caja/ingresoMercaderia trae bodegas, la bodega de la caja e insumos con su stock;
 *  - grabar sube el stock en la bodega, queda como entrada de bodega con la caja y la nota, y aparece en los ingresos
 *    del turno;
 *  - lo que está mal (cantidad 0, insumo que no existe, bodega que no existe, sin líneas) no graba NADA;
 *  - el comprobante: en el navegador (ingresoMercaderiaTicket) y para la impresora (imprimirIngresoMercaderia);
 *  - Configuraciones > Inventario lo apaga (403) y lo vuelve a encender.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/ingreso_mercaderia_test.php http://localhost:8002/index.php COPIA
 * ¡ABRE UNA CAJA Y SUBE STOCK! Solo con una COPIA de la base (la carga tests/caja_control_prueba.sql: INSUMO BATERIA).
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba sube stock. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"psql -h localhost -U postgres -d prueba_x\" php tests/ingreso_mercaderia_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas del ingreso de mercadería (omitida)\n"; exit(0); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Migración:\n";
revisar('existe configuracion.caja_ingreso_mercaderia_web', uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'caja_ingreso_mercaderia_web'") === '1');
revisar('existe esbodega.id_caja_web', uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'esbodega' AND column_name = 'id_caja_web'") === '1');
revisar('viene encendida', uno('SELECT (caja_ingreso_mercaderia_web IS TRUE) FROM configuracion LIMIT 1') === 't');

echo "Caja abierta:\n";
list(, $b) = pedir(BASE . '/Caja/estado');
$caja = json($b)['caja'] ?? null;
if (!$caja) {
	pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
	list(, $b) = pedir(BASE . '/Caja/estado');
	$caja = json($b)['caja'] ?? null;
}
$idCaja = (int)($caja['id_caja'] ?? 0);
revisar('hay una caja abierta', $idCaja > 0, substr($b, 0, 200));

echo "Datos de la ventana:\n";
$ins = (int)uno("SELECT id_insumo FROM insumo WHERE nombre_insumo = 'INSUMO BATERIA' LIMIT 1");
list($c, $b) = pedir(BASE . '/Caja/ingresoMercaderia');
$d = json($b);
$bodega = (int)($d['id_bodega'] ?? 0);
revisar('trae bodegas y elige una', $c === 200 && !empty($d['bodegas']) && $bodega > 0, "código $c: " . substr($b, 0, 200));
$fila = array_values(array_filter($d['insumos'] ?? array(), function ($i) use ($ins) { return $i['id'] === $ins; }))[0] ?? null;
$stockBd = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bodega");
revisar('trae INSUMO BATERIA con su stock en la bodega', $fila && abs($fila['stock'] - $stockBd) < 0.001, json_encode($fila) . " / base $stockBd");
$otra = 0;   // otra bodega de las que ofrece la Caja (con varias sucursales, solo las de esta sucursal y las centrales)
foreach ($d['bodegas'] ?? array() as $bo) if ($bo['id'] !== $bodega) { $otra = $bo['id']; break; }
if ($otra > 0) {
	list(, $b) = pedir(BASE . '/Caja/ingresoMercaderia?id_bodega=' . $otra);
	revisar('se puede elegir otra bodega', (int)(json($b)['id_bodega'] ?? 0) === $otra);
}
list(, $b) = pedir(BASE . '/Caja/ingresoMercaderia?id_bodega=999999');
revisar('una bodega que no existe vuelve a la de la caja', (int)(json($b)['id_bodega'] ?? 0) === $bodega);

echo "Grabar:\n";
$cuenta = function () { return (int)uno('SELECT count(*) FROM esbodega'); };
$antes = $cuenta();
$grabar = function ($lineas, $idBodega = null, $nota = '') use ($bodega) {
	return pedir(BASE . '/Caja/grabarIngresoMercaderia', array('id_bodega' => $idBodega === null ? $bodega : $idBodega, 'nota' => $nota, 'lineas' => json_encode($lineas)));
};
list($c, $b) = $grabar(array(array('id_insumo' => $ins, 'cantidad' => 0)));
revisar('cantidad 0: no deja grabar', $c === 422 && strpos($b, 'mayor que 0') !== false, "código $c: " . substr($b, 0, 200));
list($c, $b) = $grabar(array(array('id_insumo' => $ins, 'cantidad' => 2), array('id_insumo' => 99999999, 'cantidad' => 1)));
revisar('un insumo que no existe: no deja grabar', $c === 422 && strpos($b, 'no existe') !== false, "código $c: " . substr($b, 0, 200));
list($c, $b) = $grabar(array(array('id_insumo' => $ins, 'cantidad' => 2)), 999999);
revisar('una bodega que no existe: no deja grabar', $c === 422, "código $c: " . substr($b, 0, 200));
list($c, $b) = $grabar(array());
revisar('sin insumos: no deja grabar', $c === 422, "código $c: " . substr($b, 0, 200));
revisar('nada de lo anterior dejó un movimiento ni cambió el stock', $cuenta() === $antes
	&& abs((float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bodega") - $stockBd) < 0.001);

list($c, $b) = $grabar(array(array('id_insumo' => $ins, 'cantidad' => 2.5)), null, 'Proveedor PRUEBA   factura 123');
$r = json($b);
$id = (int)($r['id'] ?? 0);
revisar('graba el ingreso', $c === 200 && !empty($r['ok']) && $id > 0 && (int)$r['lineas'] === 1, "código $c: " . substr($b, 0, 200));
$stockDespues = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bodega");
revisar('el stock sube 2,5', abs($stockDespues - ($stockBd + 2.5)) < 0.001, "antes $stockBd, después $stockDespues");
revisar('queda como entrada de bodega de esta caja, con la nota', uno("SELECT entrada_a_bodega::text || '|' || id_caja_web || '|' || id_bodega || '|' || observaciones FROM esbodega WHERE id_esbodega = $id")
	=== "true|$idCaja|$bodega|Ingreso de mercadería - Caja N° $idCaja. Proveedor PRUEBA factura 123");
revisar('el detalle guarda lo que llegó y el stock anterior y nuevo', uno("SELECT cantidad || '|' || stock_anterior || '|' || nuevo_stock FROM detalle_esbodega WHERE id_esbodega = $id")
	=== '2.5|' . (0 + $stockBd) . '|' . (0 + $stockBd + 2.5));
list(, $b) = pedir(BASE . '/Caja/ingresoMercaderia?id_bodega=' . $bodega);
$d = json($b);
$ing = $d['ingresos'][0] ?? array();
revisar('aparece primero en los ingresos del turno, con su nota', ($ing['id'] ?? 0) === $id && ($ing['nota'] ?? '') === 'Proveedor PRUEBA factura 123' && ($ing['lineas'] ?? 0) === 1, json_encode($ing));
$fila = array_values(array_filter($d['insumos'] ?? array(), function ($i) use ($ins) { return $i['id'] === $ins; }))[0] ?? null;
revisar('la ventana ya muestra el stock nuevo', $fila && abs($fila['stock'] - $stockDespues) < 0.001);

echo "Comprobante:\n";
list($c, $html) = pedir(BASE . '/Caja/ingresoMercaderiaTicket/' . $id, null, false);
revisar('el comprobante abre en el navegador', $c === 200 && strpos($html, 'INGRESO DE MERCADERÍA') !== false && strpos($html, 'N° ' . $id) !== false, "código $c");
revisar('dice el insumo, lo que llegó, el stock que queda y la nota', strpos($html, 'INSUMO BATERIA') !== false && strpos($html, '+2,5') !== false
	&& preg_match('/Stock queda<\/td><td class="r">' . preg_quote(rtrim(rtrim(number_format($stockDespues, 3, ',', '.'), '0'), ','), '/') . '\b/', $html) && strpos($html, 'Proveedor PRUEBA factura 123') !== false,
	preg_replace('/\s+/', ' ', strip_tags(substr($html, strpos($html, '<div class="ticket">') ?: 0, 900))));
list($c) = pedir(BASE . '/Caja/ingresoMercaderiaTicket/999999', null, false);
revisar('un ingreso que no existe da 404', $c === 404, "código $c");
$deBodega = (int)uno("SELECT min(id_esbodega) FROM esbodega WHERE id_caja_web IS NULL");
if ($deBodega > 0) {
	list($c) = pedir(BASE . '/Caja/ingresoMercaderiaTicket/' . $deBodega, null, false);
	revisar('una entrada hecha en Bodega (sin caja) no se muestra aquí', $c === 404, "código $c");
}
list($c, $b) = pedir(BASE . '/Caja/imprimirIngresoMercaderia', array('id' => $id, 'local' => 1));
$r = json($b);
revisar('a la impresora: responde lo que hay que imprimir o que va por el navegador', $c === 200 && (isset($r['operaciones']) || !empty($r['navegador']) || !empty($r['ok'])), "código $c: " . substr($b, 0, 200));
if (isset($r['operaciones'])) {
	$texto = json_encode($r['operaciones'], JSON_UNESCAPED_UNICODE);
	revisar('el impreso trae el título y el insumo', strpos($texto, 'INGRESO DE') !== false && stripos($texto, 'MERCADER') !== false && strpos($texto, 'INSUMOS RECIBIDOS') !== false && strpos($texto, 'INSUMO BATERIA') !== false, substr($texto, 0, 300));
}

echo "Detalle y Kardex (v1.123.0):\n";
revisar('la tarjeta del ingreso trae el insumo y quién lo recibió', strpos($ing['insumos'] ?? '', 'INSUMO BATERIA') !== false && ($ing['usuario'] ?? '') !== '' && ($ing['solo_hora'] ?? '') !== '', json_encode($ing));
list($c, $b) = pedir(BASE . '/Caja/detalleIngresoMercaderia?id=' . $id);
$det = json($b)['ingreso'] ?? array();
$l0 = $det['detalle'][0] ?? array();
revisar('el detalle del ingreso trae bodega, nota y lo que llegó', $c === 200 && ($det['id'] ?? 0) === $id && ($det['nota'] ?? '') === 'Proveedor PRUEBA factura 123'
	&& ($l0['nombre'] ?? '') === 'INSUMO BATERIA' && abs(($l0['cantidad'] ?? 0) - 2.5) < 0.001 && abs(($l0['nuevo'] ?? 0) - $stockDespues) < 0.001 && !isset($det['empresa']), "código $c: " . substr($b, 0, 300));
list($c) = pedir(BASE . '/Caja/detalleIngresoMercaderia?id=999999');
revisar('el detalle de un ingreso que no existe da 404', $c === 404, "código $c");
list($c, $html) = pedir(BASE . '/InsumosPorBodega/kardex?insumo=' . $ins . '&bodega=' . $bodega, null, false);
$txt = preg_replace('/\s+/', ' ', strip_tags($html));
revisar('el Kardex dice que es una entrada a bodega desde la caja, con la caja', $c === 200 && strpos($txt, 'Entrada a bodega desde la caja') !== false
	&& strpos($txt, 'Ingreso N° ' . $id . ' · Caja N° ' . $idCaja) !== false, "código $c");
if ($deBodega > 0) {
	$insBodega = (int)uno("SELECT min(id_insumo) FROM detalle_esbodega WHERE id_esbodega = $deBodega");
	list(, $html) = pedir(BASE . '/InsumosPorBodega/kardex?insumo=' . $insBodega . '&bodega=0', null, false);
	revisar('una entrada hecha en Bodega sigue diciendo "Entrada a bodega"', strpos($html, 'Movimiento N° ' . $deBodega) !== false || strpos($html, 'Entrada a bodega') !== false);
}

echo "Configuraciones:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'caja_ingreso_mercaderia_web'));
revisar('apagar "Ingreso de mercadería en la Caja"', $c === 200 && uno('SELECT (caja_ingreso_mercaderia_web IS TRUE) FROM configuracion LIMIT 1') === 'f', "código $c: " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/Caja/ingresoMercaderia');
revisar('apagado: la Caja no deja abrirlo', $c === 403 && strpos($b, 'Configuraciones') !== false, "código $c: " . substr($b, 0, 200));
list($c) = $grabar(array(array('id_insumo' => $ins, 'cantidad' => 1)));
revisar('apagado: tampoco deja grabar', $c === 403, "código $c");
list(, $b) = pedir(BASE . '/Caja/catalogo');
revisar('apagado: el catálogo de la Caja lo dice', (json($b)['config']['ingreso_mercaderia'] ?? null) === false);
pedir(BASE . '/Configuraciones/guardar', array('caja_ingreso_mercaderia_web' => '1', '_casillas' => 'caja_ingreso_mercaderia_web'));
list(, $b) = pedir(BASE . '/Caja/catalogo');
revisar('encendido otra vez', uno('SELECT (caja_ingreso_mercaderia_web IS TRUE) FROM configuracion LIMIT 1') === 't' && (json($b)['config']['ingreso_mercaderia'] ?? null) === true);

terminar('ingreso de mercadería');
