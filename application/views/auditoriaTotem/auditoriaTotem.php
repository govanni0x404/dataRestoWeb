<?php
date_default_timezone_set('America/Santiago');
$desde = date('d-m-Y', strtotime('-6 days'));
$hasta = date('d-m-Y');
?>
<link href="<?php echo base_url() ?>assets/dist/css/reportes.css?v=2" rel="stylesheet" type="text/css" />
<link href="<?php echo base_url() ?>assets/dist/css/auditoria.css?v=4" rel="stylesheet" type="text/css" />
<style>
	/* Consultas > Auditoría del tótem (05-12-2026) */
	.at-filtro-solo { display: flex; align-items: center; gap: 8px; margin: 26px 0 0; font-weight: 600; cursor: pointer; }
	.at-filtro-solo input { width: 18px; height: 18px; margin: 0; }
	#atTabla td .aud-chip { margin: 2px 4px 2px 0; }
	#atTabla td:first-child { min-width: 170px; }
	.at-cab { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 12px; margin-bottom: 8px; }
	.at-cab b { font-size: 16px; color: var(--aud-fuerte); }
	.at-cab .sub { color: var(--aud-suave); font-size: 12px; }
	.at-productos { margin: 0 0 10px; color: var(--aud-suave); font-size: 13px; }
	@media print { .no-imprimir { display: none !important; } }
</style>
<div class="content-header rep-encabezado">
	<div class="header-icon"><i class="pe-7s-phone"></i></div>
	<div class="header-title">
		<h1>Auditoría del tótem</h1>
		<small>Pedidos del tótem: cobro, carga en la caja, productos quitados y anulaciones con su justificación</small>
		<ol class="breadcrumb">
			<li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Reportes</a></li>
			<li class="active">Auditoría del tótem</li>
		</ol>
	</div>
</div>

<div class="row aud">
	<div class="col-xs-12 m-b-20">
		<ul class="nav nav-tabs t-filtros reporte-filtros rep-panel-filtros">
			<div class="col-md-3">
				<label for="date-range-picker">Período</label>
				<div class="input-prepend input-group">
					<span class="add-on input-group-addon"><i class="fa fa-calendar"></i></span>
					<input type="text" id="date-range-picker" class="form-control" value="<?php echo $desde; ?> - <?php echo $hasta; ?>" />
				</div>
			</div>
			<div class="col-md-3">
				<label class="at-filtro-solo"><input type="checkbox" id="chkSoloObs"> Solo con observaciones</label>
			</div>
			<div class="col-md-2">
				<button id="btnConsultar" class="btn btn-success btn-rounded w-md m-b-1 reporte-buscar"><i class="fa fa-search"></i> Consultar</button>
			</div>
			<div class="col-md-4 col-sm-12 rep-exportar">
				<button id="btnImprimir" class="btn btn-default w-md m-b-1" disabled><i class="fa fa-print"></i> Imprimir</button>
				<button id="btnCsv" class="btn btn-default w-md m-b-1" disabled><i class="fa fa-file-excel-o"></i> Exportar (CSV)</button>
			</div>
		</ul>

		<div class="rep-cuerpo">
			<div class="aud-kpis" id="atKpis"></div>
			<div class="aud-cuadro">
				<section class="aud-card">
					<header>
						<h4>Pedidos</h4>
						<div class="aud-buscar no-imprimir"><i class="fa fa-search"></i><input type="text" id="atBuscar" class="form-control" placeholder="Buscar por número, cliente, tótem, producto o justificación" autocomplete="off"></div>
					</header>
					<div class="aud-scroll" data-tabla-scroll="Pedidos del tótem" style="max-height: 620px">
						<table class="aud-tabla" id="atTabla">
							<thead><tr><th>Pedido</th><th>Observaciones</th><th class="num">Monto</th></tr></thead>
							<tbody><tr><td colspan="3" class="aud-vacio">Cargando…</td></tr></tbody>
						</table>
					</div>
				</section>
				<section class="aud-card" id="atDetalle">
					<header><h4>Qué pasó con el pedido</h4><small>Elige un pedido de la lista</small></header>
					<div class="aud-vacio"><i class="fa fa-hand-o-left"></i>Elige un pedido para ver su historia</div>
				</section>
			</div>
		</div>
	</div>
</div>
