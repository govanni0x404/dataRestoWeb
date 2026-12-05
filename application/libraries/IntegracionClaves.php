<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026 (fase 1 de la integración con el tótem y el monitor de cocina): claves de los sistemas vinculados y
 * vinculación por código. Tablas: migración 20261204030000_integracion_web.
 *
 * Clave de un sistema vinculado: rwi_<id>_<localizador>_<firma>_<secreto>
 *   - id: integracion_web.id_integracion.
 *   - localizador: hex de "<servidor>|<base>" (clave del diccionario de conexiones y nombre de la base). Sirve para abrir
 *     la base correcta sin recorrer las demás: appRestoWeb no tiene una base central.
 *   - firma: 16 hex de HMAC-SHA256(RESTO_INTEGRACION_SECRET, "loc|<id>|<localizador>"). Nadie arma un localizador a mano.
 *   - secreto: 48 hex aleatorios. La base guarda solo HMAC-SHA256(RESTO_INTEGRACION_SECRET, secreto) y lo compara en
 *     tiempo constante. La clave completa se entrega una sola vez, al canjear el código.
 *
 * Código de vinculación: 6 caracteres (sin O, 0, I ni 1), vale 10 minutos y un solo uso. Queda en codigo_vinculo_web y,
 * para encontrar la base al canjearlo sin sesión, en application/cache/vinculos_pendientes.php (código => servidor, base,
 * vence), que se escribe con candado igual que el diccionario de conexiones.
 *
 * Variables de entorno (las completa Carlos; nunca van en el código):
 *   RESTO_INTEGRACION_SECRET  mínimo 32 caracteres. Sin ella no se crean códigos ni se aceptan claves.
 *   RESTO_INTEGRACION_KEY     64 hexadecimales. Cifra la clave de retorno que entrega el otro sistema (opcional en la fase 1).
 */
class IntegracionClaves
{
	const VIGENCIA_CODIGO = 600;
	const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	const TIPOS = array('totem' => 'Tótem');
	const ALCANCES = array('totem' => 'catalogo,pedidos');
	const USO_CADA = 60;
	const MAX_INTENTOS_CODIGO = 20;

	/** @var CI_Controller */
	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->load->library('ConexionesTenant');
	}

	/** Secreto del servidor (RESTO_INTEGRACION_SECRET), o null si falta o es corto. */
	public function secreto()
	{
		$s = function_exists('_resto_env_raw') ? (string)_resto_env_raw('RESTO_INTEGRACION_SECRET', '') : (string)getenv('RESTO_INTEGRACION_SECRET');
		return strlen($s) >= 32 ? $s : null;
	}

	/** ¿Corrió la migración 20261204030000 en esta base? Lectura del catálogo, sin locks. */
	public function tablas($db)
	{
		$q = $db->query("SELECT (to_regclass('public.integracion_web') IS NOT NULL AND to_regclass('public.codigo_vinculo_web') IS NOT NULL) AS ok");
		$r = $q ? $q->row() : null;
		return $r && ($r->ok === 't' || $r->ok === true);
	}

	// ======================================================================
	// Código de vinculación (Herramientas > Integraciones, con sesión)
	// ======================================================================

	/**
	 * Crea un código para vincular un equipo de la sucursal elegida.
	 * @return array codigo, vence (Unix), segundos
	 */
	public function crearCodigo($db, $srv, $bd, $tipo, $idSucursal, $nombre, $idUsuario)
	{
		if ($this->secreto() === null) {
			throw new Exception('Falta configurar RESTO_INTEGRACION_SECRET en el servidor (mínimo 32 caracteres). Avísale a Datamaule.', 503);
		}
		if (!isset(self::TIPOS[$tipo])) throw new Exception('Tipo de integración no válido', 400);
		if (!$this->tablas($db)) throw new Exception('Falta actualizar la base (migración de integraciones). Recarga la página en un momento.', 409);
		if (!$this->CI->conexionestenant->esValida($srv, $bd)) throw new Exception('No se encontró la base de la empresa en la sesión. Vuelve a ingresar.', 409);
		$nombre = $this->texto($nombre, 80);
		if ($nombre === '') throw new Exception('Escribe un nombre para reconocer el equipo (por ejemplo, Tótem 1)', 400);

		$vence = time() + self::VIGENCIA_CODIGO;
		$codigo = null;
		$this->conPendientes(function ($pend) use ($db, $srv, $bd, $tipo, $idSucursal, $nombre, $idUsuario, $vence, &$codigo) {
			for ($i = 0; $i < self::MAX_INTENTOS_CODIGO && $codigo === null; $i++) {
				$c = $this->codigoAlAzar();
				if (isset($pend[$c])) continue;
				$ok = $db->query('INSERT INTO codigo_vinculo_web (codigo, tipo, id_sucursal_intranet, nombre, vence, creado_por)
					VALUES (?, ?, ?, ?, to_timestamp(?), ?) ON CONFLICT (codigo) DO NOTHING',
					array($c, $tipo, (int)$idSucursal, $nombre, $vence, (int)$idUsuario));
				if ($ok && $db->affected_rows() === 1) {
					$codigo = $c;
					$pend[$c] = array('srv' => (string)$srv, 'bd' => (string)$bd, 'vence' => $vence, 'tipo' => $tipo);
				}
			}
			return $pend;
		});
		if ($codigo === null) throw new Exception('No se pudo generar el código. Inténtalo de nuevo.', 500);
		return array('codigo' => $codigo, 'vence' => $vence, 'segundos' => self::VIGENCIA_CODIGO);
	}

	/** Anula los códigos aún sin usar de esta base (botón "Anular código"). */
	public function anularCodigo($db, $codigo)
	{
		$codigo = $this->normalizarCodigo($codigo);
		if ($codigo === '') return 0;
		$db->query('UPDATE codigo_vinculo_web SET vence = now() WHERE codigo = ? AND usado IS NULL AND vence > now()', array($codigo));
		$n = $db->affected_rows();
		$this->conPendientes(function ($pend) use ($codigo) { unset($pend[$codigo]); return $pend; });
		return $n;
	}

	// ======================================================================
	// Canje del código (ApiTotem/vincular, sin sesión)
	// ======================================================================

	/**
	 * Canjea un código y crea la integración. Devuelve la clave completa: es la única vez que se entrega.
	 * @param array $retorno url (API del otro sistema) y clave (para avisarle cambios); opcionales
	 * @return array clave, integracion (id, tipo, nombre, id_sucursal_intranet)
	 */
	public function canjear($codigo, $tipo, $ip, array $retorno = array())
	{
		$secreto = $this->secreto();
		if ($secreto === null) throw new Exception('La vinculación no está disponible en este servidor (falta configurarla). Avísale a Datamaule.', 503);
		$conteo = 'vinculo|' . (string)$ip;
		$this->CI->load->library('Limite_intentos');
		$this->CI->limite_intentos->revisar($conteo);

		$codigo = $this->normalizarCodigo($codigo);
		$pend = $codigo !== '' ? $this->conPendientes() : array();
		$p = isset($pend[$codigo]) ? $pend[$codigo] : null;
		if (!$p || (int)$p['vence'] < time() || (string)$p['tipo'] !== (string)$tipo) {
			$this->CI->limite_intentos->fallo($conteo);
			throw new Exception('Código inválido, vencido o ya usado. Genera otro en Herramientas > Integraciones.', 404);
		}

		$urlRetorno = $this->texto(isset($retorno['url']) ? $retorno['url'] : '', 300);
		if ($urlRetorno !== '' && !preg_match('#^https?://[^\s]+$#i', $urlRetorno)) throw new Exception('La dirección de retorno no es válida', 422);
		$claveRetorno = isset($retorno['clave']) && is_scalar($retorno['clave']) ? trim((string)$retorno['clave']) : '';
		$cifrada = null;
		if ($claveRetorno !== '') {
			$cifrada = $this->cifrar($claveRetorno);
			if ($cifrada === false) throw new Exception('La vinculación no está disponible en este servidor (falta RESTO_INTEGRACION_KEY). Avísale a Datamaule.', 503);
		}

		$db = $this->CI->conexionestenant->conectar($p['srv'], $p['bd'], array('db_debug' => FALSE));
		if (!$db || empty($db->conn_id)) throw new Exception('No se pudo abrir la base de la empresa. Inténtalo en un momento.', 503);
		if (!$this->tablas($db)) throw new Exception('La base de la empresa no está actualizada (migración de integraciones).', 409);

		$secretoClave = bin2hex(random_bytes(24));
		$db->trans_begin();
		try {
			$c = $db->query("SELECT codigo, tipo, id_sucursal_intranet, nombre, creado_por, (vence > now()) AS vigente, (usado IS NOT NULL) AS usado
				FROM codigo_vinculo_web WHERE codigo = ? FOR UPDATE", array($codigo));
			$c = $c ? $c->row() : null;
			if (!$c || $this->bool($c->usado) || !$this->bool($c->vigente) || (string)$c->tipo !== (string)$tipo) {
				$db->trans_rollback();
				$this->CI->limite_intentos->fallo($conteo);
				throw new Exception('Código inválido, vencido o ya usado. Genera otro en Herramientas > Integraciones.', 404);
			}
			$q = $db->query('INSERT INTO integracion_web (tipo, nombre, id_sucursal_intranet, clave_hash, clave_ultimos4, alcances,
					url_retorno, clave_retorno_cifrada, ultima_ip, creado_por)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id_integracion',
				array((string)$c->tipo, (string)$c->nombre, (int)$c->id_sucursal_intranet, $this->hashSecreto($secretoClave, $secreto),
					substr($secretoClave, -4), self::ALCANCES[$tipo], $urlRetorno, $cifrada, $this->texto($ip, 64), (int)$c->creado_por));
			$fila = $q ? $q->row() : null;
			if (!$fila) throw new Exception('No se pudo registrar la integración', 500);
			$id = (int)$fila->id_integracion;
			if (!$db->query('UPDATE codigo_vinculo_web SET usado = now(), id_integracion = ? WHERE codigo = ?', array($id, $codigo))) {
				throw new Exception('No se pudo marcar el código como usado', 500);
			}
			$db->trans_commit();
		} catch (Throwable $e) {
			$db->trans_rollback();   // sin transacción abierta no hace nada
			if ($e instanceof Exception && $e->getCode() >= 400 && $e->getCode() < 500) throw $e;
			$err = $db->error();
			log_message('error', '[INTEGRACION][canjear] ' . $e->getMessage() . (is_array($err) && !empty($err['message']) ? ' | ' . $err['message'] : ''));
			throw new Exception('No se pudo completar la vinculación. Inténtalo de nuevo.', 500);
		}
		$this->conPendientes(function ($pend) use ($codigo) { unset($pend[$codigo]); return $pend; });
		$this->CI->limite_intentos->exito($conteo);
		log_message('info', sprintf('[INTEGRACION] vinculada id=%d tipo=%s srv="%s" bd="%s" ip=%s', $id, $tipo, $p['srv'], $p['bd'], $ip));
		return array(
			'clave' => $this->armarClave($id, $p['srv'], $p['bd'], $secretoClave, $secreto),
			'integracion' => array('id' => $id, 'tipo' => (string)$c->tipo, 'nombre' => (string)$c->nombre,
				'id_sucursal_intranet' => (int)$c->id_sucursal_intranet),
		);
	}

	// ======================================================================
	// Autenticación de cada llamada (ApiTotem y las que vengan)
	// ======================================================================

	/**
	 * Valida la clave y abre la base de la empresa (db_debug FALSE).
	 * @return array db, srv, bd, integracion (fila de integracion_web)
	 * @throws Exception 401 clave inválida o revocada, 403 sin alcance, 409 base sin migrar, 503 sin configurar o sin base
	 */
	public function autenticar($clave, $tipo, $alcance, $ip)
	{
		$secreto = $this->secreto();
		if ($secreto === null) throw new Exception('La integración no está disponible en este servidor (falta configurarla).', 503);
		// El conteo de fallos va por IP y por integración: un mismo servidor de TotemOne atiende a muchas empresas desde una
		// IP, y una clave revocada de una no debe bloquear a las demás.
		$m = array();
		$formato = is_string($clave) && preg_match('/^rwi_(\d{1,9})_([0-9a-f]{6,400})_([0-9a-f]{16})_([0-9a-f]{48})$/', trim($clave), $m)
			&& strlen($m[2]) % 2 === 0;
		$id = $formato ? (int)$m[1] : 0;
		$conteo = 'integracion|' . (string)$ip . '|' . $id;
		$this->CI->load->library('Limite_intentos');
		$this->CI->limite_intentos->revisar($conteo);
		$invalida = function ($motivo) use ($conteo, $ip, $id) {
			$this->CI->limite_intentos->fallo($conteo);
			log_message('error', '[INTEGRACION] clave rechazada (' . $motivo . ') id=' . $id . ' ip=' . $ip);
			return new Exception('Clave de integración inválida o revocada', 401);
		};
		if (!$formato) throw $invalida('formato');
		$loc = $m[2];
		if (!hash_equals($this->firma($id, $loc, $secreto), $m[3])) throw $invalida('firma');
		$par = explode('|', (string)hex2bin($loc), 2);
		if (count($par) !== 2 || !$this->CI->conexionestenant->esValida($par[0], $par[1])) throw $invalida('localizador');

		$db = $this->CI->conexionestenant->conectar($par[0], $par[1], array('db_debug' => FALSE));
		if (!$db || empty($db->conn_id)) {
			log_message('error', sprintf('[INTEGRACION] sin conexión a srv="%s" bd="%s"', $par[0], $par[1]));
			throw new Exception('No se pudo abrir la base de la empresa. Inténtalo en un momento.', 503);
		}
		if (!$this->tablas($db)) throw new Exception('La base de la empresa no está actualizada (migración de integraciones).', 409);
		$q = $db->query('SELECT * FROM integracion_web WHERE id_integracion = ?', array($id));
		$fila = $q ? $q->row() : null;
		if (!$fila || !hash_equals((string)$fila->clave_hash, $this->hashSecreto($m[4], $secreto))) throw $invalida('secreto');
		if (!$this->bool($fila->activo) || $fila->revocado !== null || (string)$fila->tipo !== (string)$tipo) throw $invalida('revocada o de otro tipo');
		$alcances = array_filter(array_map('trim', explode(',', (string)$fila->alcances)));
		if ($alcance !== '' && !in_array($alcance, $alcances, true)) throw new Exception('La clave no tiene permiso para esta operación', 403);
		$this->CI->limite_intentos->exito($conteo);
		$db->query("UPDATE integracion_web SET ultimo_uso = now(), ultima_ip = ? WHERE id_integracion = ?
			AND (ultimo_uso IS NULL OR ultimo_uso < now() - interval '" . (int)self::USO_CADA . " seconds')", array($this->texto($ip, 64), $id));
		unset($fila->clave_hash, $fila->clave_retorno_cifrada);
		return array('db' => $db, 'srv' => $par[0], 'bd' => $par[1], 'integracion' => $fila);
	}

	// ======================================================================
	// Pantalla: listar y revocar
	// ======================================================================

	/** Integraciones y códigos vigentes sin usar. Nunca las claves. */
	public function listar($db)
	{
		if (!$this->tablas($db)) return array('integraciones' => array(), 'codigos' => array());
		$ints = array();
		foreach ($db->query("SELECT i.id_integracion, i.tipo, i.nombre, i.id_sucursal_intranet, i.clave_ultimos4, i.url_retorno,
				(i.clave_retorno_cifrada IS NOT NULL) AS con_retorno, i.activo, i.ultima_ip,
				to_char(i.ultimo_uso AT TIME ZONE 'America/Santiago', 'DD-MM-YYYY HH24:MI') AS ultimo_uso,
				to_char(i.creado AT TIME ZONE 'America/Santiago', 'DD-MM-YYYY HH24:MI') AS creado,
				to_char(i.revocado AT TIME ZONE 'America/Santiago', 'DD-MM-YYYY HH24:MI') AS revocado, COALESCE(u.nombre_usuario, '') AS creado_por
			FROM integracion_web i LEFT JOIN usuario u ON u.id_usuario = i.creado_por
			ORDER BY i.activo DESC, i.id_integracion DESC LIMIT 200")->result() as $r) {
			$ints[] = array('id' => (int)$r->id_integracion, 'tipo' => (string)$r->tipo,
				'tipo_nombre' => isset(self::TIPOS[$r->tipo]) ? self::TIPOS[$r->tipo] : (string)$r->tipo, 'nombre' => (string)$r->nombre,
				'id_sucursal' => (int)$r->id_sucursal_intranet, 'clave' => 'rwi_' . (int)$r->id_integracion . '_…' . (string)$r->clave_ultimos4,
				'retorno' => (string)$r->url_retorno, 'con_retorno' => $this->bool($r->con_retorno), 'activo' => $this->bool($r->activo),
				'ultimo_uso' => (string)$r->ultimo_uso, 'ultima_ip' => (string)$r->ultima_ip, 'creado' => (string)$r->creado,
				'creado_por' => (string)$r->creado_por, 'revocado' => (string)$r->revocado);
		}
		$cods = array();
		foreach ($db->query("SELECT codigo, tipo, nombre, id_sucursal_intranet, EXTRACT(EPOCH FROM (vence - now()))::int AS segundos
			FROM codigo_vinculo_web WHERE usado IS NULL AND vence > now() ORDER BY vence DESC")->result() as $r) {
			$cods[] = array('codigo' => (string)$r->codigo, 'tipo' => (string)$r->tipo, 'nombre' => (string)$r->nombre,
				'id_sucursal' => (int)$r->id_sucursal_intranet, 'segundos' => max(0, (int)$r->segundos));
		}
		return array('integraciones' => $ints, 'codigos' => $cods);
	}

	/** Revoca: la clave deja de servir en la siguiente llamada. Queda en la lista como revocada. */
	public function revocar($db, $id, $idUsuario)
	{
		if (!$this->tablas($db)) return 0;
		$db->query('UPDATE integracion_web SET activo = false, revocado = now(), revocado_por = ? WHERE id_integracion = ? AND activo IS TRUE',
			array((int)$idUsuario, (int)$id));
		return $db->affected_rows();
	}

	// ======================================================================
	// Internas
	// ======================================================================

	private function armarClave($id, $srv, $bd, $secretoClave, $secreto)
	{
		$loc = bin2hex($srv . '|' . $bd);
		return 'rwi_' . (int)$id . '_' . $loc . '_' . $this->firma((int)$id, $loc, $secreto) . '_' . $secretoClave;
	}

	private function firma($id, $loc, $secreto)
	{
		return substr(hash_hmac('sha256', 'loc|' . (int)$id . '|' . $loc, $secreto), 0, 16);
	}

	private function hashSecreto($secretoClave, $secreto)
	{
		return hash_hmac('sha256', 'clave|' . $secretoClave, $secreto);
	}

	private function codigoAlAzar()
	{
		$c = '';
		$n = strlen(self::ALFABETO);
		for ($i = 0; $i < 6; $i++) $c .= self::ALFABETO[random_int(0, $n - 1)];
		return $c;
	}

	private function normalizarCodigo($codigo)
	{
		$c = strtoupper(preg_replace('/[\s\-]+/', '', is_scalar($codigo) ? (string)$codigo : ''));
		return preg_match('/^[' . self::ALFABETO . ']{6}$/', $c) ? $c : '';
	}

	/**
	 * Lee (y, con $cambio, modifica) application/cache/vinculos_pendientes.php con candado. Siempre quita los vencidos.
	 * @return array código => [srv, bd, vence, tipo]
	 */
	private function conPendientes($cambio = null)
	{
		$f = APPPATH . 'cache/vinculos_pendientes.php';
		$h = @fopen($f . '.lock', 'c');
		if ($h) @flock($h, $cambio ? LOCK_EX : LOCK_SH);
		try {
			$pend = array();
			if (is_file($f)) {
				$d = @include $f;
				if (is_array($d)) $pend = $d;
			}
			$ahora = time();
			$pend = array_filter($pend, function ($p) use ($ahora) { return is_array($p) && (int)$p['vence'] >= $ahora; });
			if ($cambio === null) return $pend;   // solo lectura: con candado compartido no se escribe
			$pend = $cambio($pend);
			$php = "<?php\n// Generado por IntegracionClaves (códigos de vinculación pendientes, vencen en 10 minutos). No editar a mano.\n"
				. "defined('BASEPATH') or exit('No direct script access allowed');\nreturn " . var_export($pend, true) . ";\n";
			$tmp = $f . '.' . getmypid() . '.tmp';
			if (@file_put_contents($tmp, $php) === false || !@rename($tmp, $f)) {
				@unlink($tmp);
				log_message('error', '[INTEGRACION] No se pudo escribir ' . $f);
				throw new Exception('No se pudo guardar el código en el servidor (permisos de application/cache).', 500);
			}
			if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true);
			return $pend;
		} finally {
			if ($h) { @flock($h, LOCK_UN); @fclose($h); }
		}
	}

	/** Cifra con RESTO_INTEGRACION_KEY (64 hex), como la API Key del DTE. false si falta la variable. */
	private function cifrar($texto)
	{
		$hex = function_exists('_resto_env_raw') ? (string)_resto_env_raw('RESTO_INTEGRACION_KEY', '') : (string)getenv('RESTO_INTEGRACION_KEY');
		if (!preg_match('/^[0-9a-fA-F]{64}$/', trim($hex))) return false;
		$this->CI->load->library('encryption');
		$this->CI->encryption->initialize(array('driver' => 'openssl', 'cipher' => 'aes-256', 'mode' => 'cbc', 'key' => hex2bin(trim($hex))));
		return $this->CI->encryption->encrypt($texto);
	}

	private function texto($v, $max)
	{
		return is_scalar($v) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max) : '';
	}

	private function bool($v)
	{
		return $v === true || $v === 't' || $v === 1 || $v === '1';
	}
}
