<script>
	// Herramientas > Integraciones (04-12-2026)
	(function () {
		var base = "<?php echo base_url(); ?>index.php/Integraciones/";
		var datos = { integraciones: [], codigos: [], empresas: [], configurado: true, actualizada: true, url: '' };
		var idEmpresa = 0, idSucursal = 0;
		var reloj = null, hasta = {};   // código => instante (ms) en que vence
		// 05-12-2026: mientras haya un código pendiente se vuelve a pedir la lista cada 5 s (un solo timer), para que el
		// canje que hace TotemOne se vea al tiro y no recién cuando vence el código.
		var sondeo = null, cargando = false, cargado = false;
		if (window.toastr) toastr.options.escapeHtml = true;

		function esc(s) {
			return $('<div>').text(s == null ? '' : String(s)).html();
		}
		function error(xhr, porDefecto) {
			var msg = (xhr && xhr.responseJSON && xhr.responseJSON.error) || porDefecto || 'No se pudo completar la operación';
			if (xhr && xhr.status === 401) {
				swal({ title: 'Sesión expirada', text: msg, type: 'warning' }, function () { location.href = "<?php echo base_url(); ?>"; });
				return;
			}
			swal('Error', msg, 'error');
		}
		function codigoVisible(c) {
			return c.substr(0, 3) + '-' + c.substr(3);
		}
		function nombreSucursal(id) {
			if (!id) return 'Toda la empresa';
			var n = '';
			$.each(datos.empresas || [], function (i, e) {
				$.each(e.sucursales || [], function (j, s) { if (s.id === id) n = s.nombre + (datos.empresas.length > 1 ? ' · ' + e.nombre : ''); });
			});
			return n || 'Sucursal ' + id;
		}
		function empresaElegida() {
			return $.grep(datos.empresas || [], function (e) { return e.id === idEmpresa; })[0] || null;
		}

		function pintarAviso() {
			var t = '';
			if (!datos.configurado) t = 'La vinculación no está disponible: falta configurar RESTO_INTEGRACION_SECRET en el servidor. Avísale a Datamaule.';
			else if (!datos.actualizada) t = 'Falta actualizar la base de la empresa (migración de integraciones). Recarga la página en un momento.';
			$('#avisoIntegraciones').toggle(t !== '').html(t ? '<i class="fa fa-exclamation-triangle"></i>' + esc(t) : '');
			$('#btnGenerarCodigo').prop('disabled', t !== '');
		}

		function pintarFiltros() {
			var hay = !!(datos.empresas && datos.empresas.length);
			$('#campoEmpresa, #campoSucursal').toggle(hay);
			if (!hay) { idEmpresa = 0; idSucursal = 0; return; }
			if (!empresaElegida()) {
				// por defecto, la sucursal de la sesión
				$.each(datos.empresas, function (i, e) {
					$.each(e.sucursales || [], function (j, s) { if (!idEmpresa && s.id === datos.id_sucursal_sesion) { idEmpresa = e.id; idSucursal = s.id; } });
				});
				if (!empresaElegida()) idEmpresa = datos.empresas[0].id;
			}
			var $e = $('#cboEmpresaIG').empty();
			$.each(datos.empresas, function (i, e) {
				$e.append($('<option>').val(e.id).text((e.rut ? e.rut + ' · ' : '') + (e.nombre || 'Empresa') + (e.sesion ? ' (inicio de sesión)' : '')));
			});
			$e.val(String(idEmpresa));
			var emp = empresaElegida();
			var $s = $('#cboSucursalIG').empty();
			if (emp && emp.sucursales.length) {
				if (!$.grep(emp.sucursales, function (s) { return s.id === idSucursal; }).length) idSucursal = emp.sucursales[0].id;
				$.each(emp.sucursales, function (i, x) {
					$s.append($('<option>').val(x.id).text(x.nombre + (x.direccion ? ' · ' + x.direccion : '') + (x.casa_matriz ? ' (casa matriz)' : '')));
				});
				$s.val(String(idSucursal)).prop('disabled', false);
			} else {
				idSucursal = 0;
				$s.append($('<option>').val('0').text('Sin sucursales: toda la empresa')).prop('disabled', true);
			}
		}

		function pintarCodigos() {
			var $c = $('#codigosIG').empty();
			$.each(datos.codigos || [], function (i, c) {
				if (!hasta[c.codigo]) hasta[c.codigo] = Date.now() + c.segundos * 1000;
				$c.append('<div class="ig-codigo" data-codigo="' + esc(c.codigo) + '">'
					+ '<div class="ig-codigo-cab"><span class="ig-codigo-nombre">' + esc(c.nombre) + ' · ' + esc(nombreSucursal(c.id_sucursal)) + '</span>'
					+ '<button type="button" class="btn btn-default btn-xs ig-anular"><i class="fa fa-times"></i> Anular código</button></div>'
					+ '<div class="ig-codigo-valor">' + esc(codigoVisible(c.codigo)) + '</div>'
					+ '<div class="ig-codigo-vence">Vence en <span class="ig-cuenta">10:00</span></div>'
					+ '<ol class="ig-codigo-pasos"><li>En el admin de TotemOne, abre Integraciones &gt; DataRestoWeb.</li>'
					+ '<li>Dirección: <code>' + esc(datos.url) + '</code></li>'
					+ '<li>Código: <b>' + esc(codigoVisible(c.codigo)) + '</b> y pulsa Vincular.</li></ol></div>');
			});
			contar();
			if (reloj) clearInterval(reloj);
			reloj = (datos.codigos || []).length ? setInterval(contar, 1000) : null;
			if ((datos.codigos || []).length) {
				if (!sondeo) sondeo = setInterval(function () { if (!cargando) cargar(); }, 5000);
			} else if (sondeo) {
				clearInterval(sondeo);
				sondeo = null;
			}
		}
		function contar() {
			var vencido = false;
			$('#codigosIG .ig-codigo').each(function () {
				var c = $(this).data('codigo'), falta = Math.max(0, Math.round(((hasta[c] || 0) - Date.now()) / 1000));
				var m = Math.floor(falta / 60), s = falta % 60;
				$(this).find('.ig-cuenta').text(m + ':' + (s < 10 ? '0' : '') + s);
				if (!falta) vencido = true;
			});
			if (vencido) cargar();
		}

		function pintarTabla() {
			var ints = datos.integraciones || [];
			if (!ints.length) {
				$('#cuerpoIntegraciones').html('<tr><td colspan="7" class="ig-vacio"><i class="fa fa-plug"></i>Todavía no hay equipos vinculados.</td></tr>');
				return;
			}
			var h = '';
			$.each(ints, function (i, x) {
				h += '<tr class="' + (x.activo ? '' : 'ig-revocada') + '">'
					+ '<td><span class="ig-nombre">' + esc(x.nombre) + '</span><span class="ig-sub">Vinculado ' + esc(x.creado) + (x.creado_por ? ' · código de ' + esc(x.creado_por) : '') + '</span></td>'
					+ '<td>' + esc(x.tipo_nombre) + '</td>'
					+ '<td>' + esc(nombreSucursal(x.id_sucursal)) + '</td>'
					+ '<td class="ig-clave">' + esc(x.clave) + '</td>'
					+ '<td>' + (x.ultimo_uso ? esc(x.ultimo_uso) + (x.ultima_ip ? '<span class="ig-sub">' + esc(x.ultima_ip) + '</span>' : '') : '<span class="ig-sub">Sin uso todavía</span>') + '</td>'
					+ '<td class="text-center">' + (x.activo ? '<span class="ig-chip si">Activo</span>' : '<span class="ig-chip no">Revocado</span><span class="ig-sub">' + esc(x.revocado) + '</span>') + '</td>'
					+ '<td class="text-right">' + (x.activo ? '<button type="button" class="btn btn-danger btn-xs ig-revocar" data-id="' + x.id + '"><i class="fa fa-ban"></i> Revocar</button>' : '') + '</td>'
					+ '</tr>';
			});
			$('#cuerpoIntegraciones').html(h);
		}

		function activas(lista) {
			var ids = {};
			$.each(lista || [], function (i, x) { if (x.activo) ids[x.id] = true; });
			return ids;
		}
		function cargar() {
			cargando = true;
			$.ajax({ url: base + 'datos', dataType: 'json', cache: false }).done(function (r) {
				var antes = activas(datos.integraciones), nuevas = [];
				if (cargado) $.each(r.integraciones || [], function (i, x) { if (x.activo && !antes[x.id]) nuevas.push(x); });
				cargado = true;
				datos = r;
				pintarAviso();
				pintarFiltros();
				pintarCodigos();
				pintarTabla();
				$.each(nuevas, function (i, x) { toastr.success('Equipo vinculado: ' + x.nombre); });
				if (nuevas.length) cargarTotem();
			}).fail(function (xhr) {
				if (sondeo) { clearInterval(sondeo); sondeo = null; }
				$('#cuerpoIntegraciones').html('<tr><td colspan="7" class="ig-vacio"><i class="fa fa-exclamation-circle"></i>No se pudo cargar la lista.</td></tr>');
				error(xhr, 'No se pudieron cargar las integraciones');
			}).always(function () { cargando = false; });
		}

		$('#cboEmpresaIG').on('change', function () { idEmpresa = +$(this).val(); idSucursal = 0; pintarFiltros(); });
		$('#cboSucursalIG').on('change', function () { idSucursal = +$(this).val(); });

		$('#formCodigo').on('submit', function (ev) {
			ev.preventDefault();
			var nombre = $.trim($('#txtNombreIG').val());
			if (!nombre) { toastr.warning('Escribe un nombre para reconocer el equipo'); $('#txtNombreIG').focus(); return; }
			var $b = $('#btnGenerarCodigo').prop('disabled', true);
			$.ajax({ url: base + 'generarCodigo', type: 'POST', dataType: 'json', data: { tipo: 'totem', id_sucursal: idSucursal, nombre: nombre } })
				.done(function (r) {
					hasta[r.codigo] = Date.now() + r.segundos * 1000;
					$('#txtNombreIG').val('');
					toastr.success('Código ' + codigoVisible(r.codigo) + ' listo. Vale 10 minutos.');
					cargar();
				})
				.fail(function (xhr) { error(xhr, 'No se pudo generar el código'); })
				.always(function () { $b.prop('disabled', !datos.configurado || !datos.actualizada); });
		});

		$('#codigosIG').on('click', '.ig-anular', function () {
			var codigo = $(this).closest('.ig-codigo').data('codigo');
			$.ajax({ url: base + 'anularCodigo', type: 'POST', dataType: 'json', data: { codigo: codigo } })
				.done(function () { delete hasta[codigo]; toastr.success('Código anulado'); cargar(); })
				.fail(function (xhr) { error(xhr, 'No se pudo anular el código'); });
		});

		$('#cuerpoIntegraciones').on('click', '.ig-revocar', function () {
			var id = $(this).data('id');
			var x = $.grep(datos.integraciones, function (i) { return i.id === id; })[0] || { nombre: 'el equipo' };
			window.confirmarSistema('¿Revocar ' + x.nombre + '?', 'Su clave deja de servir en la siguiente llamada. Para volver a usarlo hay que vincularlo de nuevo.', 'Revocar', function () {
				$.ajax({ url: base + 'revocar', type: 'POST', dataType: 'json', data: { id: id } })
					.done(function () { toastr.success(x.nombre + ' quedó revocado'); cargar(); })
					.fail(function (xhr) { error(xhr, 'No se pudo revocar'); });
			}, true);
		});

		cargar();

		// ---------------- Tótem: venta y carta (04-12-2026, fase 4) ----------------
		var tot = null;
		var fmt = function (n) { return '$' + Math.round(Number(n) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.'); };
		function opciones($s, lista, valor, vacio) {
			$s.empty();
			if (vacio) $s.append($('<option>').val('0').text(vacio));
			$.each(lista, function (i, x) { $s.append($('<option>').val(x.id).text(x.nombre + (x.habilitado === false ? ' (no habilitado)' : ''))); });
			$s.val(String(valor || 0));
		}
		function pintarTotem() {
			var c = tot.config;
			var nLista = $.grep(tot.listas, function (l) { return l.id === tot.por_defecto.id_lprecio; })[0];
			var nDoc = $.grep(tot.documentos, function (d) { return d.id === tot.por_defecto.id_tdocumento; })[0];
			$('#chkUsarTotem').prop('checked', !!c.activo);
			opciones($('#cboListaTotem'), tot.listas, c.id_lprecio, 'La pública' + (nLista ? ' (' + nLista.nombre + ')' : ''));
			opciones($('#cboDocTotem'), tot.documentos, c.id_tdocumento, 'Por defecto' + (nDoc ? ' (' + nDoc.nombre + ')' : ''));
			var sinEfectivo = $.grep(tot.formas_pago, function (f) { return !f.efectivo; });
			// 05-12-2026: débito, crédito y QR con su forma de pago (0 = no se ofrece), pago en caja y pagados a preparación
			var pg = c.pagos || { debito: c.formas_pago.tarjeta, credito: c.formas_pago.tarjeta, qr: c.formas_pago.qr, caja: true };
			opciones($('#cboFpagoDebito'), sinEfectivo, pg.debito, 'No se ofrece');
			opciones($('#cboFpagoCredito'), sinEfectivo, pg.credito, 'No se ofrece');
			opciones($('#cboFpagoQr'), sinEfectivo, pg.qr, 'No se ofrece');
			$('#chkPagoCaja').prop('checked', !!pg.caja);
			$('#chkPreparacion').prop('checked', !!c.preparacion).prop('disabled', !tot.con_pagos);
			$('#lblPreparacion').toggleClass('ig-apagado', !tot.con_pagos).attr('title', tot.con_pagos ? '' : 'Falta actualizar la base de la empresa (recarga en un momento)');
			// tótems
			var h = '';
			if (!tot.integraciones.length) h = '<tr><td colspan="6" class="ig-vacio"><i class="fa fa-tablet"></i>Vincula un tótem arriba para elegir su usuario y su caja.</td></tr>';
			$.each(tot.integraciones, function (i, x) {
				var us = '<select class="form-control input-sm ig-us" data-id="' + x.id + '"><option value="0">Elige el usuario…</option>';
				$.each(tot.usuarios, function (j, u) { us += '<option value="' + u.id + '"' + (u.id === x.id_usuario ? ' selected' : '') + '>' + esc(u.nombre) + '</option>'; });
				us += '</select>';
				var cj = '<select class="form-control input-sm ig-cj" data-id="' + x.id + '"><option value="0">' + (tot.cajas.length ? 'Elige la caja…' : 'Sin cajas: la caja web') + '</option>';
				$.each(tot.cajas, function (j, k) { cj += '<option value="' + k.id + '"' + (k.id === x.id_control_caja ? ' selected' : '') + '>' + esc(k.nombre) + '</option>'; });
				cj += '</select>';
				// 05-12-2026: máquina de Pago electrónico con que cobra el tótem (0 = la de TotemOne)
				var mq = '<span class="ig-sub">Falta actualizar la base</span>';
				if (tot.con_pagos) {
					mq = '<select class="form-control input-sm ig-mq" data-id="' + x.id + '"><option value="0">La de TotemOne</option>';
					$.each(tot.maquinas || [], function (j, m) {
						mq += '<option value="' + m.id + '"' + (m.id === x.id_maquina ? ' selected' : '') + (m.ok || m.id === x.id_maquina ? '' : ' disabled') + '>'
							+ esc(m.nombre) + (m.ok ? '' : ' — ' + esc(m.motivo)) + '</option>';
					});
					mq += '</select>';
				}
				h += '<tr><td><span class="ig-nombre">' + esc(x.nombre) + '</span></td><td>' + us + '</td><td>' + cj + '</td><td>' + mq + '</td>'
					+ '<td>' + (x.caja_abierta ? 'Desde ' + esc(x.caja_abierta) : '<span class="ig-sub">Se abre con el primer pedido</span>') + '</td>'
					+ '<td class="text-right">' + x.pedidos_dia + '</td></tr>';
			});
			$('#cuerpoTotems').html(h);
			$('#ayudaMaquinas').toggle(!!tot.con_pagos && tot.integraciones.length > 0);
			// carta
			var hc = '';
			$.each(tot.familias, function (i, f) {
				var vis = $.grep(f.productos, function (p) { return !p.no_disponible && (p.visible === null ? f.visible : p.visible); }).length;
				hc += '<div class="ig-fam' + (f.visible ? '' : ' oculta') + '" data-id="' + f.id + '"><div class="ig-fam-cab">'
					+ '<label class="ig-sw"><input type="checkbox" class="ig-fam-chk"' + (f.visible ? ' checked' : '') + '> ' + esc(f.nombre) + '</label>'
					+ '<span class="ig-cuenta-prod">' + vis + ' de ' + f.productos.length + ' en el tótem</span>'
					+ '<button type="button" class="btn btn-default btn-xs ig-fam-ver"><i class="fa fa-chevron-down"></i> Productos</button></div><div class="ig-fam-prods">';
				$.each(f.productos, function (j, p) {
					var val = p.visible === null ? '' : (p.visible ? 'si' : 'no');
					hc += '<div class="ig-prod"><span class="ig-prod-nombre">' + esc(p.nombre) + (p.no_disponible ? '<span class="ig-sub">No va al tótem: ' + esc(p.no_disponible) + '</span>' : '') + '</span>'
						+ '<span class="ig-prod-precio">' + fmt(p.precio) + '</span>'
						+ (p.no_disponible ? '<span style="width:170px"></span>' : '<select class="form-control ig-prod-sel" data-id="' + p.id + '">'
							+ '<option value=""' + (val === '' ? ' selected' : '') + '>Como su familia</option>'
							+ '<option value="si"' + (val === 'si' ? ' selected' : '') + '>Se ve</option>'
							+ '<option value="no"' + (val === 'no' ? ' selected' : '') + '>No se ve</option></select>')
						+ '</div>';
				});
				hc += '</div></div>';
			});
			$('#cartaTotem').html(hc || '<div class="ig-vacio">No hay familias en la Carta.</div>');
		}
		function cargarTotem() {
			$.ajax({ url: base + 'totem', dataType: 'json', cache: false }).done(function (r) {
				var abiertas = $('#cartaTotem .ig-fam.abierta').map(function () { return $(this).data('id'); }).get();
				if (!r.disponible) {
					$('#avisoTotem').show().html('<i class="fa fa-exclamation-triangle"></i>Falta actualizar la base de la empresa para el tótem (migraciones de la fase 4). Recarga la página en un momento.');
					$('#panelTotem').hide();
					return;
				}
				tot = r;
				$('#avisoTotem').hide();
				$('#panelTotem').show();
				pintarTotem();
				$.each(abiertas, function (i, id) { $('#cartaTotem .ig-fam[data-id="' + id + '"]').addClass('abierta'); });
			}).fail(function (xhr) { error(xhr, 'No se pudo cargar la configuración del tótem'); });
		}
		function post(accion, data, ok) {
			return $.ajax({ url: base + accion, type: 'POST', dataType: 'json', data: data }).done(ok).fail(function (xhr) { error(xhr); cargarTotem(); });
		}
		$('#btnRecargarTotem').on('click', function () { cargar(); cargarTotem(); });
		$('#formTotem').on('submit', function (ev) {
			ev.preventDefault();
			var $b = $('#btnGuardarTotem').prop('disabled', true);
			var d = { activo: $('#chkUsarTotem').is(':checked') ? 1 : 0, id_lprecio: $('#cboListaTotem').val(), id_tdocumento: $('#cboDocTotem').val(),
				fpago_debito: $('#cboFpagoDebito').val(), fpago_credito: $('#cboFpagoCredito').val(), fpago_qr: $('#cboFpagoQr').val(),
				pago_caja: $('#chkPagoCaja').is(':checked') ? 1 : 0 };
			if (tot && tot.con_pagos) d.preparacion = $('#chkPreparacion').is(':checked') ? 1 : 0;
			post('guardarTotem', d, function () { toastr.success('Configuración del tótem guardada'); cargarTotem(); })
				.always(function () { $b.prop('disabled', false); });
		});
		$('#cuerpoTotems').on('change', '.ig-us, .ig-cj, .ig-mq', function () {
			var id = $(this).data('id'), $tr = $(this).closest('tr');
			var d = { id: id, id_usuario: $tr.find('.ig-us').val(), id_control_caja: $tr.find('.ig-cj').val() };
			if ($tr.find('.ig-mq').length) d.id_pago_electronico_web = $tr.find('.ig-mq').val();
			post('cajaTotem', d, function () { toastr.success('Guardado'); cargarTotem(); });
		});
		$('#cartaTotem').on('click', '.ig-fam-ver', function () { $(this).closest('.ig-fam').toggleClass('abierta'); });
		$('#cartaTotem').on('change', '.ig-fam-chk', function () {
			var $f = $(this).closest('.ig-fam');
			post('visibilidadTotem', { tipo: 'familia', id: $f.data('id'), valor: $(this).is(':checked') ? 'si' : 'no' }, function () { cargarTotem(); });
		});
		$('#cartaTotem').on('change', '.ig-prod-sel', function () {
			post('visibilidadTotem', { tipo: 'producto', id: $(this).data('id'), valor: $(this).val() }, function () { cargarTotem(); });
		});
		cargarTotem();
	})();
</script>
