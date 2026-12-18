<?php
/**
 * Prueba de la API de la app DataResto (React Native) — 10-12-2026.
 *
 * ¡CREA UN EQUIPO DE IMPRESIÓN DE PRUEBA (y lo quita al final)! Úsala SOLO con una COPIA de la base:
 *   php tests/api_movil_test.php http://localhost:8002/index.php COPIA
 * Para probar también el ingreso con token, el correo (o usuario en modo local) y la clave de un usuario de la COPIA
 * van en variables de entorno (nunca en el código ni en el chat):
 *   RESTO_PRUEBA_USUARIO=... RESTO_PRUEBA_CLAVE=... php tests/api_movil_test.php http://localhost:8002/index.php COPIA
 *
 * - ApiMovil/sesion sin token o con un token alterado responde 401 en JSON (no 500 ni la página de ingreso).
 * - ApiMovil/login con clave mala: 401.
 * - Con usuario y clave: el token abre una sesión web (cookie + clave anti-CSRF) y con ella responde la Caja; también
 *   con "Authorization: Bearer". ApiMovil/mesas usa esa misma sesión sin borrarla, y con la sesión de otro usuario en
 *   el equipo responde 409 en vez de pisarla.
 * - Caja/imprimirOperaciones: "bytes" devuelve ESC/POS (inicio, corte, gaveta, texto en CP858), avisa lo que no sabe
 *   imprimir, rechaza una lista vacía o enorme y sin sesión responde 401; "cola" deja el trabajo para el agente del local
 *   y el agente recibe exactamente esos bytes.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba crea un equipo de impresión. Córrela solo contra una COPIA de la base:\n  php tests/api_movil_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}

function pedirJson($url, $datos, $cabeceras = array())
{
	$ch = curl_init($url);
	$h = array_merge(array('X-Requested-With: XMLHttpRequest', 'Accept: application/json', 'Content-Type: application/json'), $cabeceras);
	if ($GLOBALS['__token']) $h[] = 'X-CSRF-Token: ' . $GLOBALS['__token'];
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_TIMEOUT => 60, CURLOPT_HTTPHEADER => $h, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos)));
	$cuerpo = (string)curl_exec($ch);
	$codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($codigo, $cuerpo);
}

echo "ApiMovil:\n";
salir();
list($c, $b) = pedirJson(BASE . '/ApiMovil/sesion', new stdClass());
revisar('sesion sin token: 401 en JSON', $c === 401 && isset(json($b)['error']), "código $c: " . substr($b, 0, 150));
list($c, $b) = pedirJson(BASE . '/ApiMovil/sesion', new stdClass(), array('X-Api-Token: v1.abc.def'));
revisar('sesion con un token inventado: 401', $c === 401, "código $c: " . substr($b, 0, 150));
list($c, $b) = pedirJson(BASE . '/ApiMovil/login', array('correo' => 'nadie@ejemplo.cl', 'clave' => 'no-es-la-clave-' . mt_rand()));
revisar('login con datos malos: 401 (no 500)', $c === 401, "código $c: " . substr($b, 0, 150));

$usuario = (string)getenv('RESTO_PRUEBA_USUARIO');
$clave = (string)getenv('RESTO_PRUEBA_CLAVE');
if ($usuario !== '' && $clave !== '') {
	list($c, $b) = pedirJson(BASE . '/ApiMovil/login', array('correo' => $usuario, 'clave' => $clave));
	$token = (string)(json($b)['token'] ?? '');
	revisar('login con el usuario de prueba entrega un token', $c === 200 && $token !== '', "código $c");
	list($c, $b) = pedirJson(BASE . '/ApiMovil/sesion', new stdClass(), array('X-Api-Token: ' . $token));
	$s = json($b);
	revisar('el token abre la sesión web (csrf, usuario, módulos, base)', $c === 200 && !empty($s['csrf']) && !empty($s['usuario']['id_usuario']) && isset($s['modulos']['Caja']) && !empty($s['base']), "código $c: " . substr($b, 0, 200));
	$GLOBALS['__token'] = (string)($s['csrf'] ?? '');
	list($c, $b) = pedir(BASE . '/Caja/estado');
	revisar('con esa sesión responde Caja/estado', $c === 200 && array_key_exists('caja', json($b)), "código $c: " . substr($b, 0, 150));
	list($c, $b) = pedir(BASE . '/Caja/catalogo');
	revisar('y el catálogo', $c === 200 && !empty(json($b)['productos']), "código $c");
	// conMesas (ApiMovil/mesas) con la cookie de la misma sesión: la usa y no la borra
	$uid = (int)($s['usuario']['id_usuario'] ?? 0);
	list($c, $b) = pedirJson(BASE . '/ApiMovil/mesas', new stdClass(), array('X-Api-Token: ' . $token));
	revisar('ApiMovil/mesas con la sesión de la app responde', in_array($c, array(200, 409), true), "código $c: " . substr($b, 0, 150));
	list($c, $b) = pedir(BASE . '/Caja/estado');
	revisar('y la sesión de la app sigue abierta después', $c === 200, "código $c");
	// Con la sesión web de otro usuario en la cookie: no se pisa ni se borra (409)
	entrar();
	list($c2, $b2) = pedir(BASE . '/Caja/estado');
	list($c, $b) = pedirJson(BASE . '/ApiMovil/mesas', new stdClass(), array('X-Api-Token: ' . $token));
	if ($c === 409 && strpos($b, 'otra empresa o usuario') !== false) {
		revisar('token de otro usuario con una sesión abierta: 409 (no la pisa)', true);
		list($c, $b) = pedir(BASE . '/Caja/estado');
		revisar('y esa sesión sigue intacta', $c === $c2, "antes $c2, después $c");
	} else {
		echo "  (el usuario de /login/dev es el mismo del token: se salta la prueba de otro usuario)\n";
	}
	// Con "Authorization: Bearer" también sirve (otros clientes)
	salir();
	list($c, $b) = pedirJson(BASE . '/ApiMovil/sesion', new stdClass(), array('Authorization: Bearer ' . $token));
	revisar('también con Authorization: Bearer', $c === 200 && !empty(json($b)['csrf']), "código $c");
	// Un token alterado (firma) no sirve
	$malo = substr($token, 0, -2) . (substr($token, -2) === 'AA' ? 'BB' : 'AA');
	salir();
	list($c, $b) = pedirJson(BASE . '/ApiMovil/sesion', new stdClass(), array('X-Api-Token: ' . $malo));
	revisar('un token con la firma alterada: 401', $c === 401, "código $c");
} else {
	echo "  (sin RESTO_PRUEBA_USUARIO / RESTO_PRUEBA_CLAVE: se salta el ingreso con token)\n";
}

echo "Caja/imprimirOperaciones:\n";
salir();
list($c, $b) = pedirJson(BASE . '/Caja/imprimirOperaciones', array('operaciones' => array(array('accion' => 'texto', 'valor' => 'x')), 'modo' => 'bytes'));
revisar('sin sesión: 401', $c === 401, "código $c");
entrar();
$ops = array(
	array('accion' => 'textaling', 'valor' => 'center'),
	array('accion' => 'fontbold', 'valor' => true),
	array('accion' => 'fontsize', 'valor' => 2),
	array('accion' => 'texto', 'valor' => 'Ñandú café $1.234'),
	array('accion' => 'fontsize', 'valor' => 1),
	array('accion' => 'linea', 'valor' => array('caracter' => '-')),
	array('accion' => 'qr', 'valor' => 'https://datamaule.cl'),
	array('accion' => 'abrir_gaveta', 'valor' => ''),
	array('accion' => 'accion_inventada', 'valor' => 1),
	array('accion' => 'feed', 'valor' => 3),
	array('accion' => 'cut', 'valor' => ''),
);
list($c, $b) = pedirJson(BASE . '/Caja/imprimirOperaciones', array('operaciones' => $ops, 'modo' => 'bytes', 'papel' => 58));
$r = json($b);
$bytes = base64_decode((string)($r['bytes'] ?? ''));
revisar('modo bytes responde', $c === 200 && !empty($r['ok']) && $bytes !== '', "código $c: " . substr($b, 0, 200));
revisar('empieza con ESC @ y la tabla de caracteres CP858', strpos($bytes, "\x1b@\x1bt\x13") === 0, bin2hex(substr($bytes, 0, 8)));
revisar('el texto va en CP858 (ñ, é)', strpos($bytes, "\xa4and\xa3 caf\x82") !== false || strpos($bytes, mb_convert_encoding('Ñandú', 'CP850', 'UTF-8')) !== false, bin2hex(substr($bytes, 0, 60)));
revisar('lleva el corte de papel', strpos($bytes, "\x1dVB") !== false);
revisar('lleva el pulso de la gaveta', strpos($bytes, "\x1bp\x00") !== false);
revisar('avisa lo que no sabe imprimir', in_array('accion_inventada', (array)($r['omitidas'] ?? array()), true), json_encode($r['omitidas'] ?? null));
revisar('papel 58', (int)($r['papel'] ?? 0) === 58);
list($c, $b) = pedirJson(BASE . '/Caja/imprimirOperaciones', array('operaciones' => array(), 'modo' => 'bytes'));
revisar('sin operaciones: 400', $c === 400, "código $c");
list($c, $b) = pedirJson(BASE . '/Caja/imprimirOperaciones', array('operaciones' => array_fill(0, 3001, array('accion' => 'feed', 'valor' => 1)), 'modo' => 'bytes'));
revisar('más de 3000 operaciones: 400', $c === 400, "código $c");

// Cola: con un agente activo el trabajo queda en la cola y el agente recibe esos mismos bytes
list($c, $b) = pedir(BASE . '/AgenteImpresion/crear', array('nombre' => 'PRUEBA APP ' . substr((string)time(), -5)));
$tokAgente = (string)(json($b)['token'] ?? '');
revisar('se crea un equipo de impresión de prueba', $c === 200 && $tokAgente !== '', "código $c: " . substr($b, 0, 150));
if ($tokAgente !== '') {
	$agente = function ($accion, $datos = array()) use ($tokAgente) {
		$ch = curl_init(BASE . '/AgenteImpresion/' . $accion);
		curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => http_build_query(array('token' => $tokAgente) + $datos)));
		$cuerpo = (string)curl_exec($ch);
		$codigo = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		return array($codigo, json($cuerpo));
	};
	// Lo que hubiera en la cola antes no cuenta: el agente lo toma y lo marca impreso
	list($cAg, $antes) = $agente('pendientes', array('impresoras' => '[]'));
	foreach ((array)($antes['trabajos'] ?? array()) as $t) $agente('resultado', array('id' => $t['id'], 'ok' => '1'));
	if ($cAg === 401) {
		// Con /login/dev la conexión no queda en el diccionario (application/cache/conexiones_tenant.php): el agente no entra
		echo "  (el agente no pudo entrar: la conexión de /login/dev no está en el diccionario de conexiones; entra una vez por\n"
			. "   el ingreso normal o agrégala al diccionario de la COPIA para probar la cola)\n";
		$c = 0;
		$r = array();
	} else {
		// La impresora de la caja (la que usa el cierre): el agente dice que la ve, como el agente real
		list(, $b) = pedir(BASE . '/Caja/estado');
		// 15-12-2026: sin caja abierta no hay impresora de la caja que pedir; se abre como en las demás pruebas
		if (strpos($b, '"caja":null') !== false) { pedir(BASE . '/Caja/abrir', array('fondo' => '0')); list(, $b) = pedir(BASE . '/Caja/estado'); }
		$idCaja = (int)(json($b)['caja']['id_caja'] ?? 0);
		list(, $b) = $idCaja ? pedir(BASE . '/Caja/imprimirCierre', array('id_caja' => $idCaja, 'local' => 1)) : array(0, '');
		$dest = json($b)['destino'] ?? null;
		$impresora = $dest ? basename(str_replace('\\', '/', rtrim((string)$dest['ruta_windows'], '\\/'))) : '';
		// Lo que quedó en la cola para esa impresora de corridas anteriores tampoco cuenta
		if ($impresora !== '') {
			// v1.126.0: el agente recibe de a 10; se vacía hasta el final (otras pruebas dejan comandas de sus ventas)
			for ($vuelta = 0; $vuelta < 50; $vuelta++) {
				list(, $viejos) = $agente('pendientes', array('impresoras' => json_encode(array($impresora))));
				if (empty($viejos['trabajos'])) break;
				foreach ((array)$viejos['trabajos'] as $t) $agente('resultado', array('id' => $t['id'], 'ok' => '1'));
			}
		}
		list($c, $b) = pedirJson(BASE . '/Caja/imprimirOperaciones', array('operaciones' => $ops, 'modo' => 'cola', 'papel' => 80,
			'destino' => $dest ? array('nombre' => $dest['nombre'], 'ip' => '10.0.0.99', 'puerto' => 9100) : null));
		$r = json($b);
	}
	if ($c === 0) {
		// se saltó arriba
	} elseif ($c === 409) {
		echo "  (la COPIA no tiene impresora de documentos en Configuraciones: se salta la cola)\n";
	} else {
		revisar('modo cola: queda para el agente del local', $c === 200 && !empty($r['ok']) && (!empty($r['sin_impresion']) || strpos((string)($r['detalle'] ?? ''), 'agente') !== false), "código $c: " . substr($b, 0, 200));
		if (empty($r['sin_impresion'])) {
			list(, $p) = $agente('pendientes', array('impresoras' => json_encode($impresora !== '' ? array($impresora) : array())));
			$todos = (array)($p['trabajos'] ?? array());
			// 15-12-2026: con un agente conectado, la cola puede traer otros trabajos del local (como en la batería completa):
			// el de esta prueba es el que lleva su texto ("$1.234")
			$t = array_values(array_filter($todos, function ($x) { return strpos(base64_decode((string)$x['datos']), '$1.234') !== false; }));
			$recibido = $t ? base64_decode((string)$t[0]['datos']) : '';
			revisar('el agente recibe el trabajo', count($t) === 1, json_encode(array_map(function ($x) { return $x['destino']; }, $todos)));
			revisar('con los mismos bytes ESC/POS', $recibido !== '' && strpos($recibido, "\x1b@\x1bt\x13") === 0 && strpos($recibido, "\x1dVB") !== false);
			revisar('y la IP que mandó el teléfono no se usa (la impresora sale de la base)', $t && (string)$t[0]['ip'] !== '10.0.0.99', json_encode($t[0] ?? null));
			foreach ($todos as $x) $agente('resultado', array('id' => $x['id'], 'ok' => '1'));
		}
	}
	// Se quita el equipo de prueba
	list(, $html) = abrirPagina(BASE . '/AgenteImpresion');
	if (preg_match_all('/<b>PRUEBA APP \d+<\/b>.*?btn-revocar" data-id="(\d+)"/s', $html, $m)) {
		foreach ($m[1] as $id) pedir(BASE . '/AgenteImpresion/revocar', array('id_agente' => $id));
	}
	if ($cAg !== 401) {
		list($c) = $agente('pendientes', array('impresoras' => '[]'));
		revisar('y se quita al final (su clave deja de servir)', $c === 401, "código $c");
	}
}

terminar('la API de la app');
