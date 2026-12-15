<?php
/**
 * Ayudas compartidas por las pruebas automáticas (v1.27.0).
 *   - entrar(): entra con el login local (/login/dev, primer usuario) y deja la clave anti-CSRF lista.
 *   - pedir($url, $post): GET o POST con la misma sesión; devuelve array(código, cuerpo).
 *   - revisar($nombre, $ok, $detalle): anota una prueba; terminar() muestra el resumen y sale con 0 (todo bien) o 1.
 * La dirección se puede cambiar con el primer argumento: php tests\algo_test.php http://localhost:8082/index.php
 */
error_reporting(E_ALL);
date_default_timezone_set(getenv('RESTO_ZONA_HORARIA') ?: 'America/Santiago');   // la misma hora que la web (index.php)
if (!defined('BASE')) define('BASE', rtrim($GLOBALS['argv'][1] ?? 'http://localhost:8001/index.php', '/'));
$GLOBALS['__cookies'] = tempnam(sys_get_temp_dir(), 'prueba');
$GLOBALS['__token'] = '';
$GLOBALS['__fallas'] = array();
$GLOBALS['__total'] = 0;
register_shutdown_function(function () { @unlink($GLOBALS['__cookies']); });

function pedir($url, $post = null, $conToken = true, $cabeceras = array())
{
	// v1.64.0: abrir la Caja exige elegir una caja de Control de cajas (pedido de Carlos, 04-12-2026). Las pruebas que abren
	// sin decir cuál usan la primera que ofrece la Caja, como lo haría el cajero.
	if (is_array($post) && substr($url, -strlen('/Caja/abrir')) === '/Caja/abrir' && empty($post['id_control_caja'])) {
		list(, $b) = pedir(substr($url, 0, -strlen('/abrir')) . '/cajasParaAbrir');
		$ap = json_decode($b, true);
		$primera = is_array($ap) && !empty($ap['cajas_control'][0]) ? $ap['cajas_control'][0] : array();
		if (!empty($primera['id'])) $post['id_control_caja'] = (int)$primera['id'];
	}
	$ch = curl_init($url);
	$h = array('X-Requested-With: XMLHttpRequest');
	if ($conToken && $GLOBALS['__token']) $h[] = 'X-CSRF-Token: ' . $GLOBALS['__token'];
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'],
		CURLOPT_COOKIEFILE => $GLOBALS['__cookies'], CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => array_merge($h, $cabeceras)));
	if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post)); }
	$cuerpo = (string)curl_exec($ch);
	$codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($codigo, $cuerpo);
}

/** GET sin la cabecera de AJAX (como cuando se abre la página en el navegador). Devuelve array(código, cuerpo, Location). */
function abrirPagina($url)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'],
		CURLOPT_COOKIEFILE => $GLOBALS['__cookies'], CURLOPT_TIMEOUT => 60));
	$r = (string)curl_exec($ch);
	$codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$tam = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
	curl_close($ch);
	$loc = preg_match('/^Location:\s*(\S+)/mi', substr($r, 0, $tam), $m) ? $m[1] : '';
	return array($codigo, substr($r, $tam), $loc);
}

/** Entra con el login local. $idUsuario = null: el primer usuario de la lista (gerencia en la base de pruebas). */
function entrar($idUsuario = null)
{
	salir();
	list($c, $html) = pedir(BASE . '/login/dev', null, false);
	$hay = $c === 200 && preg_match('/name="token" value="([a-f0-9]+)".*?name="id_usuario" value="(\d+)"/s', $html, $m);
	// Otro usuario: la clave de la página es la misma para todos; tiene que estar en la lista
	if ($hay && $idUsuario !== null) {
		$hay = strpos($html, 'name="id_usuario" value="' . (int)$idUsuario . '"') !== false;
		$m[2] = (int)$idUsuario;
	}
	if (!$hay) {
		echo "No pude entrar por " . BASE . "/login/dev (código $c). ¿Está prendida la web y en modo local (RESTO_CONEXION=2)?\n";
		exit(1);
	}
	pedir(BASE . '/login/dev', array('token' => $m[1], 'id_usuario' => $m[2]), false);
	// La clave anti-CSRF sale de una página con menú: el Dashboard o, si el rol no lo tiene, Mi perfil (la ven todos)
	foreach (array('/Dashboard', '/PerfilDeUsuario') as $pagina) {
		list($c, $html) = pedir(BASE . $pagina, null, false);
		if (preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t)) break;
	}
	if (empty($t)) { echo "Entré, pero no cargó ninguna página con menú (código $c)\n"; exit(1); }
	$GLOBALS['__token'] = $t[1];
	return $t[1];
}

/**
 * 15-12-2026: autorización de administrador para anular en la Caja, como la manda la pantalla: {id_usuario: 0, clave}
 * (0 = la clave de administración de Configuraciones). La clave va en PRUEBA_CLAVE_ADMIN (nunca en el código); sin ella
 * devuelve '' y la prueba avisa que se salta la anulación.
 */
function autorizacion_admin()
{
	$clave = (string)getenv('PRUEBA_CLAVE_ADMIN');
	return $clave !== '' ? array('id_usuario' => 0, 'clave' => $clave) : '';
}

/** Cierra la sesión de las pruebas (borra las cookies): sirve para probar qué pasa con la sesión vencida. */
// v1.93.0: al terminar cada prueba (también si corta con exit) se cierra su sesión: así la siguiente prueba puede entrar con
// el mismo usuario sin que la regla "un usuario en un solo equipo" lo vea abierto en otro equipo
register_shutdown_function(function () { if (!empty($GLOBALS['__cookies'])) salir(); });

function salir()
{
	// v1.93.0: un usuario en un solo equipo se aplica siempre: se cierra la sesión de verdad (suelta el usuario) antes de
	// borrar las cookies; si no, el siguiente ingreso con otro usuario de la misma prueba lo encuentra "en otro equipo"
	clearstatcache(true, $GLOBALS['__cookies']);   // filesize() queda en caché y diría 0 aunque curl ya escribió
	if (defined('BASE') && is_file($GLOBALS['__cookies']) && filesize($GLOBALS['__cookies']) > 0) @pedir(BASE . '/Login/logout_ci', null, false);
	file_put_contents($GLOBALS['__cookies'], '');
	$GLOBALS['__token'] = '';
}

function json($cuerpo)
{
	$j = json_decode($cuerpo, true);
	return $j === null ? array() : $j;
}

function revisar($nombre, $ok, $detalle = '')
{
	$GLOBALS['__total']++;
	echo ($ok ? '  ok   ' : '  FALLA') . " $nombre" . (!$ok && $detalle !== '' ? "\n         -> $detalle" : '') . "\n";
	if (!$ok) $GLOBALS['__fallas'][] = $nombre;
}

function terminar($titulo)
{
	$f = $GLOBALS['__fallas'];
	if ($f) { echo count($f) . ' de ' . $GLOBALS['__total'] . " pruebas fallaron en $titulo\n"; exit(1); }
	echo 'OK: ' . $GLOBALS['__total'] . " pruebas de $titulo sin fallas\n";
	exit(0);
}
