<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026: utilidades comunes de la integración con el tótem y el monitor de cocina (KDS).
 *
 * - Cifrado de las claves de otros sistemas (la del KDS, la de retorno de TotemOne) con RESTO_INTEGRACION_KEY
 *   (64 hexadecimales), igual que la API Key del DTE con RESTO_DTE_TOKEN_KEY. Nunca vuelven al navegador.
 * - Localizador firmado de una base ("<servidor>|<base>" en hexadecimal + 16 hex de HMAC con RESTO_INTEGRACION_SECRET):
 *   las llamadas sin sesión (webhook del KDS) dicen así a qué base van, sin poder apuntar a otra.
 */

if (!function_exists('integracion_env')) {
	function integracion_env($nombre)
	{
		return trim(function_exists('_resto_env_raw') ? (string)_resto_env_raw($nombre, '') : (string)getenv($nombre));
	}
}

if (!function_exists('integracion_secreto')) {
	/** RESTO_INTEGRACION_SECRET (mínimo 32 caracteres) o null. */
	function integracion_secreto()
	{
		$s = integracion_env('RESTO_INTEGRACION_SECRET');
		return strlen($s) >= 32 ? $s : null;
	}
}

if (!function_exists('integracion_cifrador')) {
	/** Librería encryption de CI con RESTO_INTEGRACION_KEY, o null si falta o no tiene 64 hexadecimales. */
	function integracion_cifrador()
	{
		$hex = integracion_env('RESTO_INTEGRACION_KEY');
		if (!preg_match('/^[0-9a-fA-F]{64}$/', $hex)) return null;
		$CI =& get_instance();
		$CI->load->library('encryption');
		$CI->encryption->initialize(array('driver' => 'openssl', 'cipher' => 'aes-256', 'mode' => 'cbc', 'key' => hex2bin($hex)));
		return $CI->encryption;
	}
}

if (!function_exists('integracion_cifrar')) {
	/** Texto cifrado, o false si falta RESTO_INTEGRACION_KEY. */
	function integracion_cifrar($texto)
	{
		$c = integracion_cifrador();
		return $c ? $c->encrypt((string)$texto) : false;
	}
}

if (!function_exists('integracion_descifrar')) {
	/** Texto descifrado, o '' si falta la variable o no se pudo (¿cambió RESTO_INTEGRACION_KEY?). */
	function integracion_descifrar($cifrado)
	{
		if ($cifrado === null || $cifrado === '') return '';
		$c = integracion_cifrador();
		if (!$c) {
			log_message('error', 'integracion_descifrar: falta RESTO_INTEGRACION_KEY en el entorno');
			return '';
		}
		$t = $c->decrypt((string)$cifrado);
		if ($t === false) {
			log_message('error', 'integracion_descifrar: no se pudo descifrar (¿cambió RESTO_INTEGRACION_KEY?)');
			return '';
		}
		return $t;
	}
}

if (!function_exists('integracion_localizador')) {
	/** "<hex de servidor|base>.<firma>" para una URL sin sesión. $proposito separa usos (ej. "kds|3"). null sin secreto. */
	function integracion_localizador($srv, $bd, $proposito)
	{
		$secreto = integracion_secreto();
		if ($secreto === null) return null;
		$loc = bin2hex($srv . '|' . $bd);
		return $loc . '.' . substr(hash_hmac('sha256', $proposito . '|' . $loc, $secreto), 0, 16);
	}
}

if (!function_exists('integracion_leer_localizador')) {
	/** [servidor, base] si el localizador es válido para ese propósito; null si no. */
	function integracion_leer_localizador($localizador, $proposito)
	{
		$secreto = integracion_secreto();
		if ($secreto === null || !is_string($localizador) || !preg_match('/^([0-9a-f]{6,400})\.([0-9a-f]{16})$/', $localizador, $m)
			|| strlen($m[1]) % 2 !== 0) {
			return null;
		}
		if (!hash_equals(substr(hash_hmac('sha256', $proposito . '|' . $m[1], $secreto), 0, 16), $m[2])) return null;
		$par = explode('|', (string)hex2bin($m[1]), 2);
		return count($par) === 2 ? $par : null;
	}
}
