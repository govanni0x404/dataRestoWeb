<?php
$c = $caja;
$r = $resumen;
$e = $empresa;
$h = function ($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
};
$m = function ($n) {
	return ($n < 0 ? '-' : '') . '$' . number_format(abs((float)$n), 0, ',', '.');
};
$titulo = $cerrada ? 'CIERRE DE CAJA' : 'INFORME X';
// Configuraciones > Imprimir cierre de caja: qué secciones salen en el ticket
$ver = function ($k) use ($config) { return !isset($config[$k]) || $config[$k]; };
$correo = !empty($correo);
$papel = isset($papel) ? (int)$papel : 80;
?>
<!DOCTYPE html>
<html lang="es-CL" translate="no">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?php echo $h($titulo . ' ' . $c->id_caja); ?></title>
	<style>
		@page { size: 80mm auto; margin: 0; }
		body { margin: 0; background: #eee; font-family: Arial, Helvetica, sans-serif; color: #000; }
		.ticket { width: 72mm; margin: 10px auto; padding: 4mm; background: #fff; font-size: 12px; line-height: 1.35; }
		.c { text-align: center; }
		.r { text-align: right; }
		.b { font-weight: bold; }
		.doc { border: 1px solid #000; padding: 4px; margin: 6px 0; }
		hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
		table { width: 100%; border-collapse: collapse; }
		td, th { vertical-align: top; padding: 1px 0; }
		th { text-align: right; font-weight: bold; }
		th:first-child { text-align: left; }
		.total td { font-size: 14px; font-weight: bold; }
		.nota { font-size: 11px; margin-top: 6px; }
		/* v1.66.12: mismo orden que la boleta (ticket.php): recuadro del documento, secciones con título y línea, totales en negrita */
		.emp { font-size: 15px; font-weight: bold; }
		.doc .t1 { font-size: 18px; font-weight: bold; }
		.sec { font-weight: bold; border-bottom: 1px dashed #000; padding-bottom: 2px; margin: 12px 0 3px; }
		.sum td { border-top: 1px dashed #000; padding-top: 3px; }
		.sub { font-size: 11px; padding-left: 8px; }
		.estado { text-align: center; font-weight: bold; font-size: 14px; padding: 2px 0 4px; }
		/* v1.124.0: recuadro con la explicación de la diferencia (frases de Mcaja::explicacionDiferencia) */
		.porque { margin: 8px 0 0; padding: 6px 7px; border: 1px solid #000; border-radius: 4px; }
		.porque .pt { font-weight: bold; margin-bottom: 3px; }
		.porque p { margin: 0 0 4px; font-size: 11px; line-height: 1.3; }
		.porque p:last-child { margin-bottom: 0; }
		/* v1.69.1: formas de pago en bloques (nombre en negrita y Sistema / Rendido / Diferencia debajo) */
		.fp-nom td { font-weight: bold; padding-top: 5px; }
		.fp td:first-child { padding-left: 10px; }
		.acciones { text-align: center; margin: 10px; }
		.acciones button { font-size: 14px; padding: 6px 14px; margin: 0 4px; cursor: pointer; }
		@media print {
			body { background: #fff; }
			/* Térmica (203 dpi): trazos gruesos y negro puro; los finos se pierden al rasterizar */
			.ticket { margin: 0; width: 72mm; font-weight: bold; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
			.acciones { display: none; }
		}
	</style>
	<?php if ($papel == 58) : ?>
	<style>
		/* POS58: área imprimible de ~48mm */
		@page { size: 58mm auto; margin: 0; }
		.ticket { width: 48mm; padding: 3mm 5mm; font-size: 11px; }
		.total td { font-size: 12px; }
	</style>
	<?php endif; ?>
</head>
<body>
	<?php if (!$correo) : ?>
	<div class="acciones">
		<button onclick="window.print()">Imprimir</button>
		<button onclick="window.close()">Cerrar</button>
	</div>
	<?php endif; ?>
	<div class="ticket">
		<?php /* v1.39.4 (pedido del usuario): mismo diseño que el impreso térmico (Ticket_impresion::cierre) */ ?>
		<?php if ($e) : $nom = trim((string)($e->nombre_fantasia ?: $e->razon_social)); $dir = trim((string)(!empty($e->direccion_sucursal) ? $e->direccion_sucursal : $e->direccion_empresa)); ?>
			<div class="c emp"><?php echo $h($nom); ?></div>
			<?php if ($e->nombre_fantasia && $e->razon_social && strcasecmp(trim($e->razon_social), $nom) !== 0) : ?><div class="c"><?php echo $h($e->razon_social); ?></div><?php endif; ?>
			<?php if (!empty($e->rut_empresa)) : ?><div class="c">RUT <?php echo number_format((float)$e->rut_empresa, 0, ',', '.') . '-' . $h($e->dv_empresa); ?></div><?php endif; ?>
			<?php if ($dir !== '') : ?><div class="c"><?php echo $h($dir); ?></div><?php endif; ?>
		<?php endif; ?>
		<div class="doc c"><div class="t1"><?php echo $titulo; ?></div><div class="b">Caja N° <?php echo (int)$c->id_caja; ?></div>
			<?php if (!$cerrada) : ?><div>Caja abierta · resumen parcial</div><?php endif; ?></div>
		<div>Cajero: <?php echo $h($c->nombre_usuario); ?></div>
		<?php if (!empty($c->nombre_turno)) : ?><div>Turno: <?php echo $h($c->nombre_turno); ?></div><?php endif; ?>
		<div>Apertura: <?php echo $h($c->apertura); ?></div>
		<div><?php echo $cerrada ? 'Cierre: ' . $h($c->cierre_texto) : 'Emitido: ' . date('d/m/Y H:i'); ?></div>

		<div class="sec">RESUMEN DE VENTAS</div>
		<table>
			<tr><td>Ventas (<?php echo (int)$r['cantidad_ventas']; ?>)</td><td class="r"><?php echo $m($r['ventas'] + $r['devoluciones']); ?></td></tr>
			<?php if ($r['cantidad_devoluciones']) : ?>
				<tr><td>Devoluciones (<?php echo (int)$r['cantidad_devoluciones']; ?>)</td><td class="r"><?php echo $m(-$r['devoluciones']); ?></td></tr>
			<?php endif; ?>
			<tr class="total sum"><td>VENTA TOTAL</td><td class="r"><?php echo $m($r['ventas']); ?></td></tr>
		</table>

		<div class="sec">FORMAS DE PAGO</div>
		<table>
			<?php if ($cerrada) : $tS = 0; $tR = 0;
				// v1.69.1 (foto del usuario: con montos grandes las 4 columnas se pegaban): cada forma de pago en su bloque,
				// el nombre en negrita y un monto por línea, como el TOTAL de la boleta
				$sig = function ($n) use ($m) { return $n ? ($n > 0 ? '+' : '') . $m($n) : '$0'; };
				$bloque = function ($nombre, $sub, $s, $rd, $total = false) use ($h, $m, $sig) {
					$o = '<tr class="fp-nom' . ($total ? ' sum' : '') . '"><td colspan="2">' . $h($nombre) . ($sub !== '' ? ' <small>' . $h($sub) . '</small>' : '') . '</td></tr>';
					$o .= '<tr class="fp"><td>Sistema</td><td class="r">' . $m($s) . '</td></tr>';
					$o .= '<tr class="fp"><td>Rendido</td><td class="r">' . $m($rd) . '</td></tr>';
					$o .= '<tr class="fp' . ($rd - $s ? ' b' : '') . '"><td>Diferencia</td><td class="r">' . $sig($rd - $s) . '</td></tr>';
					return $o;
				};
				foreach ($formas as $f) { $tS += (int)$f['esperado']; $tR += (int)$f['rendido'];
					echo $bloque($f['nombre'], $f['efectivo'] ? '(con fondo)' : '', (int)$f['esperado'], (int)$f['rendido']); }
				echo $bloque('TOTAL', '', $tS, $tR, true);
			?>
			<?php else : ?>
				<?php $tS = 0; foreach ($formas as $f) : $tS += (int)$f['esperado']; ?>
					<tr><td><?php echo $h($f['nombre']); ?><?php if ($f['efectivo']) : ?> <small>(con fondo)</small><?php endif; ?></td><td class="r"><?php echo $m($f['esperado']); ?></td></tr>
				<?php endforeach; ?>
				<tr class="b sum"><td>TOTAL</td><td class="r"><?php echo $m($tS); ?></td></tr>
			<?php endif; ?>
		</table>

		<div class="sec">EFECTIVO</div>
		<table>
			<tr><td>Fondo inicial</td><td class="r"><?php echo $m($r['fondo']); ?></td></tr>
			<?php if ($cerrada) : $dif = (int)$c->diferencia; ?>
				<tr><td>Efectivo esperado</td><td class="r"><?php echo $m($r['efectivo_esperado']); ?></td></tr>
				<tr><td>Efectivo entregado</td><td class="r"><?php echo $m($c->efectivo_entregado); ?></td></tr>
				<tr class="total sum"><td>DIFERENCIA</td><td class="r"><?php echo $dif ? ($dif > 0 ? '+' : '') . $m($dif) : '$0'; ?></td></tr>
				<tr><td colspan="2" class="estado"><?php echo $dif > 0 ? 'SOBRA ' . $m($dif) : ($dif < 0 ? 'FALTA ' . $m(-$dif) : 'CAJA CUADRADA'); ?></td></tr>
				<?php /* v1.66.16: solo en cierres antiguos con fondo (el cierre ya no lo pide) */ if ((int)$c->fondo_fijo > 0) : ?><tr class="sum"><td>Fondo próximo turno</td><td class="r"><?php echo $m($c->fondo_fijo); ?></td></tr><?php endif; ?>
			<?php else : ?>
				<tr class="total sum"><td>EFECTIVO EN CAJA</td><td class="r"><?php echo $m($r['efectivo_esperado']); ?></td></tr>
			<?php endif; ?>
		</table>
		<?php if (!empty($explicacion)) : /* v1.124.0 (pedido del usuario): por qué no cuadra, en palabras simples */ ?>
			<div class="porque">
				<div class="pt">¿Por qué la diferencia?</div>
				<?php foreach ($explicacion as $x) : ?><p><?php echo $h($x); ?></p><?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
		$extras = array();
		if ($r['descuentos']) $extras[] = array('Descuentos otorgados', $m($r['descuentos']));
		if ($ver('cierre_creditos') && !empty($r['creditos'])) $extras[] = array('Créditos a clientes', $m($r['creditos']));
		if ($ver('cierre_cortesias') && $r['cortesias']) $extras[] = array('Cortesías', $m($r['cortesias']));
		if ($r['propinas']) $extras[] = array('Propinas (a garzones)', $m($r['propinas']));
		if (!empty($r['pagos_credito'])) $extras[] = array('Pagos de créditos recibidos', $m($r['pagos_credito']));
		if ($ver('cierre_ingresos') && $r['ingresos']) $extras[] = array('Ingresos de caja', $m($r['ingresos']));
		if ($ver('cierre_ingresos') && $r['egresos']) $extras[] = array('Retiros de caja', $m(-$r['egresos']));
		if ($ver('cierre_anulaciones') && $r['anuladas']) $extras[] = array('Ventas anuladas', (int)$r['anuladas'] . ' venta(s)');
		?>
		<?php if ($extras) : ?>
			<div class="sec">OTROS TOTALES</div>
			<table><?php foreach ($extras as $x) : ?><tr><td><?php echo $h($x[0]); ?></td><td class="r"><?php echo $h($x[1]); ?></td></tr><?php endforeach; ?></table>
		<?php endif; ?>

		<?php /* v1.62.0 (pedido del usuario: "que salga detallado"): igual que Ticket_impresion::cierre */
		$det = isset($detalle) ? $detalle : array();
		$cn0 = function ($n) { return decimales_max3((float)$n, ',', '.'); }; ?>
		<?php if ($ver('cierre_documentos') && !empty($det['documentos'])) : /* v1.124.0: opcional en Configuraciones */ ?>
			<div class="sec">VENTAS POR DOCUMENTO</div>
			<table><?php foreach ($det['documentos'] as $x) : ?><tr><td><?php echo $h($x['nombre']); ?> (<?php echo (int)$x['cantidad']; ?>)</td><td class="r"><?php echo $m($x['total']); ?></td></tr><?php endforeach; ?></table>
		<?php endif; ?>
		<?php if ($ver('cierre_familias') && !empty($det['familias'])) : ?>
			<div class="sec">VENTAS POR FAMILIA</div>
			<table><?php foreach ($det['familias'] as $x) : ?><tr><td><?php echo $h($x['nombre']); ?> (<?php echo $cn0($x['cantidad']); ?>)</td><td class="r"><?php echo $m($x['total']); ?></td></tr><?php endforeach; ?></table>
		<?php endif; ?>
		<?php if (!empty($det['propinas'])) : ?>
			<div class="sec">PROPINAS POR GARZÓN</div>
			<table><?php foreach ($det['propinas'] as $x) : ?><tr><td><?php echo $h($x['nombre']); ?></td><td class="r"><?php echo $m($x['propina']); ?></td></tr><?php endforeach; ?></table>
		<?php endif; ?>
		<?php if ($ver('cierre_ingresos') && !empty($det['movimientos'])) : ?>
			<div class="sec">INGRESOS Y RETIROS</div>
			<table><?php foreach ($det['movimientos'] as $x) : ?><tr><td><?php echo $h($x['hora'] . ' ' . $x['texto']); ?></td><td class="r"><?php echo $x['ingreso'] ? '+' . $m($x['ingreso']) : $m(-$x['egreso']); ?></td></tr><?php endforeach; ?></table>
		<?php endif; ?>
		<?php if ($ver('cierre_anulaciones') && (!empty($det['anuladas']) || !empty($det['lineas_anuladas']))) : ?>
			<div class="sec">ANULACIONES</div>
			<table>
				<?php foreach ($det['anuladas'] as $x) : ?>
					<tr><td><?php echo $h($x['documento'] . ($x['folio'] ? ' N° ' . $x['folio'] : '')); ?></td><td class="r"><?php echo $m($x['total']); ?></td></tr>
					<tr><td colspan="2" class="sub"><?php echo $h($x['hora'] . ($x['motivo'] !== '' ? ' · ' . $x['motivo'] : '')); ?></td></tr>
				<?php endforeach; ?>
				<?php foreach ($det['lineas_anuladas'] as $x) : ?>
					<tr><td><?php echo $h($cn0($x['cantidad']) . ' x ' . $x['producto'] . ($x['mesa'] ? ' (mesa ' . $x['mesa'] . ')' : '')); ?><br><small><?php echo $h($x['tipo'] . ' ' . $x['hora'] . ($x['motivo'] !== '' ? ' · ' . $x['motivo'] : '')); ?></small></td><td class="r"><?php echo $m($x['total']); ?></td></tr>
				<?php endforeach; ?>
			</table>
		<?php endif; ?>

		<?php if ($cerrada && !empty($inventario)) : ?>
			<?php
			$cn = function ($n) { return decimales_max3((float)$n, ',', '.'); };
			$bodegaActual = null;
			$conDif = 0;
			foreach ($inventario as $iv) { if (abs($iv['diferencia']) > 0.0005) $conDif++; }
			?>
			<div class="sec">INVENTARIO DE CIERRE</div>
			<div class="nota c">Lo contado reemplaza al stock del sistema.</div>
			<table>
				<tr><th>Insumo</th><th>Sistema</th><th>Contado</th><th>Dif.</th></tr>
				<?php foreach ($inventario as $iv) : ?>
					<?php if ($iv['bodega'] !== $bodegaActual) : $bodegaActual = $iv['bodega']; ?>
						<tr><td colspan="4" class="b">&rsaquo; <?php echo $h($bodegaActual); ?></td></tr>
					<?php endif; ?>
					<tr>
						<td><?php echo $h($iv['nombre']); ?><?php echo $iv['umedida'] ? ' <small>(' . $h($iv['umedida']) . ')</small>' : ''; ?></td>
						<td class="r"><?php echo $cn($iv['stock']); ?></td>
						<td class="r b"><?php echo $cn($iv['contado']); ?></td>
						<td class="r"><?php echo (abs($iv['diferencia']) <= 0.0005 ? '0' : ($iv['diferencia'] > 0 ? '+' : '') . $cn($iv['diferencia'])); ?></td>
					</tr>
				<?php endforeach; ?>
			</table>
			<div class="nota c"><?php echo count($inventario); ?> insumo(s) · <?php echo $conDif ? $conDif . ' con diferencia' : 'sin diferencias'; ?></div>
		<?php endif; ?>
		<?php /* v1.69.3 (pedido del usuario): sin las firmas de cajero y supervisor al pie */ if (!$cerrada) : ?>
			<div class="nota c b">Informe parcial: no cierra la caja.</div>
		<?php endif; ?>
		<hr>
		<div class="nota c">Impreso el <?php echo date('d/m/Y H:i'); ?></div>
	</div>
	<?php if (!$correo) : ?>
	<script>
		if (/[?&]imprimir=1/.test(location.search)) {
			window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
		}
	</script>
	<?php endif; ?>
</body>
</html>
