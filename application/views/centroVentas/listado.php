<?php
/** v1.126.0: Consultas > Ventas > Venta por venta (paginado en el servidor; clic en una venta: su detalle). */
?>
<style>
	.cv-panel { background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; padding: 16px 18px; margin: 0 0 16px; }
	.cv-barra { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; margin: 0 0 12px; }
	.cv-barra b { font-size: 16px; }
	.cv-estado { color: var(--t-texto-tenue, #A89A8C); font-size: 12px; }
	#cvListado tbody tr { cursor: pointer; }
	#cvListado td.num, #cvListado th.num { text-align: right; white-space: nowrap; }
</style>
<div class="cv-panel">
	<div class="cv-barra">
		<div><b id="cvListadoTotal">—</b> <span class="cv-estado" id="cvEstado" aria-live="polite"></span></div>
		<a class="btn btn-success" id="cvExcel" href="#"><i class="fa fa-file-excel-o" aria-hidden="true"></i> Descargar Excel</a>
	</div>
	<div class="table-responsive">
		<table id="cvListado" class="display tabla-ajustada" style="width: 100%">
			<thead><tr><th>N°</th><th>Fecha</th><th>Documento</th><th>Folio</th><th>Caja</th><th>Cajero</th><th>Garzón</th><th>Formas de pago</th><th class="num">Propina</th><th class="num">Total</th></tr></thead>
			<tbody></tbody>
		</table>
	</div>
</div>
