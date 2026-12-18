<?php
/* v1.122.0: comprobante del ingreso de mercadería hecho en la Caja (Mingreso_mercaderia::comprobante). ?imprimir=1 abre el
 * cuadro de impresión. v1.122.2 (pedido del usuario: "el diseño de la impresión"): mismo orden y estilo que el ticket del
 * cierre (cierre_ticket.php), y es la página que el agente imprime como imagen (.ticket) con "diseño de la página". El
 * impreso en texto (Ticket_impresion::ingresoMercaderia) lleva lo mismo. */
$CI = get_instance();
$CI->load->helper('decimales');
$h = function ($s) {
	return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
};
$cn = function ($n) { return decimales_max3((float)$n, ',', '.'); };
$e = $empresa;
$papel = isset($papel) ? (int)$papel : 80;
?>
<!DOCTYPE html>
<html lang="es-CL" translate="no">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title>Ingreso de mercadería <?php echo (int)$id; ?></title>
	<style>
		@page { size: 80mm auto; margin: 0; }
		body { margin: 0; background: #eee; font-family: Arial, Helvetica, sans-serif; color: #000; }
		.ticket { width: 72mm; margin: 10px auto; padding: 4mm; background: #fff; font-size: 12px; line-height: 1.35; }
		.c { text-align: center; }
		.r { text-align: right; white-space: nowrap; }
		.b { font-weight: bold; }
		.emp { font-size: 15px; font-weight: bold; }
		.doc { border: 1px solid #000; padding: 4px; margin: 6px 0; }
		.doc .t1 { font-size: 17px; font-weight: bold; line-height: 1.15; }
		.doc .t2 { font-size: 14px; font-weight: bold; margin-top: 2px; }
		table { width: 100%; border-collapse: collapse; }
		td { vertical-align: top; padding: 1px 0; }
		.sec { font-weight: bold; border-bottom: 1px dashed #000; padding-bottom: 2px; margin: 12px 0 3px; }
		.ins td { padding-top: 6px; font-weight: bold; }
		.ins:first-child td { padding-top: 2px; }
		.det td:first-child { padding-left: 10px; }
		.llego td { font-weight: bold; }
		.sum td { border-top: 1px dashed #000; padding-top: 3px; font-size: 14px; font-weight: bold; }
		.nota { margin-top: 3px; }
		.firma { margin-top: 42px; text-align: center; }
		.firma div { border-top: 1px solid #000; width: 75%; margin: 0 auto; padding-top: 2px; }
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
		.doc .t1 { font-size: 14px; }
		.sum td { font-size: 12px; }
	</style>
	<?php endif; ?>
</head>
<body>
	<div class="acciones">
		<button onclick="window.print()">Imprimir</button>
		<button onclick="window.close()">Cerrar</button>
	</div>
	<div class="ticket">
		<?php if ($e) : $nom = trim((string)($e->nombre_fantasia ?: $e->razon_social)); $dir = trim((string)(!empty($e->direccion_sucursal) ? $e->direccion_sucursal : $e->direccion_empresa)); ?>
			<div class="c emp"><?php echo $h($nom); ?></div>
			<?php if ($e->nombre_fantasia && $e->razon_social && strcasecmp(trim($e->razon_social), $nom) !== 0) : ?><div class="c"><?php echo $h($e->razon_social); ?></div><?php endif; ?>
			<?php if (!empty($e->rut_empresa)) : ?><div class="c">RUT <?php echo number_format((float)$e->rut_empresa, 0, ',', '.') . '-' . $h($e->dv_empresa); ?></div><?php endif; ?>
			<?php if ($dir !== '') : ?><div class="c"><?php echo $h($dir); ?></div><?php endif; ?>
		<?php endif; ?>
		<div class="doc c"><div class="t1">INGRESO DE MERCADERÍA</div><div class="t2">N° <?php echo (int)$id; ?></div></div>
		<table>
			<tr><td>Fecha</td><td class="r"><?php echo $h($fecha); ?></td></tr>
			<tr><td>Bodega</td><td class="r"><?php echo $h($bodega); ?></td></tr>
			<tr><td>Recibe</td><td class="r"><?php echo $h($usuario); ?></td></tr>
			<tr><td>Caja</td><td class="r">N° <?php echo (int)$id_caja; ?></td></tr>
		</table>
		<?php if ($nota !== '') : ?><div class="nota">Nota: <?php echo $h($nota); ?></div><?php endif; ?>

		<div class="sec">INSUMOS RECIBIDOS</div>
		<table>
			<?php foreach ($detalle as $d) : $um = $d['um_corta'] !== '' ? ' ' . $d['um_corta'] : ''; ?>
				<tr class="ins"><td colspan="2"><?php echo $h($d['nombre']); ?></td></tr>
				<tr class="det llego"><td>Llegó</td><td class="r">+<?php echo $h($cn($d['cantidad']) . $um); ?></td></tr>
				<tr class="det"><td>Stock queda</td><td class="r"><?php echo $h($cn($d['nuevo']) . $um); ?></td></tr>
			<?php endforeach; ?>
			<tr class="sum"><td>INSUMOS</td><td class="r"><?php echo count($detalle); ?></td></tr>
		</table>
		<div class="firma"><div>Firma de quien recibe</div></div>
	</div>
	<script>
		if (/[?&]imprimir=1/.test(location.search)) {
			window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
		}
	</script>
</body>
</html>
