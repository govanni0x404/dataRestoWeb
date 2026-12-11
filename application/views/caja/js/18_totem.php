		// ---------------- pedidos del tótem en la Caja (05-12-2026) ----------------
		// Pestaña «Tótem»: solo se ve si el tótem está en uso (Herramientas > Integraciones > Tótem) y hay alguno vinculado a la
		// sucursal de esta caja (Caja/totemPedidos → Totem_resto::pedidosCaja, que solo lee). Pendientes: por cobrar en caja,
		// registrados, en preparación o listos (últimas 24 h); «Todos de hoy» muestra también los entregados y anulados.
		// Un pedido «Paga en caja» se cobra con «Cobrar»: carga su venta en espera, igual que desde «Ventas en espera».
		// Se actualiza cada 15 s con la página a la vista (cada 60 s si no hay tótem, por si lo activan).
		var totem = { activo: false, pedidos: [], pendientes: 0, porCobrar: 0, filtro: 'pendientes', entrega: 'todos', cargando: false, ultima: 0 };
		var TOTEM_ESTADOS = {
			pago_pendiente: { txt: 'Por cobrar en caja', icono: 'fa-money' },
			registrado: { txt: 'Registrado', icono: 'fa-check-circle-o' },
			en_preparacion: { txt: 'En preparación', icono: 'fa-fire' },
			listo: { txt: 'Listo para entregar', icono: 'fa-bell-o' },
			entregado: { txt: 'Entregado', icono: 'fa-check' },
			en_caja: { txt: 'Cargado en la caja', icono: 'fa-shopping-cart' },
			anulado: { txt: 'Anulado', icono: 'fa-ban' },
			error: { txt: 'Con error', icono: 'fa-exclamation-triangle' },
			// 05-12-2026: cobro en la máquina de DataRestoWeb (Totem_resto::cobroIniciar)
			cobrando: { txt: 'Cobrando en la máquina', icono: 'fa-credit-card' },
			no_pagado: { txt: 'Pago no aprobado', icono: 'fa-ban' }
		};
		var TOTEM_MEDIOS = { tarjeta: 'Tarjeta', debito: 'Débito', credito: 'Crédito', qr: 'QR', efectivo: 'Efectivo', transferencia: 'Transferencia' };
		function totemHace(seg) {
			var m = Math.floor((Number(seg) || 0) / 60);
			if (m < 1) return 'recién';
			return m < 60 ? 'hace ' + m + ' min' : 'hace ' + Math.floor(m / 60) + ' h ' + (m % 60) + ' min';
		}
		// ---- 05-12-2026: para servir aquí o para llevar (lo elige el cliente en el tótem; pestañas Tótem y Cocina) ----
		// entrega: 'servir' | 'llevar' | '' (pedido de un TotemOne que todavía no lo envía, o venta de la caja: sin etiqueta).
		// El filtro «Servir» / «Llevar» muestra solo los que lo tienen; «Todos», todos.
		function entregaInfo(e) {
			if (e === 'servir') return { txt: 'Para servir', corto: 'Servir', icono: 'fa-cutlery' };
			if (e === 'llevar') return { txt: 'Para llevar', corto: 'Llevar', icono: 'fa-shopping-bag' };
			return null;
		}
		function entregaTagHtml(e) {
			var x = entregaInfo(e);
			return x ? '<span class="entrega-tag entrega-' + e + '" title="' + x.txt + '"><i class="fa ' + x.icono + '" aria-hidden="true"></i>' + x.txt + '</span>' : '';
		}
		function entregaFiltrar(lista, filtro) {
			return filtro === 'servir' || filtro === 'llevar' ? $.grep(lista || [], function (p) { return p.entrega === filtro; }) : (lista || []);
		}
		/** Cantidades en los botones del filtro y cuál está marcado. */
		function entregaPintarFiltro(atributo, lista, filtro) {
			var n = { todos: (lista || []).length, servir: 0, llevar: 0 };
			$.each(lista || [], function (i, p) { if (p.entrega === 'servir' || p.entrega === 'llevar') n[p.entrega]++; });
			$('[data-' + atributo + ']').each(function () {
				var k = String($(this).attr('data-' + atributo)), on = k === filtro;
				$(this).toggleClass('active', on).attr('aria-pressed', on ? 'true' : 'false').find('.entrega-n').text(n[k] ? n[k] : '');
			});
		}
		function entregaVacio(filtro) {
			var x = entregaInfo(filtro);
			return x ? ' ' + x.txt.toLowerCase() : '';
		}
		function totemPedidoHtml(p) {
			var e = TOTEM_ESTADOS[p.estado] || { txt: p.estado, icono: 'fa-circle-thin' };
			var items = $.map(p.items || [], function (it) {
				return esc(fmtCant(it.cantidad) + ' x ' + it.nombre) + (it.agregados ? ' <small>+ ' + esc(it.agregados) + '</small>' : '')
					+ (it.nota ? ' <i>(' + esc(it.nota) + ')</i>' : '');
			}).join('<br>');
			var medio = TOTEM_MEDIOS[String(p.medio || '').toLowerCase()] || p.medio || '';
			var pago = p.pago === 'caja'
				? '<span class="del-pago pendiente">' + (p.estado === 'pago_pendiente' ? 'Paga en caja' : 'Pago en caja') + '</span>'
				: '<span class="del-pago cobrado">Pagado' + (medio ? ' · ' + esc(medio) : '') + '</span>';
			var acc = '';
			if (p.estado === 'pago_pendiente' && p.id_venta_espera) {
				acc += '<button type="button" class="btn btn-success btn-sm" data-totem="cobrar"><i class="fa fa-money"></i> Cobrar</button>'
					// 05-12-2026: el cliente se arrepintió: se anula con justificación (Ventas en espera > Anular)
					+ '<button type="button" class="btn btn-default btn-sm" data-totem="anular" title="El cliente se arrepintió: anular con justificación"><i class="fa fa-ban"></i> Anular</button>';
			}
			if (p.id_venta) {
				acc += '<button type="button" class="btn btn-default btn-sm" data-totem="ver"><i class="fa fa-eye"></i> Ver ' + (p.folio ? 'N° ' + Number(p.folio) : 'documento') + '</button>'
					+ (p.estado !== 'anulado' ? '<button type="button" class="btn btn-default btn-sm" data-totem="imprimir" title="Reimprimir"><i class="fa fa-print"></i></button>' : '');
			}
			return '<div class="del-pedido tot-' + esc(p.estado) + '" data-uuid="' + esc(p.uuid) + '">'
				+ '<div class="del-cab"><span class="del-num">' + (p.numero ? 'N° ' + esc(p.numero) : 'Pedido') + '</span>'
				+ '<span class="del-hora">' + (p.hoy === false ? 'Ayer ' : '') + esc(p.hora) + ' · ' + esc(totemHace(p.segundos)) + '</span>'
				+ '<span class="del-estado"><i class="fa ' + e.icono + '" aria-hidden="true"></i> ' + esc(e.txt) + '</span></div>'
				+ (p.nombre ? '<div class="del-cliente">' + esc(p.nombre) + '</div>' : '')
				+ (p.totem || entregaInfo(p.entrega) ? '<div class="del-linea tot-origen">' + (p.totem ? '<span><i class="fa fa-tablet" aria-hidden="true"></i> ' + esc(p.totem) + '</span>' : '')
					+ entregaTagHtml(p.entrega) + '</div>' : '')
				+ (p.observacion ? '<div class="del-linea"><i class="fa fa-comment-o" aria-hidden="true"></i> ' + esc(p.observacion) + '</div>' : '')
				// 05-12-2026 (auditoría): quién lo tiene cargado en la venta, o quién lo anuló y por qué
				+ (p.estado === 'en_caja' && p.usuario_caja ? '<div class="del-linea tot-quien"><i class="fa fa-user" aria-hidden="true"></i> Cargado en la venta por ' + esc(p.usuario_caja) + '</div>' : '')
				+ (p.estado === 'anulado' && (p.motivo || p.usuario_caja) ? '<div class="del-linea tot-quien"><i class="fa fa-ban" aria-hidden="true"></i> Anulado'
					+ (p.usuario_caja ? ' por ' + esc(p.usuario_caja) : '') + (p.motivo ? ': ' + esc(p.motivo) : '') + '</div>' : '')
				+ ((p.estado === 'error' || p.estado === 'cobrando' || p.estado === 'no_pagado') && p.error ? '<div class="del-linea tot-error-txt"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> ' + esc(p.error) + '</div>' : '')
				+ (items ? '<div class="del-items">' + items + '</div>' : '')
				+ '<div class="del-total"><span>' + fmt(p.total) + '</span>' + pago + '</div>'
				+ (acc ? '<div class="del-acciones">' + acc + '</div>' : '')
				+ '</div>';
		}
		function totemPintar() {
			$('#navTotem').toggle(totem.activo);
			if (!totem.activo && $('#tabTotem').hasClass('active')) $('#lnkVenta').tab('show');
			$('#totemPendientes').text(totem.pendientes).toggle(totem.activo && totem.pendientes > 0)
				.toggleClass('tot-badge-cobrar', totem.porCobrar > 0)
				.attr('title', totem.porCobrar ? totem.porCobrar + (totem.porCobrar === 1 ? ' pedido por cobrar en caja' : ' pedidos por cobrar en caja') : 'Pedidos pendientes');
			if (!totem.activo) return;
			var partes = [];
			if (totem.pendientes) partes.push(totem.pendientes + (totem.pendientes === 1 ? ' pendiente' : ' pendientes'));
			if (totem.porCobrar) partes.push(totem.porCobrar + ' por cobrar en caja');
			$('#totemResumen').text(partes.join(' · '));
			// 05-12-2026: filtro para servir / para llevar (sobre lo que muestra Pendientes o Todos de hoy)
			entregaPintarFiltro('totem-entrega', totem.pedidos, totem.entrega);
			var lista = entregaFiltrar(totem.pedidos, totem.entrega), cual = entregaVacio(totem.entrega);
			$('#listaTotem').html(lista.length ? $.map(lista, totemPedidoHtml).join('')
				: '<div class="del-vacio"><i class="fa fa-tablet fa-2x" aria-hidden="true"></i><br>'
					+ (totem.filtro === 'hoy' ? 'Hoy no hay pedidos del tótem' + cual + '.' : 'No hay pedidos del tótem' + cual + ' pendientes.') + '</div>');
		}
		function totemCargar() {
			if (GARZON || totem.cargando || !resumen) return $.Deferred().resolve().promise();
			totem.cargando = true;
			totem.ultima = Date.now();
			return $.ajax({ url: base + 'totemPedidos', data: { todos: totem.filtro === 'hoy' ? 1 : 0 }, dataType: 'json', cache: false, global: false })
				.done(function (r) {
					totem.activo = !!(r && r.activo);
					totem.pedidos = (r && r.pedidos) || [];
					totem.pendientes = Number(r && r.pendientes) || 0;
					totem.porCobrar = Number(r && r.por_cobrar) || 0;
					totemPintar();
				}).always(function () { totem.cargando = false; });
		}
		function totemPorUuid(u) { return $.grep(totem.pedidos, function (p) { return p.uuid === u; })[0]; }
		setInterval(function () {
			if (document.hidden || !resumen) return;
			if (Date.now() - totem.ultima >= (totem.activo ? 15000 : 60000)) totemCargar();
		}, 2000);
		document.addEventListener('visibilitychange', function () { if (!document.hidden && resumen) totemCargar(); });
		$('#lnkTotem').on('shown.bs.tab', function () { totemCargar(); });
		$('#modalEsperas').on('hidden.bs.modal', function () { if (totem.activo) totemCargar(); });   // 05-12-2026: anulado desde ahí
		$('[data-totem-filtro]').on('click', function () {
			totem.filtro = $(this).data('totem-filtro');
			$('[data-totem-filtro]').removeClass('active').attr('aria-pressed', 'false');
			$(this).addClass('active').attr('aria-pressed', 'true');
			totemCargar();
		});
		$('[data-totem-entrega]').on('click', function () {
			totem.entrega = String($(this).attr('data-totem-entrega'));
			totemPintar();
		});
		$('#btnRecargarTotem').on('click', function () {
			var $i = $(this).find('.fa').addClass('fa-spin');
			totemCargar().always(function () { $i.removeClass('fa-spin'); });
		});
		$('#listaTotem').on('click', '[data-totem]', function () {
			var $b = $(this), p = totemPorUuid(String($b.closest('.del-pedido').data('uuid'))), que = $b.data('totem');
			if (!p) return;
			if (que === 'cobrar') {
				cargarEspera(p.id_venta_espera, $b);
				setTimeout(totemCargar, 1500);
			} else if (que === 'anular') {
				// La misma anulación de Ventas en espera: justificación y clave de administrador si Configuraciones la pide
				$b.prop('disabled', true);
				cargarEsperas().done(function () {
					$b.prop('disabled', false);
					if (!esperaPorId(p.id_venta_espera)) { toastr.warning('Este pedido ya no está en espera: otra caja lo cargó o lo anuló'); totemCargar(); return; }
					$('#modalEsperas').modal('show');
					verAnularEspera(p.id_venta_espera);
				}).fail(function () { $b.prop('disabled', false); });
			} else if (que === 'ver') {
				window.open(base + 'ticket/' + Number(p.id_venta), '_blank', 'noopener');
			} else if (que === 'imprimir') {
				$b.prop('disabled', true);
				var listo = bloquearImpresion('Imprimiendo documento…');
				imprimirTicket(Number(p.id_venta), function () { $b.prop('disabled', false); listo(); });
			}
		});

		// ---------------- pedido del tótem cargado en la venta: auditoría (05-12-2026, pedido de Carlos) ----------------
		// Un pedido con pago en caja se carga en la venta directa («Cobrar» de esta pestaña o Ventas en espera). Quitar o bajar
		// productos del pedido pide justificación (Caja/totemQuitar) y vaciar la venta (o «Anular pedido») lo anula con
		// justificación y la clave de administrador si Configuraciones la pide para anular ventas en espera (Caja/totemAnular).
		// Si vuelve a quedar en espera sigue siendo el mismo pedido; al cobrarlo se enlaza la venta (totem_uuid en Caja/vender).
		// Todo queda en Consultas > Auditoría del tótem. Lo que el cajero agrega al pedido se maneja como siempre.
		var totemCarga = null;   // { uuid, numero, totem, nombre, total, id_venta_espera, esperadas: {id_producto: cantidad} }
		var totemMotivo = null;  // la acción que espera la justificación (#modalTotemMotivo)
		function totemTomar(t) {
			totemCarga = null;
			if (t && t.uuid) {
				var esperadas = {};
				$.each(t.cantidades || [], function (i, c) { esperadas[Number(c.id_producto)] = Number(c.cantidad) || 0; });
				totemCarga = { uuid: t.uuid, numero: t.numero || '', totem: t.totem || '', nombre: t.nombre || '', total: Number(t.total) || 0,
					id_venta_espera: Number(t.id_venta_espera) || 0, esperadas: esperadas, entrega: t.entrega || '' };
			}
			totemPintarCarga();
		}
		function totemSoltar() { totemCarga = null; totemPintarCarga(); }
		function totemPintarCarga() {
			var t = totemCarga;
			$('#totemCargaAviso').toggle(!!t && !mesa);
			if (!t) return;
			var ent = entregaInfo(t.entrega);   // 05-12-2026: para servir o para llevar
			$('#totemCargaTexto').text('Pedido del tótem' + (t.numero ? ' N° ' + t.numero : '') + (ent ? ' · ' + ent.txt : '') + (t.nombre ? ' · ' + t.nombre : '') + ' · ' + fmt(t.total));
			$('#totemCargaSub').text('Quitar productos del pedido o anularlo pide justificación');
		}
		/** Unidades del producto en la venta (todas sus líneas). */
		function totemCantidad(idProducto) {
			var n = 0;
			$.each(carro, function (i, l) { if (Number(l.id_producto) === Number(idProducto)) n += Number(l.cantidad) || 0; });
			return Math.round(n * 1000) / 1000;
		}
		/** ¿Dejar «quedan» unidades del producto en la venta baja de lo pedido en el tótem? */
		function totemBaja(idProducto, quedan) {
			if (!totemCarga || mesa) return false;
			var e = totemCarga.esperadas[Number(idProducto)];
			return e > 0 && quedan < e - 0.0001;
		}
		function totemAbrirMotivo(titulo, detalleHtml, boton, accion) {
			totemMotivo = accion;
			$('#totemMotivoTitulo').html('<i class="fa fa-tablet"></i> ' + esc(titulo));
			$('#totemMotivoDetalle').html(detalleHtml);
			$('#totemMotivoTexto').val('');
			$('#btnTotemMotivo').prop('disabled', false).html('<i class="fa fa-ban"></i> ' + esc(boton));
			$('#modalTotemMotivo').modal('show');
		}
		$('#modalTotemMotivo').on('shown.bs.modal', function () { $('#totemMotivoTexto').focus(); })
			.on('hidden.bs.modal', function () { totemMotivo = null; $('#buscarProducto').focus(); });
		$('#frmTotemMotivo').on('submit', function (ev) {
			ev.preventDefault();
			var motivo = $.trim($('#totemMotivoTexto').val()), accion = totemMotivo;
			if (!accion) return;
			if (motivo.length < 5) {
				toastr.warning('Escribe la justificación (al menos 5 caracteres)');
				$('#totemMotivoTexto').focus();
				return;
			}
			var $b = $('#btnTotemMotivo').prop('disabled', true);
			accion(motivo, function () { totemMotivo = null; $('#modalTotemMotivo').modal('hide'); }, function () { $b.prop('disabled', false); });
		});
		/**
		 * Quitar o bajar un producto del pedido del tótem: con la justificación registrada se aplica el cambio (aplicar).
		 * quedan: unidades del producto que quedan en la venta después del cambio.
		 */
		function totemJustificarQuitar(l, quedan, aplicar) {
			var t = totemCarga, id = Number(l.id_producto), e = t.esperadas[id] || 0;
			var antes = totemCantidad(id), quitado = Math.round((Math.min(antes, e) - quedan) * 1000) / 1000;
			if (quitado <= 0) { aplicar(); return; }
			var precio = Number(l.precio) || 0;
			totemAbrirMotivo(quedan > 0 ? 'Bajar la cantidad de un pedido del tótem' : 'Quitar un producto de un pedido del tótem',
				'<b>' + esc(fmtCant(quitado) + ' × ' + l.nombre) + '</b> · ' + fmt(Math.round(quitado * precio))
					+ '<small>Pedido del tótem' + (t.numero ? ' N° ' + esc(t.numero) : '') + (t.nombre ? ' · ' + esc(t.nombre) : '')
					+ ' · pidió ' + esc(fmtCant(e)) + ', quedan ' + esc(fmtCant(quedan)) + '</small>',
				quedan > 0 ? 'Bajar' : 'Quitar',
				function (motivo, listo, fallo) {
					postJson('totemQuitar', { uuid: t.uuid, id_producto: id, nombre: l.nombre, quitado: quitado, quedan: quedan,
						monto: Math.round(quitado * precio), motivo: motivo }).done(function () {
						if (totemCarga === t) t.esperadas[id] = Math.max(0, Math.min(e, quedan));
						listo();
						aplicar();
					}).fail(function (x) { error(x); fallo(); });
				});
		}
		/** «Anular pedido» (o vaciar la venta): el cliente se arrepintió en la caja. Con justificación y, si se pide, la clave. */
		function totemPedirAnular() {
			var t = totemCarga;
			if (!t || mesa) return;
			totemAbrirMotivo('Anular un pedido del tótem',
				'<b>Pedido del tótem' + (t.numero ? ' N° ' + esc(t.numero) : '') + '</b>' + (t.nombre ? ' · ' + esc(t.nombre) : '') + ' · ' + fmt(t.total)
					+ '<small>El pedido queda anulado (el tótem lo ve anulado) y la venta se vacía.</small>',
				'Anular pedido',
				function (motivo, listo, fallo) {
					enviarConAutorizacion(function (aut) {
						return postJson('totemAnular', { uuid: t.uuid, motivo: motivo, autorizacion: aut });
					}, function () {
						listo();
						toastr.success('Pedido del tótem' + (t.numero ? ' N° ' + t.numero : '') + ' anulado');
						ventaDirectaGuardada = null;
						limpiarVenta();
						totemCargar();
					}, fallo);
				});
		}
		$('#btnTotemAnularCarga').on('click', totemPedirAnular);
