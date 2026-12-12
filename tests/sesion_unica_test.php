<?php
/**
 * v1.84.0: Configuraciones > Un usuario en un solo equipo (helpers/sesion_unica_helper.php, migración 20261217100000).
 * Dos "equipos" = dos juegos de cookies. SOLO EN UNA COPIA de la base: crea el usuario 9972 y cambia la casilla.
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/sesion_unica_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba cambia la base: córrela solo contra una copia (segundo argumento COPIA y PRUEBA_PSQL).\n";
	exit(1);
}
function sql($q) { return trim((string)shell_exec(getenv('PRUEBA_PSQL') . ' -Atqc ' . escapeshellarg($q) . ' 2>&1')); }

// Cada equipo guarda sus cookies y su clave anti-CSRF
$equipos = array();
function equipo($nombre)
{
	global $equipos;
	if (!isset($equipos[$nombre])) $equipos[$nombre] = array('cookies' => tempnam(sys_get_temp_dir(), 'su_' . $nombre), 'token' => '');
	$GLOBALS['__cookies'] = $equipos[$nombre]['cookies'];
	$GLOBALS['__token'] = $equipos[$nombre]['token'];
}
function guardarToken($nombre) { global $equipos; $equipos[$nombre]['token'] = $GLOBALS['__token']; }
/** Entra con el login local en el equipo actual. Devuelve array(código del Dashboard, cuerpo). No corta si lo bloquean. */
function entrarEquipo($nombre, $idUsuario)
{
	equipo($nombre);
	file_put_contents($GLOBALS['__cookies'], '');
	list($c, $html) = pedir(BASE . '/login/dev', null, false);
	if (!preg_match('/name="token" value="([a-f0-9]+)"/', $html, $m)) return array($c, $html);
	pedir(BASE . '/login/dev', array('token' => $m[1], 'id_usuario' => $idUsuario), false);
	list($c, $html) = pedir(BASE . '/Dashboard', null, false);
	if ($c === 401) return array($c, $html);   // bloqueado: esta es la respuesta que interesa
	if (!preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t)) list($c, $html) = pedir(BASE . '/PerfilDeUsuario', null, false);
	if (preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t)) { $GLOBALS['__token'] = $t[1]; guardarToken($nombre); }
	return array($c, $html);
}
function latido($nombre) { equipo($nombre); return pedir(BASE . '/Sesion/latido'); }
function avisoIngreso($nombre) { equipo($nombre); list(, $html) = pedir(BASE . '/login/dev', null, false); return preg_match('/id="avisoSesionUnica"[^>]*>([^<]*)</', $html, $m) ? html_entity_decode($m[1]) : ''; }

echo "Preparar (solo en la COPIA):\n";
entrar();   // gerencia
list(, $b) = pedir(BASE . '/Login/postLoginWarmup', array());   // aplica las migraciones pendientes (como al entrar)
revisar('se aplican las migraciones', !empty(json($b)['ok']), $b);
revisar('existe configuracion.una_sesion_usuario_web', sql("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'una_sesion_usuario_web'") === '1');
revisar('existe la tabla sesion_usuario_web', sql("SELECT count(*) FROM information_schema.tables WHERE table_name = 'sesion_usuario_web'") === '1');
revisar('la opción parte apagada', sql('SELECT COALESCE(una_sesion_usuario_web, false) FROM configuracion LIMIT 1') === 'f');
$u = 9972;
sql("INSERT INTO usuario (id_usuario, nombre_usuario, clave, id_rol, vigente, esadmin, esgarzon)
	SELECT $u, 'SESION PRUEBA', 'sesion9972', (SELECT min(id_rol) FROM rol WHERE id_rol <> 1), true, false, false
	WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE id_usuario = $u)");
sql("UPDATE usuario SET vigente = true WHERE id_usuario = $u");
sql('DELETE FROM sesion_usuario_web');
revisar('hay un usuario de prueba (no gerencia)', sql("SELECT id_rol <> 1 FROM usuario WHERE id_usuario = $u") === 't');

echo "Opción apagada (como antes):\n";
list($ca) = entrarEquipo('A', $u);
list($cb) = entrarEquipo('B', $u);
revisar('el mismo usuario entra en dos equipos', $ca === 200 && $cb === 200, "A $ca, B $cb");
list($c) = latido('A');
revisar('y el primero sigue trabajando', $c === 200, "código $c");
revisar('no se anota nada', sql('SELECT count(*) FROM sesion_usuario_web') === '0');

echo "Opción encendida:\n";
sql('UPDATE configuracion SET una_sesion_usuario_web = true');
list($ca) = entrarEquipo('A', $u);
revisar('el equipo A entra', $ca === 200, "código $ca");
revisar('y queda anotado con su navegador', sql("SELECT count(*) FROM sesion_usuario_web WHERE id_usuario = $u") === '1');
$claveA = sql("SELECT clave FROM sesion_usuario_web WHERE id_usuario = $u");
list($cb, $b) = entrarEquipo('B', $u);
revisar('el equipo B NO entra con el mismo usuario', $cb === 401, "código $cb " . substr($b, 0, 200));
revisar('la respuesta explica que está abierto en otro equipo', strpos($b, 'ya está abierto en otro equipo') !== false, substr($b, 0, 200));
$aviso = avisoIngreso('B');
revisar('el ingreso de B muestra el aviso', strpos($aviso, 'ya está abierto en otro equipo') !== false && strpos($aviso, 'desde las') !== false, $aviso);
revisar('el aviso se muestra una sola vez', avisoIngreso('B') === '');
list($c) = latido('A');
revisar('A sigue trabajando sin problema', $c === 200, "código $c");
revisar('A sigue siendo el dueño', sql("SELECT clave FROM sesion_usuario_web WHERE id_usuario = $u") === $claveA);
list($c) = latido('B');
revisar('B quedó sin sesión', $c === 401, "código $c");

echo "Cerrar sesión libera el usuario:\n";
equipo('A');
abrirPagina(BASE . '/Login/logout_ci');
revisar('al cerrar sesión en A se borra la anotación', sql("SELECT count(*) FROM sesion_usuario_web WHERE id_usuario = $u") === '0');
list($cb) = entrarEquipo('B', $u);
revisar('ahora B entra', $cb === 200, "código $cb");

echo "Equipo que se apagó (sin señales 5 minutos):\n";
sql("UPDATE sesion_usuario_web SET ultima_senal = now() - interval '6 minutes' WHERE id_usuario = $u");
list($ca) = entrarEquipo('A', $u);
revisar('A entra porque B dejó de dar señales', $ca === 200, "código $ca");
list($c, $b) = latido('B');
revisar('si B vuelve, se le cierra la sesión', $c === 401 && strpos($b, 'se abrió en otro equipo') !== false, "código $c " . substr($b, 0, 200));
revisar('y su ingreso dice por qué', strpos(avisoIngreso('B'), 'se abrió en otro equipo') !== false);
list($c) = latido('A');
revisar('A sigue', $c === 200, "código $c");

echo "Gerencia ve y cierra sesiones (Configuraciones > Sesiones):\n";
equipo('G');
entrar();
guardarToken('G');
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('Configuraciones muestra la tarjeta Sesiones con la casilla', strpos($html, 'id="cardSesionUnica"') !== false && strpos($html, 'name="una_sesion_usuario_web"') !== false && strpos($html, 'id="suSesiones"') !== false);
list($c, $b) = pedir(BASE . '/Configuraciones/sesionesAbiertas');
$r = json($b);
$fila = null; foreach ($r['sesiones'] ?? array() as $s) if ((int)$s['id_usuario'] === $u) $fila = $s;
revisar('la lista muestra al usuario abierto con su equipo y hora', $c === 200 && $fila && $fila['desde'] !== '' && empty($fila['este']), "código $c $b");
list($c, $b) = pedir(BASE . '/Configuraciones/cerrarSesionUsuario', array('id_usuario' => $u));
revisar('gerencia cierra esa sesión', $c === 200, "código $c $b");
list($c, $b) = latido('A');
revisar('el equipo A sale con aviso de gerencia', $c === 401 && strpos($b, 'Gerencia cerró tu sesión') !== false, "código $c " . substr($b, 0, 200));
list($cb) = entrarEquipo('B', $u);
revisar('y el usuario puede entrar en otro equipo al tiro', $cb === 200, "código $cb");
equipo('G');
list($c, $b) = pedir(BASE . '/Configuraciones/cerrarSesionUsuario', array('id_usuario' => $u), false);
revisar('cerrar sin la clave anti-CSRF se rechaza', $c === 403 || $c === 401, "código $c");

echo "Sin permiso de gerencia:\n";
equipo('B');
list($c) = pedir(BASE . '/Configuraciones/sesionesAbiertas');
revisar('un usuario que no es gerencia no ve las sesiones', $c === 403, "código $c");

echo "Soporte (superusuario) no queda limitado:\n";
list($c1) = entrarEquipo('S1', (int)sql('SELECT min(id_usuario) FROM usuario WHERE id_rol = 1 AND vigente IS NOT FALSE'));
list($c2) = entrarEquipo('S2', (int)sql('SELECT min(id_usuario) FROM usuario WHERE id_rol = 1 AND vigente IS NOT FALSE'));
revisar('el superusuario entra en dos equipos (soporte de DATAMAULE)', $c1 === 200 && $c2 === 200, "S1 $c1, S2 $c2");

// Deja la copia como estaba
sql('UPDATE configuracion SET una_sesion_usuario_web = false');
sql('DELETE FROM sesion_usuario_web');
foreach ($equipos as $e) @unlink($e['cookies']);
terminar('sesión única');
