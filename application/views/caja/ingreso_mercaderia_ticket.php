<?php
/* v1.122.0: comprobante del ingreso de mercadería hecho en la Caja (Mingreso_mercaderia::comprobante). Mismo contenido
 * que el impreso térmico (Ticket_impresion::ingresoMercaderia). ?imprimir=1 abre el cuadro de impresión. */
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
		.doc .t1 { font-size: 16px; font-weight: bold; }
		hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
		table { width: 100%; border-collapse: collapse; }
		td, th { vertical-align: top; padding: 1px 0; }
		th { text-align: left; border-bottom: 1px dashed #000; }
		th.r { text-align: right; }
		.queda { font-size: 11px; padding-left: 8px; }
		.firma { margin-top: 40px; text-align: center; }
		.firma div { border-top: 1px solid #000; width: 60%; margin: 0 auto; padding-top: 2px; }
		.acciones { text-align: center; margin: 10px; }
		.acciones button { font-size: 14px; padding: 6px 14px; margin: 0 4px; cursor: pointer; }
		@media print {
			body { background: #fff; }
			.ticket { margin: 0; width: 72mm; font-weight: bold; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
			.acciones { display: none; }
		}
	</style>
	<?php if ($papel == 58) : ?>
	<style>
		@page { size: 58mm auto; margin: 0; }
		.ticket { width: 48mm; padding: 3mm 5mm; font-size: 11px; }
	</style>
	<?php endif; ?>
</head>
<body>
	<div class="acciones">
		<button onclick="window.print()">Imprimir</button>
		<button onclick="window.close()">Cerrar</button>
	</div>
	<div class="ticket">
		<?php if ($e) : ?><div class="c emp"><?php echo $h(trim((string)($e->nombre_fantasia ?: $e->razon_social))); ?></div><?php endif; ?>
		<div class="doc c">
			<div class="t1">INGRESO DE MERCADERÍA</div>
			<div>N° <?php echo (int)$id; ?></div>
		</div>
		<div>Fecha: <?php echo $h($fecha); ?></div>
		<div>Bodega: <?php echo $h($bodega); ?></div>
		<div>Recibe: <?php echo $h($usuario); ?> (caja N° <?php echo (int)$id_caja; ?>)</div>
		<?php if ($nota !== '') : ?><div>Nota: <?php echo $h($nota); ?></div><?php endif; ?>
		<hr>
		<table>
			<thead><tr><th>Insumo</th><th class="r">Llegó</th></tr></thead>
			<tbody>
			<?php foreach ($detalle as $d) : $um = $d['umedida'] !== '' ? ' ' . $d['umedida'] : ''; ?>
				<tr><td><?php echo $h($d['nombre']); ?><div class="queda">Stock queda: <?php echo $h($cn($d['nuevo']) . $um); ?></div></td>
					<td class="r b">+<?php echo $h($cn($d['cantidad']) . $um); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<hr>
		<table><tr class="b"><td>Insumos ingresados</td><td class="r"><?php echo count($detalle); ?></td></tr></table>
		<div class="firma"><div>Firma de quien recibe</div></div>
	</div>
	<script>
		if (/[?&]imprimir=1/.test(location.search)) {
			window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });
		}
	</script>
</body>
</html>
