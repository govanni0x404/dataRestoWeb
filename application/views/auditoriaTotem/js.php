<script>
	/* Consultas > Auditoría del tótem (05-12-2026). Datos: AuditoriaTotem/pedidos (libraries/Totem_resto.php, auditoria). */
	(function () {
		var url = "<?php echo base_url(); ?>index.php/AuditoriaTotem/pedidos";
		var datos = null, elegido = null;
		var ESTADOS = { pago_pendiente: 'Por cobrar en caja', registrado: 'Registrado', en_preparacion: 'En preparación', listo: 'Listo',
			entregado: 'Entregado', en_caja: 'Cargado en la caja', anulado: 'Anulado', error: 'Con error', cobrando: 'Cobrando en la máquina', no_pagado: 'Pago no aprobado' };
		var MEDIOS = { debito: 'débito', credito: 'crédito', qr: 'QR', tarjeta: 'tarjeta' };
		var ICONOS = { info: 'fa-circle', alerta: 'fa-exclamation-triangle', critico: 'fa-ban' };

		function fmt(n) {
			n = Math.round(Number(n) || 0);
			return (n < 0 ? '-$' : '$') + Math.abs(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		}
		function esc(s) { return $('<div>').text(s == null ? '' : String(s)).html(); }
		function vacio(t) { return '<div class="aud-vacio"><i class="fa fa-check-circle-o"></i>' + esc(t) + '</div>'; }
		function fechaCorta(f) { return f ? f.substr(8, 2) + '/' + f.substr(5, 2) + ' ' + f.substr(11, 5) : ''; }
		function pago(p) { return p.pago === 'caja' ? 'Paga en caja' : 'Pagado en el tótem' + (MEDIOS[p.medio] ? ' (' + MEDIOS[p.medio] + ')' : ''); }

		$('#date-range-picker').daterangepicker({
			ranges: dateRange,
			startDate: moment().subtract(6, 'days'),
			endDate: moment(),
			locale: {
				format: 'DD-MM-YYYY', separator: ' - ', applyLabel: 'Aplicar', cancelLabel: 'Cancelar', fromLabel: 'Desde', toLabel: 'Hasta',
				customRangeLabel: 'Rango personalizado', weekLabel: 'S', daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
				monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
				firstDay: 1
			}
		});

		function consultar() {
			var p = $('#date-range-picker').data('daterangepicker');
			$('#atTabla tbody').html('<tr><td colspan="3" class="aud-vacio">Cargando…</td></tr>');
			$.ajax({ url: url, type: 'POST', dataType: 'json', data: { desde: p.startDate.format('YYYY-MM-DD'), hasta: p.endDate.format('YYYY-MM-DD') } })
				.done(function (r) {
					datos = r;
					if (!r.disponible) {
						$('#atKpis').empty();
						$('#atTabla tbody').html('<tr><td colspan="3">' + vacio('Esta empresa no usa el tótem (o falta actualizar su base)') + '</td></tr>');
						return;
					}
					pintar();
					$('#btnImprimir, #btnCsv').prop('disabled', !r.pedidos.length);
				}).fail(function (x) {
					$('#atTabla tbody').html('<tr><td colspan="3" class="aud-vacio">No se pudo cargar la auditoría</td></tr>');
					var m = (x.responseJSON && x.responseJSON.error) || 'No se pudo cargar la auditoría del tótem';
					if (window.toastr) toastr.error(m);
				});
		}

		function pintar() {
			var t = datos.totales;
			$('#atKpis').html(
				'<div class="aud-kpi"><small>Pedidos del tótem</small><b>' + t.pedidos + '</b><span>' + fmt(t.monto) + ' pedido</span></div>'
				+ '<div class="aud-kpi"><small>Anulados</small><b' + (t.anulados ? ' class="mal"' : '') + '>' + t.anulados + '</b><span>' + fmt(t.monto_anulado) + '</span></div>'
				+ '<div class="aud-kpi"><small>Con productos quitados</small><b>' + t.quitados + '</b><span>' + fmt(t.monto_quitado) + ' quitado</span></div>'
				+ '<div class="aud-kpi"><small>Cobrados por menos</small><b>' + t.menos + '</b><span>' + fmt(t.monto_menos) + ' menos que lo pedido</span></div>'
				+ '<div class="aud-kpi"><small>Cargados y sin cobrar</small><b>' + t.sin_resolver + '</b><span>más de 30 minutos en una caja</span></div>'
				+ (datos.bitacora ? '' : '<div class="aud-kpi"><small>Bitácora de la caja</small><b>—</b><span>la base aún no tiene la auditoría de caja</span></div>'));
			filtrar();
		}

		function texto(p) {
			return (p.numero + ' ' + p.nombre + ' ' + p.totem + ' ' + p.productos + ' ' + (ESTADOS[p.estado] || '') + ' '
				+ $.map(p.hitos, function (h) { return h.titulo + ' ' + h.texto + ' ' + h.usuario; }).join(' ')).toLowerCase();
		}
		function filtrar() {
			var q = $.trim($('#atBuscar').val()).toLowerCase(), solo = $('#chkSoloObs').is(':checked');
			var filas = $.grep(datos.pedidos, function (p) { return (!solo || p.observaciones.length) && (!q || texto(p).indexOf(q) >= 0); });
			var $t = $('#atTabla tbody').empty();
			if (!filas.length) {
				$t.html('<tr><td colspan="3">' + vacio(q || solo ? 'Ningún pedido coincide' : 'Sin pedidos del tótem en el período') + '</td></tr>');
				return;
			}
			$.each(filas, function (i, p) {
				var obs = p.observaciones.length ? $.map(p.observaciones, function (o) { return '<span class="aud-chip ' + esc(o.nivel) + '">' + esc(o.texto) + '</span>'; }).join('')
					: '<span class="aud-chip ok">Sin observaciones</span>';
				$t.append('<tr class="clic' + (elegido === p.uuid ? ' activa' : '') + (p.estado === 'anulado' ? ' anulada' : '') + '" data-uuid="' + esc(p.uuid) + '">'
					+ '<td><b>' + (p.numero ? 'N° ' + esc(p.numero) : 'Pedido') + '</b>' + (p.nombre ? ' · ' + esc(p.nombre) : '')
					+ '<span class="sub">' + esc(fechaCorta(p.fecha)) + (p.totem ? ' · ' + esc(p.totem) : '') + '</span>'
					+ '<span class="sub">' + esc(pago(p)) + ' · ' + esc(ESTADOS[p.estado] || p.estado) + '</span></td>'
					+ '<td>' + obs + '</td>'
					+ '<td class="num">' + fmt(p.total) + (p.cobrado !== null && p.cobrado !== p.total ? '<span class="sub">cobrado ' + fmt(p.cobrado) + '</span>' : '') + '</td></tr>');
			});
		}

		function verPedido(uuid) {
			var p = $.grep(datos.pedidos, function (x) { return x.uuid === uuid; })[0];
			if (!p) return;
			elegido = uuid;
			$('#atTabla tbody tr').removeClass('activa').filter('[data-uuid="' + uuid + '"]').addClass('activa');
			var hitos = $.map(p.hitos, function (h) {
				return '<li class="' + esc(h.nivel) + '"><span class="hora">' + esc(fechaCorta(h.fecha)) + '</span>'
					+ '<span class="icono"><i class="fa ' + (ICONOS[h.nivel] || 'fa-circle') + '"></i></span>'
					+ '<span class="titulo">' + esc(h.titulo) + '</span><span class="monto">' + (h.monto ? fmt(h.monto) : '') + '</span>'
					+ '<span class="texto">' + esc(h.texto) + '</span><span class="usuario">' + esc(h.usuario) + '</span></li>';
			}).join('');
			$('#atDetalle').html('<header><h4>' + (p.numero ? 'Pedido N° ' + esc(p.numero) : 'Pedido del tótem') + '</h4>'
				+ '<small>' + esc(fechaCorta(p.fecha)) + (p.totem ? ' · tótem ' + esc(p.totem) : '') + '</small></header>'
				+ '<div class="at-cab"><b>' + fmt(p.total) + '</b><span class="aud-chip azul">' + esc(ESTADOS[p.estado] || p.estado) + '</span>'
				+ '<span class="sub">' + esc(pago(p)) + (p.nombre ? ' · ' + esc(p.nombre) : '') + (p.folio ? ' · documento N° ' + esc(p.folio) : '') + '</span></div>'
				+ (p.productos ? '<p class="at-productos">' + esc(p.productos) + '</p>' : '')
				+ (p.error ? '<p class="at-productos" style="color: var(--aud-mal)">' + esc(p.error) + '</p>' : '')
				+ '<ul class="aud-linea">' + hitos + '</ul>');
		}

		$('#atTabla').on('click', 'tbody tr.clic', function () { verPedido(String($(this).data('uuid'))); });
		$('#atBuscar').on('input', function () { if (datos && datos.disponible) filtrar(); });
		$('#chkSoloObs').on('change', function () { if (datos && datos.disponible) filtrar(); });
		$('#btnConsultar').on('click', consultar);
		$('#btnImprimir').on('click', function () { window.print(); });
		$('#btnCsv').on('click', function () {
			if (!datos || !datos.pedidos) return;
			var c = function (v) { v = v == null ? '' : String(v); return /[";\n]/.test(v) ? '"' + v.replace(/"/g, '""') + '"' : v; };
			var filas = [['Fecha', 'Tótem', 'Número', 'Cliente', 'Pago', 'Estado', 'Productos', 'Pedido', 'Cobrado', 'Observaciones', 'Historia']];
			$.each(datos.pedidos, function (i, p) {
				filas.push([p.fecha, p.totem, p.numero, p.nombre, pago(p), ESTADOS[p.estado] || p.estado, p.productos, p.total, p.cobrado === null ? '' : p.cobrado,
					$.map(p.observaciones, function (o) { return o.texto; }).join(' · '),
					$.map(p.hitos, function (h) { return fechaCorta(h.fecha) + ' ' + h.titulo + (h.texto ? ': ' + h.texto : '') + (h.usuario ? ' (' + h.usuario + ')' : ''); }).join(' | ')]);
			});
			var csv = '﻿' + $.map(filas, function (f) { return $.map(f, c).join(';'); }).join('\r\n');
			var a = document.createElement('a');
			a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' }));
			a.download = 'auditoria_totem_' + datos.desde + '_' + datos.hasta + '.csv';
			document.body.appendChild(a);
			a.click();
			setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
		});
		$(function () { consultar(); });
	})();
</script>
