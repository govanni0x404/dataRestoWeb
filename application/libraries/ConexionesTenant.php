<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Diccionario de conexiones de las empresas (10-11-2026).
 *
 * Reemplaza los grupos de application/config/database.php. Igual que mipdv_web:
 *
 *   1) La intranet (api/validarCliente) dice en qué servidor y en qué base está
 *      cada empresa: `con` / `con_sucursal`, en base64, con el servidor como CLAVE
 *      ('localhost', 'aws', 'aws_test').
 *   2) DbManager (copiado de mipdv_web) tiene el diccionario de servidores: por
 *      cada clave, host / puerto / usuario / clave, leídos del entorno
 *      (MIPDV_DB_<SERVIDOR>_*). Nunca de la intranet ni del código.
 *
 * La sesión web guarda db_server / bd_name. Lo que no tiene sesión (app móvil
 * con tokens ya emitidos y agente de impresión, que se identifican por
 * nombre_conexion) usa el diccionario local nombre_conexion -> {srv, bd}, que se
 * actualiza solo en cada login. Se guarda como PHP (application/cache/
 * conexiones_tenant.php) para que no se pueda descargar como texto; solo trae
 * claves de servidor y nombres de base, nunca credenciales.
 *
 * Métodos de resolución copiados de mipdv_web/application/controllers/Login.php
 * (_extractConnectionPayload, _extractConnectionPayloadSucursal,
 * _normalizeConnectionValue, _resolveConnectionPair).
 */
class ConexionesTenant
{
	/** @var CI_Controller */
	private $CI;

	/** Conexiones recordadas solo durante esta petición (ej. las del token de la app móvil). */
	private $memoria = array();

	/** Caché del archivo leído en esta petición. */
	private $diccionario = null;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->load->library('DbManager');
	}

	// ======================================================================
	// 1) Intranet: servidor y base de la empresa
	// ======================================================================

	/**
	 * Pregunta a la intranet (validarCliente) por la base de la empresa.
	 *
	 * @param string $rutCliente  RUT con puntos y guion (como lo arma Login).
	 * @param int    $idSucursal  sucursal preferida (0 = la que diga la intranet).
	 * @param int    $idSoftware  RESTO_ID_SOFTWARE.
	 * @param string $abreviatura software.abreviatura (la intranet solo arma `con` si viene `ns`).
	 * @return array ok, db_server, bd_name, origen, id_cliente_intranet, motivo
	 */
	public function resolverDesdeIntranet($rutCliente, $idSucursal, $idSoftware, $abreviatura)
	{
		$salida = array(
			'ok' => false, 'db_server' => '', 'bd_name' => '', 'origen' => '',
			'id_cliente_intranet' => 0, 'motivo' => '', 'cajas' => array(),
		);

		$user = (string)$this->CI->config->item('validar_cliente_user');
		$pass = (string)$this->CI->config->item('validar_cliente_pass');
		if ($user === '' || $pass === '') {
			$salida['motivo'] = 'sin_credenciales_validar_cliente';
			log_message('error', '[CONEXIONES] Faltan validar_cliente_legacy_user / validar_cliente_legacy_pass en el entorno (.env.php o SetEnv).');
			return $salida;
		}

		$abreviatura = trim((string)$abreviatura);
		if ($abreviatura === '') {
			$abreviatura = 'RESTO';
		}

		$params = http_build_query(array(
			'user' => $user,
			'pass' => $pass,
			'id' => (string)$rutCliente,
			'ns' => $abreviatura,
			'isis' => '',
			'id_sucursal' => (int)$idSucursal,
			'id_software' => (int)$idSoftware,
		));

		$this->CI->load->library('ValidarClienteApi');
		$resultado = array();
		foreach (array(30, 45) as $i => $timeout) {
			$vc = $this->CI->validarclienteapi->post($params, $timeout, 'ConexionesTenant::resolverDesdeIntranet');
			$resultado = json_decode((string)$vc['body'], true);
			if (is_array($resultado) && count($resultado) > 0) {
				break;
			}
			log_message('error', sprintf(
				'[CONEXIONES] validarCliente intento %d sin datos: fuente=%s http=%d error=%s',
				$i + 1, (string)$vc['fuente'], (int)$vc['http'], (string)$vc['error']
			));
			$resultado = array();
		}
		if (empty($resultado)) {
			$salida['motivo'] = 'validar_cliente_sin_respuesta';
			return $salida;
		}

		$par = $this->_resolveConnectionPair($resultado, (int)$idSucursal);
		$salida['origen'] = $par['origen'];
		// Cajas autorizadas para este sistema (Herramientas > Control de cajas, 11-11-2026)
		$salida['cajas'] = $this->cajasAutorizadas($resultado, (int)$idSoftware);
		$salida['id_cliente_intranet'] = isset($resultado[0]['id']) ? (int)$resultado[0]['id'] : 0;

		if ($par['bd_name'] === '' || $par['db_server'] === '') {
			$salida['motivo'] = 'empresa_sin_conexion';
			log_message('error', sprintf(
				'[CONEXIONES] La intranet no informa base para rut=%s id_software=%d (con / con_sucursal vacíos para este software).',
				(string)$rutCliente, (int)$idSoftware
			));
			return $salida;
		}
		if (!$this->esValida($par['db_server'], $par['bd_name'])) {
			$salida['motivo'] = 'servidor_desconocido';
			log_message('error', sprintf(
				'[CONEXIONES] La intranet informa el servidor "%s" (base %s) y no está en el diccionario de DbManager (%s). Revisa MIPDV_DB_<SERVIDOR>_* en el entorno.',
				$par['db_server'], $par['bd_name'], implode(', ', $this->CI->dbmanager->serverKeys())
			));
			return $salida;
		}

		$salida['ok'] = true;
		$salida['db_server'] = $par['db_server'];
		$salida['bd_name'] = $par['bd_name'];
		return self::conBasesDeSucursal($salida, $resultado, (int)$idSucursal);
	}

	// ----------------------------------------------------------------------
	// v1.96.0 (pedido del usuario: "1 cliente con el mismo rut con una bd x con sucursal x y una bd y con una sucursal
	// y"): una sucursal puede tener su propia base (con_sucursal distinta de la base principal del cliente). Esa base se
	// anota en el diccionario como "<nombre_conexion>_s<id_sucursal>" para que no pise a la principal, que sigue con el
	// nombre de siempre. Un cliente con una sola base (o con con_sucursal que apunta a la misma) no cambia en nada.
	// ----------------------------------------------------------------------

	/**
	 * Completa la respuesta de resolverDesdeIntranet: id_sucursal_base (la sucursal con base propia a la que se entra, o
	 * 0), bases (id_sucursal => [srv, bd] de con_sucursal), otras_bases ([{id, nombre}] sucursales del cliente que están
	 * en otra base) y _resultado (la respuesta de la intranet, solo para esta petición: nunca va a la sesión).
	 */
	public static function conBasesDeSucursal(array $salida, $resultado, $idSucursal)
	{
		$actual = array('srv' => $salida['db_server'], 'bd' => $salida['bd_name']);
		$salida['bases'] = self::basesDeSucursales($resultado);
		$salida['id_sucursal_base'] = self::sucursalConBasePropia($resultado, $idSucursal, $actual);
		$salida['otras_bases'] = self::sucursalesEnOtraBase($resultado, $actual);
		$salida['_resultado'] = $resultado;
		return $salida;
	}

	/**
	 * Cambio de empresa hacia una sucursal elegida: si esa sucursal tiene su propia base (otra que la ya resuelta), la
	 * respuesta pasa a esa base. Si no, queda igual (la sucursal se elige después dentro de la base, como antes).
	 */
	public function aSucursal(array $con, $idSucursal)
	{
		$idSucursal = (int)$idSucursal;
		$con['decision_sucursal'] = 'sin_sucursal_elegida';
		if (empty($con['ok']) || $idSucursal <= 0) return $con;
		$con['decision_sucursal'] = 'cliente_de_una_base';
		if (empty($con['bases'])) return $con;
		$b = self::baseDeSucursal(isset($con['_resultado']) ? $con['_resultado'] : array(), $idSucursal);
		$con['decision_sucursal'] = 'sucursal_no_es_del_cliente';
		if (!$b || !self::sucursalDelCliente($con['_resultado'] ?? array(), $idSucursal)) {
			self::bitacoraSucursal('elegir_sucursal', array('id_sucursal' => $idSucursal, 'decision' => $con['decision_sucursal'],
				'base_actual' => self::textoBase(array('srv' => $con['db_server'], 'bd' => $con['bd_name'])), 'bases' => self::textoBases($con['bases'])), true);
			return $con;
		}
		$con['decision_sucursal'] = 'misma_base';
		if (self::mismaBase($b, array('srv' => $con['db_server'], 'bd' => $con['bd_name']))) return $con;
		if (!$this->esValida($b['srv'], $b['bd'])) {
			$con['decision_sucursal'] = 'base_no_valida';
			self::bitacoraSucursal('elegir_sucursal', array('id_sucursal' => $idSucursal, 'decision' => 'base_no_valida',
				'base_sucursal' => self::textoBase($b), 'detalle' => 'El servidor de esa base no está en el diccionario de DbManager (MIPDV_DB_<SERVIDOR>_*) o el nombre de la base no es válido'), true);
			return $con;
		}
		$con['decision_sucursal'] = 'cambia_a_su_base';
		$con['db_server'] = $b['srv'];
		$con['bd_name'] = $b['bd'];
		$con['origen'] = 'con_sucursal';
		$con['id_sucursal_elegida'] = $idSucursal;
		return self::conBasesDeSucursal($con, isset($con['_resultado']) ? $con['_resultado'] : array(), $idSucursal);
	}

	/**
	 * v1.96.0 (pedido del usuario: "pon logs a esa parte ... para cuando se suba arriba saber qué da error"): una línea JSON
	 * por evento en application/logs/base_sucursal_AAAAMM.log y la misma en el registro del servidor con la etiqueta
	 * [BASE_SUCURSAL] (se ve en Configuraciones > Registros buscando BASE_SUCURSAL, aunque producción solo guarde errores).
	 * Nunca lleva claves: solo la clave del servidor (localhost, aws...) y el nombre de la base.
	 */
	public static function bitacoraSucursal($evento, array $datos, $esError = false)
	{
		if (!defined('APPPATH') || !function_exists('get_instance')) return;   // prueba de lógica sin CodeIgniter
		$fila = array('fecha' => date('Y-m-d H:i:s'), 'evento' => (string)$evento, 'resultado' => $esError ? 'ERROR' : 'ok') + $datos;
		$json = json_encode($fila, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
		@file_put_contents(APPPATH . 'logs/base_sucursal_' . date('Ym') . '.log', $json . PHP_EOL, FILE_APPEND | LOCK_EX);
		log_message('error', '[BASE_SUCURSAL] ' . ($esError ? 'ERROR ' : '') . $evento . ': ' . $json);
	}

	/**
	 * v1.103.0 (pedido del usuario): una línea [BASE_SUCURSAL] del registro es de la empresa con este RUT. Al entrar todavía
	 * no hay sesión, así que esas líneas no llevan la marca empresa=… y el filtro "Solo esta empresa" de Registros no las
	 * mostraba. Compara el "rut" del JSON con y sin puntos ni guion ("76.884.851-3" = "76884851-3").
	 */
	public static function registroEsDeRut($mensaje, $rut)
	{
		$limpio = function ($t) { return strtoupper(preg_replace('/[^0-9kK]/', '', (string)$t)); };
		$rut = $limpio($rut);
		if ($rut === '' || strpos((string)$mensaje, '[BASE_SUCURSAL]') === false) return false;
		return preg_match('/"rut":"([^"]*)"/', (string)$mensaje, $m) === 1 && $limpio($m[1]) === $rut;
	}

	/** v1.98.2: nombre de una sucursal del cliente según la intranet (listasucursales); '' si no viene. */
	public static function nombreSucursalCliente($resultado, $idSucursal)
	{
		$idSucursal = (int)$idSucursal;
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['listasucursales']) && is_array($b['listasucursales'])) ? $b['listasucursales'] : array() as $x) {
				if (is_array($x) && (int)($x['id_sucursal_cliente'] ?? ($x['id_sucursal'] ?? 0)) === $idSucursal) return trim((string)($x['nombre_sucursal'] ?? ''));
			}
		}
		return '';
	}

	/**
	 * v1.98.2 (pedido del usuario: con dos bases del mismo RUT la ventana Cambiar empresa decía "Sucursal única"): lista de
	 * sucursales para elegir cuando el cliente tiene sucursales en otra base. No depende de que la base tenga anotada su
	 * propia sucursal en empresa_sucursal (una base nueva, o copiada de otra, puede no tenerla todavía):
	 *  - las filas de esta base ($filas: [{id, nombre, ...}]) menos las que la intranet dice que están en otra base;
	 *  - la sucursal actual ($idActual, con el nombre de la intranet) aunque la base no la tenga;
	 *  - las de otra base ($otras: [{id, nombre}]) con otra_base = true.
	 */
	public static function listaConOtrasBases(array $filas, $idActual, $nombreActual, array $otras)
	{
		$otrasIds = array();
		foreach ($otras as $o) $otrasIds[(int)$o['id']] = true;
		$lista = array();
		$ids = array();
		foreach ($filas as $f) {
			$id = (int)($f['id'] ?? 0);
			if ($id <= 0 || isset($otrasIds[$id]) || isset($ids[$id])) continue;
			$lista[] = $f;
			$ids[$id] = true;
		}
		$idActual = (int)$idActual;
		if ($idActual > 0 && !isset($ids[$idActual]) && !isset($otrasIds[$idActual])) {
			$nombreActual = trim((string)$nombreActual);
			array_unshift($lista, array('id' => $idActual, 'nombre' => $nombreActual !== '' ? $nombreActual : 'Sucursal ' . $idActual));
			$ids[$idActual] = true;
		}
		foreach ($otras as $o) {
			$id = (int)$o['id'];
			if ($id <= 0 || isset($ids[$id])) continue;
			$lista[] = array('id' => $id, 'nombre' => (string)$o['nombre'], 'otra_base' => true);
			$ids[$id] = true;
		}
		return $lista;
	}

	/**
	 * v1.98.1 (pedido del usuario: un cliente con dos bases y el mismo RUT, y los dos usuarios entraban a la misma): qué
	 * respondió la intranet al entrar, cuando el cliente tiene más de una sucursal. Se anota aunque todo quede en una sola
	 * base, para ver en Registros (BASE_SUCURSAL ingreso_bases) si la intranet informó la base de cada sucursal.
	 * Devuelve null si el cliente tiene una sola sucursal y no informa con_sucursal (cliente de una base: no se anota).
	 * Nunca lleva claves: solo servidor/base y números de sucursal.
	 */
	public static function diagnosticoIngreso(array $con, $idSucursal)
	{
		$resultado = isset($con['_resultado']) ? $con['_resultado'] : array();
		$sucursales = array();
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['listasucursales']) && is_array($b['listasucursales'])) ? $b['listasucursales'] : array() as $x) {
				$id = is_array($x) ? (int)($x['id_sucursal_cliente'] ?? ($x['id_sucursal'] ?? 0)) : 0;
				if ($id > 0) $sucursales[$id] = trim((string)($x['nombre_sucursal'] ?? ''));
			}
		}
		$bases = isset($con['bases']) ? $con['bases'] : self::basesDeSucursales($resultado);
		if (count($sucursales) <= 1 && !$bases) return null;
		$idSucursal = (int)$idSucursal;
		$sinBase = array();
		foreach ($sucursales as $id => $nombre) if (!isset($bases[$id])) $sinBase[] = $id . ($nombre !== '' ? ' ' . $nombre : '');
		$distintas = array();
		foreach ($bases as $b) $distintas[strtolower(self::textoBase($b))] = true;
		if ($idSucursal > 0 && !isset($bases[$idSucursal])) {
			$detalle = 'La intranet no informa una base propia (con_sucursal) para la sucursal ' . $idSucursal
				. ' del usuario con este software: entra a la base principal (con).';
		} elseif (count($distintas) <= 1 && count($sucursales) > 1) {
			$detalle = 'La intranet informa una sola base para todas las sucursales: no hay sucursales en otra base.';
		} else {
			$detalle = 'Entra a la base de su sucursal.';
		}
		return array(
			'id_sucursal_usuario' => $idSucursal,
			'sucursales_intranet' => implode(', ', array_map(function ($id, $n) { return $id . ($n !== '' ? ' ' . $n : ''); }, array_keys($sucursales), $sucursales)),
			'sucursales_sin_base_propia' => implode(', ', $sinBase),
			'detalle' => $detalle,
			'error' => $idSucursal > 0 && !isset($bases[$idSucursal]) && count($sucursales) > 1,
		) + self::resumenBases($con);
	}

	/** ¿Vale la pena registrar? El cliente tiene sucursales en más de una base (o se entró a la base propia de una). */
	public static function esClienteVariasBases(array $con)
	{
		return !empty($con['otras_bases']) || !empty($con['id_sucursal_base']);
	}

	/** "localhost/cliente_y" (servidor/base) */
	public static function textoBase($b)
	{
		return is_array($b) ? trim((string)($b['srv'] ?? '')) . '/' . trim((string)($b['bd'] ?? '')) : '';
	}

	/** "901=localhost/cliente_x, 902=localhost/cliente_y" */
	public static function textoBases($bases)
	{
		$t = array();
		foreach ((array)$bases as $id => $b) $t[] = $id . '=' . self::textoBase($b);
		return implode(', ', $t);
	}

	/** Lo que se registra de una respuesta de resolverDesdeIntranet (sin la respuesta completa de la intranet). */
	public static function resumenBases(array $con)
	{
		return array(
			'origen' => (string)($con['origen'] ?? ''),
			'base' => self::textoBase(array('srv' => $con['db_server'] ?? '', 'bd' => $con['bd_name'] ?? '')),
			'principal' => self::textoBase(self::basePrincipal(isset($con['_resultado']) ? $con['_resultado'] : array())),
			'bases_por_sucursal' => self::textoBases(isset($con['bases']) ? $con['bases'] : array()),
			'id_sucursal_base' => (int)($con['id_sucursal_base'] ?? 0),
			'otras_bases' => implode(', ', array_map(function ($o) { return $o['id'] . ' ' . $o['nombre']; }, isset($con['otras_bases']) ? $con['otras_bases'] : array())),
		);
	}

	/** Nombre de la conexión en el diccionario: el de la intranet o, para una sucursal con base propia, "<nombre>_s<id>". */
	public static function nombreConexion($nombre, $idSucursalBase)
	{
		$nombre = trim((string)$nombre);
		return ($nombre !== '' && (int)$idSucursalBase > 0) ? $nombre . '_s' . (int)$idSucursalBase : $nombre;
	}

	/** Bloques de la respuesta de validarCliente (viene como lista de clientes o como un solo cliente). */
	private static function bloques($resultado)
	{
		if (!is_array($resultado)) return array();
		if (isset($resultado['con']) || isset($resultado['con_sucursal']) || isset($resultado['listasucursales'])) return array($resultado);
		return array_values(array_filter($resultado, 'is_array'));
	}

	/** Valor de con / con_sucursal: viene en base64 o en texto. */
	public static function normalizarValor($value)
	{
		$value = trim((string)$value);
		if ($value === '') return '';
		$decoded = base64_decode($value, true);
		if ($decoded !== false && trim((string)$decoded) !== '') return trim((string)$decoded);
		return $value;
	}

	/** id_sucursal => ['srv' => ..., 'bd' => ...] de con_sucursal (la primera base que informa cada sucursal). */
	public static function basesDeSucursales($resultado)
	{
		$res = array();
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['con_sucursal']) && is_array($b['con_sucursal'])) ? $b['con_sucursal'] : array() as $k) {
				if (!is_array($k)) continue;
				$id = (int)($k['id_sucursal'] ?? 0);
				$srv = self::normalizarValor($k['srv'] ?? '');
				$bd = self::normalizarValor($k['name'] ?? '');
				if ($id <= 0 || $srv === '' || $bd === '' || isset($res[$id])) continue;
				$res[$id] = array('srv' => $srv, 'bd' => $bd);
			}
		}
		return $res;
	}

	/** Base principal del cliente: la de `con` (la última, como _extractConnectionPayload); sin `con`, la de la sucursal de menor id. */
	public static function basePrincipal($resultado)
	{
		$srv = '';
		$bd = '';
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['con']) && is_array($b['con'])) ? $b['con'] : array() as $k) {
				if (is_array($k) && isset($k['name'], $k['srv'])) {
					$bd = self::normalizarValor($k['name']);
					$srv = self::normalizarValor($k['srv']);
				}
			}
		}
		if ($srv !== '' && $bd !== '') return array('srv' => $srv, 'bd' => $bd);
		$s = self::basesDeSucursales($resultado);
		if (!$s) return null;
		ksort($s);
		return reset($s);
	}

	/**
	 * Base de una sucursal: la suya en con_sucursal o, si no la informa, la principal del cliente. null si el cliente no
	 * informa con_sucursal (una sola base: no hay nada que elegir).
	 */
	public static function baseDeSucursal($resultado, $idSucursal)
	{
		$bases = self::basesDeSucursales($resultado);
		if (!$bases) return null;
		return isset($bases[(int)$idSucursal]) ? $bases[(int)$idSucursal] : self::basePrincipal($resultado);
	}

	/** ¿La sucursal es del cliente? (está en listasucursales o en con_sucursal) */
	public static function sucursalDelCliente($resultado, $idSucursal)
	{
		$idSucursal = (int)$idSucursal;
		if ($idSucursal <= 0) return false;
		if (isset(self::basesDeSucursales($resultado)[$idSucursal])) return true;
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['listasucursales']) && is_array($b['listasucursales'])) ? $b['listasucursales'] : array() as $x) {
				if (is_array($x) && (int)($x['id_sucursal_cliente'] ?? ($x['id_sucursal'] ?? 0)) === $idSucursal) return true;
			}
		}
		return false;
	}

	/** ¿Mismo servidor y misma base? (sin distinguir mayúsculas) */
	public static function mismaBase($a, $b)
	{
		return is_array($a) && is_array($b)
			&& strtolower(trim((string)($a['srv'] ?? ''))) === strtolower(trim((string)($b['srv'] ?? '')))
			&& strtolower(trim((string)($a['bd'] ?? ''))) === strtolower(trim((string)($b['bd'] ?? '')));
	}

	/** La sucursal tiene base propia, se entró a esa base y no es la principal: su id. Si no, 0 (nombre de siempre). */
	public static function sucursalConBasePropia($resultado, $idSucursal, $actual)
	{
		$idSucursal = (int)$idSucursal;
		$bases = self::basesDeSucursales($resultado);
		if ($idSucursal <= 0 || !isset($bases[$idSucursal]) || !self::mismaBase($bases[$idSucursal], $actual)) return 0;
		$principal = self::basePrincipal($resultado);
		return ($principal && !self::mismaBase($principal, $actual)) ? $idSucursal : 0;
	}

	/** Sucursales del cliente (listasucursales) cuya base (con_sucursal o, sin ella, la principal) es otra que $actual: [{id, nombre}]. */
	public static function sucursalesEnOtraBase($resultado, $actual)
	{
		$bases = self::basesDeSucursales($resultado);
		$lista = array();
		if (!$bases) return $lista;
		foreach (self::bloques($resultado) as $b) {
			foreach ((isset($b['listasucursales']) && is_array($b['listasucursales'])) ? $b['listasucursales'] : array() as $x) {
				$id = is_array($x) ? (int)($x['id_sucursal_cliente'] ?? ($x['id_sucursal'] ?? 0)) : 0;
				if ($id <= 0 || isset($lista[$id])) continue;
				$base = self::baseDeSucursal($resultado, $id);
				if (!$base || self::mismaBase($base, $actual)) continue;
				if (array_key_exists('vigente', $x) && in_array($x['vigente'], array(false, 0, '0', 'f', 'false'), true)) continue;
				$nombre = trim((string)($x['nombre_sucursal'] ?? ''));
				$lista[$id] = array('id' => $id, 'nombre' => $nombre !== '' ? $nombre : 'Sucursal ' . $id);
			}
		}
		return array_values($lista);
	}

	/**
	 * Cajas de lista_cajas_autorizadas (validarCliente) para este sistema, como las sincroniza mipdv_web
	 * (Login::_syncControlCajaRow): una fila sin id_software se toma como de este sistema; con otro id_software se descarta.
	 * @return array [{id_control_caja, id_sucursal, caja_n, nombre_caja, terminal, vigente, caja_administrador, id_software}]
	 */
	public function cajasAutorizadas($resultado, $idSoftware)
	{
		$verdad = function ($v) { return in_array($v, array(1, '1', 't', 'true', true), true); };
		$cajas = array();
		$bloques = isset($resultado['lista_cajas_autorizadas']) ? array($resultado) : (array)$resultado;
		foreach ($bloques as $b) {
			if (!is_array($b) || !isset($b['lista_cajas_autorizadas']) || !is_array($b['lista_cajas_autorizadas'])) continue;
			foreach ($b['lista_cajas_autorizadas'] as $c) {
				if (!is_array($c) || (int)($c['id_control_caja'] ?? 0) <= 0) continue;
				$soft = (isset($c['id_software']) && $c['id_software'] !== '' && $c['id_software'] !== null) ? (int)$c['id_software'] : (int)$idSoftware;
				if ($soft !== (int)$idSoftware) continue;
				$id = (int)$c['id_control_caja'];
				$cajas[$id] = array(
					'id_control_caja' => $id,
					'id_sucursal' => (int)($c['id_sucursal'] ?? 0),
					'caja_n' => (int)($c['caja_n'] ?? 0),
					'nombre_caja' => trim((string)($c['nombre_caja'] ?? '')),
					'terminal' => trim((string)($c['nombre_terminal'] ?? '')),
					'vigente' => $verdad($c['vigente'] ?? false),
					'caja_administrador' => $verdad($c['caja_administrador'] ?? false),
					'id_software' => $soft,
				);
			}
		}
		return array_values($cajas);
	}

	/**
	 * Datos de una empresa en la intranet (validarCliente con su RUT), para Configuraciones > Datos de la Empresa
	 * (11-11-2026). No toca la sesión ni la conexión. Pide omitir_sensibles: no se necesitan los datos de respaldo.
	 * @param string $rut  RUT con o sin puntos ("76.123.456-7").
	 * @return array ok, motivo ('' | sin_credenciales_validar_cliente | validar_cliente_sin_respuesta | cliente_no_existe),
	 *               cliente (primer elemento de la respuesta: id_cliente_intranet, nombre, giro, listasucursales, con_sucursal...)
	 */
	public function consultarCliente($rut, $idSucursal, $idSoftware, $abreviatura, $timeout = 25)
	{
		$salida = array('ok' => false, 'motivo' => '', 'cliente' => null);
		$user = (string)$this->CI->config->item('validar_cliente_user');
		$pass = (string)$this->CI->config->item('validar_cliente_pass');
		if ($user === '' || $pass === '') {
			$salida['motivo'] = 'sin_credenciales_validar_cliente';
			return $salida;
		}
		$abreviatura = trim((string)$abreviatura);
		$params = http_build_query(array(
			'user' => $user,
			'pass' => $pass,
			'id' => (string)$rut,
			'ns' => $abreviatura !== '' ? $abreviatura : 'RESTO',
			'isis' => '',
			'id_sucursal' => (int)$idSucursal,
			'id_software' => (int)$idSoftware,
			'omitir_sensibles' => 1,
		));
		$this->CI->load->library('ValidarClienteApi');
		$vc = $this->CI->validarclienteapi->post($params, (int)$timeout, 'ConexionesTenant::consultarCliente');
		$resultado = json_decode((string)$vc['body'], true);
		if (!is_array($resultado) || !$resultado) {
			$salida['motivo'] = 'validar_cliente_sin_respuesta';
			return $salida;
		}
		$cliente = isset($resultado[0]) && is_array($resultado[0]) ? $resultado[0] : $resultado;
		if ((int)($cliente['id_cliente_intranet'] ?? 0) <= 0) {
			$salida['motivo'] = 'cliente_no_existe';
			return $salida;
		}
		$salida['ok'] = true;
		$salida['cliente'] = $cliente;
		return $salida;
	}

	/**
	 * Bases de datos (servidor + base) de cada sucursal de la respuesta de validarCliente (con_sucursal), ya decodificadas.
	 * @return array id_sucursal => [[srv, bd], ...]  (sucursal sin datos = no aparece)
	 */
	public function basesPorSucursal($cliente)
	{
		$res = array();
		if (!is_array($cliente) || !isset($cliente['con_sucursal']) || !is_array($cliente['con_sucursal'])) return $res;
		foreach ($cliente['con_sucursal'] as $k) {
			if (!is_array($k)) continue;
			$srv = $this->_normalizeConnectionValue($k['srv'] ?? '');
			$bd = $this->_normalizeConnectionValue($k['name'] ?? '');
			if ($srv === '' || $bd === '') continue;
			$res[(int)($k['id_sucursal'] ?? 0)][] = array($srv, $bd);
		}
		return $res;
	}

	private function _extractConnectionPayload($resultado)
	{
		$bdRaw = '';
		$srvRaw = '';
		if (is_array($resultado)) {
			if (isset($resultado['con']) && is_array($resultado['con'])) {
				foreach ($resultado['con'] as $k) {
					if (isset($k['name']) && isset($k['srv'])) {
						$bdRaw = (string)$k['name'];
						$srvRaw = (string)$k['srv'];
					}
				}
			} else {
				foreach ($resultado as $v) {
					if (!is_array($v) || !isset($v['con']) || !is_array($v['con'])) continue;
					foreach ($v['con'] as $k) {
						if (isset($k['name']) && isset($k['srv'])) {
							$bdRaw = (string)$k['name'];
							$srvRaw = (string)$k['srv'];
						}
					}
				}
			}
		}
		return array($bdRaw, $srvRaw);
	}

	private function _normalizeConnectionValue($value)
	{
		$value = trim((string)$value);
		if ($value === '') {
			return '';
		}
		$decoded = base64_decode($value, true);
		if ($decoded !== false) {
			$decoded = trim((string)$decoded);
			if ($decoded !== '') {
				return $decoded;
			}
		}
		return $value;
	}

	/* `con` agrupa por cliente y no dice qué base es de cada sucursal;
	   `con_sucursal` ([{id_sucursal,name,srv}]) sí. Si no trae la sucursal pedida
	   se usa `con`, igual que mipdv_web. */
	private function _extractConnectionPayloadSucursal($resultado, $idSucursal)
	{
		$idSucursal = (int)$idSucursal;
		if ($idSucursal <= 0 || !is_array($resultado)) {
			return array('', '');
		}
		$bloques = isset($resultado['con_sucursal']) ? array($resultado) : $resultado;
		foreach ($bloques as $v) {
			if (!is_array($v) || !isset($v['con_sucursal']) || !is_array($v['con_sucursal'])) continue;
			foreach ($v['con_sucursal'] as $k) {
				if (!is_array($k) || (int)($k['id_sucursal'] ?? 0) !== $idSucursal) continue;
				$bd = trim((string)($k['name'] ?? ''));
				$srv = trim((string)($k['srv'] ?? ''));
				if ($bd !== '' && $srv !== '') {
					return array($bd, $srv);
				}
			}
		}
		return array('', '');
	}

	private function _resolveConnectionPair($resultado, $idSucursalPreferida = 0)
	{
		$origen = 'con';
		list($bdRaw, $srvRaw) = $this->_extractConnectionPayloadSucursal($resultado, $idSucursalPreferida);
		if ($bdRaw !== '' && $srvRaw !== '') {
			$origen = 'con_sucursal';
		} else {
			list($bdRaw, $srvRaw) = $this->_extractConnectionPayload($resultado);
		}
		return array(
			'bd_name' => $this->_normalizeConnectionValue($bdRaw),
			'db_server' => $this->_normalizeConnectionValue($srvRaw),
			'origen' => $origen,
		);
	}

	// ======================================================================
	// 2) Conectar
	// ======================================================================

	/** El servidor está en el diccionario de DbManager y el nombre de base es razonable. */
	public function esValida($dbServer, $bdName)
	{
		$dbServer = trim((string)$dbServer);
		$bdName = trim((string)$bdName);
		return $dbServer !== '' && $bdName !== ''
			&& preg_match('/^[A-Za-z0-9_.\-]+$/', $bdName)
			&& $this->CI->dbmanager->serverExists($dbServer);
	}

	/**
	 * @param array $overrides ej. array('db_debug' => FALSE) para la app móvil / agente.
	 * @return CI_DB_query_builder|null
	 */
	public function conectar($dbServer, $bdName, array $overrides = array())
	{
		if (!$this->esValida($dbServer, $bdName)) {
			log_message('error', sprintf('[CONEXIONES] conexión no válida o servidor fuera del diccionario: srv="%s" bd="%s"', (string)$dbServer, (string)$bdName));
			return null;
		}
		return $this->CI->dbmanager->get(trim((string)$dbServer), trim((string)$bdName), $overrides);
	}

	/** Para lo que no tiene sesión web: agente de impresión y app móvil. */
	public function conectarPorNombre($nombreConexion, array $overrides = array())
	{
		$par = $this->buscar($nombreConexion);
		if ($par === null) {
			log_message('error', '[CONEXIONES] "' . (string)$nombreConexion . '" no está en el diccionario local: nadie de esa empresa ha iniciado sesión desde el cambio.');
			return null;
		}
		return $this->conectar($par['srv'], $par['bd'], $overrides);
	}

	/**
	 * 04-12-2026: ¿se puede entrar a la base de la empresa? Abre una conexión aparte, sin la página de error de CI3
	 * ("No se pudo completar la operación"), revisa que se pueda leer la tabla usuario y la cierra.
	 * El login la llama antes de usar la base: si falla, muestra el motivo en views/login/error_ingreso.php.
	 *
	 * @return array ok (bool), motivo (clave de textoMotivoBase()), detalle (aviso de PostgreSQL: solo para el log)
	 */
	public function probarBase($dbServer, $bdName)
	{
		if (!$this->esValida($dbServer, $bdName)) {
			return array('ok' => false, 'motivo' => 'servidor_desconocido',
				'detalle' => sprintf('servidor "%s" fuera del diccionario o base "%s" no válida', (string)$dbServer, (string)$bdName));
		}
		$detalle = '';
		$db = $this->CI->dbmanager->conectarSinError(trim((string)$dbServer), trim((string)$bdName), $detalle);
		if (!$db) {
			return array('ok' => false, 'motivo' => self::motivoConexion($detalle), 'detalle' => $detalle);
		}
		$res = array('ok' => true, 'motivo' => '', 'detalle' => '');
		// El aviso de pg_query() (ej. permission denied) no sale por pantalla: el motivo se toma de $db->error()
		set_error_handler(function () { return true; }, E_WARNING);
		try {
			$q = $db->query("SELECT to_regclass('public.usuario') IS NOT NULL AS hay");
			$fila = $q ? $q->row() : null;
			if (!$fila) {
				$e = $db->error();
				$res = array('ok' => false, 'motivo' => 'consulta', 'detalle' => is_array($e) ? (string)($e['message'] ?? '') : '');
			} elseif ($fila->hay !== 't' && $fila->hay !== true) {
				$res = array('ok' => false, 'motivo' => 'sin_tabla_usuario', 'detalle' => 'la base no tiene la tabla public.usuario');
			} elseif (!$db->query('SELECT 1 FROM usuario LIMIT 1')) {
				$e = $db->error();
				$msg = is_array($e) ? (string)($e['message'] ?? '') : '';
				$res = array('ok' => false, 'motivo' => stripos($msg, 'permission denied') !== false ? 'sin_permiso' : 'consulta', 'detalle' => $msg);
			}
		} catch (Throwable $e) {
			$res = array('ok' => false, 'motivo' => 'consulta', 'detalle' => $e->getMessage());
		} finally {
			restore_error_handler();
		}
		$db->close();
		return $res;
	}

	/** Clasifica el aviso de pg_connect() para explicarlo en pantalla (el texto completo queda en el log). */
	public static function motivoConexion($detalle)
	{
		$d = (string)$detalle;
		$reglas = array(
			'sin_extension' => '/undefined function pg_connect/i',
			'servidor_sin_configurar' => '/servidor sin datos de conexion/i',
			'credenciales' => '/password authentication failed|no password supplied|authentication failed|role "[^"]*" does not exist/i',
			'base_inexistente' => '/database "[^"]*" does not exist/i',
			'acceso_denegado' => '/pg_hba\.conf|no pg_hba/i',
			'saturado' => '/too many connections|remaining connection slots/i',
			'servidor_no_encontrado' => '/could not translate host name|Name or service not known|nodename nor servname|Temporary failure in name resolution/i',
			'sin_respuesta' => '/Connection refused|timeout expired|timed out|No route to host|Network is unreachable|could not connect|server closed the connection|Connection reset/i',
		);
		foreach ($reglas as $motivo => $patron) {
			if (preg_match($patron, $d)) return $motivo;
		}
		return 'otro';
	}

	/**
	 * Texto para la persona que intenta entrar: [título, qué hacer, ¿sirve reintentar?].
	 * Sin datos del servidor (como error_db.php en producción): eso queda en el log con la referencia.
	 */
	public static function textoMotivoBase($motivo)
	{
		$avisar = 'Es un problema de configuración del sistema, no de tu usuario ni de tu contraseña. Avísale a Datamaule con la referencia de abajo.';
		$textos = array(
			'sin_respuesta' => array('El servidor de base de datos de tu empresa no respondió.',
				'Puede ser un corte momentáneo. Espera un minuto y vuelve a intentarlo; si se repite, avísale a Datamaule con la referencia de abajo.', true),
			'saturado' => array('El servidor de base de datos de tu empresa está con demasiadas conexiones en este momento.',
				'Espera un minuto y vuelve a intentarlo; si se repite, avísale a Datamaule con la referencia de abajo.', true),
			'servidor_no_encontrado' => array('No se encontró el servidor de base de datos de tu empresa.', $avisar, false),
			'credenciales' => array('El servidor de base de datos rechazó la conexión del sistema (usuario o clave de la base).', $avisar, false),
			'acceso_denegado' => array('El servidor de base de datos no acepta conexiones desde este sistema.', $avisar, false),
			'base_inexistente' => array('La base de datos registrada para tu empresa no existe en el servidor.', $avisar, false),
			'sin_tabla_usuario' => array('La base de datos registrada para tu empresa no tiene la tabla de usuarios de DataRestoWeb.', $avisar, false),
			'sin_permiso' => array('El sistema no tiene permiso para leer los usuarios en la base de datos de tu empresa.', $avisar, false),
			'consulta' => array('No se pudieron leer los usuarios en la base de datos de tu empresa.', $avisar, false),
			'servidor_desconocido' => array('El servidor de base de datos de tu empresa no está configurado en este sistema.', $avisar, false),
			'servidor_sin_configurar' => array('Faltan los datos de conexión al servidor de base de datos de tu empresa en este sistema.', $avisar, false),
			'sin_extension' => array('Al servidor web le falta el soporte de PostgreSQL.', $avisar, false),
		);
		return isset($textos[$motivo]) ? $textos[$motivo]
			: array('No se pudo abrir la base de datos de tu empresa.', 'Vuelve a intentarlo; si se repite, avísale a Datamaule con la referencia de abajo.', true);
	}

	// ======================================================================
	// 3) Diccionario local nombre_conexion -> {srv, bd}
	// ======================================================================

	private function _archivo()
	{
		return APPPATH . 'cache/conexiones_tenant.php';
	}

	private function _leer()
	{
		if ($this->diccionario !== null) {
			return $this->diccionario;
		}
		$this->diccionario = array();
		$f = $this->_archivo();
		if (is_file($f)) {
			$datos = @include $f;
			if (is_array($datos)) {
				$this->diccionario = $datos;
			}
		}
		return $this->diccionario;
	}

	/** Solo durante esta petición (no escribe el archivo). */
	public function recordar($nombreConexion, $dbServer, $bdName)
	{
		$nombreConexion = trim((string)$nombreConexion);
		if ($nombreConexion !== '' && $this->esValida($dbServer, $bdName)) {
			$this->memoria[$nombreConexion] = array('srv' => trim((string)$dbServer), 'bd' => trim((string)$bdName));
		}
	}

	/** @return array|null ['srv' => ..., 'bd' => ...] */
	public function buscar($nombreConexion)
	{
		$nombreConexion = trim((string)$nombreConexion);
		if ($nombreConexion === '') {
			return null;
		}
		if (isset($this->memoria[$nombreConexion])) {
			return $this->memoria[$nombreConexion];
		}
		$dic = $this->_leer();
		if (isset($dic[$nombreConexion]['srv'], $dic[$nombreConexion]['bd'])) {
			return array('srv' => (string)$dic[$nombreConexion]['srv'], 'bd' => (string)$dic[$nombreConexion]['bd']);
		}
		return null;
	}

	/** Todo el diccionario local: nombre_conexion => ['srv' => ..., 'bd' => ...]. Lo recorre el comando de despliegue. */
	public function todas()
	{
		return $this->_leer();
	}

	/** Guarda (o actualiza) la conexión de una empresa. Se llama en cada login. */
	public function guardar($nombreConexion, $dbServer, $bdName)
	{
		$nombreConexion = trim((string)$nombreConexion);
		if ($nombreConexion === '' || !$this->esValida($dbServer, $bdName)) {
			return false;
		}
		$nuevo = array('srv' => trim((string)$dbServer), 'bd' => trim((string)$bdName));
		$this->memoria[$nombreConexion] = $nuevo;

		$f = $this->_archivo();
		$fp = @fopen($f . '.lock', 'c');
		if ($fp) {
			@flock($fp, LOCK_EX);
		}
		try {
			$this->diccionario = null;   // releer bajo el bloqueo: otro login pudo escribir
			$dic = $this->_leer();
			$actual = isset($dic[$nombreConexion]) ? $dic[$nombreConexion] : null;
			if (is_array($actual) && ($actual['srv'] ?? '') === $nuevo['srv'] && ($actual['bd'] ?? '') === $nuevo['bd']) {
				return true;   // sin cambios: no se reescribe
			}
			// v1.96.0: el mismo nombre pasa a otra base. Normal si la empresa se cambió de servidor; si no, son dos bases del mismo
			// RUT pisándose (el agente de impresión, los garzones y la app de ese nombre irían a la última base que entró)
			if (is_array($actual)) {
				self::bitacoraSucursal('conexion_cambia_de_base', array('nombre_conexion' => $nombreConexion,
					'antes' => self::textoBase($actual), 'ahora' => self::textoBase($nuevo),
					'detalle' => 'Si esta empresa no se cambió de servidor, son dos bases con el mismo nombre de conexión'), true);
			}
			$dic[$nombreConexion] = $nuevo + array('actualizado' => date('Y-m-d H:i:s'));
			ksort($dic);
			$php = "<?php\n// Generado por ConexionesTenant (diccionario nombre_conexion -> servidor/base). No editar a mano.\n"
				. "defined('BASEPATH') or exit('No direct script access allowed');\nreturn " . var_export($dic, true) . ";\n";
			$tmp = $f . '.' . getmypid() . '.tmp';
			if (@file_put_contents($tmp, $php) === false || !@rename($tmp, $f)) {
				@unlink($tmp);
				log_message('error', '[CONEXIONES] No se pudo escribir ' . $f);
				return false;
			}
			if (function_exists('opcache_invalidate')) {
				@opcache_invalidate($f, true);
			}
			$this->diccionario = $dic;
			return true;
		} finally {
			if ($fp) {
				@flock($fp, LOCK_UN);
				@fclose($fp);
			}
		}
	}
}
