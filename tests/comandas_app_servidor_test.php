<?php
/**
 * Prueba v1.81.3 (pedido del usuario: "que pregunte cada 3, y que imprima desde la app cuando tenga la caja abierta, no
 * importa si no está en la caja o está en el login"): las comandas y precuentas de la app de garzones (API2) las imprime
 * el servidor:
 *  - desde cualquier pantalla de la web (Caja/comandasAppServidor, la llama menuTop.php cada 3 s);
 *  - sin nadie conectado (php index.php Caja trabajarApp, cron cada minuto);
 *  - solo con una caja web abierta (de cualquier usuario) y la opción encendida; sin caja quedan esperando.
 * Simula un agente de impresión conectado: lo impreso queda en cola_impresion. Cambia la COPIA (la deja como estaba).
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" PRUEBA_SRV=localhost PRUEBA_BD=copia php tests/comandas_app_servidor_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba cambia la base. Córrela solo contra una COPIA.\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
$srv = getenv('PRUEBA_SRV') ?: '';
$bd = getenv('PRUEBA_BD') ?: '';
if ($psql === '' || $srv === '' || $bd === '') { echo "(Faltan PRUEBA_PSQL, PRUEBA_SRV y PRUEBA_BD: no se corrió)\nOK: 0 pruebas de comandas de la app por el servidor (omitida)\n"; exit(0); }
function sql($q) { return trim(preg_replace('/\R?INSERT 0 1$|\R?UPDATE \d+$/', '', trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')))); }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
	return array($c, json($b), $b);
}
function servidor($local = false) { list($c, $b) = pedir(BASE . '/Caja/comandasAppServidor', $local ? array('local' => '1') : array()); return array($c, json($b) ?: array('crudo' => substr($b, 0, 300))); }
function cola($desde) { return array_filter(explode("\n", sql("SELECT destino FROM cola_impresion WHERE id_cola > $desde ORDER BY id_cola"))); }
function pendientes($cot) { return (int)sql("SELECT count(*) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND desde_android IS TRUE AND impreso IS NOT TRUE"); }

entrar();
list(, $b) = pedir(BASE . '/Caja/estado');
if (strpos($b, '"caja":null') !== false) pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
$caja = (int)sql("SELECT id_caja FROM caja WHERE cerrada IS NOT TRUE AND nombre_computador = 'CAJA WEB' ORDER BY id_caja DESC LIMIT 1");
revisar('hay una caja web abierta', $caja > 0);
list(, $b) = pedir(BASE . '/Caja/mesas');
$mesa = 0;
foreach (json($b)['mesas'] ?? array() as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva']) && $m['id_recinto'] > 0) { $mesa = (int)$m['id_mesa']; break; }
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$prod = null;
foreach (json($b)['productos'] ?? array() as $p) if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && empty($p['segun_stock'])) { $prod = $p; break; }
revisar('hay mesa libre y producto', $mesa > 0 && $prod);
if (!$mesa || !$prod) terminar('comandas de la app por el servidor');
list($c) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(array(
	'id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'notas_agregados' => new stdClass(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
$cot = (int)sql("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $mesa AND pagado IS NOT TRUE AND esanulado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
revisar('la mesa tiene un pedido', $c === 200 && $cot > 0);
// Lo que graba la app (recibirNuevaCotizacion.php con imprimir = 1) y su precuenta (generarPrecuenta.php)
$p1 = (int)$prod['id_producto'];
$lineaApp = function () use ($cot, $p1) {
	sql("INSERT INTO detalle_cotizacion (id_cotizacion, id_producto, cantidad, bruto_un, total_bruto, subtotal, neto, iva, mensaje, desde_android, impreso, descuento, descuento_porcentual, fecha_movimiento)
		VALUES ($cot, $p1, 1, 1000, 1000, 1000, 840, 160, '', true, false, 0, 0, now())");
};
$agente = (int)sql("INSERT INTO agente_impresion (nombre, token_hash, impresoras, ultimo_contacto) VALUES ('AGENTE PRUEBA', 'x', '[]', now() + interval '1 day') RETURNING id_agente");
$antes = sql("SELECT coalesce(imprimir_comandas_app::text, 'NULL') || '|' || coalesce(imprimir_comandas_app_forzar::text, 'NULL') FROM configuracion LIMIT 1");

// 1. v1.124.2 (pedido del usuario): la opción ya no se puede apagar: aunque la columna esté apagada, se imprime
sql("UPDATE configuracion SET imprimir_comandas_app = NULL, imprimir_comandas_app_forzar = NULL");
$lineaApp();
list($c, $r) = servidor();
revisar('siempre encendida: aunque la columna esté apagada, el servidor la toma', $c === 200 && empty($r['apagada']) && pendientes($cot) === 0
	&& count($r['comandas'] ?? array()) === 1, json_encode($r));

// 2. Desde otra pantalla (como el Dashboard): imprime el servidor
$lineaApp();
sql("SELECT add_precuenta_api($cot, 1, 0)");
$c0 = (int)sql('SELECT coalesce(max(id_cola), 0) FROM cola_impresion');
list($c, $r) = servidor();
revisar('desde otra pantalla: imprime la comanda', $c === 200 && count($r['comandas'] ?? array()) === 1 && !empty($r['comandas'][0]['impresion'][0]['ok']), json_encode($r));
revisar('y la precuenta', count($r['precuentas'] ?? array()) === 1 && !empty($r['precuentas'][0]['ok']), json_encode($r));
$q = cola($c0);
revisar('quedan en la cola del agente (comanda y precuenta)', count($q) === 2, implode(', ', $q));
revisar('las líneas quedan impresas', pendientes($cot) === 0);
list(, $r) = servidor();
revisar('no se imprime dos veces', empty($r['comandas']) && empty($r['precuentas']), json_encode($r));
$bytes = base64_decode(sql("SELECT datos_b64 FROM cola_impresion WHERE id_cola > $c0 ORDER BY id_cola DESC LIMIT 1"));
revisar('la precuenta lleva el producto y el total', stripos($bytes, 'PRECUENTA') !== false && stripos($bytes, 'TOTAL') !== false, substr(preg_replace('/[^\x20-\x7E]+/', ' ', $bytes), 0, 200));

// 3. Sin caja abierta: no imprime, queda esperando
sql("UPDATE caja SET cerrada = true WHERE id_caja = $caja");
$lineaApp();
list($c, $r) = servidor();
revisar('sin caja abierta: no imprime y queda esperando', $c === 200 && !empty($r['sin_caja']) && pendientes($cot) === 1, json_encode($r));
sql("UPDATE caja SET cerrada = false WHERE id_caja = $caja");

// 3b. v1.81.4: sin agente en la cola (como el local del usuario: imprime con el programa del equipo, localhost:5050)
sql("UPDATE agente_impresion SET ultimo_contacto = now() - interval '1 day' WHERE id_agente = $agente");
// v1.124.2: la batería tiene su propio agente conectado (AGENTE BATERIA): se pausan los otros durante este paso
$otros = sql("SELECT coalesce(string_agg(id_agente::text, ','), '') FROM agente_impresion WHERE id_agente <> $agente AND activo IS TRUE");
if ($otros !== '') sql("UPDATE agente_impresion SET activo = false WHERE id_agente IN ($otros)");
list($c, $r) = servidor(false);
revisar('sin agente y sin programa en el equipo: no toma nada', $c === 200 && !empty($r['sin_agente']) && pendientes($cot) === 1, json_encode($r));
sql("SELECT add_precuenta_api($cot, 1, 0)");
list($c, $r) = servidor(true);
$cm = $r['comandas'][0] ?? array();
revisar('con el programa del equipo: devuelve la comanda armada para él', $c === 200 && !empty($cm['local']) && !empty($cm['comanda_id']) && !empty($cm['grupos'][0]['operaciones']) && isset($cm['grupos'][0]['destino']['nombre']), json_encode($r));
$pr = $r['precuentas'][0] ?? array();
revisar('y la precuenta armada para él', !empty($pr['local']) && !empty($pr['operaciones']) && isset($pr['destino']['nombre']), json_encode($r));
revisar('las líneas quedan tomadas (no salen dos veces)', pendientes($cot) === 0);
list($c, $b) = pedir(BASE . '/Caja/comandaImpresa', array('comanda_id' => $cm['comanda_id'] ?? ''));
revisar('la pantalla avisa que salió (comandaImpresa)', $c === 200, $b);
$lineaApp();
$raizP = escapeshellarg(dirname(__DIR__));
$out = (string)shell_exec("cd $raizP && php index.php Caja trabajarApp 3 1 " . escapeshellarg($srv) . ' ' . escapeshellarg($bd) . ' 2>&1');
revisar('la consola sin agente no la toma: queda para la web', pendientes($cot) === 1 && strpos($out, 'sin agente') !== false, trim($out));
sql("UPDATE agente_impresion SET ultimo_contacto = now() + interval '1 day' WHERE id_agente = $agente");
if ($otros !== '') sql("UPDATE agente_impresion SET activo = true WHERE id_agente IN ($otros)");

// 4. Sin nadie conectado: la consola (cron) la imprime
salir();
$c0 = (int)sql('SELECT coalesce(max(id_cola), 0) FROM cola_impresion');
sql("SELECT add_precuenta_api($cot, 1, 0)");
$raiz = escapeshellarg(dirname(__DIR__));
$out = (string)shell_exec("cd $raiz && php index.php Caja trabajarApp 4 2 " . escapeshellarg($srv) . ' ' . escapeshellarg($bd) . ' 2>&1');
revisar('sin nadie conectado: la consola imprime la comanda', strpos($out, 'comanda de la app') !== false && pendientes($cot) === 0, trim($out));
revisar('y la precuenta', strpos($out, 'precuenta de la app') !== false && strpos($out, 'FALLÓ') === false, trim($out));
revisar('quedan en la cola del agente', count(cola($c0)) === 2, implode(', ', cola($c0)));
$out = (string)shell_exec("cd $raiz && php index.php Caja trabajarApp 3 1 " . escapeshellarg($srv) . ' ' . escapeshellarg($bd) . ' 2>&1');
revisar('la consola no repite lo ya impreso', trim($out) === '', trim($out));
$c = (int)trim((string)shell_exec('curl -s -o /dev/null -w "%{http_code}" ' . escapeshellarg(BASE . '/Caja/trabajarApp')));
revisar('trabajarApp no se abre por la web (solo consola)', $c === 404 || $c === 401 || $c === 302 || $c === 307, "código $c");

// Limpieza
list($a1, $a2) = explode('|', $antes);
sql("UPDATE configuracion SET imprimir_comandas_app = $a1, imprimir_comandas_app_forzar = $a2");
sql("DELETE FROM agente_impresion WHERE id_agente = $agente");
sql("UPDATE detalle_cotizacion SET impreso = true WHERE id_cotizacion = $cot");
entrar();
postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => $mesa, 'motivo' => 'prueba'));
terminar('comandas de la app por el servidor');
