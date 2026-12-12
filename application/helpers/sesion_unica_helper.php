<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.84.0 (pedido del usuario: "que sea una sesión por equipo, que no pueda abrirla en otros equipos").
 * Configuraciones > Un usuario en un solo equipo (configuracion.una_sesion_usuario_web, migración 20261217100000).
 *
 * Con la opción encendida, el primer equipo que entra con un usuario se queda con él (tabla sesion_usuario_web, una fila
 * por usuario). Otro equipo que entre con el mismo usuario no puede: se le cierra la sesión y el ingreso explica en qué
 * equipo está abierto. El usuario queda libre:
 *  - al presionar Cerrar sesión en el equipo que lo tiene;
 *  - si ese equipo deja de dar señales SESION_UNICA_MINUTOS (se apagó o cerró el navegador; mientras una página está
 *    abierta, menuTop manda una señal cada minuto);
 *  - si gerencia la cierra en Configuraciones (el equipo que la tenía sale con un aviso en su próxima acción).
 *
 * La sesión se reconoce por una clave al azar guardada en ella (sesion_unica_clave), no por el id de sesión de PHP,
 * que CodeIgniter cambia cada 5 minutos. No aplica al modo garzón (PIN) ni al superusuario de DATAMAULE (soporte entra
 * en varios locales a la vez).
 */

defined('SESION_UNICA_MINUTOS') OR define('SESION_UNICA_MINUTOS', 5);
defined('SESION_UNICA_COOKIE') OR define('SESION_UNICA_COOKIE', 'resto_sesion_aviso');

/** ¿La empresa de la sesión tiene la opción encendida? (consulta corta; una vez por petición) */
function sesion_unica_activa($db, $CI = null)
{
	static $cache = array();
	$k = spl_object_hash($db);
	if (isset($cache[$k])) return $cache[$k];
	$cache[$k] = false;
	// Las columnas se buscan una vez por sesión y empresa (cuando ya existen); la casilla sí se lee en cada petición
	$conCols = $CI && $CI->session->userdata('sesion_unica_cols') === sesion_unica_empresa($CI);
	if (!$conCols) {
		$q = @$db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public'
			AND ((table_name = 'configuracion' AND column_name = 'una_sesion_usuario_web') OR (table_name = 'sesion_usuario_web' AND column_name = 'ultima_senal'))");
		$r = $q ? $q->row() : null;
		if (!$r || (int)$r->n !== 2) return false;
		if ($CI) $CI->session->set_userdata('sesion_unica_cols', sesion_unica_empresa($CI));
	}
	$q = @$db->query('SELECT (una_sesion_usuario_web IS TRUE) AS ok FROM configuracion LIMIT 1');
	$r = $q ? $q->row() : null;
	return $cache[$k] = ($r && ($r->ok === 't' || $r->ok === true));
}

/** Navegador y sistema del equipo, para que el aviso diga dónde está abierto (ej. "Chrome en Windows"). */
function sesion_unica_equipo($ua)
{
	$ua = (string)$ua;
	$nav = 'Navegador';
	foreach (array('Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox',
		'Chrome/' => 'Chrome', 'Safari/' => 'Safari') as $marca => $nombre) {
		if (stripos($ua, $marca) !== false) { $nav = $nombre; break; }
	}
	$so = '';
	foreach (array('Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'Mac',
		'CrOS' => 'Chromebook', 'Linux' => 'Linux') as $marca => $nombre) {
		if (stripos($ua, $marca) !== false) { $so = $nombre; break; }
	}
	return mb_substr($nav . ($so !== '' ? ' en ' . $so : ''), 0, 120);
}

/** Clave al azar de esta sesión (sobrevive a los cambios de id de sesión de CodeIgniter). */
function sesion_unica_clave($CI)
{
	$c = (string)$CI->session->userdata('sesion_unica_clave');
	if (!preg_match('/^[a-f0-9]{32}$/', $c)) {
		$c = bin2hex(random_bytes(16));
		$CI->session->set_userdata('sesion_unica_clave', $c);
	}
	return $c;
}

/** Empresa de la sesión (un superusuario puede cambiar de empresa: cada una tiene su propia tabla). */
function sesion_unica_empresa($CI)
{
	return (string)$CI->session->userdata('db_server') . '|' . (string)$CI->session->userdata('bd_name');
}

/**
 * Revisa la sesión en cada petición con sesión (hooks/Permisos). Devuelve null si puede seguir, o el motivo por el que
 * se le cierra: array('codigo' => 'ocupado'|'desplazado'|'cerrada', 'mensaje' => texto para el ingreso).
 */
function sesion_unica_revisar($CI, $db)
{
	$idUsuario = (int)$CI->session->userdata('id_usuario');
	if ($idUsuario <= 0 || (int)$CI->session->userdata('id_rol_intranet') === 1 || $CI->session->userdata('modo_garzon')) return null;
	if (!sesion_unica_activa($db, $CI)) return null;

	$clave = sesion_unica_clave($CI);
	$empresa = sesion_unica_empresa($CI);
	$tomadas = (array)$CI->session->userdata('sesion_unica_tomadas');
	$min = (int)SESION_UNICA_MINUTOS;
	$fila = $db->query("SELECT clave, equipo, CASE WHEN inicio::date = current_date THEN 'desde las ' || to_char(inicio, 'HH24:MI')
				ELSE 'desde el ' || to_char(inicio, 'DD/MM') || ' a las ' || to_char(inicio, 'HH24:MI') END AS desde, (ultima_senal > now() - interval '$min minutes') AS vigente,
			(ultima_senal < now() - interval '1 minute') AS renovar
		FROM sesion_usuario_web WHERE id_usuario = ?", array($idUsuario))->row();

	if ($fila && $fila->clave === $clave) {
		if ($fila->renovar === 't' || $fila->renovar === true) {
			$db->query('UPDATE sesion_usuario_web SET ultima_senal = now() WHERE id_usuario = ? AND clave = ?', array($idUsuario, $clave));
		}
		if (empty($tomadas[$empresa])) { $tomadas[$empresa] = 1; $CI->session->set_userdata('sesion_unica_tomadas', $tomadas); }
		return null;
	}
	if ($fila && !empty($tomadas[$empresa])) {
		// Este equipo lo tenía y ya no: gerencia lo cerró, o se apagó más de 5 minutos y otro equipo entró
		if (strpos($fila->clave, 'cerrada') === 0) {
			return array('codigo' => 'cerrada', 'mensaje' => 'Gerencia cerró tu sesión en este equipo (Configuraciones > Un usuario en un solo equipo). Vuelve a ingresar.');
		}
		return array('codigo' => 'desplazado', 'mensaje' => 'Tu usuario se abrió en otro equipo (' . ($fila->equipo !== '' ? $fila->equipo . ', ' : '') . $fila->desde
			. ') y aquí se cerró la sesión.');
	}
	if ($fila && ($fila->vigente === 't' || $fila->vigente === true)) {
		return array('codigo' => 'ocupado', 'mensaje' => 'Este usuario ya está abierto en otro equipo (' . ($fila->equipo !== '' ? $fila->equipo . ', ' : '') . $fila->desde
			. '). Cierra la sesión en ese equipo o pide a gerencia que la cierre en Configuraciones. Si ese equipo se apagó, queda libre a los ' . $min . ' minutos.');
	}

	// Libre (sin fila o la de un equipo que ya no da señales): este equipo se queda con el usuario. Si dos entran a la vez,
	// solo uno lo consigue (la condición va en el mismo UPDATE / INSERT) y el otro vuelve a revisar.
	$equipo = sesion_unica_equipo($CI->input->user_agent());
	$ip = mb_substr((string)$CI->input->ip_address(), 0, 45);
	if ($fila) {
		$db->query("UPDATE sesion_usuario_web SET clave = ?, equipo = ?, ip = ?, inicio = now(), ultima_senal = now()
			WHERE id_usuario = ? AND clave = ? AND ultima_senal <= now() - interval '$min minutes'", array($clave, $equipo, $ip, $idUsuario, $fila->clave));
	} else {
		$db->query('INSERT INTO sesion_usuario_web (id_usuario, clave, equipo, ip) VALUES (?, ?, ?, ?) ON CONFLICT (id_usuario) DO NOTHING',
			array($idUsuario, $clave, $equipo, $ip));
	}
	$dueno = $db->query('SELECT clave FROM sesion_usuario_web WHERE id_usuario = ?', array($idUsuario))->row();
	if ($dueno && $dueno->clave === $clave) {
		$tomadas[$empresa] = 1;
		$CI->session->set_userdata('sesion_unica_tomadas', $tomadas);
		return null;
	}
	return array('codigo' => 'ocupado', 'mensaje' => 'Este usuario se acaba de abrir en otro equipo. Cierra la sesión allá o pide a gerencia que la cierre en Configuraciones.');
}

/** Al cerrar sesión (o cambiar de empresa): suelta el usuario si esta sesión lo tenía. */
function sesion_unica_soltar($CI)
{
	$idUsuario = (int)$CI->session->userdata('id_usuario');
	$clave = (string)$CI->session->userdata('sesion_unica_clave');
	if ($idUsuario <= 0 || $clave === '' || !$CI->session->userdata('db_server')) return;
	try {
		$CI->load->helper('tenant');
		$db = get_tenant_db($CI);
		$db->db_debug = false;
		$q = @$db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = 'sesion_usuario_web'");
		$r = $q ? $q->row() : null;
		if ($r && (int)$r->n > 0) @$db->query('DELETE FROM sesion_usuario_web WHERE id_usuario = ? AND clave = ?', array($idUsuario, $clave));
	} catch (Throwable $e) {
		log_message('error', 'sesion_unica_soltar: ' . $e->getMessage());
	}
	$CI->session->unset_userdata(array('sesion_unica_tomadas'));
}

/** Aviso para la pantalla de ingreso (la sesión se destruye, así que va en una cookie corta). */
function sesion_unica_avisar($mensaje)
{
	setcookie(SESION_UNICA_COOKIE, base64_encode(mb_substr((string)$mensaje, 0, 400)),
		array('expires' => time() + 300, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'));
}

/** Lee y borra el aviso (pantalla de ingreso). */
function sesion_unica_aviso_leer()
{
	$v = isset($_COOKIE[SESION_UNICA_COOKIE]) ? base64_decode((string)$_COOKIE[SESION_UNICA_COOKIE], true) : false;
	if (isset($_COOKIE[SESION_UNICA_COOKIE])) setcookie(SESION_UNICA_COOKIE, '', array('expires' => time() - 3600, 'path' => '/'));
	return is_string($v) ? $v : '';
}
