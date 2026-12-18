<?php
defined('BASEPATH') or exit('No direct script access allowed');

require_once FCPATH . 'fpdf/fpdf.php';

/** Hoja del cierre: pie con la versión, el título y "Página X de Y" en todas las páginas. */
class Cierre_pdf_hoja extends FPDF
{
	public $pie = '';
	public $version = '';

	public function Footer()
	{
		$this->SetY(-12);
		$this->SetDrawColor(200, 200, 200);
		$this->Line(12, $this->GetY() - 1, $this->GetPageWidth() - 12, $this->GetY() - 1);
		$this->SetFont('Arial', '', 7.5);
		$this->SetTextColor(90, 90, 90);
		$w = ($this->GetPageWidth() - 24) / 3;
		$this->Cell($w, 5, Cierre_pdf::t('DataResto Web ' . $this->version), 0, 0, 'L');
		$this->Cell($w, 5, Cierre_pdf::t($this->pie), 0, 0, 'C');
		$this->Cell($w, 5, Cierre_pdf::t('Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'R');
		$this->SetTextColor(0, 0, 0);
	}
}

/**
 * v1.62.0 (pedido del usuario: "revisa el cierre de caja... el pdf tiene otro logo viejo... que salga detallado y
 * correcto todo, que muestre diferencias o ganancias"): informe del cierre en PDF tamaño carta.
 * Usa los mismos datos que el ticket del cierre (Mcaja::datosCierre / datosCierreVarias), así el PDF y el papel
 * dicen lo mismo. Respeta Configuraciones > Imprimir cierre de caja (créditos, cortesías, ingresos y egresos,
 * anulaciones).
 */
class Cierre_pdf
{
	const VERDE = array(67, 160, 71);
	const ROJO = array(198, 40, 40);
	const NARANJO = array(230, 120, 0);

	/** @var Cierre_pdf_hoja */
	private $pdf;
	private $ancho;   // ancho útil (mm)
	private $config = array();

	/** Texto UTF-8 a la codificación de las fuentes del PDF (Windows-1252). */
	public static function t($s)
	{
		$r = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$s);
		return $r === false ? mb_convert_encoding((string)$s, 'ISO-8859-1', 'UTF-8') : $r;
	}

	public static function plata($n)
	{
		return ($n < 0 ? '-' : '') . '$' . number_format(abs((float)$n), 0, ',', '.');
	}

	private static function cant($n)
	{
		return decimales_max3((float)$n, ',', '.');
	}

	private static function conSigno($n)
	{
		return $n ? ($n > 0 ? '+' : '') . self::plata($n) : '$0';
	}

	private static function minutos($m)
	{
		if ($m === null) return '-';
		if ($m < 60) return $m . ' min';
		return intdiv($m, 60) . ' h ' . str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT) . ' min';
	}

	private function ver($k)
	{
		return !isset($this->config[$k]) || $this->config[$k];
	}

	/**
	 * Arma el PDF y lo devuelve como texto.
	 * $d: Mcaja::datosCierre() (una caja) o Mcaja::datosCierreVarias() (varias: trae 'cajas').
	 * $extra: ['desde' => ..., 'hasta' => ..., 'version' => '1.62.0']
	 */
	public function generar($d, $extra = array())
	{
		$this->config = isset($d['config']) ? $d['config'] : array();
		$varias = isset($d['cajas']);
		$c = $d['caja'];
		$r = $d['resumen'];
		$det = isset($d['detalle']) ? $d['detalle'] : array();
		$cerrada = !empty($d['cerrada']);

		$pdf = $this->pdf = new Cierre_pdf_hoja('P', 'mm', 'Letter');
		$pdf->version = isset($extra['version']) ? $extra['version'] : '';
		$pdf->pie = $varias ? 'Cierre consolidado (' . count($d['cajas']) . ' cajas)' : ($cerrada ? 'Cierre de caja N° ' : 'Informe X caja N° ') . (int)$c->id_caja;
		$pdf->SetTitle(self::t($pdf->pie), false);
		$pdf->SetAuthor('DataResto Web');
		$pdf->SetMargins(12, 12, 12);
		$pdf->SetAutoPageBreak(true, 16);
		$pdf->AliasNbPages();
		$pdf->AddPage();
		$this->ancho = $pdf->GetPageWidth() - 24;

		$this->encabezado($d['empresa']);

		// ---- Título ----
		$pdf->SetFont('Arial', 'B', 16);
		$titulo = $varias ? 'CIERRE DE CAJA CONSOLIDADO' : ($cerrada ? 'CIERRE DE CAJA N° ' . (int)$c->id_caja : 'INFORME X - CAJA N° ' . (int)$c->id_caja);
		$pdf->Cell(0, 8, self::t($titulo), 0, 1, 'C');
		$pdf->SetFont('Arial', '', 9);
		if ($varias) {
			$ids = implode(', ', array_map(function ($x) { return (int)$x->id_caja; }, $d['cajas']));
			$pdf->MultiCell(0, 4.5, self::t(count($d['cajas']) . (count($d['cajas']) === 1 ? ' caja' : ' cajas') . ': N° ' . $ids), 0, 'C');
			if (!empty($d['abiertas'])) $pdf->MultiCell(0, 4.5, self::t('No se suman las cajas abiertas: N° ' . implode(', ', $d['abiertas']) . ' (todavía no se cierran).'), 0, 'C');
		} elseif (!$cerrada) {
			$pdf->Cell(0, 5, self::t('Caja abierta: resumen parcial, todavía no se cierra.'), 0, 1, 'C');
		}
		$pdf->Ln(2);

		// ---- Datos de la caja ----
		if ($varias) {
			$cajeros = array();
			foreach ($d['cajas'] as $x) if ($x->nombre_usuario !== '') $cajeros[$x->nombre_usuario] = true;
			$datos = array(
				array('Desde', isset($extra['desde']) ? $extra['desde'] : ''), array('Hasta', isset($extra['hasta']) ? $extra['hasta'] : ''),
				array('Cajeros', implode(', ', array_keys($cajeros))), array('Emitido', date('d/m/Y H:i')),
			);
		} else {
			$cc = isset($r['caja_control']) && $r['caja_control'] ? $r['caja_control']['nombre_caja'] : '';
			$datos = array(
				array('Cajero', $c->nombre_usuario), array('Turno', isset($c->nombre_turno) && $c->nombre_turno !== '' ? $c->nombre_turno : '-'),
				array('Apertura', $c->apertura), array($cerrada ? 'Cierre' : 'Emitido', $cerrada ? $c->cierre_texto : date('d/m/Y H:i')),
			);
			if ($cc !== '') $datos[] = array('Caja', $cc);
		}
		$this->cuadroDatos($datos);

		// ---- Resultado: la diferencia, lo primero que se mira ----
		$efContado = null;
		foreach ($d['formas'] as $f) if ($f['efectivo']) $efContado = (int)$f['rendido'];
		if ($cerrada) {
			$dif = $varias ? (int)$d['diferencia'] : (int)$c->diferencia;
			$this->resultado($dif, (int)$r['efectivo_esperado'], $efContado);
			// v1.124.0 (pedido del usuario): por qué no cuadra, en palabras simples, justo debajo del resultado
			if (!empty($d['explicacion'])) $this->porQue($d['explicacion']);
		}

		// ---- Resumen de ventas ----
		$this->seccion('RESUMEN DE VENTAS');
		$filas = array();
		$filas[] = array('Ventas (' . (int)$r['cantidad_ventas'] . ')', self::plata($r['ventas'] + $r['devoluciones']));
		if ($r['cantidad_devoluciones']) $filas[] = array('Devoluciones / notas de crédito (' . (int)$r['cantidad_devoluciones'] . ')', self::plata(-$r['devoluciones']));
		$filas[] = array('VENTA TOTAL', self::plata($r['ventas']), 'B');
		if ($r['descuentos']) $filas[] = array('Descuentos otorgados', self::plata($r['descuentos']));
		if ($this->ver('cierre_creditos') && !empty($r['creditos'])) $filas[] = array('Créditos a clientes (fiado)', self::plata($r['creditos']));
		if ($this->ver('cierre_cortesias') && $r['cortesias']) $filas[] = array('Cortesías', self::plata($r['cortesias']));
		if ($this->ver('cierre_anulaciones') && $r['anuladas']) $filas[] = array('Ventas anuladas', (string)(int)$r['anuladas']);
		if ($r['propinas']) $filas[] = array('Propinas (se pagan a los garzones)', self::plata($r['propinas']));
		if (!empty($r['pagos_credito'])) $filas[] = array('Pagos de créditos recibidos', self::plata($r['pagos_credito']));
		if ($this->ver('cierre_ingresos') && $r['ingresos']) $filas[] = array('Ingresos de dinero', self::plata($r['ingresos']));
		if ($this->ver('cierre_ingresos') && $r['egresos']) $filas[] = array('Retiros de dinero', self::plata(-$r['egresos']));
		$this->pares($filas);

		// ---- Formas de pago: sistema / rendido / diferencia ----
		$this->seccion('FORMAS DE PAGO');
		if ($cerrada) {
			$w = array($this->ancho - 3 * 38, 38, 38, 38);
			$this->filaTabla($w, array('Forma de pago', 'Sistema', 'Rendido', 'Diferencia'), array('L', 'R', 'R', 'R'), 'cab');
			$tS = 0; $tR = 0;
			foreach ($d['formas'] as $f) {
				$dif = (int)$f['rendido'] - (int)$f['esperado'];
				$tS += (int)$f['esperado']; $tR += (int)$f['rendido'];
				$this->filaTabla($w, array($f['nombre'] . ($f['efectivo'] ? ' (con fondo)' : ''), self::plata($f['esperado']), self::plata($f['rendido']), self::conSigno($dif)),
					array('L', 'R', 'R', 'R'), '', array(3 => $dif));
			}
			$this->filaTabla($w, array('TOTAL', self::plata($tS), self::plata($tR), self::conSigno($tR - $tS)), array('L', 'R', 'R', 'R'), 'total', array(3 => $tR - $tS));
			$this->nota('Sistema: lo que dicen las ventas. Rendido: lo que entregó el cajero al cerrar. En efectivo se cuenta también el fondo.');
		} else {
			$w = array($this->ancho - 45, 45);
			$this->filaTabla($w, array('Forma de pago', 'Sistema'), array('L', 'R'), 'cab');
			foreach ($d['formas'] as $f) $this->filaTabla($w, array($f['nombre'] . ($f['efectivo'] ? ' (con fondo)' : ''), self::plata($f['esperado'])), array('L', 'R'));
		}

		// ---- Cuadre del efectivo ----
		$this->seccion('CUADRE DEL EFECTIVO');
		$filas = array(array('Fondo inicial', self::plata($r['fondo'])), array('+ Ventas en efectivo', self::plata($r['efectivo_ventas'])));
		if ($r['propinas_efectivo']) $filas[] = array('+ Propinas pagadas en efectivo', self::plata($r['propinas_efectivo']));
		// v1.85.0: con la opción desmarcada, del efectivo solo salen las propinas en efectivo (las de tarjeta se pagan aparte)
		$propinasCaja = isset($r['propinas_desde_caja']) ? (int)$r['propinas_desde_caja'] : (int)$r['propinas'];
		if ($propinasCaja) $filas[] = array('- Propinas entregadas a los garzones' . (!empty($r['propinas_aparte']) ? ' (en efectivo)' : ''), self::plata(-$propinasCaja));
		if ($r['ingresos']) $filas[] = array('+ Ingresos de dinero', self::plata($r['ingresos']));
		if ($r['egresos']) $filas[] = array('- Retiros de dinero', self::plata(-$r['egresos']));
		$filas[] = array('= EFECTIVO ESPERADO EN CAJA', self::plata($r['efectivo_esperado']), 'B');
		if ($cerrada) {
			$entregado = $varias ? (int)$d['efectivo_entregado'] : (int)$c->efectivo_entregado;
			$fondoProx = $varias ? (int)$d['fondo_fijo'] : (int)$c->fondo_fijo;
			$filas[] = array('Efectivo entregado', self::plata($entregado));
			// v1.66.16: el cierre ya no pide el fondo del próximo turno (queda en $0): solo en cierres antiguos que lo tienen
			if ($fondoProx > 0) $filas[] = array('Fondo que queda para el próximo turno', self::plata($fondoProx));
			if ($efContado !== null) $filas[] = array('= EFECTIVO CONTADO', self::plata($efContado), 'B');
		}
		$this->pares($filas);
		if (!empty($r['propinas_aparte'])) $this->nota('Las propinas pagadas con tarjeta (' . self::plata($r['propinas_aparte']) . ') no salen de la caja: el local las paga aparte.');

		// ---- Ventas por documento ----
		if ($this->ver('cierre_documentos') && !empty($det['documentos'])) {   // v1.124.0: opcional en Configuraciones
			$this->seccion('VENTAS POR DOCUMENTO');
			$w = array($this->ancho - 30 - 45, 30, 45);
			$this->filaTabla($w, array('Documento', 'Cantidad', 'Total'), array('L', 'C', 'R'), 'cab');
			$tc = 0; $tt = 0;
			foreach ($det['documentos'] as $x) {
				$this->filaTabla($w, array($x['nombre'], (string)$x['cantidad'], self::plata($x['total'])), array('L', 'C', 'R'));
				$tc += $x['cantidad']; $tt += $x['total'];
			}
			$this->filaTabla($w, array('TOTAL', (string)$tc, self::plata($tt)), array('L', 'C', 'R'), 'total');
		}

		// ---- Productos por familia, con costo y ganancia ----
		if ($this->ver('cierre_familias') && !empty($det['familias'])) {
			$this->seccion('VENTAS POR FAMILIA Y PRODUCTO');
			$w = array($this->ancho - 20 - 4 * 30, 20, 30, 30, 30, 30);
			$al = array('L', 'C', 'R', 'R', 'R', 'R');
			$this->filaTabla($w, array('Producto', 'Cant.', 'Venta', 'Venta sin IVA', 'Costo', 'Ganancia'), $al, 'cab');
			foreach ($det['familias'] as $fa) {
				$this->filaTabla($w, array($fa['nombre'], self::cant($fa['cantidad']), self::plata($fa['total']), '', '', ''), $al, 'grupo');
				foreach ($fa['productos'] as $p) {
					$this->filaTabla($w, array('   ' . $p['nombre'], self::cant($p['cantidad']), self::plata($p['total']), self::plata($p['neto']),
						$p['costo'] === null ? 'sin costo' : self::plata($p['costo']), $p['ganancia'] === null ? '-' : self::plata($p['ganancia'])),
						$al, '', $p['ganancia'] !== null && $p['ganancia'] < 0 ? array(5 => -1) : array());
				}
			}
			$g = $det['ganancia'];
			$this->filaTabla($w, array('TOTAL PRODUCTOS', '', self::plata($g['venta_productos']), '', '', ''), $al, 'total');
			$this->nota('Venta: precio con IVA, antes del descuento de la cuenta. Las ventas anuladas y las notas de crédito no se cuentan.');

		}

		// ---- Ingresos y retiros ----
		if ($this->ver('cierre_ingresos') && !empty($det['movimientos'])) {
			$this->seccion('INGRESOS Y RETIROS DE DINERO');
			$w = array(26, $this->ancho - 26 - 2 * 32, 32, 32);
			$al = array('L', 'L', 'R', 'R');
			$this->filaTabla($w, array('Fecha', 'Detalle', 'Ingreso', 'Retiro'), $al, 'cab');
			$ti = 0; $te = 0;
			foreach ($det['movimientos'] as $mv) {
				$this->filaTabla($w, array($mv['hora'], $mv['texto'], $mv['ingreso'] ? self::plata($mv['ingreso']) : '', $mv['egreso'] ? self::plata($mv['egreso']) : ''), $al);
				$ti += $mv['ingreso']; $te += $mv['egreso'];
			}
			$this->filaTabla($w, array('', 'TOTAL', self::plata($ti), self::plata($te)), $al, 'total');
		}

		// ---- Anulaciones ----
		if ($this->ver('cierre_anulaciones') && (!empty($det['anuladas']) || !empty($det['lineas_anuladas']))) {
			$this->seccion('ANULACIONES Y ELIMINACIONES');
			if (!empty($det['anuladas'])) {
				$this->subtitulo('Ventas anuladas');
				$w = array(26, 40, 22, 30, $this->ancho - 26 - 40 - 22 - 30);
				$al = array('L', 'L', 'C', 'R', 'L');
				$this->filaTabla($w, array('Fecha', 'Documento', 'Folio', 'Monto', 'Motivo'), $al, 'cab');
				$t = 0;
				foreach ($det['anuladas'] as $a) {
					$this->filaTabla($w, array($a['hora'], $a['documento'], $a['folio'] ? (string)$a['folio'] : '-', self::plata($a['total']), $a['motivo']), $al);
					$t += $a['total'];
				}
				$this->filaTabla($w, array('', 'TOTAL', '', self::plata($t), ''), $al, 'total');
			}
			if (!empty($det['lineas_anuladas'])) {
				$this->subtitulo('Productos anulados o eliminados de las mesas');
				$w = array(26, 16, $this->ancho - 26 - 16 - 16 - 28 - 24 - 50, 16, 28, 24, 50);
				$al = array('L', 'C', 'L', 'C', 'R', 'C', 'L');
				$this->filaTabla($w, array('Fecha', 'Mesa', 'Producto', 'Cant.', 'Monto', 'Tipo', 'Motivo'), $al, 'cab');
				$t = 0;
				foreach ($det['lineas_anuladas'] as $a) {
					$this->filaTabla($w, array($a['hora'], $a['mesa'] ? (string)$a['mesa'] : '-', $a['producto'], self::cant($a['cantidad']), self::plata($a['total']), $a['tipo'], $a['motivo']), $al);
					$t += $a['total'];
				}
				$this->filaTabla($w, array('', '', 'TOTAL', '', self::plata($t), '', ''), $al, 'total');
			}
		}

		// ---- Propinas por garzón ----
		if (!empty($det['propinas'])) {
			$this->seccion('PROPINAS POR GARZÓN');
			$w = array($this->ancho - 45, 45);
			$this->filaTabla($w, array('Garzón', 'Propina'), array('L', 'R'), 'cab');
			$t = 0;
			foreach ($det['propinas'] as $p) { $this->filaTabla($w, array($p['nombre'], self::plata($p['propina'])), array('L', 'R')); $t += $p['propina']; }
			$this->filaTabla($w, array('TOTAL', self::plata($t)), array('L', 'R'), 'total');
		}

		// ---- Atención de mesas ----
		if (!empty($det['atencion'])) {
			$this->seccion('ATENCIÓN DE MESAS POR GARZÓN');
			$w = array($this->ancho - 3 * 38, 38, 38, 38);
			$al = array('L', 'C', 'R', 'R');
			$this->filaTabla($w, array('Garzón', 'Mesas', 'Ventas', 'Tiempo promedio'), $al, 'cab');
			$tm = 0; $tv = 0;
			foreach ($det['atencion'] as $a) {
				$this->filaTabla($w, array($a['nombre'], (string)$a['mesas'], self::plata($a['ventas']), self::minutos($a['minutos'])), $al);
				$tm += $a['mesas']; $tv += $a['ventas'];
			}
			$this->filaTabla($w, array('TOTAL', (string)$tm, self::plata($tv), ''), $al, 'total');
			$this->nota('Tiempo promedio: desde que se abrió la mesa hasta que se cobró. Solo mesas (sin ventas directas).');
		}

		// ---- Inventario de cierre ----
		if ($cerrada && !empty($d['inventario'])) {
			$this->seccion('INVENTARIO DE CIERRE');
			$w = array($this->ancho - 3 * 32, 32, 32, 32);
			$al = array('L', 'R', 'R', 'R');
			$this->filaTabla($w, array('Insumo', 'Sistema', 'Contado', 'Diferencia'), $al, 'cab');
			$bodega = null;
			foreach ($d['inventario'] as $iv) {
				if ($iv['bodega'] !== $bodega) { $bodega = $iv['bodega']; $this->filaTabla($w, array($bodega, '', '', ''), $al, 'grupo'); }
				$hay = abs($iv['diferencia']) > 0.0005;
				$this->filaTabla($w, array('   ' . $iv['nombre'] . ($iv['umedida'] ? ' (' . $iv['umedida'] . ')' : ''), self::cant($iv['stock']), self::cant($iv['contado']),
					$hay ? ($iv['diferencia'] > 0 ? '+' : '') . self::cant($iv['diferencia']) : '0'), $al, '', $hay ? array(3 => $iv['diferencia']) : array());
			}
			$this->nota('Lo contado reemplazó al stock del sistema.');
		}

		return $pdf->Output('S');
	}

	// ------------------------------------------------------------------ piezas

	private function encabezado($e)
	{
		$pdf = $this->pdf;
		$logo = FCPATH . 'assets/dist/img/logo_datamaule_spa.png';
		$hLogo = 0;
		if (is_file($logo)) { $pdf->Image($logo, 12, 10, 44); $hLogo = 44 * 82 / 208; }
		$pdf->SetXY(60, 10);
		if ($e) {
			$nombre = trim((string)($e->nombre_fantasia ?: $e->razon_social));
			$pdf->SetFont('Arial', 'B', 13);
			$pdf->Cell(0, 6, self::t($nombre), 0, 2, 'R');
			$pdf->SetFont('Arial', '', 9);
			if ($e->nombre_fantasia && $e->razon_social && strcasecmp(trim($e->razon_social), $nombre) !== 0) $pdf->Cell(0, 4.5, self::t($e->razon_social), 0, 2, 'R');
			if (!empty($e->rut_empresa)) $pdf->Cell(0, 4.5, self::t('RUT ' . number_format((float)$e->rut_empresa, 0, ',', '.') . '-' . $e->dv_empresa), 0, 2, 'R');
			$dir = trim((string)(!empty($e->direccion_sucursal) ? $e->direccion_sucursal : $e->direccion_empresa));
			if ($dir !== '') $pdf->Cell(0, 4.5, self::t($dir), 0, 2, 'R');
		}
		$y = max($pdf->GetY(), 10 + $hLogo) + 2;
		$pdf->SetDrawColor(self::VERDE[0], self::VERDE[1], self::VERDE[2]);
		$pdf->SetLineWidth(0.6);
		$pdf->Line(12, $y, 12 + $this->ancho, $y);
		$pdf->SetLineWidth(0.2);
		$pdf->SetXY(12, $y + 3);
	}

	private function cuadroDatos($datos)
	{
		$pdf = $this->pdf;
		$pdf->SetDrawColor(200, 200, 200);
		$pdf->SetFillColor(248, 248, 248);
		$col = $this->ancho / 2;
		for ($i = 0; $i < count($datos); $i += 2) {
			for ($j = 0; $j < 2; $j++) {
				$x = isset($datos[$i + $j]) ? $datos[$i + $j] : array('', '');
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(24, 6, self::t($x[0]), 'LTB', 0, 'L', true);
				$pdf->SetFont('Arial', '', 9);
				$pdf->Cell($col - 24, 6, self::t($this->cortar($x[1], $col - 26)), 'RTB', 0, 'L', true);
			}
			$pdf->Ln();
		}
		$pdf->Ln(3);
	}

	/** Cuadro grande con la diferencia de la caja: SOBRA / FALTA / CUADRADA. */
	private function resultado($dif, $esperado, $contado)
	{
		$pdf = $this->pdf;
		$color = $dif == 0 ? self::VERDE : ($dif > 0 ? self::NARANJO : self::ROJO);
		$estado = $dif == 0 ? 'CAJA CUADRADA' : ($dif > 0 ? 'SOBRA DINERO' : 'FALTA DINERO');
		$y = $pdf->GetY();
		$h = 20;
		$pdf->SetDrawColor($color[0], $color[1], $color[2]);
		$pdf->SetLineWidth(0.8);
		$pdf->Rect(12, $y, $this->ancho, $h);
		$pdf->SetLineWidth(0.2);
		$izq = $this->ancho * 0.5;
		$pdf->SetXY(16, $y + 3);
		$pdf->SetFont('Arial', '', 9.5);
		$pdf->Cell($izq - 8, 5, self::t('Efectivo esperado: ' . self::plata($esperado)), 0, 2);
		if ($contado !== null) $pdf->Cell($izq - 8, 5, self::t('Efectivo contado: ' . self::plata($contado)), 0, 2);
		$pdf->SetFont('Arial', '', 8);
		$pdf->SetTextColor(90, 90, 90);
		$pdf->Cell($izq - 8, 4.5, self::t('Diferencia = contado - esperado'), 0, 2);
		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetXY(12 + $izq, $y + 2.5);
		$pdf->SetFont('Arial', 'B', 9);
		$pdf->Cell($this->ancho - $izq - 4, 4.5, self::t('DIFERENCIA'), 0, 2, 'R');
		$pdf->SetFont('Arial', 'B', 17);
		$pdf->SetTextColor($color[0], $color[1], $color[2]);
		$pdf->Cell($this->ancho - $izq - 4, 7.5, self::t(self::conSigno($dif)), 0, 2, 'R');
		$pdf->SetFont('Arial', 'B', 10);
		$pdf->Cell($this->ancho - $izq - 4, 4.5, self::t($estado), 0, 2, 'R');
		$pdf->SetTextColor(0, 0, 0);
		$pdf->SetXY(12, $y + $h + 2);
	}

	/** v1.124.0: recuadro "¿Por qué la diferencia?" con una frase por línea (Mcaja::explicacionDiferencia). */
	private function porQue($frases)
	{
		$pdf = $this->pdf;
		if ($pdf->GetY() > $pdf->GetPageHeight() - 50) $pdf->AddPage();
		$y0 = $pdf->GetY();
		$pdf->SetFillColor(250, 246, 236);
		$pdf->SetX(16);
		$pdf->SetFont('Arial', 'B', 9.5);
		$pdf->Cell($this->ancho - 8, 6, self::t('¿Por qué la diferencia?'), 0, 1);
		$pdf->SetFont('Arial', '', 9);
		foreach ($frases as $f) {
			$pdf->SetX(16);
			$pdf->MultiCell($this->ancho - 8, 4.4, chr(149) . ' ' . self::t($f));
			$pdf->Ln(0.6);
		}
		$y1 = $pdf->GetY() + 1.5;
		$pdf->SetDrawColor(self::NARANJO[0], self::NARANJO[1], self::NARANJO[2]);
		$pdf->SetLineWidth(0.3);
		$pdf->Rect(12, $y0 - 1, $this->ancho, $y1 - $y0 + 1);
		$pdf->SetLineWidth(0.2);
		$pdf->SetY($y1 + 1);
	}

	private function seccion($titulo)
	{
		$pdf = $this->pdf;
		if ($pdf->GetY() > $pdf->GetPageHeight() - 45) $pdf->AddPage();
		$pdf->Ln(3);
		$pdf->SetFillColor(self::VERDE[0], self::VERDE[1], self::VERDE[2]);
		$pdf->Rect(12, $pdf->GetY(), 1.6, 6.5, 'F');
		$pdf->SetFillColor(236, 236, 236);
		$pdf->SetX(13.6);
		$pdf->SetFont('Arial', 'B', 10.5);
		$pdf->Cell($this->ancho - 1.6, 6.5, self::t(' ' . $titulo), 0, 1, 'L', true);
		$pdf->Ln(1);
	}

	private function subtitulo($t)
	{
		$this->pdf->SetFont('Arial', 'B', 9);
		$this->pdf->Cell(0, 5.5, self::t($t), 0, 1);
	}

	private function nota($t)
	{
		$pdf = $this->pdf;
		$pdf->SetFont('Arial', 'I', 7.5);
		$pdf->SetTextColor(90, 90, 90);
		$pdf->MultiCell(0, 3.8, self::t($t));
		$pdf->SetTextColor(0, 0, 0);
	}

	/** Lista de "etiqueta ... monto"; un 3.er valor 'B' la marca en negrita con una línea arriba. */
	private function pares($filas)
	{
		$pdf = $this->pdf;
		$wv = 45;
		$pdf->SetDrawColor(225, 225, 225);
		foreach ($filas as $f) {
			$neg = isset($f[2]) && $f[2] === 'B';
			$pdf->SetFont('Arial', $neg ? 'B' : '', 9.5);
			$borde = $neg ? 'TB' : 'B';
			if ($neg) $pdf->SetDrawColor(120, 120, 120);
			$pdf->Cell($this->ancho - $wv, 6, self::t($f[0]), $borde);
			$pdf->Cell($wv, 6, self::t($f[1]), $borde, 1, 'R');
			if ($neg) $pdf->SetDrawColor(225, 225, 225);
		}
	}

	/**
	 * Una fila de tabla. $tipo: 'cab' (encabezado), 'grupo' (familia / bodega), 'total' o ''.
	 * $signos: [columna => número]: negativo en rojo, positivo en naranjo (diferencias).
	 */
	private function filaTabla($w, $vals, $al, $tipo = '', $signos = array())
	{
		$pdf = $this->pdf;
		$h = 5.5;
		if ($tipo !== 'cab' && $pdf->GetY() + $h > $pdf->GetPageHeight() - 16) $pdf->AddPage();
		$pdf->SetDrawColor(215, 215, 215);
		$relleno = false;
		if ($tipo === 'cab') { $pdf->SetFont('Arial', 'B', 8.5); $pdf->SetFillColor(250, 250, 250); $relleno = true; }
		elseif ($tipo === 'grupo') { $pdf->SetFont('Arial', 'B', 9); $pdf->SetFillColor(244, 249, 244); $relleno = true; }
		elseif ($tipo === 'total') { $pdf->SetFont('Arial', 'B', 9); $pdf->SetFillColor(236, 236, 236); $relleno = true; }
		else $pdf->SetFont('Arial', '', 8.8);
		foreach ($vals as $i => $v) {
			if (isset($signos[$i]) && $signos[$i] != 0) {
				$c = $signos[$i] < 0 ? self::ROJO : self::NARANJO;
				$pdf->SetTextColor($c[0], $c[1], $c[2]);
			}
			$pdf->Cell($w[$i], $h, self::t($this->cortar($v, $w[$i] - 2)), 'B', 0, $al[$i], $relleno);
			$pdf->SetTextColor(0, 0, 0);
		}
		$pdf->Ln();
	}

	/** Corta el texto para que quepa en el ancho (mm) con la fuente actual. */
	private function cortar($s, $ancho)
	{
		$s = (string)$s;
		if ($this->pdf->GetStringWidth(self::t($s)) <= $ancho) return $s;
		while (mb_strlen($s) > 1 && $this->pdf->GetStringWidth(self::t($s . '...')) > $ancho) $s = mb_substr($s, 0, -1);
		return rtrim($s) . '...';
	}
}
