<?php $this->load->view('umedida/jsEquivalencias.php'); ?>
<?php $this->load->view('recetas/buscadorInsumos.php'); /* v1.37.11: buscar insumos como en la Caja */ ?>
<?php $this->load->view('recetas/resumenReceta.php'); /* v1.37.14: costo total, neto y ganancia por porción */ ?>
<script>
/**
 * v1.34.0 (pedido del usuario: "que en las recetas tome los valores correspondientes, gramos, kilogramos"): la cantidad de
 * cada insumo se puede escribir en cualquier unidad que se pueda convertir (KILOGRAMO o GRAMO, LITRO o MILILITRO) y se
 * guarda en la unidad de receta del insumo. El costo usa el costo de 1 unidad de receta (costo_receta del servidor:
 * costo del kilo / 1000 para un insumo en gramos). Lo usan Recetas (recetas/modalRecetas.php) y la receta de la Carta
 * (productos/jsReceta.php); los dos formularios tienen los mismos campos.
 */
function recInsumoElegido() {
	var o = $('#cboCodBarraInsumoReceta').find('option:selected');
	return { id_umedida_receta: o.attr('idUmRec'), id_umedida_inventario: o.attr('idUmInv'), umedida_receta: o.attr('mRec'),
		umedida_inventario: o.attr('mInv'), nombre_umedida_receta: o.attr('umedida') || '' };
}
/** Opción del insumo para el combo, con lo que hace falta para convertir. */
function recOpcionInsumo(v, elegido) {
	return '<option ' + (elegido ? 'selected ' : '') + 'value="' + v.id_insumo + '" cbarra="' + v.cbarra + '" nombreInsumo="' + v.nombre_insumo
		+ '" esReceta="' + v.esreceta + '" umedida="' + v.nombre_umedida + '" costoPP="' + recRedondear(v.costo_receta, 4)
		+ '" idUmRec="' + v.id_umedida_receta + '" idUmInv="' + v.id_umedida_inventario + '" mRec="' + v.umedida_receta
		+ '" mInv="' + v.umedida_inventario + '" grupo="' + $('<div>').text(v.nombre_grupo_insumo || '').html().replace(/"/g, '&quot;') + '">' + v.cbarra + '/' + v.nombre_insumo + '</option>';
}
function recRedondear(n, dec) { var p = Math.pow(10, dec || 0); return Math.round((Number(n) || 0) * p) / p; }
/** Llena el combo de unidades con las que sirven para el insumo elegido (su unidad de receta primero). */
function recPintarUnidades() {
	var $u = $('#unidadLineaReceta').empty(), ins = recInsumoElegido();
	if (!Number($('#cboCodBarraInsumoReceta').val())) { $u.prop('disabled', true); recCalcularCostoLinea(); return; }
	Unidades.listo(function () {
		$u.empty();
		$.each(Unidades.delInsumo(ins), function (i, u) {
			$u.append($('<option>').val(u.id).text(u.nombre || ins.nombre_umedida_receta));
		});
		if (!$u.children().length) $u.append($('<option>').val(ins.id_umedida_receta).text(ins.nombre_umedida_receta));
		$u.val(String(ins.id_umedida_receta)).prop('disabled', $u.children().length < 2);
		recCalcularCostoLinea();
	});
}
/** La cantidad escrita, pasada a la unidad de receta del insumo (null si no se puede convertir). */
function recCantidadEnReceta() {
	var cant = Number(String($('#cantidadInsumoReceta').val()).replace(',', '.')) || 0;
	var r = Unidades.aReceta(recInsumoElegido(), cant, $('#unidadLineaReceta').val());
	return r === null ? null : recRedondear(r, 3);
}
/** v1.37.12: costo de 1 unidad de receta del insumo elegido, con todos sus decimales (el campo muestra solo 2) */
function recCostoElegido() {
	var c = Number($('#cboCodBarraInsumoReceta').find('option:selected').attr('costoPP'));
	return isFinite(c) && Number($('#cboCodBarraInsumoReceta').val()) ? c : (Number($('#costoInsumoReceta').val()) || 0);
}
/** v1.37.12 (pedido del usuario): costos con 2 decimales, como el sistema de escritorio (0.50 · 150.00) */
/**
 * v1.39.6: lee un número escrito a mano: "0,5" y "0.5" son medio; "1.234,5" y "1,234.5" son mil doscientos... Antes se
 * borraban las comas ("0,5" quedaba "05" = 5) y en la tabla se usaba parseFloat ("0,5" = 0). Devuelve NaN si está vacío.
 */
function recNumero(v) {
	var s = String(v == null ? '' : v).replace(/\s/g, '');
	if (s === '') return NaN;
	if (s.indexOf(',') >= 0 && s.indexOf('.') >= 0) s = s.lastIndexOf(',') > s.lastIndexOf('.') ? s.replace(/\./g, '').replace(',', '.') : s.replace(/,/g, '');
	else if (s.indexOf(',') >= 0) s = (s.match(/,/g).length === 1) ? s.replace(',', '.') : s.replace(/,/g, '');
	var n = Number(s);
	return isFinite(n) ? n : NaN;
}
function recDosDecimales(n) { return (Math.round((Number(n) || 0) * 100) / 100).toFixed(2); }
function recTextoInsumo(valor) { return $('<span>').text(valor == null ? '' : valor).html(); }

/** Carga una cantidad como insumo directo y suma las cantidades cuando el mismo insumo ya está en la tabla. */
function recAgregarInsumoEnTabla(id, codigo, nombre, esReceta, cantidad, unidad, costo, idDetalle) {
	var fila = $('#tableInsumoReceta tbody tr').filter(function () {
		return Number($(this).children('td').eq(1).text()) === Number(id);
	}).first();
	if (fila.length) {
		var campo = fila.find('input');
		var total = (recNumero(campo.val()) || 0) + Number(cantidad);
		campo.val(Number(total.toPrecision(14)));
		calcularDatos(Number(fila.attr('id')));
		return;
	}
	addToTable(Number($('#contador').val()), Number(idDetalle) || 0, Number(id), codigo, nombre, esReceta,
		Number(Number(cantidad).toPrecision(14)), unidad, costo, 0);
	$('#cant_lineas').val($('#tableInsumoReceta tbody tr').length);
}

function recCalcularCostoLinea() {
	var ins = recInsumoElegido(), costo = recCostoElegido(), enRec = recCantidadEnReceta();
	var idU = Number($('#unidadLineaReceta').val()), cant = Number(String($('#cantidadInsumoReceta').val()).replace(',', '.')) || 0;
	if (Number($('#cboCodBarraInsumoReceta').val())) $('#costoInsumoReceta').val(recDosDecimales(costo));
	$('#costoTotalInsumoReceta').val(enRec === null ? '' : recDosDecimales(enRec * costo));
	var $h = $('#equivLineaReceta');
	if (cant > 0 && enRec !== null && idU && idU !== Number(ins.id_umedida_receta)) {
		$h.html('<i class="fa fa-exchange"></i> ' + Unidades.fmt(cant) + ' ' + $('#unidadLineaReceta option:selected').text()
			+ ' = <b>' + Unidades.fmt(enRec) + ' ' + ins.nombre_umedida_receta + '</b>').prop('hidden', false);
	} else $h.prop('hidden', true);
}
$(document).on('change', '#unidadLineaReceta', recCalcularCostoLinea)
	.on('input keyup', '#cantidadInsumoReceta', recCalcularCostoLinea);
</script>
<style>
	.rec-equiv { margin-top: 4px; font-size: 12px; color: var(--t-primario, #15803D); }
	.rec-equiv i { margin-right: 3px; }
</style>
