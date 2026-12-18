<?php
/**
 * v1.119.0 (pedido del usuario: "en compras, la opción de ingresar los valores con neto o con IVA"). Revisa:
 *  - Configuraciones > Valores por defecto > Compras guarda "Valores de la compra" (configuracion.compra_valores_neto_web)
 *    y la pantalla Compras viene con esa opción elegida;
 *  - Insumos/ObtenerDatosInsumos trae los impuestos del insumo (IVA + adicional);
 *  - una compra con una línea neta y otra con IVA se graba con IVA: el neto x (1 + impuestos) y la otra igual que antes;
 *    el total de la compra es la suma con IVA y el stock sube lo comprado.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/compras_neto_test.php http://localhost:8002/index.php COPIA
 * ¡GRABA UNA COMPRA Y SUBE STOCK! Solo con una COPIA de la base (la carga tests/caja_control_prueba.sql: INSUMO BATERIA).
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba graba una compra. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"psql -h localhost -U postgres -d prueba_x\" php tests/compras_neto_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de compras netas (omitida)\n"; exit(0); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Preparar (solo en la COPIA):\n";
$ins = (int)uno("SELECT id_insumo FROM insumo WHERE nombre_insumo = 'INSUMO BATERIA' LIMIT 1");
$prov = (int)uno('SELECT min(id_proveedor) FROM proveedor');
$doc = (int)uno('SELECT min(id_tdocumento) FROM tdocumento WHERE para_compra IS TRUE');
revisar('hay insumo, proveedor y documento de compra', $ins > 0 && $prov > 0 && $doc > 0, "insumo $ins, proveedor $prov, documento $doc");
revisar('existe configuracion.compra_valores_neto_web (migración 20261226100000)',
	uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'compra_valores_neto_web'") === '1');
// IVA 19% + un adicional del 10% (ILA): 29% en total
$ila = (int)uno("SELECT id_impuesto FROM impuesto WHERE valor = 10 ORDER BY id_impuesto LIMIT 1");
uno("UPDATE insumo SET id_impto_iva = (SELECT id_impuesto FROM impuesto WHERE valor = 19 ORDER BY id_impuesto LIMIT 1), id_impto_adicional = $ila WHERE id_insumo = $ins");

echo "Configuraciones:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('compra_valores_neto_web' => '1'));
revisar('Grabar "Valores de la compra: Netos"', $c === 200 && (json($b)['status'] ?? '') !== 'error', "código $c: " . substr($b, 0, 200));
revisar('queda guardado en la base', uno('SELECT compra_valores_neto_web FROM configuracion LIMIT 1') === '1');
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('Configuraciones muestra la opción elegida', (bool)preg_match('/name="compra_valores_neto_web">\s*<option value="0">Con IVA<\/option>\s*<option value="1" selected>/', $html));
list(, $html) = pedir(BASE . '/Compras', null, false);
revisar('Compras viene con Netos elegido', strpos($html, "var valoresCompra = 'neto';") !== false);
pedir(BASE . '/Configuraciones/guardar', array('compra_valores_neto_web' => '7'));
revisar('un valor raro queda como Con IVA', uno('SELECT compra_valores_neto_web FROM configuracion LIMIT 1') === '0');
list(, $html) = pedir(BASE . '/Compras', null, false);
revisar('Compras viene con Con IVA elegido', strpos($html, "var valoresCompra = 'bruto';") !== false);

echo "Impuestos del insumo:\n";
list(, $b) = pedir(BASE . '/Insumos/ObtenerDatosInsumos', array('id_insumo' => $ins));
$d = json($b);
revisar('ObtenerDatosInsumos trae IVA + adicional = 29', isset($d[0]['pct_impuestos']) && abs((float)$d[0]['pct_impuestos'] - 29) < 0.001, substr($b, 0, 200));

echo "Compra con una línea neta y otra con IVA:\n";
$bodega = (int)uno('SELECT COALESCE(id_bodega_compra, 0) FROM configuracion LIMIT 1');
$stockAntes = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins");
$folio = (string)(900000 + (int)date('His'));
list($c, $b) = pedir(BASE . '/Compras/grabarCompraCompleta', array(
	'compra' => array('id_proveedor' => $prov, 'id_tdocumento' => $doc, 'numero_documento' => $folio, 'fecha' => date('d-m-Y'), 'id_bodega' => 0),
	'detalle' => array(
		array('id_insumo' => $ins, 'cantidad' => '2', 'valores' => 'neto', 'neto_unitario' => '1000', 'neto_total' => '2000'),
		array('id_insumo' => $ins, 'cantidad' => '1', 'bruto_unitario' => '1190', 'bruto_total' => '1190'),
		// total de la factura que no calza con cantidad x unitario: manda el total (3 x 333,33 = 1.000 neto)
		array('id_insumo' => $ins, 'cantidad' => '3', 'valores' => 'neto', 'neto_unitario' => '333', 'neto_total' => '1000'),
	)));
$r = json($b);
revisar('la compra se graba', $c === 200 && !empty($r['ok']), "código $c: " . substr($b, 0, 300));
$id = (int)($r['id_compra'] ?? 0);
$lineas = trim((string)shell_exec($psql . ' -At -c ' . escapeshellarg("SELECT cantidad || '|' || bruto_unitario || '|' || bruto_total FROM detalle_compra WHERE id_compra = $id ORDER BY id_detalle_compra") . ' 2>&1'));
$l = preg_split('/\R/', $lineas);
revisar('línea neta: 2 x 1.000 neto = 1.290 c/u y 2.580 con IVA', ($l[0] ?? '') === '2.00|1290.00|2580.00', $lineas);
revisar('línea con IVA: queda igual que antes (1.190)', ($l[1] ?? '') === '1.00|1190.00|1190.00', $lineas);
revisar('línea neta con total de factura: 1.000 neto = 1.290 con IVA (430 c/u)', ($l[2] ?? '') === '3.00|430.00|1290.00', $lineas);
revisar('total de la compra = suma con IVA (5.060)', uno("SELECT total FROM compra WHERE id_compra = $id") === '5060' && (int)($r['total'] ?? 0) === 5060,
	'base ' . uno("SELECT total FROM compra WHERE id_compra = $id") . ', respuesta ' . ($r['total'] ?? ''));
$stockDespues = (float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins");
revisar('el stock sube 6', abs(($stockDespues - $stockAntes) - 6) < 0.0001, "antes $stockAntes, después $stockDespues (bodega de compras $bodega)");

terminar('compras con valores netos');
