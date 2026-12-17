<div class="content-header">
	<div class="header-icon">
		<i class="pe-7s-leaf"></i>
	</div>
	<div class="header-title">
		<h1>Insumos</h1>
		<small id="caja"></small>
		<ol class="breadcrumb">
			<li><a href="<?php echo base_url() ?>index.php/Dashboard"><i class="pe-7s-home"></i>Inicio</a></li>
			<li class="active">Insumos</li>
		</ol>
	</div>
</div> <!-- /.Content Header (Page header) -->

<style>
	/* Listado: acción principal en la cabecera del panel, tabla con aire */
	.t-lista > .panel-heading .panel-title { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; }
	.t-lista > .panel-heading .panel-title h4 { flex: 1 1 auto; }
	.t-lista > .panel-heading .t-acciones { margin: 0; }
	.t-lista > .panel-heading .btn i { color: #fff; margin-right: 4px; }
	.t-lista > .table-responsive { padding: 14px 18px 18px !important; margin: 0 !important; border: 0; }
	@media (max-width: 767px) { .t-lista > .panel-heading .t-acciones, .t-lista > .panel-heading .t-acciones .btn { width: 100%; } }
</style>

<div class="row">
	<div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
		<div class="panel-body">
			<!---------------------------------------------TABLAS RESUMEN STOCK POR BODEGA ------------------------------------------------------------>
			<div class="panel panel-success lobidisable t-lista">
				<div class="panel-heading">
					<div class="panel-title">
						<i class="pe-7s-leaf"></i>
						<h4>Insumos</h4>
						<div class="t-acciones"><button onclick="AbrirModalNuevoInsumo()" id="btnNuevoInsumo" type="button" class="btn btn-primary"><i class="fa fa-plus"></i> Crear Insumo</button></div>
					</div>
				</div>
				<div class="table-responsive" style="margin-top:10px; padding:5px;">
					<table id="tableInsumos" class="display responsive tabla-ajustada" style="width: 100%">
						<thead>
							<tr>
								<th class="text text-center">ID INSUMO</th>
								<th class="text text-center" style="width:1px">CODIGO DE BARRA</th>
								<th class="text text-left" style="width:100%">NOMBRE INSUMO</th>
								<th class="text text-left" style="width:100%">GRUPO INSUMO</th>
								<th class="text text-center">COSTO NETO PP</th>
								<th class="text text-center">COSTO BRUTO PP</th>
								<th class="text text-center">MED. INV</th>
								<th class="text text-center">UN. MEDIDA INV.</th>
								<th class="text text-center">MED. RECET</th>
								<th class="text text-center">UN. MED. RECETA</th>
								<th class="text text-center">IVA</th>
								<th class="text text-left">IMPTO. ADICIONAL</th>
								<th class="text text-center">% MERMA</th>
								<th class="text text-center">ES RECETA</th>
								<th class="text text-center">INVENTARIO CIERRE</th>
								<th class="text text-center">PRECIO U. COMPRA</th>
								<th class="text text-center">INVENTARIO C. CAJA</th>
								<th class="text text-center">OBSERVACION</th>
								<th class="text text-center"></th>
							</tr>
						</thead>
					</table>
				</div>
			</div>
		</div>
	</div>
</div>