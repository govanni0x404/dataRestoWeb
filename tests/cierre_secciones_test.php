<?php
/**
 * v1.124.0 (pedido del usuario: "opciones para imprimir o no las ventas por familia y las ventas por documento" y
 * "cuando haya diferencia, explicar de forma sencilla por qué"). Con una caja cerrada que tenga ventas y diferencia:
 *  - la migración 20261228100000 (tres columnas en configuracion, encendidas);
 *  - encendidas: el ticket con diseño (cierreTicket), el texto para la impresora (imprimirCierre) y el PDF traen
 *    "Ventas por documento", "Ventas por familia" y "¿Por qué la diferencia?";
 *  - apagadas en Configuraciones: no salen en ninguno de los tres; encendidas otra vez, vuelven.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/cierre_secciones_test.php http://localhost:8002/index.php COPIA
 * ¡Cambia Configuraciones (y las deja encendidas al final)! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba cambia Configuraciones: córrela solo contra una COPIA de la base (… COPIA)\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de las secciones del cierre (omitida)\n"; exit(0); }
function uno($q) { $o = trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); $l = preg_split('/\R/', $o); return $l[0] ?? ''; }
$cols = array('ver_ventas_documento_cierre_web', 'ver_ventas_familia_cierre_web', 'ver_explicacion_diferencia_cierre_web');

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Migración:\n";
// Las de ventas vienen encendidas en una base recién migrada; en una copia quedan como las dejó el usuario: solo se revisa que existan
foreach (array_slice($cols, 0, 2) as $c) revisar("existe configuracion.$c", uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = '$c'") === '1');
revisar('las de ventas vienen marcadas en una base nueva (valor por defecto true)', uno("SELECT string_agg(column_default, ',') FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name IN ('ver_ventas_documento_cierre_web', 'ver_ventas_familia_cierre_web')") === 'true,true');
// v1.124.1 (pedido del usuario): "Explicar la diferencia" viene desmarcada (migración 20261228110000)
revisar('"Explicar la diferencia" viene desmarcada', uno("SELECT (ver_explicacion_diferencia_cierre_web IS FALSE)::text FROM configuracion LIMIT 1") === 'true');
revisar('y su valor por defecto es false', uno("SELECT column_default FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'ver_explicacion_diferencia_cierre_web'") === 'false');
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('Configuraciones la muestra desmarcada', (bool)preg_match('/name="ver_explicacion_diferencia_cierre_web" value="1"\s*>/', $html));
$id0 = (int)uno("SELECT c.id_caja FROM caja c WHERE c.cerrada IS TRUE AND c.nombre_computador = 'CAJA WEB' AND COALESCE(c.diferencia, 0) <> 0 ORDER BY c.id_caja DESC LIMIT 1");
if ($id0) {
	list(, $html) = pedir(BASE . '/CierresDeCaja/cierreTicket/' . $id0, null, false);
	revisar('desmarcada: el cierre con diferencia no trae la explicación', strpos(strip_tags($html), '¿Por qué la diferencia?') === false);
}
// Para revisar los tres formatos con todo encendido, se marcan las tres (como lo haría el usuario)
$todas = array('_casillas' => implode(',', $cols));
foreach ($cols as $x) $todas[$x] = '1';
pedir(BASE . '/Configuraciones/guardar', $todas);

// Una caja web cerrada con ventas y con diferencia (en la copia de DataRestoWeb, la N° 20)
$id = (int)uno("SELECT c.id_caja FROM caja c WHERE c.cerrada IS TRUE AND c.nombre_computador = 'CAJA WEB' AND COALESCE(c.diferencia, 0) <> 0
	AND EXISTS (SELECT 1 FROM venta v WHERE v.id_caja = c.id_caja) ORDER BY c.id_caja DESC LIMIT 1");
revisar('hay una caja cerrada con ventas y diferencia para probar', $id > 0);
if (!$id) terminar('secciones del cierre');
// Para imprimirCierre: que la caja tenga impresora (si no, responde "por el navegador" y no hay texto que revisar)
$imp = uno("SELECT nombre_dimpresion FROM dimpresion ORDER BY id_dimpresion LIMIT 1");
if ($imp !== '') uno("UPDATE configuracion SET nombre_impresora_cierre = " . "'" . str_replace("'", "''", $imp) . "'");

$leer = function () use ($id) {
	list(, $html) = pedir(BASE . '/CierresDeCaja/cierreTicket/' . $id, null, false);
	list(, $b) = pedir(BASE . '/CierresDeCaja/imprimirCierre', array('id_caja' => $id));
	$ops = json($b)['operaciones'] ?? null;
	$texto = $ops === null ? null : implode("\n", array_map(function ($o) { return $o['accion'] === 'texto' ? $o['valor'] : ''; }, $ops));
	list(, $pdf) = pedir(BASE . '/CierresDeCaja/cierreCajaPDF', array('id_caja' => $id));
	if (getenv('PRUEBA_CAPTURAS') && empty($GLOBALS['pdfGuardado'])) { file_put_contents(getenv('PRUEBA_CAPTURAS') . '/cierre-' . $id . '.pdf', $pdf); $GLOBALS['pdfGuardado'] = 1; }
	$tmp = tempnam(sys_get_temp_dir(), 'cierre');
	file_put_contents($tmp, $pdf);
	$txtPdf = (string)shell_exec('pdftotext -layout ' . escapeshellarg($tmp) . ' - 2>/dev/null');
	unlink($tmp);
	return array('ticket' => html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8'), 'texto' => $texto, 'pdf' => $txtPdf);
};
$hay = function ($l, $t) { return $l !== null && mb_stripos($l, $t) !== false; };

echo "Encendidas (caja N° $id):\n";
$a = $leer();
revisar('ticket con diseño: ventas por documento y por familia', $hay($a['ticket'], 'VENTAS POR DOCUMENTO') && $hay($a['ticket'], 'VENTAS POR FAMILIA'));
revisar('ticket con diseño: "¿Por qué la diferencia?" con lo que esperaba el sistema', $hay($a['ticket'], '¿Por qué la diferencia?') && $hay($a['ticket'], 'el sistema esperaba'),
	mb_substr(preg_replace('/\s+/', ' ', $a['ticket']), 0, 400));
if ($a['texto'] !== null) {
	revisar('texto para la impresora: las tres secciones', $hay($a['texto'], 'VENTAS POR DOCUMENTO') && $hay($a['texto'], 'VENTAS POR FAMILIA') && $hay($a['texto'], 'POR QUÉ LA DIFERENCIA'),
		mb_substr($a['texto'], 0, 300));
}
if (trim((string)shell_exec('command -v pdftotext')) !== '') {
	revisar('PDF: las tres secciones', $hay($a['pdf'], 'VENTAS POR DOCUMENTO') && $hay($a['pdf'], 'VENTAS POR FAMILIA') && $hay($a['pdf'], 'Por qué la diferencia'), mb_substr($a['pdf'], 0, 300));
}

echo "Apagadas en Configuraciones:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => implode(',', $cols)));
revisar('se apagan las tres casillas', $c === 200 && uno("SELECT (" . implode(' OR ', array_map(function ($x) { return "$x IS TRUE"; }, $cols)) . ")::text FROM configuracion LIMIT 1") === 'false', "código $c: " . substr($b, 0, 200));
$a = $leer();
revisar('ticket con diseño: ya no salen', !$hay($a['ticket'], 'VENTAS POR DOCUMENTO') && !$hay($a['ticket'], 'VENTAS POR FAMILIA') && !$hay($a['ticket'], 'Por qué la diferencia'), json_encode(array($hay($a['ticket'], 'VENTAS POR DOCUMENTO'), $hay($a['ticket'], 'VENTAS POR FAMILIA'), $hay($a['ticket'], 'Por qué la diferencia'))));
revisar('ticket con diseño: lo demás sigue (formas de pago y diferencia)', $hay($a['ticket'], 'FORMAS DE PAGO') && $hay($a['ticket'], 'DIFERENCIA'));
if ($a['texto'] !== null) revisar('texto para la impresora: ya no salen', !$hay($a['texto'], 'VENTAS POR DOCUMENTO') && !$hay($a['texto'], 'VENTAS POR FAMILIA') && !$hay($a['texto'], 'POR QUÉ'));
if (trim((string)shell_exec('command -v pdftotext')) !== '') {
	revisar('PDF: ya no salen', !$hay($a['pdf'], 'VENTAS POR DOCUMENTO') && !$hay($a['pdf'], 'VENTAS POR FAMILIA') && !$hay($a['pdf'], 'Por qué la diferencia'));
}
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('Configuraciones muestra las casillas desmarcadas', (bool)preg_match('/name="ver_ventas_familia_cierre_web" value="1"\s*>/', $html) && strpos($html, 'Explicar la diferencia') !== false);

echo "Encendidas otra vez:\n";
$post = array('_casillas' => implode(',', $cols));
foreach ($cols as $x) $post[$x] = '1';
pedir(BASE . '/Configuraciones/guardar', $post);
$a = $leer();
revisar('vuelven a salir', $hay($a['ticket'], 'VENTAS POR FAMILIA') && $hay($a['ticket'], 'Por qué la diferencia'));

terminar('secciones del cierre');
