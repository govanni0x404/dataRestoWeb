		// ---------------- cierre ----------------
		function cargarCierre() {
			avisarEsperasCierre();
			cargarEstado().done(function () {
				if (!resumen) return;
				var r = resumen;
				// Cierre ciego: no se muestra nada que permita saber cuánto efectivo debería haber (total de ventas, lo cobrado
				// en efectivo ni el efectivo esperado). El cajero cuenta y escribe lo que hay; la diferencia se calcula al cerrar.
				// v1.82.0 (pedido del usuario): diseño más limpio. Arriba las 3 cifras clave; abajo grupos cortos con los ceros en
				// gris; si un grupo no tuvo nada, una sola línea lo dice.
				$('#cierreFondo').text(fmt(r.fondo));
				$('#cierreDocs').text(r.cantidad_ventas);
				$('#cierrePropinas').text(fmt(r.propinas));
				// v1.85.0: Configuraciones > "Las propinas con tarjeta se pagan en efectivo desde la caja" desmarcada
				var tarjetaAparte = r.propinas_tarjeta_caja === false;
				$('#cierrePropinasNota').text(tarjetaAparte ? 'de caja solo las de efectivo' : 'se pagan desde la caja');
				$('#cierrePropinasEfectivo').toggle(tarjetaAparte);
				function fila(nombre, valor, opc) {
					opc = opc || {};
					var cero = !Number(opc.numero !== undefined ? opc.numero : valor);
					var monto = opc.texto !== undefined ? opc.texto : (opc.resta && !cero ? '-' + fmt(Math.abs(valor)) : fmt(valor));
					return '<div class="cierre-fila' + (cero ? ' cero' : '') + (opc.resta && !cero ? ' resta' : '') + '"><span>' + esc(nombre)
						+ (opc.nota ? '<small class="cierre-nota-fila">' + esc(opc.nota) + '</small>' : '') + '</span><b>' + monto + '</b></div>';
				}
				function grupo(titulo, filas, vacio) {
					var hay = $.grep(filas, function (f) { return f.indexOf('cierre-fila cero') < 0; }).length;
					return '<div class="cierre-grupo"><h5>' + esc(titulo) + '</h5>' + (hay ? filas.join('') : '<div class="cierre-vacio">' + esc(vacio) + '</div>') + '</div>';
				}
				var html = grupo('Ajustes a la venta', [
					fila('Devoluciones' + (r.cantidad_devoluciones ? ' (' + r.cantidad_devoluciones + ')' : ''), r.devoluciones, { resta: true }),
					fila('Descuentos otorgados', r.descuentos),
					fila('Cortesías', r.cortesias),
					fila('Ventas anuladas', r.anuladas, { texto: String(r.anuladas) })
				], 'Sin devoluciones, descuentos, cortesías ni anulaciones');
				html += grupo('Entradas y salidas de dinero', [
					fila('Pagos de créditos recibidos', r.pagos_credito || 0),
					fila('Ingresos de caja', r.ingresos, { nota: r.pagos_credito ? 'Incluye los pagos de crédito en efectivo' : '' }),
					fila('Retiros de caja', r.egresos, { resta: true })
				], 'Sin ingresos, retiros ni pagos de créditos');
				// v1.125.1: Formas de pago > efectivo con "Es consolidado en caja": el recuadro trae lo que debería haber (sin cierre ciego)
				var efectivoSistema = r.efectivo_consolidado === true && r.efectivo_esperado !== undefined && r.efectivo_esperado !== null;
				var formas = [];
				$.each(r.por_forma_pago, function (i, f) {
					// v1.125.1: efectivo con "Es consolidado en caja": se muestra lo cobrado (el recuadro trae lo que debería haber)
					if (f.efectivo && efectivoSistema && f.monto !== null && f.monto !== undefined) { formas.push(fila(f.nombre, f.monto, { numero: 1, nota: 'Lo trae el sistema',
						texto: fmt(f.monto) + (f.propina ? ' <small>+ ' + fmt(f.propina) + ' propina</small>' : '') })); return; }
					if (f.efectivo) { formas.push(fila(f.nombre, 0, { numero: 1, texto: '<span class="cierre-tenue">Se cuenta en caja</span>' })); return; }
					// 19-11-2026: lo fiado lo pone el sistema (no hay comprobantes que contar)
					if (f.credito) { formas.push(fila(f.nombre, f.monto + f.propina, { numero: 1, nota: 'A crédito, lo pone el sistema' })); return; }
					// v1.125.0: forma de pago sin "Es consolidado en caja" (Formas de pago): tampoco se muestra su monto, el cajero lo declara abajo
					if (!f.cortesia && f.consolidado === false) { formas.push(fila(f.nombre, 0, { numero: 1, texto: '<span class="cierre-tenue">Se declara al lado</span>' })); return; }
					formas.push(fila(f.nombre, f.monto, { numero: 1, nota: f.cortesia ? 'No se rinde' : '',
						texto: fmt(f.monto) + (f.propina ? ' <small>+ ' + fmt(f.propina) + ' propina</small>' : '') }));
				});
				html += grupo('Recaudado por forma de pago', formas, 'Todavía no hay pagos en este turno');
				$('#resumenCierre').html(html);

				var $d = $('#declaradoOtros').empty();
				$.each(r.por_forma_pago, function (i, f) {
					if (f.efectivo || f.cortesia || f.credito) return;
					// v1.125.0: Formas de pago > "Es consolidado en caja": marcada, viene con lo del sistema; desmarcada, en 0 y el cajero lo escribe
					var llenar = f.consolidado !== false;
					$d.append('<div class="cierre-comprobante"><span>' + esc(f.nombre) + (f.propina ? '<small>Con propina</small>' : '') + '</span>'
						+ '<div class="input-group"><span class="input-group-addon">$</span><input type="number" step="1" class="form-control declarado" data-id="' + f.id_fpago
						+ '" value="' + (llenar ? (f.monto + f.propina) : '') + '" placeholder="0" inputmode="numeric" aria-label="' + esc(f.nombre) + '"></div></div>');
				});
				$('#pasoComprobantes').prop('hidden', !$d.children().length);
				// lo escribe el cajero (cierre ciego); v1.125.1: con el efectivo consolidado viene escrito lo que debería haber
				$('#efectivoContado').val(efectivoSistema ? Math.round(Number(r.efectivo_esperado)) : '');
				$('#cierreAyudaCiego').prop('hidden', efectivoSistema);
				$('#cierreAyudaConsolidado').prop('hidden', !efectivoSistema);
				// v1.121.0: el aviso de qué contar dice el fondo y los retiros del turno (ya descontados: no se vuelven a restar)
				$('#cierreAvisoFondo').text(fmt(r.fondo));
				$('#cierreAvisoRetiros').prop('hidden', !(Number(r.egresos) > 0)).find('b').text(fmt(r.egresos || 0));
				calcularDiferencia();
				setTimeout(function () { $('#efectivoContado').focus(); }, 200);
			});
		}

		// Cierre ciego: solo lo que declara el cajero (lo esperado y la diferencia no se muestran antes de cerrar)
		function calcularDiferencia() {
			if (!resumen) return;
			var declarado = Number($('#efectivoContado').val()) || 0;
			$('.declarado').each(function () { declarado += Number($(this).val()) || 0; });
			$('#lblDeclarado').text(fmt(declarado));
		}

		$('#lnkCierre').on('shown.bs.tab', cargarCierre);
		// Botón "Cerrar caja" de la franja de arriba: va al cierre (si hay una mesa abierta en su panel, primero se cierra el panel)
		$('#btnIrCierre').on('click', function () {
			if (drawerMesaAbierto()) { toastr.info('Cierra primero el panel de la mesa'); return; }
			if ($('#tabCierre').hasClass('active')) cargarCierre(); else $('#lnkCierre').tab('show');
		});
		// 19-11-2026 (auditoría): ¿mandar los comprobantes (cierre, informe X, anulación, pago de crédito) por el agente de
		// este equipo? Entonces el servidor responde {local, destino, operaciones} y aquí se imprimen.
		function comprobanteLocal() { return impresionLocalActiva() && !!window.ImpresionLocal ? 1 : 0; }
		/** imp = respuesta de impresión del servidor. Si es local la imprime por el agente; devuelve true si se encargó. */
		function imprimirComprobanteLocal(imp, que) {
			if (!imp || !imp.local || !imp.destino) return false;
			ImpresionLocal.imprimir(imp.destino, imp.operaciones || []).then(function (res) {
				toastr.success(que + ' enviado a la impresora (' + res.impresora + ')', '', { timeOut: 2500 });
			}, function (e) {
				toastr.error(textoPlano(ImpresionLocal.mensaje(e)), que + ' sin imprimir', { timeOut: 12000, closeButton: true });
			});
			return true;
		}
		// Cierre / informe X a la impresora del cierre (Configuraciones > Impresora para cierre de caja); si no se puede, en pantalla
		function imprimirCierre(idCaja) {
			// v1.69.1 (foto del usuario: el cierre salía en letra de texto, desordenado, y la boleta con su diseño): con
			// "Boletas, precuentas y comandas con el diseño de la página", el cierre sale igual que la boleta, como imagen de
			// la página del cierre (cierreTicket). Se empieza a dibujar mientras se pide la impresora. Si la imagen no se
			// puede hacer, sale en texto como antes.
			var url = base + 'cierreTicket/' + idCaja;
			var prep = conImagen() ? prepararImagen(url) : null;
			$.ajax({ url: base + 'imprimirCierre', type: 'POST', dataType: 'json', data: { id_caja: idCaja, local: comprobanteLocal() } })
				.done(function (r) {
					if (prep && r && r.local && r.destino) {
						imprimirComoImagen(url, r.destino, 1, function () { return ImpresionLocal.imprimir(r.destino, r.operaciones || []); }, prep)
							.then(function (res) {
								toastr.success('Cierre enviado a la impresora' + (res && res.impresora ? ' (' + res.impresora + ')' : ''), '', { timeOut: 2500 });
							}, function (e) {
								toastr.error(textoPlano(ImpresionLocal.mensaje(e)), 'Cierre sin imprimir', { timeOut: 12000, closeButton: true });
							});
						return;
					}
					if (imprimirComprobanteLocal(r, 'Cierre')) return;
					if (r.ok) toastr.success('Cierre enviado a la impresora', '', { timeOut: 2500 });
					else {
						if (r.detalle && !r.navegador) toastr.error('Cierre: ' + r.detalle, '', { timeOut: 9000 });
						if (r.navegador) imprimir(base + 'cierreTicket/' + idCaja);
					}
				})
				.fail(function () { imprimir(base + 'cierreTicket/' + idCaja); });
		}
		$(document).on('click', '#btnAbrirGaveta', function () {
			var $b = $(this).prop('disabled', true);
			// 19-11-2026: con la impresión en este equipo, la gaveta la abre el agente local (el servidor no llega a la impresora)
			var local = impresionLocalActiva() && !!window.ImpresionLocal;
			enviarConAutorizacion(function (aut) {
				return $.ajax({ url: base + 'abrirGaveta', type: 'POST', dataType: 'json', data: { autorizacion: aut, local: local ? 1 : 0 } });
			}, function (r) {
				if (r && r.local && r.destino) {
					ImpresionLocal.imprimir(r.destino, [{ accion: 'abrir_gaveta', valor: '' }], { tiempo: 15000 }).then(function () {
						toastr.success('Gaveta abierta', '', { timeOut: 2000 });
					}, function (e) {
						toastr.error(textoPlano(ImpresionLocal.mensaje(e)), 'No se pudo abrir la gaveta', { timeOut: 12000, closeButton: true });
					}).then(function () { $b.prop('disabled', false); });
					return;
				}
				toastr.success('Gaveta abierta', '', { timeOut: 2000 });
				$b.prop('disabled', false);
			}, function () { $b.prop('disabled', false); });
		});
		// v1.82.0 (pedido del usuario): se quitó el botón "Informe X" del cierre; el comprobante de cierre se imprime al cerrar
		$('#tabCierre').on('input', 'input', calcularDiferencia);

		// ---------------- inventario de insumos al cierre ----------------
		// Los insumos marcados con "Inventario en cierre de turno" se cuentan antes de cerrar la caja: lo contado
		// reemplaza al stock del sistema (lo hace el servidor al cerrar). Aquí solo se pide y se compara.
		var invFilas = [];
		function fmtInv(n) { return String(restoCortar3(n)).replace('.', ','); }   // v1.98.0: hasta 3 decimales, sin redondear
		function numInv(v) { v = String(v).replace(',', '.').trim(); return v === '' || isNaN(Number(v)) || Number(v) < 0 ? null : Number(v); }

		function actualizarFilaInv($tr) {
			var f = invFilas[$tr.data('i')], c = numInv($tr.find('.inv-contado').val());
			var $d = $tr.find('.inv-dif').removeClass('cero mas menos');
			if (c === null) { $d.text('—'); return; }
			var dif = Math.round((c - f.stock) * 1000) / 1000;
			$d.addClass(dif === 0 ? 'cero' : (dif < 0 ? 'menos' : 'mas')).text((dif > 0 ? '+' : '') + fmtInv(dif));
		}
		function actualizarResumenInv() {
			var faltan = 0, difs = 0;
			$('#invCierreFilas tr[data-i]').each(function () {
				var c = numInv($(this).find('.inv-contado').val());
				if (c === null) { faltan++; return; }
				if (Math.round((c - invFilas[$(this).data('i')].stock) * 1000) !== 0) difs++;
			});
			$('#invCierreResumen').toggleClass('listo', faltan === 0)
				.text(faltan ? 'Faltan ' + faltan + ' por contar' : (difs ? difs + ' con diferencia' : 'Sin diferencias'));
		}

		$('#invCierreFilas').on('input', '.inv-contado', function () {
			$(this).removeClass('falta');
			actualizarFilaInv($(this).closest('tr'));
			actualizarResumenInv();
		}).on('keydown', '.inv-contado', function (e) {
			if (e.which !== 13) return;
			e.preventDefault();
			var $sig = $('#invCierreFilas .inv-contado').eq($('#invCierreFilas .inv-contado').index(this) + 1);
			if ($sig.length) $sig.focus().select(); else $('#btnInvCierreContinuar').click();
		});

		// Pide el inventario (si hay insumos marcados) y llama a continuar(inventario) con {clave: cantidad};
		// sin insumos marcados continúa directo con {}. Cancelar el cuadro no cierra nada.
		// Mesas con pedido y ventas en espera deben resolverse antes del cierre. El servidor también lo exige.
		function pedirInventarioCierre(continuar) {
			cargarEsperas().done(function () {
				var pendientes = esperasDisponible ? $.grep(esperas, function (e) { return e.bloquea_cierre; }) : [];
				if (pendientes.length) {
					swal({
						title: 'Hay ventas en espera',
						text: 'No se puede cerrar la caja con ventas en espera pendientes: ' + $.map(pendientes, function (e) { return e.nombre; }).join(', ')
							+ '. Cárgalas y cóbralas, o anúlalas.',
						type: 'warning',
						showCancelButton: true,
						confirmButtonText: 'Ver ventas en espera',
						cancelButtonText: 'Cerrar'
					}, function (ok) { if (ok) setTimeout(abrirEsperas, 150); });
					return;
				}
				cargarMesas().always(function () {
					// v1.86.0 (pedido del usuario): la caja se cierra aunque queden mesas con pedido. Solo se avisa al confirmar:
					// siguen abiertas y lo que se cobre en el turno siguiente cuenta en ese turno.
					var conPedido = $.map($.grep(mesasLista || [], function (m) { return m.con_pedido; }), function (m) { return nombreMesa(m.id_mesa); });
					// v1.61.0: documentos que no tomaron folio. Con Configuraciones > Cierre de caja > "No cerrar la caja con
					// documentos pendientes de envío al SII" no se cierra (el servidor también lo impide); sin ella, se avisa al confirmar
					$.ajax({ url: base + 'dtePendientes', dataType: 'json', cache: false }).always(function (r) {
						var dte = r && r.pendientes ? r.pendientes : [];
						var nombres = $.map(dte, function (d) { return d.documento + ' de las ' + d.hora; });
						if (dte.length && catalogo && catalogo.config.cierre_sin_dte) {
							swal({
								title: 'Hay documentos pendientes de envío',
								text: 'No se puede cerrar la caja con documentos que no tomaron folio: ' + nombres.slice(0, 8).join(', ')
									+ (nombres.length > 8 ? ' y ' + (nombres.length - 8) + ' más' : '') + '. Reenvíalos al SII y vuelve a cerrar.',
								type: 'warning',
								showCancelButton: true,
								confirmButtonText: 'Ver pendientes',
								cancelButtonText: 'Cerrar'
							}, function (ok) { if (ok) setTimeout(abrirDocumentos, 150); });   // v1.109.0: Opciones > Pendientes SII
							return;
						}
						pedirInventarioCierreTras(function (inventario) { continuar(inventario, nombres, conPedido); });
					});
				});
			});
		}
		function pedirInventarioCierreTras(continuar) {
			get('inventarioCierre').done(function (r) {
				invFilas = r.insumos || [];
				if (!invFilas.length) { continuar({}); return; }
				var html = '', bodega = null;
				$.each(invFilas, function (i, f) {
					if (f.bodega !== bodega) { bodega = f.bodega; html += '<tr class="inv-bodega"><td colspan="4"><i class="fa fa-archive"></i> ' + esc(f.bodega) + '</td></tr>'; }
					html += '<tr data-i="' + i + '"><td><span class="inv-nombre">' + esc(f.nombre) + '</span>' + (f.umedida ? '<span class="inv-unidad">' + esc(f.umedida) + '</span>' : '') + '</td>'
						+ '<td class="inv-stock">' + fmtInv(f.stock) + '</td>'
						+ '<td><input type="text" inputmode="decimal" autocomplete="off" class="form-control inv-contado" placeholder="0"></td>'
						+ '<td class="inv-dif">—</td></tr>';
				});
				$('#invCierreFilas').html(html);
				var listo = null;
				$('#btnInvCierreContinuar').off('click').on('click', function () {
					var inv = {}, primero = null;
					$('#invCierreFilas tr[data-i]').each(function () {
						var $in = $(this).find('.inv-contado'), c = numInv($in.val());
						if (c === null) { $in.addClass('falta'); if (!primero) primero = $in; return; }
						inv[invFilas[$(this).data('i')].clave] = Math.round(c * 1000) / 1000;
					});
					if (primero) { primero.focus(); toastr.warning('Ingresa la cantidad contada de todos los insumos (0 si no queda nada)'); return; }
					listo = inv;
					$('#modalInventarioCierre').modal('hide');
				});
				$('#modalInventarioCierre').off('shown.bs.modal hidden.bs.modal')
					.on('shown.bs.modal', function () { $('#invCierreFilas .inv-contado').first().focus(); })
					// Se continúa recién al terminar de cerrar el cuadro, para no encimar el aviso de confirmación
					.on('hidden.bs.modal', function () { if (listo) { var inv = listo; listo = null; continuar(inv); } })
					.modal('show');
				actualizarResumenInv();
			});
		}

		$('#btnCerrarCaja').on('click', function () {
			var efectivo = $('#efectivoContado').val();
			if (efectivo === '' || Number(efectivo) < 0) { swal('Atención', 'Ingresa el efectivo contado', 'warning'); return; }
			// Cierre ciego: cada forma de pago se declara (0 si no hubo); en blanco no se da por cero.
			// 19-11-2026 (auditoría): se acepta un total negativo (ej. una devolución con tarjeta mayor que lo vendido con ella)
			var $sinDeclarar = $('.declarado').filter(function () { return $.trim($(this).val()) === '' || isNaN(Number($(this).val())); }).first();
			if ($sinDeclarar.length) {
				// v1.125.0: el nombre sale del aria-label del recuadro (antes se buscaba un label que no existe y quedaba en blanco)
				swal('Atención', 'Ingresa el total de ' + ($sinDeclarar.attr('aria-label') || 'cada forma de pago') + ' (0 si no hubo)', 'warning');
				$sinDeclarar.focus();
				return;
			}
			var datos = { efectivo_contado: Math.round(Number(efectivo)) };
			$('.declarado').each(function () { datos['declarado[' + $(this).data('id') + ']'] = Math.round(Number($(this).val()) || 0); });
			pedirInventarioCierre(function (inventario, dtePendientes, mesasAbiertas) {
			$.each(inventario, function (clave, cant) { datos['inventario[' + clave + ']'] = cant; });
			var conInventario = !$.isEmptyObject(inventario);
			swal({
				title: '¿Cerrar la caja?',
				// v1.121.0: se repite qué es el efectivo contado, para revisar antes de cerrar (cierre 1656: retiros restados dos veces)
				text: 'Efectivo contado: ' + fmt(datos.efectivo_contado) + '. Debe ser todo lo que hay en la gaveta, con el fondo'
					+ (resumen && Number(resumen.egresos) > 0 ? ' y sin restar los retiros (' + fmt(resumen.egresos) + '), que el sistema ya descontó.' : '.')
					+ ' Después de cerrar no podrás registrar más ventas en esta caja.'
					// v1.86.0: las mesas abiertas no impiden el cierre; se cobran en el turno siguiente
					+ (mesasAbiertas && mesasAbiertas.length ? (mesasAbiertas.length === 1 ? ' Queda 1 mesa abierta (' : ' Quedan ' + mesasAbiertas.length + ' mesas abiertas (')
						+ mesasAbiertas.slice(0, 8).join(', ') + (mesasAbiertas.length > 8 ? '…' : '')
						+ (mesasAbiertas.length === 1 ? '): sigue abierta y se cobra en el próximo turno.' : '): siguen abiertas y se cobran en el próximo turno.') : '')
					+ (conInventario ? ' El stock de los insumos contados quedará igual a lo que ingresaste.' : '')
					// v1.61.0: sin la opción de bloqueo, se avisa cuántos documentos quedan sin folio y dónde reenviarlos
					+ (dtePendientes && dtePendientes.length ? (dtePendientes.length === 1 ? ' Queda 1 documento pendiente de envío al SII (' : ' Quedan ' + dtePendientes.length + ' documentos pendientes de envío al SII (')
						+ dtePendientes.slice(0, 8).join(', ') + (dtePendientes.length > 8 ? '…' : '') + '): después se reenvían desde Opciones > Pendientes SII.' : ''),
				type: 'warning',
				showCancelButton: true,
				closeOnConfirm: false,
				confirmButtonText: 'Cerrar caja',
				cancelButtonText: 'Cancelar'
			}, function (ok) {
				if (!ok || cerrandoCaja) return;
				cerrandoCaja = true;
				var idCaja = resumen.id_caja;
				var cierreTermica = catalogo && catalogo.config.imprimir_cierre_termica;
				// Configuraciones > Cierre de caja detallado: abre el informe PDF al cerrar
				var cierrePdf = !catalogo || catalogo.config.cierre_detallado !== false;
				post('cerrar', datos).always(function () { cerrandoCaja = false; }).done(function (r) {
					// Como el POS: si Configuraciones lo indica, el cierre sale también en la térmica
					if (cierreTermica) imprimirCierre(idCaja);
					if (r.correo) {
						if (r.correo.ok) toastr.success('Cierre enviado por correo', '', { timeOut: 4000 });
						else toastr.error('Correo del cierre: ' + r.correo.detalle, '', { timeOut: 9000 });
					}
					var inv = r.inventario && r.inventario.insumos
						? ' Inventario: ' + r.inventario.insumos + ' insumo(s) actualizado(s)' + (r.inventario.con_diferencia ? ', ' + r.inventario.con_diferencia + ' con diferencia.' : ', sin diferencias.') : '';
					swal({ title: 'Caja cerrada', text: 'Diferencia: ' + fmt(r.diferencia) + '.' + inv, type: 'success' }, function () {
						// Informe de cierre con el reporte existente (si Configuraciones lo pide: cierre de caja detallado)
						if (cierrePdf) $.redirect("<?php echo base_url(); ?>index.php/CierresDeCaja/cierreCajaPDF", { id_caja: idCaja }, 'POST', '_blank');
						limpiarVenta();
						catalogo = null;
						$('#panelCaja a[href="#tabVenta"]').tab('show');
						cargarEstado();
					});
				});
			});
			});
		});

