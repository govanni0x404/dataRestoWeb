<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * API para la app móvil de caja (React Native).
 *
 * No usa la sesión de CodeIgniter: el login entrega un token firmado (HMAC)
 * que contiene la conexión del cliente, y la app lo manda en cada request
 * con el header "X-Api-Token" (o "Authorization: Bearer <token>").
 *
 * Endpoints (todos responden JSON):
 *   POST index.php/ApiMovil/login      {correo, clave}
 *   GET  index.php/ApiMovil/yo
 *   GET  index.php/ApiMovil/catalogo   ?version=<hash>&solo_moviles=1
 *   POST index.php/ApiMovil/subir      {caja, movimientos, ventas, cierre?}
 *   GET  index.php/ApiMovil/ping
 *
 * Pedidos a mesas (14-11-2026). Usan las mismas funciones de la Caja web (Mcaja), así que un pedido de la app queda
 * igual que uno hecho en la caja: la mesa se ocupa, aparece en la pestaña Mesas con su total y la comanda sale en
 * cocina/barra según el destino de impresión de cada producto. Necesitan conexión (no son offline).
 *   GET  index.php/ApiMovil/mesas                      mesas con estado libre / ocupada / bloqueada
 *   GET  index.php/ApiMovil/mesa?id_mesa=N             pedido abierto de la mesa (líneas y total)
 *   POST index.php/ApiMovil/pedidoMesa                 {uuid, id_mesa, id_garzon?, clave?, id_lprecio?,
 *                                                       detalle: [{id_producto, cantidad, agregados?: [id], nota?}]}
 *        uuid: lo genera la app por pedido y lo repite si reintenta (no se duplica).
 *        id_garzon + clave: quién atiende (se valida la clave del usuario); sin ellos, el usuario del login.
 *
 * App DataResto en React Native (10-12-2026, reemplaza a DataRestoApp + DataRestoAPI):
 *   POST index.php/ApiMovil/sesion     (X-Api-Token) abre en el teléfono una sesión web igual a la del ingreso por la
 *        página. Con ella la app usa los mismos endpoints de la Caja (index.php/Caja/...), con los mismos permisos
 *        (hooks/Permisos.php) y la misma lógica (Mcaja): no hay una segunda forma de vender. Devuelve la clave anti-CSRF
 *        (cabecera X-CSRF-Token en cada POST). Vencida la sesión (401), la app la vuelve a pedir con su token.
 *   login en modo local (RESTO_CONEXION=2, sin intranet): usuario y clave de la base local (RESTO_DEV_BASE).
 */
class ApiMovil extends CI_Controller
{
	// Mismo id_software que usa el login web (Login::new_user), ver config/constants.php
	const ID_SOFTWARE = RESTO_ID_SOFTWARE;
	const DURACION_TOKEN = 2592000; // 30 días: la caja trabaja offline

	function __construct()
	{
		parent::__construct();
		$this->config->load('api_movil', TRUE, TRUE);
		$this->load->model('MapiMovil');
	}

	public function ping()
	{
		$this->responder(array('ok' => true, 'servidor' => 'reportesResto', 'hora' => date('c')));
	}

	public function login()
	{
		if ($this->input->method() !== 'post') {
			return $this->error(405, 'Método no permitido');
		}
		$body = $this->leerBody();
		// Solo texto: un arreglo en correo/clave provocaba TypeError en trim() o "Array to string conversion"
		$correo = isset($body['correo']) && is_scalar($body['correo']) ? trim((string)$body['correo']) : '';
		$clave = isset($body['clave']) && is_scalar($body['clave']) ? (string)$body['clave'] : '';
		if ($correo === '' || $clave === '') {
			return $this->error(400, 'Correo y clave son obligatorios');
		}

		// 10-12-2026: en modo local (RESTO_CONEXION=2) no hay intranet: usuario y clave de la base local
		$usuario = RESTO_MODO_LOCAL ? $this->usuarioLocal($correo, $clave) : $this->MapiMovil->validarUsuario($correo, $clave, self::ID_SOFTWARE);
		if (!$usuario) {
			return $this->error(401, 'Los datos introducidos son incorrectos');
		}
		if (isset($usuario['error'])) {
			return $this->error(isset($usuario['status']) ? $usuario['status'] : 503, $usuario['error']);
		}

		$payload = array(
			'con' => $usuario['nombre_conexion'],
			// Servidor (clave del diccionario) y base de la empresa, entregados por la intranet
			'srv' => $usuario['db_server'],
			'bd' => $usuario['bd_name'],
			'uid' => $usuario['id_usuario'],
			'cid' => $usuario['id_cliente'],
			// 04-12-2026: sucursal con que entra el garzón (los tokens anteriores no la traen: 0)
			'suc' => isset($usuario['id_sucursal']) ? (int)$usuario['id_sucursal'] : 0,
			// 10-12-2026 (app DataResto): lo que la sesión web necesita y la intranet entregó al ingresar (ApiMovil/sesion)
			'rut' => isset($usuario['rut_cliente']) ? (string)$usuario['rut_cliente'] : '',
			'abr' => isset($usuario['abreviatura']) ? (string)$usuario['abreviatura'] : '',
			'ncl' => isset($usuario['nombre_cliente']) ? mb_substr((string)$usuario['nombre_cliente'], 0, 120) : '',
			'cor' => mb_substr($correo, 0, 120),
			'exp' => time() + self::DURACION_TOKEN,
		);
		$token = $this->firmarToken($payload);
		if ($token === null) {
			return $this->error(500, 'Falta configurar api_movil_secret en application/config/api_movil.php');
		}

		unset($usuario['db_server'], $usuario['bd_name']);   // ya van dentro del token; no se repiten en la respuesta
		$this->responder(array(
			'ok' => true,
			'token' => $token,
			'expira' => date('c', $payload['exp']),
			'usuario' => $usuario,
		));
	}

	public function yo()
	{
		$sesion = $this->requerirToken();
		if (!$sesion) return;
		$this->responder(array('ok' => true, 'sesion' => $sesion));
	}

	/**
	 * 10-12-2026 (app DataResto en React Native): sesión web del teléfono a partir del token. Deja en la sesión lo mismo que
	 * el ingreso por la página (Login::new_user / Login::dev): empresa, base (del token, firmada), usuario y rol leídos de
	 * la base de la empresa, y la clave anti-CSRF. Las cajas de la intranet no se vuelven a pedir: la Caja usa las de
	 * Control de cajas ya sincronizadas (cajas_intranet_sinc = 1, igual que el ingreso local). La cookie de sesión la
	 * guarda el teléfono; la app manda X-CSRF-Token en cada POST y Accept: application/json (un 401 vuelve en JSON).
	 */
	public function sesion()
	{
		if ($this->input->method() !== 'post') {
			return $this->error(405, 'Método no permitido');
		}
		$t = $this->requerirToken();
		if (!$t) return;
		try {
			$this->load->library('ConexionesTenant');
			$par = (!empty($t['srv']) && !empty($t['bd'])) ? array('srv' => $t['srv'], 'bd' => $t['bd']) : $this->conexionestenant->buscar($t['con']);
			if (!$par) return $this->error(503, 'No se encontró la base de la empresa. Vuelve a ingresar.');
			$db = $this->conexionestenant->conectar($par['srv'], $par['bd'], array('db_debug' => FALSE));
			if (!$db || empty($db->conn_id)) {
				// Sin conexión: el motivo en palabras simples (ConexionesTenant::probarBase, como el ingreso por la página)
				$prueba = $this->conexionestenant->probarBase($par['srv'], $par['bd']);
				log_message('error', '[APIMOVIL][SESION] motivo=' . $prueba['motivo'] . ' srv=' . $par['srv'] . ' bd=' . $par['bd']);
				$txt = ConexionesTenant::textoMotivoBase($prueba['motivo']);
				return $this->error(503, is_array($txt) && !empty($txt[0]) ? $txt[0] : 'No se pudo entrar a la base de la empresa');
			}
			$u = $db ? $db->query('SELECT id_usuario, nombre_usuario, COALESCE(id_rol, 0) AS id_rol FROM usuario
				WHERE id_usuario = ? AND vigente IS NOT FALSE', array((int)$t['uid'])) : false;
			$u = $u ? $u->row() : null;
			if (!$u) return $this->error(401, 'Tu usuario ya no está vigente en la empresa. Vuelve a ingresar.');

			$rut = isset($t['rut']) ? (string)$t['rut'] : '';
			if ($rut === '' && preg_match('/^(\d{1,8})-([\dkK])$/', (string)$t['con'], $m)) {
				$rut = ((int)$m[1] < 10000000 ? '0' : '') . number_format((int)$m[1], 0, ',', '.') . '-' . strtoupper($m[2]);
			}
			$nombre = trim((string)$u->nombre_usuario) !== '' ? (string)$u->nombre_usuario : (string)($t['cor'] ?? 'APP');
			// Id de sesión nuevo (como al ingresar por la página): una cookie anterior no se reutiliza
			$this->session->sess_regenerate(TRUE);
			// v1.81.0: la sesión de la app no hereda un ingreso de garzón ni es superusuario (Cambiar empresa, Registros)
			$this->session->unset_userdata(array('modo_garzon', 'id_equipo_garzon', 'garzon_desde_menu', 'garzon_menu_previa'));
			$this->session->set_userdata(array(
				'id_rol_intranet' => 0,
				'nombre_conexion' => (string)$t['con'],
				'rut_cliente' => $rut,
				'rut_cliente_intranet' => $rut,
				'db_server' => $par['srv'],
				'bd_name' => $par['bd'],
				'id_cliente' => (int)($t['cid'] ?? 0),
				'id_sucursal' => (int)($t['suc'] ?? 0),
				'cajas_intranet' => array(),
				'cajas_intranet_sinc' => 1,
				'abreviatura_software' => (string)($t['abr'] ?? '') !== '' ? (string)$t['abr'] : 'RESTO',
				'is_logued_in' => TRUE,
				'id_usuario' => (int)$u->id_usuario,
				'nombre_usuario' => $nombre,
				'nombre_cliente' => (string)($t['ncl'] ?? ''),
				'correo_acceso' => (string)($t['cor'] ?? ''),
				'id_software' => RESTO_ID_SOFTWARE,
				'autoriza_cambio_conexion' => 'f',
				'lista_conexiones' => array('nombre_conexion' => (string)$t['con']),
				'id_rol' => (int)$u->id_rol,
				'origen_sesion' => 'app_movil',
			));
			$this->load->helper(array('permisos_web', 'version'));
			$csrf = csrf_web_token($this);
			try {
				$this->load->model('Mconfiguraciones');
				$this->Mconfiguraciones->aplicar_defectos();
			} catch (Throwable $e) {
				log_message('error', 'ApiMovil/sesion: no se pudieron aplicar los valores por defecto: ' . $e->getMessage());
			}
			// Lo que este rol puede hacer (misma regla del menú y de hooks/Permisos.php)
			$modulos = array();
			foreach (array('Caja', 'Cliente', 'Inventario', 'InsumosPorBodega', 'DocumentosTributarios', 'CierresDeCaja') as $mod) {
				$modulos[$mod] = (int)$u->id_rol === 1 || permiso_web($this, $mod, (int)$u->id_rol);
			}
			$this->responder(array(
				'ok' => true,
				'csrf' => $csrf,
				'usuario' => array('id_usuario' => (int)$u->id_usuario, 'nombre_usuario' => $nombre, 'id_rol' => (int)$u->id_rol),
				'empresa' => (string)($t['ncl'] ?? ''),
				'conexion' => (string)$t['con'],
				'base' => $par['bd'],
				'id_sucursal' => (int)($t['suc'] ?? 0),
				'modulos' => $modulos,
				'version_web' => function_exists('app_version') ? app_version() : '',
				'expira_token' => date('c', (int)$t['exp']),
			));
		} catch (Throwable $e) {
			log_message('error', 'ApiMovil/sesion: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->error(500, 'Error interno del servidor');
		}
	}

	/**
	 * 10-12-2026: ingreso en modo local (RESTO_CONEXION=2, sin intranet): nombre de usuario (o correo) y clave de la tabla
	 * usuario de la base local (RESTO_DEV_SERVIDOR / RESTO_DEV_BASE, las mismas del ingreso local de la web). Con límite de
	 * intentos por IP. Mismo formato que MapiMovil::validarUsuario.
	 */
	private function usuarioLocal($correo, $clave)
	{
		$this->load->library('Limite_intentos');
		$conteo = 'movil_local|' . $this->input->ip_address();
		try {
			$this->limite_intentos->revisar($conteo);
		} catch (Exception $e) {
			return array('error' => $e->getMessage(), 'status' => 429);
		}
		$srv = getenv('RESTO_DEV_SERVIDOR') ?: 'localhost';
		$bd = getenv('RESTO_DEV_BASE') ?: 'dataRestoWeb';
		$con = getenv('RESTO_DEV_CONEXION') ?: '12963592-4';
		$this->load->library('ConexionesTenant');
		$db = $this->conexionestenant->conectar($srv, $bd, array('db_debug' => FALSE));
		if (!$db || !$db->conn_id) return array('error' => 'No se pudo conectar a la base local', 'status' => 503);
		$q = $db->query('SELECT id_usuario, nombre_usuario, clave FROM usuario WHERE vigente IS NOT FALSE
			AND upper(trim(nombre_usuario)) = upper(?) ORDER BY id_usuario LIMIT 1', array($correo));
		$u = $q ? $q->row() : null;
		if (!$u || (string)$u->clave === '' || !hash_equals((string)$u->clave, $clave)) {
			$this->limite_intentos->fallo($conteo);
			return null;
		}
		$this->limite_intentos->exito($conteo);
		$this->conexionestenant->recordar($con, $srv, $bd);
		$partes = explode('-', $con);
		$rut = ((int)$partes[0] < 10000000 ? '0' : '') . number_format((int)$partes[0], 0, ',', '.') . '-' . ($partes[1] ?? '');
		return array(
			'id_usuario' => (int)$u->id_usuario, 'id_cliente' => 0, 'nombre_usuario' => (string)$u->nombre_usuario,
			'nombre_cliente' => $bd . ' (local)', 'nombre_fantasia' => '', 'nombre_conexion' => $con,
			'db_server' => $srv, 'bd_name' => $bd, 'id_sucursal' => 0, 'rut_cliente' => $rut, 'abreviatura' => 'RESTO',
		);
	}

	public function catalogo()
	{
		$sesion = $this->requerirToken();
		if (!$sesion) return;

		$soloMoviles = $this->input->get('solo_moviles') === '1';
		$datos = $this->MapiMovil->catalogo($sesion['con'], $soloMoviles);
		if (isset($datos['error'])) {
			return $this->error(500, $datos['error']);
		}

		// La app manda la versión que ya tiene; si no cambió nada evitamos reenviar todo
		$version = md5(json_encode($datos));
		if ($this->input->get('version') === $version) {
			return $this->responder(array('ok' => true, 'sin_cambios' => true, 'version' => $version));
		}

		$this->responder(array(
			'ok' => true,
			'sin_cambios' => false,
			'version' => $version,
			'generado' => date('c'),
			'datos' => $datos,
		));
	}

	/**
	 * Recibe una caja del teléfono con sus movimientos, un lote de ventas y,
	 * si la caja ya se cerró, el cierre. Es idempotente: reenviar lo mismo no duplica.
	 */
	public function subir()
	{
		if ($this->input->method() !== 'post') {
			return $this->error(405, 'Método no permitido');
		}
		$sesion = $this->requerirToken();
		if (!$sesion) return;

		$body = $this->leerBody();
		if (!isset($body['caja']['uuid']) || !is_string($body['caja']['uuid'])) {
			return $this->error(400, 'Falta la caja');
		}
		$ventas = isset($body['ventas']) && is_array($body['ventas']) ? $body['ventas'] : array();
		if (count($ventas) > 100) {
			return $this->error(400, 'Máximo 100 ventas por envío');
		}

		$r = $this->MapiMovil->subir($sesion['con'], $body, array(
			'zona' => $this->config->item('api_movil_zona', 'api_movil'),
			'id_tdocumento' => $this->config->item('api_movil_id_tdocumento', 'api_movil'),
		));
		if (isset($r['error'])) {
			return $this->error(isset($r['status']) ? $r['status'] : 500, $r['error']);
		}
		$r['ok'] = true;
		$this->responder($r);
	}

	// ---------------------------------------------------------------------
	// Pedidos a mesas (14-11-2026)

	public function mesas()
	{
		$sesion = $this->requerirToken();
		if (!$sesion) return;
		$this->conMesas($sesion, function () {
			$r = $this->Mcaja->mesas();
			if (empty($r['habilitado'])) throw new Exception('Este local no usa mesas (Configuraciones > modo de la caja)', 409);
			return array('mesas' => $r['mesas'], 'sectores' => $r['sectores']);
		});
	}

	public function mesa()
	{
		$sesion = $this->requerirToken();
		if (!$sesion) return;
		$this->conMesas($sesion, function () {
			$id = (int)$this->input->get('id_mesa');
			if ($id <= 0) throw new Exception('Falta id_mesa', 400);
			return array('mesa' => $this->Mcaja->detalleMesa($id), 'nombre' => $this->Mcaja->etiquetaMesa($id));
		});
	}

	public function pedidoMesa()
	{
		if ($this->input->method() !== 'post') {
			return $this->error(405, 'Método no permitido');
		}
		$sesion = $this->requerirToken();
		if (!$sesion) return;
		$body = $this->leerBody();
		$this->conMesas($sesion, function ($db) use ($sesion, $body) {
			$uuid = isset($body['uuid']) && is_scalar($body['uuid']) ? trim((string)$body['uuid']) : '';
			if (strlen($uuid) < 8 || strlen($uuid) > 80) throw new Exception('Falta el uuid del pedido (lo genera la app y lo repite si reintenta)', 400);
			$idMesa = (int)(isset($body['id_mesa']) ? $body['id_mesa'] : 0);
			if ($idMesa <= 0) throw new Exception('Falta id_mesa', 400);
			if (empty($body['detalle']) || !is_array($body['detalle']) || count($body['detalle']) > 200) {
				throw new Exception('El pedido no tiene productos (o tiene más de 200 líneas)', 400);
			}

			// Quién atiende: el garzón elegido en la app (con su clave) o el usuario del login
			$idGarzon = (int)$sesion['uid'];
			if (!empty($body['id_garzon'])) {
				$idGarzon = (int)$body['id_garzon'];
				$claveGarzon = isset($body['clave']) && is_scalar($body['clave']) ? (string)$body['clave'] : '';
				// 18-11-2026: límite de intentos (5 incorrectas en 10 min → 5 min de bloqueo), por garzón y empresa
				$this->load->library('Limite_intentos');
				$conteo = 'movil_garzon|' . (isset($sesion['srv']) ? $sesion['srv'] : '') . '|' . (isset($sesion['bd']) ? $sesion['bd'] : '') . '|' . $idGarzon;
				$this->limite_intentos->revisar($conteo);
				$g = $db->query('SELECT clave FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array($idGarzon))->row();
				if (!$g || $claveGarzon === '' || !hash_equals((string)$g->clave, $claveGarzon)) {
					$this->limite_intentos->fallo($conteo);
					throw new Exception('Garzón o clave incorrectos', 403);
				}
				$this->limite_intentos->exito($conteo);
			}
			$u = $db->query('SELECT id_usuario, COALESCE(id_rol, 0) AS id_rol FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array($idGarzon))->row();
			if (!$u) throw new Exception('El usuario no existe o no está vigente en la empresa', 403);

			$clave = 'pedido:' . $uuid;
			// Dos envíos del mismo pedido a la vez: el segundo espera al primero y luego lo ve registrado
			$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
			try {
				$hecho = $db->query('SELECT id_web FROM movil_sync WHERE clave = ?', array($clave))->row();
				if ($hecho) {
					return array('id_cotizacion' => (int)$hecho->id_web, 'duplicado' => true, 'comandas' => array(),
						'mesa' => $this->Mcaja->detalleMesa($idMesa, false));
				}
				$p = array(
					'id_mesa' => $idMesa,
					'id_lprecio' => isset($body['id_lprecio']) ? (int)$body['id_lprecio'] : 0,
					'detalle' => $body['detalle'],
					'desde_app' => true,
				);
				$r = $this->Mcaja->enviarMesa(null, $idGarzon, $p, (int)$u->id_rol);
				$db->query("INSERT INTO movil_sync (clave, tipo, id_web) VALUES (?, 'pedido', ?)", array($clave, (int)$r['id_cotizacion']));
			} finally {
				$db->query('SELECT pg_advisory_unlock(hashtext(?))', array($clave));
			}
			$this->kdsAhora($db);   // 04-12-2026: monitor de cocina (si está activo); si falla, lo envía KdsCli
			return array('id_cotizacion' => (int)$r['id_cotizacion'], 'duplicado' => false,
				'comandas' => $this->imprimirComandaMesa($r['comanda'], $idMesa), 'mesa' => $r['detalle']);
		});
	}

	/**
	 * 04-12-2026: manda al monitor de cocina (KDS) lo recién pedido, sin esperar al proceso de cada minuto (KdsCli).
	 * Nunca falla el pedido: si el monitor no responde, la comanda queda en la cola y la reintenta KdsCli.
	 */
	private function kdsAhora($db)
	{
		try {
			$this->load->library('Kds_resto');
			if ($this->kds_resto->disponible($db)) $this->kds_resto->trabajar($db, true);
		} catch (Throwable $e) {
			log_message('error', 'ApiMovil: monitor de cocina (envío inmediato): ' . $e->getMessage());
		}
	}

	/**
	 * Prepara la "sesión" que usan Mcaja y Mcola_impresion (get_tenant_db lee la base de la sesión), ejecuta y
	 * responde JSON. La sesión se destruye al final: la API no guarda estado.
	 */
	private function conMesas($sesion, $accion)
	{
		// 10-12-2026: la app DataResto tiene además su sesión web (ApiMovil/sesion) y el teléfono puede mandar esa cookie
		// también aquí. Si es de la misma base y del mismo usuario del token, se usa tal cual y no se borra; si no, se arma
		// la sesión temporal de siempre (y se destruye al terminar).
		$destruir = true;
		try {
			$this->load->library('ConexionesTenant');
			$par = (!empty($sesion['srv']) && !empty($sesion['bd'])) ? array('srv' => $sesion['srv'], 'bd' => $sesion['bd'])
				: $this->conexionestenant->buscar($sesion['con']);
			if (!$par) throw new Exception('No se encontró la base de la empresa', 503);
			$previa = (string)$this->session->userdata('nombre_usuario') !== '' && (string)$this->session->userdata('origen_sesion') !== 'api_temporal';
			if ($previa && (string)$this->session->userdata('db_server') === (string)$par['srv'] && (string)$this->session->userdata('bd_name') === (string)$par['bd']
				&& (int)$this->session->userdata('id_usuario') === (int)$sesion['uid']) {
				$destruir = false;
			} elseif ($previa) {
				throw new Exception('La sesión de este equipo es de otra empresa o usuario: vuelve a ingresar', 409);
			} else $this->session->set_userdata(array(
				'nombre_conexion' => $sesion['con'], 'db_server' => $par['srv'], 'bd_name' => $par['bd'],
				'id_usuario' => (int)$sesion['uid'], 'nombre_usuario' => 'APP MOVIL',
				'id_sucursal' => isset($sesion['suc']) ? (int)$sesion['suc'] : 0,   // 04-12-2026: Mcaja::sucursalPedido
				'origen_sesion' => 'api_temporal',
			));
			$this->load->helper('tenant');
			$db = get_tenant_db($this);
			$db->db_debug = FALSE;
			$this->load->model('Mcaja');
			$movil = $db->query("SELECT to_regclass('public.movil_sync') IS NOT NULL AS hay")->row();
			if (!$movil || ($movil->hay !== 't' && $movil->hay !== true)) {
				throw new Exception('Falta la tabla movil_sync: corre las migraciones (php index.php despliegue esquema)', 409);
			}
			$res = $accion($db);
			if ($destruir) $this->session->sess_destroy();
			$this->responder(array('ok' => true) + $res);
		} catch (AutorizacionRequerida $e) {
			if ($destruir) $this->session->sess_destroy();
			$this->error(403, $e->getMessage() . ' (se necesita autorización de un administrador: hazlo desde la caja)');
		} catch (Exception $e) {
			if ($destruir) $this->session->sess_destroy();
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->error($code, $e->getMessage());
		} catch (Throwable $e) {
			if ($destruir) $this->session->sess_destroy();
			log_message('error', 'ApiMovil mesas: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->error(500, 'Error interno del servidor');
		}
	}

	/**
	 * Comanda del pedido a cocina/barra: lo mismo que Caja::imprimirComanda (agrupa por destino de impresión;
	 * con un agente de Windows activo va a la cola, si no el servidor la manda directo a la IP o ruta).
	 */
	private function imprimirComandaMesa($lineas, $idMesa)
	{
		if (!is_array($lineas) || !$lineas) return array();
		$texto = function ($v, $max) { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max); };
		$limpias = array();
		foreach ($lineas as $l) {
			if (empty($l['id_producto'])) continue;
			$ag = array();
			foreach ((isset($l['agregados']) && is_array($l['agregados'])) ? $l['agregados'] : array() as $a) {
				$a = $texto($a, 80);
				if ($a !== '') $ag[] = $a;
			}
			$limpias[] = array('id_producto' => (int)$l['id_producto'], 'nombre' => $texto(isset($l['nombre']) ? $l['nombre'] : '', 120),
				'cantidad' => max(0, (float)(isset($l['cantidad']) ? $l['cantidad'] : 0)), 'agregados' => $ag,
				'nota' => $texto(isset($l['nota']) ? $l['nota'] : '', 200));
		}
		$destinos = $this->Mcaja->destinosComanda(array_column($limpias, 'id_producto'));
		$grupos = array();
		foreach ($limpias as $l) {
			if (!isset($destinos[$l['id_producto']])) continue;
			$d = $destinos[$l['id_producto']];
			if (!isset($grupos[$d['id']])) $grupos[$d['id']] = array('nombre' => $d['nombre'], 'destino' => $d, 'lineas' => array());
			$grupos[$d['id']]['lineas'][] = $l;
		}
		if (!$grupos) return array();
		$this->load->library('Comanda_impresion');
		$this->load->model('Mcola_impresion');
		$this->Mcola_impresion->conectar(null, false);
		$conAgente = $this->Mcola_impresion->hayAgenteActivo();
		$mesa = $this->Mcaja->etiquetaMesa((int)$idMesa);
		$res = array();
		foreach ($grupos as $g) {
			try {
				$bytes = $this->comanda_impresion->armar($g, null, 'Pedido desde la app', $mesa, null);
				if ($conAgente) {
					$d = $g['destino'];
					$ipOk = Comanda_impresion::ipPermitida(trim((string)$d['ip']), $d['puerto']);
					$this->Mcola_impresion->encolar($g['nombre'], Mcola_impresion::nombreImpresora($d['ruta_windows']),
						$ipOk ? trim((string)$d['ip']) : '', $ipOk ? (int)$d['puerto'] : 0, $bytes);
					$ok = true;
					$detalle = 'en cola para el agente';
				} else {
					list($ok, $detalle) = $this->comanda_impresion->enviar($g['destino'], $bytes);
				}
			} catch (Throwable $e) {
				$ok = false;
				$detalle = $e->getMessage();
			}
			if (!$ok) log_message('error', 'ApiMovil comanda mesa ' . (int)$idMesa . ' a ' . $g['nombre'] . ': ' . $detalle);
			$res[] = array('destino' => $g['nombre'], 'ok' => (bool)$ok, 'detalle' => $detalle);
		}
		return $res;
	}

	// ---------------------------------------------------------------------

	private function requerirToken()
	{
		$token = $this->input->get_request_header('X-Api-Token', TRUE);
		if (!$token) {
			$auth = $this->input->get_request_header('Authorization', TRUE);
			if ($auth && stripos($auth, 'Bearer ') === 0) {
				$token = trim(substr($auth, 7));
			}
		}
		$payload = $token ? $this->validarToken($token) : null;
		if (!$payload) {
			$this->error(401, 'Sesión inválida o expirada');
			return null;
		}
		// Tokens nuevos traen servidor y base (firmados); los anteriores se resuelven con el diccionario local
		if (!empty($payload['con']) && !empty($payload['srv']) && !empty($payload['bd'])) {
			$this->load->library('ConexionesTenant');
			$this->conexionestenant->recordar($payload['con'], $payload['srv'], $payload['bd']);
		}
		// v1.64.0: el token dura 30 días; si el usuario se dio de baja (no vigente o borrado) deja de servir altiro.
		// Si la base no responde no se decide aquí: lo que siga fallará con su propio aviso.
		if (!empty($payload['con']) && !empty($payload['uid'])) {
			$this->load->library('ConexionesTenant');
			$db = $this->conexionestenant->conectarPorNombre($payload['con'], array('db_debug' => FALSE));
			if ($db && $db->conn_id) {
				$q = $db->query('SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array((int)$payload['uid']));
				if ($q && !$q->row()) {
					$this->error(401, 'Tu usuario ya no está vigente en la empresa. Vuelve a ingresar.');
					return null;
				}
			}
		}
		return $payload;
	}

	private function secreto()
	{
		// 10-12-2026: RESTO_API_MOVIL_SECRET en el entorno (SetEnv / RESTO_ENV_FILE) manda sobre config/api_movil.php
		$env = function_exists('_resto_env_raw') ? (string)_resto_env_raw('RESTO_API_MOVIL_SECRET', '') : (string)getenv('RESTO_API_MOVIL_SECRET');
		if (strlen($env) >= 32) return $env;
		$secreto = $this->config->item('api_movil_secret', 'api_movil');
		return (is_string($secreto) && strlen($secreto) >= 32) ? $secreto : null;
	}

	private function firmarToken($payload)
	{
		$secreto = $this->secreto();
		if ($secreto === null) return null;
		$cuerpo = $this->b64url(json_encode($payload));
		return $cuerpo . '.' . $this->b64url(hash_hmac('sha256', $cuerpo, $secreto, true));
	}

	private function validarToken($token)
	{
		$secreto = $this->secreto();
		$partes = explode('.', $token);
		if ($secreto === null || count($partes) !== 2) return null;

		$firma = $this->b64url(hash_hmac('sha256', $partes[0], $secreto, true));
		if (!hash_equals($firma, $partes[1])) return null;

		$payload = json_decode(base64_decode(strtr($partes[0], '-_', '+/')), true);
		if (!is_array($payload) || !isset($payload['exp'], $payload['con']) || $payload['exp'] < time()) {
			return null;
		}
		return $payload;
	}

	private function b64url($data)
	{
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	private function leerBody()
	{
		$json = json_decode($this->input->raw_input_stream, true);
		return is_array($json) ? $json : $this->input->post();
	}

	private function responder($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data, JSON_UNESCAPED_UNICODE));
	}

	private function error($status, $mensaje)
	{
		$this->responder(array('ok' => false, 'error' => $mensaje), $status);
	}
}
