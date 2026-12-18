<script>
/**
 * v1.126.0: Consultas > Ventas. Filtros comunes (se guardan en la pestaña del navegador y pasan de Agrupado a Venta por
 * venta), Agrupado (indicadores, gráfico y tabla; clic en una fila: sus ventas; clic en una venta: su detalle) y Venta
 * por venta (paginado en el servidor).
 */
(function () {
	var URL = '<?= site_url('CentroVentas') ?>/';
	var ACTIVA = <?= json_encode($activa) ?>;
	var FORMAS_PAGO = <?= json_encode($catalogos['formas_pago']) ?>;
	var CLAVE = 'centroVentas.filtros';

	// ---------- formato chileno ----------
	function pesos(n) { return '$' + Math.round(Number(n) || 0).toLocaleString('es-CL'); }
	function numero(n) { return (Number(n) || 0).toLocaleString('es-CL', { maximumFractionDigits: 3 }); }
	function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
	function iso(d) { return d.getFullYear() + '-' + ('0' + (d.getMonth() + 1)).slice(-2) + '-' + ('0' + d.getDate()).slice(-2); }
	function ddmm(s) { var p = String(s).split('-'); return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : s; }

	// ---------- filtros ----------
	// v1.127.0: arriba Desde, Hasta, Consultar y Filtros; el resto en un panel que se aplica con "Aplicar".
	// Las listas vienen todas marcadas: todas marcadas = no se filtra (se manda vacío; incluye las cajas antiguas y lo nuevo).
	var campos = { desde: '#cvDesde', hasta: '#cvHasta', agrupar: '#cvAgrupar' };
	var multis = { id_tdocumento: '#cvDocumento', id_fpago: '#cvFpago', id_caja: '#cvCaja', id_usuario: '#cvCajero', id_garzon: '#cvGarzon', id_familia: '#cvFamilia' };
	var casillas = { cortesias: '#cvCortesias', nc: '#cvNc', internas: '#cvInternas' };
	function cajitas(sel) { return $(sel).find('.cv-multi-items input[type=checkbox]'); }
	function multiValor(sel) {
		var $c = cajitas(sel), $m = $c.filter(':checked');
		return $m.length === $c.length ? '' : $m.map(function () { return this.value; }).get().join(',');
	}
	function multiNombres(sel) { return cajitas(sel).filter(':checked').map(function () { return $(this).next('span').text(); }).get(); }
	function multiTexto(sel) {
		var $c = cajitas(sel), n = $c.filter(':checked').length;
		if (n === $c.length) return $(sel).data('todas');
		if (!n) return 'Ninguna marcada';
		return n === 1 ? multiNombres(sel)[0] : n + ' de ' + $c.length;
	}
	function pintarMulti(sel) {
		var $c = cajitas(sel), n = $c.filter(':checked').length;
		$(sel).toggleClass('parcial', n > 0 && n < $c.length).toggleClass('vacio', $c.length > 0 && n === 0)
			.find('.cv-multi-boton span').text(multiTexto(sel));
	}
	function filtros() {
		var f = {};
		$.each(campos, function (k, sel) { if ($(sel).length) f[k] = $(sel).val() || ''; });
		$.each(multis, function (k, sel) { f[k] = multiValor(sel); });
		$.each(casillas, function (k, sel) { f[k] = $(sel).is(':checked') ? 1 : 0; });
		return f;
	}
	function ponerFiltros(f) {
		$.each(campos, function (k, sel) {
			if (f[k] === undefined || !$(sel).length) return;
			if ($(sel).is('select') && !$(sel).find('option[value="' + f[k] + '"]').length) return;
			$(sel).val(f[k]);
		});
		$.each(multis, function (k, sel) {
			var ids = String(f[k] == null ? '' : f[k]).split(',').filter(function (x) { return x !== ''; });
			var $c = cajitas(sel);
			// vacío, o ninguno de los guardados existe ya: todas marcadas
			if (!ids.length || !$c.filter(function () { return ids.indexOf(this.value) >= 0; }).length) $c.prop('checked', true);
			else $c.each(function () { this.checked = ids.indexOf(this.value) >= 0; });
			pintarMulti(sel);
		});
		$.each(casillas, function (k, sel) { $(sel).prop('checked', !!Number(f[k])); });
	}
	function guardar() { try { sessionStorage.setItem(CLAVE, JSON.stringify(filtros())); } catch (e) {} }
	function recuperar() {
		var f = null;
		try { f = JSON.parse(sessionStorage.getItem(CLAVE) || 'null'); } catch (e) {}
		if (f) ponerFiltros(f);
	}
	function periodo(p) {
		var h = new Date(), d = new Date(h), a = new Date(h);
		if (p === 'ayer') { d.setDate(h.getDate() - 1); a = new Date(d); }
		if (p === 'semana') d.setDate(h.getDate() - 6);
		if (p === 'mes') d = new Date(h.getFullYear(), h.getMonth(), 1);
		if (p === 'mes_pasado') { d = new Date(h.getFullYear(), h.getMonth() - 1, 1); a = new Date(h.getFullYear(), h.getMonth(), 0); }
		if (p === 'anio') d = new Date(h.getFullYear(), 0, 1);
		if (p === '12meses') { d = new Date(h.getFullYear() - 1, h.getMonth(), h.getDate() + 1); }
		$('#cvDesde').val(iso(d)); $('#cvHasta').val(iso(a));
	}
	function textoPeriodo() {
		var f = filtros();
		return f.desde === f.hasta ? ddmm(f.desde) : ddmm(f.desde) + ' al ' + ddmm(f.hasta);
	}
	/** Los filtros que no están en "todas" ([título, texto]) y lo que se incluye. */
	function filtrosActivos() {
		var r = [];
		$.each(multis, function (k, sel) {
			if (multiValor(sel) === '') return;
			var nombres = multiNombres(sel);
			r.push([$(sel).data('titulo'), nombres.length <= 3 ? nombres.join(', ') : nombres.length + ' de ' + cajitas(sel).length]);
		});
		var inc = [];
		if ($('#cvCortesias').is(':checked')) inc.push('cortesías');
		if ($('#cvNc').is(':checked')) inc.push('notas de crédito');
		if ($('#cvInternas').is(':checked')) inc.push('documentos internos');
		if (inc.length) r.push(['Incluye', inc.join(', ')]);
		return r;
	}
	/** Línea bajo la barra con lo que se está mirando, y el número en el botón Filtros. */
	function pintarResumen() {
		var act = filtrosActivos(), partes = [];
		if ($('#cvAgrupar').length) partes.push('Agrupado por <b>' + esc($('#cvAgrupar option:selected').text()) + '</b>');
		act.forEach(function (x) { partes.push(esc(x[0]) + ': <b>' + esc(x[1]) + '</b>'); });
		if (!act.length) partes.push('Todos los documentos, formas de pago, cajas, cajeros, garzones y familias');
		$('#cvResumenFiltros').html(partes.join(' · '));
		$('#cvNumFiltros').text(act.length || '');
	}
	/** Título para PDF/Excel: el período y los filtros elegidos. */
	function tituloExport(base) {
		var partes = [base, textoPeriodo()];
		filtrosActivos().forEach(function (x) { partes.push(x[0] + ': ' + x[1]); });
		return partes.join(' · ');
	}
	function errorAjax(x) {
		var m = (x && x.responseJSON && x.responseJSON.error) || 'No se pudo consultar. Revisa tu conexión y vuelve a intentarlo.';
		swal('Atención', m, 'warning');
	}

	// Panel de filtros
	var antesDeAbrir = null;
	function cerrarListas() { $('.cv-multi-lista').prop('hidden', true); $('.cv-multi-boton').attr('aria-expanded', 'false'); }
	function abrirPanel(abrir) {
		cerrarListas();
		if (abrir) antesDeAbrir = filtros();
		$('#cvPanel').prop('hidden', !abrir);
		$('#cvBotonFiltros').attr('aria-expanded', abrir ? 'true' : 'false').toggleClass('active', abrir);
		$('#cvAvisoFiltros').text('');
	}
	$('#cvBotonFiltros').on('click', function () {
		if ($('#cvPanel').prop('hidden')) abrirPanel(true);
		else { ponerFiltros(antesDeAbrir || filtros()); abrirPanel(false); }
	});
	$('#cvCancelar').on('click', function () { ponerFiltros(antesDeAbrir || filtros()); abrirPanel(false); });
	$('#cvRestablecer').on('click', function () {
		$.each(multis, function (k, sel) { cajitas(sel).prop('checked', true); pintarMulti(sel); });
		$.each(casillas, function (k, sel) { $(sel).prop('checked', false); });
		$('#cvAvisoFiltros').text('');
	});
	/** Consulta con lo elegido y cierra el panel (Aplicar y Consultar hacen lo mismo). */
	function aplicar() {
		var vacios = [];
		$.each(multis, function (k, sel) { if (cajitas(sel).length && !cajitas(sel).filter(':checked').length) vacios.push($(sel).data('titulo')); });
		if (vacios.length) {
			if ($('#cvPanel').prop('hidden')) abrirPanel(true);
			$('#cvAvisoFiltros').text('Marca al menos una opción en: ' + vacios.join(', ') + '.');
			return;
		}
		abrirPanel(false);
		pintarResumen();
		guardar();
		consultar();
	}
	$('#cvAplicar, #cvConsultar').on('click', aplicar);
	$('#cvDesde, #cvHasta').on('keydown', function (e) { if (e.key === 'Enter') aplicar(); });
	// Listas con casillas
	$('.cv-multi').on('click', '.cv-multi-boton', function (e) {
		e.stopPropagation();
		var $l = $(this).siblings('.cv-multi-lista'), abrir = $l.prop('hidden');
		cerrarListas();
		$l.prop('hidden', !abrir);
		$(this).attr('aria-expanded', abrir ? 'true' : 'false');
		if (abrir) $l.find('.cv-multi-buscar').val('').trigger('input').trigger('focus');
	});
	$('.cv-multi').on('click', '.cv-multi-lista', function (e) { e.stopPropagation(); });
	$('.cv-multi').on('change', 'input[type=checkbox]', function () { pintarMulti('#' + $(this).closest('.cv-multi').attr('id')); $('#cvAvisoFiltros').text(''); });
	$('.cv-multi').on('click', '[data-marcar]', function () {
		var $m = $(this).closest('.cv-multi');
		// con búsqueda escrita, solo las que se ven
		$m.find('.cv-multi-items label:not([hidden]) input').prop('checked', $(this).data('marcar') === 1);
		pintarMulti('#' + $m.attr('id'));
	});
	$('.cv-multi').on('input', '.cv-multi-buscar', function () {
		var t = $(this).val().toLowerCase();
		$(this).closest('.cv-multi').find('.cv-multi-items label').each(function () { this.hidden = t !== '' && $(this).text().toLowerCase().indexOf(t) < 0; });
	});
	$(document).on('click', cerrarListas);
	$(document).on('keydown', function (e) { if (e.key === 'Escape') cerrarListas(); });
	$('.cv-rapidos').on('click', 'button', function () {
		periodo($(this).data('periodo'));
		$('.cv-rapidos button').removeClass('activo'); $(this).addClass('activo');
	});
	$('#cvDesde, #cvHasta').on('change', function () { $('.cv-rapidos button').removeClass('activo'); });
	// Al pasar de pestaña se llevan los filtros
	$('#centroPestanas').on('click', 'a', guardar);

	// ---------- detalle de una venta (ventana encima) ----------
	function verVenta(fila) {
		$('#cvVentaTitulo').text('Venta N° ' + fila.id_venta + ' · ' + fila.documento + (fila.folio ? ' folio ' + fila.folio : '') + ' · ' + fila.fecha);
		$('#cvVentaLineas tbody').html('<tr><td colspan="4">Cargando…</td></tr>'); $('#cvVentaLineas tfoot').empty();
		$('#cvVentaPagos tbody').empty();
		$('#modalCvVenta').modal('show');
		$.post(URL + 'venta', { id_venta: fila.id_venta }).done(function (r) {
			var total = 0;
			$('#cvVentaLineas tbody').html($.map(r.lineas, function (l) {
				total += Number(l.total_bruto) || 0;
				return '<tr><td>' + esc(l.nombre_producto) + '</td><td class="text-right">' + numero(l.cantidad) + '</td><td class="text-right">' + pesos(l.bruto_un)
					+ '</td><td class="text-right">' + pesos(l.total_bruto) + '</td></tr>';
			}).join('') || '<tr><td colspan="4">Sin productos</td></tr>');
			$('#cvVentaLineas tfoot').html('<tr><th colspan="3" class="text-right">Total</th><th class="text-right">' + pesos(total) + '</th></tr>');
			$('#cvVentaPagos tbody').html($.map(r.pagos, function (p) {
				var cambiar = '';
				if (r.puede_cambiar_pago) {
					cambiar = '<div class="cv-pago-cambiar"><select class="form-control input-sm" data-pventa="' + p.id_pventa + '" aria-label="Nueva forma de pago">'
						+ $.map(FORMAS_PAGO, function (f) { return '<option value="' + f.id + '"' + (Number(f.id) === Number(p.id_fpago) ? ' selected' : '') + '>' + esc(f.nombre) + '</option>'; }).join('')
						+ '</select><button type="button" class="btn btn-sm btn-default cv-cambiar" data-venta="' + fila.id_venta + '" data-pventa="' + p.id_pventa + '">Cambiar</button></div>';
				}
				return '<tr><td>' + esc(p.nombre_fpago) + '</td><td class="text-right">' + pesos(p.monto) + '</td><td>' + cambiar + '</td></tr>';
			}).join('') || '<tr><td colspan="3">Sin pagos</td></tr>');
		}).fail(function (x) { $('#modalCvVenta').modal('hide'); errorAjax(x); });
	}
	$('#cvVentaPagos').on('click', '.cv-cambiar', function () {
		var $b = $(this), idPventa = $b.data('pventa'), idVenta = $b.data('venta');
		var $s = $('#cvVentaPagos select[data-pventa="' + idPventa + '"]');
		swal({ title: '¿Cambiar la forma de pago?', text: 'El pago pasa a ' + $s.find('option:selected').text() + '. Queda registrado.', type: 'warning',
			showCancelButton: true, confirmButtonText: 'Sí, cambiar', cancelButtonText: 'No' }, function (ok) {
			if (!ok) return;
			$.post(URL + 'cambiarPago', { id_venta: idVenta, id_pventa: idPventa, id_fpago: $s.val() }).done(function () {
				setTimeout(function () { swal('Listo', 'La forma de pago quedó cambiada.', 'success'); }, 150);
				consultar();
				verVenta({ id_venta: idVenta, documento: '', folio: 0, fecha: '' });
			}).fail(function (x) { setTimeout(function () { errorAjax(x); }, 150); });
		});
	});
	// Dos ventanas abiertas: al cerrar la de encima, la de abajo sigue con su scroll
	$('#modalCvVenta').on('shown.bs.modal', function () { $('.modal-backdrop').last().css('z-index', 1065); })
		.on('hidden.bs.modal', function () { if ($('.modal.in').length) $('body').addClass('modal-open'); });

	// =============== AGRUPADO ===============
	var tabla = null, grafico = null, ultimo = null;
	var COLUMNAS = {
		venta: [['ventas', 'Ventas', numero], ['neto', 'Neto', pesos], ['iva', 'IVA', pesos], ['descuento', 'Descuentos', pesos], ['propina', 'Propinas', pesos], ['total', 'Total', pesos]],
		linea: [['cantidad', 'Cantidad', numero], ['ventas', 'Ventas', numero], ['neto', 'Neto', pesos], ['iva', 'IVA', pesos], ['total', 'Total', pesos]],
		pago: [['ventas', 'Ventas', numero], ['monto', 'Monto', pesos], ['propina', 'Propinas', pesos]]
	};
	function kpis(r) {
		var t = r.totales, monto = r.nivel === 'pago' ? t.monto : t.total;
		var k = [['principal', 'Total vendido', pesos(monto)], ['', 'Ventas', numero(t.ventas)],
			['', 'Venta promedio', pesos(t.ventas ? monto / t.ventas : 0)]];
		if (r.nivel === 'venta') k.push(['', 'Propinas', pesos(t.propina)], ['', 'Descuentos', pesos(t.descuento)]);
		if (r.nivel === 'linea') k.push(['', 'Unidades', numero(t.cantidad)]);
		if (r.nivel === 'pago') k.push(['', 'Propinas', pesos(t.propina)]);
		$('#cvKpis').html($.map(k, function (x) { return '<div class="cv-kpi ' + x[0] + '"><span>' + x[1] + '</span><b>' + x[2] + '</b></div>'; }).join(''));
	}
	function dibujarGrafico(r) {
		var campo = r.nivel === 'pago' ? 'monto' : 'total';
		var cronologico = ['dia', 'mes', 'hora', 'dia_semana'].indexOf(r.agrupar) >= 0;
		var filas = cronologico ? r.filas : r.filas.slice().sort(function (a, b) { return b[campo] - a[campo]; }).slice(0, 15);
		var hay = r.agrupar !== 'resumen' && r.agrupar !== 'producto_mes' && filas.length > 1;
		$('#cvPanelGrafico').prop('hidden', !hay);
		if (grafico) { grafico.destroy(); grafico = null; }
		if (!hay || typeof Chart === 'undefined') return;
		$('#cvTituloGrafico').text(cronologico ? 'Total vendido por ' + $('#cvAgrupar option:selected').text().toLowerCase() : 'Los ' + filas.length + ' con más venta');
		grafico = new Chart(document.getElementById('cvGrafico'), {
			type: cronologico && r.agrupar === 'dia' ? 'line' : 'bar',
			data: { labels: $.map(filas, function (f) { return f.nombre; }),
				datasets: [{ label: 'Total', data: $.map(filas, function (f) { return f[campo]; }), backgroundColor: 'rgba(31,122,77,.75)', borderColor: '#1F7A4D', fill: false, tension: .2 }] },
			options: { maintainAspectRatio: false, indexAxis: cronologico ? 'x' : 'y', plugins: { legend: { display: false },
				tooltip: { callbacks: { label: function (c) { return pesos(c.raw); } } } },
				scales: { x: { ticks: { callback: function (v) { return cronologico ? this.getLabelForValue(v) : pesos(v); } } },
					y: { ticks: { callback: function (v) { return cronologico ? pesos(v) : this.getLabelForValue(v); } } } } }
		});
	}
	function dibujarTabla(r) {
		var cols = COLUMNAS[r.nivel];
		var nombreGrupo = $('#cvAgrupar option:selected').text();
		if (tabla) { tabla.destroy(); tabla = null; }
		$('#cvTabla').html('<thead><tr><th>' + esc(r.agrupar === 'resumen' ? 'Período' : nombreGrupo) + '</th>'
			+ $.map(cols, function (c) { return '<th class="num">' + c[1] + '</th>'; }).join('') + '</tr></thead><tbody></tbody><tfoot><tr><th>Total</th>'
			+ $.map(cols, function (c) { return '<th class="num">' + c[2](r.totales[c[0]]) + '</th>'; }).join('') + '</tr></tfoot>');
		$('#cvTituloTabla').text(r.agrupar === 'resumen' ? 'Resumen del período' : 'Por ' + nombreGrupo.toLowerCase());
		var titulo = tituloExport('Ventas por ' + nombreGrupo.toLowerCase());
		tabla = $('#cvTabla').DataTable({
			data: r.filas,
			columns: [{ data: 'nombre', render: function (d, t) { return t === 'display' ? esc(d) : d; } }].concat($.map(cols, function (c) {
				return { data: c[0], className: 'num', render: function (d, t) { return t === 'display' || t === 'export' ? c[2](d) : d; } };
			})),
			order: [], pageLength: 25, dom: 'Bfrtip', info: true, autoWidth: false,
			language: { search: 'Buscar:', info: '_TOTAL_ filas', infoEmpty: 'Sin filas', zeroRecords: 'No hay ventas con estos filtros',
				emptyTable: 'No hay ventas con estos filtros', paginate: { previous: 'Anterior', next: 'Siguiente' }, infoFiltered: '(de _MAX_)' },
			buttons: [
				{ extend: 'pdfHtml5', text: 'PDF', className: 'btn btn-danger', title: titulo, footer: true, orientation: cols.length > 4 ? 'landscape' : 'portrait',
					exportOptions: { orthogonal: 'export' } },
				{ extend: 'excelHtml5', text: 'Excel', className: 'btn btn-success', title: titulo, footer: true,
					exportOptions: { orthogonal: 'sort' } }
			]
		});
	}
	function consultarAgrupado() {
		guardar();
		$('#cvEstado').text('Consultando ' + textoPeriodo() + '…');
		$('#cvConsultar').prop('disabled', true);
		$.post(URL + 'datos', filtros()).done(function (r) {
			ultimo = r;
			kpis(r); dibujarGrafico(r); dibujarTabla(r);
			$('#cvEstado').text(textoPeriodo() + ' · ' + r.filas.length + ' fila' + (r.filas.length === 1 ? '' : 's') + ' · consultado en ' + (r.ms / 1000).toLocaleString('es-CL', { maximumFractionDigits: 1 }) + ' s');
		}).fail(function (x) { $('#cvEstado').text(''); errorAjax(x); })
			.always(function () { $('#cvConsultar').prop('disabled', false); });
	}

	// Ventas de una fila (ventana), de a 50
	var grupo = null;
	function cargarGrupo(desde) {
		var f = $.extend(filtros(), { agrupar: grupo.agrupar, clave: grupo.clave, inicio: desde, cantidad: 50 });
		$('#cvGrupoMas').prop('disabled', true);
		$.post(URL + 'ventas', f).done(function (r) {
			if (!desde) $('#cvGrupoTabla tbody').empty();
			grupo.cargadas = desde + r.filas.length;
			$('#cvGrupoResumen').text(numero(r.total_filas) + ' venta' + (r.total_filas === 1 ? '' : 's') + ' · ' + pesos(r.total));
			$('#cvGrupoTabla tbody').append($.map(r.filas, function (v) {
				return '<tr data-venta=\'' + esc(JSON.stringify(v)) + '\' style="cursor:pointer"><td>' + v.id_venta + '</td><td>' + esc(v.fecha) + '</td><td>' + esc(v.documento)
					+ '</td><td>' + (v.folio || '') + '</td><td>' + esc(v.formas_pago) + '</td><td class="text-right">' + pesos(v.total) + '</td></tr>';
			}).join(''));
			if (!grupo.cargadas) $('#cvGrupoTabla tbody').html('<tr><td colspan="6">Sin ventas</td></tr>');
			$('#cvGrupoMas').prop('hidden', grupo.cargadas >= r.total_filas).prop('disabled', false);
		}).fail(errorAjax);
	}
	$('#cvTabla').on('click', 'tbody tr', function () {
		if (!tabla || !ultimo) return;
		var fila = tabla.row(this).data();
		if (!fila) return;
		grupo = { agrupar: ultimo.agrupar, clave: fila.clave, cargadas: 0 };
		$('#cvGrupoTitulo').text(fila.nombre + ' · ' + textoPeriodo());
		$('#cvGrupoResumen').text('Cargando…');
		$('#cvGrupoTabla tbody').empty();
		$('#modalCvGrupo').modal('show');
		cargarGrupo(0);
	});
	$('#cvGrupoMas').on('click', function () { cargarGrupo(grupo.cargadas); });
	$('#cvGrupoTabla').on('click', 'tbody tr[data-venta]', function () { verVenta(JSON.parse($(this).attr('data-venta'))); });

	// =============== VENTA POR VENTA ===============
	var listado = null;
	function consultarListado() {
		guardar();
		$('#cvExcel').attr('href', URL + 'excel?' + $.param(filtros()));
		if (listado) { listado.ajax.reload(); return; }
		listado = $('#cvListado').DataTable({
			serverSide: true, processing: true, searching: true, ordering: false, pageLength: 50, lengthChange: false, autoWidth: false,
			ajax: function (d, cb) {
				$('#cvEstado').text('Consultando…');
				$.post(URL + 'ventas', $.extend(filtros(), { agrupar: '', inicio: d.start, cantidad: d.length, buscar: d.search.value })).done(function (r) {
					$('#cvListadoTotal').text(numero(r.total_filas) + ' venta' + (r.total_filas === 1 ? '' : 's') + ' · ' + pesos(r.total));
					$('#cvEstado').text(textoPeriodo() + ' · consultado en ' + (r.ms / 1000).toLocaleString('es-CL', { maximumFractionDigits: 1 }) + ' s');
					cb({ draw: d.draw, recordsTotal: r.total_filas, recordsFiltered: r.total_filas, data: r.filas });
				}).fail(function (x) { $('#cvEstado').text(''); errorAjax(x); cb({ draw: d.draw, recordsTotal: 0, recordsFiltered: 0, data: [] }); });
			},
			columns: [
				{ data: 'id_venta' }, { data: 'fecha' }, { data: 'documento', render: function (d, t, r) { return esc(d) + (r.cortesia ? ' <span class="label label-info">Cortesía</span>' : ''); } },
				{ data: 'folio', render: function (d) { return d || ''; } }, { data: 'caja' }, { data: 'cajero', render: esc }, { data: 'garzon', render: esc },
				{ data: 'formas_pago', render: esc }, { data: 'propina', className: 'num', render: pesos }, { data: 'total', className: 'num', render: pesos }
			],
			language: { search: 'Buscar folio o N°:', info: 'Ventas _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin ventas', zeroRecords: 'No hay ventas con estos filtros',
				emptyTable: 'No hay ventas con estos filtros', processing: 'Consultando…', paginate: { previous: 'Anterior', next: 'Siguiente' }, infoFiltered: '' }
		});
		$('#cvListado').on('click', 'tbody tr', function () { var v = listado.row(this).data(); if (v) verVenta(v); });
	}

	function consultar() { if (ACTIVA === 'agrupado') consultarAgrupado(); else consultarListado(); }

	recuperar();
	$.each(multis, function (k, sel) { pintarMulti(sel); });
	pintarResumen();
	consultar();
})();
</script>
