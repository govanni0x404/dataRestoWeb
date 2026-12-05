<script>
	// Herramientas > Monitor de cocina (04-12-2026)
	(function () {
		var base = "<?php echo base_url(); ?>index.php/MonitorCocina/";
		var datos = { sucursales: [], vinculos: [], destinos: [], recintos: [], bitacora: [] };
		var sucursalVincular = 0;
		var SALE_EN = { papel: 'Papel', monitor: 'Monitor', ambos: 'Papel y monitor', ninguno: 'Ninguno (sin impresión)' };
		var CANALES = { mesas: 'Mesas', directa: 'Venta directa', delivery: 'Delivery', totem: 'Tótem' };
		var ACCION = { crear: 'Nueva', actualizar: 'Cambio', anular: 'Anulación', entregar: 'Mesa cobrada' };
		var CANAL = { table: 'Mesa', pos: 'Venta directa', delivery: 'Delivery', totem: 'Tótem' };
		var ESTADO_KDS = { 'new': 'Nuevo', preparing: 'En preparación', ready: 'Listo', delivered: 'Entregado', cancelled: 'Anulado' };
		if (window.toastr) toastr.options.escapeHtml = true;

		function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
		function error(xhr, porDefecto) {
			var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) || porDefecto || 'No se pudo completar la operación';
			if (xhr && xhr.status === 401) {
				swal({ title: 'Sesión expirada', text: msg, type: 'warning' }, function () { location.href = "<?php echo base_url(); ?>"; });
				return;
			}
			swal('Error', msg, 'error');
		}
		function post(accion, data, ok, porDefecto) {
			return $.ajax({ url: base + accion, type: 'POST', dataType: 'json', data: data || {} }).done(ok || function () {}).fail(function (xhr) { error(xhr, porDefecto); });
		}
		function vinculo(id) { return $.grep(datos.vinculos, function (v) { return v.id_sucursal === id; })[0] || null; }
		function estaciones() {
			var vistas = {}, lista = [];
			$.each(datos.vinculos, function (i, v) { $.each(v.estaciones || [], function (j, e) { if (!vistas[e.code]) { vistas[e.code] = 1; lista.push(e); } }); });
			return lista;
		}

		function pintarVinculos() {
			var multi = datos.sucursales.length > 1;
			var h = '';
			$.each(datos.sucursales, function (i, s) {
				var v = vinculo(s.id);
				if (!v && s.id === 0 && multi && datos.vinculos.length) { /* "Toda la empresa" sin vínculo: igual se puede vincular */ }
				var estado = !v || !v.vinculado ? '<span class="mc-chip no">Sin vincular</span>'
					: (v.activo ? (v.error_vigente ? '<span class="mc-chip mal">Con error</span>' : '<span class="mc-chip si">Activo</span>') : '<span class="mc-chip pausa">Pausado</span>');
				var canales = '';
				if (v && v.vinculado) {
					canales = '<div class="mc-canales" data-suc="' + s.id + '">';
					$.each(CANALES, function (k, n) { canales += '<label><input type="checkbox" class="mc-canal" data-canal="' + k + '"' + (v.canales[k] ? ' checked' : '') + '> ' + n + '</label>'; });
					canales += '</div>';
				}
				var acciones = '<div class="mc-acciones">';
				if (v && v.vinculado) {
					acciones += '<label class="mc-switch"><input type="checkbox" class="mc-activo" data-suc="' + s.id + '"' + (v.activo ? ' checked' : '') + '> Activo</label>'
						+ '<button type="button" class="btn btn-default btn-xs mc-estaciones" data-suc="' + s.id + '"><i class="fa fa-refresh"></i> Estaciones</button>'
						+ '<button type="button" class="btn btn-default btn-xs mc-vincular" data-suc="' + s.id + '"><i class="fa fa-link"></i> Volver a vincular</button>'
						+ '<button type="button" class="btn btn-danger btn-xs mc-desvincular" data-suc="' + s.id + '"><i class="fa fa-unlink"></i> Desvincular</button>';
				} else {
					acciones += '<button type="button" class="btn btn-primary btn-xs mc-vincular" data-suc="' + s.id + '"><i class="fa fa-link"></i> Vincular</button>';
				}
				acciones += '</div>';
				h += '<tr><td><span class="mc-nombre">' + esc(s.nombre) + '</span>' + (s.id ? '<span class="mc-sub">Sucursal ' + s.id + '</span>' : '<span class="mc-sub">Lo que no tiene vínculo propio</span>') + '</td>'
					+ '<td>' + (v && v.vinculado ? esc(v.local || '-') + '<span class="mc-sub mc-mono">' + esc(v.url) + '</span><span class="mc-sub">' + (v.estaciones || []).length + ' estaciones · vinculado ' + esc(v.vinculado_en) + '</span>' : '<span class="mc-sub">-</span>') + '</td>'
					+ '<td>' + canales + '</td>'
					+ '<td>' + (v && v.ultimo_ok ? esc(v.ultimo_ok) : '<span class="mc-sub">-</span>') + (v && v.ultimo_error ? '<span class="' + (v.error_vigente ? 'mc-error' : 'mc-sub') + '">' + (v.error_vigente ? '' : 'Último error (ya se recuperó): ') + esc(v.ultimo_error_en) + ': ' + esc(v.ultimo_error) + '</span>' : '') + '</td>'
					+ '<td class="text-center">' + estado + '</td><td>' + acciones + '</td></tr>';
			});
			$('#cuerpoVinculosKds').html(h);
		}

		function pintarDestinos() {
			var est = estaciones();
			var h = '';
			if (!datos.destinos.length) h = '<tr><td colspan="3" class="mc-vacio">No hay destinos de impresión.</td></tr>';
			$.each(datos.destinos, function (i, d) {
				var e = '<option value="">Por defecto del monitor</option>', esta = false;
				$.each(est, function (j, x) { if (x.code === d.estacion) esta = true; e += '<option value="' + esc(x.code) + '"' + (x.code === d.estacion ? ' selected' : '') + '>' + esc(x.name + ' (' + x.code + ')') + '</option>'; });
				if (d.estacion && !esta) e += '<option value="' + esc(d.estacion) + '" selected>' + esc(d.estacion) + '</option>';
				var conMonitor = d.sale_en === 'monitor' || d.sale_en === 'ambos';
				// 04-12-2026: "Sale en" se elige en Configuraciones > Comandas a cocina; aquí solo se muestra
				h += '<tr data-id="' + d.id + '" data-sale="' + esc(d.sale_en) + '"><td><span class="mc-nombre">' + esc(d.nombre) + '</span></td>'
					+ '<td><span class="mc-sale-en">' + esc(SALE_EN[d.sale_en] || d.sale_en) + '</span></td>'
					+ '<td><select class="form-control mc-estacion"' + (conMonitor ? '' : ' disabled') + '>' + e + '</select></td></tr>';
			});
			$('#cuerpoDestinosKds').html(h);
		}

		function pintarRecintos() {
			var multi = datos.sucursales.length > 1 && datos.recintos.length;
			$('#panelRecintosKds').toggle(!!multi);
			if (!multi) return;
			var h = '';
			$.each(datos.recintos, function (i, r) {
				var o = '<option value="0">Toda la empresa</option>';
				$.each(datos.sucursales, function (j, s) { if (s.id) o += '<option value="' + s.id + '"' + (s.id === r.id_sucursal ? ' selected' : '') + '>' + esc(s.nombre) + '</option>'; });
				h += '<tr data-id="' + r.id + '"><td>' + esc(r.nombre) + '</td><td><select class="form-control mc-recinto">' + o + '</select></td></tr>';
			});
			$('#cuerpoRecintosKds').html(h);
		}

		function pintarBitacora() {
			var h = '';
			if (!datos.bitacora.length) h = '<tr><td colspan="7" class="mc-vacio">Todavía no se ha enviado ninguna comanda.</td></tr>';
			$.each(datos.bitacora, function (i, b) {
				var chip = b.estado === 'enviada' || b.estado === 'cerrada' ? '<span class="mc-chip si">' + (b.estado === 'cerrada' ? 'Cerrada' : 'Enviada') + '</span>'
					: b.estado === 'error' ? '<span class="mc-chip mal">Error</span>' : '<span class="mc-chip pausa">Pendiente' + (b.intentos ? ' (' + b.intentos + ')' : '') + '</span>';
				h += '<tr><td><span class="mc-nombre">' + esc(b.numero || b.external_id) + '</span><span class="mc-sub mc-mono">' + esc(b.external_id) + ' · ' + b.items + (b.items == 1 ? ' ítem' : ' ítems') + '</span>'
					+ (b.error ? '<span class="mc-error">' + esc(b.error) + '</span>' : '') + '</td>'
					+ '<td>' + esc(CANAL[b.canal] || b.canal) + '</td><td>' + esc(ACCION[b.accion] || b.accion) + '</td>'
					+ '<td class="text-center">' + chip + '</td><td>' + esc(ESTADO_KDS[b.kds_estado] || '-') + '</td>'
					+ '<td>' + esc(b.actualizado) + '</td>'
					+ '<td>' + (b.estado === 'error' ? '<button type="button" class="btn btn-default btn-xs mc-reintentar" data-id="' + b.id + '"><i class="fa fa-repeat"></i> Reintentar</button>' : '') + '</td></tr>';
			});
			$('#cuerpoBitacoraKds').html(h);
		}

		function cargar() {
			$.ajax({ url: base + 'datos', dataType: 'json', cache: false }).done(function (r) {
				datos = r;
				var aviso = !r.disponible ? 'Falta actualizar la base de la empresa (migraciones del monitor de cocina). Recarga la página en un momento.'
					: !r.configurado ? 'Falta configurar RESTO_INTEGRACION_SECRET y RESTO_INTEGRACION_KEY en el servidor para vincular el monitor. Avísale a Datamaule.' : '';
				$('#avisoKds').toggle(!!aviso).html(aviso ? '<i class="fa fa-exclamation-triangle"></i>' + esc(aviso) : '');
				pintarVinculos(); pintarDestinos(); pintarRecintos(); pintarBitacora();
			}).fail(function (xhr) { error(xhr, 'No se pudo cargar el monitor de cocina'); });
		}

		$('#cuerpoVinculosKds').on('click', '.mc-vincular', function () {
			sucursalVincular = +$(this).data('suc');
			var s = $.grep(datos.sucursales, function (x) { return x.id === sucursalVincular; })[0];
			var v = vinculo(sucursalVincular);
			$('#vincularSucursalKds').text(s ? s.nombre : '');
			$('#txtUrlKds').val(v && v.url ? v.url : (datos.vinculos[0] && datos.vinculos[0].url) || '');
			$('#txtCodigoKds').val('');
			$('#modalVincularKds').modal('show');
			setTimeout(function () { $($('#txtUrlKds').val() ? '#txtCodigoKds' : '#txtUrlKds').focus(); }, 400);
		});
		$('#formVincularKds').on('submit', function (ev) {
			ev.preventDefault();
			var $b = $('#btnVincularKds').prop('disabled', true);
			post('vincular', { id_sucursal: sucursalVincular, url: $.trim($('#txtUrlKds').val()), codigo: $.trim($('#txtCodigoKds').val()) }, function (r) {
				$('#modalVincularKds').modal('hide');
				toastr.success('Vinculado con ' + (r.local || 'el monitor') + ': ' + (r.estaciones || []).length + ' estaciones');
				cargar();
			}, 'No se pudo vincular').always(function () { $b.prop('disabled', false); });
		});
		function guardarVinculo(suc) {
			var canales = {};
			$('.mc-canales[data-suc="' + suc + '"] .mc-canal').each(function () { canales[$(this).data('canal')] = this.checked ? 1 : 0; });
			post('guardar', { id_sucursal: suc, activo: $('.mc-activo[data-suc="' + suc + '"]').prop('checked') ? 1 : 0, canales: canales },
				function () { toastr.success('Guardado'); cargar(); }, 'No se pudo guardar');
		}
		$('#cuerpoVinculosKds').on('change', '.mc-canal', function () { guardarVinculo(+$(this).closest('.mc-canales').data('suc')); });
		$('#cuerpoVinculosKds').on('change', '.mc-activo', function () { guardarVinculo(+$(this).data('suc')); });
		$('#cuerpoVinculosKds').on('click', '.mc-estaciones', function () {
			post('estaciones', { id_sucursal: $(this).data('suc') }, function (r) { toastr.success((r.estaciones || []).length + ' estaciones leídas del monitor'); cargar(); }, 'No se pudieron leer las estaciones');
		});
		$('#cuerpoVinculosKds').on('click', '.mc-desvincular', function () {
			var suc = $(this).data('suc');
			window.confirmarSistema('¿Desvincular el monitor?', 'Las comandas de esta sucursal dejan de llegar al monitor. Para volver, hay que vincular con un código nuevo.', 'Desvincular', function () {
				post('desvincular', { id_sucursal: suc }, function () { toastr.success('Desvinculado'); cargar(); }, 'No se pudo desvincular');
			}, true);
		});
		$('#cuerpoDestinosKds').on('change', '.mc-estacion', function () {
			var $tr = $(this).closest('tr'), sale = String($tr.data('sale'));
			post('destino', { id: $tr.data('id'), sale_en: sale, estacion: $tr.find('.mc-estacion').val() }, function () { toastr.success('Destino guardado'); }, 'No se pudo guardar el destino');
		});
		$('#cuerpoRecintosKds').on('change', '.mc-recinto', function () {
			post('recinto', { id: $(this).closest('tr').data('id'), id_sucursal: $(this).val() }, function () { toastr.success('Recinto guardado'); }, 'No se pudo guardar el recinto');
		});
		$('#cuerpoBitacoraKds').on('click', '.mc-reintentar', function () {
			post('reintentar', { id: $(this).data('id') }, function () { cargar(); }, 'No se pudo reintentar');
		});
		$('#btnEnviarAhoraKds').on('click', function () {
			var $b = $(this).prop('disabled', true);
			post('enviarAhora', {}, function (r) {
				toastr.success('Cambios: ' + (r.recolectadas || 0) + ' · enviadas: ' + (r.enviadas || 0) + (r.errores ? ' · errores: ' + r.errores : ''));
				cargar();
			}, 'No se pudo enviar').always(function () { $b.prop('disabled', false); });
		});
		cargar();
		setInterval(function () { if (!document.hidden && !$('#modalVincularKds').hasClass('in')) cargar(); }, 15000);
	})();
</script>
