<?php
/**
 * Prueba de los informes por correo (v1.65.4) con un servidor de correo de PRUEBA (tests/smtp_prueba.py): no sale
 * nada a internet, los correos quedan como archivos. ¡GRABA! Solo con una COPIA de la base y con la web levantada con la
 * cuenta de respaldo apuntando al servidor de prueba:
 *
 *   MIPDV_SMTP_HOST=127.0.0.1 MIPDV_SMTP_PORT=2526 MIPDV_SMTP_USER=respaldo@prueba.cl MIPDV_SMTP_PASS=clave-respaldo \
 *   MIPDV_SMTP_CRYPTO=ninguno RESTO_DEV_BASE=copia php -S 127.0.0.1:8011 router.php
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/correo_test.php http://127.0.0.1:8011/index.php COPIA
 *
 * Revisa:
 *  - con la clave mala de la empresa y sin cuenta de respaldo: no envía y dice por qué (clave incorrecta, 535);
 *  - con la cuenta de respaldo (MIPDV_SMTP_*): envía igual con esa cuenta;
 *  - gerencia (otro usuario) no puede cambiar el servidor de correo; DATAMAULE sí, y la clave no aparece en la página;
 *  - con la clave buena: "Probar envío", el aviso de anulación y el cierre de caja llegan al correo de destino.
 * Crea el usuario 9988 GERENTE PRUEBA (gerencia) en la copia. Supone que DATAMAULE es el usuario 1.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba graba. Córrela solo contra una COPIA de la base (ver el comentario del archivo).\n";
	exit(1);
}
const PARA = 'pruebasoporte8700@gmail.com';
function sql($q)
{
	return trim((string)shell_exec(getenv('PRUEBA_PSQL') . ' -At -c ' . escapeshellarg($q) . ' 2>&1'));
}
$carpeta = sys_get_temp_dir() . '/correo_prueba_' . getmypid();
$sinks = array();
function sink($puerto, $sub, $clave)
{
	global $carpeta, $sinks;
	$p = proc_open(array('python3', __DIR__ . '/smtp_prueba.py', (string)$puerto, "$carpeta/$sub", $clave), array(), $tuberias);
	$sinks[] = $p;
	for ($i = 0; $i < 40; $i++) { $s = @fsockopen('127.0.0.1', $puerto, $e, $es, 0.2); if ($s) { fclose($s); return; } usleep(100000); }
}
function correos($sub)
{
	global $carpeta;
	return array_map('file_get_contents', glob("$carpeta/$sub/*.eml") ?: array());
}
register_shutdown_function(function () use (&$sinks, &$carpeta) {
	foreach ($sinks as $p) { proc_terminate($p); proc_close($p); }
	foreach (glob("$carpeta/*/*.eml") ?: array() as $f) unlink($f);
	foreach (glob("$carpeta/*") ?: array() as $d) rmdir($d);
	if (is_dir($carpeta)) rmdir($carpeta);
});

sql("UPDATE configuracion SET servidor_correo = '127.0.0.1', puerto_correo = 2525, correo_sistema = 'empresa@prueba.cl',
	clave_correo_electronico = 'clave-mala', correo_ssl = false, usar_correo_electronico = true, informar_anulaciones_mail = true,
	correo_electronico = '" . PARA . "', inventario_cierre_caja = false, pass_admin = ''");
sql("UPDATE configuracion SET admin_anular_venta_web = false");
sql("UPDATE caja SET cerrada = true WHERE cerrada IS NOT TRUE");
sql("DELETE FROM usuario WHERE id_usuario = 9988; INSERT INTO usuario (id_usuario, nombre_usuario, clave, esadmin, esgarzon, id_rol, vigente) VALUES (9988, 'GERENTE PRUEBA', '98765', true, false, 1, true)");
sink(2525, 'empresa', 'clave-buena');

echo "Clave mala de la empresa, sin cuenta de respaldo (apagada):\n";
entrar(1);
list($c, $b) = pedir(BASE . '/Configuraciones/probarCorreo', array('correos' => PARA));
$r = json($b);
revisar('no envía', empty($r['ok']), $b);
revisar('y dice por qué: la clave de la empresa no es correcta (535)', strpos($r['detalle'] ?? '', 'clave del correo no son correctos') !== false, $b);
revisar('y que la cuenta del servidor no respondió', strpos($r['detalle'] ?? '', 'cuenta del servidor: no se pudo conectar') !== false, $b);

echo "Con la cuenta de respaldo del servidor (MIPDV_SMTP_*):\n";
sink(2526, 'respaldo', 'clave-respaldo');
list($c, $b) = pedir(BASE . '/Configuraciones/probarCorreo', array('correos' => PARA));
$r = json($b);
revisar('envía con la cuenta del servidor y lo dice', !empty($r['ok']) && strpos($r['detalle'], 'con la cuenta del servidor') !== false, $b);
$m = correos('respaldo');
revisar('el correo llegó al servidor de respaldo, para ' . PARA, count($m) === 1 && strpos($m[0], PARA) !== false && strpos($m[0], 'respaldo@prueba.cl') !== false, count($m) . ' correos');

echo "Quién cambia el servidor de correo:\n";
entrar(9988);
pedir(BASE . '/Configuraciones/guardar', array('servidor_correo' => 'otro.servidor.cl', 'correo_sistema' => 'x@y.cl', 'puerto_correo' => 25, 'clave_correo_nueva' => 'robada'));
revisar('gerencia (otro usuario) no lo cambia', sql("SELECT servidor_correo || '|' || clave_correo_electronico FROM configuracion") === '127.0.0.1|clave-mala');
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('y no ve el recuadro Servidor de correo', strpos($html, 'name="clave_correo_nueva"') === false);
entrar(1);
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('DATAMAULE ve el recuadro Servidor de correo', strpos($html, 'name="clave_correo_nueva"') !== false && strpos($html, 'Guardada (vacía = no cambiar)') !== false);
revisar('la clave guardada no aparece en la página', strpos($html, 'clave-mala') === false);
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('servidor_correo' => '127.0.0.1', 'correo_sistema' => 'no-es-correo', 'puerto_correo' => 2525));
revisar('un usuario que no es correo se rechaza', (json($b)['status'] ?? '') === 'error', $b);
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('servidor_correo' => '127.0.0.1', 'correo_sistema' => 'empresa@prueba.cl', 'puerto_correo' => 2525,
	'clave_correo_nueva' => 'clave-buena', '_casillas' => 'correo_ssl'));
revisar('DATAMAULE graba la clave nueva', (json($b)['status'] ?? '') === 'success' && sql('SELECT clave_correo_electronico FROM configuracion') === 'clave-buena', $b);
pedir(BASE . '/Configuraciones/guardar', array('servidor_correo' => '127.0.0.1', 'correo_sistema' => 'empresa@prueba.cl', 'puerto_correo' => 2525, 'clave_correo_nueva' => ''));
revisar('grabar con la clave vacía no la borra', sql('SELECT clave_correo_electronico FROM configuracion') === 'clave-buena');

echo "Con la clave buena de la empresa:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/probarCorreo', array('correos' => PARA));
$r = json($b);
revisar('"Probar envío" envía con la cuenta de la empresa', !empty($r['ok']) && strpos($r['detalle'], 'con la cuenta') === false, $b);

list($c, $b) = pedir(BASE . '/Caja/abrir/', array('fondo' => 1000));   // modo local: sin caja de Control de cajas
revisar('abre la caja', $c === 200, $b);
list(, $b) = pedir(BASE . '/Caja/catalogo'); $cat = json($b);
$prod = null; foreach ($cat['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['exento'])) { $prod = $p; break; }
$ef = null; foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $ef = $f; break; }
$doc = null; foreach ($cat['documentos'] ?? array() as $d) if (empty($d['electronico']) && empty($d['requiere_cliente']) && !empty($d['habilitado'])) { $doc = $d; break; }
$venta = array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1, 'id_cliente' => 0,
	'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA CORREO', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => (int)$ef['id_fpago'], 'monto' => $prod['precio'])), 'token' => bin2hex(random_bytes(16)));
$ch = curl_init(BASE . '/Caja/vender');
curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
	CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($venta), CURLOPT_TIMEOUT => 60,
	CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
$b = (string)curl_exec($ch); curl_close($ch);
$idVenta = (int)(json($b)['id_venta'] ?? 0);
revisar('vende', $idVenta > 0, substr($b, 0, 300));
list($c, $b) = pedir(BASE . '/Caja/anular', array('id_venta' => $idVenta, 'motivo' => 'Prueba de correo', 'autorizacion' => ''));
revisar('anula y manda el aviso por correo', !empty(json($b)['correo']['ok']), substr($b, 0, 400));
list($c, $b) = pedir(BASE . '/Caja/cerrar', array('efectivo_contado' => 1000, 'fondo_siguiente' => 0));
revisar('cierra la caja y manda el cierre por correo', $c === 200 && !empty(json($b)['correo']['ok']), substr($b, 0, 400));

$m = correos('empresa');
$asuntos = implode(' | ', array_map(function ($t) { return preg_match('/^Subject: (.*)$/mi', $t, $x) ? iconv_mime_decode($x[1], 0, 'UTF-8') : '?'; }, $m));
revisar('llegaron 3 correos a ' . PARA . ' desde empresa@prueba.cl', count($m) === 3 && count(array_filter($m, function ($t) { return strpos($t, PARA) !== false && strpos($t, 'empresa@prueba.cl') !== false; })) === 3, $asuntos);
revisar('prueba, anulación y cierre de caja', stripos($asuntos, 'Prueba de correo') !== false && stripos($asuntos, 'Anulación') !== false && stripos($asuntos, 'Cierre de caja') !== false, $asuntos);
echo "  asuntos: $asuntos\n";

terminar('informes por correo');
