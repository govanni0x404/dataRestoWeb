<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026: llamadas HTTP de DataRestoWeb al monitor de cocina (KDS, appMonitorCocinaKDs). Adaptado de
 * appMonitorCocinaKDs/integrations/mipdv (Kds_core.php). PHP puro con cURL: lo usa libraries/Kds_resto.php.
 *
 * Cada método devuelve ['ok' => bool, 'status' => int, 'permanente' => bool, 'error' => ?string, 'codigo' => ?string,
 * 'json' => ?array]. 4xx (salvo 408 y 429) es permanente: reintentar no lo arregla.
 */
class Kds_core
{
	const TIMEOUT_RAPIDO = 2;   // s: envío apenas se graba, para no frenar la caja
	const TIMEOUT_NORMAL = 10;  // s: consola (KdsCli) y pantalla de configuración
	const TOLERANCIA_FIRMA = 300;

	/** @var callable|null fn($metodo, $url, array $headers, ?string $cuerpo, int $timeout): [status, body] (pruebas) */
	public $http;

	public function __construct($http = null)
	{
		$this->http = $http;
	}

	/** Canjea el código de 6 caracteres del admin del KDS (system "resto"). Lanza RuntimeException con el motivo. */
	public function vincular($urlKds, $codigo, $webhookUrl, $etiqueta)
	{
		$base = rtrim(preg_replace('#/api/v1/?$#', '', trim((string)$urlKds)), '/');
		$cuerpo = json_encode(array('code' => strtoupper(preg_replace('/[\s\-]+/', '', (string)$codigo)), 'system' => 'resto',
			'webhook_url' => $webhookUrl, 'label' => mb_substr((string)$etiqueta, 0, 80)), JSON_UNESCAPED_UNICODE);
		$r = $this->llamar('POST', $base . '/api/v1/link/redeem', array(), $cuerpo, self::TIMEOUT_NORMAL);
		if (!$r['ok']) {
			throw new RuntimeException($r['status'] === 404 ? 'El KDS no aceptó el código: está mal escrito, venció o ya se usó. Genera otro en el admin del KDS.'
				: ($r['error'] ?: 'No se pudo conectar con el KDS'));
		}
		return $r['json'];
	}

	public function contexto($apiBase, $clave)
	{
		return $this->llamar('GET', rtrim($apiBase, '/') . '/context', $this->auth($clave), null, self::TIMEOUT_NORMAL);
	}

	public function crear($apiBase, $clave, array $cuerpo, $idempotencia, $timeout)
	{
		return $this->llamar('POST', rtrim($apiBase, '/') . '/orders', array_merge($this->auth($clave), array('Idempotency-Key: ' . $idempotencia)),
			json_encode($cuerpo, JSON_UNESCAPED_UNICODE), $timeout);
	}

	/** PUT: reemplaza las líneas (el KDS marca AGREGADO / CAMBIÓ / QUITADO). */
	public function reemplazar($apiBase, $clave, $externalId, array $cuerpo, $timeout)
	{
		return $this->llamar('PUT', rtrim($apiBase, '/') . '/orders/ext:' . rawurlencode($externalId), $this->auth($clave),
			json_encode($cuerpo, JSON_UNESCAPED_UNICODE), $timeout);
	}

	/** Estado desde el origen: cancelled, delivered o ready. */
	public function estado($apiBase, $clave, $externalId, $estado, $motivo, $timeout)
	{
		return $this->llamar('POST', rtrim($apiBase, '/') . '/orders/ext:' . rawurlencode($externalId) . '/status', $this->auth($clave),
			json_encode(array('status' => $estado, 'reason' => mb_substr((string)$motivo, 0, 200)), JSON_UNESCAPED_UNICODE), $timeout);
	}

	/** Verifica `KDS-Signature: t=<unix>,v1=<hex HMAC-SHA256(secreto, "t.cuerpo")>`. */
	public static function verificarFirma($secreto, $cuerpo, $cabecera, $tolerancia = self::TOLERANCIA_FIRMA, $ahora = null)
	{
		if (!$secreto || !$cabecera) return false;
		$p = array();
		foreach (explode(',', (string)$cabecera) as $par) {
			$kv = explode('=', trim($par), 2);
			if (count($kv) === 2) $p[$kv[0]] = $kv[1];
		}
		if (!isset($p['t'], $p['v1']) || !ctype_digit($p['t'])) return false;
		$ahora = $ahora === null ? time() : $ahora;
		if (abs($ahora - (int)$p['t']) > $tolerancia) return false;
		return hash_equals(hash_hmac('sha256', $p['t'] . '.' . $cuerpo, $secreto), $p['v1']);
	}

	/** Espera antes del siguiente intento: 15 s, 30 s, 1, 2, 5, 10, 30 min, 1 h. */
	public static function espera($intentos)
	{
		$e = array(15, 30, 60, 120, 300, 600, 1800, 3600);
		return $e[min(max(0, (int)$intentos - 1), count($e) - 1)];
	}

	// ---------------------------------------------------------------------

	private function auth($clave)
	{
		return array('Authorization: Bearer ' . $clave);
	}

	private function llamar($metodo, $url, array $headers, $cuerpo, $timeout)
	{
		$headers[] = 'Accept: application/json';
		if ($cuerpo !== null) $headers[] = 'Content-Type: application/json';
		if ($this->http) {
			list($status, $body) = call_user_func($this->http, $metodo, $url, $headers, $cuerpo, $timeout);
		} else {
			$ch = curl_init($url);
			curl_setopt_array($ch, array(
				CURLOPT_CUSTOMREQUEST => $metodo,
				CURLOPT_HTTPHEADER => array_merge($headers, array('User-Agent: DataRestoWeb-MonitorCocina/1.0')),
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_CONNECTTIMEOUT => min(2, (int)$timeout),
				CURLOPT_TIMEOUT => (int)$timeout,
				CURLOPT_FOLLOWLOCATION => false,
			));
			if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $cuerpo);
			$body = curl_exec($ch);
			$error = $body === false ? curl_error($ch) : '';
			$status = $body === false ? 0 : (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($body === false) $body = '';
			if ($status === 0) return array('ok' => false, 'status' => 0, 'permanente' => false, 'codigo' => 'sin_conexion',
				'error' => 'Sin conexión con el monitor de cocina' . ($error !== '' ? ' (' . $error . ')' : ''), 'json' => null);
		}
		$j = json_decode((string)$body, true);
		if ($status >= 200 && $status < 300) {
			return array('ok' => true, 'status' => $status, 'permanente' => false, 'codigo' => null, 'error' => null, 'json' => is_array($j) ? $j : null);
		}
		$codigo = isset($j['error']['code']) ? (string)$j['error']['code'] : null;
		$msg = isset($j['error']['message']) ? (string)$j['error']['message'] : ($status ? 'HTTP ' . $status : 'Sin conexión con el monitor de cocina');
		return array('ok' => false, 'status' => (int)$status, 'codigo' => $codigo, 'error' => $msg, 'json' => is_array($j) ? $j : null,
			'permanente' => $status >= 400 && $status < 500 && !in_array((int)$status, array(408, 429), true));
	}
}
