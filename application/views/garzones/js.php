<script>
	// v1.77.1: Mesas > Garzones (controllers/Garzones.php). El PIN nunca viene del servidor: solo si tiene o no.
	(function () {
		var URL = '<?php echo base_url() ?>index.php/Garzones/';
		var datos = { garzones: [], sucursales: [] }, editando = null;
		function esc(t) { return $('<span>').text(t == null ? '' : String(t)).html(); }
		function iniciales(n) { return (n || '?').split(' ').filter(Boolean).slice(0, 2).map(function (p) { return p.charAt(0); }).join(''); }

		function pintar() {
			var q = ($('#gzBuscar').val() || '').trim().toUpperCase();
			var lista = $.grep(datos.garzones, function (g) { return !q || g.nombre.toUpperCase().indexOf(q) >= 0; });
			var $g = $('#gzGrilla').empty();
			if (!lista.length) {
				$g.append('<div class="gz-vacio">' + (q ? 'Ningún garzón con ese nombre.' : 'Todavía no hay garzones. Presiona <b>Nuevo garzón</b> para crear el primero.') + '</div>');
				return;
			}
			$.each(lista, function (i, g) {
				var et = (g.tiene_pin ? '<span class="label label-success">Con PIN</span>' : '<span class="label label-warning">Sin PIN</span>')
					+ (g.vigente ? '' : ' <span class="label label-default">Inactivo</span>');
				$g.append($('<button type="button" class="gz-tarjeta">').toggleClass('inactivo', !g.vigente).attr('data-id', g.id)
					.attr('aria-label', 'Editar a ' + g.nombre)
					.html('<span class="gz-avatar" aria-hidden="true">' + esc(iniciales(g.nombre)) + '</span><span><b>' + esc(g.nombre) + '</b>'
						+ (g.sucursal ? '<small><i class="fa fa-map-marker" aria-hidden="true"></i> ' + esc(g.sucursal) + '</small>' : '')
						+ '<span class="gz-etiquetas">' + et + '</span></span>'));
			});
		}
		function cargar() {
			return $.ajax({ url: URL + 'datos', dataType: 'json', cache: false }).done(function (r) {
				datos = r;
				$('#gzAvisoApagado').prop('hidden', !!r.activo);
				var $s = $('#gzSucursal').empty().append('<option value="0">Todas las sucursales</option>');
				$.each(r.sucursales, function (i, s) { $s.append($('<option>').val(s.id).text(s.nombre)); });
				$('#gzSucursalGrupo').prop('hidden', !r.sucursales.length);
				pintar();
			}).fail(function (x) {
				$('#gzGrilla').html('<div class="gz-vacio">' + esc((x.responseJSON && x.responseJSON.error) || 'No se pudieron cargar los garzones') + '</div>');
			});
		}
		function abrir(g) {
			editando = g;
			$('#gzError').hide();
			$('#gzModalTitulo').text(g ? 'Editar garzón' : 'Nuevo garzón');
			$('#gzNombre').val(g ? g.nombre : '');
			$('#gzPin, #gzPin2').val('');
			$('#gzPinTitulo').text(g && g.tiene_pin ? 'PIN nuevo (4 números)' : 'PIN (4 números)');
			$('#gzPinAyuda').text(g && g.tiene_pin ? 'Déjalo vacío para conservar el PIN actual.' : 'Escríbelo dos veces. Cada garzón tiene un PIN distinto.');
			$('#gzSucursal').val(String(g && g.sucursales.length === 1 ? g.sucursales[0] : 0));
			$('#gzVigente').val(g && !g.vigente ? '0' : '1');
			$('#modalGarzon').modal('show');
		}
		$('#modalGarzon').on('shown.bs.modal', function () { $('#gzNombre').trigger('focus'); });
		$('#btnNuevoGarzon').on('click', function () { abrir(null); });
		$('#gzGrilla').on('click', '.gz-tarjeta', function () {
			var id = Number($(this).attr('data-id'));
			abrir($.grep(datos.garzones, function (g) { return g.id === id; })[0] || null);
		});
		$('#gzBuscar').on('input', pintar);
		$('#gzPin, #gzPin2').on('input', function () { this.value = this.value.replace(/\D+/g, '').slice(0, 4); });
		$('#formGarzon').on('submit', function (e) {
			e.preventDefault();
			var $b = $('#btnGuardarGarzon').prop('disabled', true);
			$.ajax({ url: URL + 'guardar', type: 'POST', dataType: 'json', data: {
				id: editando ? editando.id : 0, nombre: $('#gzNombre').val(), pin: $('#gzPin').val(), pin2: $('#gzPin2').val(),
				id_sucursal: $('#gzSucursal').val() || 0, vigente: $('#gzVigente').val()
			} }).done(function (r) {
				datos = r;
				pintar();
				$('#modalGarzon').modal('hide');
				toastr.success(editando ? 'Garzón guardado' : 'Garzón creado: ya puede entrar con su PIN');
			}).fail(function (x) {
				$('#gzError').text((x.responseJSON && x.responseJSON.error) || 'No se pudo guardar el garzón').show();
			}).always(function () { $b.prop('disabled', false); });
		});
		cargar();
	})();
</script>
