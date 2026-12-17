<?php
/*
 * v1.63.0 (pedido del usuario: "abajo de Subrecetas otro módulo, solo para los insumos que tienen producción, para saber
 * cuáles son, ver la producción que tienen y modificarla"). Datos: InsumosProduccion::datos. Editar: el mismo editor
 * de la receta de producción de Insumos (insumos/recetaProduccion.php). Lógica en insumos/produccionJs.php.
 */
?>
<script>var base_url = window.base_url || "<?= base_url() ?>"; /* lo usa Unidades (jsEquivalencias) */</script>
<div class="content-header">
	<div class="header-icon"><i class="fa fa-flask"></i></div>
	<div class="header-title">
		<h1>Producción</h1>
		<small>Insumos que se elaboran con una receta de producción</small>
		<ol class="breadcrumb">
			<li><a href="<?= site_url('Dashboard') ?>"><i class="pe-7s-home"></i>Inicio</a></li>
			<li><a href="<?= site_url('Insumos') ?>">Insumos</a></li>
			<li class="active">Producción</li>
		</ol>
	</div>
</div>

<style>
	.pr-barra { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin-bottom: 14px; }
	.pr-buscar { position: relative; flex: 1 1 260px; max-width: 420px; }
	.pr-buscar i { position: absolute; left: 11px; top: 11px; color: var(--t-texto-suave, #6B7280); }
	.pr-buscar input { padding-left: 32px; height: 38px; }
	.pr-cuenta { color: var(--t-texto-suave, #6B7280); font-size: 13px; }
	.pr-barra .btn { height: 38px; }
	.pr-barra .btn i { margin-right: 4px; }
	.pr-insumo { border: 1px solid var(--t-borde, #E5E7EB); border-left: 4px solid var(--t-primario, #15803D); border-radius: 10px; background: #fff;
		margin-bottom: 14px; }
	.pr-cab { display: flex; flex-wrap: wrap; gap: 6px 18px; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--t-borde, #E5E7EB); }
	.pr-cab h2 { margin: 0; font-size: 16px; font-weight: 800; flex: 1 1 220px; color: var(--t-texto-fuerte, #111827); }
	.pr-dato { font-size: 13px; color: var(--t-texto-suave, #4B5563); }
	.pr-dato b { color: var(--t-texto-fuerte, #111827); }
	.pr-receta { padding: 12px 16px; border-bottom: 1px dashed var(--t-borde, #E5E7EB); }
	.pr-receta:last-of-type { border-bottom: 0; }
	.pr-receta.no-vigente { opacity: .6; }
	.pr-receta-cab { display: flex; flex-wrap: wrap; gap: 6px 14px; align-items: center; margin-bottom: 8px; }
	.pr-receta-cab h3 { margin: 0; font-size: 14px; font-weight: 700; flex: 1 1 200px; }
	.pr-etiqueta { display: inline-block; padding: 2px 8px; border-radius: 10px; font-size: 11.5px; font-weight: 700; }
	.pr-etiqueta.si { background: var(--t-primario-suave, #E8F5EC); color: var(--t-primario, #15803D); }
	.pr-etiqueta.no { background: #F3F4F6; color: #6B7280; }
	.pr-tabla { width: 100%; font-size: 13px; }
	.pr-tabla th { font-size: 11px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave, #6B7280); font-weight: 600;
		padding: 4px 8px; border-bottom: 1px solid var(--t-borde, #E5E7EB); }
	.pr-tabla td { padding: 5px 8px; border-bottom: 1px solid #F3F4F6; }
	.pr-tabla .num { text-align: right; white-space: nowrap; }
	.pr-total { display: flex; flex-wrap: wrap; gap: 4px 20px; margin-top: 8px; padding: 8px 10px; border-radius: 8px; font-size: 13px;
		background: var(--t-primario-suave, #E8F5EC); }
	.pr-total b { font-size: 14px; }
	.pr-aviso { color: #B45309; font-size: 12px; flex: 1 1 100%; }
	.pr-pie { padding: 10px 16px; }
	.pr-vacio { padding: 30px; text-align: center; color: var(--t-texto-suave, #6B7280); border: 1px dashed var(--t-borde, #E5E7EB); border-radius: 10px; background: #fff; }
	#ModalNuevaProduccion .modal-header, #ModalProducir .modal-header { border-top: 3px solid var(--t-primario, #15803D); }
	@media (max-width: 575px) {
		.pr-barra .btn, .pr-buscar { width: 100%; max-width: none; flex-basis: 100%; }
		.pr-tabla .pr-bodega { display: none; }
	}
</style>

<div class="row">
	<div class="col-xs-12 m-b-20">
		<div class="panel-body">
			<div class="pr-barra">
				<div class="pr-buscar">
					<label for="prFiltro" class="sr-only">Buscar insumo o receta</label>
					<i class="fa fa-search" aria-hidden="true"></i>
					<input type="search" class="form-control" id="prFiltro" placeholder="Buscar insumo, receta o ingrediente" autocomplete="off">
				</div>
				<span class="pr-cuenta" id="prCuenta" role="status"></span>
				<?php /* v1.88.0 (pedido del usuario): "Crear receta de producción" y al lado "Realizar producción" (la misma ventana de Insumos) */ ?>
				<button type="button" class="btn btn-primary" id="prProducir" style="margin-left:auto"><i class="fa fa-flask"></i> Realizar producción</button>
				<button type="button" class="btn btn-success" id="prNueva"><i class="fa fa-plus"></i> Crear receta de producción</button>
			</div>
			<div id="prLista"><div class="pr-vacio"><i class="fa fa-spinner fa-spin"></i> Cargando…</div></div>
		</div>
	</div>
</div>

<!-- v1.88.0: Realizar producción: elegir qué insumo se produce; después se elige la receta y la cantidad (como en Insumos) -->
<div id="ModalProducir" class="modal fade" role="dialog" tabindex="-1" aria-labelledby="prProducirTitulo">
	<div class="modal-dialog" style="width: 460px; max-width: calc(100vw - 24px);">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="prProducirTitulo"><i class="fa fa-flask"></i> Realizar producción</h4>
			</div>
			<div class="modal-body">
				<label for="prProducirInsumo">¿Qué insumo se produce?</label>
				<select class="form-control" id="prProducirInsumo" style="width:100%"></select>
				<p class="help-block">Solo salen los insumos con receta de producción: después eliges la receta y cuánto producir, y los insumos se cargan solos. Si el insumo no está, crea su receta con "Crear receta de producción".</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Salir</button>
				<button type="button" class="btn btn-primary" id="prProducirSeguir"><i class="fa fa-check"></i> Seguir</button>
			</div>
		</div>
	</div>
</div>

<!-- Crear receta de producción: elegir un insumo que todavía no tiene receta de producción -->
<div id="ModalNuevaProduccion" class="modal fade" role="dialog" tabindex="-1" aria-labelledby="prNuevaTitulo">
	<div class="modal-dialog" style="width: 460px; max-width: calc(100vw - 24px);">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
				<h4 class="modal-title" id="prNuevaTitulo"><i class="fa fa-flask"></i> Crear receta de producción</h4>
			</div>
			<div class="modal-body">
				<label for="prNuevaInsumo">¿Qué insumo se produce?</label>
				<select class="form-control" id="prNuevaInsumo" style="width:100%"></select>
				<p class="help-block">Solo salen los insumos que todavía no tienen receta de producción. Si el insumo no existe, créalo primero en Insumos.</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-default" data-dismiss="modal"><i class="fa fa-times"></i> Salir</button>
				<button type="button" class="btn btn-success" id="prNuevaSeguir"><i class="fa fa-check"></i> Crear su receta</button>
			</div>
		</div>
	</div>
</div>
