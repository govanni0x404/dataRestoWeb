		// ---------------- v1.27.0: aviso de stock bajo ----------------
		// Franja roja arriba (#stockBajo) con los insumos que llegaron a su stock mínimo (Insumos > stock mínimo).
		// Solo avisa: no tapa nada, no impide vender y se puede cerrar con la X (vuelve si cambia la lista).
		// Para no tocar la impresión: se consulta sola (global: false, sin aviso de carga), unos segundos DESPUÉS de cada
		// venta o envío a la mesa, al abrir la Caja y cada 3 minutos. Caja::stockBajo suelta la sesión al tiro.
		(function () {
			if (GARZON) return;   // v1.77.0: el aviso de stock bajo es para la caja
			var $b = $('#stockBajo'), cerrada = '', ultima = '', timer = null, pidiendo = false;
			function cantidad(n, u) {
				var t = String(restoCortar3(n)).replace('.', ',');   // v1.98.0: hasta 3 decimales, sin redondear
				return t + (u ? ' ' + u.toLowerCase() : '');
			}
			// v1.102.0 (pedido del usuario: "se ve mucho texto, no hay alguna forma de ordenarlo"): una línea corta con los
			// totales (sin stock / bajo el mínimo) y los primeros nombres; "Ver detalle" abre tarjetas ordenadas, agotados primero,
			// con lo que queda, el mínimo y una barra. Lo abierto o cerrado se recuerda en este navegador.
			var abierto = false;
			try { abierto = localStorage.getItem('restoWeb.stockBajoAbierto') === '1'; } catch (e) {}
			function pintar(lista) {
				var firma = $.map(lista, function (i) { return i.id_insumo + ':' + i.saldo; }).join('|');
				ultima = firma;
				if (!lista.length || firma === cerrada) { $b.hide().empty(); return; }
				var agotados = $.grep(lista, function (x) { return x.saldo <= 0; }), bajos = $.grep(lista, function (x) { return x.saldo > 0; });
				var orden = agotados.concat(bajos);
				var $res = $('<div class="sb-resumen">').append($('<b class="sb-titulo">').text('Stock bajo'));
				if (agotados.length) $res.append($('<span class="sb-pill agotado">').text(agotados.length + ' sin stock'));
				if (bajos.length) $res.append($('<span class="sb-pill">').text(bajos.length + ' bajo el mínimo'));
				var nombres = $.map(orden.slice(0, 4), function (x) { return x.nombre; }).join(', ') + (orden.length > 4 ? ' y ' + (orden.length - 4) + ' más' : '');
				$res.append($('<span class="sb-nombres">').attr('title', $.map(orden, function (x) { return x.nombre; }).join(', ')).text(nombres));
				var $det = $('<div class="sb-detalle">').prop('hidden', !abierto);
				$.each(orden, function (i, x) {
					var agotado = x.saldo <= 0, pct = x.minimo > 0 ? Math.max(0, Math.min(100, x.saldo / x.minimo * 100)) : 0;
					$det.append($('<div class="sb-item">').toggleClass('agotado', agotado).append(
						$('<b>').attr('title', x.nombre).text(x.nombre),
						$('<small>').text(agotado ? 'Sin stock · mínimo ' + cantidad(x.minimo, x.unidad)
							: 'Quedan ' + cantidad(x.saldo, '') + ' de ' + cantidad(x.minimo, x.unidad)),
						$('<span class="sb-barra" aria-hidden="true">').append($('<i>').css('width', pct + '%'))));
				});
				var $ver = $('<button type="button" class="sb-ver">').attr('aria-expanded', abierto ? 'true' : 'false')
					.html(abierto ? 'Ocultar <i class="fa fa-chevron-up"></i>' : 'Ver detalle <i class="fa fa-chevron-down"></i>');
				$b.empty().append($('<div class="sb-fila">').append('<i class="fa fa-exclamation-triangle sb-ico" aria-hidden="true"></i>', $res, $ver,
					$('<button type="button" class="sb-cerrar" title="Ocultar este aviso" aria-label="Ocultar el aviso de stock bajo">&times;</button>')), $det).show();
			}
			$b.on('click', '.sb-ver', function () {
				abierto = !abierto;
				try { localStorage.setItem('restoWeb.stockBajoAbierto', abierto ? '1' : '0'); } catch (e) {}
				$b.find('.sb-detalle').prop('hidden', !abierto);
				$(this).attr('aria-expanded', abierto ? 'true' : 'false')
					.html(abierto ? 'Ocultar <i class="fa fa-chevron-up"></i>' : 'Ver detalle <i class="fa fa-chevron-down"></i>');
			});
			function cargar() {
				if (pidiendo || document.hidden) return;
				pidiendo = true;
				$.ajax({ url: base + 'stockBajo', dataType: 'json', global: false })
					.done(function (r) { pintar((r && r.insumos) || []); })
					.always(function () { pidiendo = false; });
			}
			function luego(ms) {
				clearTimeout(timer);
				timer = setTimeout(cargar, ms);
			}
			$b.on('click', '.sb-cerrar', function () { cerrada = ultima; $b.hide(); });
			// Después de vender o enviar a la mesa (el stock bajó): espera 5 s para que la impresión termine primero
			$(document).ajaxComplete(function (e, xhr, o) {
				if (o && /\/(vender|enviarMesa|deliveryGuardar|deliveryCobrar|anular)(\?|$)/.test(o.url || '')) luego(5000);
			});
			document.addEventListener('visibilitychange', function () { if (!document.hidden) luego(1500); });
			setInterval(cargar, 180000);
			luego(3000);
		})();
