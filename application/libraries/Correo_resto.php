<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Correos de la caja (cierre de caja, anulaciones, prueba) con el servidor de correo guardado en la configuración del
 * cliente (configuracion.servidor_correo, puerto_correo, correo_sistema, clave_correo_electronico, correo_ssl), el mismo
 * que usa el POS de escritorio. Los destinatarios son los de Configuraciones > Informes por correo (separados por coma).
 * Nunca corta lo que se estaba haciendo: si el correo falla, devuelve [false, motivo] y queda en el log.
 */
class Correo_resto
{
	/** Datos del servidor de correo de la base del cliente. */
	public function servidor($db)
	{
		$cols = array();
		foreach ($db->list_fields('configuracion') as $c) $cols[$c] = true;
		$quiero = array('servidor_correo', 'puerto_correo', 'correo_sistema', 'clave_correo_electronico', 'correo_ssl', 'correo_electronico');
		$sel = array_values(array_filter($quiero, function ($c) use ($cols) { return isset($cols[$c]); }));
		if (!$sel) return array();
		$f = $db->query('SELECT ' . implode(', ', $sel) . ' FROM configuracion LIMIT 1')->row_array();
		return is_array($f) ? $f : array();
	}

	/** "a@x.cl, b@y.cl" => ['a@x.cl', 'b@y.cl'] (solo los válidos). */
	public static function destinatarios($texto)
	{
		$res = array();
		foreach (preg_split('/[,;\s]+/', (string)$texto) as $c) {
			$c = trim($c);
			if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL)) $res[strtolower($c)] = $c;
		}
		return array_values($res);
	}

	/**
	 * Envía un correo HTML. $para = texto con correos separados por coma (si es null, los de Configuraciones).
	 * Devuelve [ok, detalle].
	 */
	public function enviar($CI, $db, $asunto, $html, $para = null)
	{
		try {
			$s = $this->servidor($db);
			$destinos = self::destinatarios($para === null ? (isset($s['correo_electronico']) ? $s['correo_electronico'] : '') : $para);
			if (!$destinos) return array(false, 'No hay correos de destino (Configuraciones > Informes por correo)');
			$cuentas = $this->cuentas($s);
			if (!$cuentas) return array(false, 'Falta el servidor de correo (Configuraciones > Informes por correo > Servidor de correo, o MIPDV_SMTP_* en el servidor)');
			// v1.65.4: primero la cuenta de la empresa; si el servidor la rechaza, la del servidor web (MIPDV_SMTP_*)
			$fallas = array();
			foreach ($cuentas as $c) {
				list($ok, $motivo) = $this->enviarCon($CI, $c, $destinos, $asunto, $html);
				if ($ok) {
					return array(true, 'Enviado a ' . implode(', ', $destinos) . (count($cuentas) > 1 && $fallas ? ' (con ' . $c['nombre'] . ', porque ' . implode('; ', $fallas) . ')' : ''));
				}
				$fallas[] = $c['nombre'] . ': ' . $motivo;
			}
			return array(false, 'No se pudo enviar. ' . implode('. ', $fallas) . '.');
		} catch (Throwable $e) {
			log_message('error', 'Correo_resto: ' . $e->getMessage());
			return array(false, 'No se pudo enviar el correo: ' . $e->getMessage());
		}
	}

	/**
	 * v1.65.4: cuentas con que se puede enviar, en orden: la de la empresa (configuracion, la misma del POS) y la del
	 * servidor web (MIPDV_SMTP_* del .env.php, la de "¿Olvidaste tu contraseña?"). Sin servidor o sin usuario no cuenta.
	 */
	public function cuentas(array $s)
	{
		$res = array();
		$host = trim((string)(isset($s['servidor_correo']) ? $s['servidor_correo'] : ''));
		$usuario = trim((string)(isset($s['correo_sistema']) ? $s['correo_sistema'] : ''));
		if ($host !== '' && $usuario !== '') {
			$puerto = (int)(isset($s['puerto_correo']) ? $s['puerto_correo'] : 0) ?: 587;
			$ssl = isset($s['correo_ssl']) && ($s['correo_ssl'] === 't' || $s['correo_ssl'] === true);
			$res[] = array('nombre' => 'la cuenta de la empresa', 'host' => $host, 'usuario' => $usuario, 'puerto' => $puerto,
				'clave' => (string)(isset($s['clave_correo_electronico']) ? $s['clave_correo_electronico'] : ''),
				'cifrado' => $ssl || $puerto === 465 ? 'ssl' : ($puerto === 587 ? 'tls' : ''));
		}
		$env = function ($k, $d = '') { return trim(function_exists('_resto_env_raw') ? (string)_resto_env_raw($k, $d) : (string)(getenv($k) ?: $d)); };
		$host = $env('MIPDV_SMTP_HOST');
		$usuario = $env('MIPDV_SMTP_USER');
		if ($host !== '' && $usuario !== '') {
			$puerto = (int)$env('MIPDV_SMTP_PORT', '465') ?: 465;
			$cifrado = strtolower($env('MIPDV_SMTP_CRYPTO', $puerto === 465 ? 'ssl' : 'tls'));
			$res[] = array('nombre' => 'la cuenta del servidor', 'host' => $host, 'usuario' => $usuario, 'puerto' => $puerto,
				'clave' => (string)(function_exists('_resto_env_raw') ? _resto_env_raw('MIPDV_SMTP_PASS', '') : getenv('MIPDV_SMTP_PASS')),
				'cifrado' => in_array($cifrado, array('ssl', 'tls'), true) ? $cifrado : '');
		}
		return $res;
	}

	/** Un intento con una cuenta. Devuelve [ok, motivo en palabras simples]. */
	private function enviarCon($CI, array $c, array $destinos, $asunto, $html)
	{
		// Un CI_Email nuevo por cuenta: el compartido ($CI->email) deja abierta la conexión de un intento fallido y el
		// siguiente intento volvía a hablar con el mismo servidor en vez de conectarse al de respaldo
		$CI->load->library('email');
		$correo = new CI_Email();
		$correo->initialize(array(
			'protocol' => 'smtp',
			'smtp_host' => $c['host'],
			'smtp_user' => $c['usuario'],
			'smtp_pass' => $c['clave'],
			'smtp_port' => $c['puerto'],
			'smtp_crypto' => $c['cifrado'],
			'smtp_timeout' => 10,
			'mailtype' => 'html',
			'charset' => 'utf-8',
			'newline' => "\r\n",
			'crlf' => "\r\n",
			'wordwrap' => false,
		));
		$correo->from($c['usuario'], 'DataRestoWeb');
		$correo->to($destinos);
		$correo->subject($asunto);
		$correo->message($html);
		if (@$correo->send(false)) return array(true, '');
		$detalle = trim(strip_tags((string)$correo->print_debugger(array())));
		log_message('error', 'Correo_resto: no se pudo enviar "' . $asunto . '" con ' . $c['nombre'] . ' (' . $c['host'] . ':' . $c['puerto'] . '): ' . self::motivo($detalle));
		return array(false, self::motivo($detalle));
	}

	/** v1.65.4: la respuesta del servidor de correo en palabras simples (nunca trae la clave). */
	public static function motivo($detalle)
	{
		$d = (string)$detalle;
		if (preg_match('/\b535\b|authentication (data|failed)|Incorrect authentication|Username and Password not accepted/i', $d)) return 'el usuario o la clave del correo no son correctos (535)';
		if (preg_match('/Unable to connect|fsockopen|Connection (refused|timed out)|getaddrinfo|php_network/i', $d)) return 'no se pudo conectar con el servidor de correo (revisa el servidor y el puerto)';
		if (preg_match('/STARTTLS|crypto|SSL|certificate/i', $d) && !preg_match('/\b250\b.*\b250\b/s', $d)) return 'falló la conexión segura (prueba otro puerto: 465 con SSL o 587 sin SSL)';
		if (preg_match('/\b55[0-4]\b/', $d)) return 'el servidor rechazó el remitente o el destinatario (55x)';
		if (preg_match('/\b(421|45\d)\b/', $d)) return 'el servidor está ocupado o limitó los envíos; intenta más tarde (4xx)';
		return 'el servidor de correo no aceptó el envío';
	}
}
