<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 10-12-2026 (app DataResto en React Native): pasa las operaciones de PrinterJob (las mismas que la Caja web le manda
 * al agente de impresión del equipo: Ticket_local, Comanda_local, precuenta, cierre, gaveta) a bytes ESC/POS.
 * Así el teléfono imprime por Bluetooth exactamente lo que imprime la Caja web, sin rearmar el documento en la app,
 * y el servidor puede dejarlo en la cola del agente de Windows del local (Mcola_impresion).
 *
 * Es lo inverso de Escpos_operaciones::convertir. Entiende:
 *   texto (una línea), textaling (left|center|right), fontbold, fontsize (1 normal, 2 doble alto, 3 triple alto,
 *   como el agente), feed (n líneas), cut, linea ({caracter, ancho}), pdf417 ({valor}: el TED, dibujado como imagen con
 *   Mdte::timbreMatriz, igual que Ticket_impresion), qr ({valor} o texto), texto_raster ({texto, font_size, bold, align}:
 *   en texto de la impresora, con el tamaño más cercano), abrir_gaveta y barcode (CODE128 / EAN13 / CODE39).
 *   img_url no se puede: la imagen la dibuja el navegador de la Caja; se omite y se informa en $omitidas.
 * El texto va en CP858 (acentos y ñ), como Ticket_impresion.
 */
class Operaciones_escpos
{
	/** Operaciones que no se pudieron pasar (img_url u otras desconocidas). */
	public $omitidas = array();

	/**
	 * @param array $ops   [{accion, valor}]
	 * @param int   $papel 58 u 80 (ancho de la imagen del timbre y de la raya)
	 * @return string bytes ESC/POS
	 */
	public function bytes(array $ops, $papel = 80)
	{
		$papel = (int)$papel === 58 ? 58 : 80;
		$cols = $papel === 58 ? 32 : 42;
		$this->omitidas = array();
		$b = "\x1b@\x1bt\x13";   // iniciar + CP858
		foreach ($ops as $op) {
			if (!is_array($op) || !isset($op['accion'])) continue;
			$v = array_key_exists('valor', $op) ? $op['valor'] : '';
			switch ((string)$op['accion']) {
				case 'texto':
					$b .= $this->t(is_scalar($v) ? (string)$v : '') . "\n";
					break;
				case 'textaling':
					$b .= "\x1ba" . chr($v === 'center' ? 1 : ($v === 'right' ? 2 : 0));
					break;
				case 'fontbold':
					$b .= "\x1bE" . chr($this->verdad($v) ? 1 : 0);
					break;
				case 'fontsize':
					$n = max(1, min(4, (int)$v));
					$b .= "\x1d!" . chr($n - 1);   // el agente agranda solo el alto
					break;
				case 'feed':
					$n = max(0, min(20, (int)$v));
					if ($n > 0) $b .= "\x1bd" . chr($n);
					break;
				case 'cut':
					$b .= "\x1dVB\x00";
					break;
				case 'linea':
					$c = is_array($v) && isset($v['caracter']) && (string)$v['caracter'] !== '' ? mb_substr((string)$v['caracter'], 0, 1) : '-';
					$ancho = is_array($v) && !empty($v['ancho']) ? max(1, min(64, (int)$v['ancho'])) : $cols;
					$b .= $this->t(str_repeat($c, $ancho)) . "\n";
					break;
				case 'pdf417':
					$ted = is_array($v) ? (string)($v['valor'] ?? '') : (string)$v;
					$b .= $this->pdf417($ted, $papel);
					break;
				case 'qr':
					$b .= $this->qr(is_array($v) ? (string)($v['valor'] ?? '') : (string)$v);
					break;
				case 'texto_raster':
					$b .= $this->textoRaster(is_array($v) ? $v : array('texto' => (string)$v));
					break;
				case 'abrir_gaveta':
					$b .= "\x1bp\x00\x19\xfa";
					break;
				case 'barcode':
					$b .= $this->barra(is_array($v) ? $v : array('valor' => (string)$v));
					break;
				default:
					$this->omitidas[] = (string)$op['accion'];
			}
		}
		// Deja la impresora en el formato normal para el próximo trabajo
		return $b . "\x1ba\x00\x1bE\x00\x1d!\x00";
	}

	private function verdad($v)
	{
		return $v === true || $v === 1 || $v === '1' || $v === 'true' || $v === 't';
	}

	private function t($s)
	{
		$s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$s);
		$r = @iconv('UTF-8', 'CP858//TRANSLIT//IGNORE', $s);
		return $r === false ? preg_replace('/[^\x20-\x7e]/', '?', $s) : $r;
	}

	/** texto_raster: el texto que el servicio 3.0 dibuja, en letra de la impresora con el alto más parecido. */
	private function textoRaster(array $v)
	{
		$alin = isset($v['align']) ? (string)$v['align'] : 'left';
		$tam = isset($v['font_size']) ? (int)$v['font_size'] : 24;
		$alto = $tam >= 44 ? 2 : ($tam >= 30 ? 1 : 0);
		$b = "\x1ba" . chr($alin === 'center' ? 1 : ($alin === 'right' ? 2 : 0)) . "\x1bE" . chr(!empty($v['bold']) ? 1 : 0) . "\x1d!" . chr($alto);
		foreach (preg_split('/\r?\n/', (string)($v['texto'] ?? '')) as $linea) $b .= $this->t($linea) . "\n";
		return $b . "\x1d!\x00\x1bE\x00";
	}

	/** Timbre electrónico como imagen de puntos (GS v 0), con la misma matriz y escala que Ticket_impresion. */
	private function pdf417($ted, $papel)
	{
		if ($ted === '' || stripos($ted, '<TED') === false) return '';
		$CI =& get_instance();
		$CI->load->model('Mdte');
		$puntos = $papel === 58 ? 384 : 512;
		$m = $CI->Mdte->timbreMatriz($ted, $puntos);
		if (!$m) return '';
		$cols = (int)$m['num_cols'];
		$filas = (int)$m['num_rows'];
		if ($cols <= 0 || $filas <= 0) return '';
		$ancho = min($puntos, $cols * 2);
		$escala = $ancho / $cols;
		$alto = (int)round($filas * $escala);
		$bytesFila = (int)ceil($ancho / 8);
		$out = "\x1ba\x01";
		for ($y0 = 0; $y0 < $alto; $y0 += 128) {
			$h = min(128, $alto - $y0);
			$datos = '';
			for ($y = $y0; $y < $y0 + $h; $y++) {
				$fila = $m['bcode'][min($filas - 1, (int)floor($y / $escala))];
				for ($xb = 0; $xb < $bytesFila; $xb++) {
					$byte = 0;
					for ($bit = 0; $bit < 8; $bit++) {
						$x = $xb * 8 + $bit;
						if ($x < $ancho && !empty($fila[min($cols - 1, (int)floor($x / $escala))])) $byte |= 0x80 >> $bit;
					}
					$datos .= chr($byte);
				}
			}
			$out .= "\x1dv0\x00" . chr($bytesFila & 0xFF) . chr($bytesFila >> 8) . chr($h & 0xFF) . chr($h >> 8) . $datos;
		}
		return $out . "\n";
	}

	/** QR modelo 2 (GS ( k), módulo 6, corrección M. */
	private function qr($texto)
	{
		if ($texto === '') return '';
		$d = mb_convert_encoding($texto, 'UTF-8');
		$len = strlen($d) + 3;
		return "\x1ba\x01"
			. "\x1d(k\x04\x00\x31\x41\x32\x00"
			. "\x1d(k\x03\x00\x31\x43\x06"
			. "\x1d(k\x03\x00\x31\x45\x31"
			. "\x1d(k" . chr($len & 0xFF) . chr($len >> 8) . "\x31\x50\x30" . $d
			. "\x1d(k\x03\x00\x31\x51\x30\n";
	}

	private function barra(array $v)
	{
		$tipo = strtoupper((string)($v['tipo'] ?? 'CODE128'));
		$valor = (string)($v['valor'] ?? '');
		if ($valor === '') return '';
		$b = "\x1ba\x01\x1dh\x50\x1dw\x02\x1dH\x02";
		if ($tipo === 'EAN13' && preg_match('/^\d{12,13}$/', $valor)) return $b . "\x1dk\x43" . chr(strlen($valor)) . $valor . "\n";
		if ($tipo === 'CODE39') return $b . "\x1dk\x45" . chr(strlen($valor)) . $valor . "\n";
		$d = '{B' . substr($valor, 0, 250);
		return $b . "\x1dk\x49" . chr(strlen($d)) . $d . "\n";
	}
}
