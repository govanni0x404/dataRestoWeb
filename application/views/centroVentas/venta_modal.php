<?php
/** v1.126.0: detalle de una venta (productos y pagos); se abre encima de la lista de ventas de un grupo. */
?>
<style>
	#modalCvVenta { z-index: 1070; }
	.cv-pago-cambiar { display: flex; gap: 6px; }
	.cv-pago-cambiar select { min-width: 150px; }
</style>
<div id="modalCvVenta" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="cvVentaTitulo">
	<div class="modal-dialog modal-lg" role="document">
		<div class="modal-content">
			<div class="modal-header btn-success">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="cvVentaTitulo">Venta</h4>
			</div>
			<div class="modal-body">
				<h5 style="font-weight: 700;">Productos</h5>
				<div class="table-responsive">
					<table class="table table-condensed" id="cvVentaLineas">
						<thead><tr><th>Producto</th><th class="text-right">Cantidad</th><th class="text-right">Precio</th><th class="text-right">Total</th></tr></thead>
						<tbody></tbody><tfoot></tfoot>
					</table>
				</div>
				<h5 style="font-weight: 700; margin-top: 16px;">Pagos</h5>
				<div class="table-responsive">
					<table class="table table-condensed" id="cvVentaPagos">
						<thead><tr><th>Forma de pago</th><th class="text-right">Monto</th><th></th></tr></thead>
						<tbody></tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>
