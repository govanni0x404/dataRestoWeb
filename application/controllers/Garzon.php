<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.77.0 (pedido del usuario): ingreso de los garzones con PIN en el equipo de garzones.
 *
 *   GET  index.php/Garzon               pantalla del PIN (solo en un equipo vinculado en Configuraciones > Garzones)
 *   POST index.php/Garzon/entrar        {pin, token}: entra a la Caja en modo garzón (solo mesas y pedidos)
 *   GET  index.php/Garzon/salir         cierra la sesión del garzón y vuelve al PIN
 *   POST index.php/Garzon/desvincular   {clave, token}: con la clave de administrador, el equipo deja de ser de garzones
 *   GET  index.php/Garzon/menu          v1.79.0: desde el menú (Garzones): guarda la sesión de quien lo abre y muestra el PIN
 *   GET  index.php/Garzon/volverMenu    v1.79.0: devuelve esa sesión y vuelve al menú (no se cierra la sesión)
 *
 * Desde el menú no hace falta equipo vinculado: la empresa y la sucursal son las de la sesión guardada
 * ('garzon_menu_previa'). Mientras el garzón trabaja, la sesión es la suya (solo mesas, sin cobrar), igual que en el equipo.
 *
 * No pasa por la intranet: el equipo sabe su empresa por la cookie que dejó Configuraciones (helpers/garzones_helper.php)
 * y el PIN se busca en usuario.pin_garzon_web de esa base. Es público en hooks/Permisos.php; se protege con la llave del
 * equipo, un token de la pantalla (no se puede mandar el PIN desde otra página) y el límite de intentos.
 */
class Garzon extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->helper(array('url', 'garzones', 'version'));
	}

	public function index()
	{
		if (garzon_sesion($this) && $this->session->userdata('nombre_usuario')) {
			redirect(base_url() . 'index.php/Caja');
			return;
		}
		$previa = $this->previa();
		if ($previa) {
			$e = $this->desdeMenu($previa);
			if (!$e['ok']) { $this->volverMenu(); return; }
			$token = bin2hex(random_bytes(16));
			$this->session->set_userdata('garzon_pin_token', $token);
			$this->load->view('login/garzon_pin.php', array(
				'token' => $token,
				'equipo' => 'Abierto por ' . (string)$previa['nombre_usuario'],
				'sucursal' => $e['sucursal'],
				'empresa' => $this->nombreEmpresa($e['db']),
				'menu' => base_url() . 'index.php/Garzon/volverMenu',
			));
			return;
		}
		$e = $this->equipoActual();
		if (!$e['ok']) {
			$this->aviso($e['motivo']);
			return;
		}
		$token = bin2hex(random_bytes(16));
		$this->session->set_userdata('garzon_pin_token', $token);
		$this->load->helper('sucursal_empresa');
		$sucursales = sucursales_base($e['db']);
		$this->load->view('login/garzon_pin.php', array(
			'token' => $token,
			'equipo' => (string)$e['equipo']->nombre,
			'sucursal' => isset($sucursales[(int)$e['equipo']->id_sucursal]) ? $sucursales[(int)$e['equipo']->id_sucursal] : '',
			'empresa' => $this->nombreEmpresa($e['db']),
		));
	}

	/** El garzón escribió su PIN: entra a la Caja en modo garzón. Responde {ok, ir} o {ok: false, mensaje}. */
	public function entrar()
	{
		$this->responder(function () {
			if ($this->input->method() !== 'post') throw new Exception('Método no permitido', 405);
			$previa = $this->previa();
			$e = $previa ? $this->desdeMenu($previa) : $this->equipoActual();
			if (!$e['ok']) throw new Exception($this->textoMotivo($e['motivo']), 409);
			$this->exigirToken();
			$db = $e['db'];
			$this->load->library('Limite_intentos');
			$conteo = 'garzon_pin|' . $e['con'] . '|' . ($previa ? 'menu' . (int)$previa['id_usuario'] : (int)$e['equipo']->id_equipo_garzon);
			$this->limite_intentos->revisar($conteo);
			$pin = trim((string)$this->input->post('pin'));
			$u = null;
			if (garzon_pin_valido($pin)) {
				$u = $db->query('SELECT id_usuario, nombre_usuario, COALESCE(id_rol, 0) AS id_rol FROM usuario
					WHERE pin_garzon_web = ? AND vigente IS NOT FALSE LIMIT 1', array($pin))->row();
			}
			if (!$u) {
				$quedan = $this->limite_intentos->fallo($conteo);
				if ($quedan <= 0) $this->limite_intentos->revisar($conteo);   // recién bloqueado: dice cuánto esperar
				throw new Exception('PIN incorrecto' . ($quedan <= 2 ? ' (quedan ' . $quedan . ' intento' . ($quedan === 1 ? '' : 's') . ')' : ''), 403);
			}
			// Cada garzón trabaja en su sucursal (Usuarios por sucursal). Sin sucursales asignadas = todas, como en el resto del sistema.
			$idSuc = (int)$e['equipo']->id_sucursal;
			$this->load->helper('sucursal_empresa');
			if ($idSuc > 0 && es_multisucursal($db)) {
				$propias = usuario_sucursales($db, (int)$u->id_usuario);
				if ($propias && !in_array($idSuc, $propias, true)) {
					$this->limite_intentos->fallo($conteo);
					throw new Exception('Este PIN no tiene acceso a esta sucursal', 403);
				}
			}
			$this->limite_intentos->exito($conteo);

			$this->session->sess_regenerate(TRUE);
			// Solo lo que usan la Caja y las mesas (ver helpers/sucursal_empresa_helper.php y models/Mcaja.php)
			$this->session->unset_userdata(array('csrf_web', 'garzon_pin_token', 'caja_comandas', 'caja_lista_autorizada', 'is_logued_in',
				'correo_acceso', 'lista_conexiones', 'autoriza_cambio_conexion', 'nombre_rol_web'));
			// v1.79.0: desde el menú, la sesión queda solo con la guardada (nada de quien la abrió queda a la vista del garzón)
			if ($previa) $this->limpiarSesion(array('garzon_menu_previa' => $previa));
			$this->session->set_userdata(array(
				'garzon_desde_menu' => (bool)$previa,
				'modo_garzon' => true,
				'id_equipo_garzon' => (int)$e['equipo']->id_equipo_garzon,
				'nombre_conexion' => $e['con'],
				'db_server' => $e['par']['srv'],
				'bd_name' => $e['par']['bd'],
				'id_usuario' => (int)$u->id_usuario,
				'nombre_usuario' => trim((string)$u->nombre_usuario) !== '' ? trim((string)$u->nombre_usuario) : 'GARZÓN',
				'id_rol' => (int)$u->id_rol,
				'id_sucursal' => $idSuc,
				'id_sucursal_trabajo' => $idSuc,
				'id_software' => RESTO_ID_SOFTWARE,
			));
			if (!$previa) {
				$db->query('UPDATE equipo_garzon_web SET ultimo_uso = now() WHERE id_equipo_garzon = ?', array((int)$e['equipo']->id_equipo_garzon));
				// La cookie del equipo dura 400 días desde el último uso
				garzon_cookie_poner($e['con'], (int)$e['equipo']->id_equipo_garzon, $e['llave']);
			}
			log_message('info', 'Garzón: entró ' . $u->nombre_usuario . ' (usuario ' . (int)$u->id_usuario . ') ' . ($previa ? 'desde el menú de ' . $previa['nombre_usuario'] : 'en el equipo ' . (int)$e['equipo']->id_equipo_garzon));
			return array('ok' => true, 'ir' => base_url() . 'index.php/Caja');
		});
	}

	/** Cierra la sesión del garzón (el equipo sigue siendo de garzones) y vuelve a la pantalla del PIN. */
	public function salir()
	{
		// v1.79.0: desde el menú, el garzón sale al PIN y la sesión guardada sigue esperando ("Volver al menú")
		$previa = $this->previa();
		if ($previa) $this->limpiarSesion(array('garzon_menu_previa' => $previa));
		else $this->session->sess_destroy();
		redirect(base_url() . 'index.php/Garzon');
	}

	/**
	 * v1.79.0 (pedido del usuario): Garzones en el menú. Quien tiene una sesión normal (y el permiso Garzones del menú) abre
	 * el PIN en su mismo equipo sin vincularlo; su sesión se guarda y vuelve con "Volver al menú" o "Salir" del garzón.
	 */
	public function menu()
	{
		if (garzon_sesion($this)) { redirect(base_url() . 'index.php/Caja'); return; }
		if ($this->previa()) { redirect(base_url() . 'index.php/Garzon'); return; }
		if (strlen((string)$this->session->userdata('nombre_usuario')) === 0) { redirect(base_url() . 'index.php/Login'); return; }
		$this->load->helper(array('permisos_web', 'tenant'));
		if (!permiso_web($this, 'Garzon')) show_error('Tu rol no tiene acceso a Garzones', 403, 'Sin acceso');
		$db = get_tenant_db($this);
		if (!garzon_columnas($db) || !garzon_config($db)['activo']) {
			show_error('El módulo de garzones está apagado. Enciéndelo en Configuraciones > Garzones.', 409, 'Garzones');
		}
		$previa = array();
		foreach ($this->session->userdata() as $k => $v) if (strpos((string)$k, '__ci') !== 0) $previa[$k] = $v;
		$this->session->set_userdata('garzon_menu_previa', $previa);
		redirect(base_url() . 'index.php/Garzon');
	}

	/** v1.79.0: devuelve la sesión guardada al abrir Garzones desde el menú y vuelve al menú. */
	public function volverMenu()
	{
		$previa = $this->previa();
		if (!$previa) {
			redirect(base_url() . 'index.php/' . (garzon_sesion($this) ? 'Garzon/salir' : 'Login'));
			return;
		}
		$this->limpiarSesion($previa);
		$this->session->sess_regenerate(TRUE);
		redirect(base_url() . 'index.php/Dashboard');
	}

	/** v1.79.0: sesión guardada al abrir Garzones desde el menú (o null). */
	private function previa()
	{
		$p = $this->session->userdata('garzon_menu_previa');
		return is_array($p) && !empty($p['nombre_usuario']) && !empty($p['nombre_conexion']) ? $p : null;
	}

	/** v1.79.0: deja en la sesión solo $datos (sin tocar las marcas internas de CodeIgniter). */
	private function limpiarSesion($datos)
	{
		$quitar = array();
		foreach (array_keys($this->session->userdata()) as $k) if (strpos((string)$k, '__ci') !== 0 && !array_key_exists($k, $datos)) $quitar[] = $k;
		if ($quitar) $this->session->unset_userdata($quitar);
		$this->session->set_userdata($datos);
	}

	/** v1.79.0: lo mismo que equipoActual, para el PIN abierto desde el menú: la empresa y sucursal de la sesión guardada. */
	private function desdeMenu($previa)
	{
		$this->load->library('ConexionesTenant');
		$db = $this->conexionestenant->conectar((string)$previa['db_server'], (string)$previa['bd_name'], array('db_debug' => FALSE));
		if (!$db || !$db->conn_id) return array('ok' => false, 'motivo' => 'sin_base');
		if (!garzon_columnas($db)) return array('ok' => false, 'motivo' => 'sin_modulo');
		if (!garzon_config($db)['activo']) return array('ok' => false, 'motivo' => 'apagado');
		$idSuc = (int)(isset($previa['id_sucursal_trabajo']) ? $previa['id_sucursal_trabajo'] : 0);
		$this->load->helper('sucursal_empresa');
		$nombres = sucursales_base($db);
		return array('ok' => true, 'db' => $db, 'con' => (string)$previa['nombre_conexion'],
			'par' => array('srv' => (string)$previa['db_server'], 'bd' => (string)$previa['bd_name']),
			'equipo' => (object)array('id_equipo_garzon' => 0, 'nombre' => '', 'id_sucursal' => $idSuc),
			'sucursal' => isset($nombres[$idSuc]) && count($nombres) > 1 ? $nombres[$idSuc] : '', 'llave' => '');
	}

	/**
	 * Desde la pantalla del PIN, con la clave de administrador (la de Configuraciones o la de un usuario administrador):
	 * el equipo deja de ser de garzones y vuelve al ingreso normal. También se puede hacer en Configuraciones > Garzones.
	 */
	public function desvincular()
	{
		$this->responder(function () {
			if ($this->input->method() !== 'post') throw new Exception('Método no permitido', 405);
			$e = $this->equipoActual(true);
			if (!$e['ok']) {
				garzon_cookie_borrar();
				return array('ok' => true, 'ir' => base_url() . 'index.php/Login?normal=1');
			}
			$this->exigirToken();
			$db = $e['db'];
			$this->load->library('Limite_intentos');
			$conteo = 'garzon_desvincular|' . $e['con'] . '|' . (int)$e['equipo']->id_equipo_garzon;
			$this->limite_intentos->revisar($conteo);
			$clave = (string)$this->input->post('clave');
			$admin = $clave !== '' ? $this->adminConClave($db, $clave) : null;
			if ($admin === null) {
				$quedan = $this->limite_intentos->fallo($conteo);
				if ($quedan <= 0) $this->limite_intentos->revisar($conteo);
				throw new Exception('Clave de administrador incorrecta' . ($quedan <= 2 ? ' (quedan ' . $quedan . ' intento' . ($quedan === 1 ? '' : 's') . ')' : ''), 403);
			}
			$this->limite_intentos->exito($conteo);
			garzon_equipo_desactivar($db, (int)$e['equipo']->id_equipo_garzon, $admin);
			garzon_cookie_borrar();
			$this->session->sess_destroy();
			log_message('info', 'Garzón: el equipo ' . (int)$e['equipo']->id_equipo_garzon . ' se desvinculó desde la pantalla del PIN (usuario ' . (int)$admin . ')');
			return array('ok' => true, 'ir' => base_url() . 'index.php/Login?normal=1');
		});
	}

	/**
	 * El equipo de este navegador: array(ok, motivo, db, equipo, con, par, llave). Motivos: sin_equipo (no tiene cookie),
	 * sin_base (la empresa no está en el diccionario de conexiones), desactivado, sin_modulo (migración pendiente),
	 * apagado (Configuraciones > Módulo de garzones). $aunApagado: sirve aunque el módulo esté apagado (para desvincular).
	 */
	private function equipoActual($aunApagado = false)
	{
		$c = garzon_cookie_leer();
		if (!$c) return array('ok' => false, 'motivo' => 'sin_equipo');
		$this->load->library('ConexionesTenant');
		$par = $this->conexionestenant->buscar($c['con']);
		$db = $par ? $this->conexionestenant->conectar($par['srv'], $par['bd'], array('db_debug' => FALSE)) : null;
		if (!$db || !$db->conn_id) return array('ok' => false, 'motivo' => 'sin_base');
		if (!garzon_columnas($db)) return array('ok' => false, 'motivo' => 'sin_modulo');
		$equipo = garzon_equipo($db, $c['id'], $c['llave']);
		if (!$equipo) {
			garzon_cookie_borrar();
			return array('ok' => false, 'motivo' => 'desactivado');
		}
		if (!$aunApagado && !garzon_config($db)['activo']) return array('ok' => false, 'motivo' => 'apagado');
		return array('ok' => true, 'db' => $db, 'equipo' => $equipo, 'con' => $c['con'], 'par' => $par, 'llave' => $c['llave']);
	}

	private function textoMotivo($motivo)
	{
		$t = array(
			'sin_equipo' => 'Este equipo no está vinculado como equipo de garzones.',
			'sin_base' => 'No se encontró la base de la empresa de este equipo. Un administrador debe entrar una vez con su correo y clave.',
			'sin_modulo' => 'La base de la empresa aún no tiene el módulo de garzones. Un administrador debe entrar una vez con su correo y clave.',
			'desactivado' => 'Este equipo ya no está activo para garzones (se desactivó en Configuraciones > Garzones).',
			'apagado' => 'El módulo de garzones está apagado. Un administrador puede encenderlo en Configuraciones > Garzones.',
		);
		return isset($t[$motivo]) ? $t[$motivo] : 'No se puede entrar como garzón en este equipo.';
	}

	/** Página simple con el motivo y el botón para el ingreso normal (correo y clave). */
	private function aviso($motivo)
	{
		if ($motivo === 'sin_equipo') {
			redirect(base_url() . 'index.php/Login?normal=1');
			return;
		}
		$this->load->view('login/garzon_pin.php', array('aviso' => $this->textoMotivo($motivo)));
	}

	/** Usuario administrador (o 0 si es la clave de Configuraciones) que tiene esa clave; null si no corresponde a nadie. */
	private function adminConClave($db, $clave)
	{
		$c = $db->query("SELECT COALESCE(pass_admin, '') AS clave FROM configuracion LIMIT 1");
		$f = $c ? $c->row() : null;
		if ($f && trim((string)$f->clave) !== '' && hash_equals(trim((string)$f->clave), $clave)) return 0;
		$r = $db->query("SELECT u.id_usuario, COALESCE(u.clave, '') AS clave FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
			WHERE u.vigente IS NOT FALSE AND (u.id_rol = 1 OR u.esadmin IS TRUE OR r.nombre_rol ILIKE '%ADMIN%' OR r.nombre_rol ILIKE '%GERENCIA%')");
		foreach ($r ? $r->result() : array() as $u) {
			if ((string)$u->clave !== '' && hash_equals((string)$u->clave, $clave)) return (int)$u->id_usuario;
		}
		return null;
	}

	/** Nombre del local para la pantalla del PIN (nombre de fantasía o razón social); '' si no se sabe. */
	private function nombreEmpresa($db)
	{
		$r = $db->query("SELECT to_regclass('public.empresa') IS NOT NULL AS hay")->row();
		if (!$r || ($r->hay !== 't' && $r->hay !== true)) return '';
		$cols = array();
		foreach ($db->query("SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'empresa'")->result() as $c) $cols[$c->column_name] = true;
		$partes = array();
		foreach (array('nombre_fantasia', 'razon_social') as $k) if (isset($cols[$k])) $partes[] = "NULLIF(trim($k), '')";
		if (!$partes) return '';
		$f = $db->query('SELECT COALESCE(' . implode(', ', $partes) . ") AS n FROM empresa LIMIT 1")->row();
		return $f && $f->n !== null ? (string)$f->n : '';
	}

	private function exigirToken()
	{
		$esperado = (string)$this->session->userdata('garzon_pin_token');
		if ($esperado === '' || !hash_equals($esperado, (string)$this->input->post('token'))) {
			throw new Exception('La pantalla quedó desactualizada. Se recargará sola.', 409);
		}
	}

	private function responder($accion)
	{
		$this->output->set_content_type('application/json', 'utf-8');
		try {
			$this->output->set_output(json_encode($accion(), JSON_UNESCAPED_UNICODE));
		} catch (Throwable $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? (int)$e->getCode() : 500;
			if ($code === 500) log_message('error', 'Garzon: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header($code)->set_output(json_encode(array('ok' => false,
				'mensaje' => $code === 500 ? 'No se pudo completar. Intenta de nuevo.' : $e->getMessage()), JSON_UNESCAPED_UNICODE));
		}
	}
}
