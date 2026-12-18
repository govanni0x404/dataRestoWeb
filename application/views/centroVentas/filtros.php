<?php
/**
 * Filtros de Consultas > Ventas (los mismos en Agrupado y Venta por venta; se recuerdan al cambiar de pestaña).
 * v1.127.0 (pedido del usuario): arriba solo Desde, Hasta, Consultar y Filtros. "Filtros" abre un panel debajo con todo
 * ordenado: Agrupar por, período rápido, listas (documento, forma de pago, caja, cajero, garzón, familia) que vienen
 * todas marcadas, y lo que se incluye. "Aplicar" consulta con lo elegido y cierra el panel.
 * $catalogos: documentos, formas de pago, familias, usuarios y cajas; $agrupaciones: las que el rol puede ver.
 */
$__hoy = date('Y-m-d');
/** Una lista desplegable con casillas, todas marcadas. */
$__multi = function ($id, $titulo, $lista, $todas, $extra = array()) {
	$items = array_merge($extra, $lista);
	$h = '<div class="cv-multi" id="' . $id . '" data-titulo="' . html_escape($titulo) . '" data-todas="' . html_escape($todas) . '">'
		. '<label class="cv-etq">' . html_escape($titulo) . '</label>'
		. '<button type="button" class="cv-multi-boton form-control" aria-haspopup="true" aria-expanded="false"><span>' . html_escape($todas) . '</span><i class="fa fa-caret-down" aria-hidden="true"></i></button>'
		. '<div class="cv-multi-lista" hidden>';
	if (count($items) > 8) $h .= '<input type="search" class="form-control input-sm cv-multi-buscar" placeholder="Buscar…" aria-label="Buscar en ' . html_escape($titulo) . '">';
	$h .= '<div class="cv-multi-acciones"><button type="button" data-marcar="1">Marcar todas</button><button type="button" data-marcar="0">Quitar todas</button></div><div class="cv-multi-items">';
	foreach ($items as $x) {
		$h .= '<label><input type="checkbox" value="' . (int)$x['id'] . '" checked> <span>' . html_escape($x['nombre']) . '</span></label>';
	}
	if (!$items) $h .= '<p class="cv-multi-vacio">No hay opciones.</p>';
	return $h . '</div></div></div>';
};
?>
<style>
	.cv-filtros { background: #fff; border: 1px solid var(--t-borde, #EADFD2); border-radius: 14px; padding: 16px 20px; margin: 0 0 16px; }
	.cv-barra { display: flex; flex-wrap: wrap; gap: 12px 14px; align-items: flex-end; }
	.cv-barra > div { min-width: 170px; }
	.cv-etq, .cv-filtros .cv-bloque > span { font-size: 12px; font-weight: 700; color: var(--t-texto-suave, #7A6A5E); margin-bottom: 4px; display: block; }
	.cv-filtros .form-control { height: 38px; }
	.cv-acciones { display: flex; gap: 8px; min-width: 0 !important; }
	.cv-acciones .btn { height: 38px; font-weight: 700; }
	.cv-num { display: inline-block; min-width: 18px; padding: 0 5px; margin-left: 4px; border-radius: 9px; background: var(--t-primario, #1F7A4D); color: #fff; font-size: 11px; line-height: 18px; }
	.cv-num:empty { display: none; }
	.cv-resumen { margin: 10px 0 0; font-size: 12px; color: var(--t-texto-suave, #7A6A5E); }
	.cv-resumen b { color: var(--t-texto, #3A2A22); }
	.cv-panel { margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--t-borde, #EADFD2); }
	.cv-panel[hidden] { display: none; }
	.cv-rejilla { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr)); gap: 14px 16px; }
	.cv-bloque { margin-bottom: 14px; }
	.cv-rapidos { display: flex; flex-wrap: wrap; gap: 6px; }
	.cv-rapidos button { border: 1px solid var(--t-borde, #EADFD2); background: #fff; border-radius: 16px; padding: 4px 12px; font-size: 12px; font-weight: 600; color: var(--t-texto-suave, #7A6A5E); }
	.cv-rapidos button:hover, .cv-rapidos button.activo { background: var(--t-primario, #1F7A4D); border-color: var(--t-primario, #1F7A4D); color: #fff; }
	.cv-multi { position: relative; }
	.cv-multi-boton { display: flex; align-items: center; justify-content: space-between; gap: 8px; text-align: left; background: #fff; cursor: pointer; }
	.cv-multi-boton span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	.cv-multi.parcial .cv-multi-boton { border-color: var(--t-primario, #1F7A4D); font-weight: 700; color: var(--t-primario, #1F7A4D); }
	.cv-multi.vacio .cv-multi-boton { border-color: #C0392B; color: #C0392B; }
	.cv-multi-lista { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; margin-top: 4px; background: #fff; border: 1px solid var(--t-borde, #EADFD2);
		border-radius: 10px; box-shadow: 0 10px 28px rgba(0, 0, 0, .14); padding: 8px; min-width: 240px; }
	.cv-multi-buscar { margin-bottom: 6px; }
	.cv-multi-acciones { display: flex; gap: 6px; margin-bottom: 6px; }
	.cv-multi-acciones button { flex: 1; border: 1px solid var(--t-borde, #EADFD2); background: #FBF8F4; border-radius: 6px; font-size: 12px; font-weight: 600; padding: 3px 6px; }
	.cv-multi-items { max-height: 240px; overflow: auto; }
	.cv-multi-items label { display: flex; align-items: center; gap: 8px; margin: 0; padding: 5px 6px; border-radius: 6px; font-weight: 500; cursor: pointer; }
	.cv-multi-items label:hover { background: #F6F1EA; }
	.cv-multi-items label[hidden] { display: none; }
	.cv-multi-vacio { margin: 6px; color: var(--t-texto-tenue, #A89A8C); }
	.cv-incluir { display: flex; flex-wrap: wrap; gap: 6px 18px; align-items: center; }
	.cv-incluir label { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; font-size: 13px; margin: 0; color: var(--t-texto, #3A2A22); cursor: pointer; }
	.cv-ayuda { display: block; margin-top: 4px; color: var(--t-texto-tenue, #A89A8C); font-size: 12px; }
	.cv-pie { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; align-items: center; margin-top: 4px; }
	.cv-pie .cv-aviso { margin-right: auto; color: #C0392B; font-size: 13px; font-weight: 600; }
	.cv-pie .btn { font-weight: 700; }
</style>
<div class="cv-filtros" id="cvFiltros">
	<div class="cv-barra">
		<div><label class="cv-etq" for="cvDesde">Desde</label><input type="date" class="form-control" id="cvDesde" value="<?= $__hoy ?>" max="<?= $__hoy ?>"></div>
		<div><label class="cv-etq" for="cvHasta">Hasta</label><input type="date" class="form-control" id="cvHasta" value="<?= $__hoy ?>"></div>
		<div class="cv-acciones">
			<button type="button" class="btn btn-success" id="cvConsultar"><i class="fa fa-search" aria-hidden="true"></i> Consultar</button>
			<button type="button" class="btn btn-default" id="cvBotonFiltros" aria-expanded="false" aria-controls="cvPanel"><i class="fa fa-sliders" aria-hidden="true"></i> Filtros<span class="cv-num" id="cvNumFiltros"></span></button>
		</div>
	</div>
	<p class="cv-resumen" id="cvResumenFiltros"></p>

	<div class="cv-panel" id="cvPanel" hidden>
		<div class="cv-rejilla cv-bloque">
			<?php if ($activa === 'agrupado') : ?>
				<div><label class="cv-etq" for="cvAgrupar">Agrupar por</label>
					<select class="form-control" id="cvAgrupar">
						<?php foreach ($agrupaciones as $k => $n) : ?><option value="<?= $k ?>"><?= html_escape($n) ?></option><?php endforeach; ?>
					</select>
				</div>
			<?php endif; ?>
			<div style="grid-column: span 2;"><span class="cv-etq">Período rápido</span>
				<div class="cv-rapidos" role="group" aria-label="Períodos rápidos">
					<button type="button" data-periodo="hoy">Hoy</button>
					<button type="button" data-periodo="ayer">Ayer</button>
					<button type="button" data-periodo="semana">Últimos 7 días</button>
					<button type="button" data-periodo="mes">Este mes</button>
					<button type="button" data-periodo="mes_pasado">Mes pasado</button>
					<button type="button" data-periodo="anio">Este año</button>
					<button type="button" data-periodo="12meses">Últimos 12 meses</button>
				</div>
			</div>
		</div>
		<div class="cv-rejilla cv-bloque">
			<?= $__multi('cvDocumento', 'Documento', $catalogos['documentos'], 'Todos') ?>
			<?= $__multi('cvFpago', 'Forma de pago', $catalogos['formas_pago'], 'Todas') ?>
			<?= $__multi('cvCaja', 'Caja (turno)', $catalogos['cajas'], 'Todas') ?>
			<?= $__multi('cvCajero', 'Cajero', $catalogos['usuarios'], 'Todos') ?>
			<?= $__multi('cvGarzon', 'Garzón', $catalogos['usuarios'], 'Todos', array(array('id' => 0, 'nombre' => 'Sin garzón'))) ?>
			<?= $__multi('cvFamilia', 'Familia', $catalogos['familias'], 'Todas') ?>
		</div>
		<div class="cv-bloque">
			<span class="cv-etq">Incluir también</span>
			<div class="cv-incluir">
				<label><input type="checkbox" id="cvCortesias"> Cortesías</label>
				<label><input type="checkbox" id="cvNc"> Notas de crédito</label>
				<label><input type="checkbox" id="cvInternas"> Documentos internos</label>
			</div>
			<small class="cv-ayuda">Las ventas anuladas nunca se cuentan. Cortesías, notas de crédito (restan) y documentos internos (como el comprobante interno) quedan fuera salvo que los marques.</small>
		</div>
		<div class="cv-pie">
			<span class="cv-aviso" id="cvAvisoFiltros" role="alert"></span>
			<button type="button" class="btn btn-link" id="cvRestablecer">Restablecer</button>
			<button type="button" class="btn btn-default" id="cvCancelar">Cancelar</button>
			<button type="button" class="btn btn-success" id="cvAplicar"><i class="fa fa-check" aria-hidden="true"></i> Aplicar</button>
		</div>
	</div>
</div>
