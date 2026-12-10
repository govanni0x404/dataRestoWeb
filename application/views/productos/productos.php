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
	/* v1.71.0 (pedido del usuario: "más arriba y con otro diseño"): filtro en la fila de los botones, a la izquierda,
	   como interruptor de pestañas (la elegida en blanco sobre el riel gris) */
	.t-productos .t-acciones .carta-filtro { margin-right: auto; }
	.carta-filtro { display: inline-flex; align-items: center; gap: 2px; padding: 4px; border-radius: 999px;
		background: var(--t-fondo-suave, #EFE9E1); box-shadow: inset 0 1px 2px rgba(0, 0, 0, .06); }
	.carta-filtro button { position: relative; display: inline-flex; align-items: center; gap: 7px; min-height: 34px; padding: 6px 14px; border: 0;
		border-radius: 999px; background: transparent; color: var(--t-texto-suave, #6E5E50); font-size: 13px; font-weight: 600; cursor: pointer;
		transition: background .18s, color .18s, box-shadow .18s; }
	.carta-filtro button:hover { color: var(--t-texto, #2E211A); }
	.carta-filtro button[aria-pressed="true"] { background: #fff; color: #B4432E; box-shadow: 0 1px 3px rgba(60, 35, 20, .18), 0 0 0 1px rgba(60, 35, 20, .05); }
	.carta-filtro button:focus-visible { outline: 2px solid #B4432E; outline-offset: 2px; }
	.carta-filtro b { min-width: 22px; padding: 1px 7px; border-radius: 999px; background: rgba(0, 0, 0, .07); color: inherit; font-size: 11px;
		font-weight: 700; text-align: center; }
	.carta-filtro button[aria-pressed="true"] b { background: #B4432E; color: #fff; }
	html[data-tema="dark"] .carta-filtro { background: rgba(255, 255, 255, .06); box-shadow: inset 0 1px 2px rgba(0, 0, 0, .3); }
	html[data-tema="dark"] .carta-filtro button { color: rgba(255, 255, 255, .65); }
	html[data-tema="dark"] .carta-filtro button:hover { color: #fff; }
	html[data-tema="dark"] .carta-filtro button[aria-pressed="true"] { background: rgba(255, 255, 255, .12); color: #F2A08C; box-shadow: none; }
	html[data-tema="dark"] .carta-filtro button[aria-pressed="true"] b { background: #E07A5F; color: #1E1612; }
	@media (max-width: 767px) {
		/* en celular: arriba de los botones, a todo el ancho y sin íconos, para que quepan las 3 opciones */
		.t-productos .t-acciones .carta-filtro { order: -1; display: flex; width: 100%; box-sizing: border-box; margin: 0 0 6px; }
		.carta-filtro button { flex: 1 1 0; min-width: 0; justify-content: center; gap: 5px; padding-inline: 6px; }
		.carta-filtro button i { display: none; }
	}
	.carta-tipo { display: inline-block; margin-right: 6px; padding: 1px 7px; border-radius: 6px; font-size: 10.5px; font-weight: 700; letter-spacing: .03em;
		vertical-align: 1px; white-space: nowrap; }
	.carta-tipo-promo { background: #FCE9E4; color: #9A3520; }
	.carta-tipo-sushi { background: #E3F1EA; color: #1F6B47; }
	.carta-tipo-pack { background: #ECE7F6; color: #55418A; }
	html[data-tema="dark"] .carta-tipo-promo { background: rgba(232, 120, 96, .18); color: #F2A08C; }
	html[data-tema="dark"] .carta-tipo-sushi { background: rgba(80, 190, 140, .16); color: #8FD9B4; }
	html[data-tema="dark"] .carta-tipo-pack { background: rgba(150, 125, 220, .18); color: #C3B4F0; }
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
					<!-- v1.71.0 (pedido del usuario): ver solo productos, productos y promos, o solo las promos -->
					<div class="carta-filtro" role="group" aria-label="Mostrar en la lista"
						title="Las promos se editan en su ventana (Promos o Promos Sushi): al tocar una en la lista se abre ahí">
						<button type="button" data-filtro="productos" aria-pressed="true"><i class="fa fa-cube"></i> Productos <b data-cuenta="productos">0</b></button>
						<button type="button" data-filtro="todos" aria-pressed="false"><i class="fa fa-th-list"></i> Todo <b data-cuenta="todos">0</b></button>
						<button type="button" data-filtro="promos" aria-pressed="false"><i class="fa fa-tags"></i> Promos <b data-cuenta="promos">0</b></button>
					</div>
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