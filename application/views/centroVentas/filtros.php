<?php
/**
 * v1.126.0: filtros de Consultas > Ventas (los mismos en Agrupado y Venta por venta; se recuerdan al cambiar de pestaña).
 * $catalogos: documentos, formas de pago, familias, usuarios y cajas; $agrupaciones: las que el rol puede ver.
 */
$__opciones = function ($lista, $todos) {
	$h = '<option value="0">' . html_escape($todos) . '</option>';
	foreach ($lista as $x) $h .= '<option value="' . (int)$x['id'] . '">' . html_escape($x['nombre']) . '</option>';
	return $h;
};
$__hoy = date('Y-m-d');
?>
<style>
	.cv-filtros { background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; padding: 16px 18px; margin: 0 0 16px; }
	.cv-fila { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 190px), 1fr)); gap: 12px 14px; align-items: end; }
	.cv-filtros label { font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); margin-bottom: 4px; display: block; }
	.cv-filtros .form-control { height: 38px; }
	.cv-rapidos { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0 0; }
	.cv-rapidos button { border: 1px solid var(--t-borde, #EADFD2); background: #fff; border-radius: 16px; padding: 3px 11px; font-size: 12px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); }
	.cv-rapidos button:hover, .cv-rapidos button.activo { background: var(--t-primario, #1F7A4D); border-color: var(--t-primario, #1F7A4D); color: #fff; }
	.cv-incluir { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 12px 0 0; padding-top: 10px; border-top: 1px dashed var(--t-borde, #EADFD2); align-items: center; }
	.cv-incluir > span { font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); }
	.cv-incluir label { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; font-size: 13px; margin: 0; color: var(--t-texto, #3A2A22); cursor: pointer; }
	.cv-incluir small { display: block; width: 100%; color: var(--t-texto-tenue, #A89A8C); font-size: 12px; }
	.cv-acciones { display: flex; gap: 8px; }
	.cv-acciones .btn { height: 38px; font-weight: 700; }
	.cv-mas { display: none; }
	.cv-filtros.abierto .cv-mas { display: block; }
</style>
<div class="cv-filtros" id="cvFiltros">
	<div class="cv-fila">
		<div><label for="cvDesde">Desde</label><input type="date" class="form-control" id="cvDesde" value="<?= $__hoy ?>" max="<?= $__hoy ?>"></div>
		<div><label for="cvHasta">Hasta</label><input type="date" class="form-control" id="cvHasta" value="<?= $__hoy ?>"></div>
		<?php if ($activa === 'agrupado') : ?>
			<div><label for="cvAgrupar">Agrupar por</label>
				<select class="form-control" id="cvAgrupar">
					<?php foreach ($agrupaciones as $k => $n) : ?><option value="<?= $k ?>"><?= html_escape($n) ?></option><?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>
		<div><label for="cvDocumento">Documento</label><select class="form-control" id="cvDocumento"><?= $__opciones($catalogos['documentos'], 'Todos') ?></select></div>
		<div><label for="cvFpago">Forma de pago</label><select class="form-control" id="cvFpago"><?= $__opciones($catalogos['formas_pago'], 'Todas') ?></select></div>
		<div class="cv-acciones">
			<button type="button" class="btn btn-success" id="cvConsultar"><i class="fa fa-search" aria-hidden="true"></i> Consultar</button>
			<button type="button" class="btn btn-default" id="cvMasFiltros" aria-expanded="false" title="Caja, cajero, garzón y familia"><i class="fa fa-sliders" aria-hidden="true"></i> Más</button>
		</div>
	</div>
	<div class="cv-rapidos" role="group" aria-label="Períodos rápidos">
		<button type="button" data-periodo="hoy">Hoy</button>
		<button type="button" data-periodo="ayer">Ayer</button>
		<button type="button" data-periodo="semana">Últimos 7 días</button>
		<button type="button" data-periodo="mes">Este mes</button>
		<button type="button" data-periodo="mes_pasado">Mes pasado</button>
		<button type="button" data-periodo="anio">Este año</button>
		<button type="button" data-periodo="12meses">Últimos 12 meses</button>
	</div>
	<div class="cv-mas">
		<div class="cv-fila" style="margin-top: 12px;">
			<div><label for="cvCaja">Caja (turno)</label><select class="form-control" id="cvCaja"><?= $__opciones($catalogos['cajas'], 'Todas') ?></select></div>
			<div><label for="cvCajero">Cajero</label><select class="form-control" id="cvCajero"><?= $__opciones($catalogos['usuarios'], 'Todos') ?></select></div>
			<div><label for="cvGarzon">Garzón</label><select class="form-control" id="cvGarzon"><?= $__opciones($catalogos['usuarios'], 'Todos') ?></select></div>
			<div><label for="cvFamilia">Familia</label><select class="form-control" id="cvFamilia"><?= $__opciones($catalogos['familias'], 'Todas') ?></select></div>
		</div>
	</div>
	<div class="cv-incluir">
		<span>Incluir también:</span>
		<label><input type="checkbox" id="cvCortesias"> Cortesías</label>
		<label><input type="checkbox" id="cvNc"> Notas de crédito</label>
		<label><input type="checkbox" id="cvInternas"> Documentos internos</label>
		<small>Las ventas anuladas nunca se cuentan. Cortesías, notas de crédito (restan) y documentos internos (como el comprobante interno) quedan fuera salvo que los marques.</small>
	</div>
</div>
