		// ---------------- Opciones > Mercadería (v1.122.0) ----------------
		// Pedido del usuario: "que el cajero pueda realizar ingreso de mercancía, para cuando llega, para que no se le
		// descuadre el stock de los insumos; fácil de usar, que sume el stock que llegó y que dé la opción de imprimir un
		// comprobante". Se elige la bodega, se busca cada insumo (nombre o código de barras + Enter), se escribe lo que llegó
		// y se graba: el servidor lo graba como una entrada de bodega (Caja/grabarIngresoMercaderia). Después pregunta si se
		// imprime el comprobante (impresora de la caja; si no se puede, desde el navegador). Lógica del servidor en
		// models/Mingreso_mercaderia.php.
		var merc = { insumos: [], lineas: [], pedido: 0, ultimo: 0 };

		function mercSinTildes(s) {
			return String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
		}
		// Cantidad escrita como en Chile: coma decimal y punto de miles (1.500 = mil quinientos; 1,5 = uno y medio). Un
		// punto que no separa miles (1.5) también es decimal. '' o inválida = NaN.
		function mercNumero(v) {
			v = $.trim(String(v || '')).replace(/\s+/g, '');
			if (v === '') return NaN;
			if (v.indexOf(',') >= 0 || /^\d{1,3}(\.\d{3})+$/.test(v)) v = v.replace(/\./g, '').replace(',', '.');
			return /^\d*\.?\d+$/.test(v) || /^\d+\.$/.test(v) ? Number(v) : NaN;
		}
		function mercInsumo(id) { return $.grep(merc.insumos, function (i) { return i.id === id; })[0]; }
		// v1.122.2: unidad abreviada (KILOGRAMO = kg); el nombre completo queda en el título. La misma tabla está en
		// Mingreso_mercaderia::unidadCorta (comprobante).
		var MERC_UM = { KILOGRAMO: 'kg', KILOGRAMOS: 'kg', KILO: 'kg', KILOS: 'kg', KG: 'kg', GRAMO: 'g', GRAMOS: 'g', GR: 'g',
			LITRO: 'L', LITROS: 'L', LT: 'L', MILILITRO: 'ml', MILILITROS: 'ml', ML: 'ml', CC: 'cc', UNIDAD: 'un', UNIDADES: 'un', UN: 'un', UND: 'un' };
		function mercUnidadCorta(nombre) { var n = $.trim(nombre || ''); return MERC_UM[n.toUpperCase()] || n; }
		// Cantidad con su unidad: "15,5 kg"
		function mercCantUm(n, i) {
			var um = i && i.umedida ? mercUnidadCorta(i.umedida) : '';
			return '<span class="merc-num">' + fmtCant(n) + '</span>' + (um ? ' <span class="merc-um" title="' + esc(i.umedida) + '">' + esc(um) + '</span>' : '');
		}

		function abrirMercaderia() {
			merc.lineas = [];
			$('#mercNota').val('');
			pintarMercLineas();
			$('#modalMercaderia').modal('show');
			cargarMercaderia(0);
		}
		// La ventana termina de abrirse ~0,3 s después: si ya se anotó un insumo (un lector de códigos es rápido), el cursor
		// queda donde está
		$('#modalMercaderia').on('shown.bs.modal', function () { if (!merc.lineas.length) mercFocoInsumo(); });

		// Bodegas, insumos con el stock de la bodega e ingresos del turno. idBodega 0 = la de la caja.
		function cargarMercaderia(idBodega) {
			var pedido = ++merc.pedido;
			mercLlenarCombo(null, 'Cargando insumos…');
			return get('ingresoMercaderia', { id_bodega: idBodega || 0 }).done(function (r) {
				if (pedido !== merc.pedido) return;
				merc.insumos = r.insumos || [];
				var $b = $('#mercBodega').empty();
				$.each(r.bodegas || [], function (i, b) { $b.append($('<option>').val(b.id).text(b.nombre)); });
				$b.val(r.id_bodega);
				// Las líneas ya anotadas quedan; se actualiza su stock con el de la bodega nueva
				merc.lineas = $.grep(merc.lineas, function (l) { return !!mercInsumo(l.id); });
				pintarMercLineas();
				pintarMercIngresos(r.ingresos || []);
				var hay = r.bodegas && r.bodegas.length;
				mercLlenarCombo(hay ? merc.insumos : null, hay ? 'Elige o busca el insumo (nombre o código)' : 'No hay bodegas para esta caja');
				if ($('#modalMercaderia').hasClass('in') && !merc.lineas.length) mercFocoInsumo();
			}).fail(function () {
				if (pedido === merc.pedido) mercLlenarCombo(null, 'No se pudieron cargar los insumos: cierra y vuelve a abrir');
			});
		}
		$('#mercBodega').on('change', function () { cargarMercaderia(Number($(this).val())); });

		// ---- Insumo: combo con buscador y botón verde ----
		// v1.122.3 (pedido del usuario: "ese buscador en el select y el botón, para buscar insumos más rápido"): como en
		// Recetas y Traspaso de bodega. El combo (select2) busca por nombre o código mientras se escribe (el lector de código
		// de barras escribe el código y Enter lo elige); el botón verde abre "Buscar insumo" (recetas/buscadorInsumos.php)
		// con tarjetas, familias y buscador. Al elegir, el insumo pasa a la tabla y el cursor a "Llegó".
		var $mercInsumo = $('#mercInsumo');
		function mercOpcion(o) {
			var i = mercInsumo(Number(o.id));
			if (!i) return esc(o.text);
			return '<div class="merc-op"><span class="merc-op-nom">' + esc(i.nombre) + (i.cbarra ? '<small>' + esc(i.cbarra) + '</small>' : '') + '</span>'
				+ '<span class="merc-op-stock">Stock ' + mercCantUm(i.stock, i) + '</span></div>';
		}
		$mercInsumo.select2({
			width: '100%', dropdownCssClass: 'merc-drop', formatResult: mercOpcion,
			formatNoMatches: function () { return 'No hay insumos con ese nombre o código'; }
		}).on('change', function () {
			var id = Number($(this).val());
			if (!id) return;
			$mercInsumo.select2('val', '0');
			agregarMercInsumo(id);
		});
		// Opciones del combo. Los atributos los lee el buscador de insumos (recetas/buscadorInsumos.php). null = sin insumos.
		function mercLlenarCombo(lista, texto) {
			var html = '<option value="0">' + esc(texto) + '</option>';
			$.each(lista || [], function (n, i) {
				html += '<option value="' + i.id + '" nombreInsumo="' + esc(i.nombre) + '" cbarra="' + esc(i.cbarra) + '" grupo="' + esc(i.grupo)
					+ '" umedida="' + esc(i.umedida) + '">' + esc(i.nombre) + (i.cbarra ? ' (' + esc(i.cbarra) + ')' : '') + '</option>';
			});
			$mercInsumo.html(html).select2('val', '0').select2('enable', !!lista);
			$('#mercBtnBuscar').prop('disabled', !lista);
		}
		function mercFocoInsumo() { $mercInsumo.select2('focus'); }
		$('#mercBtnBuscar').on('click', function () {
			if (window.abrirBuscadorInsumos) abrirBuscadorInsumos('#mercInsumo', false, this);
		});
		// Al cerrar "Buscar insumo" el cursor vuelve a la cantidad del insumo elegido, y la ventana de Mercadería sigue
		// pudiendo desplazarse (Bootstrap le quita la clase al body al cerrar la de encima)
		$('#ModalBuscarInsumo').on('hidden.bs.modal', function () {
			if (!$('#modalMercaderia').hasClass('in')) return;
			$('body').addClass('modal-open');
			if (merc.ultimo) $('#tablaMercaderia .merc-cant[data-id="' + merc.ultimo + '"]').focus().select();
		});

		// Agrega el insumo (si ya está, va a su cantidad) y deja el cursor en "Llegó"
		function agregarMercInsumo(id) {
			if (!mercInsumo(id)) return;
			if (!$.grep(merc.lineas, function (l) { return l.id === id; }).length) merc.lineas.push({ id: id, cantidad: '' });
			merc.ultimo = id;
			pintarMercLineas();
			$('#tablaMercaderia .merc-cant[data-id="' + id + '"]').focus().select();
		}

		function pintarMercLineas() {
			var $t = $('#tablaMercaderia tbody').empty();
			if (!merc.lineas.length) {
				$t.append('<tr class="merc-vacio"><td colspan="5"><i class="fa fa-truck"></i><b>Todavía no hay insumos</b>'
					+ '<span>Elígelos arriba en el combo (escribe el nombre o el código) o con el botón verde.</span></td></tr>');
			}
			$.each(merc.lineas, function (n, l) {
				var i = mercInsumo(l.id), um = i.umedida ? mercUnidadCorta(i.umedida) : '';
				$t.append('<tr data-id="' + i.id + '">'
					+ '<td class="merc-col-ins"><b>' + esc(i.nombre) + '</b>' + (i.cbarra ? '<small>Cód. ' + esc(i.cbarra) + '</small>' : '') + '</td>'
					+ '<td class="merc-col-num">' + mercCantUm(i.stock, i) + '</td>'
					+ '<td class="merc-col-cant"><label class="merc-cant-caja"' + (i.umedida ? ' title="' + esc(i.umedida) + '"' : '') + '>'
					+ '<input type="text" inputmode="decimal" class="merc-cant" data-id="' + i.id + '" value="' + esc(l.cantidad) + '" placeholder="0" aria-label="Cantidad que llegó de ' + esc(i.nombre) + '">'
					+ (um ? '<span class="merc-cant-um">' + esc(um) + '</span>' : '') + '</label></td>'
					+ '<td class="merc-col-num merc-queda"></td>'
					+ '<td class="merc-col-quitar"><button type="button" class="merc-quitar" data-id="' + i.id + '" title="Quitar" aria-label="Quitar ' + esc(i.nombre) + '"><i class="fa fa-times"></i></button></td></tr>');
				pintarMercQueda(l);
			});
			$('#btnMercGrabar').prop('disabled', !merc.lineas.length);
		}
		function pintarMercQueda(l) {
			var i = mercInsumo(l.id), c = mercNumero(l.cantidad);
			$('#tablaMercaderia tr[data-id="' + l.id + '"] .merc-queda').html(c > 0 ? mercCantUm(i.stock + c, i) : '<span class="merc-sin">—</span>');
		}
		$('#tablaMercaderia')
			.on('input', '.merc-cant', function () {
				var id = Number($(this).data('id'));
				var l = $.grep(merc.lineas, function (x) { return x.id === id; })[0];
				if (!l) return;
				l.cantidad = $(this).val();
				$(this).removeClass('malo');
				pintarMercQueda(l);
			})
			.on('keydown', '.merc-cant', function (e) {
				if (e.key === 'Enter') { e.preventDefault(); $mercInsumo.select2('open'); }   // siguiente insumo: abre el combo para buscarlo
			})
			.on('click', '.merc-quitar', function () {
				var id = Number($(this).data('id'));
				merc.lineas = $.grep(merc.lineas, function (l) { return l.id !== id; });
				pintarMercLineas();
				mercFocoInsumo();
			});

		// ---- Grabar ----
		$('#btnMercGrabar').on('click', function () {
			if (!merc.lineas.length) { swal('Atención', 'Agrega al menos un insumo con la cantidad que llegó', 'warning'); return; }
			var malas = [], lineas = [];
			$.each(merc.lineas, function (n, l) {
				var c = mercNumero(l.cantidad);
				if (!(c > 0)) malas.push(l.id);
				else lineas.push({ id_insumo: l.id, cantidad: Math.round(c * 1000) / 1000 });
			});
			if (malas.length) {
				$.each(malas, function (n, id) { $('#tablaMercaderia .merc-cant[data-id="' + id + '"]').addClass('malo'); });
				swal('Falta la cantidad', 'Escribe cuánto llegó de cada insumo (mayor que 0), o quita los que no llegaron.', 'warning');
				return;
			}
			var bodega = $('#mercBodega option:selected').text();
			swal({
				title: '¿Grabar el ingreso?',
				text: lineas.length + (lineas.length === 1 ? ' insumo' : ' insumos') + ' a la bodega ' + bodega + '. El stock sube al grabar.',
				type: 'info', showCancelButton: true, confirmButtonText: 'Grabar', cancelButtonText: 'Revisar', closeOnConfirm: false, showLoaderOnConfirm: true
			}, function (ok) {
				if (!ok) return;
				var $b = $('#btnMercGrabar').prop('disabled', true);
				$.ajax({ url: base + 'grabarIngresoMercaderia', type: 'POST', dataType: 'json', timeout: 60000,
					data: { id_bodega: $('#mercBodega').val(), nota: $.trim($('#mercNota').val()), lineas: JSON.stringify(lineas) } })
					.done(function (r) {
						merc.lineas = [];
						$('#mercNota').val('');
						pintarMercLineas();
						cargarMercaderia(Number($('#mercBodega').val()));   // stock y lista de ingresos al día
						swal({
							title: 'Ingreso N° ' + r.id + ' grabado',
							text: 'El stock de ' + r.lineas + (r.lineas === 1 ? ' insumo' : ' insumos') + ' ya subió. ¿Imprimir el comprobante?',
							type: 'success', showCancelButton: true, confirmButtonText: 'Imprimir comprobante', cancelButtonText: 'No imprimir'
						}, function (imp) { if (imp) imprimirIngresoMerc(r.id); });
					})
					.fail(function (x) {
						if (x && x.status) { error(x); return; }
						// Sin respuesta (red o tiempo): pudo quedar grabado. Se revisa la lista antes de volver a grabar.
						swal('Sin respuesta del servidor', 'Revisa en «Ingresos de este turno» si el ingreso quedó grabado antes de volver a grabarlo.', 'warning');
						cargarMercaderia(Number($('#mercBodega').val()));
					})
					.always(function () { $b.prop('disabled', !merc.lineas.length); });
			});
		});

		// ---- Ingresos de este turno y comprobante ----
		// v1.123.0 (pedido del usuario): cada ingreso del turno en una tarjeta (N°, hora, bodega, insumos y nota); al tocarla
		// se abre su detalle encima (modalMercDetalle). El botón de la impresora sigue imprimiendo el comprobante.
		function pintarMercIngresos(lista) {
			var $l = $('#mercIngresos').empty();
			$('#mercIngresosTotal').text(lista.length ? lista.length + (lista.length === 1 ? ' ingreso' : ' ingresos') : '');
			$('.merc-lista-ayuda').toggle(lista.length > 0);
			if (!lista.length) { $l.append('<div class="merc-ing-vacio"><i class="fa fa-inbox"></i>Todavía no hay ingresos en este turno</div>'); return; }
			$.each(lista, function (n, e) {
				$l.append('<div class="merc-ing" role="listitem button" tabindex="0" data-id="' + e.id + '" title="Ver el detalle del ingreso N° ' + e.id + '">'
					+ '<div class="merc-ing-n">' + e.id + '</div>'
					+ '<div class="merc-ing-txt"><div class="merc-ing-arriba"><b>' + esc(e.solo_hora || e.hora) + '</b><span class="merc-ing-cant">'
					+ e.lineas + (e.lineas === 1 ? ' insumo' : ' insumos') + '</span></div>'
					+ '<div class="merc-ing-ins" title="' + esc(e.insumos || '') + '">' + esc(e.insumos || '') + '</div>'
					+ '<div class="merc-ing-nota" title="' + esc(e.bodega + (e.nota ? ' · ' + e.nota : '')) + '"><i class="fa fa-archive"></i>' + esc(e.bodega)
					+ (e.nota ? ' · <i class="fa fa-sticky-note-o"></i>' + esc(e.nota) : '') + '</div></div>'
					+ '<button type="button" class="btn btn-default merc-reimprimir" data-id="' + e.id + '" title="Imprimir comprobante" aria-label="Imprimir comprobante del ingreso N° ' + e.id + '"><i class="fa fa-print"></i></button>'
					+ '</div>');
			});
		}
		$('#mercIngresos').on('click', '.merc-reimprimir', function (ev) { ev.stopPropagation(); imprimirIngresoMerc(Number($(this).data('id'))); })
			.on('click', '.merc-ing', function () { verIngresoMerc(Number($(this).data('id'))); })
			.on('keydown', '.merc-ing', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); verIngresoMerc(Number($(this).data('id'))); } });

		// Detalle de un ingreso, en una ventana encima de Mercadería
		var mercDetalleId = 0;
		function verIngresoMerc(id) {
			mercDetalleId = id;
			$('#mercDetN').text(id);
			$('#mercDetDatos').empty();
			$('#mercDetLineas').html('<tr><td colspan="4" class="merc-det-cargando"><i class="fa fa-spinner fa-spin"></i> Cargando…</td></tr>');
			$('#modalMercDetalle').modal('show');
			get('detalleIngresoMercaderia', { id: id }).done(function (r) {
				if (mercDetalleId !== id) return;
				var c = r.ingreso, dato = function (t, v, ancho) {
					return '<div class="merc-det-dato' + (ancho ? ' merc-det-ancho' : '') + '"><small>' + t + '</small><span>' + esc(v) + '</span></div>';
				};
				$('#mercDetDatos').html(dato('Fecha', c.fecha) + dato('Bodega', c.bodega) + dato('Recibió', c.usuario || '—') + dato('Caja', 'N° ' + c.id_caja)
					+ (c.nota ? dato('Nota', c.nota, true) : ''));
				var um = function (l) { return ' <span class="merc-um">' + esc(l.um_corta || mercUnidadCorta(l.umedida)) + '</span>'; };
				$('#mercDetLineas').html($.map(c.detalle, function (l) {
					return '<tr><td><b title="' + esc(l.nombre) + '">' + esc(l.nombre) + '</b></td><td class="text-right">' + fmtCant(l.anterior) + um(l) + '</td>'
						+ '<td class="text-right merc-det-llego">+' + fmtCant(l.cantidad) + um(l) + '</td><td class="text-right"><b>' + fmtCant(l.nuevo) + um(l) + '</b></td></tr>';
				}).join(''));
			}).fail(function (x) {
				if (mercDetalleId !== id) return;
				$('#mercDetLineas').html('<tr><td colspan="4" class="merc-det-cargando text-danger">' + esc(error(x, 'No se pudo cargar el ingreso')) + '</td></tr>');
			});
		}
		$('#mercDetImprimir').on('click', function () { if (mercDetalleId) imprimirIngresoMerc(mercDetalleId); });
		// Encima de Mercadería: su fondo oscuro también va encima, y al cerrar Mercadería sigue pudiendo desplazarse
		$('#modalMercDetalle').on('show.bs.modal', function () {
			setTimeout(function () { $('.modal-backdrop').last().css('z-index', 1060); }, 0);
		}).on('hidden.bs.modal', function () {
			if ($('#modalMercaderia').hasClass('in')) $('body').addClass('modal-open');
		});

		// Comprobante a la impresora de la caja (por el agente de este equipo o el servidor); si no se puede, desde el navegador.
		// v1.122.2: con "diseño de la página" sale como imagen del comprobante (ingresoMercaderiaTicket), igual que el cierre;
		// si la imagen no se puede hacer, en texto (Ticket_impresion::ingresoMercaderia).
		function imprimirIngresoMerc(id) {
			var url = base + 'ingresoMercaderiaTicket/' + id;
			var prep = conImagen() ? prepararImagen(url) : null;
			$.ajax({ url: base + 'imprimirIngresoMercaderia', type: 'POST', dataType: 'json', data: { id: id, local: comprobanteLocal() } })
				.done(function (r) {
					if (prep && r && r.local && r.destino) {
						imprimirComoImagen(url, r.destino, 1, function () { return ImpresionLocal.imprimir(r.destino, r.operaciones || []); }, prep)
							.then(function (res) {
								toastr.success('Comprobante enviado a la impresora' + (res && res.impresora ? ' (' + res.impresora + ')' : ''), '', { timeOut: 2500 });
							}, function (e) {
								toastr.error(textoPlano(ImpresionLocal.mensaje(e)), 'Comprobante sin imprimir', { timeOut: 12000, closeButton: true });
							});
						return;
					}
					if (imprimirComprobanteLocal(r, 'Comprobante')) return;
					if (r.ok) { toastr.success('Comprobante enviado a la impresora', '', { timeOut: 2500 }); return; }
					if (r.detalle && !r.navegador) toastr.error('Comprobante: ' + r.detalle, '', { timeOut: 9000 });
					if (r.navegador) imprimir(url);
				})
				.fail(function (x) {
					if (x && x.status === 404) { error(x); return; }
					imprimir(url);
				});
		}
