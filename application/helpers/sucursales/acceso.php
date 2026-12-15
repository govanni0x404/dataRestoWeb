<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Quién puede ver qué sucursal (multisucursal). Se carga con $this->load->helper('sucursal_empresa').
 *
 * v1.97.0: DATAMAULE ve todo; gerencia y administradores eligen sucursal o "Todas" dentro de su empresa; cajeros,
 * garzones y demás roles trabajan en la sucursal de la intranet (si es 0 o no es de esta base, la por defecto).
 */

/**
 * ¿Puede cambiar de sucursal y ver "Todas"? v1.97.0 (pedido del usuario: "datamaule puede ver todo, y los admins ven de su
 * negocio solamente"): el superusuario DATAMAULE (rol 1 de la intranet) y, dentro de su propia empresa (esta base), la
 * gerencia (rol 1 de la base) y los usuarios marcados como administrador. Los demás trabajan en la sucursal de la intranet.
 * El modo garzón nunca. Cambiar de EMPRESA sigue siendo solo de DATAMAULE (Login::puedeCambiarEmpresa).
 */
function puede_ver_todas_sucursales($db)
{
	$CI = get_instance();
	if ($CI->session->userdata('modo_garzon')) return false;
	$CI->load->helper('permisos_web');
	return es_superusuario($CI) || es_admin_negocio($db);
}

/** v1.97.0: gerencia (rol 1 de esta base) o usuario administrador (usuario.esadmin) de esta empresa. */
function es_admin_negocio($db)
{
	static $m = array();
	$CI = get_instance();
	$id = (int)$CI->session->userdata('id_usuario');
	if ((int)$CI->session->userdata('id_rol') === 1) return true;
	if ($id <= 0) return false;
	$k = spl_object_hash($db) . '|' . $id;
	if (!isset($m[$k])) {
		$r = $db->query('SELECT 1 FROM usuario WHERE id_usuario = ? AND esadmin IS TRUE LIMIT 1', array($id));
		$m[$k] = (bool)($r && $r->row());
	}
	return $m[$k];
}

/**
 * Sucursales autorizadas de la sesión web: la intranet manda, no las asignaciones locales antiguas.
 * v1.97.0: si la sucursal de la sesión es 0 o no es de esta base (equipo de garzones sin sucursal, token antiguo de la app,
 * sucursal de la intranet que no se sincronizó), se usa la sucursal por defecto de la base (casa matriz o la primera), como
 * antes de la v1.96.2: nunca se deja a la persona sin ver nada.
 */
function sucursales_usuario_sesion($db)
{
	$base = sucursales_base($db);
	if (puede_ver_todas_sucursales($db)) return array_keys($base);
	$id = (int)get_instance()->session->userdata('id_sucursal');
	if (isset($base[$id])) return array($id);
	return $base ? array((int)key($base)) : array();
}

/** Sucursales del selector: DATAMAULE y, dentro de su empresa, gerencia y administradores (v1.97.0). */
function sucursales_elegibles($db)
{
	return es_multisucursal($db) && puede_ver_todas_sucursales($db) ? sucursales_base($db) : array();
}

/** ¿Puede este usuario elegir la sucursal de trabajo en el menú? Solo quien ve todas (con más de una sucursal). */
function puede_elegir_sucursal($db)
{
	return count(sucursales_elegibles($db)) > 0;
}

/** ¿Puede trabajar en la sucursal $idSucursal (abrir caja, ver sus documentos)? Quien ve todas, siempre; los demás, solo en la suya. */
function usuario_en_sucursal($db, $idSucursal)
{
	if (!es_multisucursal($db) || puede_ver_todas_sucursales($db)) return true;
	return in_array((int)$idSucursal, sucursales_usuario_sesion($db), true);
}

/**
 * Sucursales asignadas a un usuario en DataRestoWeb (tabla usuario_sucursal_web), solo las vigentes de esta base, en el
 * orden de la lista (casa matriz primero). Hoy la usa el PIN de garzones: la sucursal del garzón se elige en
 * Mesas > Garzones y su PIN solo sirve en el equipo de esa sucursal. Vacío = sin restricción.
 */
function usuario_sucursales($db, $idUsuario)
{
	static $m = array();
	$idUsuario = (int)$idUsuario;
	if ($idUsuario <= 0 || !suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet')) return array();
	$k = spl_object_hash($db) . '|' . $idUsuario;
	if (!isset($m[$k])) {
		$m[$k] = array();
		$base = sucursales_base($db);
		$r = $db->query('SELECT id_sucursal_intranet AS s FROM usuario_sucursal_web WHERE id_usuario = ? ORDER BY id_sucursal_intranet', array($idUsuario));
		foreach ($r ? $r->result() : array() as $f) if (isset($base[(int)$f->s])) $m[$k][] = (int)$f->s;
		// En el orden de la lista de sucursales (casa matriz primero)
		$orden = array_flip(array_keys($base));
		usort($m[$k], function ($a, $b) use ($orden) { return $orden[$a] - $orden[$b]; });
	}
	return $m[$k];
}
