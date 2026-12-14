<script>
/* v1.63.0: módulo Producción (insumos con receta de producción). Editar / Agregar receta abren el editor de Insumos
   (window.abrirRecetaProduccion); al cerrarlo la lista se vuelve a cargar con lo guardado. */
(function () {
	var urlDatos = '<?= site_url('InsumosProduccion/datos') ?>';
	var datos = { insumos: [], sin_produccion: [] };
	var esc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
	var pesos = function (n) { return '$' + Math.round(Number(n) || 0).toLocaleString('es-CL'); };
	var pesos2 = function (n) { return '$' + (Math.round((Number(n) || 0) * 100) / 100).toLocaleString('es-CL'); };
	var num = function (n) { return (Math.round((Number(n) || 0) * 1000) / 1000).toLocaleString('es-CL'); };
	var sinTilde = function (t) { return String(t || '').toLocaleLowerCase('es-CL').normalize('NFD').replace(/[̀-ͯ]/g, ''); };

	function cargar() {
		$.ajax({ url: urlDatos, dataType: 'json', cache: false }).done(function (r) {
			datos = r;
			pintar();
		}).fail(function () {
			$('#prLista').html('<div class="pr-vacio">No se pudieron cargar los insumos con producción. Recarga la página para reintentar.</div>');
		});
	}

	function htmlReceta(ins, r) {
		var filas = $.map(r.insumos, function (l) {
			return '<tr><td>' + esc(l.nombre) + '</td><td class="num">' + num(l.cantidad) + ' ' + esc(l.unidad) + '</td>'
				+ '<td class="pr-bodega">' + esc(l.bodega || '—') + '</td><td class="num">' + pesos(l.costo) + '</td></tr>';
		}).join('');
		var total = '<span>Costo de la receta: <b>' + pesos(r.costo) + '</b></span>';
		if (r.costo_unidad > 0) total += '<span>→ <b>' + pesos2(r.costo_unidad) + '</b> por ' + esc(ins.unidad || 'unidad') + '</span>';
		if (r.sin_costo.length) total += '<span class="pr-aviso"><i class="fa fa-exclamation-triangle"></i> Sin costo todavía: ' + esc(r.sin_costo.join(', ')) + '</span>';
		return '<div class="pr-receta' + (r.vigente ? '' : ' no-vigente') + '">'
			+ '<div class="pr-receta-cab"><h3>' + esc(r.nombre) + '</h3>'
			+ '<span class="pr-dato">Rinde <b>' + num(r.cantidad) + ' ' + esc(r.unidad) + '</b></span>'
			+ '<span class="pr-etiqueta ' + (r.vigente ? 'si">Vigente' : 'no">No vigente') + '</span>'
			+ '<button type="button" class="btn btn-primary btn-sm pr-editar" data-insumo="' + ins.id_insumo + '" data-receta="' + r.id + '">'
			+ '<i class="fa fa-pencil"></i> Modificar</button></div>'
			+ (r.insumos.length
				? '<div class="table-responsive"><table class="pr-tabla"><thead><tr><th>Insumo que lleva</th><th class="num">Cantidad</th>'
					+ '<th class="pr-bodega">Sale de la bodega</th><th class="num">Costo</th></tr></thead><tbody>' + filas + '</tbody></table></div>'
				: '<p class="pr-aviso">Esta receta todavía no tiene insumos. Presiona Modificar para agregarlos.</p>')
			+ '<div class="pr-total">' + total + '</div></div>';
	}

	function pintar() {
		var t = sinTilde($.trim($('#prFiltro').val()));
		var lista = $.grep(datos.insumos, function (ins) {
			if (!t) return true;
			if (sinTilde(ins.nombre_insumo).indexOf(t) >= 0) return true;
			return $.grep(ins.recetas, function (r) {
				return sinTilde(r.nombre).indexOf(t) >= 0 || $.grep(r.insumos, function (l) { return sinTilde(l.nombre).indexOf(t) >= 0; }).length > 0;
			}).length > 0;
		});
		var n = datos.insumos.length;
		$('#prCuenta').text(n === 0 ? '' : (t ? lista.length + ' de ' + n : n) + (n === 1 ? ' insumo con producción' : ' insumos con producción'));
		if (!n) {
			$('#prLista').html('<div class="pr-vacio"><i class="fa fa-flask fa-2x"></i><br>Todavía ningún insumo tiene receta de producción.<br>'
				+ 'Presiona <b>Crear receta de producción</b> para crear la primera.</div>');
			return;
		}
		if (!lista.length) { $('#prLista').html('<div class="pr-vacio">No hay insumos con producción que coincidan con la búsqueda.</div>'); return; }
		$('#prLista').html($.map(lista, function (ins) {
			return '<section class="pr-insumo" aria-label="' + esc(ins.nombre_insumo) + '"><div class="pr-cab"><h2>' + esc(ins.nombre_insumo) + '</h2>'
				+ '<span class="pr-dato">Stock: <b>' + num(ins.stock) + ' ' + esc(ins.unidad) + '</b></span>'
				+ '<span class="pr-dato">Costo actual: <b>' + pesos2(ins.costo) + '</b> por ' + esc(ins.unidad || 'unidad') + '</span>'
				+ '<span class="pr-dato">' + (ins.recetas.length === 1 ? '1 receta' : ins.recetas.length + ' recetas') + '</span>'
				+ '<button type="button" class="btn btn-primary btn-sm pr-producir" data-insumo="' + ins.id_insumo + '" data-nombre="' + esc(ins.nombre_insumo) + '">'
				+ '<i class="fa fa-flask"></i> Producir</button></div>'
				+ $.map(ins.recetas, function (r) { return htmlReceta(ins, r); }).join('')
				+ '<div class="pr-pie"><button type="button" class="btn btn-default btn-sm pr-agregar" data-insumo="' + ins.id_insumo + '">'
				+ '<i class="fa fa-plus"></i> Agregar otra receta</button></div></section>';
		}).join(''));
	}

	$('#prFiltro').on('input', pintar);
	$('#prLista').on('click', '.pr-editar', function () {
		window.abrirRecetaProduccion($(this).data('insumo'), Number($(this).data('receta')));
	}).on('click', '.pr-agregar', function () {
		window.abrirRecetaProduccion($(this).data('insumo'), 0);
	}).on('click', '.pr-producir', function () {
		window.abrirCargarProduccion(Number($(this).data('insumo')), String($(this).data('nombre')));
	});
	// v1.88.0: después de producir se ve el stock y el costo al día
	$(document).on('hidden.bs.modal', '#ModalRealizarProduccion', cargar);

	// v1.88.0 (pedido del usuario): Realizar producción desde este módulo, con la misma ventana de Insumos
	$('#prProducir').on('click', function () {
		var s = $('#prProducirInsumo');
		var con = $.map(datos.insumos, function (i) { return '<option value="' + i.id_insumo + '">' + esc(i.nombre_insumo) + '</option>'; }).join('');
		var sin = $.map(datos.sin_produccion, function (i) { return '<option value="' + i.id + '">' + esc(i.nombre) + '</option>'; }).join('');
		s.html('<option value="">Busca el insumo…</option>'
			+ (con ? '<optgroup label="Con receta de producción">' + con + '</optgroup>' : '')
			+ (sin ? '<optgroup label="Sin receta (los insumos se agregan a mano)">' + sin + '</optgroup>' : ''));
		if ($.fn.select2) s.select2({ dropdownParent: $('#ModalProducir') });
		s.val('').trigger('change');
		$('#ModalProducir').modal('show');
	});
	$('#prProducirSeguir').on('click', function () {
		var id = Number($('#prProducirInsumo').val());
		if (!id) { toastr.warning('Elige el insumo que se produce'); return; }
		var nombre = $('#prProducirInsumo option:selected').text();
		$('#ModalProducir').one('hidden.bs.modal', function () { window.abrirCargarProduccion(id, nombre); }).modal('hide');
	});
	// Al cerrar el editor se ve lo que se guardó
	$('#ModalRecetaProduccion').on('hidden.bs.modal', cargar);

	$('#prNueva').on('click', function () {
		var s = $('#prNuevaInsumo');
		if (!datos.sin_produccion.length) { showAppAlert('info', 'Todos los insumos ya tienen receta de producción. Crea el insumo en Insumos.'); return; }
		s.html('<option value="">Busca el insumo…</option>' + $.map(datos.sin_produccion, function (i) {
			return '<option value="' + i.id + '">' + esc(i.nombre) + '</option>';
		}).join(''));
		if ($.fn.select2) s.select2({ dropdownParent: $('#ModalNuevaProduccion') });
		s.val('').trigger('change');
		$('#ModalNuevaProduccion').modal('show');
	});
	$('#prNuevaSeguir').on('click', function () {
		var id = Number($('#prNuevaInsumo').val());
		if (!id) { toastr.warning('Elige el insumo que se produce'); return; }
		$('#ModalNuevaProduccion').one('hidden.bs.modal', function () { window.abrirRecetaProduccion(id, 0); }).modal('hide');
	});

	cargar();
})();
</script>
