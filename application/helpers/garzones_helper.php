<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.77.0 (pedido del usuario): módulo de garzones.
 *
 * En el local hay equipos para admin, caja y garzones. Un administrador entra normal en el equipo de los garzones y en
 * Configuraciones > Garzones presiona "Usar este equipo para garzones": el equipo queda unido a la empresa y a una
 * sucursal, y desde ahí solo muestra la pantalla del PIN (controllers/Garzon.php). Con el PIN de 4 números el garzón
 * entra a la Caja en "modo garzón": solo ve las mesas de su sucursal y solo toma pedidos (enviar, agregar, anular un
 * producto y sacar la precuenta). Nunca cobra.
 *
 * El navegador guarda una cookie "<conexión>.<id del equipo>.<llave>". En la base solo queda el sha256 de la llave
 * (equipo_garzon_web.llave_hash), así que con la base no se puede armar la cookie de un equipo.
 */

const GARZON_COOKIE = 'resto_equipo_garzon';
const GARZON_COOKIE_DIAS = 400;
// v1.78.3: equipo que este navegador tuvo antes de desvincularse ("con.id", sin la llave): al volver a usarlo para
// garzones se reactiva esa misma fila en vez de crear otra (pedido del usuario: la lista se llenaba de desactivados)
const GARZON_COOKIE_ANTERIOR = 'resto_equipo_garzon_ant';   // los navegadores no guardan una cookie por más tiempo; se renueva en cada uso

/** ¿La sesión actual es la de un garzón (entró con PIN en el equipo de garzones)? */
function garzon_sesion($CI = null)
{
	$CI = $CI ?: get_instance();
	return (bool)$CI->session->userdata('modo_garzon');
}

/** ¿La base tiene el módulo de garzones (la migración 20261215100000 ya corrió)? */
function garzon_columnas($db)
{
	static $m = array();
	$k = spl_object_hash($db);
	if (!isset($m[$k])) {
		$r = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public'
			AND ((table_name = 'usuario' AND column_name = 'pin_garzon_web') OR (table_name = 'configuracion' AND column_name = 'usar_garzones_web')
			OR (table_name = 'equipo_garzon_web' AND column_name = 'llave_hash'))");
		$f = $r ? $r->row() : null;
		$m[$k] = $f && (int)$f->n === 3;
	}
	return $m[$k];
}

/** Configuraciones > Módulo de garzones (encendido) y si vuelve al PIN después de enviar el pedido. */
function garzon_config($db)
{
	$c = array('activo' => false, 'volver_pin' => true);
	if (!garzon_columnas($db)) return $c;
	$r = $db->query('SELECT usar_garzones_web AS activo, garzon_volver_pin_web AS volver FROM configuracion LIMIT 1');
	$f = $r ? $r->row() : null;
	if (!$f) return $c;
	$si = function ($v) { return $v === true || $v === 't' || $v === 1 || $v === '1'; };
	$c['activo'] = $si($f->activo);
	// Vacío (NULL) = como viene la columna: vuelve al PIN
	$c['volver_pin'] = $f->volver === null ? true : $si($f->volver);
	return $c;
}

/** Lee la cookie del equipo: array(con, id, llave) o null si no hay o no tiene la forma esperada. */
function garzon_cookie_leer()
{
	$v = isset($_COOKIE[GARZON_COOKIE]) ? (string)$_COOKIE[GARZON_COOKIE] : '';
	if (!preg_match('/^([A-Za-z0-9_-]{1,80})\.(\d{1,9})\.([a-f0-9]{64})$/', $v, $m)) return null;
	return array('con' => $m[1], 'id' => (int)$m[2], 'llave' => $m[3]);
}

function garzon_cookie_poner($con, $id, $llave)
{
	$valor = $con . '.' . (int)$id . '.' . $llave;
	$seguro = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
	setcookie(GARZON_COOKIE, $valor, array('expires' => time() + GARZON_COOKIE_DIAS * 86400, 'path' => '/', 'secure' => $seguro,
		'httponly' => true, 'samesite' => 'Lax'));
	$_COOKIE[GARZON_COOKIE] = $valor;
}

function garzon_cookie_borrar()
{
	$c = garzon_cookie_leer();
	if ($c) {
		$seguro = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
		setcookie(GARZON_COOKIE_ANTERIOR, $c['con'] . '.' . (int)$c['id'], array('expires' => time() + GARZON_COOKIE_DIAS * 86400, 'path' => '/',
			'secure' => $seguro, 'httponly' => true, 'samesite' => 'Lax'));
	}
	setcookie(GARZON_COOKIE, '', array('expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax'));
	unset($_COOKIE[GARZON_COOKIE]);
}

/**
 * Equipo de garzones vigente con esa id y llave (fila de equipo_garzon_web) o null. La llave se compara por su sha256
 * con hash_equals (sin diferencia de tiempo entre una llave casi correcta y una muy distinta).
 */
function garzon_equipo($db, $id, $llave)
{
	if ((int)$id <= 0 || !garzon_columnas($db)) return null;
	$r = $db->query('SELECT id_equipo_garzon, nombre, COALESCE(id_sucursal_intranet, 0) AS id_sucursal, llave_hash
		FROM equipo_garzon_web WHERE id_equipo_garzon = ? AND vigente IS TRUE', array((int)$id));
	$f = $r ? $r->row() : null;
	if (!$f || !hash_equals((string)$f->llave_hash, hash('sha256', (string)$llave))) return null;
	unset($f->llave_hash);
	return $f;
}

/**
 * Crea el equipo y devuelve array(id, llave). La llave son 32 bytes al azar: solo la conoce el navegador del equipo.
 */
function garzon_equipo_crear($db, $nombre, $idSucursal, $idUsuario)
{
	$llave = bin2hex(random_bytes(32));
	$r = $db->query('INSERT INTO equipo_garzon_web (nombre, id_sucursal_intranet, llave_hash, id_usuario_crea) VALUES (?, ?, ?, ?) RETURNING id_equipo_garzon',
		array(mb_substr((string)$nombre, 0, 60), (int)$idSucursal > 0 ? (int)$idSucursal : null, hash('sha256', $llave), (int)$idUsuario ?: null));
	$f = $r ? $r->row() : null;
	if (!$f) throw new Exception('No se pudo registrar el equipo', 500);
	return array((int)$f->id_equipo_garzon, $llave);
}

/** v1.78.3: id del equipo que tuvo este navegador en la empresa $con (0 = ninguno). */
function garzon_cookie_anterior($con)
{
	$v = isset($_COOKIE[GARZON_COOKIE_ANTERIOR]) ? (string)$_COOKIE[GARZON_COOKIE_ANTERIOR] : '';
	if (!preg_match('/^([A-Za-z0-9_-]{1,80})\.(\d{1,9})$/', $v, $m) || $m[1] !== (string)$con) return 0;
	return (int)$m[2];
}

/**
 * v1.78.3: vuelve a activar el equipo desactivado $id con una llave nueva (la anterior ya no sirve), su sucursal y su
 * nombre ('' = el que tenía). Devuelve array(id, llave) o null si no existe o sigue activo (no se le quita a otro navegador).
 */
function garzon_equipo_reactivar($db, $id, $nombre, $idSucursal, $idUsuario)
{
	if ((int)$id <= 0) return null;
	$llave = bin2hex(random_bytes(32));
	$r = $db->query("UPDATE equipo_garzon_web SET vigente = true, llave_hash = ?, nombre = COALESCE(NULLIF(?, ''), nombre), id_sucursal_intranet = ?,
			id_usuario_crea = ?, fecha_creacion = now(), fecha_baja = NULL, id_usuario_baja = NULL
		WHERE id_equipo_garzon = ? AND vigente IS FALSE RETURNING id_equipo_garzon",
		array(hash('sha256', $llave), mb_substr((string)$nombre, 0, 60), (int)$idSucursal > 0 ? (int)$idSucursal : null, (int)$idUsuario ?: null, (int)$id));
	$f = $r ? $r->row() : null;
	return $f ? array((int)$f->id_equipo_garzon, $llave) : null;
}

/** Desactiva el equipo (queda en la lista como "Desactivado"; su navegador vuelve al ingreso normal). */
function garzon_equipo_desactivar($db, $id, $idUsuario)
{
	$db->query('UPDATE equipo_garzon_web SET vigente = false, fecha_baja = now(), id_usuario_baja = ? WHERE id_equipo_garzon = ? AND vigente IS TRUE',
		array((int)$idUsuario ?: null, (int)$id));
	return $db->affected_rows() > 0;
}

/** Valida un PIN como se graba: exactamente 4 números. */
function garzon_pin_valido($pin)
{
	return is_string($pin) && preg_match('/^[0-9]{4}$/', $pin) === 1;
}
