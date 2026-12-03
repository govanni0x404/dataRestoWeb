<?php
/**
 * Proveedor de facturación de MENTIRA para tests/dte_pendientes_test.php (v1.61.0). Responde como Cloud Apps newDte:
 * - modo "fallar": [{"status":1,"retorno":"MOCK: ..."}]  (la venta queda pendiente de envío)
 * - modo "ok":     [{"status":0,"folio":N,"retorno":"<TED ...>","trackid":N}]
 * El modo lo escribe la prueba en <tmp>/dte_mock_modo. Nada sale a internet.
 *   php -S localhost:8098 tests/dte_mock.php
 */
$dir = sys_get_temp_dir();
$modo = trim((string)@file_get_contents($dir . '/dte_mock_modo')) ?: 'fallar';
header('Content-Type: application/json');
if ($modo !== 'ok') {
	echo json_encode(array(array('status' => 1, 'retorno' => 'MOCK: no hay folios disponibles para el tipo 39')));
	return true;
}
$f = $dir . '/dte_mock_folio';
$folio = (int)@file_get_contents($f) ?: 900000;
file_put_contents($f, (string)($folio + 1));
echo json_encode(array(array('status' => 0, 'folio' => $folio, 'trackid' => 555000 + $folio % 1000,
	'retorno' => '<TED version="1.0"><DD><RE>66666666-6</RE><TD>39</TD><F>' . $folio . '</F></DD><FRMT algoritmo="SHA1withRSA">MOCK</FRMT></TED>')));
return true;
