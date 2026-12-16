<div class="panel panel-default" id="rec-subrecetas" hidden>
	<div class="panel-body">
		<div class="t-card-titulo">Agregar subreceta</div>
		<div class="bi-con-boton rec-sub-selector">
			<label for="rec-sub-elegir" id="rec-sub-etiqueta">Subreceta</label>
			<select class="form-control input-sm" id="rec-sub-elegir" disabled>
				<option value="">Selecciona una subreceta</option>
			</select>
			<button type="button" class="bi-boton" id="rec-sub-buscar" aria-label="Buscar subreceta" aria-haspopup="dialog" disabled>
				<i class="fa fa-th-large" aria-hidden="true"></i>
			</button>
		</div>
		<button type="button" class="btn btn-primary btn-block" id="rec-sub-agregar" disabled>
			<i class="fa fa-check-circle" aria-hidden="true"></i> Agregar insumos de la subreceta
		</button>
		<p id="rec-sub-ayuda" class="rec-sub-ayuda" hidden><i class="fa fa-link" aria-hidden="true"></i> Esta subreceta entra como una sola línea, en porciones, y se actualiza sola cuando la cambias en Subrecetas.</p>
		<p id="rec-subestado" role="status"></p>
	</div>
</div>

<dialog id="rec-sub-dialogo" aria-labelledby="rec-sub-titulo">
	<div class="modal-header">
		<h1 class="modal-title h4" id="rec-sub-titulo"><i class="fa fa-search" aria-hidden="true"></i> Buscar subreceta</h1>
	</div>
	<div class="modal-body">
		<div class="bi-barra">
			<div class="bi-buscar">
				<label for="rec-sub-filtro" class="sr-only">Buscar por nombre de subreceta</label>
				<i class="fa fa-search" aria-hidden="true"></i>
				<input type="search" class="form-control" id="rec-sub-filtro" placeholder="Escribe el nombre de la subreceta" autocomplete="off" autofocus>
			</div>
		</div>
		<div class="bi-lista" id="rec-sub-resultados"></div>
		<p id="rec-sub-sinresultados" class="bi-vacio" role="status" hidden>No se encontraron subrecetas.</p>
	</div>
	<form method="dialog" class="modal-footer">
		<button type="submit" class="btn btn-default"><i class="fa fa-times" aria-hidden="true"></i> Salir</button>
	</form>
</dialog>
<style>
	.rec-sub-selector { margin-bottom: 10px; }
	#rec-sub-agregar { min-height: 36px; white-space: normal; }
	#rec-subestado { margin: 6px 0; }
	#rec-subestado:empty { margin: 0; }
	/* v1.104.0: subreceta vinculada = una línea en la tabla de la receta */
	.rec-sub-ayuda { margin: 6px 0 0; font-size: 12px; color: var(--t-texto-suave, #6b7280); }
	.rec-sub-ayuda[hidden] { display: none; }
	.rec-sub-badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; white-space: nowrap;
		background: var(--t-primario-suave, #e8f5ec); color: var(--t-enlace, var(--t-primario, #15803d)); }
	#tableInsumoReceta tr.rec-fila-sub > td { background: var(--t-primario-suave, #f0faf3); }
	#tableInsumoReceta tr.rec-fila-sub .rec-sub-nombre { font-weight: 700; }
	.rec-sub-detalle { margin-top: 4px; font-size: 12px; }
	.rec-sub-detalle summary { cursor: pointer; color: var(--t-enlace, var(--t-primario, #15803d)); }
	.rec-sub-detalle ul { margin: 4px 0 0; padding-left: 18px; color: var(--t-texto-suave, #6b7280); }
	.bi-ins .rec-sub-badge { margin-left: 6px; }
	#rec-sub-dialogo:not([open]) { display: none; }
	#rec-sub-dialogo { width: min(980px, calc(100% - 24px)); max-block-size: calc(100vh - 24px); max-block-size: calc(100dvh - 24px); padding: 0;
		border: 0; border-top: 3px solid var(--t-primario, #15803D); border-radius: 12px; box-shadow: 0 15px 45px #0004; }
	#rec-sub-dialogo[open] { display: flex; flex-direction: column; }
	#rec-sub-dialogo .modal-header, #rec-sub-dialogo .modal-footer { flex: 0 0 auto; }
	#rec-sub-dialogo .modal-body { min-block-size: 0; overflow-y: auto; overscroll-behavior: contain; }
	#rec-sub-dialogo:modal { overscroll-behavior: contain; }
	#rec-sub-dialogo::backdrop { background: #0006; overflow: hidden; overscroll-behavior: contain; }
	#rec-sub-dialogo .bi-ins:focus-visible { outline: 2px solid var(--t-primario, #15803D); outline-offset: 2px; }
</style>
<script>
	(function () {
		var panel = $('#rec-subrecetas');
		var elegir = $('#rec-sub-elegir');
		var buscar = $('#rec-sub-buscar');
		var agregar = $('#rec-sub-agregar');
		var estado = $('#rec-subestado');
		var dialogo = document.getElementById('rec-sub-dialogo');
		var filtro = $('#rec-sub-filtro');
		var resultados = $('#rec-sub-resultados');
		var catalogo = new Map();
		var consulta = 0;

		function sinTilde(texto) {
			return texto.toLocaleLowerCase('es-CL').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
		}

		$(function () {
			if (!$.fn.select2) return;
			elegir.select2({
				width: '100%',
				placeholder: 'Selecciona una subreceta',
				minimumResultsForSearch: 0,
				dropdownCssClass: 'rec-sub-opciones',
				formatNoMatches: function () { return 'No se encontraron subrecetas.'; },
				matcher: function (termino, nombre) { return sinTilde(nombre).includes(sinTilde(termino.trim())); }
			});
			elegir.select2('container').find('.select2-focusser').attr('aria-labelledby', 'rec-sub-etiqueta');
			elegir.on('select2-open', function () {
				$('.rec-sub-opciones .select2-input').attr({
					'aria-label': 'Buscar por nombre de subreceta',
					placeholder: 'Buscar por nombre'
				});
			});
		});

		function pintarResultados() {
			var termino = sinTilde(filtro.val().trim());
			resultados.empty();
			catalogo.forEach(function (subreceta, id) {
				if (!sinTilde(subreceta.nombre).includes(termino)) return;
				$('<button>', { type: 'button', class: 'bi-ins', 'data-id': id })
					.append($('<b>').text(subreceta.nombre).append(subreceta.vinculada ? $('<span class="rec-sub-badge">').text('Se actualiza sola') : null),
						$('<small>').text(subreceta.insumos.length === 1 ? '1 insumo' : subreceta.insumos.length + ' insumos'))
					.appendTo(resultados);
			});
			$('#rec-sub-sinresultados').prop('hidden', resultados.children().length > 0);
		}

		window.recSubrecetasCargar = function () {
			var turno = ++consulta;
			catalogo.clear();
			elegir.empty().append(new Option('Selecciona una subreceta', ''));
			elegir.add(buscar).add(agregar).prop('disabled', true);
			elegir.trigger('change');
			panel.prop('hidden', false);
			estado.text('Cargando subrecetas…');
			$.getJSON(base_url + 'index.php/Subrecetas/catalogo').done(function (r) {
				if (turno !== consulta) return;
				panel.prop('hidden', !r.disponible);
				r.subrecetas.forEach(function (s) {
					catalogo.set(Number(s.id_subreceta), s);
					elegir.append(new Option(s.nombre + (s.vinculada ? ' (se actualiza sola)' : ''), s.id_subreceta));
				});
				elegir.prop('disabled', !catalogo.size);
				buscar.prop('disabled', !catalogo.size || typeof dialogo.showModal !== 'function');
				estado.text(catalogo.size ? '' : 'Todavía no hay subrecetas guardadas.');
			}).fail(function () {
				if (turno !== consulta) return;
				estado.text('No se pudieron cargar las subrecetas. Cierra y vuelve a abrir la receta para reintentar.');
			});
		};

		elegir.on('change', function () {
			var sub = catalogo.get(Number(elegir.val()));
			agregar.prop('disabled', !sub);
			// v1.104.0: la vinculada entra como una línea; la otra copia sus insumos (como antes)
			agregar.html(sub && sub.vinculada
				? '<i class="fa fa-link" aria-hidden="true"></i> Agregar subreceta (1 línea, se actualiza sola)'
				: '<i class="fa fa-check-circle" aria-hidden="true"></i> Agregar insumos de la subreceta');
			$('#rec-sub-ayuda').prop('hidden', !(sub && sub.vinculada));
			estado.text('');
		});
		buscar.on('click', function () {
			filtro.val('');
			pintarResultados();
			dialogo.showModal();
		});
		filtro.on('input', pintarResultados);
		resultados.on('click', 'button', function () {
			elegir.val(this.dataset.id).trigger('change');
			dialogo.close();
		});
		agregar.on('click', function () {
			var subreceta = catalogo.get(Number(elegir.val()));
			if (!subreceta) return;
			if ($('#btnGrabarInsumo').prop('disabled')) {
				estado.text('Espera a que termine de cargar la receta.');
				return;
			}
			if (subreceta.vinculada) {
				window.recAgregarSubrecetaEnTabla(subreceta, 1);
				elegir.val('').trigger('change');
				estado.text('Se agregó ' + subreceta.nombre + ' (1 porción). Cambia las porciones en la tabla si hace falta.');
				if (window.recCalcularResumen) window.recCalcularResumen();
				return;
			}
			subreceta.insumos.forEach(function (insumo) {
				recAgregarInsumoEnTabla(insumo.id_insumo, insumo.codigo, insumo.nombre, insumo.es_receta ? 'SI' : 'NO',
					Number(insumo.cantidad_lote) / Number(subreceta.rendimiento), insumo.unidad, insumo.costo_unitario);
			});
			elegir.val('').trigger('change');
			estado.text('Se cargaron los insumos de ' + subreceta.nombre + '.');
			if (window.recCalcularResumen) window.recCalcularResumen();
		});
		/** v1.104.0: 1,23456 → "1,234" (3 decimales como máximo, sin redondear, como el resto del sistema) */
		function cortar3(n) {
			var v = Math.trunc((Number(n) || 0) * 1000 + 1e-7) / 1000;
			return v.toLocaleString('es-CL', { maximumFractionDigits: 3 });
		}
		/**
		 * v1.104.0: agrega una subreceta vinculada como UNA línea de la tabla de insumos (cantidad = porciones). Usa el
		 * addToTable de cada pantalla (Recetas y Carta); la fila no lleva id de insumo, así que el grabado de insumos la salta
		 * y va aparte en «subrecetas» (recSubrecetasEnvio). Si ya está, suma las porciones.
		 */
		window.recAgregarSubrecetaEnTabla = function (s, porciones) {
			var id = Number(s.id_subreceta);
			var existente = $('#tableInsumoReceta tbody tr.rec-fila-sub').filter(function () { return Number($(this).attr('data-id-subreceta')) === id; }).first();
			if (existente.length) {
				var campo = existente.find('input[type="text"]');
				campo.val(Number(((recNumero(campo.val()) || 0) + Number(porciones)).toPrecision(14)));
				calcularDatos(Number(existente.attr('id')));
				return;
			}
			var rnd = Number($('#contador').val()) || 0;
			addToTable(rnd, '', '', 'SUBRECETA', s.nombre, '<span class="rec-sub-badge"><i class="fa fa-link" aria-hidden="true"></i> Se actualiza sola</span>',
				Number(Number(porciones).toPrecision(14)), 'porciones', Number(s.costo_porcion) || 0, 0);
			var fila = $('#' + rnd);
			fila.addClass('rec-fila-sub').attr('data-id-subreceta', id);
			var celda = fila.children('td').eq(3).addClass('rec-sub-nombre');
			var lista = $('<ul>');
			(s.insumos || []).forEach(function (i) {
				lista.append($('<li>').text(i.nombre + ': ' + cortar3(Number(i.cantidad_lote) / Number(s.rendimiento)) + ' ' + (i.unidad || '') + ' por porción'));
			});
			celda.append($('<details class="rec-sub-detalle">').append($('<summary>').text('Ver insumos (' + (s.insumos || []).length + ')'), lista));
			$('#cant_lineas').val($('#tableInsumoReceta tbody tr').length);
		};
		/** v1.104.0: [{id_subreceta, porciones}] de las líneas de subreceta, para Recetas/grabarReceta */
		window.recSubrecetasEnvio = function () {
			var filas = [];
			$('#tableInsumoReceta tbody tr.rec-fila-sub').each(function () {
				filas.push({ id_subreceta: Number($(this).attr('data-id-subreceta')), porciones: String(recNumero($(this).find('input[type="text"]').val())) });
			});
			return JSON.stringify(filas);
		};
	}());
</script>
