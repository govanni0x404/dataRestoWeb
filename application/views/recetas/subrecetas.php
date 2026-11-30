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
					.append($('<b>').text(subreceta.nombre),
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
					elegir.append(new Option(s.nombre, s.id_subreceta));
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
			agregar.prop('disabled', !catalogo.has(Number(elegir.val())));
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
			subreceta.insumos.forEach(function (insumo) {
				recAgregarInsumoEnTabla(insumo.id_insumo, insumo.codigo, insumo.nombre, insumo.es_receta ? 'SI' : 'NO',
					Number(insumo.cantidad_lote) / Number(subreceta.rendimiento), insumo.unidad, insumo.costo_unitario);
			});
			elegir.val('').trigger('change');
			estado.text('Se cargaron los insumos de ' + subreceta.nombre + '.');
			if (window.recCalcularResumen) window.recCalcularResumen();
		});
	}());
</script>
