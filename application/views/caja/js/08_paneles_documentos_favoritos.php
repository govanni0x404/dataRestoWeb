		// ---------------- paneles laterales de la venta (Pagar / Opciones) ----------------
		// Los botones de arriba muestran un panel y ocultan el otro. Pagar es el cobro de siempre; Opciones abre
		// Ingresos / Retiros, Créditos y Cierre (esas pestañas ya no se muestran arriba).
		function mostrarPanel(nombre) {
			// .caja-venta puede estar en la pestaña Venta o en el drawer de mesa: se busca por la venta, no por la pestaña
			if ($('.caja-venta .caja-panel.activo').data('panel') === nombre) return;
			// La ★ del selector tiene su propio botón (abre y cierra): mientras se ve Favoritos, Pagar y Opciones quedan sin marcar y se marca la ★
			$('.caja-panel-selector [data-panel]').each(function () {
				var on = $(this).data('panel') === nombre;
				$(this).toggleClass('active', on).attr('aria-selected', on ? 'true' : 'false');
			});
			$('#btnFavoritos').toggleClass('is-activo', nombre === 'favoritos').attr('aria-pressed', nombre === 'favoritos' ? 'true' : 'false');
			$('.caja-venta .caja-panel').removeClass('activo desde-izq')
				.filter('[data-panel="' + nombre + '"]').addClass('activo').toggleClass('desde-izq', nombre === 'pago');
			if (nombre === 'favoritos') renderFavoritos();
			if (nombre === 'opciones' && resumen && !GARZON) cargarEsperas(true);   // cantidad de ventas en espera al día
			aplicarFavMesa();
		}
		// Mesa sin pedido: el panel lateral se ve solo mientras Favoritos está abierto (★ de la barra de búsqueda). Al agregar un
		// producto sin «Fijar», o al volver a Pagar, se cierra solo. Mientras se ve, el panel de la mesa toma el ancho con pedido.
		function aplicarFavMesa() {
			var abierto = $('.caja-venta').hasClass('mesa-sin-pedido') && favoritosVisible();
			var cambio = $('.caja-venta').hasClass('mesa-fav-abierto') !== abierto;
			$('.caja-venta').toggleClass('mesa-fav-abierto', abierto);
			$('#btnFavMesa').toggleClass('is-activo', abierto).attr('aria-pressed', abierto ? 'true' : 'false');
			if (mesa) {
				var sinPedido = !mesa.id_cotizacion && !abierto;
				if ($('#mesaDrawer').hasClass('sin-pedido') !== sinPedido) { $('#mesaDrawer').toggleClass('sin-pedido', sinPedido); aplicarAnchoMesa(); }
			}
			if (cambio) ajustarAltoVenta();
		}
		$('.caja-panel-selector').on('click', '[data-panel]', function () { mostrarPanel($(this).data('panel')); });
		// v1.110.0: también los cuadros bajo las mesas (#mesasOpciones, Caja en modo solo mesas)
		$(document).on('click', '#panelOpciones [data-abrir], #mesasOpciones [data-abrir]', function () {
			var destino = $(this).data('abrir');
			// Documentos se abre en una ventana encima: el panel Opciones queda como estaba
			// v1.61.1: con documentos pendientes de envío, se abre directo en "Pendientes de envío"
			// v1.109.0: 1) Pendientes SII, 2) Reimprimir, 3) Anular: ventanas encima, el panel Opciones queda como estaba
			if (destino === 'documentos') { abrirDocumentos(); return; }
			if (destino === 'reimprimir') { abrirReimprimir(); return; }
			if (destino === 'anular') { abrirAnularDocs(); return; }
			if (destino === 'mercaderia') { abrirMercaderia(); return; }   // v1.122.0: ingreso de mercadería (js/19)
			// Ventas en espera: ventanas encima, el panel Opciones queda como estaba
			if (destino === 'espera') { abrirPonerEnEspera(); return; }
			if (destino === 'esperas') { abrirEsperas(); return; }
			// v1.110.0 (pedido del usuario): Ingreso y Retiro en una ventana encima: al cerrarla se sigue donde estaba
			if (destino === 'ingreso' || destino === 'retiro') { abrirMovimiento(destino === 'ingreso' ? 'ingreso' : 'egreso'); return; }
			if (destino === 'creditos') {
				$('#lnkCreditos').tab('show');
			} else if (destino === 'cierre') {
				$('#lnkCierre').tab('show');
			}   // v1.109.0: el cuadro Ventas (pestaña #tabVentas) ya no está: lo reemplazan Pendientes SII, Reimprimir y Anular
			// Al volver a la venta queda a la vista el panel de cobro
			mostrarPanel('pago');
		});

		// ---------------- Opciones > Pendientes SII (v1.109.0; antes "Documentos emitidos") ----------------
		// Pedido del usuario: "ese recuadro es solo para documentos pendientes de envío ... boletas, facturas, notas de crédito".
		// Los de la Caja web que no tomaron folio, de cualquier día y caja (también las cerradas): verlos, reenviarlos (uno o
		// todos, preguntando si se imprimen) o anular el envío (la boleta o factura queda como comprobante interno).
		// Un pendiente no se reimprime: no tiene folio (se reimprime en Opciones > Reimprimir después de enviarlo).
		var docs = [], docActual = 0;
		function docPorId(id) { return $.grep(docs, function (d) { return d.id_venta === id; })[0]; }
		function abrirDocumentos() {
			$('#docBuscar').val('');
			verDocumento(0);
			$('#modalDocumentos').modal('show');
			cargarDocumentos();
		}
		function cargarDocumentos() {
			$('#tablaDocumentos tbody').html('<tr><td colspan="6" class="text-center text-muted">Cargando…</td></tr>');
			$('#docResumen').text('');
			get('documentosEmitidos', { pendientes: 1 }).done(function (r) {
				docs = r.documentos || [];
				dteTotal = docs.length;   // el indicador queda igual a lo que se ve
				$('#dteBadgeDocumentos, #dteBadgeSel, #dteBadgeMesas').text(dteTotal).prop('hidden', !dteTotal);
				if (docActual && !docPorId(docActual)) verDocumento(0);
				renderDocumentos();
			}).fail(function () {
				$('#tablaDocumentos tbody').html('<tr><td colspan="6" class="text-center text-danger">No se pudieron cargar los documentos</td></tr>');
			});
		}
		function docsReenviables() { return $.grep(docs, function (d) { return d.reenviable; }); }
		function renderDocumentos() {
			var texto = $.trim($('#docBuscar').val()).toLowerCase();
			var lista = $.grep(docs, function (d) {
				return !texto || String(d.nombre_cliente || '').toLowerCase().indexOf(texto) >= 0
					|| String(d.nombre_tdocumento || '').toLowerCase().indexOf(texto) >= 0 || String(d.id_caja).indexOf(texto) >= 0;
			});
			var nReenviar = docsReenviables().length;
			$('#docReenviarTodosN').text(nReenviar);
			$('#docReenviarTodos').toggle(nReenviar >= 2);
			$('#docResumen').text(lista.length + (lista.length === 1 ? ' pendiente' : ' pendientes') + (texto ? ' de ' + docs.length : ''));
			var $t = $('#tablaDocumentos tbody').empty();
			if (!lista.length) {
				$t.append('<tr><td colspan="6" class="text-center text-muted">' + (docs.length ? 'Ningún documento coincide con la búsqueda'
					: '<i class="fa fa-check-circle text-success"></i> No hay documentos pendientes de envío al SII') + '</td></tr>');
				return;
			}
			$.each(lista, function (i, d) {
				var acciones = d.reenviable
					? '<button type="button" class="btn btn-xs btn-info doc-reenviar" title="Lo manda al SII otra vez para que tome su folio"><i class="fa fa-refresh"></i> Reenviar</button>'
						+ (d.anulable_envio
							? '<button type="button" class="btn btn-xs btn-warning doc-anular-envio" title="La venta queda como comprobante interno y no se envía al SII"><i class="fa fa-ban"></i> Anular envío</button>'
							: '<button type="button" class="btn btn-xs btn-warning" disabled title="Una nota de crédito electrónica anula un documento que el SII ya conoce: debe enviarse"><i class="fa fa-ban"></i> Anular envío</button>')
						// v1.107.0: rechazada por número interno repetido (otro sistema usó ese número en el terminal)
						+ (d.renumerable ? '<button type="button" class="btn btn-xs btn-default doc-renumerar" title="Le da un número interno nuevo y la reenvía al SII"><i class="fa fa-sort-numeric-asc"></i> Renumerar</button>' : '')
						+ '<button type="button" class="btn btn-xs btn-default doc-envios" title="Ver envíos al SII (lo que respondió el proveedor)"><i class="fa fa-history"></i></button>'
					: '<span class="doc-no">Lo emitió el POS: se reenvía allá</span>';
				$t.append('<tr class="doc-fila' + (d.id_venta === docActual ? ' activo' : '') + '" data-id="' + d.id_venta + '">'
					+ '<td style="white-space:nowrap">' + esc(d.hora) + '</td>'
					+ '<td>' + esc(d.nombre_tdocumento) + ' <span class="label label-warning" title="' + esc(d.motivo_dte || 'No tomó folio') + '">Pendiente SII</span>'
					+ (d.motivo_dte ? '<small class="dte-motivo">' + esc(d.motivo_dte) + '</small>' : '') + '</td>'
					+ '<td style="white-space:nowrap">N° ' + esc(d.id_caja) + '</td><td>' + esc(d.nombre_cliente) + '</td>'
					+ '<td class="caja-num">' + fmt(d.total) + '</td>'
					+ '<td class="text-center doc-acciones">' + acciones + '</td></tr>');
			});
		}
		function verDocumento(id) {
			docActual = id;
			$('#tablaDocumentos tbody tr.doc-fila').each(function () { $(this).toggleClass('activo', Number($(this).data('id')) === id); });
			$('#docVistaVacia').toggle(!id);
			$('#docFrame').toggle(!!id).attr('src', id ? base + 'ticket/' + id : 'about:blank');
		}
		function refrescarDocumentosYVentas() { cargarDocumentos(); cargarDteResumen(); if ($('#tabVentas').hasClass('active')) cargarVentas(); }
		$('#docBuscar').on('input', renderDocumentos);
		$('#tablaDocumentos').on('click', 'tr.doc-fila', function (e) {
			var id = Number($(this).data('id')), d = docPorId(id), $b = $(e.target).closest('button');
			if ($b.hasClass('doc-reenviar')) {
				preguntarReenvio(1, esc(d.nombre_tdocumento) + ' de ' + fmt(d.total) + (d.nombre_cliente ? ' · ' + esc(d.nombre_cliente) : ''), function (imprimir) {
					reenviarDocumento(id, $b, refrescarDocumentosYVentas, imprimir);
				});
				return;
			}
			if ($b.hasClass('doc-anular-envio')) { anularEnvioDte(d, refrescarDocumentosYVentas); return; }
			if ($b.hasClass('doc-renumerar')) { renumerarDocumento(id, $b, refrescarDocumentosYVentas); return; }
			if ($b.hasClass('doc-envios')) { verEnviosDte(id, refrescarDocumentosYVentas); return; }
			if ($b.length) return;
			verDocumento(id);
		});
		// "Reenviar todos": los de la lista que se pueden reenviar desde aquí, uno tras otro
		$('#docReenviarTodos').on('click', function () {
			var lista = $.map(docsReenviables(), function (d) { return { id_venta: d.id_venta, documento: d.nombre_tdocumento, hora: d.hora }; });
			if (!lista.length) return;
			preguntarReenvio(lista.length, 'Se envían uno tras otro. Los que el SII acepte toman su folio; los demás siguen pendientes.', function (imprimir) {
				reenviarLista(lista, imprimir, $('#docReenviarTodos'), refrescarDocumentosYVentas);
			});
		});
		$('#modalDocumentos').on('hidden.bs.modal', function () { verDocumento(0); });

		// ---------------- Opciones > Reimprimir (v1.109.0) ----------------
		// Pedido del usuario: "solo para reimprimir ... todos los documentos realizados en la caja, solo en la caja, no cuentas
		// cajas pasadas". Los documentos de la caja abierta (boletas, facturas, comprobantes, notas de crédito), con la misma
		// vista que Pendientes SII. Un pendiente de envío al SII no se reimprime hasta enviarlo desde Pendientes SII.
		// v1.109.1: con el check "Mostrar también cajas anteriores", los de todas las cajas (el servidor busca y trae hasta 300)
		var reiVentas = [], reiActual = 0, reiTimer = null, reiPedido = null;
		function reiPorId(id) { return $.grep(reiVentas, function (v) { return Number(v.id_venta) === id; })[0]; }
		function reiBloqueo(v) {
			if (!v) return '';
			if (v.pendiente_dte) return 'Pendiente de envío al SII: envíalo primero en Opciones > Pendientes SII y después se reimprime con su folio.';
			if (v.anulada) return 'La venta está anulada: no se reimprime.';
			return '';
		}
		function abrirReimprimir() {
			$('#reiBuscar').val('');
			$('#reiAnteriores').prop('checked', false);
			verReimprimir(0);
			$('#modalReimprimir').modal('show');
			cargarReimprimir();
		}
		function cargarReimprimir() {
			var anteriores = $('#reiAnteriores').is(':checked');
			$('#reiColFecha').text(anteriores ? 'Fecha' : 'Hora');
			$('#tablaReimprimir tbody').html('<tr><td colspan="6" class="text-center text-muted">Cargando…</td></tr>');
			$('#reiResumen').text('');
			if (reiPedido) reiPedido.abort();
			reiPedido = $.ajax({ url: base + 'documentosReimprimir', dataType: 'json', cache: false,
				data: { anteriores: anteriores ? 1 : 0, buscar: anteriores ? $.trim($('#reiBuscar').val()) : '' } }).done(function (r) {
				reiVentas = r.documentos || [];
				if (reiActual && !reiPorId(reiActual)) verReimprimir(0);
				renderReimprimir();
			}).fail(function (xhr, estado) {
				if (estado === 'abort') return;
				$('#tablaReimprimir tbody').html('<tr><td colspan="6" class="text-center text-danger">No se pudieron cargar los documentos</td></tr>');
			}).always(function () { reiPedido = null; });
		}
		function renderReimprimir() {
			var anteriores = $('#reiAnteriores').is(':checked');
			var texto = anteriores ? '' : $.trim($('#reiBuscar').val()).toLowerCase();   // con cajas anteriores busca el servidor
			var lista = $.grep(reiVentas, function (v) {
				return !texto || String(v.folio).indexOf(texto) >= 0 || String(v.nombre_cliente || '').toLowerCase().indexOf(texto) >= 0
					|| String(v.nombre_tdocumento || '').toLowerCase().indexOf(texto) >= 0;
			});
			$('#reiResumen').text(lista.length + (lista.length === 1 ? ' documento' : ' documentos') + (texto ? ' de ' + reiVentas.length : '')
				+ (anteriores && lista.length >= 300 ? ' (los 300 más nuevos: busca para ver otros)' : ''));
			var $t = $('#tablaReimprimir tbody').empty();
			if (!lista.length) {
				$t.append('<tr><td colspan="6" class="text-center text-muted">' + (reiVentas.length || $.trim($('#reiBuscar').val()) ? 'Ningún documento coincide con la búsqueda'
					: anteriores ? 'No hay documentos' : 'Aún no hay documentos en esta caja. Marca «Mostrar también cajas anteriores» para ver otros.') + '</td></tr>');
				return;
			}
			$.each(lista, function (i, v) {
				var bloqueo = reiBloqueo(v);
				$t.append('<tr class="rei-fila' + (Number(v.id_venta) === reiActual ? ' activo' : '') + (v.anulada ? ' anulada' : '') + '" data-id="' + v.id_venta + '">'
					+ '<td style="white-space:nowrap">' + esc(v.fecha) + (v.otra_caja ? '<br><small class="text-muted">Caja N° ' + esc(v.id_caja) + '</small>' : '') + '</td>'
					+ '<td>' + esc(v.nombre_tdocumento) + (v.cortesia ? ' <span class="label label-warning">Cortesía</span>' : '')
					+ (v.anulada ? ' <span class="label label-danger">Anulada</span>' : '')
					+ (v.pendiente_dte ? ' <span class="label label-warning" title="' + esc(v.motivo_dte || 'No tomó folio') + '">Pendiente SII</span>' : '')
					+ (v.es_nc && v.referencia ? '<br><small class="text-muted">Ref. ' + esc(v.referencia) + '</small>' : '') + '</td>'
					+ '<td>' + (v.pendiente_dte ? '—' : esc(v.folio)) + '</td><td>' + esc(v.nombre_cliente) + '</td>'
					+ '<td class="caja-num">' + fmt(v.total) + '</td>'
					+ '<td class="text-center doc-acciones"><button type="button" class="btn btn-xs btn-default rei-imprimir" title="' + esc(bloqueo || 'Reimprimir') + '"'
					+ (bloqueo ? ' disabled' : '') + '><i class="fa fa-print"></i> Reimprimir</button></td></tr>');
			});
		}
		function verReimprimir(id) {
			reiActual = id;
			$('#tablaReimprimir tbody tr.rei-fila').each(function () { $(this).toggleClass('activo', Number($(this).data('id')) === id); });
			$('#reiVistaVacia').toggle(!id);
			$('#reiFrame').toggle(!!id).attr('src', id ? base + 'ticket/' + id : 'about:blank');
			$('#reiVistaAcciones').toggle(!!id);
			var bloqueo = reiBloqueo(reiPorId(id));
			$('#reiAviso').toggle(!!(id && bloqueo)).text(bloqueo);
			$('#reiPdf').attr('href', id ? base + 'pdf/' + id : '#');
			$('#reiReimprimir').prop('disabled', !!bloqueo);
		}
		function reimprimirDocumento(id, $b) {
			if (!id || reiBloqueo(reiPorId(id))) return;
			$b.prop('disabled', true);
			var listo = bloquearImpresion('Imprimiendo documento…');
			imprimirTicket(id, function () { $b.prop('disabled', false); listo(); });
		}
		$('#reiAnteriores').on('change', function () { verReimprimir(0); cargarReimprimir(); });
		$('#reiBuscar').on('input', function () {
			if (!$('#reiAnteriores').is(':checked')) { renderReimprimir(); return; }
			clearTimeout(reiTimer);
			reiTimer = setTimeout(cargarReimprimir, 400);
		});
		$('#tablaReimprimir').on('click', 'tr.rei-fila', function (e) {
			var id = Number($(this).data('id'));
			if ($(e.target).closest('.rei-imprimir').length) { reimprimirDocumento(id, $(e.target).closest('.rei-imprimir')); return; }
			verReimprimir(id);
		});
		$('#reiReimprimir').on('click', function () { reimprimirDocumento(reiActual, $(this)); });
		$('#modalReimprimir').on('hidden.bs.modal', function () { verReimprimir(0); });

		// ---------------- panel Favoritos ----------------
		// Productos con «Favorito En Caja» en la Carta (catalogo.productos[].favorito), con el precio de la lista elegida.
		// Un clic agrega igual que el buscador (elegir). «Fijar»: se queda en Favoritos; si no, vuelve a Pagar.
		// Filtro por familia y vista íconos / lista; Fijar y la vista se recuerdan en este computador.
		var CLAVE_FAV_FIJAR = 'cajaWeb.favoritosFijar', CLAVE_FAV_VISTA = 'cajaWeb.favoritosVista';
		var favVista = 'iconos';
		var escAttr = window.escHtml || esc;   // escHtml (menuFooter) también escapa comillas: va en atributos
		try {
			favVista = localStorage.getItem(CLAVE_FAV_VISTA) === 'lista' ? 'lista' : 'iconos';
			$('#favFijar').prop('checked', localStorage.getItem(CLAVE_FAV_FIJAR) === '1');
		} catch (e) {}
		function favoritosVisible() { return $('#panelFavoritos').hasClass('activo'); }
		function favEstado(icono, titulo, texto) {
			return '<div class="fav-estado"><i class="fa ' + icono + ' fav-estado-icono" aria-hidden="true"></i>'
				+ '<div class="fav-estado-titulo">' + titulo + '</div>' + (texto ? '<div class="fav-estado-texto">' + texto + '</div>' : '') + '</div>';
		}
		function renderFavoritos() {
			var $l = $('#favLista');
			if (!catalogo) {
				$('#favResumen').text('');
				$('#favToolbar').prop('hidden', true);
				$l.html(favEstado('fa-refresh', 'Cargando productos…', ''));
				return;
			}
			var favs = $.grep(catalogo.productos, function (p) { return p.favorito; });
			var lista = $.trim($('#cboLista option:selected').text());
			$('#favResumen').text(favs.length + (favs.length === 1 ? ' producto' : ' productos') + (lista ? ' · Lista ' + lista : ''));
			$('#favToolbar').prop('hidden', !favs.length);
			if (!favs.length) {
				$l.html(favEstado('fa-star-o', 'Aún no hay productos favoritos',
					'Marca la opción Favorito En Caja (y Venta a público) en la ficha del producto, o la casilla Favorito en la Caja de una promo (Carta > Promos o Promos Sushi), para verlo aquí.'));
				return;
			}
			// v1.32.1 (pedido del usuario): una sola lista con TODAS las familias y, debajo de cada una, sus subfamilias,
			// con cuántos favoritos tiene cada una. Valor "f:ID" (familia) o "s:ID" (subfamilia).
			var $f = $('#favFamilia'), antes = $f.val() || '0', porFam = {}, porSub = {};
			$.each(favs, function (i, p) { porFam[p.id_familia] = (porFam[p.id_familia] || 0) + 1; if (p.id_subfamilia) porSub[p.id_subfamilia] = (porSub[p.id_subfamilia] || 0) + 1; });
			var opciones = '<option value="0">Todas las familias (' + favs.length + ')</option>';
			$.each(catalogo.familias, function (i, f) {
				var id = Number(f.id_familia);
				var subs = $.grep(catalogo.subfamilias || [], function (sf) { return sf.id_familia === id; });
				if (!porFam[id] && !subs.length) return;
				opciones += '<option value="f:' + id + '">' + esc(f.nombre_familia) + ' (' + (porFam[id] || 0) + ')</option>';
				$.each(subs, function (j, sf) {
					opciones += '<option value="s:' + sf.id_subfamilia + '">\u00a0\u00a0\u00a0└ ' + esc(sf.nombre) + ' (' + (porSub[sf.id_subfamilia] || 0) + ')</option>';
				});
			});
			$f.html(opciones).val(antes);
			if ($f.val() === null) $f.val('0');
			var filtro = String($f.val()), elegida = filtro.indexOf('f:') === 0 ? Number(filtro.slice(2)) : 0, subElegida = filtro.indexOf('s:') === 0 ? Number(filtro.slice(2)) : 0;
			$('#favSubfamilia').prop('hidden', true);
			$('.fav-vista-btn').each(function () {
				var on = $(this).data('fav-vista') === favVista;
				$(this).toggleClass('is-activo', on).attr('aria-pressed', on ? 'true' : 'false');
			});
			var enVenta = {};
			$.each(carro, function (i, l) { enVenta[l.id_producto] = (enVenta[l.id_producto] || 0) + l.cantidad; });
			var html = '';
			$.each(favs, function (i, p) {
				if (elegida && p.id_familia !== elegida) return;
				if (subElegida && p.id_subfamilia !== subElegida) return;   // v1.30.3
				var n = enVenta[p.id_producto] || 0;
				var img = p.imagen
					? '<img src="' + escAttr(p.imagen) + '" alt="" loading="lazy">'
					: '<span class="fav-img-ph">' + esc((p.nombre || '?').charAt(0)) + '</span>';
				html += '<button type="button" class="fav-item' + (n ? ' en-venta' : '') + '" data-id="' + p.id_producto + '" title="' + escAttr(p.nombre) + '">'
					+ (n ? '<span class="fav-cant">' + (esFraccion(p.id_producto) ? fmtCant(n) : n) + '</span>' : '')
					+ '<span class="fav-img">' + img + '</span>'
					+ '<span class="fav-nombre">' + esc(p.nombre) + '</span>'
					+ '<span class="fav-pie"><span class="fav-precio">' + fmt(p.precio) + '</span>'
					+ (tieneOpciones(p.id_producto) ? '<span class="fav-opciones">+ opciones</span>' : '') + '</span>'
					+ '<span class="fav-ok" aria-hidden="true"><i class="fa fa-check"></i></span></button>';
			});
			$l.html('<div class="fav-grid' + (favVista === 'lista' ? ' fav-grid--lista' : '') + '">'
				+ (html || favEstado('fa-filter', subElegida ? 'Sin favoritos en esta subfamilia' : 'Sin favoritos en esta familia', '')) + '</div>');
		}
		$('#favLista').on('click', '.fav-item', function () {
			var id = Number($(this).data('id'));
			if (tieneOpciones(id)) { elegir(id); return; }   // abre sus opciones; al confirmar se agrega
			elegir(id);   // agregar() -> renderCarro() vuelve a dibujar el panel con la cantidad nueva
			if (!$('#favFijar').prop('checked')) { mostrarPanel('pago'); return; }
			var $item = $('#favLista .fav-item[data-id="' + id + '"]').removeClass('is-agregado');
			if ($item.length) { $item[0].offsetWidth; $item.addClass('is-agregado'); }   // reinicia la animación
		});
		$('#favFijar').on('change', function () {
			try { localStorage.setItem(CLAVE_FAV_FIJAR, this.checked ? '1' : '0'); } catch (e) {}
		});
		$('#favFamilia, #favSubfamilia').on('change', renderFavoritos);
		$('.fav-vista-btn').on('click', function () {
			favVista = $(this).data('fav-vista') === 'lista' ? 'lista' : 'iconos';
			try { localStorage.setItem(CLAVE_FAV_VISTA, favVista); } catch (e) {}
			renderFavoritos();
		});
		// Actualizar: vuelve a pedir el catálogo de la lista actual (favoritos marcados en la Carta y precios)
		$('#btnFavRecargar').on('click', function () {
			var $b = $(this).prop('disabled', true).addClass('is-cargando');
			cargarCatalogo(listaActual || 0).always(function () { $b.prop('disabled', false).removeClass('is-cargando'); });
		});
		$('#barraMovil').on('click', function () {
			var carroVisible = document.getElementById('cajaCarro');
			carroVisible.focus({ preventScroll: true });
			carroVisible.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
		});
		$('[data-tipo-desc]').on('click', function () {
			tipoDesc = $(this).data('tipo-desc');
			$('[data-tipo-desc]').removeClass('active');
			$(this).addClass('active');
			renderCarro();
		});

		/**
		 * v1.108.4 (pedido del usuario: "tengo comprobante interno como documento por defecto, pero si hago una venta con boleta
		 * o factura no vuelve al comprobante"): deja elegido el documento por defecto de Configuraciones, igual que al abrir la
		 * Caja (04_estado_catalogo): si no está disponible, el primero habilitado. Sin disparar change: no avisa "requiere
		 * cliente" en una venta vacía. Una mesa o venta guardada que vuelve trae su propio documento (restaurarVentaDirecta).
		 */
		function documentoPorDefecto() {
			if (!catalogo || !catalogo.documentos) return;
			var disponibles = $.grep(catalogo.documentos, function (d) { return d.habilitado; });
			var def = catalogo.config ? Number(catalogo.config.id_tdocumento_defecto) : 0;
			var d = $.grep(disponibles, function (x) { return x.id_tdocumento === def; })[0] || disponibles[0];
			if (d) $('#cboDocumento').val(d.id_tdocumento);
		}

		function limpiarVenta() {
			var eraMesa = !!mesa;
			totemSoltar();   // 05-12-2026: si vuelve la venta directa guardada, vuelve con su pedido del tótem (restaurarVentaDirecta)
			// 19-11-2026 (auditoría): venta nueva = token de cobro nuevo (antes quedaba el de un cobro que sí se registró pero
			// cuya respuesta no llegó, y todas las ventas siguientes daban "Este cobro ya se registró" hasta recargar)
			tokenCobro = null;
			carro = [];
			mesa = null;
			cobroParcial = null;
			dcCobro = null;
			actualizarModoMesa();
			cliente = null;
			datosFactura = null;
			ponerTxtCliente('');
			$('#txtDescuento').val(0);
			$('#txtObservacion').val('');
			$('#txtRetira').val('');
			$('#buscarProducto').val('');
			cerrarResultados();
			documentoPorDefecto();   // v1.108.4: después de vender con boleta o factura, vuelve al documento por defecto
			renderCarro();
			if (eraMesa) {
				// La mesa se trabajaba en su drawer: se cierra y vuelve la venta directa que había quedado guardada
				cerrarDrawerMesa();
				if (restaurarVentaDirecta()) return;
			}
			// La lista de una mesa no pasa a la venta directa: se vuelve a la pública
			var publica = catalogo && catalogo.config ? Number(catalogo.config.id_lprecio_publico) : 0;
			if (eraMesa && publica && listaActual && listaActual !== publica) cargarCatalogo(publica);
			$('#buscarProducto').focus();
		}

		$('#btnLimpiar').on('click', function () {
			if (mesa) { $('#btnSalirMesa').click(); return; }
			// 18-11-2026: cobrando un delivery guardado no se vacía (es lo pedido): se vuelve a la lista
			if (modoDelivery && modoDelivery.id) { $('#btnSalirDelivery').click(); return; }
			// 05-12-2026: un pedido del tótem no se vacía sin más: se anula con justificación (js/18_totem.php)
			if (totemCarga) { totemPedirAnular(); return; }
			if (!carro.length) return;
			swal({ title: '¿Vaciar la venta?', type: 'warning', showCancelButton: true, confirmButtonText: 'Sí, vaciar', cancelButtonText: 'No' },
				function (ok) {
					if (!ok) return;
					// Auditoría de caja: venta directa vaciada con sus productos
					auditar('venta_vaciada', { lineas: lineasParaGuardar(carro), monto: totales().total, cliente: cliente ? cliente.nombre_cliente : '' });
					limpiarVenta();
				});
		});

