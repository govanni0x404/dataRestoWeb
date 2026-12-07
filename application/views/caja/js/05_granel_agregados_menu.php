		// ---------------- producto a granel (12-11-2026) ----------------
		// Fraccionable + "Pedir cantidad en venta" (Carta): en venta directa se pregunta cuánto, por valor (lo que marca la
		// balanza, en pesos) o por peso. Los números van con coma de miles y punto decimal; los campos son de texto (no
		// type=number, que falla en algunos navegadores). El total es el mismo que calcula el carro y el servidor:
		// redondeo de precio × cantidad, con la cantidad en gramos (3 decimales).
		function pideValorOPeso(id) { var p = producto(id); return !!(p && p.fraccion && p.pedir_cantidad); }
		var pesable = null;   // {id, precio, unidad, modo: 'valor' | 'peso', cantidad}
		var PES_MAX = 9999;   // misma cantidad máxima que acepta el servidor
		function milesComa(n, dec) {
			var partes = (dec ? Number(n).toFixed(dec) : String(Math.round(n))).split('.');
			return partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (partes[1] ? '.' + partes[1] : '');
		}
		function pesoTexto(q) { return milesComa(q, 3); }
		function pesosTexto(n) { return '$' + milesComa(n, 0); }
		// "1,234.5" -> 1234.5 (la coma es solo separador de miles); vacío o inválido -> NaN
		function numeroDe(texto) {
			var t = String(texto == null ? '' : texto).replace(/,/g, '').trim();
			if (t === '' || t === '.' || !/^\d*\.?\d*$/.test(t)) return NaN;
			return Number(t);
		}
		// Formatea mientras se escribe: solo dígitos y un punto, miles con coma, máximo `dec` decimales; conserva el cursor
		function formatearEntrada(el, dec) {
			var v = el.value, pos = el.selectionStart == null ? v.length : el.selectionStart;
			var antes = v.slice(0, pos).replace(/[^0-9.]/g, '').length;
			var limpio = v.replace(/[^0-9.]/g, '');
			if (!dec) limpio = limpio.replace(/\./g, '');
			else {
				var i = limpio.indexOf('.');
				if (i >= 0) limpio = limpio.slice(0, i + 1) + limpio.slice(i + 1).replace(/\./g, '').slice(0, dec);
			}
			var partes = limpio.split('.');
			var ent = partes[0].replace(/^0+(?=\d)/, '');
			if (partes.length > 1 && ent === '') ent = '0';
			var txt = ent.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (partes.length > 1 ? '.' + partes[1] : '');
			if (txt !== v) {
				el.value = txt;
				var n = 0, k = 0;
				while (k < txt.length && n < antes) { if (/[0-9.]/.test(txt.charAt(k))) n++; k++; }
				try { el.setSelectionRange(k, k); } catch (e) { /* sin cursor */ }
			}
		}
		function totalPesable(cantidad) { return Math.round(pesable.precio * cantidad); }   // igual que lineasBrutas()
		// Por valor: el peso (en gramos) cuyo total queda más cerca del monto pedido (si empatan, el menor)
		function pesoParaMonto(monto) {
			var g = Math.floor(monto / pesable.precio * 1000), mejor = null;
			$.each([g, g + 1], function (i, gr) {
				if (gr < 1) return;
				var q = gr / 1000, dif = Math.abs(totalPesable(q) - monto);
				if (!mejor || dif < mejor.dif) mejor = { q: q, dif: dif };
			});
			return mejor ? mejor.q : 0;
		}
		function modoPesable(modo) {
			if (modo === 'valor' && !(pesable.precio > 0)) modo = 'peso';   // sin precio solo se puede por peso
			pesable.modo = modo;
			$('#modalPesable .pes-modo button').each(function () { $(this).toggleClass('activo', $(this).data('modo') === modo).attr('aria-selected', $(this).data('modo') === modo); });
			$('#modalPesable .pes-modo button[data-modo="valor"]').prop('disabled', !(pesable.precio > 0));
			var porValor = modo === 'valor';
			$('#pesableEtiqueta').text(porValor ? 'Valor a vender (lo que marca la balanza)' : 'Peso a vender');
			$('#pesablePre').text(porValor ? '$' : '');
			$('#pesableSuf').text(porValor ? '' : pesable.unidad);
			$('#pesableEntrada').toggleClass('sin-unidad', porValor);
			$('#txtPesable').attr('placeholder', porValor ? '0' : '0.000').val('');
			$('#pesableResEtiqueta').text(porValor ? 'Peso' : 'Total a cobrar');
			calcularPesable();
			setTimeout(function () { $('#txtPesable').focus(); }, 0);
		}
		function calcularPesable() {
			var porValor = pesable.modo === 'valor', txt = $.trim($('#txtPesable').val());
			var n = numeroDe(txt), msg = '', nota = '';
			pesable.cantidad = 0;
			if (txt !== '' && !(n > 0)) msg = porValor ? 'Ingresa un valor mayor a cero' : 'Ingresa un peso mayor a cero';
			else if (n > 0 && porValor) {
				var q = pesoParaMonto(n);
				if (!(q > 0)) msg = 'El valor no alcanza para 1 gramo (' + pesosTexto(pesable.precio) + ' por ' + pesable.unidad + ')';
				else if (q > PES_MAX) msg = 'El valor es demasiado alto (máximo ' + milesComa(PES_MAX, 0) + ' ' + pesable.unidad + ')';
				else {
					pesable.cantidad = q;
					var total = totalPesable(q);
					if (total !== Math.round(n)) nota = 'Se cobra ' + pesosTexto(total) + ': el peso se redondea al gramo.';
				}
			} else if (n > 0) {
				if (n < 0.001) msg = 'El peso mínimo es 0.001 ' + pesable.unidad;
				else if (n > PES_MAX) msg = 'El peso es demasiado alto (máximo ' + milesComa(PES_MAX, 0) + ' ' + pesable.unidad + ')';
				else pesable.cantidad = Math.round(n * 1000) / 1000;
			}
			$('#pesableEntrada').toggleClass('pes-error', !!msg);
			$('#pesableMsg').text(msg);
			$('#pesableNota').text(nota);
			$('#pesableRes').text(!pesable.cantidad ? '—'
				: (porValor ? pesoTexto(pesable.cantidad) + ' ' + pesable.unidad : pesosTexto(totalPesable(pesable.cantidad))));
			$('#btnConfirmarPesable').prop('disabled', !(pesable.cantidad > 0)).html('<i class="fa fa-check"></i> Agregar'
				+ (pesable.cantidad > 0 ? ' ' + pesosTexto(totalPesable(pesable.cantidad)) : ''));
		}
		function abrirPesable(id) {
			var p = producto(id);
			pesable = { id: id, precio: Number(p.precio) || 0, unidad: (p.umedida || 'kg').toLowerCase(), modo: 'valor', cantidad: 0 };
			$('#pesableTitulo').text(p.nombre);
			$('#pesablePrecio').text(pesosTexto(pesable.precio) + ' por ' + pesable.unidad);
			modoPesable('valor');
			$('#modalPesable').modal('show');
		}
		function confirmarPesable() {
			if (!pesable || !(pesable.cantidad > 0)) return;
			var id = pesable.id, q = pesable.cantidad;
			$('#modalPesable').modal('hide');
			agregar(id, [], '', q);
		}
		$('#modalPesable .pes-modo').on('click', 'button', function () {
			if (!$(this).prop('disabled')) modoPesable($(this).data('modo'));
		});
		$('#txtPesable').on('keydown', function (e) {
			if (e.which === 13) { e.preventDefault(); confirmarPesable(); return; }
			// La coma de miles la pone el campo. Una coma escrita (o la tecla decimal del teclado numérico) se toma como el
			// punto decimal en el peso; en el valor no hay decimales.
			if (e.key === ',' || e.key === '.' || e.code === 'NumpadDecimal') {
				e.preventDefault();
				if (pesable.modo === 'valor' || this.value.indexOf('.') >= 0) return;
				var ini = this.selectionStart == null ? this.value.length : this.selectionStart, fin = this.selectionEnd == null ? ini : this.selectionEnd;
				this.value = this.value.slice(0, ini) + '.' + this.value.slice(fin);
				try { this.setSelectionRange(ini + 1, ini + 1); } catch (er) { /* sin cursor */ }
				$(this).trigger('input');
			}
		}).on('input', function (e) {
			// Teclados de celular (sin keydown útil): una coma recién escrita en el peso es el punto decimal
			var oe = e.originalEvent || {}, c = this.selectionStart;
			if (pesable.modo === 'peso' && oe.data === ',' && c > 0 && this.value.charAt(c - 1) === ',') {
				var yaTiene = this.value.indexOf('.') >= 0;
				this.value = this.value.slice(0, c - 1) + (yaTiene ? '' : '.') + this.value.slice(c);
				try { this.setSelectionRange(yaTiene ? c - 1 : c, yaTiene ? c - 1 : c); } catch (er) { /* sin cursor */ }
			}
			formatearEntrada(this, pesable.modo === 'valor' ? 0 : 3);
			calcularPesable();
		});
		$('#btnConfirmarPesable').on('click', confirmarPesable);
		$('#modalPesable').on('shown.bs.modal', function () { $('#txtPesable').focus(); })
			.on('hidden.bs.modal', function () { pesable = null; $('#buscarProducto').focus(); });

		// ---------------- agregados y mensajes ----------------
		function abrirOpciones(id, indice) {
			if (sushiDe(id)) { abrirSushi(id, indice); return; }   // v1.25.0
			var p = producto(id);
			var linea = indice === null ? null : carro[indice];
			opcionEdicion = { id_producto: id, indice: indice };
			$('#opcionesTitulo').text(p.nombre);
			$('#btnConfirmarOpciones').text(linea ? 'Guardar' : 'Agregar');

			// v1.24.0: menú: por cada categoría sus productos, con la cantidad elegida (lo de la línea al editarla)
			opcionesMenu = menuDe(id);
			$('#opcionesMenu').toggle(!!opcionesMenu);
			menuElegido = {}; menuNotas = {};
			if (opcionesMenu && linea && linea.menu) $.each(linea.menu, function (i, e) { menuElegido[e.id] = e.cantidad; if (e.nota) menuNotas[e.id] = e.nota; });
			pintarMenuOpciones();

			var ags = agregadosDe(id);
			// v1.24.3: sin límite de agregados por producto (pedido del usuario)
			$('#opcionesAgregados').toggle(ags.length > 0);
			// v1.24.9: con muchos agregados (o un menú) la ventana se ensancha y van en cuadrícula hacia el lado
			$('#modalOpciones').toggleClass('opciones-ancho', ags.length > 4 || mensajesDe(id).length > 6 || !!opcionesMenu);
			// v1.30.3: máximo de agregados de este producto (Carta > Agregados); 0 = sin límite
			// v1.35.0: el orden en que se marcan importa: los primeros (hasta el máximo) van sin costo y los que siguen,
			// si "Agregados extra" está activado, van como extra con su precio extra. Al editar: primero los sin costo.
			agOrden = linea ? $.grep(linea.agregados, function (x) { return $.inArray(x, linea.extras || []) < 0; }).concat(linea.extras || []) : [];
			var itemAg = function (a) {
				var marcado = linea && $.inArray(a.id_agregado, linea.agregados) >= 0;
				// 19-11-2026: cada agregado marcado puede llevar su propio mensaje para la comanda (ej. Palta: sin sal)
				var notaAg = linea && linea.notas_agregados ? (linea.notas_agregados[a.id_agregado] || '') : '';
				// Estructura del tema (checkbox-success): el input va antes del label
				return '<div class="ag-item' + (marcado ? ' marcado' : '') + '" data-id="' + a.id_agregado + '"><div class="checkbox checkbox-success"><input type="checkbox" class="chk-agregado" id="ag' + a.id_agregado + '" value="' + a.id_agregado + '"' + (marcado ? ' checked' : '') + '>'
					+ '<label for="ag' + a.id_agregado + '">' + esc(a.nombre) + ' <span class="valor"></span>' + (sinStock(a.id_producto) ? ' <span class="op-sin-stock" title="Venta según stock: no le alcanza el stock para 1 unidad">sin stock</span>' : '') + '</label></div>'
					+ '<input type="text" class="form-control input-sm ag-nota" data-id="' + a.id_agregado + '" maxlength="60" placeholder="Mensaje para ' + esc(a.nombre) + ' (opcional)" value="' + esc(notaAg) + '"' + (marcado ? '' : ' style="display:none"') + '></div>';
			};
			// v1.35.0 (pedido del usuario): con "Categorías de agregados" activado, cada categoría en su cuadro con su nombre
			var grupos = gruposAgregados(ags, p);   // 05-12-2026: también con reglas propias del producto
			$('#listaAgregados').toggleClass('con-categorias', !!grupos).html(!grupos ? $.map(ags, itemAg).join('') : $.map(grupos, function (g) {
				return '<div class="ag-cat ag-color-' + g.color + '" data-cat="' + g.id + '"><div class="ag-cat-titulo"><span>' + esc(g.nombre) + '</span><small class="ag-cat-regla"></small></div>'
					+ '<div class="ag-cat-lista">' + $.map(g.agregados, itemAg).join('') + '</div></div>';
			}).join(''));
			limitarAgregados();

			// La nota guarda las indicaciones elegidas + el texto libre, separados por coma
			var partes = linea && linea.nota ? linea.nota.split(', ') : [];
			var msgs = mensajesDe(id);
			$('#opcionesMensajes').toggle(msgs.length > 0);
			$('#listaMensajes').html($.map(msgs, function (m, i) {
				var marcado = $.inArray(m.mensaje, partes) >= 0;
				return '<div class="checkbox checkbox-success"><input type="checkbox" class="chk-mensaje" id="msg' + i + '" data-i="' + i + '"' + (marcado ? ' checked' : '') + '>'
					+ '<label for="msg' + i + '">' + esc(m.mensaje) + '</label></div>';
			}).join(''));
			var textos = $.map(msgs, function (m) { return m.mensaje; });
			$('#txtNotaProducto').val($.grep(partes, function (x) { return $.inArray(x, textos) < 0; }).join(', '));
			precioOpciones();
			$('#modalOpciones').modal('show');
		}

		function precioOpciones() {
			var p = producto(opcionEdicion.id_producto);
			var precio = p.precio;
			var cl = clasificarAgregados(p, agOrden);   // v1.35.1: con extras con cobro, solo los extra cobran
			$('#listaAgregados .chk-agregado:checked').each(function () { precio += valorAgregadoOpciones(p, cl, agregado(Number(this.value))); });
			// v1.24.0: adicionales de lo elegido del menú
			if (opcionesMenu) $.each(menuElegido, function (idDet, q) { var o = opcionMenu(opcionesMenu, Number(idDet)); if (o) precio += o.adicional * q; });
			$('#opcionesPrecio').text(fmt(precio));
		}

		// ---- v1.24.0: armar el menú ----
		var opcionesMenu = null, menuElegido = {};   // menú del producto abierto en Opciones y {id_detalle: cantidad}
		var menuNotas = {};   // v1.39.7 (pedido del usuario): comentario de cada producto elegido {id_detalle: texto}; sale en la comanda
		function reglaCategoria(c) {
			if (c.max === 1) return 'Elige 1';
			if (c.min > 0 && c.max > 0) return c.min === c.max ? 'Elige ' + c.max : 'Elige de ' + c.min + ' a ' + c.max;
			if (c.max > 0) return 'Hasta ' + c.max;
			if (c.min > 0) return 'Mínimo ' + c.min;
			return 'Opcional';
		}
		function elegidosEn(c) {
			var n = 0;
			$.each(c.opciones, function (i, o) { n += menuElegido[o.id] || 0; });
			return n;
		}
		function pintarMenuOpciones() {
			if (!opcionesMenu) { $('#listaMenu').empty(); return; }
			$('#listaMenu').html($.map(opcionesMenu.categorias, function (c) {
				var n = elegidosEn(c), falta = c.estricto && n < c.min, completa = (c.max > 0 && n >= c.max) || (!c.max && n >= Math.max(1, c.min));
				return '<div class="menu-cat' + (falta ? ' falta' : (completa ? ' completa' : '')) + '" data-cat="' + c.id + '">'
					+ '<div class="menu-cat-titulo"><span>' + esc(c.nombre) + '</span><small>' + esc(reglaCategoria(c)) + (c.estricto ? ' (obligatorio)' : '') + ' · ' + n + (c.max ? '/' + c.max : '') + '</small></div>'
					+ $.map(c.opciones, function (o) {
						var q = menuElegido[o.id] || 0;
						return '<div class="menu-op' + (q ? ' elegida' : '') + '" data-id="' + o.id + '" data-cat="' + c.id + '">'
							+ '<span class="nombre">' + esc(o.nombre) + (o.adicional ? ' <span class="adicional">+' + fmt(o.adicional) + '</span>' : '') + (sinStock(o.id_producto) ? ' <span class="op-sin-stock">sin stock</span>' : '') + '</span>'
							+ (q ? '<input type="text" class="form-control input-sm menu-nota" maxlength="80" placeholder="Comentario (ej: sin cebolla)" value="' + esc(menuNotas[o.id] || '') + '" aria-label="Comentario de ' + esc(o.nombre) + '">' : '')
							+ (c.max === 1 ? '<i class="fa ' + (q ? 'fa-dot-circle-o' : 'fa-circle-o') + '"></i>'
								: '<span class="menu-cant"><button type="button" class="btn btn-default btn-xs menu-menos"' + (q ? '' : ' disabled') + '><i class="fa fa-minus"></i></button><b>' + q + '</b>'
									+ '<button type="button" class="btn btn-default btn-xs menu-mas"><i class="fa fa-plus"></i></button></span>')
							+ '</div>';
					}).join('') + '</div>';
			}).join(''));
			precioOpciones();
		}
		function categoriaMenu(idCat) {
			return $.grep(opcionesMenu ? opcionesMenu.categorias : [], function (c) { return c.id === idCat; })[0];
		}
		// Elegir: en una categoría de "elige 1" se cambia la elección; en las demás se suma, sin pasar del máximo
		// v1.39.7: el comentario se escribe sin volver a pintar (no pierde el foco) y al tocarlo no cambia la elección
		$('#listaMenu').on('input', '.menu-nota', function () {
			var id = Number($(this).closest('.menu-op').data('id')), t = $.trim($(this).val());
			if (t) menuNotas[id] = t; else delete menuNotas[id];
		}).on('click keydown', '.menu-nota', function (e) { e.stopPropagation(); });
		$('#listaMenu').on('click', '.menu-op', function (e) {
			if ($(e.target).closest('.menu-nota').length) return;
			var c = categoriaMenu(Number($(this).data('cat'))), id = Number($(this).data('id'));
			if (!c) return;
			var menos = $(e.target).closest('.menu-menos').length > 0;
			if (c.max === 1) {
				var ya = !!menuElegido[id];
				$.each(c.opciones, function (i, o) { delete menuElegido[o.id]; });
				if (!ya) menuElegido[id] = 1;
			} else if (menos) {
				if (menuElegido[id] > 1) menuElegido[id]--; else delete menuElegido[id];
			} else {
				if (c.max > 0 && elegidosEn(c) >= c.max) { toastr.warning('En ' + c.nombre + ' se pueden elegir hasta ' + c.max); return; }
				menuElegido[id] = (menuElegido[id] || 0) + 1;
			}
			pintarMenuOpciones();
		});
		/** Lo elegido del menú [{id, cantidad}] en el orden del menú; null si falta algo obligatorio (avisa) */
		function eleccionMenuOpciones() {
			if (!opcionesMenu) return [];
			var res = [], error = null;
			$.each(opcionesMenu.categorias, function (i, c) {
				var n = elegidosEn(c);
				if (!error && c.estricto && n < c.min) error = 'En ' + c.nombre + ' hay que elegir ' + (c.min === 1 ? '1 producto' : 'al menos ' + c.min);
				if (!error && c.max > 0 && n > c.max) error = 'En ' + c.nombre + ' se pueden elegir hasta ' + c.max;
				$.each(c.opciones, function (j, o) {
					if (!menuElegido[o.id]) return;
					var e = { id: o.id, cantidad: menuElegido[o.id] };
					if (menuNotas[o.id]) e.nota = menuNotas[o.id];   // v1.39.7
					res.push(e);
				});
			});
			if (error) { toastr.warning(error); return null; }
			if (!res.length) { toastr.warning('Elige los productos del menú'); return null; }
			return res;
		}

		// v1.24.9: tocar cualquier parte de la tarjeta del agregado lo marca o desmarca (menos su mensaje)
		$('#listaAgregados').on('click', '.ag-item', function (e) {
			if ($(e.target).closest('input, label, .ag-nota').length) return;
			if ($(this).hasClass('bloqueado')) { toastr.warning(motivoBloqueoAgregado(Number($(this).data('id')))); return; }
			$(this).find('.chk-agregado').trigger('click');
		});
		// v1.30.3: con el máximo del producto alcanzado, los demás agregados quedan sin poder marcarse
		// v1.35.0 (pedido del usuario): ...salvo que "Agregados extra" esté activado: entonces se pueden sumar como extra,
		// con su precio extra, hasta el máximo de extras del producto. Con "Categorías de agregados", cada categoría tiene
		// además su propio máximo (Carta > Agregados del producto).
		var agOrden = [];   // ids de los agregados marcados, en el orden en que se marcaron
		var plural = function (n, t) { return n + ' ' + t + (n === 1 ? '' : 's'); };
		function cfgAg() { return (catalogo && catalogo.config) || {}; }
		function conCategoriasAg() { return !!cfgAg().agregados_categorias; }
		// 05-12-2026 (combos y tamaños): topes y mínimos propios del producto por categoría (Carta > Agregados del producto)
		function reglasAg(p) { var r = catalogo && catalogo.reglas_agregados; return (p && r && r[p.id_producto]) || null; }
		function reglaCatAg(p, cat) { var r = reglasAg(p); return (r && cat && r[cat]) || null; }
		/** Las categorías se usan con «Categorías de agregados» (Configuraciones) o si el producto tiene reglas propias */
		function usaCategoriasAg(p) { return conCategoriasAg() || !!reglasAg(p); }
		function productoOpciones() { return opcionEdicion ? producto(opcionEdicion.id_producto) : null; }
		function categoriaAg(a, p) { return usaCategoriasAg(p || productoOpciones()) ? Number(a.id_categoria) || 0 : 0; }
		// v1.35.1: el máximo por categoría es uno solo (Configuraciones); 0 = sin límite. 05-12-2026: el del producto manda
		function limiteCategoriaAg(p, cat) {
			var r = reglaCatAg(p, cat);
			if (r && Number(r.max) > 0) return Number(r.max);
			return cat && conCategoriasAg() ? Number(cfgAg().max_categoria_agregados) || 0 : 0;
		}
		/** 05-12-2026: cuántos hay que elegir de la categoría (0 = opcional), sin pasar de los que el producto ofrece */
		function minimoCategoriaAg(p, cat) {
			var r = reglaCatAg(p, cat), min = r ? Number(r.min) || 0 : 0;
			if (!min || !p) return 0;
			var hay = $.grep(agregadosDe(p.id_producto), function (a) { return Number(a.id_categoria) === Number(cat); }).length;
			return Math.min(min, hay);
		}
		/** 05-12-2026: lo que falta elegir para cumplir los mínimos del producto; null si está todo */
		function faltaMinimoAg(p, marcados) {
			var r = reglasAg(p), falta = null;
			if (!r || maxAg(p) === 0) return null;
			$.each(r, function (cat, regla) {
				var min = minimoCategoriaAg(p, Number(cat));
				if (!min || falta) return;
				var n = $.grep(marcados, function (id) { var a = agregado(id); return a && Number(a.id_categoria) === Number(cat); }).length;
				if (n < min) {
					var g = $.grep((catalogo.categorias_agregados || []), function (x) { return x.id === Number(cat); })[0];
					falta = 'En ' + (g ? g.nombre : 'una categoría') + ' hay que elegir ' + (min === 1 ? '1' : 'al menos ' + min);
				}
			});
			return falta;
		}
		/** 05-12-2026: categoría de «elige 1» por regla del producto: al tocar otra opción se cambia (como un radio) */
		function unoPorCategoriaAg(p, cat) { var r = reglaCatAg(p, cat); return !!(r && Number(r.max) === 1); }
		/** 05-12-2026 (disponibilidad por opción): producto «venta según stock» sin stock para 1 unidad (solo aviso) */
		function sinStock(idProducto) { return !!(catalogo && catalogo.sin_stock && $.inArray(Number(idProducto), catalogo.sin_stock) >= 0); }
		/** v1.35.2: el producto cobra solo los extras (su casilla "Extras con cobro" + la opción encendida + un máximo) */
		function modoExtrasAg(p) { return !!(p && p.extras && cfgAg().agregados_extra && (Number(p.max_agregados) || 0) > 0); }
		/** v1.43.0: máximo del producto: -1 = sin límite, 0 = ninguno (0 es 0), N = hasta N (Carta > Agregados) */
		function maxAg(p) { var m = p ? Number(p.max_agregados) : -1; return isNaN(m) ? -1 : m; }
		/** v1.43.0: un solo agregado (sin "Permite varios agregados" o máximo 1): al tocar otro se cambia, no se bloquea */
		function unoSoloAg(p) { return maxAg(p) === 1 && !modoExtrasAg(p); }
		/** Grupos [{id, nombre, color, agregados}] en el orden de las categorías (los sin categoría al final); null = sin cuadros */
		function gruposAgregados(ags, p) {
			if (!usaCategoriasAg(p || productoOpciones())) return null;
			var cats = (catalogo && catalogo.categorias_agregados) || [], grupos = [], sinCat = [];
			$.each(cats, function (i, c) {
				var de = $.grep(ags, function (a) { return Number(a.id_categoria) === c.id; });
				if (de.length) grupos.push({ id: c.id, nombre: c.nombre, color: i % 6, agregados: de });
			});
			$.each(ags, function (i, a) { if (!$.grep(grupos, function (g) { return g.id === Number(a.id_categoria); }).length) sinCat.push(a); });
			if (!grupos.length) return null;
			if (sinCat.length) grupos.push({ id: 0, nombre: 'Otros agregados', color: 'otros', agregados: sinCat });
			return grupos;
		}
		/**
		 * v1.35.2 (pedido del usuario): de los marcados (en su orden), van como extra los que llegan con el máximo total ya
		 * lleno. El máximo por categoría es un tope fijo (cuenta también los extras) y nunca hace que uno vaya como extra.
		 */
		function clasificarAgregados(p, orden) {
			var max = maxAg(p), r = { extra: {}, gratis: 0, porCat: {}, extras: 0 };
			$.each(orden, function (i, id) {
				var a = agregado(id);
				if (!a) return;
				var c = categoriaAg(a, p);
				r.porCat[c] = (r.porCat[c] || 0) + 1;
				if (max >= 0 && r.gratis >= max) { r.extra[id] = true; r.extras++; }
				else r.gratis++;
			});
			return r;
		}
		/** Si este agregado (sin marcar) entraría como extra con lo ya marcado */
		function seriaExtra(p, cl, a) { var max = maxAg(p); return max >= 0 && cl.gratis >= max; }
		/** Si la categoría de este agregado ya llegó a su máximo */
		function categoriaLlena(p, cl, a) { var c = categoriaAg(a, p), lc = limiteCategoriaAg(p, c); return lc > 0 && (cl.porCat[c] || 0) >= lc; }
		function puedeSumarExtra(p, cl) { var mx = Number(cfgAg().max_extras_agregados) || 0; return modoExtrasAg(p) && (mx === 0 || cl.extras < mx); }
		/** Lo que cobra un agregado marcado: con extras con cobro, solo los extra (su valor); si no, su valor */
		function valorAgregadoOpciones(p, cl, a) { return !modoExtrasAg(p) ? a.valor : (cl.extra[a.id_agregado] ? a.valor : 0); }
		function motivoBloqueoAgregado(id) {
			var p = producto(opcionEdicion.id_producto), a = agregado(id), cl = clasificarAgregados(p, agOrden);
			var max = maxAg(p), c = categoriaAg(a, p), lc = limiteCategoriaAg(p, c);
			if (max === 0) return 'Este producto no lleva agregados';   // v1.43.0: 0 es 0
			if (categoriaLlena(p, cl, a)) {
				var g0 = $.grep((catalogo.categorias_agregados || []), function (x) { return x.id === c; })[0];
				return 'En ' + (g0 ? g0.nombre : 'esta categoría') + ' se pueden elegir hasta ' + lc + ': quita uno para elegir otro';
			}
			if (modoExtrasAg(p)) return 'Ya se sumaron ' + plural(Number(cfgAg().max_extras_agregados) || 0, 'agregado') + ' extra, el máximo: quita uno para elegir otro';
			if (lc > 0 && (cl.porCat[c] || 0) >= lc) {
				var g = $.grep((catalogo.categorias_agregados || []), function (x) { return x.id === c; })[0];
				return 'En ' + (g ? g.nombre : 'esta categoría') + ' se pueden elegir hasta ' + lc + ': quita uno para elegir otro';
			}
			return 'Este producto permite elegir hasta ' + plural(max, 'agregado') + ': quita uno para elegir otro';
		}
		function limitarAgregados() {
			var p = opcionEdicion ? producto(opcionEdicion.id_producto) : null;
			if (!p) return;
			var cl = clasificarAgregados(p, agOrden), extraOk = puedeSumarExtra(p, cl), modo = modoExtrasAg(p), max = maxAg(p), uno = unoSoloAg(p);
			$('#listaAgregados .chk-agregado').each(function () {
				var a = agregado(Number(this.value)), $it = $(this).closest('.ag-item');
				var esExtra = this.checked ? !!cl.extra[a.id_agregado] : seriaExtra(p, cl, a);
				// 05-12-2026: en una categoría de «elige 1» del producto no se bloquea: se cambia la elección
				var catLlena = !this.checked && categoriaLlena(p, cl, a) && !unoPorCategoriaAg(p, categoriaAg(a, p));
				if (catLlena) esExtra = false;   // la categoría llena es un tope: no se ofrece como extra
				var bloquear = catLlena || (!this.checked && esExtra && !extraOk && !uno);   // v1.43.0: con uno solo se cambia, no se bloquea
				$(this).prop('disabled', bloquear);
				$it.toggleClass('bloqueado', bloquear).toggleClass('es-extra', this.checked && esExtra).toggleClass('seria-extra', !this.checked && esExtra && extraOk);
				// v1.35.1: con extras con cobro, lo que cabe va sin costo y el extra cobra su valor
				var html = '';
				if (modo && esExtra && (extraOk || this.checked)) html = '<span class="ag-extra-tag">Extra</span>' + (a.valor ? ' +' + fmt(a.valor) : '');
				else if (!modo && a.valor) html = '+' + fmt(a.valor);
				$it.find('.valor').html(html);
			});
			var total = $('#listaAgregados .chk-agregado').length, textos = [];
			if (max === 0) textos.push('Este producto no lleva agregados');
			else if (uno) textos.push('Elige 1');
			else if (max > 0 && (total > max || modo)) textos.push('Elige hasta ' + max + (modo ? ' sin costo' : '') + ' · ' + cl.gratis + '/' + max);
			if (modo) {
				var mx = Number(cfgAg().max_extras_agregados) || 0;
				textos.push(cl.extras ? plural(cl.extras, 'extra') + (mx ? ' de ' + mx : '') + ' con cobro' : 'después ' + (mx ? (mx === 1 ? '1 extra' : 'hasta ' + mx + ' extras') : 'extras') + ' con cobro');
			}
			$('#opcionesMaxAgregados').text(textos.join(' · '));
			$('#listaAgregados .ag-cat').each(function () {
				var c = Number($(this).data('cat')), lc = limiteCategoriaAg(p, c), n = cl.porCat[c] || 0;
				var nEx = $(this).find('.ag-item.es-extra').length;
				// 05-12-2026: con mínimo propio del producto (obligatorio)
				var mn = minimoCategoriaAg(p, c), txt;
				if (mn > 0 && lc === mn) txt = 'Elige ' + mn + ' (obligatorio) · ' + n + '/' + mn;
				else if (mn > 0 && lc > mn) txt = 'Elige de ' + mn + ' a ' + lc + ' · ' + n + '/' + lc;
				else if (mn > 0) txt = 'Elige al menos ' + mn + ' · ' + n;
				else txt = lc > 0 ? 'Elige hasta ' + lc + ' · ' + n + '/' + lc : (n ? n + ' elegido' + (n === 1 ? '' : 's') : 'Opcional');
				$(this).toggleClass('completa', lc > 0 && n >= lc).toggleClass('falta', mn > 0 && n < mn).find('.ag-cat-regla')
					.text(txt + (nEx ? ' · ' + plural(nEx, 'extra') : ''));
			});
		}
		$('#listaAgregados').on('change', '.chk-agregado', function () {
			var p = producto(opcionEdicion.id_producto), id = Number(this.value);
			if (this.checked) {
				// v1.43.0: un solo agregado: el nuevo reemplaza al que estaba marcado (como elegir una opción)
				if (unoSoloAg(p)) {
					var este = this;
					$('#listaAgregados .chk-agregado:checked').each(function () {
						if (this === este) return;
						this.checked = false;
						$(this).closest('.ag-item').removeClass('marcado').find('.ag-nota').hide();
					});
					agOrden = [];
				}
				// 05-12-2026: categoría de «elige 1» del producto: el nuevo reemplaza al de esa categoría
				var catNueva = categoriaAg(agregado(id), p);
				if (catNueva && unoPorCategoriaAg(p, catNueva)) {
					var esteCat = this;
					$('#listaAgregados .chk-agregado:checked').each(function () {
						if (this === esteCat) return;
						var otro = agregado(Number(this.value));
						if (!otro || categoriaAg(otro, p) !== catNueva) return;
						this.checked = false;
						$(this).closest('.ag-item').removeClass('marcado').find('.ag-nota').hide();
						var idOtro = Number(this.value);
						agOrden = $.grep(agOrden, function (x) { return x !== idOtro; });
					});
				}
				var cl = clasificarAgregados(p, agOrden);
				if (categoriaLlena(p, cl, agregado(id)) || (seriaExtra(p, cl, agregado(id)) && !puedeSumarExtra(p, cl))) {
					this.checked = false;
					toastr.warning(motivoBloqueoAgregado(id));
					return;
				}
				if ($.inArray(id, agOrden) < 0) agOrden.push(id);
			} else agOrden = $.grep(agOrden, function (x) { return x !== id; });
			$(this).closest('.ag-item').toggleClass('marcado', this.checked).find('.ag-nota').toggle(this.checked);
			limitarAgregados();
			precioOpciones();
		});

		$('#btnConfirmarOpciones').on('click', function () {
			var id = opcionEdicion.id_producto;
			var menuSel = eleccionMenuOpciones();   // v1.24.0
			if (menuSel === null) return;
			var ags = $('#listaAgregados .chk-agregado:checked').map(function () { return Number(this.value); }).get();
			// 05-12-2026: mínimos por categoría del producto (ej. acompañamiento obligatorio)
			var faltaMin = faltaMinimoAg(producto(id), ags);
			if (faltaMin) { toastr.warning(faltaMin); return; }
			// v1.30.3 / v1.35.0: lo que pasa del máximo (total o de su categoría) va como extra, si está activado
			agOrden = $.grep(agOrden, function (x) { return $.inArray(x, ags) >= 0; }).concat($.grep(ags, function (x) { return $.inArray(x, agOrden) < 0; }));
			var clAg = clasificarAgregados(producto(id), agOrden), extras = $.grep(ags, function (x) { return !!clAg.extra[x]; });
			if (extras.length && !puedeSumarExtra(producto(id), { extras: extras.length - 1 })) { toastr.warning(motivoBloqueoAgregado(extras[extras.length - 1])); return; }
			var msgs = mensajesDe(id);
			var partes = $('#listaMensajes .chk-mensaje:checked').map(function () { return msgs[$(this).data('i')].mensaje; }).get();
			var libre = $.trim($('#txtNotaProducto').val());
			if (libre) partes.push(libre);
			var nota = partes.join(', ');
			var notasAg = {};
			$('#listaAgregados .chk-agregado:checked').each(function () {
				var t = $.trim($(this).closest('.ag-item').find('.ag-nota').val());
				if (t) notasAg[this.value] = t.slice(0, 60);
			});
			if (opcionEdicion.indice === null) {
				agregar(id, ags, nota, undefined, notasAg, menuSel, undefined, extras);
			} else {
				carro[opcionEdicion.indice].agregados = ags.slice().sort(function (a, b) { return a - b; });
				carro[opcionEdicion.indice].extras = extras.sort(function (a, b) { return a - b; });   // v1.35.0
				carro[opcionEdicion.indice].nota = nota;
				carro[opcionEdicion.indice].notas_agregados = notasAg;
				carro[opcionEdicion.indice].menu = menuSel;
				renderCarro();
			}
			$('#modalOpciones').modal('hide');
		});

		$('#modalOpciones').on('shown.bs.modal', function () { $('#txtNotaProducto').focus(); })
			.on('keydown', '#txtNotaProducto, .ag-nota', function (e) { if (e.which === 13) $('#btnConfirmarOpciones').click(); })
			.on('hidden.bs.modal', function () { $('#buscarProducto').focus(); });

