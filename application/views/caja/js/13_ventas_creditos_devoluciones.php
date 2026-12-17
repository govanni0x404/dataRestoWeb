		// ---------------- ventas de la caja ----------------
		function cargarVentas() {
			// v1.109.0: la pestaña Ventas está comentada (caja.php): sin su tabla solo se refrescan los indicadores
			if (!$('#tablaVentas').length) { cargarDteResumen(); return; }
			get('ventas').done(function (r) {
				var $t = $('#tablaVentas tbody').empty();
				// v1.61.0: "Reenviar pendientes (N)" con 2 o más documentos sin folio
				var nPend = $.grep(r.ventas, function (v) { return v.pendiente_dte; }).length;
				$('#nReenviarTodos').text(nPend);
				$('#btnReenviarTodos').toggle(nPend >= 2);
				cargarDteResumen();
				if (!r.ventas.length) $t.append('<tr><td colspan="7" class="text-center text-muted">Aún no hay ventas en esta caja</td></tr>');
				$.each(r.ventas, function (i, v) {
					// 19-11-2026: "Anular Boleta electronica", "Anular Comprobante"...: el botón dice qué documento anula
					var docNombre = String(v.nombre_tdocumento || 'documento').toLowerCase();
					var anularTxt = 'Anular ' + docNombre.charAt(0).toUpperCase() + docNombre.slice(1);
					var acciones = '<a class="btn btn-xs btn-default accion-ticket" target="_blank" href="' + base + 'ticket/' + v.id_venta + '?imprimir=1" title="Ticket" aria-label="Ticket"><i class="fa fa-print" aria-hidden="true"></i></a> '
						+ '<a class="btn btn-xs btn-default accion-pdf" target="_blank" href="' + base + 'pdf/' + v.id_venta + '" title="PDF" aria-label="PDF"><i class="fa fa-file-pdf-o" aria-hidden="true"></i></a> '
						+ (v.anulada ? '<span class="label label-danger">Anulada</span>'
							: (v.pendiente_dte
								? '<button class="btn btn-xs btn-info reenviar" data-id="' + v.id_venta + '" title="Reintentar la emisión ante el SII"><i class="fa fa-refresh"></i> Reenviar</button> ' : '')
							+ (!v.es_nc && !v.cortesia && v.total > 0 && !v.pendiente_dte
								? (v.electronico
									? '<button class="btn btn-xs btn-danger devolver" data-id="' + v.id_venta + '" data-anular="1" title="Anula con nota de crédito electrónica (todo o algunos productos)"><i class="fa fa-ban"></i> ' + esc(anularTxt) + '</button> '
									: '<button class="btn btn-xs btn-warning devolver" data-id="' + v.id_venta + '" title="Devolver productos"><i class="fa fa-undo"></i> Devolver</button> ') : '')
							// Un documento electrónico ya emitido no se anula: se devuelve con nota de crédito
							+ (v.electronico && !v.pendiente_dte
								? (v.es_nc ? '<span class="label label-success" title="Emitida ante el SII: no se anula">Emitida</span>' : '')
								: '<button class="btn btn-xs btn-danger anular" data-id="' + v.id_venta + '" data-folio="' + v.folio + '" title="Anula el documento completo"><i class="fa fa-ban"></i> ' + esc(anularTxt) + '</button>'));
					$t.append('<tr class="' + (v.anulada ? 'anulada' : '') + (v.es_nc ? ' nc' : '') + '">'
						+ '<td>' + esc(v.hora) + '</td><td>' + esc(v.nombre_tdocumento) + (v.cortesia ? ' <span class="label label-warning">Cortesía</span>' : '')
						+ (v.es_nc && v.referencia ? '<br><small class="text-muted">Ref. ' + esc(v.referencia) + '</small>' : '')
						+ (v.pendiente_dte ? ' <span class="label label-danger" title="' + esc(v.motivo_dte || 'No tomó folio') + '">Pendiente SII</span>' : '')
						// v1.61.0: lo que respondió el proveedor en cada intento, y el motivo del último error
						+ (v.electronico ? ' <button class="btn btn-xs btn-link ver-envios" data-id="' + v.id_venta + '" title="Ver envíos al SII (lo que respondió el proveedor)"><i class="fa fa-history"></i></button>' : '')
						+ (v.pendiente_dte && v.motivo_dte ? '<small class="dte-motivo">' + esc(v.motivo_dte) + '</small>' : '')
						+ '</td>'
						+ '<td>' + esc(v.folio) + '</td><td>' + esc(v.nombre_cliente) + '</td><td>' + esc(v.pagos) + '</td>'
						+ '<td class="caja-num">' + fmt(v.total) + '</td><td class="acciones"><div class="caja-acciones-venta">' + acciones + '</div></td></tr>');
				});
			});
		}

		$('#lnkVentas').on('shown.bs.tab', cargarVentas);

		// ---------------- documentos pendientes de envío al SII (v1.61.0) ----------------
		// v1.61.1: indicadores rojos con cuántos documentos no tomaron folio: Opciones > Ventas (esta caja), Opciones >
		// Documentos y el botón Opciones (todas las cajas, también las cerradas). Sin aviso si falla: es solo un indicador.
		var dteTotal = 0;
		function cargarDteResumen() {
			if (GARZON) return $.Deferred().resolve().promise();   // v1.77.0: el garzón no ve documentos
			return $.ajax({ url: base + 'dteResumen', dataType: 'json', cache: false }).done(function (r) {
				dteTotal = r.total || 0;
				$('#dteBadgeDocumentos, #dteBadgeSel, #dteBadgeMesas').text(dteTotal).prop('hidden', !dteTotal);
				$('#dteAvisoApertura').prop('hidden', !dteTotal).find('span').text(dteTotal === 1
					? 'Queda 1 documento pendiente de envío al SII. Al abrir la caja, reenvíalo en Opciones > Pendientes SII.'
					: 'Quedan ' + dteTotal + ' documentos pendientes de envío al SII. Al abrir la caja, reenvíalos en Opciones > Pendientes SII.');
			});
		}
		// Otra caja pudo reenviarlos (o dejar uno pendiente): se vuelve a mirar cada 3 minutos con la pestaña visible
		setInterval(function () { if (!document.hidden && $('#panelCaja').is(':visible')) cargarDteResumen(); }, 180000);

		// Reintenta uno. Sin aviso de error genérico: alTerminar(ok, respuesta) decide qué mostrar.
		function reenviarUno(id) {
			return $.ajax({ url: base + 'reenviarDte', type: 'POST', dataType: 'json', data: { id_venta: id } });
		}
		function motivoError(xhr) {
			return (xhr && xhr.responseJSON && xhr.responseJSON.error) || 'No hubo respuesta del servidor';
		}
		// Después de emitir, se ofrece imprimir (por si el cliente lo necesita). ids: lista de ventas a imprimir, una tras otra.
		function ofrecerImprimir(ids, titulo, texto) {
			swal({ title: titulo, text: texto, type: 'success', html: true, showCancelButton: true,
				confirmButtonText: ids.length === 1 ? 'Imprimir' : 'Imprimir los ' + ids.length, cancelButtonText: 'Listo' }, function (ok) {
				if (!ok) return;
				setTimeout(function () {
					var cola = ids.slice();
					(function siguiente() {
						if (!cola.length) return;
						var listo = bloquearImpresion('Imprimiendo documento…');
						imprimirTicket(cola.shift(), function () { listo(); siguiente(); });
					})();
				}, 200);
			});
		}
		/**
		 * v1.109.0 / v1.109.1 (pedido del usuario: "debe preguntar si imprimir el documento o no, pero enviarlos en ambas
		 * opciones"): dos botones, "Reenviar e imprimir" y "Reenviar sin imprimir" (los dos envían al SII; solo cambia si se
		 * imprime el documento con su folio), y Cancelar. En v1.109.0 era una casilla que los estilos de SweetAlert ocultaban.
		 * seguir(imprimir) recibe lo elegido.
		 */
		var reenvioSeguir = null;
		function preguntarReenvio(n, detalle, seguir) {
			reenvioSeguir = seguir;
			var btn = function (imprimir, icono, texto, color) {
				return '<button type="button" class="reenvio-opcion" data-imprimir="' + (imprimir ? 1 : 0) + '" style="display:block;width:100%;margin:8px 0 0;'
					+ 'padding:12px 16px;border:0;border-radius:8px;font-size:15px;font-weight:700;color:#fff;background:' + color + ';box-shadow:none">'
					+ '<i class="fa ' + icono + '" style="margin-right:6px"></i>' + texto + '</button>';
			};
			swal({ title: n === 1 ? 'Reenviar al SII' : 'Reenviar ' + n + ' documentos al SII',
				text: detalle + '<div style="margin-top:16px">'
					+ btn(true, 'fa-print', n === 1 ? 'Reenviar e imprimir' : 'Reenviar e imprimir los emitidos', 'var(--t-primario, #1E7B3A)')
					+ btn(false, 'fa-paper-plane', 'Reenviar sin imprimir', 'var(--t-oscuro-info, #2F5BB7)') + '</div>',
				type: 'warning', html: true, showConfirmButton: false, showCancelButton: true, cancelButtonText: 'Cancelar', customClass: 'reenvio-swal' }, function () { reenvioSeguir = null; });
		}
		$(document).on('click', '.sweet-alert .reenvio-opcion', function () {
			var seguir = reenvioSeguir, imprimir = Number($(this).data('imprimir')) === 1;
			reenvioSeguir = null;
			swal.close();
			if (seguir) setTimeout(function () { seguir(imprimir); }, 250);
		});
		// Imprime una lista de ventas, una tras otra
		function imprimirVarios(ids) {
			var cola = ids.slice();
			(function siguiente() {
				if (!cola.length) return;
				var listo = bloquearImpresion('Imprimiendo documento…');
				imprimirTicket(cola.shift(), function () { listo(); siguiente(); });
			})();
		}
		// Reenvía uno con el botón dado (Pendientes SII o la ventana de envíos); alListo() refresca la lista.
		// v1.109.0: imprimir true/false = ya se preguntó (Pendientes SII); sin decir, se ofrece al terminar, como antes.
		function reenviarDocumento(id, $b, alListo, imprimir) {
			if ($b) $b.prop('disabled', true);
			var listo = bloquearImpresion('Enviando al SII…');
			reenviarUno(id).done(function (r) {
				listo();
				if (alListo) alListo();
				if (imprimir === true) { toastr.success('Documento emitido: folio N° ' + r.folio); imprimirVarios([id]); }
				else if (imprimir === false) toastr.success('Documento emitido: folio N° ' + r.folio + ' (sin imprimir)');
				else ofrecerImprimir([id], 'Documento emitido', 'Folio N° ' + esc(r.folio) + '. ¿Lo imprimes para el cliente?');
			}).fail(function (xhr) {
				listo();
				if (xhr && xhr.status === 401) { error(xhr); return; }
				if (alListo) alListo();
				swal({ title: 'No se pudo emitir', text: esc(motivoError(xhr)) + '<br><br><small>Queda pendiente: puedes reintentarlo más tarde.</small>',
					type: 'error', html: true, showCancelButton: true, confirmButtonText: 'Ver envíos', cancelButtonText: 'Cerrar' }, function (ok) {
					if (ok) setTimeout(function () { verEnviosDte(id); }, 200);
				});
			}).always(function () { if ($b) $b.prop('disabled', false); });
		}
		// v1.107.0: "Renumerar y reenviar": el proveedor dijo que el número interno ya lo usó otro documento en este terminal
		// (ej. el POS del local con la base copiada). Le da un número nuevo del contador de ventas y la reenvía; la venta
		// sigue igual (productos, pagos, stock). Pregunta antes y explica.
		function renumerarDocumento(id, $b, alListo) {
			swal({ title: 'Renumerar y reenviar',
				text: 'El proveedor rechazó este documento porque su número interno ya lo usó otro documento en este terminal.<br><br>'
					+ 'Se le dará un <b>número interno nuevo</b> y se enviará otra vez al SII para que tome su folio. La venta no cambia: '
					+ 'mismos productos, pagos y stock.',
				type: 'warning', html: true, showCancelButton: true, confirmButtonText: 'Renumerar y reenviar', cancelButtonText: 'Cancelar' }, function (ok) {
				if (!ok) return;
				if ($b) $b.prop('disabled', true);
				var listo = bloquearImpresion('Enviando al SII…');
				$.ajax({ url: base + 'renumerarDte', type: 'POST', dataType: 'json', data: { id_venta: id } }).done(function (r) {
					listo();
					if (alListo) alListo();
					setTimeout(function () { ofrecerImprimir([id], 'Documento emitido', 'Folio N° ' + esc(r.folio) + ' (número interno ' + esc(r.numero_interno) + '). ¿Lo imprimes para el cliente?'); }, 200);
				}).fail(function (xhr) {
					listo();
					if (xhr && xhr.status === 401) { error(xhr); return; }
					if (alListo) alListo();
					setTimeout(function () {
						swal({ title: 'No se pudo emitir', text: esc(motivoError(xhr)) + '<br><br><small>Queda pendiente: puedes reintentarlo más tarde.</small>',
							type: 'error', html: true, showCancelButton: true, confirmButtonText: 'Ver envíos', cancelButtonText: 'Cerrar' }, function (ok2) {
							if (ok2) setTimeout(function () { verEnviosDte(id); }, 200);
						});
					}, 200);
				}).always(function () { if ($b) $b.prop('disabled', false); });
			});
		}
		$('#tablaVentas').on('click', '.reenviar', function () {
			reenviarDocumento(Number($(this).data('id')), $(this), cargarVentas);
		});

		/**
		 * Reenvía una lista, uno tras otro (no a la vez: el proveedor y el bloqueo por venta lo prefieren así). lista:
		 * [{id_venta, documento, hora}]. v1.109.0: imprimir (lo elegido al preguntar) imprime los emitidos al terminar.
		 */
		function reenviarLista(lista, imprimir, $b, alListo) {
			if ($b) $b.prop('disabled', true);
			var emitidos = [], fallidos = [], i = 0;
			(function siguiente() {
				if (i >= lista.length) {
					if ($b) $b.prop('disabled', false);
					if (alListo) alListo();
					var txt = (emitidos.length ? '<b>Emitidos: ' + emitidos.length + '</b><br>' + $.map(emitidos, function (e) { return esc(e.documento) + ' folio N° ' + esc(e.folio); }).join('<br>') : '')
						+ (fallidos.length ? (emitidos.length ? '<br><br>' : '') + '<b>Siguen pendientes: ' + fallidos.length + '</b><br>'
							+ $.map(fallidos, function (e) { return esc(e.documento) + ' de las ' + esc(e.hora) + ': ' + esc(e.motivo); }).join('<br>') : '');
					setTimeout(function () {
						swal({ title: !emitidos.length ? 'No se pudo emitir' : fallidos.length ? 'Reenvío terminado' : 'Documentos emitidos',
							text: txt + (emitidos.length && imprimir ? '<br><br>Se imprimen los emitidos.' : ''), type: emitidos.length ? (fallidos.length ? 'warning' : 'success') : 'error', html: true },
							function () { if (imprimir && emitidos.length) setTimeout(function () { imprimirVarios($.map(emitidos, function (e) { return e.id_venta; })); }, 200); });
					}, 200);
					return;
				}
				var d = lista[i++];
				var listo = bloquearImpresion('Enviando al SII ' + i + ' de ' + lista.length + '…');
				reenviarUno(d.id_venta).done(function (r) {
					emitidos.push({ id_venta: d.id_venta, documento: d.documento, folio: r.folio });
				}).fail(function (xhr) {
					// "ya fue emitido" (otra caja lo reenvió) no se cuenta como pendiente
					if (xhr && xhr.status === 409 && /ya fue emitido/i.test(motivoError(xhr))) return;
					fallidos.push({ documento: d.documento, hora: d.hora, motivo: motivoError(xhr).replace(/^No se pudo emitir: /, '') });
				}).always(function () { listo(); siguiente(); });
			})();
		}
		// Pestaña Ventas (comentada en v1.109.0): todos los pendientes de la caja
		$('#btnReenviarTodos').on('click', function () {
			var $b = $(this);
			get('dtePendientes').done(function (r) {
				var lista = r.pendientes || [];
				if (!lista.length) { toastr.info('No quedan documentos pendientes de envío'); cargarVentas(); return; }
				preguntarReenvio(lista.length, '¿Reenviar al SII los documentos pendientes de esta caja?', function (imprimir) { reenviarLista(lista, imprimir, $b, cargarVentas); });
			});
		});

		/**
		 * v1.109.0 (pedido del usuario): "Anular envío al SII": la boleta o factura pendiente queda como comprobante interno
		 * (la venta se hizo, pero el negocio decide no enviarla al SII). Pide motivo y, si Configuraciones lo exige, autorización.
		 */
		function anularEnvioDte(d, alListo) {
			swal({ title: 'Anular envío al SII',
				text: esc(d.nombre_tdocumento) + ' de ' + fmt(d.total) + ' quedará como <b>comprobante interno</b>: no se envía al SII y deja de estar pendiente. '
					+ 'La venta no cambia (productos, pagos y stock).<br><br>Indica el motivo:',
				type: 'input', html: true, showCancelButton: true, closeOnConfirm: false,
				confirmButtonText: 'Anular envío', cancelButtonText: 'Cancelar', inputPlaceholder: 'Motivo' }, function (motivo) {
				if (motivo === false) return false;
				if ($.trim(motivo) === '') { swal.showInputError('Debes indicar el motivo'); return false; }
				swal.close();
				enviarConAutorizacion(function (aut) {
					return $.ajax({ url: base + 'anularEnvioDte', type: 'POST', dataType: 'json', data: { id_venta: d.id_venta, motivo: motivo, autorizacion: aut } });
				}, function (r) {
					toastr.success(r.documento_anterior + ' quedó como ' + r.documento + ' N° ' + r.folio, 'Envío al SII anulado');
					if (alListo) alListo();
				}, alListo);
			});
		}

		// ---------------- Opciones > Anular (v1.109.0) ----------------
		// Pedido del usuario: documentos de esta caja (con un check, también los de cajas anteriores) para anularlos con nota de
		// crédito: electrónica para boletas y facturas, interna para comprobantes (sin guías). Sin folio del SII no se anula
		// hasta reenviarlo desde Pendientes SII. Al elegir uno se abre la devolución de siempre con todo marcado (se puede ajustar).
		var anuDocs = [], anuTimer = null, anuPedido = null;
		function abrirAnularDocs() {
			$('#anuBuscar').val('');
			$('#anuAnteriores').prop('checked', false);
			$('#modalAnularDocs').modal('show');
			cargarAnularDocs();
		}
		function cargarAnularDocs() {
			var anteriores = $('#anuAnteriores').is(':checked');
			$('#anuColFecha').text(anteriores ? 'Fecha' : 'Hora');
			$('#tablaAnular tbody').html('<tr><td colspan="6" class="text-center text-muted">Cargando…</td></tr>');
			$('#anuResumen').text('');
			if (anuPedido) anuPedido.abort();
			// Cajas anteriores: el servidor busca (folio, documento o cliente) y trae hasta 300; esta caja se filtra aquí
			anuPedido = $.ajax({ url: base + 'documentosAnular', dataType: 'json', cache: false,
				data: { anteriores: anteriores ? 1 : 0, buscar: anteriores ? $.trim($('#anuBuscar').val()) : '' } }).done(function (r) {
				anuDocs = r.documentos || [];
				renderAnularDocs();
			}).fail(function (xhr, estado) {
				if (estado === 'abort') return;
				$('#tablaAnular tbody').html('<tr><td colspan="6" class="text-center text-danger">' + esc(motivoError(xhr)) + '</td></tr>');
			}).always(function () { anuPedido = null; });
		}
		function renderAnularDocs() {
			var anteriores = $('#anuAnteriores').is(':checked');
			var texto = anteriores ? '' : $.trim($('#anuBuscar').val()).toLowerCase();
			var lista = $.grep(anuDocs, function (d) {
				return !texto || String(d.folio).indexOf(texto) >= 0 || String(d.nombre_cliente || '').toLowerCase().indexOf(texto) >= 0
					|| String(d.nombre_tdocumento || '').toLowerCase().indexOf(texto) >= 0;
			});
			$('#anuResumen').text(lista.length + (lista.length === 1 ? ' documento' : ' documentos') + (anteriores && lista.length >= 300 ? ' (los 300 más nuevos: busca para ver otros)' : ''));
			var $t = $('#tablaAnular tbody').empty();
			if (!lista.length) {
				$t.append('<tr><td colspan="6" class="text-center text-muted">' + (anuDocs.length || $.trim($('#anuBuscar').val()) ? 'Ningún documento coincide con la búsqueda'
					: anteriores ? 'No hay documentos' : 'Aún no hay documentos en esta caja. Marca «Mostrar también cajas anteriores» para buscar otros.') + '</td></tr>');
				return;
			}
			$.each(lista, function (i, d) {
				$t.append('<tr class="' + (d.no_anular ? 'anu-no' : '') + '">'
					+ '<td style="white-space:nowrap">' + esc(d.fecha) + (d.otra_caja ? '<br><small class="text-muted">Caja N° ' + esc(d.id_caja) + '</small>' : '') + '</td>'
					+ '<td>' + esc(d.nombre_tdocumento) + (d.pendiente_sii ? ' <span class="label label-warning">Pendiente SII</span>' : '')
					+ (d.anulada ? ' <span class="label label-danger">Anulada</span>' : '') + '</td>'
					+ '<td>' + (d.pendiente_sii ? '—' : esc(d.folio)) + '</td><td>' + esc(d.nombre_cliente) + '</td>'
					+ '<td class="caja-num">' + fmt(d.total) + (d.devuelto > 0 && d.devuelto < d.total ? '<br><small class="text-danger">Devuelto ' + fmt(d.devuelto) + '</small>' : '') + '</td>'
					+ '<td class="text-center doc-acciones">' + (d.no_anular ? '<span class="doc-no">' + esc(d.no_anular) + '</span>'
						: '<button type="button" class="btn btn-xs btn-danger anu-anular" data-id="' + d.id_venta + '" title="Con ' + esc(d.nc.toLowerCase()) + '"><i class="fa fa-ban"></i> Anular</button>'
							+ '<br><small class="text-muted">' + esc(d.nc) + '</small>') + '</td></tr>');
			});
		}
		$('#anuAnteriores').on('change', cargarAnularDocs);
		$('#anuBuscar').on('input', function () {
			if (!$('#anuAnteriores').is(':checked')) { renderAnularDocs(); return; }
			clearTimeout(anuTimer);
			anuTimer = setTimeout(cargarAnularDocs, 400);
		});
		// La devolución se abre al cerrar esta ventana (dos ventanas a la vez se tapan)
		$('#tablaAnular').on('click', '.anu-anular', function () {
			var id = Number($(this).data('id'));
			$('#modalAnularDocs').one('hidden.bs.modal', function () { abrirDevolucion(id, true); }).modal('hide');
		});

		// Ventana "Envíos al SII": cada intento con lo que respondió el proveedor
		var enviosVenta = 0, enviosLista = [], enviosAlListo = null;
		function verEnviosDte(id, alListo) {
			enviosVenta = id;
			enviosAlListo = alListo || cargarVentas;
			get('enviosDte', { id_venta: id }).done(function (r) {
				enviosLista = r.envios || [];
				$('#enviosDteTitulo').text(r.documento + (r.emitido ? ' N° ' + r.folio + ' · emitido' : ' · pendiente de envío'));
				var $t = $('#enviosDteFilas').empty();
				if (!r.registro) $t.append('<tr><td colspan="5" class="text-center text-muted">Falta actualizar la base (migraciones) para guardar los envíos</td></tr>');
				else if (!enviosLista.length) $t.append('<tr><td colspan="5" class="text-center text-muted">No hay envíos registrados de este documento (los anteriores a la versión 1.61.0 no quedaron guardados)</td></tr>');
				$.each(enviosLista, function (i, e) {
					$t.append('<tr data-i="' + i + '"><td style="white-space:nowrap">' + esc(e.fecha) + '</td>'
						+ '<td>' + (e.origen === 'reenvio' ? 'Reenvío' : e.origen === 'automatico' ? 'Reintento automático' : 'Al cobrar') + '</td>'
						+ '<td>' + (e.ok ? '<span class="label label-success">Emitido N° ' + esc(e.folio) + '</span>' : '<span class="label label-danger">Falló</span>')
						+ (e.http ? ' <small class="text-muted">HTTP ' + esc(e.http) + '</small>' : '') + '</td>'
						+ '<td>' + esc(e.mensaje) + '</td>'
						+ '<td class="text-right" style="white-space:nowrap">' + (e.ms ? (e.ms / 1000).toFixed(1).replace('.', ',') + ' s' : '') + '</td></tr>');
				});
				$('#enviosDteRespuesta').hide().text('');
				$('#btnEnviosDteReenviar').toggle(!r.emitido);
				$('#modalEnviosDte').modal('show');
			});
		}
		$('#modalEnviosDte').on('shown.bs.modal', function () {
			if ($('.modal.in').length > 1) { $(this).css('z-index', 1070); $('.modal-backdrop').last().css('z-index', 1065); }
		}).on('hidden.bs.modal', function () {
			$(this).css('z-index', '');
			if ($('.modal.in').length) $('body').addClass('modal-open');   // vuelve el desplazamiento de la ventana de abajo
		});
		$('#tablaVentas').on('click', '.ver-envios', function () { verEnviosDte(Number($(this).data('id')), cargarVentas); });
		$('#enviosDteFilas').on('click', 'tr[data-i]', function () {
			var e = enviosLista[$(this).data('i')];
			$('#enviosDteFilas tr').removeClass('activo');
			$(this).addClass('activo');
			$('#enviosDteRespuesta').text(e && e.respuesta ? 'Respuesta del proveedor:\n' + e.respuesta : 'Sin respuesta del proveedor (no contestó o no se alcanzó a enviar).').show();
		});
		$('#btnEnviosDteReenviar').on('click', function () {
			var id = enviosVenta, alListo = enviosAlListo;
			$('#modalEnviosDte').modal('hide');
			setTimeout(function () { reenviarDocumento(id, null, alListo); }, 300);
		});

		$('#tablaVentas').on('click', '.anular', function () {
			var id = $(this).data('id'), folio = $(this).data('folio');
			swal({
				title: 'Anular venta folio ' + folio,
				text: 'Se devuelve el stock y se elimina el pago. Indica el motivo:',
				type: 'input',
				showCancelButton: true,
				closeOnConfirm: false,
				confirmButtonText: 'Anular',
				cancelButtonText: 'Cancelar',
				inputPlaceholder: 'Motivo'
			}, function (motivo) {
				if (motivo === false) return false;
				if ($.trim(motivo) === '') { swal.showInputError('Debes indicar el motivo'); return false; }
				swal.close();
				enviarConAutorizacion(function (aut) {
					return $.ajax({ url: base + 'anular', type: 'POST', dataType: 'json', data: { id_venta: id, motivo: motivo, autorizacion: aut, local: comprobanteLocal() } });
				}, function (r) {
					toastr.success('Venta folio ' + folio + ' anulada');
					if (r && r.impresion && imprimirComprobanteLocal(r.impresion, 'Comprobante de anulación')) {
						// sale por el agente de este equipo
					} else if (r && r.impresion) {
						if (r.impresion.ok) toastr.success('Comprobante de anulación enviado a la impresora', '', { timeOut: 2500 });
						else toastr.error('Comprobante de anulación: ' + r.impresion.detalle, '', { timeOut: 9000 });
					}
					if (r && r.correo && !r.correo.ok) toastr.error('Correo de la anulación: ' + r.correo.detalle, '', { timeOut: 9000 });
					cargarVentas();
				});
			});
		});

		// ---------------- créditos de clientes ----------------
		// Lista de clientes con deuda; al elegir uno se ven sus ventas a crédito pendientes (con su detalle), se marcan las
		// que paga y se registra el pago (queda en la caja y sale el comprobante en la impresora de caja).
		var cred = { clientes: [], cliente: null, pendientes: [] };
		function cargarClientesCredito() {
			return get('clientesConDeuda').done(function (r) {
				cred.clientes = r.clientes || [];
				pintarClientesCredito();
			});
		}
		function pintarClientesCredito() {
			var q = $.trim($('#credBuscar').val()).toUpperCase().replace(/\./g, '');
			var lista = $.grep(cred.clientes, function (c) {
				return !q || c.nombre.toUpperCase().indexOf(q) >= 0 || c.rut.replace(/\./g, '').indexOf(q) >= 0;
			});
			if (!lista.length) {
				$('#credClientes').html('<div class="text-muted text-center" style="padding:20px">' + (cred.clientes.length ? 'Ningún cliente coincide' : 'Ningún cliente debe créditos') + '</div>');
				return;
			}
			$('#credClientes').html($.map(lista, function (c) {
				return '<a class="list-group-item' + (cred.cliente && cred.cliente.id_cliente === c.id_cliente ? ' active' : '') + '" data-id="' + c.id_cliente + '">'
					+ '<span class="cred-monto">' + fmt(c.deuda) + '</span><b>' + esc(c.nombre) + '</b><br><small class="text-muted">'
					+ esc(c.rut) + ' · ' + c.ventas + ' venta(s)</small>'
					+ (c.vencido ? '<br><span class="cred-vencido"><i class="fa fa-exclamation-triangle"></i> Vencido ' + fmt(c.vencido) + '</span>' : '')
					+ '</a>';
			}).join(''));
		}
		$('#credBuscar').on('input', pintarClientesCredito);
		$('#credClientes').on('click', '.list-group-item', function () { cargarCreditosCliente(Number($(this).data('id'))); });
		$('#lnkCreditos').on('shown.bs.tab', function () { cargarClientesCredito(); if (cred.cliente) cargarCreditosCliente(cred.cliente.id_cliente); });

		function cargarCreditosCliente(id) {
			$('#credDetalle').html('<p class="text-muted text-center" style="margin:30px 0"><i class="fa fa-spinner fa-spin"></i> Cargando…</p>');
			return get('creditosCliente', { id_cliente: id }).done(function (r) {
				cred.cliente = r.cliente;
				cred.pendientes = r.pendientes || [];
				pintarClientesCredito();
				pintarCreditosCliente(r);
			});
		}
		function pintarCreditosCliente(r) {
			var c = r.cliente;
			$('#credTitulo').text(c.nombre);
			$('#credSubtitulo').text((c.rut ? 'RUT ' + c.rut + ' · ' : '') + (c.plazo > 0 ? 'Plazo ' + c.plazo + ' días' : 'Sin plazo') + (c.cupo > 0 ? ' · Cupo ' + fmt(c.cupo) : ''));
			var h = '<div class="cred-resumen"><div><small>Debe</small><b>' + fmt(c.deuda) + '</b></div>'
				+ '<div><small>Vencido</small><b' + (c.vencido ? ' style="color:#C9372C"' : '') + '>' + fmt(c.vencido) + '</b></div>'
				+ (c.cupo > 0 ? '<div><small>Cupo disponible</small><b>' + fmt(Math.max(0, c.cupo - c.deuda)) + '</b></div>' : '') + '</div>';
			if (!r.listo) h += '<div class="alert alert-warning">Para registrar pagos falta actualizar la base: cierra sesión y vuelve a entrar.</div>';
			if (!cred.pendientes.length) {
				h += '<p class="text-muted text-center" style="margin:20px 0"><i class="fa fa-check-circle"></i> No tiene ventas a crédito pendientes.</p>';
			} else {
				h += '<table class="table table-condensed cred-tabla"><thead><tr><th style="width:30px"><input type="checkbox" id="credTodas" title="Todas"></th>'
					+ '<th>Fecha</th><th>Documento</th><th>Vence</th><th class="caja-num">Total</th><th class="caja-num">Pagado</th><th class="caja-num">Saldo</th></tr></thead><tbody>';
				$.each(cred.pendientes, function (i, v) {
					var vencida = v.dias_vencido > 0;
					h += '<tr class="' + (vencida ? 'cred-vence' : '') + '"><td><input type="checkbox" class="cred-chk" data-i="' + i + '"></td>'
						+ '<td>' + esc(v.fecha) + '</td>'
						+ '<td><span class="cred-ver" data-i="' + i + '" title="Ver productos"><i class="fa fa-caret-right"></i> ' + esc(v.documento) + ' N° ' + v.folio + '</span></td>'
						+ '<td>' + (v.vence ? esc(v.vence) + (vencida ? ' <small style="color:#C9372C">(' + v.dias_vencido + ' días vencida)</small>' : '') : '—') + '</td>'
						+ '<td class="caja-num">' + fmt(v.monto) + '</td><td class="caja-num">' + fmt(v.pagado) + '</td><td class="caja-num"><b>' + fmt(v.saldo) + '</b></td></tr>';
					h += '<tr class="cred-lineas" data-i="' + i + '" style="display:none"><td colspan="7">' + ($.map(v.lineas, function (l) {
						return esc(fmtCant(l.cantidad)) + ' x ' + esc(l.nombre) + ' — ' + fmt(l.subtotal);
					}).join('<br>') || '<span class="text-muted">Sin detalle</span>') + '</td></tr>';
				});
				h += '</tbody></table>';
				var formas = $.grep(catalogo ? catalogo.formas_pago : [], function (f) { return !f.credito && !f.cortesia; });
				h += '<div class="cred-pago"><div class="row">'
					+ '<div class="col-sm-4"><small class="text-muted">A pagar (<span id="credCant">0</span> venta/s)</small><div class="cred-total" id="credTotal">$0</div></div>'
					+ '<div class="col-sm-4 form-group"><label>Forma de pago</label><select class="form-control" id="credFpago">' + $.map(formas, function (f) {
						return '<option value="' + f.id_fpago + '" data-efectivo="' + (f.efectivo ? 1 : 0) + '">' + esc(f.nombre) + '</option>';
					}).join('') + '</select></div>'
					+ '<div class="col-sm-4 form-group" id="credPagaConGrupo"><label>Paga con</label><input type="number" min="0" step="1" class="form-control" id="credPagaCon" placeholder="Monto entregado"><small class="text-muted" id="credVuelto"></small></div>'
					+ '</div><div class="form-group"><input type="text" class="form-control" id="credObs" maxlength="200" placeholder="Observación (opcional)"></div>'
					+ '<button class="btn btn-success btn-lg btn-block" id="btnPagarCredito" disabled' + (r.listo ? '' : ' title="Falta actualizar la base: cierra sesión y vuelve a entrar"') + '><i class="fa fa-check"></i> Registrar pago</button></div>';
			}
			if (r.pagos && r.pagos.length) {
				// v1.67.0: un pago anulado sale tachado con su motivo; uno vigente de una caja abierta se puede anular
				h += '<h5 style="margin-top:22px"><b>Últimos pagos</b></h5><table class="table table-condensed"><thead><tr><th>Fecha</th><th>Ventas</th><th>Forma de pago</th><th>Cajero</th><th class="caja-num">Monto</th><th></th></tr></thead><tbody>'
					+ $.map(r.pagos, function (pg) {
						var tachar = pg.anulado ? ' style="text-decoration:line-through;color:#999"' : '';
						return '<tr><td>' + esc(pg.fecha) + '</td><td><small>' + esc(pg.ventas) + '</small>'
							+ (pg.anulado ? '<br><span class="label label-danger">ANULADO</span> <small class="text-muted">' + esc(pg.fecha_anulacion)
								+ (pg.usuario_anula ? ' por ' + esc(pg.usuario_anula) : '') + (pg.motivo_anulacion ? ': ' + esc(pg.motivo_anulacion) : '') + '</small>' : '')
							+ '</td><td>' + esc(pg.fpago) + '</td><td>' + esc(pg.usuario) + '</td>'
							+ '<td class="caja-num"' + tachar + '>' + fmt(pg.monto) + '</td><td style="white-space:nowrap">'
							+ '<button class="btn btn-default btn-xs cred-reimprimir" data-id="' + pg.id + '" title="Reimprimir comprobante"><i class="fa fa-print"></i></button>'
							+ (pg.anulable ? ' <button class="btn btn-danger btn-xs cred-anular-pago" data-id="' + pg.id + '" data-monto="' + pg.monto + '" data-efectivo="' + (pg.efectivo ? 1 : 0) + '" data-fpago="' + esc(pg.fpago)
								+ '" title="Anular este pago: sus ventas vuelven a quedar como deuda"><i class="fa fa-ban"></i> Anular</button>' : '')
							+ '</td></tr>';
					}).join('') + '</tbody></table>'
					+ '<p class="text-muted" style="font-size:12px"><i class="fa fa-info-circle"></i> Anular un pago devuelve sus ventas a la deuda del cliente'
					+ ' y, si fue en efectivo, saca ese dinero de la caja. Solo se puede mientras la caja del pago siga abierta.</p>';
			}
			$('#credDetalle').html(h);
			$('#credDetalle').data('listo', !!r.listo);
			actualizarPagoCredito();
		}
		function creditosElegidos() {
			return $.map($('#credDetalle .cred-chk:checked').toArray(), function (el) { return cred.pendientes[$(el).data('i')]; });
		}
		function actualizarPagoCredito() {
			var elegidos = creditosElegidos(), total = 0;
			$.each(elegidos, function (i, v) { total += v.saldo; });
			$('#credTotal').text(fmt(total));
			$('#credCant').text(elegidos.length);
			$('#credTodas').prop('checked', elegidos.length > 0 && elegidos.length === cred.pendientes.length);
			var efectivo = $('#credFpago option:selected').data('efectivo') === 1;
			$('#credPagaConGrupo').toggle(efectivo);
			var pagaCon = Number($('#credPagaCon').val()) || 0;
			$('#credVuelto').text(efectivo && pagaCon > total && total > 0 ? 'Vuelto: ' + fmt(pagaCon - total) : (efectivo && pagaCon && pagaCon < total ? 'Falta ' + fmt(total - pagaCon) : ''));
			$('#btnPagarCredito').prop('disabled', !total || !$('#credDetalle').data('listo') || (efectivo && pagaCon > 0 && pagaCon < total));
		}
		$('#credDetalle')
			.on('change', '#credTodas', function () { $('#credDetalle .cred-chk').prop('checked', this.checked); actualizarPagoCredito(); })
			.on('change', '.cred-chk, #credFpago', actualizarPagoCredito)
			.on('input', '#credPagaCon', actualizarPagoCredito)
			.on('click', '.cred-ver', function () {
				var i = $(this).data('i');
				$('#credDetalle .cred-lineas[data-i="' + i + '"]').toggle();
				$(this).find('i').toggleClass('fa-caret-right fa-caret-down');
			})
			.on('click', '.cred-reimprimir', function () {
				post('reimprimirPagoCredito', { id_pago: $(this).data('id'), local: comprobanteLocal() }).done(function (r) {
					if (imprimirComprobanteLocal(r, 'Comprobante')) return;
					if (r.ok) toastr.success('Comprobante enviado a la impresora', '', { timeOut: 2500 });
					else toastr.error('Comprobante: ' + r.detalle, '', { timeOut: 9000 });
				});
			})
			.on('click', '.cred-anular-pago', function () {
				var id = $(this).data('id'), monto = Number($(this).data('monto')), fpago = String($(this).data('fpago')), efectivo = $(this).data('efectivo') === 1;
				swal({
					title: 'Anular pago N° ' + id,
					text: 'Las ventas de este pago (' + fmt(monto) + ' en ' + fpago + ') vuelven a quedar como deuda del cliente'
						+ (efectivo ? ' y ese efectivo sale de la caja' : '') + '. Indica el motivo:',
					type: 'input', showCancelButton: true, closeOnConfirm: false,
					confirmButtonText: 'Anular pago', cancelButtonText: 'Cancelar', inputPlaceholder: 'Motivo'
				}, function (motivo) {
					if (motivo === false) return false;
					if ($.trim(motivo) === '') { swal.showInputError('Debes indicar el motivo'); return false; }
					swal.close();
					enviarConAutorizacion(function (aut) {
						return $.ajax({ url: base + 'anularPagoCredito', type: 'POST', dataType: 'json', data: { id_pago: id, motivo: motivo, autorizacion: aut, local: comprobanteLocal() } });
					}, function (r) {
						toastr.success('Pago N° ' + id + ' anulado. El cliente vuelve a deber ' + fmt(monto), '', { timeOut: 5000 });
						if (r && r.impresion && !imprimirComprobanteLocal(r.impresion, 'Comprobante de anulación') && !r.impresion.ok) {
							toastr.error('Comprobante de anulación: ' + r.impresion.detalle, '', { timeOut: 9000 });
						}
						cargarClientesCredito();
						if (cred.cliente) cargarCreditosCliente(cred.cliente.id_cliente);
						cargarEstado();
					});
				});
			})
			.on('click', '#btnPagarCredito', function () {
				var elegidos = creditosElegidos();
				if (!elegidos.length || !cred.cliente) return;
				var total = 0;
				$.each(elegidos, function (i, v) { total += v.saldo; });
				var $fp = $('#credFpago option:selected');
				var datos = { id_cliente: cred.cliente.id_cliente, id_fpago: $fp.val(), paga_con: Number($('#credPagaCon').val()) || 0, observacion: $('#credObs').val(), local: comprobanteLocal() };
				$.each(elegidos, function (i, v) { datos['ids[' + i + ']'] = v.id_ctacte; });
				swal({
					title: '¿Registrar el pago?',
					text: cred.cliente.nombre + ' paga ' + fmt(total) + ' con ' + $fp.text() + ' (' + elegidos.length + ' venta/s).',
					type: 'warning', showCancelButton: true, closeOnConfirm: true,
					confirmButtonText: 'Registrar pago', cancelButtonText: 'Cancelar'
				}, function (ok) {
					if (!ok) return;
					var $b = $('#btnPagarCredito').prop('disabled', true);
					post('pagarCredito', datos).done(function (r) {
						var p = r.pago;
						toastr.success('Pago registrado: ' + fmt(p.monto) + (p.vuelto ? '. Vuelto ' + fmt(p.vuelto) : ''), '', { timeOut: 5000 });
						if (!imprimirComprobanteLocal(r.impresion, 'Comprobante de pago') && r.impresion && !r.impresion.ok) toastr.error('Comprobante: ' + r.impresion.detalle, '', { timeOut: 9000 });
						cargarClientesCredito();
						cargarCreditosCliente(cred.cliente.id_cliente);
						cargarEstado();
					}).fail(function () { $b.prop('disabled', false); });
				});
			});

		// ---------------- movimientos ----------------
		var efectivoDisponible = null;
		function cargarDisponible() {
			get('estado').done(function (r) {
				// Cierre ciego (sin gerencia): el servidor no manda lo esperado y no se muestra lo disponible
				efectivoDisponible = r && r.caja && r.caja.efectivo_esperado !== undefined && r.caja.efectivo_esperado !== null ? Number(r.caja.efectivo_esperado) : null;
				// Configuraciones > Permitir retiro fondo fijo: desmarcado, el fondo no se puede retirar
				var sinFondo = catalogo && catalogo.config.retiro_fondo === false;
				if (efectivoDisponible !== null && sinFondo) efectivoDisponible -= Number(r.caja.fondo) || 0;
				$('#movDisponible').text(efectivoDisponible === null ? '' : (sinFondo ? 'Disponible para retirar (sin el fondo fijo): ' : 'Efectivo disponible en la caja: ') + fmt(Math.max(0, efectivoDisponible)));
			});
		}
		function cargarMovimientos() {
			cargarDisponible();
			get('movimientos').done(function (r) {
				var $t = $('#tablaMovimientos tbody').empty();
				if (!r.movimientos.length) $t.append('<tr><td colspan="4" class="text-center text-muted">Sin movimientos</td></tr>');
				$.each(r.movimientos, function (i, m) {
					$t.append('<tr><td>' + esc(m.fecha) + '</td><td>' + esc(m.observacion) + '</td>'
						+ '<td class="caja-num">' + (Number(m.ingreso) ? fmt(m.ingreso) : '') + '</td>'
						+ '<td class="caja-num">' + (Number(m.egreso) ? fmt(m.egreso) : '') + '</td></tr>');
				});
			});
		}

		// v1.110.0: Ingreso / Retiro en la ventana #modalMovimiento (antes la pestaña Ingresos / Retiros, ahora comentada).
		// Se abre con el tipo elegido y el cursor en el monto; al registrar se cierra y se sigue donde estaba.
		function tituloMovimiento() {
			var ingreso = $('input[name=tipoMov]:checked').val() === 'ingreso';
			$('#movTitulo').html('<i class="fa ' + (ingreso ? 'fa-arrow-down' : 'fa-arrow-up') + '"></i> ' + (ingreso ? 'Ingreso de dinero' : 'Retiro / Gasto'));
			// v1.110.1: botón propio de cada tipo
			$('#btnMovimiento').toggleClass('btn-success', ingreso).toggleClass('btn-danger', !ingreso)
				.html('<i class="fa fa-check"></i> ' + (ingreso ? 'Registrar ingreso' : 'Registrar retiro'));
		}
		function abrirMovimiento(tipo) {
			$('input[name=tipoMov]').each(function () {
				this.checked = this.value === tipo;
				$(this).closest('label').toggleClass('active', this.checked);
			});
			tituloMovimiento();
			$('#montoMov, #obsMov').val('');
			contarObsMov();
			$('#modalMovimiento').modal('show');
			cargarMovimientos();
		}
		$('input[name=tipoMov]').on('change', tituloMovimiento);
		$('#modalMovimiento').on('shown.bs.modal', function () { $('#montoMov').focus(); });

		// v1.109.3: el motivo es un cuadro de varias líneas con límite de 100 (detalle_caja.observacion): se cuenta al escribir y
		// los saltos de línea se guardan como espacios (el motivo sale en una línea en la lista, el cierre y los informes)
		function contarObsMov() {
			var n = $('#obsMov').val().length;
			$('#obsMovCuenta').text(n + ' / 100').toggleClass('al-limite', n >= 100);
		}
		$('#obsMov').on('input', contarObsMov);
		$('#btnMovimiento').on('click', function () {
			var datos = { tipo: $('input[name=tipoMov]:checked').val(), monto: Math.round(Number($('#montoMov').val())),
				observacion: $.trim($('#obsMov').val().replace(/\s+/g, ' ')).slice(0, 100) };
			if (!(datos.monto > 0)) { swal('Atención', 'Ingresa un monto mayor a cero', 'warning'); return; }
			if (!datos.observacion) { swal('Atención', 'Indica el motivo', 'warning'); return; }
			if (datos.tipo !== 'ingreso' && efectivoDisponible !== null && datos.monto > efectivoDisponible) {
				swal('Retiro', 'Solo hay ' + fmt(Math.max(0, efectivoDisponible)) + ' en efectivo en la caja: el retiro no puede ser mayor', 'warning');
				return;
			}
			var $b = $(this).prop('disabled', true);
			post('movimiento', datos).done(function () {
				toastr.success(datos.tipo === 'ingreso' ? 'Ingreso registrado' : 'Retiro registrado');
				$('#montoMov, #obsMov').val('');
				contarObsMov();
				cargarMovimientos();
				$('#modalMovimiento').modal('hide');   // v1.110.0: se vuelve donde estaba
			}).always(function () { $b.prop('disabled', false); });
		});

		// ---------------- devoluciones (nota de crédito interna) ----------------
		var devolucion = null;

		// anularTodo: anular un documento electrónico = nota de crédito por todo lo que queda (se puede ajustar)
		var devAnularTodo = false;
		function abrirDevolucion(idVenta, anularTodo) {
			devAnularTodo = !!anularTodo;
			devolucion = null;
			$('#devContenido').hide();
			$('#devMotivo').val('');
			$('#btnConfirmarDevolucion').prop('disabled', true);
			var $d = $('#devDocumento').empty();
			$.each(catalogo.documentos, function (i, d) { $d.append($('<option>').val(d.id_tdocumento).text(d.nombre)); });
			$d.val($('#cboDocumento').val());
			$('#devFolio').val('');
			$('#devBusqueda').toggle(!idVenta);
			$('#modalDevolucion').modal('show');
			if (idVenta) cargarDevolucion({ id_venta: idVenta });
		}

		function cargarDevolucion(params) {
			get('devolucionVenta', params).done(function (r) {
				devolucion = r;
				$('#devInfo').html('<b>' + esc(r.documento) + ' N° ' + esc(r.folio) + '</b> · ' + esc(r.fecha)
					+ (r.cliente ? ' · ' + esc(r.cliente) : '')
					+ '<br>Pagado ' + fmt(r.total) + ' en ' + esc($.map(r.pagos, function (p) { return p.nombre_fpago; }).join(', ') || '—')
					+ (r.monto_devuelto ? ' · <span class="text-danger">Ya devuelto ' + fmt(r.monto_devuelto) + '</span>' : '')
					+ '<br><small>Se emitirá: <b>' + (r.nc_electronica ? 'Nota de crédito electrónica (SII)' : 'Nota de crédito interna') + '</b></small>');
				var $t = $('#devLineas tbody').empty();
				$.each(r.lineas, function (i, l) {
					var entero = Math.round(l.cantidad) === l.cantidad;
					$t.append('<tr class="' + (l.disponible > 0 ? '' : 'agotada') + '"><td>' + esc(l.nombre) + '<br><small class="text-muted">' + fmt(l.bruto_un) + ' c/u'
						+ '<span class="visible-xs-inline"> · vendido ' + l.cantidad + (l.devuelto ? ' · devuelto ' + l.devuelto : '') + '</span></small></td>'
						+ '<td class="text-center hidden-xs">' + l.cantidad + '</td><td class="text-center hidden-xs">' + (l.devuelto || '—') + '</td>'
						+ '<td><input type="number" class="form-control input-sm dev-cant" data-i="' + i + '" min="0" max="' + l.disponible + '" step="' + (entero ? 1 : 0.001) + '" value="0"'
						+ (l.disponible > 0 ? '' : ' disabled') + '></td>'
						+ '<td class="caja-num dev-monto">$0</td></tr>');
				});
				// v1.111.1: sin elegir forma de pago: el servidor devuelve en las mismas con que se cobró
				$('#devContenido').show();
				if (r.disponible <= 0) toastr.info('Esta venta ya fue devuelta por completo');
				// Anular: queda marcado todo lo que se puede devolver
				if (devAnularTodo && r.disponible > 0) marcarDevTodo(true);
				calcularDevolucion();
			});
		}

		// Misma regla del servidor: precio con el descuento de la venta; si se devuelve todo lo que queda, lo pagado exacto
		function calcularDevolucion() {
			if (!devolucion) return;
			var subtotal = 0, completa = true, hay = false, nombres = [];
			$('#devLineas .dev-cant').each(function () {
				var l = devolucion.lineas[$(this).data('i')];
				var cant = Math.min(Math.max(Number($(this).val()) || 0, 0), l.disponible);
				if (cant + 0.0001 < l.disponible) completa = false;
				if (cant > 0) { hay = true; nombres.push((cant !== 1 ? cant + ' x ' : '') + l.nombre); }
				var bruto = Math.round(l.bruto_un * cant);
				subtotal += bruto;
				$(this).closest('tr').find('.dev-monto').text(fmt(Math.round(bruto * devolucion.factor)));
			});
			var total = !hay ? 0 : (completa ? devolucion.disponible : Math.min(devolucion.disponible, Math.round(subtotal * devolucion.factor)));
			// v1.111.1: el botón muestra si está todo marcado (y entonces quita todo)
			var todo = hay && completa;
			$('#btnDevTodo').toggleClass('marcado', todo).attr('aria-pressed', todo)
				.html(todo ? '<i class="fa fa-times"></i> <span>Quitar todo</span>' : '<i class="fa fa-check-square-o"></i> <span>Devolver todo</span>');
			$('#devTotal').text(fmt(total));
			$('#btnConfirmarDevolucion').prop('disabled', total <= 0);
			// v1.111.0: completa = se devuelve todo lo que queda (el documento queda en $0; al SII va como "anula documento");
			// parcial = solo lo marcado (al SII va como "corrige montos")
			var $a = $('#devAlcance').prop('hidden', total <= 0).removeClass('completa parcial');
			if (total <= 0) return;
			var antes = devolucion.monto_devuelto > 0 ? ' Ya tenía devoluciones por ' + fmt(devolucion.monto_devuelto) + '.' : '';
			if (completa) {
				$a.addClass('completa').html('<b><i class="fa fa-ban"></i> Anulación completa</b>Con esta nota de crédito el documento queda en $0.' + antes);
			} else {
				$a.addClass('parcial').html('<b><i class="fa fa-adjust"></i> Devolución parcial</b>Solo por: ' + esc(nombres.join(', ')) + '.' + antes);   // v1.111.2: sin "Quedan $X sin devolver" (pedido del usuario)
			}
		}

		$('#btnDevolucionBuscar').on('click', function () { abrirDevolucion(0); });
		$('#tablaVentas').on('click', '.devolver', function () { abrirDevolucion($(this).data('id'), !!$(this).data('anular')); });
		$('#modalDevolucion').on('shown.bs.modal', function () {
			if ($('#devBusqueda').is(':visible')) $('#devFolio').focus();
		});
		$('#devBusqueda').on('submit', function (e) {
			e.preventDefault();
			var folio = Number($('#devFolio').val());
			if (!(folio > 0)) { toastr.warning('Ingresa el folio'); return; }
			$('#devContenido').hide();
			cargarDevolucion({ id_tdocumento: $('#devDocumento').val(), folio: folio });
		});
		// v1.111.4 (pedido del usuario): la cantidad se corrige al escribirla: sin ceros a la izquierda ("02"), sin negativos,
		// entera si el producto se vendió en unidades y nunca mayor que lo que queda por devolver (avisa si se pasa)
		function corregirCantDev($i, alSalir) {
			if (!devolucion) return;
			var l = devolucion.lineas[$i.data('i')];
			var txt = $.trim(String($i.val()));
			if (txt === '') { if (alSalir) $i.val(0); return; }
			var n = Number(txt);
			if (!isFinite(n) || n < 0) n = 0;
			if (Math.round(l.cantidad) === l.cantidad) n = Math.floor(n);
			else n = Math.round(n * 1000) / 1000;
			if (n > l.disponible) {
				n = l.disponible;
				toastr.warning('De ' + l.nombre + ' se puede devolver como máximo ' + l.disponible, '', { timeOut: 2500, preventDuplicates: true });
				$i.addClass('dev-cant-error');
				setTimeout(function () { $i.removeClass('dev-cant-error'); }, 900);
			}
			// Mientras se escribe un decimal ("0.") no se toca; al salir del campo queda el número limpio
			if (String(n) !== txt && (alSalir || n !== Number(txt) || /^-|^0\d/.test(txt) || Math.round(l.cantidad) === l.cantidad)) $i.val(n);
		}
		$('#devLineas').on('input', '.dev-cant', function () { corregirCantDev($(this), false); calcularDevolucion(); });
		$('#devLineas').on('blur', '.dev-cant', function () { corregirCantDev($(this), true); calcularDevolucion(); });
		// v1.111.1: "Devolver todo" marca todas las cantidades; si ya estaba todo marcado, lo quita
		function marcarDevTodo(marcar) {
			$('#devLineas .dev-cant:enabled').each(function () { $(this).val(marcar ? devolucion.lineas[$(this).data('i')].disponible : 0); });
			calcularDevolucion();
		}
		$('#btnDevTodo').on('click', function () {
			if (devolucion) marcarDevTodo(!$(this).hasClass('marcado'));
		});

		$('#btnConfirmarDevolucion').on('click', function () {
			if (!devolucion) return;
			var motivo = $.trim($('#devMotivo').val());
			if (!motivo) { toastr.warning('Indica el motivo de la devolución'); $('#devMotivo').focus(); return; }
			var datos = {
				id_venta: devolucion.id_venta,
				motivo: motivo,
				lineas: []
			};
			$('#devLineas .dev-cant').each(function () {
				var cant = Number($(this).val()) || 0;
				if (cant > 0) datos.lineas.push({ id_detalle_venta: devolucion.lineas[$(this).data('i')].id_detalle_venta, cantidad: cant });
			});
			var $b = $(this).prop('disabled', true);
			enviarConAutorizacion(function (aut) {
				datos.autorizacion = aut;
				return $.ajax({ url: base + 'devolver', type: 'POST', contentType: 'application/json', data: JSON.stringify(datos), dataType: 'json' });
			}, function (r) {
				$b.prop('disabled', false);
				$('#modalDevolucion').modal('hide');
				$('#ventaOkTitulo').text('Devolución registrada');
				$('#btnNuevaVenta').text('Listo');
				mostrarResultadoDte(r.dte);
				$('#ventaOkDoc').text(r.documento + (r.folio ? ' N° ' + r.folio : '') + ' · ' + fmt(r.total) + ' en ' + r.forma_pago);
				// v1.111.1: solo la parte en efectivo se entrega en la mano
				$('#ventaOkVuelto').text(r.entregar > 0 ? 'Entregar al cliente: ' + fmt(r.entregar) : '');
				$('#ventaOkTicket').attr('href', base + 'ticket/' + r.id_venta + '?imprimir=1');
				$('#ventaOkPdf').attr('href', base + 'pdf/' + r.id_venta);
				$('#modalVentaOk').modal('show');
				// v1.111.3 (pedido del usuario): la anulación siempre sale impresa y en 80 mm. Si este computador usa 58 mm,
				// el ancho se pone en 80 solo para esta impresión y después vuelve al que tenía.
				var papelAntes = papelTicket();
				var fijarPapel = function (p) { document.cookie = 'caja_papel=' + p + '; path=/; max-age=315360000; SameSite=Lax'; };
				if (papelAntes !== '80') fijarPapel('80');
				var listoImp = bloquearImpresion('Imprimiendo documento…');
				imprimirTicket(r.id_venta, function () {
					if (papelAntes !== '80') setTimeout(function () { fijarPapel(papelAntes); }, 3000);
					if (listoImp) listoImp();
				});
				if ($('#tabVentas').hasClass('active')) cargarVentas();
				cargarEstado();
			}, function () { $b.prop('disabled', false); });
		});

