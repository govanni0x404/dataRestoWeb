<?php
/**
 * Proveedor de facturación de MENTIRA para tests/dte_pendientes_test.php (v1.61.0). Responde como Cloud Apps newDte:
 * - modo "fallar": [{"status":1,"retorno":"MOCK: ..."}]  (la venta queda pendiente de envío)
 * - modo "duplicado" (v1.107.0): [{"status":0,"folio":122259,"duplicado":1}] sin timbre: número interno ya usado
 * - modo "ok":     [{"status":0,"folio":N,"retorno":"<TED ...>","trackid":N}]
 * El modo lo escribe la prueba en <tmp>/dte_mock_modo. Nada sale a internet.
 *   php -S localhost:8098 tests/dte_mock.php
 */
$dir = sys_get_temp_dir();
$modo = trim((string)@file_get_contents($dir . '/dte_mock_modo')) ?: 'fallar';
header('Content-Type: application/json');
// v1.107.0: anota el número interno (folioInterno) que llegó, para tests/dte_renumerar_test.php
if (preg_match('/"folioInterno"\s*:\s*"?(\d+)/', (string)file_get_contents('php://input'), $m)) file_put_contents($dir . '/dte_mock_ultimo', $m[1]);
// v1.107.0: modo "duplicado": ese número interno ya se usó en el terminal (responde el folio de OTRO documento, sin timbre)
if ($modo === 'duplicado') {
	echo json_encode(array(array('status' => 0, 'folio' => 122259, 'duplicado' => 1, 'retorno' => 'Documento duplicado')));
	return true;
}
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
