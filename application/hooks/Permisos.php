<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Control de acceso central: corre antes de cada método de controlador (hook post_controller_constructor).
 *
 * Antes los privilegios de "Privilegios de Usuario" solo ocultaban opciones del menú; entrando por la URL o por
 * AJAX cualquier usuario con sesión podía usar cualquier pantalla. Ahora se aplica la misma regla del menú en el
 * servidor:
 *  - Gerencia (id_rol 1) entra a todo; solo ella entra a Privilegios.
 *  - Los demás roles: lo que gerencia les habilitó en Privilegios (tabla permiso_web). La regla está en
 *    helpers/permisos_web_helper.php y es la misma que usa el menú.
 *  - Las consultas de apoyo (listados para combos y buscadores) se permiten a cualquier usuario con sesión, porque
 *    otras pantallas las usan (ej. Compras lista proveedores). Excepto en reportes y módulos sensibles.
 *
 * También deja abierto un buffer de salida para mandar como text/plain lo que los controladores imprimen
 * con echo json_encode(...) (ver Permisos::cerrar), así el navegador no lo interpreta como HTML.
 */
class Permisos
{
	const SISTEMA = 'RESTO WEB';

	/** Sin sesión: tienen su propia autenticación (login, token de la app o del agente). */
	// imagenimpresion (17-11-2026): el agente de impresión descarga la imagen del documento con una clave aleatoria
	// apitotem (04-12-2026): el tótem (TotemOne) entra con la clave de su integración (libraries/IntegracionClaves.php)
	// apikds (04-12-2026): estados del monitor de cocina, firmados por el KDS (libraries/Kds_resto.php)
	// garzon (v1.77.0): pantalla del PIN del equipo de garzones; se protege con la llave del equipo (controllers/Garzon.php)
	private static $publicos = array('login', 'welcome', 'apimovil', 'agenteimpresion', 'imagenimpresion', 'apitotem', 'apikds', 'garzon');

	/**
	 * v1.77.0: lo único que puede hacer un garzón (sesión con PIN en el equipo de garzones): ver las mesas de su sucursal y
	 * tomar pedidos (enviar, agregar, anular un producto, mensaje de la mesa, reenviar a cocina y la precuenta). Nada de
	 * cobrar, caja, reportes ni mantenedores, aunque su usuario sea de gerencia. Caja/<método> en minúsculas.
	 */
	private static $garzon = array('index', 'estado', 'catalogo', 'mantenersesion', 'mesas', 'detallemesa', 'vistamesa', 'enviarmesa',
		'guardarmensajemesa', 'reservallego', 'anularlineamesa', 'liberarmesa', 'reenviarcomanda', 'imprimircomanda', 'precuentagarzon', 'mesaenuso',
		'comandalocal', 'comandaimpresa', 'comanda', 'subirimagenimpresion', 'precuenta',   // v1.78.1: comandas por el agente del equipo
		'kdspedidos', 'auditar');

	/** Métodos públicos que actúan sobre la sesión del usuario (cambiar empresa, descargar el instalador del agente). */
	// 19-11-2026 (auditoría): crear y revocar equipos de impresión también piden la clave anti-CSRF
	// v1.27.0: login/respaldodiario (respaldo automático del día, en segundo plano)
	private static $publicosConSesion = array('login/relogin' => true, 'login/empresascambio' => true, 'login/sucursalesempresa' => true, 'login/postloginwarmup' => true, 'login/respaldodiario' => true, 'agenteimpresion/instalador' => true,
		'agenteimpresion/crear' => true, 'agenteimpresion/revocar' => true, 'agenteimpresion/sucursal' => true);

	/** Cualquier usuario con sesión (trabaja solo sobre el propio usuario). */
	private static $libres = array('perfildeusuario', 'sucursaltrabajo', 'sesion');   // v1.84.0: Sesion/latido (sesión única)   // 05-12-2026: SucursalTrabajo valida por su cuenta quién elige

	/** Solo gerencia o un rol autorizado explícitamente en Privilegios de Usuario. */
	// pagoelectronico (19-11-2026): tiene la clave del programa de pago de las cajas
	// integraciones (04-12-2026): vincula equipos externos (tótem) y los revoca. monitorcocina: guarda la clave del KDS
	// v1.75.0: canaldeventa (oculto del menú y de Privilegios por ahora): solo gerencia, igual que en permisos_web_sensibles()
	private static $sensibles = array('usuario', 'privilegiosusuario', 'configuraciones', 'controlcaja', 'pagoelectronico', 'aparienciamesas', 'integraciones', 'monitorcocina', 'canaldeventa');

	/** Reportes: sin excepción para las consultas, muestran ventas, cajas y propinas. */
	private static $reportes = array('dashboard', 'cierresdecaja', 'consolidadoventas', 'detalleoperaciones',
		'documentostributarios', 'insumosporbodega', 'listadodeclientes', 'propinasporgarzon', 'resumenanulaciones',
		'resumendecompras', 'resumenentradabodega', 'resumensalidabodega', 'resumenventasproductosmes',
		'ventasmensualestotalizadas', 'ventasporproducto', 'auditoriacaja', 'anulacionventas', 'auditoriatotem',
		'facturaciondocumentos',   // v1.108.0: Consultas > Facturación (sus listados también piden el permiso)
		'centroventas');   // v1.126.0: Consultas > Ventas (centro con pestañas)

	/**
	 * v1.126.0: centros de Consultas (helpers/centros_helper.php). No están en el catálogo de Privilegios: se entra si el
	 * rol tiene alguna de sus pestañas, y el controlador revisa cada pestaña. Sin esto, un controlador fuera del catálogo
	 * quedaría abierto para todos (permiso_web lo permite).
	 */
	private static $centros = array('centroventas' => 'ventas');

	/** Controladores sin menú propio: se rigen por el módulo de la pantalla que los usa. */
	private static $modulo = array('imagenproducto' => 'Productos', 'produccion' => 'Insumos', 'recetaproduccion' => 'Insumos', 'insumosproduccion' => 'Insumos',
		'subrecetas' => 'Recetas');

	/**
	 * Métodos que otras pantallas usan: basta tener cualquiera de los módulos de la lista ('*' = cualquier usuario).
	 * Configuraciones/obtenerConfiguracionesRestoWeb solo entrega cómo mostrar los montos en los reportes.
	 */
	private static $compartidos = array(
		'configuraciones/obtenerconfiguracionesrestoweb' => '*',
		'dashboard/empresa' => '*',
		'detalleoperaciones/listarusuarios' => '*',
		'cierresdecaja/cierrecajapdf' => array('CierresDeCaja', 'Caja'),
		// v1.126.0: Inventario > Movimientos junta Entrada y Salida de stock: basta tener una de las dos (el controlador
		// muestra solo el tipo permitido)
		'resumenentradabodega/index' => array('ResumenEntradaBodega', 'ResumenSalidaBodega'),
		'resumenentradabodega/resumenentradabodega' => array('ResumenEntradaBodega', 'ResumenSalidaBodega'),
		'resumenentradabodega/detalleresumenentradabodega' => array('ResumenEntradaBodega', 'ResumenSalidaBodega'),
		'insumos/grabarinsumo' => array('Insumos', 'Productos'),
		'recetas/grabarreceta' => array('Recetas', 'Productos'),
		'subrecetas/catalogo' => array('Recetas', 'Productos'),
	);

	/**
	 * 19-11-2026 (auditoría): datos de personas y costos. Sus consultas de apoyo (listados, búsquedas) ya no las ve cualquier
	 * rol: hay que tener alguno de los módulos de la lista (los que de verdad usan esos listados). Antes un garzón podía pedir
	 * Cliente/ListadoDeClientes o Proveedor/ListadoDeProveedores (RUT, teléfono, dirección) sin tener esos módulos.
	 */
	private static $consultaPrivada = array(
		'cliente' => array('Cliente', 'ListadoDeClientes'),
		'proveedor' => array('Proveedor', 'Compras', 'ResumenDeCompras'),
		'insumos' => array('Insumos', 'Compras', 'EntradaBodega', 'SalidaBodega', 'Inventario', 'Productos', 'Recetas', 'InsumosPorBodega'),
		'compras' => array('Compras', 'ResumenDeCompras'),
		'reservas' => array('Reservas'),   // v1.28.0: nombres y teléfonos de quienes reservan
		// v1.65.0 (revisión de privilegios): costos, recetas y stock. Antes cualquier rol (ej. garzón) podía pedir
		// Produccion/obtenerCostoPPP, Recetas/listadoRecetas o Inventario/buscar sin tener esos módulos.
		'produccion' => array('Insumos'),
		'recetas' => array('Recetas', 'Productos'),   // Productos usa Recetas/llenarCboInsumos
		'subrecetas' => array('Recetas'),
		'inventario' => array('Inventario'),
	);

	/** Consultas de apoyo: listados y búsquedas de solo lectura. */
	const CONSULTA = '/^(listado|listar|llenarcbo|obtener|busqueda|buscar|get)/i';

	public function verificar()
	{
		if (is_cli()) return;
		register_shutdown_function(array($this, 'registrar500'));   // v1.80.0
		ob_start();
		header('X-Content-Type-Options: nosniff');
		header('X-Frame-Options: SAMEORIGIN');

		$CI = &get_instance();
		$clase = strtolower($CI->router->fetch_class());
		$metodo = strtolower($CI->router->fetch_method());
		if (in_array($clase, self::$publicos, true)) {
			// Estas dos usan la sesión del usuario, así que también piden la clave anti-CSRF
			if (isset(self::$publicosConSesion[$clase . '/' . $metodo])) $this->exigirCsrf($CI);
			return;
		}

		if (strlen((string)$CI->session->userdata('nombre_usuario')) === 0 || !$CI->session->userdata('nombre_conexion')) {
			$this->negar($CI, 401, 'Tu sesión expiró. Vuelve a ingresar.');
		}
		$this->exigirCsrf($CI);
		$this->sesionUnica($CI);
		if ($CI->session->userdata('modo_garzon')) {
			$this->verificarGarzon($CI, $clase, $metodo);
			return;
		}
		if (in_array($clase, self::$libres, true)) return;

		// v1.65.0: tótem y monitor de cocina apagados en Configuraciones: nadie entra (tampoco gerencia) hasta encenderlos
		$CI->load->helper('permisos_web');
		$apagado = modulo_apagado($CI, $clase);
		if ($apagado !== null) $this->negar($CI, 409, $apagado);

		$idRol = (int)$CI->session->userdata('id_rol');
		if ($idRol === 1) return;

		if (isset(self::$centros[$clase])) {
			$CI->load->helper('centros');
			if (!centros_pestanas($CI, self::$centros[$clase])) $this->negar($CI, 403);
			return;
		}

		$clave = $clase . '/' . $metodo;
		if (isset(self::$compartidos[$clave])) {
			$mods = self::$compartidos[$clave];
			if ($mods === '*') return;
			foreach ($mods as $m) if ($this->permitido($CI, $idRol, $m, false)) return;
			$this->negar($CI, 403);
		}

		$sensible = in_array($clase, self::$sensibles, true);
		if (!$sensible && !in_array($clase, self::$reportes, true) && preg_match(self::CONSULTA, $metodo)) {
			if (!isset(self::$consultaPrivada[$clase])) return;
			foreach (self::$consultaPrivada[$clase] as $m) if ($this->permitido($CI, $idRol, $m, false)) return;
			$this->negar($CI, 403);
		}

		$modulo = isset(self::$modulo[$clase]) ? self::$modulo[$clase] : $CI->router->fetch_class();
		if (!$this->permitido($CI, $idRol, $modulo, $sensible)) {
			// Al entrar, el login manda al inicio (Dashboard): si el rol no lo tiene pero sí la Caja, va directo a la Caja
			if ($clase === 'dashboard' && $metodo === 'index' && $this->permitido($CI, $idRol, 'Caja', false)) {
				while (ob_get_level()) ob_end_clean();
				redirect(base_url() . 'index.php/Caja');
			}
			$this->negar($CI, 403);
		}
	}

	/**
	 * v1.77.0: sesión de garzón. Solo la Caja en lo de las mesas ($garzon). En cada petición se revisa que el equipo siga
	 * activo y el módulo encendido: si un administrador lo apagó o desactivó el equipo, la sesión se cierra (401) y la
	 * pantalla vuelve al inicio, que explica el motivo.
	 */
	private function verificarGarzon($CI, $clase, $metodo)
	{
		$CI->load->helper(array('garzones', 'tenant'));
		$db = get_tenant_db($CI);
		// v1.79.0: abierto desde el menú (Garzones): no hay equipo vinculado; basta la sesión guardada de quien lo abrió
		$previa = $CI->session->userdata('garzon_menu_previa');
		if ($CI->session->userdata('garzon_desde_menu') && is_array($previa) && !empty($previa['nombre_usuario'])) {
			$equipo = true;
		} else {
			$c = garzon_cookie_leer();
			$equipo = $c && (int)$c['id'] === (int)$CI->session->userdata('id_equipo_garzon') ? garzon_equipo($db, $c['id'], $c['llave']) : null;
		}
		if (!$equipo || !garzon_config($db)['activo']) {
			$CI->session->sess_destroy();
			$this->negar($CI, 401, 'El equipo ya no está activo para garzones. Vuelve a ingresar.');
		}
		if ($clase === 'caja' && in_array($metodo, self::$garzon, true)) return;
		// Una página (menú, Dashboard...): de vuelta a las mesas. Una acción: el aviso, sin hacer nada.
		$ajax = $CI->input->is_ajax_request() || $CI->input->method() === 'post'
			|| stripos((string)$CI->input->get_request_header('Accept'), 'application/json') !== false;
		if (!$ajax) {
			while (ob_get_level()) ob_end_clean();
			redirect(base_url() . 'index.php/Caja');
		}
		$this->negar($CI, 403, 'En el equipo de garzones solo se toman pedidos de las mesas.');
	}

	/** v1.80.0: lo que el controlador respondió (para registrar500). */
	private static $cuerpo = '';

	/**
	 * v1.80.0 (pedido del usuario: logs de lo que no se puede saber): al terminar, una respuesta 500 o más que no dejó
	 * ningún error en el registro (un catch que la convirtió en mensaje) queda anotada con el mensaje que recibió la
	 * pantalla. Con MY_Log, la línea lleva la empresa, el usuario y la ruta.
	 */
	public function registrar500()
	{
		$codigo = (int)http_response_code();
		if ($codigo < 500 || !class_exists('MY_Log', false) || MY_Log::$errores > 0) return;
		$cuerpo = self::$cuerpo;
		if ($cuerpo === '' && ob_get_level()) $cuerpo = (string)ob_get_contents();
		$CI = function_exists('get_instance') ? get_instance() : null;
		if ($cuerpo === '' && $CI && isset($CI->output)) $cuerpo = (string)$CI->output->get_output();
		$msg = '';
		$j = json_decode(trim($cuerpo), true);
		if (is_array($j)) {
			foreach (array('error', 'mensaje', 'message', 'detalle') as $k) if (!empty($j[$k]) && is_string($j[$k])) { $msg = $j[$k]; break; }
		}
		if ($msg === '') $msg = trim(preg_replace('/\s+/', ' ', strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', ' ', $cuerpo))));
		log_message('error', 'Respuesta ' . $codigo . ' sin otro detalle en el registro: ' . ($msg !== '' ? mb_substr($msg, 0, 300) : '(sin mensaje)'));
	}

	/** Manda como JSON lo que el controlador imprimió con echo, si no fijó otro tipo (hook post_controller). */
	public function cerrar()
	{
		if (is_cli() || !ob_get_level()) return;
		$cuerpo = ob_get_contents();
		self::$cuerpo = is_string($cuerpo) ? mb_substr($cuerpo, 0, 4000) : '';
		if (!headers_sent() && $cuerpo !== false && $cuerpo !== '') {
			$tieneTipo = false;
			foreach (headers_list() as $h) if (stripos($h, 'content-type:') === 0) { $tieneTipo = true; break; }
			$c = ltrim($cuerpo);
			// text/plain y no application/json: las pantallas antiguas hacen $.parseJSON() sobre la respuesta y con
			// application/json jQuery ya la entrega convertida (se rompían). text/plain llega igual que antes como texto,
			// y abierta directo en el navegador se ve como texto (con nosniff), no se ejecuta como HTML.
			if (!$tieneTipo && $c !== '' && ($c[0] === '{' || $c[0] === '[') && json_decode($c) !== null) {
				header('Content-Type: text/plain; charset=utf-8');
			}
		}
		ob_end_flush();
	}

	/** Misma regla que menu_visible() del menú (helpers/permisos_web_helper.php). */
	private function permitido($CI, $idRol, $modulo, $sensible)
	{
		$CI->load->helper('permisos_web');
		return permiso_web($CI, $modulo, $idRol);
	}

	/**
	 * Todo POST (o PUT/DELETE) debe traer la clave anti-CSRF de la sesión: cabecera X-CSRF-Token o campo csrf_web.
	 * La agrega sola el script de menuTop. Sin ella se rechaza: puede venir de una página de otro sitio.
	 */
	private function exigirCsrf($CI)
	{
		$metodo = strtoupper((string)$_SERVER['REQUEST_METHOD']);
		if (in_array($metodo, array('GET', 'HEAD', 'OPTIONS'), true)) return;
		$CI->load->helper('permisos_web');
		$esperado = (string)$CI->session->userdata('csrf_web');
		// v1.27.0: sin sesión no hay clave que comparar; es una sesión vencida (401: la página va al ingreso), no una página desactualizada
		if ($esperado === '') $this->negar($CI, 401, 'Tu sesión expiró. Vuelve a ingresar.');
		$recibido = (string)$CI->input->get_request_header('X-CSRF-Token');
		if ($recibido === '' && isset($_POST['csrf_web'])) $recibido = (string)$_POST['csrf_web'];
		if ($esperado !== '' && $recibido !== '' && hash_equals($esperado, $recibido)) {
			unset($_POST['csrf_web']);
			return;
		}
		$this->negar($CI, 403, 'La página quedó desactualizada. Recárgala (F5) y vuelve a intentarlo.');
	}

	/**
	 * v1.84.0 (pedido del usuario): Configuraciones > Un usuario en un solo equipo (helpers/sesion_unica_helper.php).
	 * Si otro equipo tiene este usuario, se cierra esta sesión y el ingreso dice por qué.
	 */
	private function sesionUnica($CI)
	{
		$CI->load->helper(array('sesion_unica', 'tenant'));
		try {
			$db = get_tenant_db($CI);
			$debug = $db->db_debug;
			$db->db_debug = false;
			$motivo = sesion_unica_revisar($CI, $db);
			$db->db_debug = $debug;
		} catch (Throwable $e) {
			// Si la revisión falla (base sin responder), no se deja a nadie afuera por esto: lo dirá la propia pantalla
			log_message('error', 'Permisos::sesionUnica: ' . $e->getMessage());
			return;
		}
		if ($motivo === null) return;
		log_message('info', 'Sesión única: ' . $motivo['codigo'] . ' usuario ' . (int)$CI->session->userdata('id_usuario') . ' (' . $CI->session->userdata('nombre_usuario') . ')');
		$CI->session->sess_destroy();
		sesion_unica_avisar($motivo['mensaje']);
		$this->negar($CI, 401, $motivo['mensaje']);
	}

	private function negar($CI, $codigo, $mensaje = null)
	{
		if ($mensaje === null) $mensaje = 'No tienes permiso para esta sección. Pide acceso a gerencia en Privilegios de Usuario.';
		// v1.27.0: una sesión vencida (401) es normal (el Dashboard pide sus 10 recuadros a la vez y todos vuelven 401):
		// se anota como debug para no llenar el registro de errores; los 403 (sin permiso o CSRF) siguen como error
		log_message($codigo === 401 ? 'debug' : 'error', 'Permisos: acceso negado (' . $codigo . ') a ' . $CI->router->fetch_class() . '/' . $CI->router->fetch_method()
			. ' usuario ' . $CI->session->userdata('nombre_usuario') . ' rol ' . (int)$CI->session->userdata('id_rol'));
		while (ob_get_level()) ob_end_clean();
		$ajax = $CI->input->is_ajax_request() || $CI->input->method() === 'post'
			|| stripos((string)$CI->input->get_request_header('Accept'), 'application/json') !== false;
		if ($codigo === 401 && !$ajax) {
			redirect(base_url());
		}
		http_response_code($codigo);
		if ($ajax) {
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(array('status' => 'error', 'ok' => false, 'error' => $mensaje, 'mensaje' => $mensaje), JSON_UNESCAPED_UNICODE);
			exit;
		}
		$base = base_url();
		$h = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
		header('Content-Type: text/html; charset=utf-8');
		echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
			. '<title>Sin permiso</title><style>body{font-family:system-ui,Segoe UI,Arial,sans-serif;background:#f4f1ec;margin:0;display:flex;'
			. 'align-items:center;justify-content:center;min-height:100vh;color:#333}.c{background:#fff;border-radius:12px;padding:32px 28px;'
			. 'max-width:420px;box-shadow:0 6px 24px rgba(0,0,0,.08);text-align:center}h1{font-size:22px;margin:0 0 10px}p{margin:0 0 22px;'
			. 'line-height:1.5}a{display:inline-block;margin:4px;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600}'
			. '.p{background:#b4432e;color:#fff}.s{background:#eee;color:#333}</style></head><body><div class="c"><h1>Sin permiso</h1><p>'
			. $h($mensaje) . '</p><a class="p" href="javascript:history.back()">Volver</a><a class="s" href="' . $h($base . 'index.php/Caja')
			. '">Ir a la Caja</a><a class="s" href="' . $h($base . 'index.php/Login/logout_ci') . '">Cerrar sesión</a></div></body></html>';
		exit;
	}
}
