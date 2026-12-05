		// ---------------- monitor de cocina (KDS) en la Caja (05-12-2026) ----------------
		// Pestaña «Cocina» del panel de la venta directa (pedidos de venta directa y tótem) y botón «Cocina» de Mesas (pedidos de
		// mesa, más el estado en cada mesa del plano). Solo si la sucursal de la caja tiene el monitor vinculado con ese canal
		// (Caja/kdsPedidos → Kds_resto::pedidosCaja); si no, no se ve nada. Se actualiza cada 10 s con la página a la vista.
		// Los estados llegan del KDS por el webhook (ApiKds): recibido → preparando → listo; entregado o anulado sale de la lista.
		var kds = { directa: null, mesas: null, porMesa: {}, cargando: false, ultima: 0 };
		var KDS_ESTADOS = {
			listo: { txt: 'Listo', icono: 'fa-check' },
			preparando: { txt: 'Preparando', icono: 'fa-fire' },
			recibido: { txt: 'En cocina', icono: 'fa-cutlery' },
			programado: { txt: 'Programado', icono: 'fa-clock-o' },
			enviando: { txt: 'Enviando', icono: 'fa-paper-plane-o' },
			error: { txt: 'No se envió', icono: 'fa-exclamation-triangle' }
		};
		var KDS_ORDEN = { listo: 0, error: 1, preparando: 2, recibido: 3, programado: 4, enviando: 5 };
		function kdsHace(seg) {
			var m = Math.floor((Number(seg) || 0) / 60);
			if (m < 1) return 'recién';
			return m < 60 ? 'hace ' + m + ' min' : 'hace ' + Math.floor(m / 60) + ' h ' + (m % 60) + ' min';
		}
		function kdsPedidoHtml(p) {
			var e = KDS_ESTADOS[p.estado] || KDS_ESTADOS.recibido;
			var items = $.map(p.items || [], function (it) {
				var ic = it.estado === 'listo' ? 'fa-check' : (it.estado === 'preparando' ? 'fa-fire' : 'fa-circle-thin');
				return '<li class="' + esc(it.estado) + '"><i class="fa ' + ic + '" aria-hidden="true"></i><span>' + esc(fmtCant(it.cantidad)) + ' × ' + esc(it.nombre)
					+ (it.extra ? ' <small>+ ' + esc(it.extra) + '</small>' : '') + (it.nota ? ' <small>(' + esc(it.nota) + ')</small>' : '') + '</span></li>';
			}).join('');
			return '<div class="kds-ped kds-' + esc(p.estado) + '">'
				+ '<div class="kds-ped-cab"><span class="kds-ped-num">' + esc(p.numero || ('Pedido ' + p.id)) + '</span>'
				+ '<span class="kds-ped-hora">' + esc(p.hora) + ' · ' + esc(kdsHace(p.segundos)) + '</span>'
				+ '<span class="kds-estado kds-' + esc(p.estado) + '"><i class="fa ' + e.icono + '" aria-hidden="true"></i>' + esc(e.txt) + '</span></div>'
				+ (items ? '<ul class="kds-ped-items">' + items + '</ul>' : '')
				+ (p.estado === 'error' ? '<div class="kds-ped-error"><span>' + esc(p.error || 'El monitor de cocina no respondió') + '</span>'
					+ '<button type="button" class="btn btn-default btn-xs" data-kds-reintentar="' + Number(p.id) + '"><i class="fa fa-repeat"></i> Reintentar</button></div>' : '')
				+ '</div>';
		}
		function kdsResumen(t) {
			if (!t.pedidos.length) return '';
			var n = {}, partes = [];
			$.each(t.pedidos, function (i, p) { n[p.estado] = (n[p.estado] || 0) + 1; });
			$.each(['listo', 'preparando', 'recibido', 'programado', 'enviando', 'error'], function (i, k) {
				if (n[k]) partes.push(n[k] + ' ' + KDS_ESTADOS[k].txt.toLowerCase());
			});
			return t.pedidos.length + (t.pedidos.length === 1 ? ' pedido pendiente' : ' pedidos pendientes') + ': ' + partes.join(' · ');
		}
		function kdsPintarLista(t, $lista, $resumen, vacio) {
			$resumen.text(kdsResumen(t));
			$lista.html(t.pedidos.length ? $.map(t.pedidos, kdsPedidoHtml).join('') : '<div class="kds-vacio">' + vacio + '</div>');
		}
		function kdsPintar() {
			var d = kds.directa, m = kds.mesas;
			// Venta directa: pestaña Cocina del panel lateral (en el panel de una mesa no se ve: CSS)
			var conDirecta = !!(d && d.activo);
			$('#btnPanelCocina').toggle(conDirecta);
			$('#cocinaBadgeSel').text(d ? d.listos : 0).prop('hidden', !(conDirecta && d.listos));
			if (!conDirecta && $('#panelCocina').hasClass('activo')) mostrarPanel('pago');
			if (d) kdsPintarLista(d, $('#kdsListaDirecta'), $('#kdsResumenDirecta'), 'No hay pedidos de venta directa pendientes en cocina.');
			// Mesas: botón con la lista y el estado en cada mesa del plano
			var conMesas = !!(m && m.activo);
			$('#btnKdsMesas').toggle(conMesas);
			$('#kdsBadgeMesas').text(m ? m.listos : 0).toggle(!!(conMesas && m.listos));
			kds.porMesa = {};
			if (conMesas) {
				$.each(m.pedidos, function (i, p) {
					if (!p.id_mesa) return;
					var a = kds.porMesa[p.id_mesa];
					if (!a || KDS_ORDEN[p.estado] < KDS_ORDEN[a]) kds.porMesa[p.id_mesa] = p.estado;   // lo más urgente: listo, error...
				});
				kdsPintarLista(m, $('#kdsListaMesas'), $('#kdsResumenMesas'), 'No hay pedidos de mesa pendientes en cocina.');
			} else if ($('#modalKdsMesas').hasClass('in')) {
				$('#modalKdsMesas').modal('hide');
			}
			kdsPintarMesas();
		}
		/** Estado de cocina en cada mesa con pedido del plano. También lo llama renderMesas (11_mesas.php) al redibujar. */
		function kdsPintarMesas() {
			if (!kds) return;
			$('#mesasGrilla .mesa-card').each(function () {
				var $c = $(this), est = kds.porMesa[Number($c.attr('data-id'))], $e = $c.children('.kds-mesa');
				if (!est || !$c.hasClass('con-pedido') || !KDS_ESTADOS[est]) { $e.remove(); return; }
				var e = KDS_ESTADOS[est];
				if (!$e.length) $e = $('<div>').appendTo($c);
				$e.attr('class', 'kds-mesa kds-' + est).attr('title', 'Cocina: ' + e.txt)
					.html('<i class="fa ' + e.icono + '" aria-hidden="true"></i>' + esc(e.txt));
			});
		}
		function kdsCargar() {
			if (kds.cargando || !resumen) return $.Deferred().resolve().promise();
			kds.cargando = true;
			kds.ultima = Date.now();
			return $.ajax({ url: base + 'kdsPedidos', dataType: 'json', cache: false, global: false }).done(function (r) {
				kds.directa = (r && r.directa) || null;
				kds.mesas = (r && r.mesas) || null;
				kdsPintar();
			}).always(function () { kds.cargando = false; });
		}
		// Cada 10 s con la página a la vista; si la sucursal no tiene el monitor vinculado, cada 60 s (por si lo vinculan)
		setInterval(function () {
			if (document.hidden || !resumen) return;
			var activo = (kds.directa && kds.directa.activo) || (kds.mesas && kds.mesas.activo);
			if (Date.now() - kds.ultima >= (activo ? 10000 : 60000)) kdsCargar();
		}, 2000);
		document.addEventListener('visibilitychange', function () { if (!document.hidden && resumen) kdsCargar(); });
		$('.caja-panel-selector').on('click', '[data-panel="cocina"]', function () { kdsCargar(); });
		$('#btnKdsRecargarDirecta, #btnKdsRecargarMesas').on('click', function () {
			var $i = $(this).find('.fa').addClass('fa-spin');
			kdsCargar().always(function () { $i.removeClass('fa-spin'); });
		});
		$('#btnKdsMesas').on('click', function () { $('#modalKdsMesas').modal('show'); kdsCargar(); });
		$('#panelCocina, #modalKdsMesas').on('click', '[data-kds-reintentar]', function () {
			var $b = $(this).prop('disabled', true);
			post('kdsReintentar', { id: $b.data('kds-reintentar') }).always(function () { kdsCargar(); });
		});
