<?php
/**
 * v1.125.0 (pedido del usuario: "quita 'Completar solos los pagos con tarjeta y otros', eso se toma desde las formas de
 * pago: 'Es consolidado en caja'; marcada, el monto de esa forma de pago sale en el recuadro del cierre; desmarcada sale
 * en 0 para que el cajero lo añada"). Revisa:
 *  - la migración 20261229100000 (fpago.es_consolidado_caja_web, con lo que tenía Configuraciones);
 *  - Mantención > Formas de pago la lista y la graba (marcar y desmarcar), sin tocar lo demás de la forma de pago;
 *  - la Caja (Caja/estado, lo que usa la pestaña Cierre) trae "consolidado" en cada forma de pago, según su casilla;
 *  - Configuraciones ya no muestra "Completar solos los pagos con tarjeta y otros".
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/fpago_consolidado_test.php http://localhost:8002/index.php COPIA
 * ¡Vende con tarjeta y cambia Formas de pago (las deja como estaban)! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba vende y cambia Formas de pago: córrela solo contra una COPIA de la base (… COPIA)\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de Es consolidado en caja (omitida)\n"; exit(0); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}
function formas() { list(, $b) = pedir(BASE . '/FormasDePago/ListadoDeFormasDePago'); $r = array(); foreach (json($b)['aaData'] ?? array() as $f) $r[(int)$f['id_fpago']] = $f; return $r; }
function enCaja($id) { list(, $b) = pedir(BASE . '/Caja/estado'); foreach (json($b)['caja']['por_forma_pago'] ?? array() as $f) if ((int)$f['id_fpago'] === $id) return $f; return null; }

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Migración:\n";
revisar('existe fpago.es_consolidado_caja_web', uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'fpago' AND column_name = 'es_consolidado_caja_web'") === '1');
revisar('su valor por defecto es marcada (true)', uno("SELECT column_default FROM information_schema.columns WHERE table_name = 'fpago' AND column_name = 'es_consolidado_caja_web'") === 'true');
$efe = (int)uno("SELECT COALESCE(vueltofpago, 0) FROM configuracion LIMIT 1");
$esEfe = $efe > 0 ? "id_fpago = $efe" : "nombre_fpago ILIKE '%EFECTIVO%'";
// (No se compara cada forma con la configuración vieja: en una copia de una base en uso el usuario ya pudo cambiarlas)
// v1.125.1: migración 20261229110000
// v1.125.2: migración 20261229120000 (todas consolidadas menos el efectivo)
revisar('las demás formas de pago vienen marcadas', uno("SELECT count(*) FROM fpago WHERE NOT ($esEfe) AND es_consolidado_caja_web IS FALSE") === '0',
	uno("SELECT string_agg(nombre_fpago, ', ') FROM fpago WHERE NOT ($esEfe) AND es_consolidado_caja_web IS FALSE"));
// (El efectivo puede venir marcado: el usuario lo elige en Formas de pago; abajo la prueba lo desmarca y lo deja como estaba)

echo "Formas de pago:\n";
// Una tarjeta (no efectivo, no cortesía, no crédito) para vender y probar
$tarjeta = (int)uno("SELECT id_fpago FROM fpago WHERE vigente IS TRUE AND escortesia IS NOT TRUE AND nombre_fpago ILIKE '%TARJETA%' ORDER BY id_fpago LIMIT 1");
revisar('hay una tarjeta vigente', $tarjeta > 0);
if (!$tarjeta) terminar('Es consolidado en caja');
$f = formas()[$tarjeta] ?? array();
revisar('el listado trae la columna "consolidado"', isset($f['consolidado']) && in_array($f['consolidado'], array('SI', 'NO'), true), json_encode($f));
$fila = uno("SELECT nombre_fpago || '|' || (escortesia IS TRUE)::int || '|' || (vigente IS TRUE)::int || '|' || (permite_propina IS TRUE)::int || '|' || (es_consolidado_caja_web IS NOT FALSE)::int FROM fpago WHERE id_fpago = $tarjeta");
list($nombre, $cort, $vig, $prop, $consAntes) = explode('|', $fila);
$grabar = function ($cons) use ($tarjeta, $nombre, $cort, $vig, $prop) {
	return pedir(BASE . '/FormasDePago/grabarNuevaFormaDePago', array('prod' => array('id_fpago' => $tarjeta, 'nombre_fpago' => $nombre,
		'escortesia' => (int)$cort, 'boleta_electronica' => 0, 'vigente' => (int)$vig, 'permite_propina' => (int)$prop,
		'pago_electronico' => uno("SELECT (pago_electronico_web IS TRUE)::int FROM fpago WHERE id_fpago = $tarjeta"), 'consolidado' => $cons)));
};
list($c, $b) = $grabar(0);
revisar('desmarcar "Es consolidado en caja" se graba', $c === 200 && uno("SELECT (es_consolidado_caja_web IS FALSE)::text FROM fpago WHERE id_fpago = $tarjeta") === 'true', "código $c: " . substr($b, 0, 200));
revisar('y el listado lo muestra (NO)', (formas()[$tarjeta]['consolidado'] ?? '') === 'NO');
revisar('sin cambiar el nombre ni lo demás', uno("SELECT nombre_fpago || '|' || (vigente IS TRUE)::int FROM fpago WHERE id_fpago = $tarjeta") === "$nombre|$vig");

echo "Caja (pestaña Cierre):\n";
list(, $b) = pedir(BASE . '/Caja/estado');
if (empty(json($b)['caja'])) {
	$ap = json($b); $control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$prod = null;
foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento'])) { $prod = $p; break; }
$doc = null;
foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
$enCatalogo = false;
foreach ($cat['formas_pago'] ?? array() as $x) if ((int)$x['id_fpago'] === $tarjeta) $enCatalogo = true;
revisar('hay producto, comprobante y la tarjeta en la Caja', $prod && $doc && $enCatalogo);
if (!$prod || !$doc || !$enCatalogo) { $grabar((int)$consAntes); terminar('Es consolidado en caja'); }
list($c, $r, $b) = postJson(BASE . '/Caja/vender', array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1,
	'id_cliente' => 0, 'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA CONSOLIDADO', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => $tarjeta, 'monto' => (int)$prod['precio'])), 'token' => bin2hex(random_bytes(16))));
revisar('se vende con la tarjeta', $c === 200 && !empty($r['id_venta']), "código $c: " . substr($b, 0, 200));
$x = enCaja($tarjeta);
revisar('desmarcada: la Caja la trae con consolidado = false (el cierre la deja en 0 para el cajero)', $x && $x['consolidado'] === false && $x['monto'] > 0, json_encode($x));
$grabar(1);
$x = enCaja($tarjeta);
revisar('marcada: consolidado = true (el cierre trae escrito el monto)', $x && $x['consolidado'] === true, json_encode($x));

$efeAntes = uno("SELECT string_agg(id_fpago || ':' || (es_consolidado_caja_web IS NOT FALSE), ',') FROM fpago WHERE $esEfe");
uno("UPDATE fpago SET es_consolidado_caja_web = false WHERE $esEfe");
list(, $b) = pedir(BASE . '/Caja/estado');
revisar('con el efectivo desmarcado: efectivo_consolidado = false', (json($b)['caja']['efectivo_consolidado'] ?? null) === false);
uno("UPDATE fpago SET es_consolidado_caja_web = true WHERE $esEfe");
list(, $b) = pedir(BASE . '/Caja/estado');
$cj = json($b)['caja'] ?? array();
revisar('efectivo marcado: efectivo_consolidado = true y trae el efectivo esperado', ($cj['efectivo_consolidado'] ?? null) === true && isset($cj['efectivo_esperado']), json_encode(array_intersect_key($cj, array('efectivo_consolidado' => 1, 'efectivo_esperado' => 1))));
foreach (explode(',', $efeAntes) as $par) { list($i, $v) = explode(':', $par); uno("UPDATE fpago SET es_consolidado_caja_web = $v WHERE id_fpago = $i"); }

echo "Configuraciones:\n";
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('ya no muestra "Completar solos los pagos con tarjeta y otros"', strpos($html, 'mostrar_recaudacion_cierre_no_efectivo') === false && strpos($html, 'Completar solos') === false);

// Como estaba
$grabar((int)$consAntes);
terminar('Es consolidado en caja');
