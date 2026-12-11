<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * v1.80.0 (pedido del usuario: "añadir logs a lo que no se puede saber en caso de dar error"): cada línea ERROR del
 * registro lleva al final de quién es: [empresa=… usuario=… ruta=… ip=…]. Antes decía solo el error y, con muchas
 * empresas en el mismo servidor, no se sabía a cuál le pasó. La pestaña Configuraciones > Registros filtra por empresa
 * con esta marca. Solo errores (el resto de niveles queda igual). La ruta va sin ?parámetros (pueden traer claves).
 *
 * También cuenta cuántos errores anotó esta petición (Permisos::registrar500 anota las respuestas 500 que nadie anotó).
 */
class MY_Log extends CI_Log
{
	/** Errores anotados en esta petición. */
	public static $errores = 0;

	/** v1.80.1: tamaño del archivo de hoy, medido una vez por petición (null = aún no). */
	private static $tamanoHoy = null;

	public function write_log($level, $msg)
	{
		$esError = strtoupper((string)$level) === 'ERROR';
		if ($esError) self::$errores++;
		// v1.80.1 (pedido del usuario: "no quiero tener un archivo con miles de líneas y que pese mucho")
		if (self::$tamanoHoy === null) self::$tamanoHoy = $this->revisarArchivos();
		$max = self::maxBytes();
		if (self::$tamanoHoy >= 3 * $max) return false;            // lleno: ya no se escribe nada más hoy
		if (self::$tamanoHoy >= $max && !$esError) return false;    // sobre el límite: solo errores
		if ($esError) $msg = rtrim((string)$msg) . ' ' . self::contexto();
		$r = parent::write_log($level, $msg);
		if ($r) self::$tamanoHoy += strlen((string)$msg) + 40;
		return $r;
	}

	/** Días que se guardan los registros (RESTO_LOG_DIAS, 1-365; 30 por defecto). */
	public static function dias()
	{
		$n = (int)getenv('RESTO_LOG_DIAS');
		return $n >= 1 && $n <= 365 ? $n : 30;
	}

	/**
	 * Límite del archivo de un día (RESTO_LOG_MAX_MB, 1-500; 20 MB por defecto). Pasado el límite solo se anotan los
	 * errores; al triple ya no se anota nada más ese día (un error que se repite sin parar no llena el disco).
	 */
	public static function maxBytes()
	{
		$n = (int)getenv('RESTO_LOG_MAX_MB');
		return ($n >= 1 && $n <= 500 ? $n : 20) * 1048576;
	}

	/**
	 * Tamaño del archivo de hoy. La primera anotación del día (el archivo aún no existe) borra los log-AAAA-MM-DD de
	 * más de dias() días: así se limpia una vez al día, sin tarea programada.
	 */
	private function revisarArchivos()
	{
		$hoy = $this->_log_path . 'log-' . date('Y-m-d') . '.' . $this->_file_ext;
		if (is_file($hoy)) return (int)@filesize($hoy);
		$limite = date('Y-m-d', strtotime('-' . self::dias() . ' days'));
		foreach (glob($this->_log_path . 'log-*.' . $this->_file_ext) ?: array() as $f) {
			if (preg_match('/log-(\d{4}-\d{2}-\d{2})\./', basename($f), $m) && $m[1] < $limite) @unlink($f);
		}
		return 0;
	}

	/** [empresa=… usuario=… ruta=… ip=…] de la petición actual ('' en la consola). */
	public static function contexto()
	{
		if (PHP_SAPI === 'cli') return '[consola]';
		// $_SESSION sigue con los datos aunque la sesión ya se haya soltado (session_write_close)
		$s = (isset($_SESSION) && is_array($_SESSION)) ? $_SESSION : array();
		$limpio = function ($v, $max) {
			$v = preg_replace('/[\x00-\x1F\x7F\]\[]+/u', ' ', (string)$v);
			return mb_substr(trim($v), 0, $max);
		};
		$ruta = isset($_SERVER['REQUEST_URI']) ? strtok((string)$_SERVER['REQUEST_URI'], '?') : '';
		$ruta = preg_replace('#^.*?/index\.php/?#', '', (string)$ruta);
		$partes = array(
			'empresa=' . $limpio(isset($s['nombre_conexion']) ? $s['nombre_conexion'] : '-', 40),
			'usuario=' . $limpio(isset($s['nombre_usuario']) ? $s['nombre_usuario'] : '-', 40),
			'ruta=' . (isset($_SERVER['REQUEST_METHOD']) ? $limpio($_SERVER['REQUEST_METHOD'], 7) . ' ' : '') . $limpio($ruta !== '' ? $ruta : '/', 120),
			'ip=' . $limpio(isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '-', 45),
		);
		return '[' . implode(' ', $partes) . ']';
	}
}
