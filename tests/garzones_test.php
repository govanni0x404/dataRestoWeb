<?php
/**
 * v1.77.0: módulo de garzones (equipo que muestra el PIN, controllers/Garzon.php).
 * Flujo: migración, PIN en Usuarios (formato, repetido, único), vincular el equipo en Configuraciones, pantalla del PIN,
 * entrar con PIN, mesas, enviar pedido (comanda en la cola), lo que el garzón NO puede hacer (cobrar, abrir caja, otras
 * pantallas), anular producto, precuenta a la impresora de la caja, salir y desvincular.
 * Graba en la base: correr SOLO contra una COPIA, con la web en modo local y la base de la copia, por ejemplo
 *   RESTO_DEV_BASE=prueba_garzon RESTO_DEV_CONEXION=99999999-9 php -S 127.0.0.1:8020
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_garzon" php tests/garzones_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba graba en la base: agrega COPIA como segundo argumento (solo contra una copia)\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de garzones (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
}
function uno($q) { $f = sql($q); return $f ? $f[0][0] : null; }
function postJson($url, $datos)
{
	$ch = curl_init($url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
/** El usuario de pruebas con PIN: datos del formulario de Usuarios */
function datosUsuario($id, $pin, $pin2, $quitar = false)
{
	$u = sql("SELECT nombre_usuario, id_rol FROM usuario WHERE id_usuario = $id")[0];
	return array('prod' => array('id_usuario' => $id, 'nombre_usuario' => $u[0], 'clave_usuario' => '', 'clave_confirmar' => '',
		'pin_garzon' => $pin, 'pin_confirmar' => $pin2, 'quitar_pin' => $quitar ? '1' : '0', 'vigente' => 'true', 'id_rol' => $u[1]));
}
function cookieEquipo()
{
	foreach (file($GLOBALS['__cookies']) as $l) if (strpos($l, 'resto_equipo_garzon') !== false) return true;
	return false;
}

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Base:\n";
revisar('usuario.pin_garzon_web existe', uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'usuario' AND column_name = 'pin_garzon_web'") === '1');
revisar('tabla equipo_garzon_web existe', uno("SELECT count(*) FROM information_schema.tables WHERE table_name = 'equipo_garzon_web'") === '1');
revisar('módulo viene apagado y "volver al PIN" marcado', uno("SELECT string_agg(column_name || '=' || column_default, ',' ORDER BY column_name) FROM information_schema.columns
	WHERE table_name = 'configuracion' AND column_name IN ('usar_garzones_web', 'garzon_volver_pin_web')") === 'garzon_volver_pin_web=true,usar_garzones_web=false');
sql('UPDATE configuracion SET usar_garzones_web = false, garzon_volver_pin_web = true');   // se puede repetir la prueba
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la tarjeta Garzones aparece en Configuraciones', strpos($html, 'id="cardGarzones"') !== false && strpos($html, 'name="garzon_volver_pin_web"') !== false);

echo "PIN en Usuarios:\n";
$yo = (int)uno('SELECT min(id_usuario) FROM usuario');
// Garzón de prueba con un id propio (9971): el usuario 2 es el COCINERO de privilegios_test.php (caja_control_prueba.sql)
$otro = 9971;
sql("INSERT INTO usuario (id_usuario, nombre_usuario, clave, id_rol, vigente, esadmin, esgarzon)
	SELECT 9971, 'GARZON PRUEBA', 'gzprueba9971', (SELECT min(id_rol) FROM rol WHERE id_rol <> 1), true, false, true
	WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE id_usuario = 9971)");
revisar('hay un garzón de prueba', uno('SELECT count(*) FROM usuario WHERE id_usuario = 9971') === '1');
sql("UPDATE usuario SET pin_garzon_web = NULL, vigente = true WHERE id_usuario IN ($yo, $otro)");
list(, $b) = pedir(BASE . '/Usuario/editarUsuario', datosUsuario($otro, '12a4', '12a4'));
revisar('PIN con letras: no se graba', strpos((string)(json($b)['error'] ?? ''), '4 números') !== false, $b);
list(, $b) = pedir(BASE . '/Usuario/editarUsuario', datosUsuario($otro, '4821', '4812'));
revisar('PIN repetido distinto: no se graba', strpos((string)(json($b)['error'] ?? ''), 'no coinciden') !== false, $b);
list(, $b) = pedir(BASE . '/Usuario/editarUsuario', datosUsuario($otro, '4821', '4821'));
revisar('PIN correcto: se graba', uno("SELECT pin_garzon_web FROM usuario WHERE id_usuario = $otro") === '4821', $b);
list(, $b) = pedir(BASE . '/Usuario/editarUsuario', datosUsuario($yo, '4821', '4821'));
revisar('el mismo PIN en otro usuario: no se puede', strpos((string)(json($b)['error'] ?? ''), 'Ese PIN no se puede usar') !== false, $b);
list(, $b) = pedir(BASE . '/Usuario/editarUsuario', datosUsuario($otro, '', ''));
revisar('editar sin escribir PIN: se conserva', uno("SELECT pin_garzon_web FROM usuario WHERE id_usuario = $otro") === '4821', $b);
list(, $b) = pedir(BASE . '/Usuario/ListadoDeUsuarios');
revisar('el listado dice si tiene PIN pero no lo muestra', strpos($b, '"tiene_pin":true') !== false && strpos($b, '4821') === false, substr($b, 0, 200));

echo "Pantalla Mesas > Garzones:\n";
list($c, $html) = pedir(BASE . '/Garzones', null, false);
revisar('abre la pantalla Garzones', $c === 200 && strpos($html, 'id="btnNuevoGarzon"') !== false, "código $c");
sql("DELETE FROM usuario_sucursal_web WHERE id_usuario IN (SELECT id_usuario FROM usuario WHERE nombre_usuario = 'MESERA PRUEBA')");
sql("DELETE FROM usuario WHERE nombre_usuario = 'MESERA PRUEBA'");
list($c, $b) = pedir(BASE . '/Garzones/guardar', array('id' => 0, 'nombre' => 'mesera prueba', 'pin' => '', 'pin2' => '', 'vigente' => '1'));
revisar('nuevo sin PIN: no se crea', $c === 400, "código $c $b");
list($c, $b) = pedir(BASE . '/Garzones/guardar', array('id' => 0, 'nombre' => 'mesera prueba', 'pin' => '4821', 'pin2' => '4821', 'vigente' => '1'));
revisar('nuevo con el PIN de otro: no se crea', $c === 409 && strpos((string)(json($b)['error'] ?? ''), 'Ese PIN no se puede usar') !== false, "código $c $b");
list($c, $b) = pedir(BASE . '/Garzones/guardar', array('id' => 0, 'nombre' => 'mesera prueba', 'pin' => '7310', 'pin2' => '7310', 'vigente' => '1'));
$nueva = (int)(json($b)['id'] ?? 0);
revisar('crea la garzona con rol GARZON y sin clave', $c === 200 && uno("SELECT (upper(r.nombre_rol) LIKE '%GARZ%')::text || (u.clave IS NULL)::text || u.pin_garzon_web
	FROM usuario u JOIN rol r ON r.id_rol = u.id_rol WHERE u.id_usuario = $nueva") === 'truetrue7310', "código $c $b");
revisar('la lista dice "Con PIN" pero no trae el PIN', strpos($b, '"tiene_pin":true') !== false && strpos($b, '7310') === false);
list($c, $b) = pedir(BASE . '/Garzones/guardar', array('id' => $nueva, 'nombre' => 'MESERA PRUEBA', 'pin' => '', 'pin2' => '', 'vigente' => '0'));
revisar('editar sin PIN lo conserva y la deja inactiva', $c === 200 && uno("SELECT pin_garzon_web || (vigente IS FALSE)::text FROM usuario WHERE id_usuario = $nueva") === '7310true', "código $c $b");
list($c, $b) = pedir(BASE . '/Garzones/guardar', array('id' => $yo, 'nombre' => 'X', 'pin' => '', 'pin2' => '', 'vigente' => '1'));
revisar('no edita a gerencia desde Garzones', $c === 404, "código $c $b");
sql("DELETE FROM usuario_sucursal_web WHERE id_usuario = $nueva");
sql("DELETE FROM usuario WHERE id_usuario = $nueva");

echo "Vincular el equipo (Configuraciones):\n";
list(, $b) = pedir(BASE . '/Configuraciones/equiposGarzon');
$sucs = json($b)['sucursales'] ?? array();
$idSuc = $sucs ? (int)$sucs[0]['id'] : 0;
list($c, $b) = pedir(BASE . '/Configuraciones/vincularEquipoGarzon', array('nombre' => 'Tablet prueba', 'id_sucursal' => $idSuc));
revisar('con el módulo apagado no se vincula', $c === 409, "código $c $b");
sql('UPDATE configuracion SET usar_garzones_web = true, garzon_volver_pin_web = true');
if ($sucs) {
	list($c, $b) = pedir(BASE . '/Configuraciones/vincularEquipoGarzon', array('nombre' => 'Tablet prueba'));
	revisar('con varias sucursales pide elegir la sucursal', $c === 400, "código $c $b");
	// El garzón de prueba trabaja en esa sucursal; si estaba asignado solo a otra, se le asigna esta (solo en la COPIA)
	if (uno("SELECT to_regclass('public.usuario_sucursal_web') IS NOT NULL") === 't'
		&& (int)uno("SELECT count(*) FROM usuario_sucursal_web WHERE id_usuario = $otro") > 0) {
		sql("INSERT INTO usuario_sucursal_web (id_usuario, id_sucursal_intranet) SELECT $otro, $idSuc WHERE NOT EXISTS (SELECT 1 FROM usuario_sucursal_web WHERE id_usuario = $otro AND id_sucursal_intranet = $idSuc)");
	}
}
list($c, $b) = pedir(BASE . '/Configuraciones/vincularEquipoGarzon', array('nombre' => 'Tablet prueba', 'id_sucursal' => $idSuc));
$r = json($b);
revisar('se vincula este equipo', $c === 200 && !empty($r['ok']), "código $c $b");
revisar('queda la cookie del equipo', cookieEquipo());
revisar('en la base se guarda solo el hash de la llave', uno("SELECT length(llave_hash) FROM equipo_garzon_web WHERE id_equipo_garzon = " . (int)($r['id'] ?? 0)) === '64');
list($c, $b) = pedir(BASE . '/Configuraciones/equiposGarzon');
revisar('la lista lo marca como "este equipo"', strpos($b, '"este":true') !== false, $b);
$idEquipo = (int)($r['id'] ?? 0);

echo "Pantalla del PIN:\n";
abrirPagina(BASE . '/Garzon/salir');   // el administrador sale (como la pantalla después de vincular)
$GLOBALS['__token'] = '';
list($c, , $loc) = abrirPagina(BASE . '/Login');
revisar('el ingreso normal lleva a la pantalla del PIN', strpos($loc, 'Garzon') !== false, "código $c Location $loc");
list($c, $html) = abrirPagina(BASE . '/Garzon');
revisar('se ve el teclado del PIN y la versión', $c === 200 && strpos($html, 'id="gpTeclado"') !== false && preg_match('/Versión 1\.\d+\.\d+/', $html), "código $c");
// v1.83.1 (pedido del usuario): sin botón "Dejar de usar este equipo" a la vista; se abre manteniendo presionado el ícono 3 s
revisar('no hay botón a la vista para dejar de usar el equipo', strpos($html, 'id="gpDesvincular"') === false && strpos($html, 'class="gp-ajustes"') === false);
revisar('el ícono del restaurante es el acceso escondido (con la clave de administrador)', strpos($html, 'id="gpLogoAcceso"') !== false && strpos($html, 'id="gpFormDesvincular"') !== false);
revisar('sin el enlace "Entrar con correo y clave"', strpos($html, 'Entrar con correo y clave') === false);
preg_match('/TOKEN = "([a-f0-9]+)"/', $html, $m);
$tok = $m[1] ?? '';
revisar('la pantalla trae su clave', $tok !== '');
list($c, , $loc) = abrirPagina(BASE . '/Login?normal=1');
revisar('"Entrar con correo y clave" no vuelve al PIN', strpos($loc, 'Garzon') === false, "Location $loc");
list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '0000', 'token' => $tok), false);
revisar('PIN equivocado: no entra', $c >= 400 && empty(json($b)['ok']), "código $c $b");
sql("UPDATE usuario SET vigente = false WHERE id_usuario = $otro");
list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '4821', 'token' => $tok), false);
revisar('usuario no vigente: no entra', $c >= 400, "código $c $b");
sql("UPDATE usuario SET vigente = true WHERE id_usuario = $otro");
if (count($sucs) > 1) {
	// Garzón asignado solo a OTRA sucursal: su PIN no sirve en este equipo
	$asig = sql("SELECT id_sucursal_intranet FROM usuario_sucursal_web WHERE id_usuario = $otro");
	sql("DELETE FROM usuario_sucursal_web WHERE id_usuario = $otro");
	sql("INSERT INTO usuario_sucursal_web (id_usuario, id_sucursal_intranet) VALUES ($otro, " . (int)$sucs[1]['id'] . ")");
	list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '4821', 'token' => $tok), false);
	revisar('PIN de un garzón de otra sucursal: no entra', $c >= 400 && strpos((string)(json($b)['mensaje'] ?? ''), 'no tiene acceso a esta sucursal') !== false, "código $c $b");
	sql("DELETE FROM usuario_sucursal_web WHERE id_usuario = $otro");
	foreach ($asig as $a) sql("INSERT INTO usuario_sucursal_web (id_usuario, id_sucursal_intranet) VALUES ($otro, " . (int)$a[0] . ")");
}
list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '4821', 'token' => $tok), false);
revisar('PIN correcto: entra', $c === 200 && !empty(json($b)['ok']), "código $c $b");

echo "Dentro, como garzón:\n";
list($c, $html, $loc) = abrirPagina(BASE . '/Caja');
revisar('abre la Caja en modo garzón', $c === 200 && strpos($html, "classList.add('modo-garzon')") !== false && strpos($html, 'btnSalirGarzon') !== false, "código $c $loc");
preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t);
$GLOBALS['__token'] = $t[1] ?? '';
revisar('trae la clave anti-CSRF', $GLOBALS['__token'] !== '');
list($c, $b) = pedir(BASE . '/Caja/estado');
revisar('estado: garzón sin caja', $c === 200 && strpos($b, '"garzon":true') !== false, "código $c " . substr($b, 0, 200));
list($c, , $loc) = abrirPagina(BASE . '/Dashboard');
revisar('otra pantalla lleva de vuelta a la Caja', strpos($loc, 'Caja') !== false, "código $c Location $loc");
list($c, $b) = pedir(BASE . '/Configuraciones/equiposGarzon');
revisar('Configuraciones: negado', $c === 403, "código $c");
list($c) = pedir(BASE . '/Caja/abrir', array('fondo' => '0'));
revisar('abrir caja: negado', $c === 403, "código $c");
list($c) = postJson(BASE . '/Caja/vender', array('id_mesa' => 1, 'pagos' => array()));
revisar('cobrar: negado', $c === 403, "código $c");
list($c) = postJson(BASE . '/Caja/anularPedidoMesa', array('id_mesa' => 1));
revisar('anular el pedido completo: negado', $c === 403, "código $c");
list($c) = pedir(BASE . '/Caja/esperas');
revisar('ventas en espera: negado', $c === 403, "código $c");

list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$esp = array();
foreach (array_merge($cat['menus'] ?? array(), $cat['sushis'] ?? array()) as $x) $esp[(int)$x['id_producto']] = true;
$prod = null;
foreach ($cat['productos'] ?? array() as $p) {
	if ($p['precio'] > 0 && empty($p['fraccion']) && empty($p['pedir_cantidad']) && !isset($esp[(int)$p['id_producto']])) { $prod = $p; break; }
}
revisar('carga la carta', $prod !== null, substr($b, 0, 200));
list(, $b) = pedir(BASE . '/Caja/mesas');
$mesa = 0;
foreach ((json($b)['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && empty($m['reserva'])) { $mesa = (int)$m['id_mesa']; break; }
revisar('ve las mesas y hay una libre', $mesa > 0, substr($b, 0, 200));
if (!$prod || !$mesa) terminar('garzones');

$cola0 = (int)uno('SELECT COALESCE(max(id_cola), 0) FROM cola_impresion');
list($c, $r, $b) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '',
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 2, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('envía el pedido a la mesa', $c === 200, "código $c " . substr($b, 0, 300));
revisar('la comanda la manda el servidor (no queda para la pantalla)', is_array($r) && array_key_exists('impresion', $r) && empty($r['comanda_id']), substr($b, 0, 300));
$cot = (int)uno("SELECT id_cotizacion FROM cotizacion WHERE id_mesa = $mesa AND pagado IS NOT TRUE ORDER BY id_cotizacion DESC LIMIT 1");
revisar('el pedido queda a nombre del garzón', (int)uno("SELECT id_usuario FROM cotizacion WHERE id_cotizacion = $cot") === $otro);
list(, $b) = pedir(BASE . '/Caja/mesas');
$ocupada = false;
foreach ((json($b)['mesas'] ?? array()) as $m) if ((int)$m['id_mesa'] === $mesa) $ocupada = !empty($m['con_pedido']) || $m['estado'] !== 'libre';
revisar('la mesa queda ocupada', $ocupada);
echo '  (comanda: ' . json_encode($r['impresion'] ?? null, JSON_UNESCAPED_UNICODE) . ")\n";

echo "Mesa en uso (abierta en otra pantalla, sin nada enviado):\n";
$mesaUso = 0;
foreach ((json(pedir(BASE . '/Caja/mesas')[1])['mesas'] ?? array()) as $m) if ($m['estado'] === 'libre' && empty($m['con_pedido']) && (int)$m['id_mesa'] !== $mesa) { $mesaUso = (int)$m['id_mesa']; break; }
revisar('hay otra mesa libre', $mesaUso > 0);
$tokA = str_repeat('a', 32); $tokB = str_repeat('b', 32);
list($c, $b) = pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => $tokA, 'soltar' => 0));
revisar('la pantalla A anota la mesa', $c === 200 && (json($b)['en_uso'] ?? 'x') === '', "código $c $b");
$verUso = function ($tok) use ($mesaUso) {
	foreach ((json(pedir(BASE . '/Caja/mesas?uso=' . $tok)[1])['mesas'] ?? array()) as $m) if ((int)$m['id_mesa'] === $mesaUso) return $m['en_uso'] ?? '';
	return null;
};
revisar('otra pantalla la ve "en uso" con el nombre del garzón', $verUso($tokB) === 'GARZON PRUEBA', var_export($verUso($tokB), true));
revisar('la misma pantalla no la ve en uso', $verUso($tokA) === '');
list($c, $b) = pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => $tokB, 'soltar' => 0));
revisar('la pantalla B no le quita la mesa a la A (se le avisa quién la tiene)', $c === 200 && (json($b)['en_uso'] ?? '') === 'GARZON PRUEBA', "código $c $b");
sql("UPDATE mesa_en_uso_web SET hasta = now() - interval '1 second' WHERE id_mesa = $mesaUso");
revisar('vencida (equipo apagado) ya no sale en uso', $verUso($tokB) === '');
pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => $tokA, 'soltar' => 0));
pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => $tokA, 'soltar' => 1));
revisar('al cerrar la mesa se suelta al tiro', $verUso($tokB) === '');
list($c) = pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => 'malo', 'soltar' => 0));
revisar('una clave con otra forma se rechaza', $c === 400, "código $c");

if ($idSuc) sql("UPDATE empresa_sucursal SET direccion = 'CALLE GARZON 123' WHERE id_sucursal_intranet = $idSuc");
list($c, $b) = pedir(BASE . '/Caja/precuentaGarzon', array('id_mesa' => $mesa));
$rp = json($b);
revisar('precuenta: responde', $c === 200 || $c === 409, "código $c $b");
echo "  (precuenta: código $c $b)\n";
if ($c === 200 && empty($rp['sin_impresion'])) {
	$q = uno("SELECT count(*) FROM cola_impresion WHERE id_cola > $cola0 AND position('PRECUENTA'::bytea in decode(datos_b64, 'base64')) > 0");
	revisar('la precuenta queda en la cola de impresión', (int)$q >= 1, "cola: $q");
	$q = uno("SELECT count(*) FROM cola_impresion WHERE id_cola > $cola0 AND position('CALLE GARZON 123'::bytea in decode(datos_b64, 'base64')) > 0");
	revisar('la precuenta lleva la dirección de la sucursal del equipo', (int)$q >= 1, "cola: $q");
}

$linea = (int)uno("SELECT min(id_detalle_cotizacion) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND esanulado IS NOT TRUE");
$pideClave = uno('SELECT (admin_anular_producto_mesa_web IS TRUE)::text FROM configuracion LIMIT 1') === 'true';
list($c, $r, $b) = postJson(BASE . '/Caja/anularLineaMesa', array('id_mesa' => $mesa, 'id_detalle' => $linea, 'cantidad' => 1, 'motivo' => 'Prueba garzón', 'autorizacion' => null));
if ($pideClave) {
	revisar('anular lo enviado pide clave de administrador', $c >= 400, "código $c $b");
	sql('UPDATE configuracion SET admin_anular_producto_mesa_web = false');
	list($c, $r, $b) = postJson(BASE . '/Caja/anularLineaMesa', array('id_mesa' => $mesa, 'id_detalle' => $linea, 'cantidad' => 1, 'motivo' => 'Prueba garzón', 'autorizacion' => null));
	sql('UPDATE configuracion SET admin_anular_producto_mesa_web = true');
}
revisar('sin pedir clave: anula un producto enviado (sin caja abierta)', $c === 200, "código $c " . substr($b, 0, 300));
revisar('la anulación sale a cocina desde el servidor', is_array($r) && !empty($r['impresion']) && empty($r['comanda_id']), substr($b, 0, 300));
revisar('queda 1 de los 2 productos', (float)uno("SELECT COALESCE(sum(cantidad), 0) FROM detalle_cotizacion WHERE id_cotizacion = $cot AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE") == 1);

echo "Sin agente en la cola del servidor (v1.78.1: imprime el agente del equipo, como la Caja):\n";
sql("UPDATE agente_impresion SET ultimo_contacto = now() - interval '1 day'");
list($c, $r, $b) = postJson(BASE . '/Caja/enviarMesa', array('id_mesa' => $mesa, 'id_lprecio' => 1, 'observacion' => '',
	'detalle' => array(array('id_producto' => (int)$prod['id_producto'], 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
revisar('envía el pedido', $c === 200, "código $c " . substr($b, 0, 300));
$idCom = is_array($r) ? (string)($r['comanda_id'] ?? '') : '';
revisar('la comanda queda para la pantalla del garzón (comanda_id)', $idCom !== '' && empty($r['impresion']), substr($b, 0, 300));
list($c, $b) = pedir(BASE . '/Caja/comandaLocal', array('comanda_id' => $idCom));
revisar('el garzón puede pedir la comanda para su agente', $c === 200 && !empty(json($b)['comandas']), "código $c " . substr($b, 0, 200));
list($c) = pedir(BASE . '/Caja/comanda?comanda_id=' . urlencode($idCom));
revisar('y verla como página (para la imagen)', $c === 200, "código $c");
list($c) = pedir(BASE . '/Caja/comandaImpresa', array('comanda_id' => $idCom));
revisar('y avisar que salió', $c === 200, "código $c");
list($c, $b) = pedir(BASE . '/Caja/precuentaGarzon', array('id_mesa' => $mesa, 'local' => 1));
$rp = json($b);
revisar('la precuenta vuelve armada para el agente del equipo', $c === 200 && !empty($rp['local']) && !empty($rp['operaciones']), "código $c " . substr($b, 0, 200));
list($c, $b) = pedir(BASE . '/Caja/precuenta?id_mesa=' . $mesa . '&descuento=500');
revisar('el garzón abre la precuenta con el diseño de la página (para la imagen)', $c === 200 && stripos($b, 'precuenta') !== false, "código $c");
if ($idSuc) revisar('con la dirección de la sucursal del equipo', strpos($b, 'CALLE GARZON 123') !== false);
revisar('sin descuento aunque lo pida', strpos($b, 'Descuento') === false);
list($c) = pedir(BASE . '/Caja/ticketLocal', array('id_venta' => 1));
revisar('pero sigue sin poder imprimir boletas', $c === 403, "código $c");
sql("UPDATE agente_impresion SET ultimo_contacto = now() + interval '1 day'");

list($c, , $loc) = abrirPagina(BASE . '/Garzon/salir');
revisar('Salir vuelve a la pantalla del PIN', strpos($loc, 'Garzon') !== false, "Location $loc");
list($c) = pedir(BASE . '/Caja/estado');
revisar('después de salir, la Caja no responde', $c === 401 || $c === 403 || $c === 302, "código $c");

echo "Equipo desactivado:\n";
sql("UPDATE equipo_garzon_web SET vigente = false WHERE id_equipo_garzon = $idEquipo");
list($c, $html, $loc) = abrirPagina(BASE . '/Garzon');
revisar('el equipo desactivado ya no muestra el PIN', strpos($html, 'id="gpTeclado"') === false && ($loc !== '' || strpos($html, 'Login') !== false), "código $c $loc");

echo "Volver a usar el mismo equipo (v1.78.3: se reactiva, no se crea otro):\n";
$ant = array_values(array_filter(file($GLOBALS['__cookies']), function ($l) { return strpos($l, 'resto_equipo_garzon_ant') !== false; }));
revisar('el navegador recuerda su equipo anterior', count($ant) === 1);
entrar();   // borra las cookies: se devuelve la del equipo anterior
file_put_contents($GLOBALS['__cookies'], implode('', $ant), FILE_APPEND);
$antes = (int)uno('SELECT count(*) FROM equipo_garzon_web');
list($c, $b) = pedir(BASE . '/Configuraciones/vincularEquipoGarzon', array('nombre' => '', 'id_sucursal' => $idSuc));
$r = json($b);
revisar('se reactiva el mismo equipo', $c === 200 && (int)($r['id'] ?? 0) === $idEquipo && !empty($r['reactivado']), "código $c $b");
revisar('no se agrega otro a la lista', (int)uno('SELECT count(*) FROM equipo_garzon_web') === $antes);
revisar('conserva su nombre', uno("SELECT nombre FROM equipo_garzon_web WHERE id_equipo_garzon = $idEquipo") === 'Tablet prueba');
list($c, $html) = abrirPagina(BASE . '/Garzon');
revisar('y muestra otra vez la pantalla del PIN', strpos($html, 'id="gpTeclado"') !== false, "código $c");
sql("UPDATE equipo_garzon_web SET vigente = false WHERE id_equipo_garzon = $idEquipo");

echo "Garzones desde el menú (v1.79.0: sin equipo vinculado y sin cerrar la sesión):\n";
entrar();   // administrador, sin cookie de equipo
list($c, $html) = abrirPagina(BASE . '/Dashboard');
// v1.83.0 (pedido del usuario): los accesos Garzones y Mesas > Garzones vuelven a estar a la vista (ocultos en v1.79.2)
revisar('con el módulo encendido el menú muestra Garzones', $c === 200 && strpos($html, 'index.php/Garzon/menu') !== false, "código $c");
revisar('y Mesas > Garzones', strpos($html, 'index.php/Garzones') !== false);
sql('UPDATE configuracion SET usar_garzones_web = false');
list($c, $html) = abrirPagina(BASE . '/Dashboard');
revisar('con el módulo apagado no aparece', strpos($html, 'index.php/Garzon/menu') === false);
list($c) = abrirPagina(BASE . '/Garzon/menu');
revisar('y no abre', $c === 409, "código $c");
sql('UPDATE configuracion SET usar_garzones_web = true');
list($c, , $loc) = abrirPagina(BASE . '/Garzon/menu');
revisar('Garzones lleva a la pantalla del PIN', strpos($loc, 'Garzon') !== false, "código $c Location $loc");
list($c, $html) = abrirPagina(BASE . '/Garzon');
revisar('se ve el PIN con "Volver al menú" (sin el engranaje)', $c === 200 && strpos($html, 'id="gpVolverMenu"') !== false && strpos($html, 'id="gpDesvincular"') === false && strpos($html, 'id="gpLogoAcceso"') === false, "código $c");
preg_match('/TOKEN = "([a-f0-9]+)"/', $html, $m);
list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '0000', 'token' => $m[1] ?? ''), false);
revisar('PIN equivocado: no entra', $c >= 400);
list($c, $b) = pedir(BASE . '/Garzon/entrar', array('pin' => '4821', 'token' => $m[1] ?? ''), false);
revisar('PIN correcto: entra', $c === 200 && !empty(json($b)['ok']), "código $c $b");
list($c, $html) = abrirPagina(BASE . '/Caja');
revisar('abre las mesas en modo garzón, con "Volver al menú"', $c === 200 && strpos($html, "classList.add('modo-garzon')") !== false && strpos($html, 'Garzon/volverMenu') !== false, "código $c");
preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t);
$GLOBALS['__token'] = $t[1] ?? '';
list($c, $b) = pedir(BASE . '/Caja/estado');
revisar('es el garzón (no el administrador)', $c === 200 && strpos($b, '"garzon":true') !== false, "código $c");
list($c) = pedir(BASE . '/Configuraciones/equiposGarzon');
revisar('el garzón no puede usar lo del administrador', $c === 403, "código $c");
list($c, , $loc) = abrirPagina(BASE . '/Garzon/salir');
list($c, $html) = abrirPagina(BASE . '/Garzon');
revisar('después de enviar (salir) vuelve al PIN, no al menú', strpos($html, 'id="gpVolverMenu"') !== false);
list($c, , $loc) = abrirPagina(BASE . '/Garzon/volverMenu');
revisar('"Volver al menú" lleva al Dashboard', strpos($loc, 'Dashboard') !== false, "Location $loc");
list($c, $html) = abrirPagina(BASE . '/Configuraciones');
revisar('con la sesión del administrador intacta', $c === 200 && strpos($html, 'cardGarzones') !== false && strpos($html, 'modo-garzon') === false, "código $c");
// Desde el modo garzón, el botón de la barra también vuelve al menú
abrirPagina(BASE . '/Garzon/menu');
list(, $html) = abrirPagina(BASE . '/Garzon');
preg_match('/TOKEN = "([a-f0-9]+)"/', $html, $m);
pedir(BASE . '/Garzon/entrar', array('pin' => '4821', 'token' => $m[1] ?? ''), false);
list($c, , $loc) = abrirPagina(BASE . '/Garzon/volverMenu');
list($c, $html) = abrirPagina(BASE . '/Configuraciones');
revisar('"Volver al menú" desde las mesas devuelve al administrador', $c === 200 && strpos($html, 'cardGarzones') !== false, "código $c");
echo "Módulo apagado: la mesa \"En uso\" tampoco funciona (v1.79.2):\n";
list(, $html) = abrirPagina(BASE . '/Caja');
preg_match('/csrf-web" content="([a-f0-9]+)"/', $html, $t);
$GLOBALS['__token'] = $t[1] ?? '';
sql('UPDATE configuracion SET usar_garzones_web = false');
sql('DELETE FROM mesa_en_uso_web');
list($c, $b) = pedir(BASE . '/Caja/mesaEnUso', array('id_mesa' => $mesaUso, 'uso' => str_repeat('c', 32), 'soltar' => 0));
revisar('no anota la mesa', (int)uno('SELECT count(*) FROM mesa_en_uso_web') === 0, "código $c $b");
sql("INSERT INTO mesa_en_uso_web (id_mesa, id_usuario, nombre, clave, hasta) VALUES ($mesaUso, 1, 'OTRO', repeat('d', 32), now() + interval '1 minute')");
$enUsoApagado = null;
foreach ((json(pedir(BASE . '/Caja/mesas?uso=' . str_repeat('c', 32))[1])['mesas'] ?? array()) as $m) if ((int)$m['id_mesa'] === $mesaUso) $enUsoApagado = $m['en_uso'] ?? '';
revisar('ni la muestra en uso', $enUsoApagado === '', var_export($enUsoApagado, true));
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
revisar('la Caja recibe mesas_en_uso apagado', (json($b)['config']['mesas_en_uso'] ?? null) === false, substr($b, 0, 80));
sql('DELETE FROM mesa_en_uso_web');
sql('UPDATE configuracion SET usar_garzones_web = true');

entrar(2);   // rol sin el permiso Garzones del menú
list($c) = abrirPagina(BASE . '/Garzon/menu');
revisar('un rol sin el permiso Garzones no lo abre', $c === 403, "código $c");
entrar();

// Limpieza: la mesa de la prueba queda libre
sql("UPDATE detalle_cotizacion SET esanulado = true WHERE id_cotizacion = $cot");
sql("UPDATE cotizacion SET pagado = true WHERE id_cotizacion = $cot");
sql("UPDATE mesa SET disponible = true, id_cotizacion = NULL, bloqueo_caja = false, bloqueo_pedido = false WHERE id_mesa = $mesa");
terminar('garzones');
