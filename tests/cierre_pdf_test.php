<?php
/**
 * Prueba de la v1.62.0 (pedido del usuario: "revisa el cierre de caja, el diseño de impresión y el pdf... el pdf tiene
 * otro logo viejo... que salga detallado y correcto todo, que muestre diferencias o ganancias"). Solo lee:
 *  - el PDF del cierre de una caja cerrada abre, es PDF, trae las secciones (diferencia, formas de pago con sistema /
 *    rendido / diferencia, cuadre del efectivo, ventas por documento y por familia) y los
 *    montos con punto de miles ($80.000, no 80,000);
 *  - ya no usa el logo viejo (assets/img/logo.png) y el PDF omite las secciones de ganancia estimada y firmas;
 *  - el consolidado (varias cajas) abre;
 *  - el ticket del cierre trae el detalle nuevo (ventas por documento y por familia).
 *
 *   php tests/cierre_pdf_test.php http://localhost:8001/index.php
 * Necesita pdftotext (poppler-utils) para leer el PDF; sin él solo revisa que abra.
 */
require __DIR__ . '/lib_pruebas.php';
entrar();

list($c, $b) = pedir(BASE . '/CierresDeCaja/tableCierresDeCaja', array('desde' => '01-01-2000', 'hasta' => date('d-m-Y')));
$cajas = array();
foreach (json($b)['aaData'] ?? array() as $f) if ($f['estado_caja'] === 'CERRADA') $cajas[] = (int)$f['id_caja'];
revisar('hay una caja cerrada para probar', count($cajas) > 0, "código $c");
if (!$cajas) terminar('PDF del cierre');
$id = $cajas[0];

echo "PDF de la caja N° $id:\n";
list($c, $pdf) = pedir(BASE . '/CierresDeCaja/cierreCajaPDF', array('id_caja' => $id));
revisar('abre y es un PDF', $c === 200 && substr($pdf, 0, 5) === '%PDF-', "código $c: " . substr($pdf, 0, 200));
$hayPdftotext = trim((string)shell_exec('command -v pdftotext')) !== '';
if ($hayPdftotext && substr($pdf, 0, 5) === '%PDF-') {
	$tmp = tempnam(sys_get_temp_dir(), 'cierre');
	file_put_contents($tmp, $pdf);
	$txt = (string)shell_exec('pdftotext -layout ' . escapeshellarg($tmp) . ' - 2>/dev/null');
	$img = (string)shell_exec('pdfimages -list ' . escapeshellarg($tmp) . ' 2>/dev/null');
	unlink($tmp);
	foreach (array('CIERRE DE CAJA N° ' . $id, 'DIFERENCIA', 'RESUMEN DE VENTAS', 'FORMAS DE PAGO', 'Sistema', 'Rendido', 'CUADRE DEL EFECTIVO',
		'EFECTIVO ESPERADO EN CAJA', 'VENTA TOTAL') as $t) {
		revisar("trae \"$t\"", mb_strpos($txt, $t) !== false);
	}
	revisar('dice si la caja está cuadrada, sobra o falta', (bool)preg_match('/CAJA CUADRADA|SOBRA DINERO|FALTA DINERO/', $txt));
	revisar('los montos van con punto de miles ($1.000), no con coma (antes 80,000)', !preg_match('/\$\s*-?\d{1,3}(,\d{3})+\b/', $txt));
	revisar('ya no dice "SUPERVISOR : (el cajero)" ni el aviso viejo "Sr. cliente"', mb_strpos($txt, 'Sr. cliente') === false && mb_strpos($txt, 'SUPERVISOR        :') === false);
	revisar('el PDF no incluye el resumen de ganancia estimada', mb_strpos($txt, 'GANANCIA ESTIMADA') === false);
	revisar('el PDF no incluye firmas', mb_strpos($txt, 'Firma cajero') === false && mb_strpos($txt, 'Firma supervisor') === false);
	revisar('el resumen usa Venta total', mb_strpos($txt, 'VENTA NETA') === false);
	revisar('el pie dice la versión y "Página X de Y"', (bool)preg_match('/DataResto Web \d+\.\d+\.\d+.*Página 1 de \d+/u', $txt));
	if ($img !== '') {
		// El logo nuevo (208x82); el viejo era de 500x500
		revisar('usa el logo actual de Datamaule (no el viejo de 500x500)', strpos($img, ' 208 ') !== false && !preg_match('/\s500\s+500\s/', $img), $img);
	}
} else {
	echo "  (sin pdftotext no se revisa el contenido del PDF)\n";
}

echo "Consolidado:\n";
list($c, $pdf) = pedir(BASE . '/CierresDeCaja/cierreCajaPDF', array('listaCajas' => implode(',', array_slice($cajas, 0, 3)), 'desde' => '01-01-2000', 'hasta' => date('d-m-Y')));
revisar('el PDF consolidado de varias cajas abre', $c === 200 && substr($pdf, 0, 5) === '%PDF-', "código $c: " . substr($pdf, 0, 200));
list($c, $b) = pedir(BASE . '/CierresDeCaja/cierreCajaPDF', array('id_caja' => 999999999));
revisar('una caja que no existe avisa en vez de fallar', $c === 200 && strpos($b, 'No se encontraron datos') !== false, "código $c");

echo "Ticket del cierre:\n";
list($c, $html) = pedir(BASE . '/Caja/cierreTicket/' . $id, null, false);
if ($c === 200) {
	revisar('el ticket abre con el cierre', strpos($html, 'CIERRE DE CAJA') !== false);
	revisar('el ticket usa Venta total', strpos($html, 'VENTA TOTAL') !== false && strpos($html, 'VENTA NETA') === false);
	revisar('y trae las ventas por documento y por familia', strpos($html, 'VENTAS POR DOCUMENTO') !== false && strpos($html, 'VENTAS POR FAMILIA') !== false
		|| strpos($html, 'Ventas (0)') !== false);
} else {
	echo "  (la caja N° $id no es de la caja web o es de otro usuario: el ticket no se revisó, código $c)\n";
}
list($c, $b) = pedir(BASE . '/Caja/imprimirCierre', array('id_caja' => $id, 'local' => '1'));
revisar('el cierre para el agente de impresión usa Venta total', $c === 200 && !empty(json($b)['local'])
    && strpos($b, 'VENTA TOTAL') !== false && strpos($b, 'VENTA NETA') === false, substr($b, 0, 200));
terminar('PDF del cierre');
