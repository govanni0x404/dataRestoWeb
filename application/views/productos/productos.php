<?php
date_default_timezone_set('America/Santiago');
$date = new DateTime('now');
$date->modify('last day of this month');
$fechaActual = date('Y-m-d');
?>
<style>
	/* Estrella de favoritos de la Caja en el listado de la Carta */
	#tableCartaProductos .btn-favorito { width: 34px; height: 34px; padding: 0; border: 1px solid transparent; border-radius: 50%; background: transparent;
		color: #C9BBAA; font-size: 18px; line-height: 32px; cursor: pointer; transition: color .15s, background .15s; }
	#tableCartaProductos .btn-favorito:hover { background: var(--t-aviso-fondo, #FFF6E3); color: #E3A008; }
	#tableCartaProductos .btn-favorito.activo { color: #E3A008; }
	#tableCartaProductos .btn-favorito:focus-visible { outline: 2px solid #E3A008; outline-offset: 1px; }
	#tableCartaProductos .btn-favorito[disabled] { opacity: .5; cursor: progress; }
	@container tabla (max-width: 540px) {
		#tableCartaProductos .col-favorito { padding-inline: 4px; }
		#tableCartaProductos .btn-favorito { min-width: 44px; min-height: 44px; }
	}
</style>
<div class="content-header">
	<div class="header-icon">
		<i class="pe-7s-photo-gallery"></i>
	</div>
	<div class="header-title">
		<h1>Carta De Productos</h1>
		<small id="caja"></small>
		<ol class="breadcrumb">
			<li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Reportes</a></li>
			<li class="active">Carta De Productos</li>
		</ol>
	</div>
</div>

<div class="container-padding t-productos">
	<input type="number" class="form-control" style="display: none;" name="id_rol" id="id_rol" value="0" min="0" oninput="validity.valid||(value='');">
	<div class="row">
		<div class="col-xs-12">
			<div class="panel panel-success lobidisable">
				<div class="panel-heading">
					<div class="panel-title">
						<i class="pe-7s-menu"></i>
						<h4>Listado De Productos</h4>
					</div>
				</div>
				<div class="t-acciones">
					<button onclick="crearNuevoProducto()" type="button" class="btn btn-primary">
						<i class="fa fa-plus"></i> Crear Nuevo Producto
					</button>
					<!-- v1.36.0 (pedido del usuario): promos normales (productos/promos.php), siempre -->
					<button onclick="abrirPromos()" type="button" class="btn btn-success">
						<i class="fa fa-tags"></i> Promos
					</button>
					<!-- 05-12-2026 (combos y tamaños): grupos de tamaños, ej. Pizza Pepperoni: Mediana / Familiar (productos/tamanos.php) -->
					<button onclick="abrirTamanos()" type="button" class="btn btn-success">
						<i class="fa fa-expand"></i> Tamaños
					</button>
					<?php if (!isset($promosSushi) || $promosSushi) : ?>
					<!-- v1.25.0: promos de sushi armables (productos/promoSushi.php); v1.36.0: solo si están activadas en Configuraciones -->
					<button onclick="abrirPromosSushi()" type="button" class="btn btn-success">
						<i class="fa fa-th"></i> Promos Sushi
					</button>
					<?php endif; ?>
				</div>
				<div class="panel-body">
					<div class="table-responsive">
						<table id="tableCartaProductos" class="display responsive" style="width: 100%">
							<thead>
								<tr>
									<th class="text text-center">N° PRODUCTO</th>
									<th class="text text-center">FAVORITO</th>
									<th class="text text-center">CODIGO DE BARRAS</th>
									<th class="text text-left">PRODUCTO</th>
									<th class="text text-left">FAMILIA</th>
									<th class="text text-left">U. MEDIDA</th>
									<th class="text text-center">IMPTO. VENTA</th>
									<th class="text text-center">IMPTO. ADICIONAL</th>
									<th class="text text-center">DESTINO DE IMPRESION</th>
									<th class="text text-left">BODEGA</th>
									<th class="text text-center">PONDERADO</th>
									<th class="text text-center">MENU</th>
									<th class="text text-center">SUB FAMILIA</th>
									<th class="text text-center">RECETA</th>
									<th class="text text-center">VIGENTE</th>
									<th class="text text-center">CON AGREGADO</th>
									<th class="text text-center">VENTA PUBLICO</th>
									<th class="text text-center">PERMITE PORCION</th>
									<th class="text text-center">VENTA X STOCK</th>
									<th class="text text-center">ELABORACION PROPIA</th>
									<th class="text text-center">VENTA SIN PRECIO</th>
									<th class="text text-center">VENTA DIRECTA</th>
									<th class="text text-center">PEDIR CANTIDAD EN VENTA</th>
									<th class="text text-center">VER DISPOSITIVO MOVIL</th>
									<th class="text text-center">PERMITE CORTESIA</th>
									<th><span class="sr-only">Detalle</span></th>
								</tr>
							</thead>
							<tfoot>
								<tr>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
									<th></th>
								</tr>
							</tfoot>
						</table>
					</div>
				</div>
			</div>
		</div>
	</div>
</div>