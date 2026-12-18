		// ---------------- Opciones > Mercadería (v1.122.0) ----------------
		// Pedido del usuario: "que el cajero pueda realizar ingreso de mercancía, para cuando llega, para que no se le
		// descuadre el stock de los insumos; fácil de usar, que sume el stock que llegó y que dé la opción de imprimir un
		// comprobante". Se elige la bodega, se busca cada insumo (nombre o código de barras + Enter), se escribe lo que llegó
		// y se graba: el servidor lo graba como una entrada de bodega (Caja/grabarIngresoMercaderia). Después pregunta si se
		// imprime el comprobante (impresora de la caja; si no se puede, desde el navegador). Lógica del servidor en
		// models/Mingreso_mercaderia.php.
		var merc = { insumos: [], lineas: [], sugeridos: [], activo: -1, pedido: 0 };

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
			$('#mercBuscar, #mercNota').val('');
			cerrarMercLista();
			pintarMercLineas();
			$('#modalMercaderia').modal('show');
			cargarMercaderia(0);
		}
		// La ventana termina de abrirse ~0,3 s después: si ya se anotó un insumo (un lector de códigos es rápido), el cursor
		// queda donde está
		$('#modalMercaderia').on('shown.bs.modal', function () { if (!merc.lineas.length) $('#mercBuscar').focus(); });

		// Bodegas, insumos con el stock de la bodega e ingresos del turno. idBodega 0 = la de la caja.
		function cargarMercaderia(idBodega) {
			var pedido = ++merc.pedido;
			$('#mercBuscar').prop('disabled', true).attr('placeholder', 'Cargando insumos…');
			$('#mercBtnLista').prop('disabled', true);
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
				$('#mercBtnLista').prop('disabled', !r.bodegas || !r.bodegas.length);
				$('#mercBuscar').prop('disabled', !r.bodegas || !r.bodegas.length)
					.attr('placeholder', r.bodegas && r.bodegas.length ? 'Escribe el nombre o código de barras, o ábrela con ▾' : 'No hay bodegas para esta caja');
				if ($('#modalMercaderia').hasClass('in')) $('#mercBuscar').focus();
			}).fail(function () {
				if (pedido === merc.pedido) $('#mercBuscar').prop('disabled', true).attr('placeholder', 'No se pudieron cargar los insumos: cierra y vuelve a abrir');
			});
		}
		$('#mercBodega').on('change', function () { cargarMercaderia(Number($(this).val())); });

		// ---- Buscador: nombre (sin importar tildes ni mayúsculas) o código de barras exacto ----
		// v1.122.2 (pedido del usuario: "el buscador en el select y también el recuadro de búsqueda rápida"): funciona como
		// una lista desplegable con buscador. El botón ▾ (o un clic en el campo vacío) muestra todos los insumos; al escribir
		// se filtran; Enter o clic agrega el marcado.
		var MERC_MAX_LISTA = 300;   // la lista completa muestra hasta 300 (al escribir se encuentra cualquiera)
		function buscarMercInsumos(texto) {
			var t = mercSinTildes($.trim(texto));
			if (!t) return merc.insumos.slice(0, MERC_MAX_LISTA);
			var exacto = $.grep(merc.insumos, function (i) { return i.cbarra !== '' && mercSinTildes(i.cbarra) === t; });
			if (exacto.length) return exacto;
			var partes = t.split(/\s+/);
			var res = $.grep(merc.insumos, function (i) {
				var n = mercSinTildes(i.nombre + ' ' + i.cbarra);
				return $.grep(partes, function (p) { return n.indexOf(p) < 0; }).length === 0;
			});
			// Primero los que empiezan con lo escrito
			res.sort(function (a, b) {
				var ia = mercSinTildes(a.nombre).indexOf(partes[0]) === 0 ? 0 : 1, ib = mercSinTildes(b.nombre).indexOf(partes[0]) === 0 ? 0 : 1;
				return ia - ib;
			});
			return res.slice(0, 50);
		}
		function mercListaAbierta() { return !$('#mercSugerencias').prop('hidden'); }
		function cerrarMercLista() { $('#mercSugerencias').prop('hidden', true).empty(); merc.sugeridos = []; $('#mercCombo').removeClass('abierto'); }
		function pintarMercSugerencias() {
			var $s = $('#mercSugerencias').empty();
			var texto = $.trim($('#mercBuscar').val());
			merc.sugeridos = buscarMercInsumos(texto);
			if (merc.activo >= merc.sugeridos.length) merc.activo = merc.sugeridos.length - 1;
			if (!merc.sugeridos.length) {
				$s.append('<li class="vacia">' + (texto ? 'No hay insumos con «' + esc(texto) + '»' : 'No hay insumos') + '</li>');
			}
			var anotados = {};
			$.each(merc.lineas, function (n, l) { anotados[l.id] = true; });
			$.each(merc.sugeridos, function (n, i) {
				$s.append($('<li>').attr('data-id', i.id).toggleClass('activa', n === merc.activo).toggleClass('anotado', !!anotados[i.id])
					.html('<span class="merc-sug-nom">' + (anotados[i.id] ? '<i class="fa fa-check" title="Ya está en la lista"></i> ' : '') + esc(i.nombre)
						+ (i.cbarra ? ' <small class="merc-sug-cod">' + esc(i.cbarra) + '</small>' : '') + '</span>'
						+ '<small class="merc-sug-stock">Stock ' + mercCantUm(i.stock, i) + '</small>'));
			});
			if (!texto && merc.insumos.length > MERC_MAX_LISTA) {
				$s.append('<li class="vacia">Se ven ' + MERC_MAX_LISTA + ' de ' + merc.insumos.length + ' insumos: escribe para encontrar los demás</li>');
			}
			$s.prop('hidden', false);
			$('#mercCombo').addClass('abierto');
		}
		function abrirMercLista() {
			if ($('#mercBuscar').prop('disabled')) return;
			merc.activo = 0;
			pintarMercSugerencias();
		}
		$('#mercBuscar').on('input', function () { merc.activo = 0; if ($.trim($(this).val())) pintarMercSugerencias(); else cerrarMercLista(); })
			.on('click', function () { if (!mercListaAbierta()) abrirMercLista(); })
			.on('keydown', function (e) {
				if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
					e.preventDefault();
					if (!mercListaAbierta()) { abrirMercLista(); return; }
					if (!merc.sugeridos.length) return;
					merc.activo = (merc.activo + (e.key === 'ArrowDown' ? 1 : -1) + merc.sugeridos.length) % merc.sugeridos.length;
					$('#mercSugerencias li[data-id]').removeClass('activa').eq(merc.activo).addClass('activa');
					var $a = $('#mercSugerencias li.activa')[0];
					if ($a && $a.scrollIntoView) $a.scrollIntoView({ block: 'nearest' });
				} else if (e.key === 'Enter') {
					e.preventDefault();
					var i = merc.sugeridos[Math.max(0, merc.activo)];
					if (i && mercListaAbierta()) agregarMercInsumo(i.id);
				} else if (e.key === 'Escape' && mercListaAbierta()) {
					e.preventDefault();
					e.stopPropagation();   // cierra la lista, no la ventana
					cerrarMercLista();
				}
			})
			.on('blur', function () { setTimeout(function () { if (!$('#mercBuscar').is(':focus')) cerrarMercLista(); }, 150); });
		// Botón ▾: abre o cierra la lista completa sin perder el cursor del buscador
		$('#mercBtnLista').on('mousedown', function (e) { e.preventDefault(); })
			.on('click', function () {
				if (mercListaAbierta()) cerrarMercLista(); else { abrirMercLista(); }
				$('#mercBuscar').focus();
			});
		$('#mercSugerencias').on('mousedown', 'li[data-id]', function (e) {
			e.preventDefault();   // sin perder el foco del buscador antes del clic
			agregarMercInsumo(Number($(this).data('id')));
		});

		// Agrega el insumo (si ya está, va a su cantidad) y deja el cursor en "Llegó"
		function agregarMercInsumo(id) {
			if (!mercInsumo(id)) return;
			if (!$.grep(merc.lineas, function (l) { return l.id === id; }).length) merc.lineas.push({ id: id, cantidad: '' });
			$('#mercBuscar').val('');
			cerrarMercLista();
			pintarMercLineas();
			$('#tablaMercaderia .merc-cant[data-id="' + id + '"]').focus().select();
		}

		function pintarMercLineas() {
			var $t = $('#tablaMercaderia tbody').empty();
			if (!merc.lineas.length) {
				$t.append('<tr class="merc-vacio"><td colspan="5"><i class="fa fa-truck"></i><b>Todavía no hay insumos</b>'
					+ '<span>Búscalos arriba por nombre o código de barras (o ábrelos con ▾) y presiona Enter.</span></td></tr>');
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
				if (e.key === 'Enter') { e.preventDefault(); $('#mercBuscar').focus(); }   // siguiente insumo
			})
			.on('click', '.merc-quitar', function () {
				var id = Number($(this).data('id'));
				merc.lineas = $.grep(merc.lineas, function (l) { return l.id !== id; });
				pintarMercLineas();
				$('#mercBuscar').focus();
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
		function pintarMercIngresos(lista) {
			var $t = $('#tablaMercIngresos tbody').empty();
			if (!lista.length) $t.append('<tr><td colspan="4" class="text-center text-muted">Todavía no hay ingresos en este turno</td></tr>');
			$.each(lista, function (n, e) {
				$t.append('<tr title="' + esc(e.bodega + (e.nota ? ' · ' + e.nota : '')) + '"><td>' + e.id + '</td><td>' + esc(e.hora) + '</td><td>' + e.lineas + '</td>'
					+ '<td class="text-right"><button type="button" class="btn btn-default btn-sm merc-reimprimir" data-id="' + e.id + '" title="Imprimir comprobante"><i class="fa fa-print"></i></button></td></tr>');
			});
		}
		$('#tablaMercIngresos').on('click', '.merc-reimprimir', function () { imprimirIngresoMerc(Number($(this).data('id'))); });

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
