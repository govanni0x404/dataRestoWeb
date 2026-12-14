<?php
/**
 * v1.80.0: Configuraciones > Registros (solo el superusuario, rol 1 de la intranet) y la marca de empresa/usuario/ruta
 * en cada error del registro (core/MY_Log.php).
 *
 *   php tests/registros_test.php http://127.0.0.1:8020/index.php
 *
 * Usa /login/dev (solo desarrollo): el usuario 1 (rol 1) entra como superusuario; otro rol, no.
 * Provoca un error de base a propósito (consulta con una fecha inválida): usar una COPIA de la base.
 */
$base = rtrim($argv[1] ?? 'http://127.0.0.1:8020/index.php', '/');
$ok = 0; $mal = 0;
function chequeo($cond, $txt) { global $ok, $mal; if ($cond) { $ok++; echo "  OK   $txt\n"; } else { $mal++; echo "  MAL  $txt\n"; } }

function pedir($url, $jar, $post = null, &$codigo = null) {
	$c = curl_init($url);
	curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar,
		CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => array('X-Requested-With: XMLHttpRequest')));
	if ($post !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
	$r = curl_exec($c);
	$codigo = curl_getinfo($c, CURLINFO_HTTP_CODE);
	curl_close($c);
	return (string)$r;
}
function entrar($base, $id) {
	$jar = tempnam(sys_get_temp_dir(), 'reg');
	$h = pedir($base . '/login/dev', $jar);
	preg_match('/name="token" value="([^"]+)"/', $h, $m);
	pedir($base . '/login/dev', $jar, array('token' => $m[1] ?? '', 'id_usuario' => $id));
	pedir($base . '/Login/postLoginWarmup', $jar, array());   // migraciones de la copia
	return $jar;
}

echo "Superusuario (usuario 1, rol 1)\n";
$jar = entrar($base, 1);
$html = pedir($base . '/Configuraciones', $jar);
chequeo(strpos($html, 'id="tabRegistrosBtn"') !== false, 've la pestaña Registros');
chequeo(strpos($html, 'id="registros"') !== false, 'tiene el panel Registros');
$j = json_decode(pedir($base . '/Configuraciones/registros', $jar, null, $cod), true);
chequeo($cod === 200 && is_array($j) && isset($j['lineas'], $j['fechas']), 'Configuraciones/registros responde (' . $cod . ')');
chequeo(($j['fecha'] ?? '') === date('Y-m-d'), 'por defecto muestra hoy');

// Un error a propósito (en la COPIA, con PRUEBA_PSQL): Reservas encendidas y la columna hora renombrada; la marca va en la ruta
$psql = getenv('PRUEBA_PSQL');
if (!$psql) { echo "Falta PRUEBA_PSQL (psql ... -d COPIA)\n"; exit(1); }
$marca = 'zzreg' . bin2hex(random_bytes(4));
shell_exec($psql . ' -qAtc ' . escapeshellarg('UPDATE configuracion SET usar_reservas_web = true; ALTER TABLE reserva_web RENAME COLUMN hora TO hora_rota') . ' 2>&1');
pedir($base . '/Reservas/listado/' . $marca . '?fecha=2026-12-11&clave=secreta', $jar, null, $cod500);
shell_exec($psql . ' -qAtc ' . escapeshellarg('ALTER TABLE reserva_web RENAME COLUMN hora_rota TO hora') . ' 2>&1');
$j = json_decode(pedir($base . '/Configuraciones/registros?buscar=' . $marca, $jar), true);
$l = $j['lineas'][0] ?? null;
chequeo($l !== null, 'el error provocado aparece al buscarlo (respuesta ' . $cod500 . ')');
chequeo($l && strpos($l['contexto'], 'empresa=99999999-9') !== false, 'dice la empresa: ' . ($l['contexto'] ?? ''));
chequeo($l && strpos($l['contexto'], 'usuario=DATAMAULE') !== false, 'dice el usuario');
chequeo($l && strpos($l['contexto'], 'ruta=GET Reservas/listado/' . $marca) !== false, 'dice la pantalla (ruta)');
chequeo($l && strpos($l['contexto'] . $l['mensaje'], 'secreta') === false, 'la ruta va sin ?parámetros (pueden traer claves)');
chequeo($l && $l['nivel'] === 'ERROR', 'es un ERROR');
$j2 = json_decode(pedir($base . '/Configuraciones/registros?empresa=esta&buscar=' . $marca, $jar), true);
chequeo(count($j2['lineas'] ?? array()) >= 1, 'el filtro Solo esta empresa lo encuentra');
$j3 = json_decode(pedir($base . '/Configuraciones/registros?empresa=esta&buscar=empresa%3D00000000', $jar), true);
chequeo(isset($j3['lineas']) && count($j3['lineas']) === 0, 'una búsqueda sin resultados devuelve lista vacía');
$j4 = json_decode(pedir($base . '/Configuraciones/registros?fecha=1999-01-01', $jar), true);
chequeo(isset($j4['existe']) && $j4['existe'] === false && $j4['lineas'] === array(), 'un día sin registro lo dice');
$j5 = json_decode(pedir($base . '/Configuraciones/registros?fecha=../../config/database', $jar), true);
chequeo(($j5['fecha'] ?? '') === date('Y-m-d'), 'una fecha inventada (ruta) se ignora y usa hoy');

echo "Otro rol (usuario 2)\n";
$jar2 = entrar($base, 2);
pedir($base . '/Configuraciones/registros', $jar2, null, $cod);
chequeo($cod === 403, 'Configuraciones/registros le responde 403 (' . $cod . ')');
$menu = pedir($base . '/Dashboard', $jar2);
chequeo(strpos($menu, '>Cambiar empresa<') === false, 'no ve Cambiar empresa');   // v1.95.0: con varias sucursales ve "Cambiar sucursal"
chequeo(strpos($menu, 'id="tabRegistrosBtn"') === false, 'no ve la pestaña Registros');

echo "Código\n";
$menuTop = file_get_contents(__DIR__ . '/../application/views/menuTop.php');
chequeo(strpos($menuTop, "\$__ceSuper = !RESTO_MODO_LOCAL && es_superusuario(\$this)") !== false, 'Cambiar empresa (menú y ventana) usa el rol de la intranet');
$login = file_get_contents(__DIR__ . '/../application/controllers/Login.php');
chequeo(substr_count($login, "'id_rol_intranet'") === 3, 'el rol de la intranet se guarda al entrar, al cambiar de empresa y en /login/dev');
chequeo(strpos($login, 'es_superusuario($this)') !== false, 'Login::empresasCambio también lo revisa en el servidor');

// v1.93.0: cierra las dos sesiones (un usuario en un solo equipo: si no, la prueba siguiente no puede entrar con el usuario 2)
pedir($base . '/Login/logout_ci', $jar); pedir($base . '/Login/logout_ci', $jar2);
@unlink($jar); @unlink($jar2);
echo "\n$ok OK, $mal MAL\n";
exit($mal ? 1 : 0);
