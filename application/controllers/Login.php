<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Login extends CI_Controller
{

	function __construct()
	{
		parent::__construct();
		$this->load->library(array('session', 'form_validation', 'parser'));
		$this->load->helper('url_helper');
		$this->load->model('Mlogin');
	}

	public function index()
	{
		$this->load->helper('garzones');
		if ($this->session->userdata('nombre_usuario')) {
			// v1.77.0: el garzón solo usa la Caja (mesas y pedidos)
			redirect(base_url() . 'index.php/' . (garzon_sesion($this) ? 'Caja' : 'Dashboard'));
		} elseif (!$this->input->get('normal') && garzon_cookie_leer()) {
			// v1.77.0: equipo de garzones (Configuraciones > Garzones): la pantalla del PIN. ?normal=1 = correo y clave.
			redirect(base_url() . 'index.php/Garzon');
		} else {
			// v1.20.0: modo local (RESTO_CONEXION=2) = sin intranet: se entra eligiendo un usuario de la base local
			if (RESTO_MODO_LOCAL) {
				redirect(base_url() . 'index.php/login/dev');
				return;
			}
			$this->load->view('login/login.php');
		}
	}

	/**
	 * SOLO DESARROLLO (13-11-2026): entrar sin la intranet, eligiendo un usuario de la base local.
	 *   http://localhost:8001/index.php/login/dev
	 * Solo responde si CI_ENV=development y la petición viene de este mismo computador; si no, 404.
	 * 14-11-2026: RESTO_DEV_IPS (.env.php) agrega otras IP exactas de la red local, separadas por coma
	 * (ej. RESTO_DEV_IPS=192.168.100.143). Solo IP privadas; sin la variable, solo este computador.
	 * Base: RESTO_DEV_SERVIDOR / RESTO_DEV_BASE / RESTO_DEV_CONEXION del .env.php (por defecto localhost / laToscana).
	 * El login normal (new_user) no cambia.
	 */
	public function dev()
	{
		$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
		$permitidas = array('127.0.0.1', '::1');
		foreach (explode(',', (string)getenv('RESTO_DEV_IPS')) as $extra) {
			$extra = trim($extra);
			// Solo IP privadas (192.168.x.x, 10.x.x.x, 172.16-31.x.x): la entrada sin clave nunca se abre a internet
			if ($extra !== '' && filter_var($extra, FILTER_VALIDATE_IP) && !filter_var($extra, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE)) {
				$permitidas[] = $extra;
			}
		}
		// v1.20.0: abre en desarrollo o en modo local (RESTO_CONEXION=2), y siempre solo desde las IP permitidas
		if ((ENVIRONMENT !== 'development' && !RESTO_MODO_LOCAL) || !in_array($ip, $permitidas, true)) {
			show_404();
			return;
		}
		$srv = getenv('RESTO_DEV_SERVIDOR') ?: 'localhost';
		$bd = getenv('RESTO_DEV_BASE') ?: 'dataRestoWeb';
		$conexion = getenv('RESTO_DEV_CONEXION') ?: '12963592-4';

		$this->session->set_userdata(array('db_server' => $srv, 'bd_name' => $bd, 'nombre_conexion' => $conexion));
		$this->load->helper('tenant');
		$db = get_tenant_db($this);
		$usuarios = $db->query('SELECT id_usuario, nombre_usuario, id_rol, vigente FROM usuario ORDER BY id_usuario')->result();

		if ($this->input->method() === 'post') {
			$token = (string)$this->session->userdata('dev_login_token');
			if ($token === '' || !hash_equals($token, (string)$this->input->post('token'))) {
				show_error('Token inválido, vuelve a abrir la página.', 403);
				return;
			}
			$id = (int)$this->input->post('id_usuario');
			$u = null;
			foreach ($usuarios as $fila) {
				if ((int)$fila->id_usuario === $id) $u = $fila;
			}
			if (!$u) {
				show_error('Usuario no encontrado en la base local.', 404);
				return;
			}
			$partes = explode('-', $conexion);
			$this->session->sess_regenerate(TRUE);
			$this->session->unset_userdata(array('modo_garzon', 'id_equipo_garzon'));   // v1.77.0: ingreso normal, no de garzón
			$this->session->set_userdata(array(
				'nombre_conexion' => $conexion,
				'rut_cliente' => $conexion,
				'rut_cliente_intranet' => $this->formatearRut((int)$partes[0], $partes[1] ?? ''),
				'db_server' => $srv,
				'bd_name' => $bd,
				'id_cliente' => 0,
				'id_sucursal' => 0,
				'cajas_intranet' => array(),
				'cajas_intranet_sinc' => 1,
				'abreviatura_software' => 'RESTO',
				'is_logued_in' => TRUE,
				'id_usuario' => (int)$u->id_usuario,
				'nombre_usuario' => trim((string)$u->nombre_usuario) !== '' ? $u->nombre_usuario : 'DEV',
				'nombre_cliente' => $bd . ' (desarrollo)',
				'correo_acceso' => 'dev@localhost',
				'id_software' => RESTO_ID_SOFTWARE,
				'autoriza_cambio_conexion' => 'f',
				'lista_conexiones' => array('nombre_conexion' => $conexion),
				'id_rol' => (int)$u->id_rol,
				// v1.80.0: sin intranet (solo este computador): gerencia hace de superusuario para probar
				'id_rol_intranet' => (int)$u->id_rol === 1 ? 1 : 0,
			));
			$this->session->unset_userdata('dev_login_token');
			$this->aplicarDefectos();
			redirect(base_url() . 'index.php/Dashboard');
			return;
		}

		$token = bin2hex(random_bytes(16));
		$this->session->set_userdata('dev_login_token', $token);
		$h = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Login desarrollo</title>'
			. '<style>body{font-family:sans-serif;max-width:520px;margin:40px auto;padding:0 16px}'
			. 'button{display:block;width:100%;margin:6px 0;padding:10px;text-align:left;cursor:pointer}'
			. '.aviso{background:#fff3cd;padding:10px;border-radius:6px}</style></head><body>'
			. '<h2>Login de desarrollo</h2><p class="aviso">Solo local. Base: <b>' . $h($srv . ' / ' . $bd) . '</b>. Elige un usuario:</p>';
		// v1.84.0: aviso de Configuraciones > Un usuario en un solo equipo (también aquí, para probarlo en local)
		$this->load->helper('sesion_unica');
		$avisoSesion = sesion_unica_aviso_leer();
		if ($avisoSesion !== '') echo '<p class="aviso" id="avisoSesionUnica" style="background:#f8d7da">' . $h($avisoSesion) . '</p>';
		foreach ($usuarios as $u) {
			echo '<form method="post"><input type="hidden" name="token" value="' . $h($token) . '">'
				. '<input type="hidden" name="id_usuario" value="' . (int)$u->id_usuario . '">'
				. '<button>#' . (int)$u->id_usuario . ' · ' . $h($u->nombre_usuario) . ' · rol ' . (int)$u->id_rol
				. ($this->esVerdadero($u->vigente) ? '' : ' · (no vigente)') . '</button></form>';
		}
		echo '</body></html>';
	}



	/**
	 * Login por la API de la intranet (10-11-2026), igual que mipdv_web:
	 *   1) AppWebLogin/index valida usuario y clave para RESTO_ID_SOFTWARE y entrega un Bearer.
	 *   2) validarCliente entrega el servidor y la base de la empresa (con / con_sucursal).
	 *   3) La sesión guarda db_server + bd_name; get_tenant_db() abre la base con DbManager.
	 * Ninguna conexión a la base de la intranet.
	 */
	public function new_user(){
		// v1.20.0: en modo local (RESTO_CONEXION=2) no hay intranet que valide la clave: al login local
		if (RESTO_MODO_LOCAL) {
			redirect(base_url() . 'index.php/login/dev');
			return;
		}

		$username = trim((string)$this->input->post('username'));
		$password = (string)$this->input->post('password');

		$idSoftware = RESTO_ID_SOFTWARE;
		$check_user = $this->Mlogin->login_user($username, $password, $idSoftware);

		if ($check_user == TRUE) {
			$rutCliente = $this->formatearRut($check_user->rut, $check_user->dv);
			// Id de sesión nuevo al entrar: una sesión creada antes del login (ej. un enlace con un id puesto por otro) no sirve
			$this->session->sess_regenerate(TRUE);
			$this->session->unset_userdata(array('modo_garzon', 'id_equipo_garzon'));   // v1.77.0: ingreso normal, no de garzón

			// Sucursal con la que parte: la del usuario en la intranet o, si no tiene, la por defecto del cliente
			$idSucursal = $this->sucursalInicio($check_user);

			// Servidor y base de la empresa, desde la intranet
			$this->load->library('ConexionesTenant');
			$con = $this->conexionestenant->resolverDesdeIntranet($rutCliente, $idSucursal, $idSoftware, $check_user->abreviatura);
			if (!$con['ok']) {
				$this->falloConexion($con['motivo']);
				return;
			}
			// v1.98.1: con varias sucursales, qué base informó la intranet para cada una (Registros: BASE_SUCURSAL ingreso_bases)
			$diag = ConexionesTenant::diagnosticoIngreso($con, $idSucursal);
			if ($diag !== null) {
				$esErrorDiag = $diag['error'];
				unset($diag['error']);
				ConexionesTenant::bitacoraSucursal('ingreso_bases', array('rut' => $rutCliente, 'correo' => $username) + $diag, $esErrorDiag);
			}
			// 04-12-2026: se prueba la base antes de usarla. Si no se puede entrar (no responde, clave de la base
			// rechazada, base inexistente...), se explica en una vista en vez de "No se pudo completar la operación".
			$prueba = $this->conexionestenant->probarBase($con['db_server'], $con['bd_name']);
			if (!$prueba['ok']) {
				if (ConexionesTenant::esClienteVariasBases($con)) {   // v1.96.0
					ConexionesTenant::bitacoraSucursal('ingreso', array('rut' => $rutCliente, 'correo' => $username, 'id_sucursal_usuario' => $idSucursal,
						'motivo' => $prueba['motivo'], 'detalle' => 'No se pudo abrir la base de la sucursal del usuario')
						+ ConexionesTenant::resumenBases($con), true);
				}
				$this->errorIngreso($prueba, $check_user->nombre_conexion, $con['db_server'], $con['bd_name'], (string)$check_user->nombre_cliente);
				return;
			}
			// v1.96.0: una sucursal con base propia se anota como "<nombre>_s<id>" (no pisa a la base principal del mismo RUT)
			$nombreCon = ConexionesTenant::nombreConexion($check_user->nombre_conexion, $con['id_sucursal_base']);
			$this->conexionestenant->guardar($nombreCon, $con['db_server'], $con['bd_name']);
			if (ConexionesTenant::esClienteVariasBases($con)) {
				ConexionesTenant::bitacoraSucursal('ingreso', array('rut' => $rutCliente, 'correo' => $username,
					'id_sucursal_usuario' => $idSucursal, 'nombre_conexion' => $nombreCon) + ConexionesTenant::resumenBases($con));
			}

			$data = array(
				'nombre_conexion' => $nombreCon,
				'rut_cliente' => $rutCliente,
				'db_server' => $con['db_server'],
				'bd_name' => $con['bd_name'],
				'id_cliente' => (int)$check_user->id_cliente,
				'id_sucursal' => $idSucursal,
				// Cajas autorizadas en la intranet: la Caja y Control de cajas las guardan en control_caja (Mcontrolcaja)
				'cajas_intranet' => $con['cajas'],
				'cajas_intranet_sinc' => 0,
				'abreviatura_software' => (string)$check_user->abreviatura,
				'rut_cliente_intranet' => $rutCliente,
				'sucursales_otra_base' => $con['otras_bases'],   // v1.96.0: para la ventana Cambiar empresa
				// v1.98.2: nombre de la sucursal según la intranet (la ventana la muestra aunque la base no la tenga anotada)
				'nombre_sucursal_intranet' => ConexionesTenant::nombreSucursalCliente($con['_resultado'] ?? array(), $idSucursal),
			);
			$this->session->set_userdata($data);

			// Obtener datos del usuario (base de la empresa)
			$datosUsuario = $this->Mlogin->getNombreUsuario($check_user->id_usuario_cliente);

			// Obtener id_rol de forma segura
			$rolUsuario = isset($datosUsuario->id_rol) ? $datosUsuario->id_rol : 0;
			// v1.115.0: con "Permisos según el rol de la intranet" encendida, el rol que manda la intranet (si existe en la tabla rol)
			$this->load->helper(array('tenant', 'permisos_web'));
			$rolUsuario = rol_efectivo_web(get_tenant_db($this), $rolUsuario, (int)$check_user->id_rol);

			$idCliente = $con['id_cliente_intranet'] > 0 ? (int)$con['id_cliente_intranet'] : (int)$check_user->id_cliente;
			if ($this->esVerdadero($check_user->autoriza_cambio_conexion)) {
				$listaConexiones = $this->Mlogin->obtenerListaConexionesUsuario($idCliente);
			} else {
				$listaConexiones = array('nombre_conexion' => $nombreCon);
			}

			// Usar el id_rol obtenido correctamente
			$data = array(
				'is_logued_in' => TRUE,
				'id_usuario' => $check_user->id_usuario_cliente,
				'rut_cliente' => $check_user->rut . "-" . $check_user->dv,
				'nombre_usuario' => $this->nombreUsuario($datosUsuario, $check_user, $username),
				'nombre_conexion' => $nombreCon,
				'nombre_cliente' => $check_user->nombre_cliente,
				'nombre_fantasia_cliente' => trim((string)($check_user->nombre_fantasia ?? '')),   // v1.99.0: para Cambiar empresa
				'correo_acceso' => $username,
				'id_software' => $idSoftware,
				'autoriza_cambio_conexion' => $check_user->autoriza_cambio_conexion,
				'lista_conexiones' => $listaConexiones,
				'id_rol' => $rolUsuario,  // Usar la variable correcta
				// v1.80.0 (pedido del usuario): rol en la intranet (1 = superusuario de DATAMAULE, 2 = usuario de la empresa).
				// id_rol es el de la base de la empresa, donde la gerencia de cada cliente también es 1.
				'id_rol_intranet' => (int)$check_user->id_rol,
			);
			$this->session->set_userdata($data);
			$this->aplicarDefectos();
			$this->index();

		} else {
			$this->session->set_flashdata('usuario_incorrecto', $this->Mlogin->mensajeUltimoFallo());
			redirect(base_url());
		}
	}

		public function relogin(){
			// Cambio de empresa desde el menú: solo con sesión iniciada y hacia una empresa del mismo correo
			// (antes bastaba un POST con cualquier correo, sin clave, y se podía elegir cualquier conexión)
			if (!$this->session->userdata('is_logued_in')) {
				redirect(base_url());
			}
			$username = (string)$this->session->userdata('correo_acceso');
			if ((string)$this->input->post('username') !== $username) {
				redirect(base_url());
			}
			// v1.70.0 (pedido del usuario): solo el superusuario (rol 1, el acceso de datamaule) cambia de empresa
			if (!$this->puedeCambiarEmpresa()) {
				$this->errorCambioEmpresa('Solo el superusuario puede cambiar de empresa.');
				return;
			}
			$idEmpresa = (int)$this->input->post('empresa');
			$nombreConexion = trim((string)$this->input->post('nConexion'));
			$idSoftware = RESTO_ID_SOFTWARE;

			// Si algo falla se deja la sesión como estaba (incluido el Bearer de la empresa actual)
			$bearerAntes = array(
				'awl_bearer_access_token' => $this->session->userdata('awl_bearer_access_token'),
				'awl_bearer_issued_at' => $this->session->userdata('awl_bearer_issued_at'),
				'awl_bearer_expires_at' => $this->session->userdata('awl_bearer_expires_at'),
			);

			$check_user = $this->Mlogin->relogin_user($idEmpresa,$username,$idSoftware);

			if ($check_user == TRUE) {
				$rutCliente = $this->formatearRut($check_user->rut, $check_user->dv);
				$idSucursal = $this->sucursalInicio($check_user);

				$this->load->library('ConexionesTenant');
				$con = $this->conexionestenant->resolverDesdeIntranet($rutCliente, $idSucursal, $idSoftware, $check_user->abreviatura);
				if (!$con['ok']) {
					if (!empty($bearerAntes['awl_bearer_access_token'])) {
						$this->session->set_userdata($bearerAntes);
					}
					log_message('error', 'Login::relogin sin conexión para la empresa ' . $idEmpresa . ': ' . $con['motivo']);
					if ((int)$this->input->post('sucursal') > 0) {   // v1.96.0
						ConexionesTenant::bitacoraSucursal('cambio_empresa', array('rut' => $rutCliente, 'id_empresa' => $idEmpresa,
							'id_sucursal_elegida' => (int)$this->input->post('sucursal'), 'motivo' => $con['motivo'],
							'detalle' => 'La intranet no dio la base de la empresa elegida'), true);
					}
					$this->errorCambioEmpresa('No se pudo obtener la base de datos de la empresa elegida. Intenta nuevamente.');
					return;
				}
				// v1.96.0: la sucursal elegida en la ventana tiene su propia base (mismo RUT, otra base): se entra a esa base
				$idElegida = (int)$this->input->post('sucursal');
				$baseAntes = ConexionesTenant::textoBase(array('srv' => $this->session->userdata('db_server'), 'bd' => $this->session->userdata('bd_name')));
				$con = $this->conexionestenant->aSucursal($con, $idElegida);
				if (!empty($con['id_sucursal_elegida'])) $idSucursal = (int)$con['id_sucursal_elegida'];
				$nombreCon = ConexionesTenant::nombreConexion($check_user->nombre_conexion, $con['id_sucursal_base']);
				// v1.96.0: se registra el cambio si el cliente tiene varias bases (o si se eligió una sucursal que pedía otra base)
				$registrarCambio = ConexionesTenant::esClienteVariasBases($con) || ($con['decision_sucursal'] ?? '') === 'cambia_a_su_base';
				if ($registrarCambio) {
					ConexionesTenant::bitacoraSucursal('cambio_empresa', array('rut' => $rutCliente, 'correo' => $username, 'id_empresa' => $idEmpresa,
						'id_sucursal_elegida' => $idElegida, 'decision' => (string)($con['decision_sucursal'] ?? ''), 'base_antes' => $baseAntes,
						'nombre_conexion' => $nombreCon) + ConexionesTenant::resumenBases($con));
				}

				$idCliente = $con['id_cliente_intranet'] > 0 ? (int)$con['id_cliente_intranet'] : (int)$check_user->id_cliente;
				if ($this->esVerdadero($check_user->autoriza_cambio_conexion)) {
					$listaConexiones =$this->Mlogin->obtenerListaConexionesUsuario($idCliente);
				}else {
					$listaConexiones = array('nombre_conexion' => $nombreCon);
				}

				// Conexión elegida en el menú (si es una de las del usuario y el diccionario la conoce); si no, la de la intranet
				$nombreFinal = $nombreCon;
				$dbServer = $con['db_server'];
				$bdName = $con['bd_name'];
				if ($nombreConexion !== '' && $nombreConexion !== $nombreCon && $this->conexionPermitida($nombreConexion, $listaConexiones)) {
					$par = $this->conexionestenant->buscar($nombreConexion);
					if ($par !== null) {
						$nombreFinal = $nombreConexion;
						$dbServer = $par['srv'];
						$bdName = $par['bd'];
					}
				}

				// 04-12-2026: igual que new_user, se prueba la base antes de cambiar la sesión (sigue en la empresa anterior)
				$prueba = $this->conexionestenant->probarBase($dbServer, $bdName);
				if (!$prueba['ok']) {
					if ($registrarCambio) {
						ConexionesTenant::bitacoraSucursal('cambio_empresa', array('rut' => $rutCliente, 'correo' => $username, 'id_sucursal_elegida' => $idElegida,
							'motivo' => $prueba['motivo'], 'base' => ConexionesTenant::textoBase(array('srv' => $dbServer, 'bd' => $bdName)),
							'detalle' => 'No se pudo abrir la base elegida: se sigue en la anterior (' . $baseAntes . ')'), true);
					}
					if (!empty($bearerAntes['awl_bearer_access_token'])) {
						$this->session->set_userdata($bearerAntes);
					}
					$this->errorIngreso($prueba, $nombreFinal, $dbServer, $bdName, (string)$check_user->nombre_cliente, true);
					return;
				}

				// v1.96.1: solo publicar la conexión comprobada. Un destino caído no debe cambiar la base que usan
				// el agente de impresión y la app mientras la sesión sigue trabajando en la empresa anterior.
				$this->conexionestenant->guardar($nombreFinal, $dbServer, $bdName);

				$data = array(
					'nombre_conexion'   =>    $nombreFinal,
					'rut_cliente'   =>    $rutCliente,
					'db_server' => $dbServer,
					'bd_name' => $bdName,
					'id_cliente' => (int)$check_user->id_cliente,
					'id_sucursal' => $idSucursal,
					// Cajas autorizadas en la intranet de la empresa elegida (ver new_user)
					'cajas_intranet' => $con['cajas'],
					'cajas_intranet_sinc' => 0,
					'abreviatura_software' => (string)$check_user->abreviatura,
					'rut_cliente_intranet' => $rutCliente,
					'sucursales_otra_base' => $nombreFinal === $nombreCon ? $con['otras_bases'] : array(),   // v1.96.0
					'nombre_sucursal_intranet' => ConexionesTenant::nombreSucursalCliente($con['_resultado'] ?? array(), $idSucursal),   // v1.98.2
				);
				$this->session->set_userdata($data);

				$datosUsuario=$this->Mlogin->getNombreUsuario($check_user->id_usuario_cliente);
				// El rol es el del usuario en la base de la empresa (el id_rol que trae la API es de la intranet)
				$rolUsuario = isset($datosUsuario->id_rol) ? $datosUsuario->id_rol : 0;
				// v1.115.0: salvo con "Permisos según el rol de la intranet" encendida en la empresa nueva (ver new_user)
				$this->load->helper(array('tenant', 'permisos_web'));
				$rolUsuario = rol_efectivo_web(get_tenant_db($this), $rolUsuario, (int)$check_user->id_rol);

				$data = array(
					'is_logued_in'        => TRUE,
					'id_usuario'          => $check_user->id_usuario_cliente,
				  'rut_cliente'         => $check_user->rut . "-" . $check_user->dv,
					'nombre_usuario'      => $this->nombreUsuario($datosUsuario, $check_user, $username),
					'nombre_conexion'=> $nombreFinal,
					'nombre_cliente'			=> $check_user->nombre_cliente,
					'nombre_fantasia_cliente' => trim((string)($check_user->nombre_fantasia ?? '')),   // v1.99.0
					'correo_acceso' =>$username,
					'id_software'=>$idSoftware,
					'autoriza_cambio_conexion'=> $check_user->autoriza_cambio_conexion,
					'lista_conexiones'=>$listaConexiones,
					'id_rol'              => $rolUsuario,
					'id_rol_intranet'     => (int)$check_user->id_rol,   // v1.80.0
				);
				$this->session->set_userdata($data);
				// v1.70.0: lo que la sesión guardaba de la empresa anterior no sirve en la nueva (sucursal elegida, lista de
				// cajas autorizadas, comandas por imprimir, sincronizaciones ya hechas con la intranet)
				$this->session->unset_userdata(array('id_sucursal_trabajo', 'empresas_intranet_sinc', 'empresa_sesion_sinc',
					'caja_lista_autorizada', 'caja_comandas'));
				$this->aplicarDefectos();
				$this->sucursalElegidaAlCambiar((int)$this->input->post('sucursal'));
				$this->index();
			} else {
				if (!empty($bearerAntes['awl_bearer_access_token']) && $this->session->userdata('awl_bearer_access_token')) {
					$this->session->set_userdata($bearerAntes);
				}
				$this->errorCambioEmpresa($this->Mlogin->mensajeUltimoFallo());
			}


		}

	/**
	 * v1.95.0 (pedido del usuario: "dependiendo de la empresa, abajo en otro select salen las sucursales"): la sucursal que
	 * se eligió en la ventana Cambiar empresa queda como sucursal de trabajo en la empresa nueva, si es de esa base y el
	 * usuario puede elegirla (las mismas reglas de SucursalTrabajo/elegir). Si no, queda la de la intranet, como antes.
	 */
	private function sucursalElegidaAlCambiar($idSucursal)
	{
		if ($idSucursal <= 0) return;
		try {
			$this->load->helper(array('tenant', 'sucursal_empresa'));
			$db = get_tenant_db($this);
			if (es_multisucursal($db) && puede_elegir_sucursal($db) && isset(sucursales_elegibles($db)[$idSucursal])) {
				$this->session->set_userdata('id_sucursal_trabajo', $idSucursal);
			}
		} catch (Throwable $e) {
			log_message('error', 'Login::relogin no pudo dejar la sucursal ' . $idSucursal . ': ' . $e->getMessage());
		}
	}

	/**
	 * v1.95.0: sucursales de otra empresa, para la lista "Sucursal" de la ventana Cambiar empresa (solo el superusuario).
	 * Pide a la intranet los datos de esa empresa (como relogin), lee empresa_sucursal en su base (solo lectura) y devuelve
	 * el acceso a la intranet de la empresa actual: la sesión no cambia. GET empresa=id_cliente.
	 * Responde {ok, sucursales: [{id, nombre, otra_base}], por_defecto, mensaje}; sin sucursales (una sola) la lista va vacía.
	 * v1.96.0: otra_base = la sucursal tiene su propia base (mismo RUT): al elegirla, relogin entra a esa base.
	 */
	public function sucursalesEmpresa()
	{
		$this->output->set_content_type('application/json');
		$responder = function ($datos, $codigo = 200) {
			$this->output->set_status_header($codigo)->set_output(json_encode($datos + array('ok' => false, 'sucursales' => array(), 'por_defecto' => 0, 'mensaje' => ''), JSON_UNESCAPED_UNICODE));
		};
		if (!$this->puedeCambiarEmpresa()) {
			$responder(array('mensaje' => 'Solo el superusuario puede cambiar de empresa.'), 403);
			return;
		}
		$idEmpresa = (int)$this->input->get('empresa');
		if ($idEmpresa < 1) {
			$responder(array('mensaje' => 'Elige una empresa.'), 400);
			return;
		}
		// relogin_user deja en la sesión el acceso a la intranet de la otra empresa: se devuelve siempre el de esta
		$bearerAntes = array(
			'awl_bearer_access_token' => $this->session->userdata('awl_bearer_access_token'),
			'awl_bearer_issued_at' => $this->session->userdata('awl_bearer_issued_at'),
			'awl_bearer_expires_at' => $this->session->userdata('awl_bearer_expires_at'),
		);
		try {
			$u = $this->Mlogin->relogin_user($idEmpresa, (string)$this->session->userdata('correo_acceso'), RESTO_ID_SOFTWARE);
			if (!$u) {
				$responder(array('mensaje' => 'La intranet no dio los datos de esa empresa: entrarás a la sucursal de la intranet.'));
				return;
			}
			$porDefecto = $this->sucursalInicio($u);
			$this->load->library('ConexionesTenant');
			$con = $this->conexionestenant->resolverDesdeIntranet($this->formatearRut($u->rut, $u->dv), $porDefecto, RESTO_ID_SOFTWARE, $u->abreviatura);
			$db = $con['ok'] && $this->conexionestenant->esValida($con['db_server'], $con['bd_name'])
				? $this->dbmanager->conectarSinError(trim((string)$con['db_server']), trim((string)$con['bd_name'])) : null;
			if (!$db) {
				$responder(array('mensaje' => 'No se pudo leer la base de esa empresa: entrarás a la sucursal de la intranet.'));
				return;
			}
			$this->load->helper('sucursal_empresa');
			$db->db_debug = FALSE;
			$lista = array();
			$base = sucursales_base($db);
			// v1.96.0: las sucursales del mismo RUT que están en otra base también se eligen aquí (se entra a su base)
			$otras = isset($con['otras_bases']) ? $con['otras_bases'] : array();
			$filas = array();
			foreach ($base as $id => $nombre) $filas[] = array('id' => (int)$id, 'nombre' => (string)$nombre);
			if ($otras) {
				// v1.98.2: aunque esta base no tenga anotada su sucursal en empresa_sucursal (base nueva o copiada de otra)
				$lista = ConexionesTenant::listaConOtrasBases($filas, $porDefecto,
					ConexionesTenant::nombreSucursalCliente($con['_resultado'] ?? array(), $porDefecto), $otras);
			} elseif (count($base) > 1) {
				$lista = $filas;
			}
			if (!in_array((int)$porDefecto, array_column($lista, 'id'), true)) $porDefecto = $lista ? $lista[0]['id'] : 0;
			if (ConexionesTenant::esClienteVariasBases($con)) {
				ConexionesTenant::bitacoraSucursal('lista_sucursales', array('id_empresa' => $idEmpresa, 'por_defecto' => (int)$porDefecto,
					'sucursales_de_la_base' => implode(', ', array_keys($base)),
					'detalle' => isset($base[$porDefecto]) ? '' : 'La base no tiene anotada su sucursal en empresa_sucursal (se sincroniza en Configuraciones > Datos de la Empresa): se usa el nombre de la intranet')
					+ ConexionesTenant::resumenBases($con), !$base);
			}
			$db->close();
			$responder(array('ok' => true, 'sucursales' => $lista, 'por_defecto' => (int)$porDefecto));
		} catch (Throwable $e) {
			log_message('error', 'Login::sucursalesEmpresa ' . $idEmpresa . ': ' . $e->getMessage());
			$responder(array('mensaje' => 'No se pudieron leer las sucursales: entrarás a la sucursal de la intranet.'));
		} finally {
			if (!empty($bearerAntes['awl_bearer_access_token'])) $this->session->set_userdata($bearerAntes);
		}
	}

	/** v1.70.0: el cambio de empresa es solo del superusuario (rol 1, datamaule) y necesita la intranet (no en modo local). */
	private function puedeCambiarEmpresa()
	{
		// v1.80.0 (pedido del usuario: "solo debe ser visible para usuarios con rol 1"): el rol 1 de la intranet (superusuario),
		// no el de la base de la empresa (ahí la gerencia de cada cliente también es 1)
		$this->load->helper('permisos_web');
		return !RESTO_MODO_LOCAL && $this->session->userdata('is_logued_in') && es_superusuario($this);
	}

	/** v1.70.0: el cambio de empresa falló: se sigue en la empresa actual y el Dashboard muestra el motivo. */
	private function errorCambioEmpresa($mensaje)
	{
		$this->session->set_flashdata('cambio_empresa_error', (string)$mensaje);
		redirect(base_url() . 'index.php/Dashboard');
	}

	/**
	 * v1.70.0 (pedido del usuario: "acceder con el superusuario datamaule y cambiar entre empresas, como en el pdv web"):
	 * empresas a las que puede cambiar el superusuario, para la ventana Cambiar empresa del Dashboard.
	 * Son las de la intranet donde su correo tiene acceso web a DataRestoWeb (en cada empresa se crea ese acceso con
	 * "Permite cambio conexión"). Responde {ok, empresas: [{id_cliente, nombre, actual}], mensaje}.
	 */
	public function empresasCambio()
	{
		$this->output->set_content_type('application/json');
		if (!$this->puedeCambiarEmpresa()) {
			$this->output->set_status_header(403)->set_output(json_encode(array('ok' => false, 'empresas' => array(), 'mensaje' => 'Solo el superusuario puede cambiar de empresa.')));
			return;
		}
		$filas = $this->Mlogin->empresasUsuario();
		// v1.74.1: si el acceso a la intranet ya venció (la página quedó más de una hora sin abrirse), decirlo claro
		$exp = (int)$this->session->userdata('awl_bearer_expires_at');
		if ($filas === null && ($exp > 0 && $exp <= time() || (string)$this->session->userdata('awl_bearer_access_token') === '')) {
			$this->output->set_output(json_encode(array('ok' => false, 'empresas' => array(), 'vencido' => true,
				'mensaje' => 'Tu acceso a la intranet venció (el sistema estuvo más de una hora sin abrirse). Cierra sesión y vuelve a entrar para cambiar de empresa.')));
			return;
		}
		if ($filas === null) {
			$this->output->set_output(json_encode(array('ok' => false, 'empresas' => array(),
				'mensaje' => 'La intranet no respondió con la lista de empresas. Intenta de nuevo en un momento; si sigue, cierra sesión y vuelve a entrar.')));
			return;
		}
		$actual = (int)$this->session->userdata('id_cliente');
		$empresas = array();
		foreach ($filas as $f) {
			$f = (array)$f;
			$id = (int)($f['id_cliente'] ?? 0);
			if ($id < 1 || isset($empresas[$id])) continue;
			$razon = trim((string)($f['nombre_cliente'] ?? ''));
			$fantasia = trim((string)($f['nombre_fantasia'] ?? ''));
			$nombre = $fantasia !== '' && strcasecmp($fantasia, $razon) !== 0 ? $fantasia . ($razon !== '' ? ' - ' . $razon : '') : ($razon !== '' ? $razon : 'Empresa ' . $id);
			// v1.70.4: título (nombre de fantasía o razón social) y detalle (la razón social, si es otra) para las tarjetas
			$titulo = $fantasia !== '' ? $fantasia : ($razon !== '' ? $razon : 'Empresa ' . $id);
			$detalle = $fantasia !== '' && $razon !== '' && strcasecmp($fantasia, $razon) !== 0 ? $razon : '';
			// v1.99.0 (pedido del usuario): la lista muestra el nombre de fantasía y, aparte, el nombre del cliente (razón social)
			$empresas[$id] = array('id_cliente' => $id, 'nombre' => $nombre, 'titulo' => $titulo, 'detalle' => $detalle,
				'cliente' => $detalle, 'actual' => $id === $actual);
		}
		$empresas = array_values($empresas);
		usort($empresas, function ($a, $b) { return strcasecmp($a['nombre'], $b['nombre']); });
		$this->output->set_output(json_encode(array('ok' => true, 'empresas' => $empresas, 'mensaje' => ''), JSON_UNESCAPED_UNICODE));
	}

	/**
	 * v1.74.1 (pedido del usuario: "Cambiar empresa" decía "La intranet no respondió" y había que cerrar sesión): el acceso a
	 * la intranet (Bearer) dura una hora y solo se renovaba con la Caja abierta. Ahora cualquier pantalla lo llama cada
	 * 4 minutos (menuTop) y se renueva cuando le quedan menos de 15 minutos. No cuenta como actividad del usuario.
	 */
	public function renovarAcceso()
	{
		$this->output->set_content_type('application/json');
		if (!$this->session->userdata('is_logued_in')) {
			$this->output->set_output(json_encode(array('ok' => false)));
			return;
		}
		$this->Mlogin->renovarBearerSiCorresponde();
		$exp = (int)$this->session->userdata('awl_bearer_expires_at');
		$this->output->set_output(json_encode(array('ok' => true, 'vence_en' => $exp > 0 ? $exp - time() : null)));
	}

	/**
	 * Migraciones de la base de la empresa (application/migrations, ver migrations/LEEME_RESTO.md).
	 * La llama menuFooter por AJAX, en segundo plano, la primera vez que se abre una página con esta empresa
	 * (también después de cambiar de empresa): no bloquea el login ni lo que el usuario está mirando.
	 */
	public function postLoginWarmup()
	{
		if ($this->input->method() !== 'post' || strlen((string)$this->session->userdata('nombre_usuario')) === 0) {
			echo json_encode(array('ok' => false));
			return;
		}
		$esGerencia = (int)$this->session->userdata('id_rol') === 1;
		$this->load->library('MigracionesResto');
		$r = $this->migracionesresto->aplicarEnSesion();
		$salida = array('ok' => !empty($r['ok']), 'aplicadas' => count(isset($r['aplicadas']) ? $r['aplicadas'] : array()));
		// El detalle del error solo a gerencia (queda completo en application/logs/migraciones_AAAAMM.log)
		if ($esGerencia && empty($r['ok']) && !empty($r['error'])) {
			$salida['aviso'] = 'No se pudo actualizar la base de la empresa: ' . $r['error'];
		}
		echo json_encode($salida);
	}

	/**
	 * v1.27.0: respaldo automático del día (libraries/Respaldo_bd.php). Lo llama menuFooter en segundo plano una vez por
	 * sesión: si la empresa todavía no tiene respaldo de hoy, se hace uno. Primero suelta la sesión (session_write_close)
	 * para no frenar nada del usuario mientras corre pg_dump (con sesiones en archivos PHP atiende de a una las
	 * peticiones de una sesión: la Caja y la impresión esperarían).
	 */
	public function respaldoDiario()
	{
		if ($this->input->method() !== 'post' || strlen((string)$this->session->userdata('nombre_usuario')) === 0) {
			echo json_encode(array('ok' => false));
			return;
		}
		$srv = (string)$this->session->userdata('db_server');
		$bd = (string)$this->session->userdata('bd_name');
		$this->session->set_userdata('respaldo_revisado', date('Y-m-d') . '|' . $srv . '|' . $bd);
		if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
		ignore_user_abort(true);
		$this->load->library('Respaldo_bd');
		$this->respaldo_bd->limpiarRegistros();   // 10-12-2026: registros de más de 30 días (una vez al día)
		if ($srv === '' || $bd === '' || $this->respaldo_bd->hayDeHoy($srv, $bd)) {
			echo json_encode(array('ok' => true, 'hecho' => false));
			return;
		}
		$this->load->helper('tenant');
		// v1.103.0: si el servidor no permite respaldos (sin proc_open o sin pg_dump) se salta sin error; el motivo se ve en
		// Configuraciones > Respaldos
		if ($this->respaldo_bd->motivoNoDisponible() !== '') {
			echo json_encode(array('ok' => true, 'hecho' => false, 'no_disponible' => true));
			return;
		}
		$r = $this->respaldo_bd->respaldar(get_tenant_db($this), $srv, $bd);
		// El detalle solo se anota en el registro; la página no muestra nada (es en segundo plano)
		echo json_encode(array('ok' => !empty($r['ok']), 'hecho' => !empty($r['ok'])));
	}

	public function logout_ci()
	{
		// v1.84.0: con Configuraciones > Un usuario en un solo equipo, el usuario queda libre para entrar en otro equipo
		$this->load->helper('sesion_unica');
		sesion_unica_soltar($this);
		$this->session->unset_userdata('nombre_usuario');
		$this->session->sess_destroy();
		redirect(base_url());
	}

	/** La conexión pedida está en la lista de conexiones del usuario (JSON [{nombre_conexion}] o arreglo). */
	private function conexionPermitida($nombre, $lista)
	{
		if ($nombre === '') return false;
		$items = is_string($lista) ? json_decode($lista, true) : (array)$lista;
		if (isset($items['nombre_conexion'])) $items = array($items);
		foreach ((array)$items as $it) {
			$it = (array)$it;
			if (isset($it['nombre_conexion']) && $it['nombre_conexion'] === $nombre) return true;
		}
		return false;
	}

	/** RUT con puntos y guion, con 0 a la izquierda si es menor a 10 millones (como siempre lo armó el login). */
	private function formatearRut($rut, $dv)
	{
		$rut = (int)$rut;
		$txt = number_format($rut, 0, ',', '.');
		if ($rut < 10000000) {
			$txt = "0" . $txt;
		}
		return $txt . "-" . $dv;
	}

	/** Sucursal de inicio: la del usuario en la intranet; si no tiene, la por defecto del cliente (API). */
	private function sucursalInicio($check_user)
	{
		$idSucursal = (int)($check_user->id_sucursal ?? 0);
		if ($idSucursal > 0) {
			return $idSucursal;
		}
		$suc = $this->Mlogin->obtenerSucursal($check_user->id_cliente);
		return ($suc && isset($suc->id_sucursal)) ? (int)$suc->id_sucursal : 0;
	}

	/** Nombre a mostrar: el del usuario en la base de la empresa; si no, el de la intranet; si no, el correo. */
	private function nombreUsuario($datosUsuario, $check_user, $correo)
	{
		foreach (array($datosUsuario->nombre_usuario ?? '', $check_user->nombre_usuario ?? '', $correo) as $n) {
			if (trim((string)$n) !== '') {
				return $n;
			}
		}
		return $correo;
	}

	/** Booleano de PostgreSQL tal como viaja en el JSON de la intranet ('t'/'f', true/false). */
	private function esVerdadero($v)
	{
		return $v === true || $v === 1 || in_array(strtolower(trim((string)$v)), array('t', 'true', '1'), true);
	}

	/**
	 * 04-12-2026: la intranet validó al usuario, pero la base de la empresa no se puede usar. Se muestra
	 * views/login/error_ingreso.php con el motivo y una referencia; la misma referencia queda en el log
	 * (application/logs/log-AAAA-MM-DD.php, línea [LOGIN][BASE]) con el aviso completo de PostgreSQL.
	 * @param bool $cambioEmpresa true desde relogin: la sesión sigue en la empresa anterior.
	 */
	private function errorIngreso($prueba, $nombreConexion, $dbServer, $bdName, $empresa, $cambioEmpresa = false)
	{
		$ref = strtoupper(bin2hex(random_bytes(3)));
		log_message('error', sprintf('[LOGIN][BASE] ref=%s motivo=%s cambio_empresa=%d conexion="%s" srv="%s" bd="%s" detalle="%s"',
			$ref, (string)$prueba['motivo'], $cambioEmpresa ? 1 : 0, (string)$nombreConexion, (string)$dbServer, (string)$bdName,
			mb_substr(preg_replace('/\s+/u', ' ', (string)$prueba['detalle']), 0, 600)));
		if (!$cambioEmpresa) {
			// La entrada no se completó: sin Bearer a medias en la sesión (como falloConexion)
			$this->session->unset_userdata(array('awl_bearer_access_token', 'awl_bearer_issued_at', 'awl_bearer_expires_at'));
		}
		list($titulo, $queHacer, $reintentar) = ConexionesTenant::textoMotivoBase($prueba['motivo']);
		$this->load->view('login/error_ingreso.php', array(
			'titulo' => $titulo,
			'queHacer' => $queHacer,
			'reintentar' => (bool)$reintentar,
			'empresa' => trim((string)$empresa),
			'referencia' => $ref,
			'motivo' => (string)$prueba['motivo'],
			'hora' => date('d-m-Y H:i'),
			'cambioEmpresa' => (bool)$cambioEmpresa,
		));
	}

	/** La intranet validó al usuario pero no entregó una base usable: se corta el login con un mensaje claro. */
	private function falloConexion($motivo)
	{
		$mensajes = array(
			'sin_credenciales_validar_cliente' => 'Falta configurar el acceso a validarCliente (validar_cliente_legacy_user / validar_cliente_legacy_pass).',
			'empresa_sin_conexion' => 'La intranet no tiene una base de datos registrada para esta empresa en este sistema.',
			'servidor_desconocido' => 'El servidor de base de datos de la empresa no está configurado en este sistema.',
		);
		// Sin sess_destroy(): el mensaje (flashdata) tiene que sobrevivir a la redirección
		$this->session->unset_userdata(array('awl_bearer_access_token', 'awl_bearer_issued_at', 'awl_bearer_expires_at'));
		$this->session->set_flashdata('usuario_incorrecto', isset($mensajes[$motivo]) ? $mensajes[$motivo] : 'No se pudo obtener la base de datos de la empresa desde la intranet. Intente nuevamente.');
		redirect(base_url());
	}

	/* =====================================================================
	 * RECUPERAR CONTRASEÑA DESDE EL LOGIN (11-11-2026), igual que mipdv_web:
	 *   1. desafioRecuperarClave         → pregunta anti-bot.
	 *   2. recuperarClaveEnviarCodigo    → el correo debe tener acceso a DataRestoWeb en la intranet;
	 *                                      código de 6 dígitos al correo.
	 *   3. recuperarClaveVerificarCodigo → valida el código en el servidor.
	 *   4. recuperarClaveGuardar         → contraseña nueva + repetición; la aplica la intranet
	 *                                      (api/AppWebLogin/restablecer_clave, firmado).
	 * El código nunca viaja al navegador (CodigoCorreo guarda solo su hash en la sesión).
	 * ===================================================================== */
	const RECUPERAR_CONSULTAS_MAX = 10;   // consultas de correo por sesión/IP cada 15 minutos
	const RECUPERAR_VENTANA_SEG = 900;

	public function desafioRecuperarClave()
	{
		$a = random_int(2, 9);
		$b = random_int(1, 9);
		$this->session->set_userdata('recuperar_clave_desafio', array('respuesta' => $a + $b, 'emitido' => time(), 'intentos' => 0));
		$this->rcJson(array('ok' => true, 'pregunta' => '¿Cuánto es ' . $a . ' + ' . $b . '?'));
	}

	public function recuperarClaveEnviarCodigo()
	{
		$correo = strtolower(trim((string)$this->input->post('correo')));
		$respuesta = trim((string)$this->input->post('verificacion'));
		$desafio = $this->session->userdata('recuperar_clave_desafio');

		// Campo trampa: las personas no lo ven; si viene con datos, es un bot.
		if (trim((string)$this->input->post('sitio_web')) !== '') {
			$this->rcJson(array('ok' => true, 'msg' => 'Te enviamos un código a tu correo.', 'reenvio_seg' => 60));
			return;
		}
		if (!is_array($desafio) || empty($desafio['emitido']) || (time() - (int)$desafio['emitido']) > 3600) {
			$this->rcJson(array('ok' => false, 'msg' => 'La verificación expiró. Responde la nueva pregunta.', 'nuevo_desafio' => true));
			return;
		}
		if ($respuesta === '' || !ctype_digit($respuesta) || (int)$respuesta !== (int)$desafio['respuesta']) {
			$desafio['intentos'] = (int)$desafio['intentos'] + 1;
			$this->session->set_userdata('recuperar_clave_desafio', $desafio);
			if ($desafio['intentos'] >= 3) {
				$this->rcJson(array('ok' => false, 'msg' => 'Respuesta incorrecta. Responde la nueva pregunta.', 'nuevo_desafio' => true, 'campo' => 'verificacion'));
				return;
			}
			$this->rcJson(array('ok' => false, 'msg' => 'La respuesta de la pregunta no es correcta.', 'campo' => 'verificacion'));
			return;
		}

		// Antes de enviar el código, el correo debe tener acceso a DataRestoWeb (RESTO_ID_SOFTWARE). Cada consulta
		// cuesta una pregunta anti-bot y hay un máximo por IP, para que no sirva para adivinar correos.
		if ($correo === '' || strlen($correo) > 100 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
			$this->rcJson(array('ok' => false, 'msg' => 'Ingresa un correo válido.', 'campo' => 'correo'));
			return;
		}
		if (count($this->rcRegistros('recuperar_consultas')) >= self::RECUPERAR_CONSULTAS_MAX) {
			$this->rcJson(array('ok' => false, 'msg' => 'Demasiadas consultas. Intenta nuevamente en 15 minutos.'));
			return;
		}
		$this->rcRegistrar('recuperar_consultas');
		$existe = $this->Mlogin->existeCorreoAppWeb($correo);
		if (empty($existe['ok'])) {
			$this->rcJson(array('ok' => false, 'msg' => $existe['mensaje']));
			return;
		}
		if (empty($existe['existe'])) {
			$this->session->unset_userdata('recuperar_clave_desafio');
			$this->rcJson(array(
				'ok' => false,
				'no_existe' => true,
				'nuevo_desafio' => true,
				'campo' => 'correo',
				'msg' => 'Ese correo no tiene una cuenta de DataRestoWeb. Revisa que esté bien escrito o escríbenos a Datamaule.'
			));
			return;
		}

		$this->load->library('CodigoCorreo', null, 'codigocorreo');
		$this->rcJson($this->codigocorreo->enviar('recuperar_clave', $correo, 'Recuperar contraseña',
			'Usa este código para crear una nueva contraseña de DataRestoWeb:'));
	}

	public function recuperarClaveVerificarCodigo()
	{
		$this->load->library('CodigoCorreo', null, 'codigocorreo');
		$this->rcJson($this->codigocorreo->verificar('recuperar_clave', (string)$this->input->post('correo'), (string)$this->input->post('codigo')));
	}

	public function recuperarClaveGuardar()
	{
		$this->load->helper('clave_segura');
		$this->load->library('CodigoCorreo', null, 'codigocorreo');

		$correo = strtolower(trim((string)$this->input->post('correo')));
		$nueva = (string)$this->input->post('password_nuevo');
		$confirmacion = (string)$this->input->post('password_confirmacion');

		if (!$this->codigocorreo->estaVerificado('recuperar_clave', $correo)) {
			$this->rcJson(array('ok' => false, 'msg' => 'Tu verificación venció. Solicita un nuevo código.', 'codigo_expirado' => true));
			return;
		}
		$err = clave_segura_error($nueva);
		if ($err !== null) {
			$this->rcJson(array('ok' => false, 'msg' => $err . '.', 'campo' => 'password_nuevo'));
			return;
		}
		if ($nueva !== $confirmacion) {
			$this->rcJson(array('ok' => false, 'msg' => 'La repetición de la contraseña no coincide.', 'campo' => 'password_confirmacion'));
			return;
		}

		$r = $this->Mlogin->restablecerClaveAppWeb($correo, $nueva);
		if (empty($r['ok'])) {
			$this->rcJson(array('ok' => false, 'msg' => $r['mensaje']));
			return;
		}

		$this->codigocorreo->limpiar('recuperar_clave');
		$this->session->unset_userdata('recuperar_clave_desafio');

		if ((int)$r['filas'] <= 0) {
			$this->rcJson(array('ok' => false, 'msg' => 'No encontramos una cuenta de DataRestoWeb con ese correo. Si crees que es un error, escríbenos a Datamaule.', 'sin_cuenta' => true));
			return;
		}

		// Correo de confirmación del cambio: la contraseña ya quedó cambiada; si el correo falla solo se registra en el log.
		$avisoEnviado = $this->codigocorreo->enviarAvisoCambioClave($correo, 'recuperar_clave');
		$msg = 'Contraseña actualizada. Ya puedes iniciar sesión con tu nueva contraseña.';
		if ($avisoEnviado) {
			$msg .= ' Te enviamos un correo de confirmación.';
		}
		$this->rcJson(array('ok' => true, 'msg' => $msg, 'aviso_enviado' => $avisoEnviado));
	}

	/** Marcas de tiempo de los últimos 15 minutos para un tipo, combinando la sesión y un registro por IP. */
	private function rcRegistros($tipo)
	{
		$ahora = time();
		$registros = (array)$this->session->userdata('rc_' . $tipo);
		$archivo = APPPATH . 'cache/recuperar_clave_' . $tipo . '_' . md5((string)$this->input->ip_address()) . '.json';
		if (is_file($archivo)) {
			$porIp = json_decode((string)@file_get_contents($archivo), true);
			if (is_array($porIp)) {
				$registros = array_merge($registros, $porIp);
			}
		}
		$ventana = self::RECUPERAR_VENTANA_SEG;
		return array_values(array_unique(array_filter($registros, function ($t) use ($ahora, $ventana) {
			return is_numeric($t) && ($ahora - (int)$t) < $ventana;
		})));
	}

	private function rcRegistrar($tipo)
	{
		$registros = $this->rcRegistros($tipo);
		$registros[] = time();
		$this->session->set_userdata('rc_' . $tipo, $registros);
		@file_put_contents(APPPATH . 'cache/recuperar_clave_' . $tipo . '_' . md5((string)$this->input->ip_address()) . '.json', json_encode($registros), LOCK_EX);
	}

	private function rcJson(array $data)
	{
		$this->output->set_content_type('application/json', 'utf-8')->set_output(json_encode($data, JSON_UNESCAPED_UNICODE));
	}

	/** Deja los valores por defecto de Configuraciones en la base del cliente (ver Mconfiguraciones::aplicar_defectos). */
	private function aplicarDefectos()
	{
		try {
			$this->load->model('Mconfiguraciones');
			$this->Mconfiguraciones->aplicar_defectos();
		} catch (Throwable $e) {
			log_message('error', 'Login: no se pudieron aplicar los valores por defecto: ' . $e->getMessage());
		}
	}
}
