<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Cola de impresión para el agente de Windows (assets/agente-impresion/agente.ps1).
 * El sistema deja cada comanda en `cola_impresion` y el agente de cada local la pide por HTTPS y la imprime
 * en la impresora de Windows (o de red) que corresponde. Las tablas se crean solas la primera vez.
 */
class Mcola_impresion extends CI_Model
{
	const SEGUNDOS_ACTIVO = 90;     // un agente se considera conectado si preguntó hace menos de esto
	const MINUTOS_VENCE = 10;       // trabajo sin imprimir tras este tiempo => error

	private $db = null;

	/** Con sesión (administración y Caja) o por nombre de conexión (agente, que no tiene sesión). */
	public function conectar($nombreConexion = null, $crearTablas = true)
	{
		$this->load->helper('tenant');
		if ($nombreConexion === null) {
			$db = get_tenant_db($this);
		} else {
			// 10-11-2026: sin database.php. El agente sigue mandando "<conexion>.<secreto>"; la conexión
			// se busca en el diccionario local (ConexionesTenant), que se llena en cada login web.
			if (!preg_match('/^[A-Za-z0-9_-]+$/', $nombreConexion)) return false;
			$this->load->library('ConexionesTenant');
			$db = $this->conexionestenant->conectarPorNombre($nombreConexion, array('db_debug' => FALSE));
			if (!$db || !$db->conn_id) return false;
		}
		$db->db_debug = false;
		$this->db = $db;
		// La API del agente (sin sesión) y la Caja no crean tablas: solo la pantalla de administración
		if ($crearTablas) $this->asegurarTablas();
		return $db;
	}

	/**
	 * 16-11-2026: las tablas las crea la migración 20261116100000 (Regla 6: nada de DDL dentro de una petición).
	 * Aquí solo se avisa en el log si faltan.
	 */
	private function asegurarTablas()
	{
		foreach (array('agente_impresion', 'cola_impresion') as $t) {
			$r = $this->db->query('SELECT to_regclass(?) IS NOT NULL AS hay', array('public.' . $t));
			$f = $r ? $r->row() : null;
			if (!$f || ($f->hay !== 't' && $f->hay !== true)) {
				log_message('error', "Impresión: falta la tabla $t. Corre las migraciones: php index.php despliegue esquema");
			}
		}
	}


	/**
	 * v1.115.3 (pedido del usuario: "si pongo solo el nombre de la impresora, //127.0.0.1/impresora o 127.0.0.1/impresora,
	 * que todas sirvan"): deja la ruta de Windows de un destino en una sola forma al guardarla.
	 *   "POS80"                                 -> "POS80"              (solo el nombre: la impresora de este equipo)
	 *   "//127.0.0.1/POS80", "127.0.0.1/POS80",
	 *   "\\127.0.0.1\POS80", "\\127.0.0.1/POS80/" -> "\\127.0.0.1\POS80" (ruta de red de Windows)
	 * Quita comillas y espacios de más. Al imprimir se usa el último pedazo (nombreImpresora), así que todas sirven igual.
	 */
	public static function normalizarRuta($ruta, $largo = 50)
	{
		$ruta = trim(preg_replace('/\s+/u', ' ', str_replace(array('"', "'"), '', (string)$ruta)));
		$partes = array_values(array_filter(array_map('trim', preg_split('#[\\\\/]+#', $ruta)), 'strlen'));
		if (!$partes) return '';
		$ruta = count($partes) === 1 ? $partes[0] : '\\\\' . implode('\\', $partes);
		return mb_substr($ruta, 0, $largo);
	}

	/** ¿Es una IP (192.168.1.50) y no el nombre o la ruta de una impresora? */
	public static function pareceIp($t)
	{
		return (bool)preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', trim((string)$t));
	}

	/** Nombre de impresora de Windows a partir de la ruta del destino: "//equipo/COCINA" => "COCINA". */
	public static function nombreImpresora($ruta)
	{
		$ruta = trim((string)$ruta);
		if ($ruta === '' || strlen($ruta) <= 1) return '';
		$partes = preg_split('#[\\\\/]+#', rtrim($ruta, '\\/'));
		return trim((string)end($partes));
	}

	// ---------- agentes ----------

	/**
	 * Crea un agente y devuelve su clave completa ("<conexion>.<secreto>"); el secreto solo se ve esta vez.
	 * 05-12-2026 (multisucursal): $idSucursal = sucursal del equipo (toma solo los trabajos de su sucursal); 0 = todas.
	 */
	public function crearAgente($nombre, $nombreConexion, $idSucursal = 0)
	{
		$secreto = bin2hex(random_bytes(20));
		if ($this->conSucursal('agente_impresion')) {
			$this->db->query('INSERT INTO agente_impresion (nombre, token_hash, id_sucursal_intranet_web) VALUES (?, ?, ?)',
				array(mb_substr(trim($nombre), 0, 60), hash('sha256', $secreto), (int)$idSucursal > 0 ? (int)$idSucursal : null));
		} else {
			$this->db->query('INSERT INTO agente_impresion (nombre, token_hash) VALUES (?, ?)', array(mb_substr(trim($nombre), 0, 60), hash('sha256', $secreto)));
		}
		return $nombreConexion . '.' . $secreto;
	}

	/** 05-12-2026 (multisucursal): ¿tiene la tabla la columna de la sucursal (migración 20261205100000)? */
	private $conSuc = array();
	public function conSucursal($tabla)
	{
		if (!isset($this->conSuc[$tabla])) {
			$r = $this->db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = 'id_sucursal_intranet_web'", array($tabla));
			$this->conSuc[$tabla] = (bool)($r && $r->row());
		}
		return $this->conSuc[$tabla];
	}

	/** 05-12-2026 (multisucursal): cambia la sucursal de un equipo (0 = todas las sucursales). */
	public function sucursalAgente($id, $idSucursal)
	{
		if (!$this->conSucursal('agente_impresion')) return false;
		$this->db->query('UPDATE agente_impresion SET id_sucursal_intranet_web = ? WHERE id_agente = ? AND activo', array((int)$idSucursal > 0 ? (int)$idSucursal : null, (int)$id));
		return $this->db->affected_rows() > 0;
	}

	public function agenteDeSecreto($secreto)
	{
		$r = $this->db->query('SELECT * FROM agente_impresion WHERE activo AND token_hash = ?', array(hash('sha256', (string)$secreto)));
		return $r ? $r->row() : null;
	}

	public function revocarAgente($id)
	{
		$this->db->query('UPDATE agente_impresion SET activo = false WHERE id_agente = ?', array((int)$id));
	}

	public function agentes()
	{
		$suc = $this->conSucursal('agente_impresion') ? 'COALESCE(id_sucursal_intranet_web, 0)' : '0';   // 05-12-2026
		return $this->db->query("SELECT id_agente, nombre, impresoras, to_char(ultimo_contacto, 'DD/MM/YYYY HH24:MI:SS') AS ultimo,
				COALESCE(ultimo_contacto > now() - interval '" . self::SEGUNDOS_ACTIVO . " seconds', false) AS conectado, $suc AS id_sucursal
			FROM agente_impresion WHERE activo ORDER BY id_agente")->result();
	}

	public function hayAgenteActivo()
	{
		$r = $this->db->query("SELECT 1 FROM agente_impresion WHERE activo AND ultimo_contacto > now() - interval '" . self::SEGUNDOS_ACTIVO . " seconds' LIMIT 1");
		return $r && $r->num_rows() > 0;
	}

	// ---------- cola ----------

	/**
	 * 05-12-2026 (multisucursal): $idSucursal = sucursal del trabajo (la toma solo un agente de esa sucursal o uno de
	 * todas). null = la sucursal de trabajo de quien imprime (helpers/sucursal_empresa_helper.php); 0 = cualquier agente.
	 */
	public function encolar($destino, $impresora, $ip, $puerto, $bytes, $idSucursal = null)
	{
		if ($this->conSucursal('cola_impresion')) {
			if ($idSucursal === null) {
				$idSucursal = 0;
				try {
					$this->load->helper('sucursal_empresa');
					if (es_multisucursal($this->db)) $idSucursal = sucursal_trabajo($this->db);
				} catch (Throwable $e) {
					$idSucursal = 0;
				}
			}
			$this->db->query('INSERT INTO cola_impresion (destino, impresora, ip, puerto, datos_b64, id_sucursal_intranet_web) VALUES (?, ?, ?, ?, ?, ?)',
				array((string)$destino, (string)$impresora, (string)$ip, (int)$puerto, base64_encode($bytes), (int)$idSucursal > 0 ? (int)$idSucursal : null));
			return (int)$this->db->insert_id();
		}
		$this->db->query('INSERT INTO cola_impresion (destino, impresora, ip, puerto, datos_b64) VALUES (?, ?, ?, ?, ?)',
			array((string)$destino, (string)$impresora, (string)$ip, (int)$puerto, base64_encode($bytes)));
		return (int)$this->db->insert_id();
	}

	/** El agente pregunta: registra sus impresoras y se lleva (marca como "imprimiendo") los trabajos que le tocan. */
	public function pendientes($agente, $impresoras)
	{
		$lista = array();
		$impresoras = array_values(array_filter((array)$impresoras, 'is_scalar'));
		foreach ($impresoras as $n) { $n = trim((string)$n); if ($n !== '') $lista[] = mb_strtolower($n); }
		$this->db->query('UPDATE agente_impresion SET ultimo_contacto = now(), impresoras = ? WHERE id_agente = ?',
			array(json_encode(array_values($impresoras)), (int)$agente->id_agente));
		// Mantenimiento: lo que se quedó "imprimiendo" sin respuesta vuelve a la cola (hasta 3 intentos); lo viejo vence
		$this->db->query("UPDATE cola_impresion SET estado = 'pendiente' WHERE estado = 'imprimiendo' AND intentos < 3 AND reclamado < now() - interval '2 minutes'");
		$this->db->query("UPDATE cola_impresion SET estado = 'error', error = 'La impresora no respondió' WHERE estado = 'imprimiendo' AND intentos >= 3 AND reclamado < now() - interval '2 minutes'");
		$this->db->query("UPDATE cola_impresion SET estado = 'error', error = 'Ninguna PC con el agente tiene esta impresora' WHERE estado = 'pendiente' AND creado < now() - interval '" . self::MINUTOS_VENCE . " minutes'");
		if (!$lista) $lista = array('');
		// 05-12-2026 (multisucursal): un agente de una sucursal toma solo los trabajos de su sucursal y los sin sucursal;
		// un agente sin sucursal (de antes, o "todas") toma todo, como antes
		$suc = '';
		$sucAgente = isset($agente->id_sucursal_intranet_web) ? (int)$agente->id_sucursal_intranet_web : 0;
		if ($sucAgente > 0 && $this->conSucursal('cola_impresion')) $suc = ' AND COALESCE(id_sucursal_intranet_web, 0) IN (0, ' . $sucAgente . ')';
		$r = $this->db->query("UPDATE cola_impresion SET estado = 'imprimiendo', intentos = intentos + 1, id_agente = ?, reclamado = now()
			WHERE id_cola IN (SELECT id_cola FROM cola_impresion WHERE estado = 'pendiente'
				AND (impresora = '' OR lower(impresora) IN ?)$suc ORDER BY id_cola LIMIT 10 FOR UPDATE SKIP LOCKED)
			RETURNING id_cola, destino, impresora, ip, puerto, datos_b64", array((int)$agente->id_agente, $lista));
		return $r ? $r->result() : array();
	}

	public function resultado($agente, $idCola, $ok, $error)
	{
		if ($ok) {
			$this->db->query("UPDATE cola_impresion SET estado = 'impreso', impreso = now(), error = '' WHERE id_cola = ? AND id_agente = ?", array((int)$idCola, (int)$agente->id_agente));
		} else {
			$this->db->query("UPDATE cola_impresion SET estado = 'error', error = ? WHERE id_cola = ? AND id_agente = ?", array(mb_substr((string)$error, 0, 300), (int)$idCola, (int)$agente->id_agente));
		}
	}

	public function ultimos($n = 15)
	{
		return $this->db->query("SELECT c.destino, c.estado, c.error, to_char(c.creado, 'DD/MM HH24:MI:SS') AS creado, a.nombre AS agente
			FROM cola_impresion c LEFT JOIN agente_impresion a ON a.id_agente = c.id_agente ORDER BY c.id_cola DESC LIMIT " . (int)$n)->result();
	}
}
