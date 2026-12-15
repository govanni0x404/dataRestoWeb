<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.98.0 (pedido del usuario: "que el máximo de decimales que se muestren sea 3, no que redondee"): cantidades, stocks
 * y totales se muestran con 3 decimales como máximo, CORTANDO lo que sobra (2,34567 -> 2,345; 0,9999 -> 0,999).
 * Solo para mostrar (pantallas, tickets, comandas, PDF): los cálculos y lo que se graba siguen con todos sus decimales.
 * Igual que restoCortar3() de assets/js/decimales.js. Se carga sola (config/autoload.php).
 * Los datos que van al SII (models/Mdte.php) no usan esto: siguen como antes.
 */

if (!function_exists('cortar_decimales')) {
	/** Número cortado a $max decimales, sin redondear. Antes limpia el ruido del computador (2,9999999999 -> 3). */
	function cortar_decimales($n, $max = 3)
	{
		$n = (float)$n;
		if (!is_finite($n)) return 0.0;
		$s = number_format($n, 9, '.', '');
		$p = strpos($s, '.');
		$r = (float)($p === false ? $s : substr($s, 0, $p + 1 + (int)$max));
		return $r == 0 ? 0.0 : $r;   // sin "-0"
	}
}

if (!function_exists('decimales_max3')) {
	/**
	 * Texto con hasta 3 decimales, sin ceros sobrantes: 1,5 -> "1,5"; 2 -> "2"; 2,34567 -> "2,345".
	 * $decimal y $miles como en number_format (por defecto coma decimal y sin separador de miles, como los tickets).
	 */
	function decimales_max3($n, $decimal = ',', $miles = '')
	{
		return rtrim(rtrim(number_format(cortar_decimales($n, 3), 3, $decimal, $miles), '0'), $decimal);
	}
}
