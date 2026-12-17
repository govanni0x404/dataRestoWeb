<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Ejecutor de migraciones de resportesResto (10-11-2026).
 *
 * Aplica los archivos de application/migrations/ (formato CI3, ver CONVENCIONES.md y LEEME_RESTO.md) a la base
 * de una empresa. Es una versión acotada del AutoMigrationHook de mipdv_web, con sus mismas lecciones:
 *
 *  - Solo sube: ejecuta las migraciones con versión mayor que la grabada y menor o igual que la objetivo
 *    (migration_version, que config/migration.php calcula como el máximo de la carpeta). Nunca pide version(N)
 *    con N menor o igual que la actual, así que down() no corre nunca.
 *  - Una a una, releyendo la versión justo antes de cada una. Si una falla, se corta ahí: la base queda en un
 *    punto conocido y se reintenta después.
 *  - db_debug en FALSE mientras corren: con TRUE un error de SQL imprime la página de error y corta la petición.
 *    Así query() devuelve FALSE y la migración lanza (Regla 7).
 *  - Un solo proceso por base a la vez (pg_try_advisory_lock) y lock_timeout de 10 s: un ALTER que no consigue
 *    su lock falla en vez de dejar en cola a la caja (Regla 6).
 *  - La versión va en la tabla migrations_resto (config migration_table), no en "migrations".
 *
 * Dónde corre (lista blanca, como en miPDV):
 *  - Web: Login::postLoginWarmup, que menuFooter llama por AJAX una vez por sesión y empresa. No bloquea el
 *    login ni la página. Si falla, freno progresivo por base (30 s, 1, 2, 5, 10, 15 min).
 *  - Consola: php index.php despliegue esquema (controllers/Despliegue.php).
 *
 * Bitácora: application/logs/migraciones_AAAAMM.log, una línea JSON por migración aplicada o fallida, y (04-12-2026)
 * también en la tabla migracion_aplicada_resto de la base (migración 20261204060000), que muestra Configuraciones >
 * Migraciones. Sin esa tabla, solo el archivo, como antes.
 */
class MigracionesResto
{
	/** Clave del candado de PostgreSQL que asegura un solo proceso migrando cada base. */
	const CANDADO = 734190211;

	/** Freno tras fallos seguidos, en segundos. */
	private static $esperas = array(0, 30, 60, 120, 300, 600, 900);

	/** @var CI_Controller */
	private $CI;
	private $habilitadas = false;
	private $tabla = 'migrations_resto';
	private $carpeta;
	private $objetivo = 0;
	/** ¿La base tiene migracion_aplicada_resto? (se pregunta una vez por aplicar()) */
	private $hayTablaBitacora = null;
	const TABLA_BITACORA = 'migracion_aplicada_resto';

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->config->load('migration', true);
		$cfg = (array)$this->CI->config->item('migration');
		$this->habilitadas = !empty($cfg['migration_enabled']);
		if (!empty($cfg['migration_table']) && preg_match('/^[a-z_][a-z0-9_]*$/', (string)$cfg['migration_table'])) {
			$this->tabla = (string)$cfg['migration_table'];
		}
		$this->carpeta = rtrim(!empty($cfg['migration_path']) ? (string)$cfg['migration_path'] : APPPATH . 'migrations/', '/') . '/';
		$this->objetivo = isset($cfg['migration_version']) ? (int)$cfg['migration_version'] : 0;
	}

	public function objetivo()
	{
		return $this->objetivo;
	}

	/** Migraciones de la carpeta hasta la versión objetivo: [version => archivo], en orden. */
	public function archivos()
	{
		$out = array();
		foreach ((array)@scandir($this->carpeta) as $f) {
			if (preg_match('/^(\d{14})_\w+\.php$/', (string)$f, $m) && (int)$m[1] <= $this->objetivo) {
				$out[(int)$m[1]] = (string)$f;
			}
		}
		ksort($out);
		return $out;
	}

	/** Versión grabada en la base; null si la tabla todavía no existe. Solo lee: no crea nada. */
	public function versionActual($db)
	{
		$r = $db->query('SELECT to_regclass(?) IS NOT NULL AS hay', array('public.' . $this->tabla));
		$f = $r ? $r->row() : null;
		if (!$f || !($f->hay === 't' || $f->hay === true)) {
			return null;
		}
		$r = $db->query('SELECT max(version) AS v FROM public.' . $this->tabla);
		$f = $r ? $r->row() : null;
		return ($f && $f->v !== null) ? (int)$f->v : 0;
	}

	/** Lo que le falta a esa base: [version => archivo]. */
	public function pendientes($db)
	{
		$actual = (int)$this->versionActual($db);
		$out = array();
		foreach ($this->archivos() as $v => $archivo) {
			if ($v > $actual) $out[$v] = $archivo;
		}
		return $out;
	}

	/**
	 * Aplica lo pendiente a esa base. Nunca lanza: devuelve
	 * ok, base, version_inicial, version_final, pendientes[], aplicadas[], error, ocupada (otro proceso migrando).
	 */
	/**
	 * v1.64.0: las migraciones 20261204030000 a 20261204060000 se renumeraron (20261204110000 a 20261204110800) para que
	 * corran después de 20261204100000. Desde entonces toda migración que corre queda en la bitácora de la base
	 * (migracion_aplicada_resto).
	 *
	 * 10-12-2026: la reaplicación ya no es solo para esa lista. Toda migración desde DESDE_BITACORA con número menor o
	 * igual que la versión de la base, que no figure "ok" en su bitácora, se reaplica sola (faltantes()). Cubre:
	 *  - una base "adelantada" (otra copia del sistema o un respaldo la dejó con una versión más alta);
	 *  - una migración nueva con número menor que una ya aplicada (por ejemplo, creada hoy cuando ya hay archivos con fecha
	 *    futura): CI3 nunca la correría y no deja rastro (Regla 8).
	 * Son idempotentes (CONVENCIONES.md, reglas 3 y 7): repetir una ya aplicada no cambia nada.
	 */
	const DESDE_BITACORA = 20261204110000;

	/** Margen para avisar de un archivo con fecha futura (segundos). */
	const MARGEN_FUTURA = 3600;

	public function aplicar($db, $origen, $simular = false)
	{
		$res = $this->aplicarPendientes($db, $origen, $simular);
		if (!$res['ok'] || !empty($res['ocupada']) || !is_object($db)) return $res;
		$huecos = $this->faltantes($db);
		if (!$huecos) return $res;
		if ($simular) {
			$res['pendientes'] = array_merge($res['pendientes'], $huecos);
			return $res;
		}
		// La que crea la bitácora va primero: así las demás quedan anotadas y no se vuelven a correr en el próximo ingreso
		$bitacora = '20261204110800_bitacora_migraciones_resto.php';
		$r = array('ok' => true, 'reaplicadas' => array(), 'error' => '', 'ocupada' => false);
		if (in_array($bitacora, $huecos, true) && !$this->tieneTablaBitacora($db)) {
			$r = $this->reaplicar($db, array($bitacora));
			$huecos = array_values(array_diff($huecos, array($bitacora)));
		}
		if ($r['ok'] && $huecos) {
			$r2 = $this->reaplicar($db, $huecos);
			$r = array('ok' => $r2['ok'], 'reaplicadas' => array_merge($r['reaplicadas'], $r2['reaplicadas']), 'error' => $r2['error'], 'ocupada' => $r2['ocupada']);
		}
		$res['aplicadas'] = array_merge($res['aplicadas'], $r['reaplicadas']);
		if (empty($r['ok'])) {
			$res['ok'] = false;
			$res['ocupada'] = !empty($r['ocupada']);
			$res['error'] = $r['error'];
		}
		return $res;
	}

	/**
	 * 10-12-2026: migraciones que la base ya "pasó" (número menor o igual que su versión, desde DESDE_BITACORA) y que no
	 * figuran aplicadas ("ok") en su bitácora. aplicar() las reaplica en orden, la de la bitácora primero.
	 */
	public function faltantes($db)
	{
		$todos = $this->archivos();
		$actual = (int)$this->versionActual($db);
		$this->hayTablaBitacora = null;
		$ok = array();
		if ($this->tieneTablaBitacora($db)) {
			$r = $db->query("SELECT DISTINCT version FROM public." . self::TABLA_BITACORA . " WHERE resultado = 'ok'");
			foreach ($r ? $r->result() : array() as $f) $ok[(string)$f->version] = true;
		}
		$faltan = array();
		foreach ($todos as $v => $archivo) {
			if ((int)$v < self::DESDE_BITACORA || (int)$v > $actual) continue;   // las de más arriba las aplica el camino normal
			if (!isset($ok[(string)$v])) $faltan[] = $archivo;
		}
		return $faltan;
	}


	/**
	 * 10-12-2026: archivos de la carpeta con fecha futura (más de una hora adelante). Una migración nueva creada hoy
	 * quedaría con número menor que ellos y CI3 no la correría en las bases que ya los aplicaron; faltantes() la recupera,
	 * pero el panel y la consola avisan para que la nueva se numere por encima del último archivo (Regla 8).
	 * @return array [ ['version' => '...', 'archivo' => '...'] ]
	 */
	public function futuras()
	{
		$limite = (int)date('YmdHis', time() + self::MARGEN_FUTURA);
		$out = array();
		foreach ($this->archivos() as $v => $archivo) {
			if ((int)$v > $limite) $out[] = array('version' => (string)$v, 'archivo' => $archivo);
		}
		return $out;
	}

	private function aplicarPendientes($db, $origen, $simular = false)
	{
		$res = array(
			'ok' => true, 'base' => is_object($db) ? (string)$db->database : '', 'version_inicial' => null,
			'version_final' => null, 'pendientes' => array(), 'aplicadas' => array(), 'error' => '', 'ocupada' => false,
		);
		if (!is_object($db)) {
			$res['ok'] = false;
			$res['error'] = 'sin conexión a la base';
			return $res;
		}
		if (!$this->habilitadas || $this->objetivo <= 0) {
			$res['ok'] = false;
			$res['error'] = 'migraciones deshabilitadas en config/migration.php';
			return $res;
		}

		$debugAntes = $db->db_debug;
		$db->db_debug = false;
		$candado = false;
		$enCurso = null;
		$this->hayTablaBitacora = null;
		$timeoutAntes = null;
		$cambiado = false;
		$dbAntes = null;
		$forgeAntes = null;
		try {
			$res['version_inicial'] = $this->versionActual($db);
			$res['version_final'] = $res['version_inicial'];
			$res['pendientes'] = array_values($this->pendientes($db));
			if (!$res['pendientes'] || $simular) {
				return $res;
			}

			// Un solo proceso por base: si otro ya está migrando, este no espera
			$r = $db->query('SELECT pg_try_advisory_lock(?) AS ok', array(self::CANDADO));
			$f = $r ? $r->row() : null;
			if (!$f || !($f->ok === 't' || $f->ok === true)) {
				$res['ocupada'] = true;
				return $res;
			}
			$candado = true;

			// Un ALTER que no consigue su lock en 10 s falla en vez de bloquear a los que vienen detrás (Regla 6)
			$r = $db->query("SELECT current_setting('lock_timeout') AS v");
			$f = $r ? $r->row() : null;
			$timeoutAntes = $f ? (string)$f->v : null;
			$db->query("SELECT set_config('lock_timeout', '10s', false)");

			$this->asegurarTabla($db);

			// CI_Migration trabaja con $CI->db: mientras corre se le da la base de la empresa
			$dbAntes = isset($this->CI->db) ? $this->CI->db : null;
			$forgeAntes = isset($this->CI->dbforge) ? $this->CI->dbforge : null;
			$this->CI->db = $db;
			$cambiado = true;
			$this->CI->dbforge = $this->CI->load->dbforge($db, true);
			$this->CI->load->library('migration');

			foreach ($this->pendientes($db) as $version => $archivo) {
				// Se relee justo antes: nunca se pide una versión menor o igual que la grabada (eso ejecutaría down())
				$antes = (int)$this->versionActual($db);
				if ($version <= $antes) {
					continue;
				}
				$enCurso = array('version' => $version, 'archivo' => $archivo, 'antes' => $antes, 't0' => microtime(true));
				$t0 = microtime(true);
				$error = '';
				ob_start();
				try {
					$r = $this->CI->migration->version($version);
					if ($r === false) {
						$error = (string)$this->CI->migration->error_string();
					}
				} catch (Throwable $e) {
					$r = false;
					$error = $e->getMessage();
				}
				$salida = trim((string)ob_get_clean());
				$ms = (int)round((microtime(true) - $t0) * 1000);
				$res['version_final'] = $this->versionActual($db);
				if ($r === false || (int)$res['version_final'] < $version) {
					throw new RuntimeException($archivo . ': ' . ($error !== '' ? $error : 'la versión no quedó registrada'));
				}
				$res['aplicadas'][] = $archivo;
				$this->bitacora('info', array(
					'evento' => 'aplicada', 'base' => $res['base'], 'archivo' => $archivo, 'ms' => $ms,
					'origen' => $origen, 'salida' => mb_substr($salida, 0, 500),
				));
				$this->anotarEnBase($db, $version, $archivo, 'ok', $origen, $salida, $ms, $antes, (int)$res['version_final']);
				$enCurso = null;
			}
		} catch (Throwable $e) {
			$res['ok'] = false;
			$res['error'] = $e->getMessage();
			$this->bitacora('error', array(
				'evento' => 'fallo', 'base' => $res['base'], 'origen' => $origen, 'error' => $res['error'],
				'version' => $res['version_final'],
			));
			if (!empty($enCurso)) {
				$this->anotarEnBase($db, $enCurso['version'], $enCurso['archivo'], 'error', $origen, $res['error'],
					(int)round((microtime(true) - $enCurso['t0']) * 1000), $enCurso['antes'], $res['version_final']);
			}
		} finally {
			if ($cambiado) {
				if ($dbAntes === null) unset($this->CI->db); else $this->CI->db = $dbAntes;
				if ($forgeAntes === null) unset($this->CI->dbforge); else $this->CI->dbforge = $forgeAntes;
			}
			try {
				if ($timeoutAntes !== null) {
					$db->query("SELECT set_config('lock_timeout', ?, false)", array($timeoutAntes));
				}
				if ($candado) {
					$db->query('SELECT pg_advisory_unlock(?)', array(self::CANDADO));
				}
			} catch (Throwable $e) {
				log_message('error', 'MigracionesResto: no se pudo soltar el candado: ' . $e->getMessage());
			}
			$db->db_debug = $debugAntes;
		}
		return $res;
	}

	/** Crea la tabla de versión si falta (CREATE TABLE IF NOT EXISTS no toma locks si ya existe). */
	private function asegurarTabla($db)
	{
		$t = 'public.' . $this->tabla;
		if ($db->query("CREATE TABLE IF NOT EXISTS $t (version bigint NOT NULL)") === false
			|| $db->query("INSERT INTO $t (version) SELECT 0 WHERE NOT EXISTS (SELECT 1 FROM $t)") === false) {
			$err = $db->error();
			throw new RuntimeException("no se pudo crear la tabla $t: " . (is_array($err) ? (string)$err['message'] : ''));
		}
	}

	// ======================================================================
	// Web: una vez por sesión y empresa (menuFooter -> Login::postLoginWarmup)
	// ======================================================================

	private function claveSesion($srv, $bd)
	{
		return 'migraciones_' . substr(md5($srv . '|' . $bd), 0, 12);
	}

	/** ¿Esta sesión todavía no revisó las migraciones de su empresa? No toca la base. */
	public function revisarEnSesion()
	{
		$s = isset($this->CI->session) ? $this->CI->session : null;
		if (!$this->habilitadas || $this->objetivo <= 0 || !$s) {
			return false;
		}
		$srv = (string)$s->userdata('db_server');
		$bd = (string)$s->userdata('bd_name');
		if ($srv === '' || $bd === '' || strlen((string)$s->userdata('nombre_usuario')) === 0) {
			return false;
		}
		return (int)$s->userdata($this->claveSesion($srv, $bd)) !== $this->objetivo;
	}

	/** Aplica lo pendiente en la base de la empresa de la sesión (Login::postLoginWarmup). */
	public function aplicarEnSesion()
	{
		if (!$this->revisarEnSesion()) {
			return array('ok' => true, 'aplicadas' => array(), 'omitida' => 'ya_revisada');
		}
		$s = $this->CI->session;
		$srv = (string)$s->userdata('db_server');
		$bd = (string)$s->userdata('bd_name');

		$this->CI->load->helper('tenant');
		$db = get_tenant_db($this->CI);

		// Esta sesión no lo vuelve a pedir; si falla, se reintenta en el próximo login (de cualquier usuario)
		$s->set_userdata($this->claveSesion($srv, $bd), $this->objetivo);
		// Se libera la sesión: las demás peticiones de este usuario no esperan a que terminen las migraciones
		session_write_close();

		$freno = $this->leerFreno($srv, $bd);
		if ($freno['faltan'] > 0) {
			return array('ok' => false, 'aplicadas' => array(), 'omitida' => 'freno',
				'error' => 'La última actualización de la base falló; se reintenta en ' . $freno['faltan'] . ' s.');
		}

		$res = $this->aplicar($db, 'warmup');
		if (!$res['ok']) {
			$this->anotarFallo($srv, $bd, $freno);
		} elseif (!$res['ocupada']) {
			$this->limpiarFreno($srv, $bd);
		}
		return $res;
	}

	// ======================================================================
	// Freno tras fallos (por base, compartido entre usuarios)
	// ======================================================================

	private function archivoFreno($srv, $bd)
	{
		return APPPATH . 'cache/migraciones_' . md5($srv . '|' . $bd) . '.json';
	}

	private function leerFreno($srv, $bd)
	{
		$e = array('intentos' => 0, 'ultimo' => 0, 'objetivo' => $this->objetivo, 'faltan' => 0);
		$datos = @json_decode((string)@file_get_contents($this->archivoFreno($srv, $bd)), true);
		// Un despliegue con otra versión objetivo empieza de cero
		if (is_array($datos) && (int)($datos['objetivo'] ?? 0) === $this->objetivo) {
			$e['intentos'] = (int)($datos['intentos'] ?? 0);
			$e['ultimo'] = (int)($datos['ultimo'] ?? 0);
		}
		$espera = self::$esperas[min($e['intentos'], count(self::$esperas) - 1)];
		$e['faltan'] = max(0, $espera - (time() - $e['ultimo']));
		return $e;
	}

	private function anotarFallo($srv, $bd, array $freno)
	{
		@file_put_contents($this->archivoFreno($srv, $bd), json_encode(array(
			'intentos' => $freno['intentos'] + 1, 'ultimo' => time(), 'objetivo' => $this->objetivo,
		)), LOCK_EX);
	}

	public function limpiarFreno($srv, $bd)
	{
		$f = $this->archivoFreno($srv, $bd);
		if (is_file($f)) @unlink($f);
	}

	// ======================================================================
	// Bitácora en la base (migracion_aplicada_resto, migración 20261204060000)
	// ======================================================================

	public function tieneTablaBitacora($db)
	{
		$r = $db->query('SELECT to_regclass(?) IS NOT NULL AS hay', array('public.' . self::TABLA_BITACORA));
		$f = $r ? $r->row() : null;
		return $f && ($f->hay === 't' || $f->hay === true);
	}

	/** Anota una migración en la tabla de la base. Nunca lanza: si no se puede, queda solo en el archivo. */
	private function anotarEnBase($db, $version, $archivo, $resultado, $origen, $mensaje, $ms, $antes, $despues)
	{
		try {
			if ($this->hayTablaBitacora === null || !$this->hayTablaBitacora) $this->hayTablaBitacora = $this->tieneTablaBitacora($db);
			if (!$this->hayTablaBitacora) return;
			$ruta = $this->carpeta . $archivo;
			$web = isset($this->CI->session) && !is_cli();
			$ok = $db->query('INSERT INTO public.' . self::TABLA_BITACORA . ' (version, nombre_archivo, hash_archivo, resultado, origen, mensaje,
					duracion_ms, version_antes, version_despues, aplicada_en, usuario_nombre, remote_ip)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', array(
				(int)$version, mb_substr((string)$archivo, 0, 255), is_file($ruta) ? (string)md5_file($ruta) : '', $resultado,
				mb_substr((string)$origen, 0, 32), mb_substr((string)$mensaje, 0, 20000), (int)$ms,
				$antes === null ? null : (int)$antes, $despues === null ? null : (int)$despues, date('Y-m-d H:i:s'),
				$web ? mb_substr((string)$this->CI->session->userdata('nombre_usuario'), 0, 120) : 'consola',
				$web ? mb_substr((string)$this->CI->input->ip_address(), 0, 64) : '',
			));
			if ($ok === false) {
				$err = $db->error();
				log_message('error', 'MigracionesResto: no se anotó en ' . self::TABLA_BITACORA . ': ' . (is_array($err) ? $err['message'] : ''));
			}
		} catch (Throwable $e) {
			log_message('error', 'MigracionesResto: no se anotó en ' . self::TABLA_BITACORA . ': ' . $e->getMessage());
		}
	}

	/**
	 * Para Configuraciones > Migraciones: estado de la base y su historia, lo más nuevo primero.
	 * La historia sale de la tabla de la base y, para lo anterior a la tabla, del archivo de log de este servidor.
	 */
	public function resumenBase($db, $srv, $bd, $limite = 300)
	{
		$actual = $this->versionActual($db);
		$pendientes = array();
		foreach ($this->archivos() as $v => $archivo) {
			if ($v > (int)$actual) $pendientes[] = array('version' => (string)$v, 'archivo' => $archivo);
		}
		$freno = $this->leerFreno($srv, $bd);
		$filas = array();
		$tabla = $this->tieneTablaBitacora($db);
		$desde = null;   // lo de la tabla manda; del archivo solo lo anterior
		if ($tabla) {
			$r = $db->query("SELECT id, version, nombre_archivo, resultado, origen, mensaje, duracion_ms, version_antes, version_despues,
					to_char(aplicada_en, 'YYYY-MM-DD HH24:MI:SS') AS fecha, usuario_nombre, remote_ip, hash_archivo
				FROM public." . self::TABLA_BITACORA . ' ORDER BY aplicada_en DESC, id DESC LIMIT ?', array((int)$limite));
			foreach ($r ? $r->result() : array() as $f) {
				$filas[] = array('fecha' => $f->fecha, 'version' => (string)$f->version, 'archivo' => $f->nombre_archivo,
					'resultado' => $f->resultado, 'origen' => $f->origen, 'mensaje' => $f->mensaje, 'ms' => (int)$f->duracion_ms,
					'version_antes' => $f->version_antes === null ? null : (string)$f->version_antes,
					'version_despues' => $f->version_despues === null ? null : (string)$f->version_despues,
					'usuario' => $f->usuario_nombre, 'ip' => $f->remote_ip, 'hash' => $f->hash_archivo, 'fuente' => 'base');
			}
			$r = $db->query('SELECT to_char(min(aplicada_en), \'YYYY-MM-DD HH24:MI:SS\') AS m FROM public.' . self::TABLA_BITACORA);
			$m = $r ? $r->row() : null;
			$desde = $m && $m->m ? $m->m : null;
		}
		if (count($filas) < $limite) {
			foreach ($this->leerArchivos($bd) as $x) {
				if ($desde !== null && strcmp($x['fecha'], $desde) >= 0) continue;
				$filas[] = $x;
				if (count($filas) >= $limite) break;
			}
		}
		// 04-12-2026: último resultado de cada migración del sistema en esta base (para reaplicar). Sin la tabla, todas
		// quedan "sin anotar".
		$ultimo = array();
		if ($tabla) {
			$r = $db->query("SELECT DISTINCT ON (version) version, resultado, to_char(aplicada_en, 'YYYY-MM-DD HH24:MI:SS') AS fecha
				FROM public." . self::TABLA_BITACORA . ' ORDER BY version, aplicada_en DESC, id DESC');
			foreach ($r ? $r->result() : array() as $f) $ultimo[(string)$f->version] = array('resultado' => $f->resultado, 'fecha' => $f->fecha);
		}
		$sistema = array();
		foreach (array_reverse($this->archivos(), true) as $v => $archivo) {
			$u = $ultimo[(string)$v] ?? null;
			$sistema[] = array('version' => (string)$v, 'archivo' => $archivo, 'resultado' => $u ? $u['resultado'] : '', 'fecha' => $u ? $u['fecha'] : '');
		}
		return array(
			'base' => $bd, 'version_actual' => $actual === null ? null : (string)$actual, 'objetivo' => (string)$this->objetivo,
			'habilitadas' => $this->habilitadas, 'pendientes' => $pendientes, 'tabla' => $tabla,
			'freno' => $freno['intentos'] > 0 ? array('intentos' => $freno['intentos'], 'faltan' => $freno['faltan']) : null,
			'filas' => $filas,
			'con_error' => $this->conError($filas),   // v1.118.0
			// La base dice estar en una versión más nueva que la última migración de este sistema (la actualizó otra copia
			// del sistema o se restauró de otra): las de aquí con número menor no se aplican solas (Regla 8)
			'adelantada' => $actual !== null && (int)$actual > $this->objetivo,
			'sistema' => $sistema,
			// 10-12-2026: lo que se reaplicará solo en el próximo ingreso (faltantes) y los archivos con fecha futura
			'faltantes' => $actual === null ? array() : $this->faltantes($db),
			'futuras' => $this->futuras(),
		);
	}

	/** Líneas del archivo de log (migraciones_AAAAMM.log) de esa base, lo más nuevo primero. */
	private function leerArchivos($bd)
	{
		$out = array();
		$archivos = glob(APPPATH . 'logs/migraciones_*.log') ?: array();
		rsort($archivos);
		foreach ($archivos as $a) {
			$lineas = @file($a, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: array();
			for ($i = count($lineas) - 1; $i >= 0; $i--) {
				$d = json_decode($lineas[$i], true);
				if (!is_array($d) || (string)($d['base'] ?? '') !== (string)$bd) continue;
				$fallo = ($d['evento'] ?? '') === 'fallo';
				$archivo = (string)($d['archivo'] ?? '');
				if ($archivo === '' && $fallo && preg_match('/^(\d{14}_\w+\.php):/', (string)($d['error'] ?? ''), $m)) $archivo = $m[1];
				$out[] = array('fecha' => (string)($d['fecha'] ?? ''), 'version' => preg_match('/^(\d{14})_/', $archivo, $m) ? $m[1] : '',
					'archivo' => $archivo, 'resultado' => $fallo ? 'error' : 'ok', 'origen' => (string)($d['origen'] ?? ''),
					'mensaje' => (string)($fallo ? ($d['error'] ?? '') : ($d['salida'] ?? '')), 'ms' => (int)($d['ms'] ?? 0),
					'version_antes' => null, 'version_despues' => $fallo && isset($d['version']) ? (string)$d['version'] : null,
					'usuario' => (string)($d['usuario'] ?? ''), 'ip' => '', 'hash' => '', 'fuente' => 'archivo');
			}
		}
		return $out;
	}

	/** Configuraciones > Migraciones > Aplicar pendientes: sin esperar el freno. */
	public function aplicarAhora($db, $srv, $bd)
	{
		$this->limpiarFreno($srv, $bd);
		$res = $this->aplicar($db, 'admin');
		if (!$res['ok'] && !$res['ocupada']) $this->anotarFallo($srv, $bd, $this->leerFreno($srv, $bd));
		return $res;
	}

	/**
	 * Configuraciones > Migraciones > Reaplicar (04-12-2026): vuelve a correr el up() de las migraciones elegidas, en orden,
	 * sin tocar la versión grabada en migrations_resto. Es para una base cuya versión quedó más alta que migraciones que
	 * nunca corrieron en ella (otra copia del sistema la actualizó, o se restauró de otra base): CI3 no las vuelve a mirar.
	 * Las migraciones son idempotentes (CONVENCIONES.md: IF NOT EXISTS y verificación en el catálogo), así que repetir
	 * una ya aplicada no cambia nada. Se corta en la primera que falla. Mismas protecciones que aplicar(): un proceso por
	 * base, lock_timeout 10 s y db_debug en FALSE. Cada una queda en la bitácora con origen "reaplicar". Nunca lanza.
	 */
	public function reaplicar($db, array $archivos)
	{
		$res = array('ok' => true, 'reaplicadas' => array(), 'error' => '', 'ocupada' => false);
		$base = is_object($db) ? (string)$db->database : '';
		if (!is_object($db)) return array('ok' => false, 'error' => 'sin conexión a la base') + $res;
		if (!$this->habilitadas || $this->objetivo <= 0) return array('ok' => false, 'error' => 'migraciones deshabilitadas en config/migration.php') + $res;

		// Solo archivos de la carpeta, en orden de versión
		$todos = $this->archivos();
		$elegidos = array();
		foreach ($archivos as $a) {
			$v = array_search((string)$a, $todos, true);
			if ($v === false) return array('ok' => false, 'error' => 'migración desconocida: ' . mb_substr((string)$a, 0, 120)) + $res;
			$elegidos[$v] = $todos[$v];
		}
		ksort($elegidos);
		if (!$elegidos) return array('ok' => false, 'error' => 'no se eligió ninguna migración') + $res;

		$debugAntes = $db->db_debug;
		$db->db_debug = false;
		$candado = false;
		$timeoutAntes = null;
		$cambiado = false;
		$dbAntes = null;
		$forgeAntes = null;
		$this->hayTablaBitacora = null;
		$version = null;
		try {
			$r = $db->query('SELECT pg_try_advisory_lock(?) AS ok', array(self::CANDADO));
			$f = $r ? $r->row() : null;
			if (!$f || !($f->ok === 't' || $f->ok === true)) {
				$res['ok'] = false;
				$res['ocupada'] = true;
				$res['error'] = 'otro proceso está actualizando esta base';
				return $res;
			}
			$candado = true;
			$r = $db->query("SELECT current_setting('lock_timeout') AS v");
			$f = $r ? $r->row() : null;
			$timeoutAntes = $f ? (string)$f->v : null;
			$db->query("SELECT set_config('lock_timeout', '10s', false)");
			$this->asegurarTabla($db);
			$version = $this->versionActual($db);

			$dbAntes = isset($this->CI->db) ? $this->CI->db : null;
			$forgeAntes = isset($this->CI->dbforge) ? $this->CI->dbforge : null;
			$this->CI->db = $db;
			$cambiado = true;
			$this->CI->dbforge = $this->CI->load->dbforge($db, true);
			$this->CI->load->library('migration');   // define CI_Migration, la clase base de cada archivo

			foreach ($elegidos as $v => $archivo) {
				$t0 = microtime(true);
				$error = '';
				ob_start();
				try {
					include_once $this->carpeta . $archivo;
					// Mismo nombre de clase que arma CI_Migration
					$clase = 'Migration_' . ucfirst(strtolower(substr(basename($archivo, '.php'), 15)));
					if (!class_exists($clase, false)) throw new RuntimeException("el archivo no define la clase $clase");
					$m = new $clase();
					if (!method_exists($m, 'up')) throw new RuntimeException("$clase no tiene up()");
					$m->up();
				} catch (Throwable $e) {
					$error = $e->getMessage();
				}
				$salida = trim((string)ob_get_clean());
				$ms = (int)round((microtime(true) - $t0) * 1000);
				if ($error !== '') {
					$res['ok'] = false;
					$res['error'] = $archivo . ': ' . $error;
					$this->bitacora('error', array('evento' => 'fallo', 'base' => $base, 'origen' => 'reaplicar', 'error' => $res['error'], 'version' => $version));
					$this->anotarEnBase($db, $v, $archivo, 'error', 'reaplicar', $res['error'], $ms, $version, $version);
					break;
				}
				$res['reaplicadas'][] = $archivo;
				$this->bitacora('info', array('evento' => 'aplicada', 'base' => $base, 'archivo' => $archivo, 'ms' => $ms,
					'origen' => 'reaplicar', 'salida' => mb_substr($salida, 0, 500)));
				$this->anotarEnBase($db, $v, $archivo, 'ok', 'reaplicar', $salida, $ms, $version, $version);
			}
		} catch (Throwable $e) {
			$res['ok'] = false;
			$res['error'] = $e->getMessage();
			$this->bitacora('error', array('evento' => 'fallo', 'base' => $base, 'origen' => 'reaplicar', 'error' => $res['error'], 'version' => $version));
		} finally {
			if ($cambiado) {
				if ($dbAntes === null) unset($this->CI->db); else $this->CI->db = $dbAntes;
				if ($forgeAntes === null) unset($this->CI->dbforge); else $this->CI->dbforge = $forgeAntes;
			}
			try {
				if ($timeoutAntes !== null) $db->query("SELECT set_config('lock_timeout', ?, false)", array($timeoutAntes));
				if ($candado) $db->query('SELECT pg_advisory_unlock(?)', array(self::CANDADO));
			} catch (Throwable $e) {
				log_message('error', 'MigracionesResto: no se pudo soltar el candado: ' . $e->getMessage());
			}
			$db->db_debug = $debugAntes;
		}
		return $res;
	}

	/**
	 * v1.118.0 (pedido del usuario): el SQL que ejecutaría una migración en esta base, para copiarlo y correrlo a mano.
	 * Corre su up() en una conexión aparte, dentro de una transacción que termina en ROLLBACK (MigracionSqlDb): anota lo
	 * que ejecuta y deshace todo. No cambia la base ni la versión. Nunca lanza.
	 *
	 * @return array ok, archivo, sentencias[], sql (todo junto), error, salida
	 */
	public function sqlDe($db, $archivo)
	{
		$res = array('ok' => false, 'archivo' => (string)$archivo, 'base' => is_object($db) ? (string)$db->database : '',
			'sentencias' => array(), 'sql' => '', 'error' => '', 'salida' => '');
		$todos = $this->archivos();
		$v = array_search((string)$archivo, $todos, true);
		if ($v === false) {
			$res['error'] = 'La migración no está en la carpeta de este sistema';
			return $res;
		}
		if (!is_object($db) || (string)$db->dbdriver !== 'postgre') {
			$res['error'] = 'Sin conexión a la base';
			return $res;
		}
		require_once APPPATH . 'libraries/MigracionSqlDb.php';
		$sqlDb = new MigracionSqlDb(array(
			'dsn' => '', 'hostname' => $db->hostname, 'port' => $db->port, 'username' => $db->username, 'password' => $db->password,
			'database' => $db->database, 'dbdriver' => 'postgre', 'dbprefix' => $db->dbprefix, 'pconnect' => false,
			'db_debug' => false, 'cache_on' => false, 'char_set' => $db->char_set, 'dbcollat' => $db->dbcollat, 'schema' => $db->schema,
			'save_queries' => false,
		));
		$dbAntes = isset($this->CI->db) ? $this->CI->db : null;
		$forgeAntes = isset($this->CI->dbforge) ? $this->CI->dbforge : null;
		$cambiado = false;
		ob_start();
		try {
			if (!$sqlDb->empezar()) throw new RuntimeException('No se pudo abrir la conexión para armar el SQL');
			$this->CI->db = $sqlDb;
			$cambiado = true;
			$this->CI->dbforge = $this->CI->load->dbforge($sqlDb, true);
			$this->CI->load->library('migration');   // define CI_Migration, la clase base de cada archivo
			include_once $this->carpeta . $archivo;
			$clase = 'Migration_' . ucfirst(strtolower(substr(basename($archivo, '.php'), 15)));
			if (!class_exists($clase, false)) throw new RuntimeException("el archivo no define la clase $clase");
			$m = new $clase();
			if (!method_exists($m, 'up')) throw new RuntimeException("$clase no tiene up()");
			$m->up();
			$res['ok'] = true;
		} catch (Throwable $e) {
			// Si la migración se cortó, igual se muestra lo anotado hasta ahí
			$res['error'] = $e->getMessage();
		} finally {
			$res['salida'] = mb_substr(trim((string)ob_get_clean()), 0, 2000);
			if ($cambiado) {
				if ($dbAntes === null) unset($this->CI->db); else $this->CI->db = $dbAntes;
				if ($forgeAntes === null) unset($this->CI->dbforge); else $this->CI->dbforge = $forgeAntes;
			}
			try { $sqlDb->terminar(); } catch (Throwable $e) { /* nada */ }
		}
		$res['sentencias'] = $sqlDb->sentencias;
		$partes = array();
		foreach ($sqlDb->sentencias as $q) {
			$q = rtrim(trim($q), " \t\n\r;");
			if ($q !== '') $partes[] = $q . ';';
		}
		$res['sql'] = $partes ? "-- " . $archivo . "\n-- SQL armado con el estado de la base " . (string)$db->database . " el " . date('d-m-Y H:i')
			. "\n-- Trae solo lo que le falta a esta base ahora. Si ya lo ejecutaste, vuelve a generarlo antes de repetirlo.\n\n" . implode("\n\n", $partes) . "\n" : '';
		return $res;
	}

	/**
	 * v1.118.0: migraciones cuyo último intento en esta base terminó en error (con la tabla de bitácora o, lo anterior,
	 * el registro del servidor). $filas viene de resumenBase, lo más nuevo primero.
	 */
	private function conError(array $filas)
	{
		$visto = array();
		$out = array();
		$archivos = $this->archivos();
		foreach ($filas as $f) {
			$a = (string)($f['archivo'] ?? '');
			if ($a === '' || isset($visto[$a])) continue;
			$visto[$a] = true;
			if (($f['resultado'] ?? '') !== 'error') continue;
			$out[] = array('archivo' => $a, 'version' => (string)($f['version'] ?? ''), 'fecha' => (string)($f['fecha'] ?? ''),
				'origen' => (string)($f['origen'] ?? ''), 'mensaje' => mb_substr((string)($f['mensaje'] ?? ''), 0, 2000),
				'existe' => in_array($a, $archivos, true));
		}
		return $out;
	}

	/** Una línea JSON por evento en application/logs/migraciones_AAAAMM.log (y los errores también en el log de CI). */
	private function bitacora($nivel, array $datos)
	{
		$datos = array('fecha' => date('Y-m-d H:i:s'), 'nivel' => $nivel) + $datos;
		if (isset($this->CI->session) && !is_cli()) {
			$datos['usuario'] = (string)$this->CI->session->userdata('nombre_usuario');
		}
		@file_put_contents(APPPATH . 'logs/migraciones_' . date('Ym') . '.log',
			json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, FILE_APPEND | LOCK_EX);
		if ($nivel === 'error') {
			log_message('error', 'MigracionesResto: ' . json_encode($datos, JSON_UNESCAPED_UNICODE));
		}
	}
}
