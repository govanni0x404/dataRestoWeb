<?php
/*
 * 05-12-2026 (pedido de Carlos): Subrecetas como el resto de los mantenedores: listado en DataTable (Subrecetas/listado)
 * y crear o modificar en una ventana (modal). Guarda por AJAX en Subrecetas/guardar (mismas validaciones de siempre).
 * Antes: lista a la izquierda y formulario a la derecha (respaldo en _respaldos_subrecetas_modal_20261205/).
 */
$ruta = site_url('Subrecetas');
$numeroVisible = static function ($valor) {
	$texto = is_scalar($valor) ? (string)$valor : '';
	return strpos($texto, '.') !== false ? rtrim(rtrim($texto, '0'), '.') : $texto;
};
$filaInsumo = function ($fila, $n) use ($insumos, $numeroVisible) {
	$id = (int)$fila['id_insumo'];
	?>
	<div class="row subreceta-insumo">
		<div class="col-sm-5 form-group bi-con-boton">
			<label for="sub-insumo-<?= $n ?>">Insumo</label>
			<select class="form-control" name="id_insumo[]" id="sub-insumo-<?= $n ?>" required>
				<option value="">Selecciona un insumo</option>
				<?php foreach ($insumos as $insumo): ?>
					<option value="<?= (int)$insumo->id_insumo ?>" cbarra="<?= html_escape($insumo->cbarra ?? '') ?>"
						nombreInsumo="<?= html_escape($insumo->nombre_insumo) ?>" grupo="<?= html_escape($insumo->nombre_grupo_insumo) ?>"
						umedida="<?= html_escape($insumo->nombre_umedida) ?>" costoPP="<?= html_escape($insumo->costo_receta) ?>"
						esReceta="<?= html_escape($insumo->esreceta) ?>" <?= (int)$insumo->id_insumo === $id ? 'selected' : '' ?>><?= html_escape($insumo->nombre_insumo . ' · ' . $insumo->nombre_umedida) ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="bi-boton" data-buscar-insumo aria-label="Buscar insumo" aria-haspopup="dialog">
				<i class="fa fa-th-large" aria-hidden="true"></i>
			</button>
		</div>
		<div class="col-sm-2 form-group">
			<label for="sub-cantidad-<?= $n ?>">Cantidad <span class="sub-unidad"></span></label>
			<input class="form-control" name="cantidad[]" id="sub-cantidad-<?= $n ?>" type="number" inputmode="decimal" min="0.000001" max="99999999.999999" step="0.000001" value="<?= html_escape($numeroVisible($fila['cantidad'])) ?>" required>
		</div>
		<div class="col-sm-3 form-group">
			<span class="sub-costo-titulo">Costo</span>
			<output class="sub-costo" aria-live="polite">—</output>
			<small class="sub-costo-unitario"></small>
		</div>
		<div class="col-sm-2 form-group subreceta-quitar">
			<button type="button" class="btn btn-default" data-quitar-insumo>Quitar</button>
		</div>
	</div>
	<?php
};
// Lo que vuelve del guardado sin JavaScript (error) o de un enlace Subrecetas?id=N: se abre en la ventana al cargar
$inicial = null;
if (!empty($subreceta)) {
	$inicial = array(
		'id_subreceta' => (int)($subreceta['id_subreceta'] ?? 0),
		'nombre' => (string)($subreceta['nombre'] ?? ''),
		'rendimiento' => $numeroVisible($subreceta['rendimiento'] ?? 1),
		'preparacion' => (string)($subreceta['preparacion'] ?? ''),
		'vinculada' => !empty($subreceta['vinculada']),
		'recetas' => (int)($subreceta['recetas'] ?? 0),
		'insumos' => array_map(function ($f) use ($numeroVisible) {
			return array('id_insumo' => (int)$f['id_insumo'], 'cantidad' => $numeroVisible($f['cantidad']));
		}, $subreceta['insumos'] ?? array()),
	);
}
?>
<style>
	/* Mismo estilo de listado y ventana que los demás mantenedores (ver centroCosto.php) */
	.t-lista-contenedor { padding: 0 !important; }
	.t-lista > .panel-heading { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; }
	.t-lista > .panel-heading .panel-title { display: flex; align-items: center; margin: 0; }
	.t-lista > .panel-heading .t-acciones { margin: 0; }
	.t-lista .t-acciones .btn i { color: inherit; margin-right: 4px; }
	.t-lista-ayuda { margin: 0; padding: 12px 18px 0; font-size: 13px; color: var(--t-texto-tenue); }
	.t-lista-ayuda i { margin-right: 4px; }
	.t-lista-tabla { padding: 12px 18px 18px; margin: 0; border: 0; }
	.t-lista-tabla table.dataTable tbody tr { cursor: pointer; }
	.t-lista-tabla table.dataTable tbody tr:focus-visible { outline: 2px solid var(--t-primario, #15803d); outline-offset: -2px; }
	@media (max-width: 480px) {
		.t-lista > .panel-heading .t-acciones, .t-lista > .panel-heading .t-acciones .btn { width: 100%; }
		.t-lista-tabla { padding: 10px; }
	}
	#ModalSubreceta .modal-dialog { width: min(900px, calc(100% - 24px)); }
	#ModalSubreceta label { font-size: 12px; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; margin-bottom: 5px; }
	#ModalSubreceta legend { font-size: 15px; font-weight: 700; margin-bottom: 12px; }
	#ModalSubreceta .modal-footer .btn i { margin-right: 4px; }
	#sub-estado[hidden], #sub-error[hidden] { display: none !important; }
	.subreceta-quitar { padding-top: 24px; }
	.subreceta-preparacion { margin-top: 16px; }
	/* v1.90.0 (pedido del usuario: "valoriza las subrecetas"): costo de cada insumo, total y por porción */
	.sub-costo-titulo { display: block; font-size: 12px; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; margin-bottom: 5px; }
	.sub-costo { display: block; font-weight: 700; font-size: 15px; padding-top: 6px; }
	.sub-costo-unitario { display: block; color: var(--t-texto-tenue); font-size: 12px; }
	.sub-unidad { text-transform: none; letter-spacing: 0; color: var(--t-texto-tenue); }
	.sub-resumen-costo { display: flex; flex-wrap: wrap; gap: 10px; margin: 14px 0 4px; }
	.sub-resumen-costo > div { flex: 1 1 160px; border: 1px solid var(--t-borde, #e5e7eb); border-radius: 8px; padding: 10px 12px; }
	.sub-resumen-costo span { display: block; font-size: 12px; color: var(--t-texto-suave); text-transform: uppercase; letter-spacing: .3px; }
	.sub-resumen-costo strong { font-size: 18px; }
	.sub-resumen-nota { font-size: 12px; color: var(--t-texto-tenue); margin: 0 0 6px; }
	/* v1.104.0: casilla «Actualizar las recetas que la usan» */
	.sub-vinculada { margin: 4px 0 14px; padding: 12px 14px; border: 1px solid var(--t-borde, #e5e7eb); border-radius: 10px; background: var(--t-fondo-alt, #f9fafb); }
	.sub-vinculada label.sub-vinculada-check { display: flex; align-items: flex-start; gap: 10px; margin: 0; cursor: pointer;
		font-size: 14px; color: var(--t-texto-fuerte, #111827); text-transform: none; letter-spacing: 0; font-weight: 700; }
	.sub-vinculada input[type=checkbox] { inline-size: 18px; block-size: 18px; margin: 1px 0 0; flex: 0 0 auto; }
	.sub-vinculada p { margin: 6px 0 0 28px; font-size: 12.5px; color: var(--t-texto-suave); }
	.sub-vinculada .sub-vinculada-aviso { color: var(--t-oscuro-aviso, #9a3412); background: var(--t-aviso-fondo, #fff7ed);
		border: 1px solid var(--t-aviso-borde, #fed7aa); border-radius: 8px; padding: 8px 10px; }
	.sub-vinculada .sub-vinculada-aviso[hidden] { display: none; }
	.sub-badge-vinculada { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 700;
		background: var(--t-primario-suave, #e8f5ec); color: var(--t-enlace, var(--t-primario, #15803d)); white-space: nowrap; }
	@media (max-width: 767px) {
		.subreceta-insumo { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 8px; margin: 0 0 12px; }
		.subreceta-insumo > .form-group { width: auto; min-inline-size: 0; margin: 0; padding: 0; }
		.subreceta-insumo > .bi-con-boton { grid-column: 1 / -1; }
		.subreceta-insumo .bi-boton { right: 0; min-block-size: 44px; }
		#ModalSubreceta .form-control { min-block-size: 44px; font-size: 16px; }
		#ModalSubreceta .btn { min-block-size: 44px; white-space: normal; }
	}
</style>
<div class="content-header">
	<div class="header-icon"><i class="pe-7s-notebook"></i></div>
	<div class="header-title">
		<h1>Subrecetas</h1>
		<ol class="breadcrumb">
			<li><a href="<?= site_url('Recetas') ?>">Recetas</a></li>
			<li class="active">Subrecetas</li>
		</ol>
	</div>
</div>

<div class="container-padding">
	<div class="row">
		<div class="col-xs-12 col-sm-12 col-md-12 m-b-20">
			<div class="panel-body t-lista-contenedor">
				<div class="panel panel-success lobidisable t-lista">
					<div class="panel-heading">
						<div class="panel-title">
							<i class="pe-7s-notebook"></i>
							<h4 id="titulo-listado-subrecetas">Listado De Subrecetas</h4>
						</div>
						<?php if ($disponible): ?>
							<div class="t-acciones">
								<button type="button" class="btn btn-primary" id="subreceta-nueva"><i class="fa fa-plus"></i> Nueva subreceta</button>
							</div>
						<?php endif; ?>
					</div>
					<?php if (!$disponible): ?>
						<p class="t-lista-ayuda" role="status">Vuelve a iniciar sesión para actualizar el módulo de Subrecetas.</p>
						<div class="t-lista-tabla"></div>
					<?php else: ?>
						<p class="t-lista-ayuda"><i class="fa fa-hand-pointer-o"></i> Haga clic en una fila para ver o editar el registro.</p>
						<div class="table-responsive t-lista-tabla">
							<table id="tablaSubrecetas" class="display responsive" style="width: 100%" aria-labelledby="titulo-listado-subrecetas">
								<thead>
									<tr>
										<th>N° SUBRECETA</th>
										<th>NOMBRE</th>
										<th>PORCIONES QUE RINDE</th>
										<th>INSUMOS</th>
										<th>COSTO TOTAL</th>
										<th>COSTO POR PORCIÓN</th>
										<th>USADA EN RECETAS</th>
										<th>SE ACTUALIZA SOLA</th>
									</tr>
								</thead>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
</div>

<?php if ($disponible): ?>
<!-- Crear o modificar una subreceta -->
<div id="ModalSubreceta" class="modal fade t-form-modal" role="dialog" tabindex="-1" aria-labelledby="titulo-form-subreceta" style="overflow-y: scroll;">
	<div class="modal-dialog">
		<div class="modal-content">
			<form method="post" action="<?= $ruta . '/guardar' ?>" id="form-subreceta" aria-labelledby="titulo-form-subreceta" novalidate>
				<div class="modal-header btn-success">
					<button type="button" class="close" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
					<h4 class="modal-title text text-center" id="titulo-form-subreceta">NUEVA SUBRECETA</h4>
				</div>
				<div class="modal-body">
					<div class="alert alert-danger" role="alert" id="sub-error" tabindex="-1" hidden></div>
					<p id="sub-estado" role="status" hidden></p>
					<input type="hidden" name="csrf_web" value="<?= html_escape(csrf_web_token($this)) ?>">
					<input type="hidden" name="id_subreceta" value="0">
					<div class="row">
						<div class="col-sm-8 form-group">
							<label for="sub-nombre">Nombre *</label>
							<input class="form-control" id="sub-nombre" name="nombre" maxlength="100" required autocomplete="off">
						</div>
						<div class="col-sm-4 form-group">
							<label for="sub-rendimiento">Porciones que rinde *</label>
							<input class="form-control" id="sub-rendimiento" name="rendimiento" type="number" inputmode="decimal" min="0.000001" max="99999999.999999" step="0.000001" value="1" aria-describedby="ayuda-rendimiento-subreceta" required>
						</div>
						<div class="col-sm-12">
							<p class="help-block" id="ayuda-rendimiento-subreceta" style="margin-top:0">Por ejemplo, si 800 g de salsa rinden 10 porciones, al agregar 1 porción a una pizza se usarán 80 g.</p>
						</div>
					</div>
					<!-- v1.104.0: subreceta vinculada (una línea en la receta que se actualiza sola) o copiada (como antes) -->
					<div class="sub-vinculada">
						<label class="sub-vinculada-check" for="sub-vinculada">
							<input type="checkbox" id="sub-vinculada" name="vinculada" value="1" aria-describedby="ayuda-vinculada">
							Actualizar las recetas que la usan
						</label>
						<p id="ayuda-vinculada">Marcada: en la receta entra como <b>una sola línea</b> (en porciones) y, al guardar un cambio aquí, las recetas que la usan se actualizan solas. Sin marcar: en la receta se copian sus insumos, como siempre, y la receta no cambia después.</p>
						<p class="sub-vinculada-aviso" id="sub-vinculada-aviso" role="status" hidden></p>
					</div>
					<fieldset>
						<legend>Insumos</legend>
						<div id="filas-subreceta"></div>
						<button type="button" class="btn btn-default" id="agregar-insumo-subreceta"><i class="fa fa-plus"></i> Agregar insumo</button>
						<div class="sub-resumen-costo" aria-live="polite">
							<div><span>Costo total</span><strong id="sub-costo-total">$0</strong></div>
							<div><span>Porciones que rinde</span><strong id="sub-costo-porciones">1</strong></div>
							<div><span>Costo por porción</span><strong id="sub-costo-porcion">$0</strong></div>
						</div>
						<p class="sub-resumen-nota">Costo neto (sin IVA) según el costo promedio de cada insumo, que sale de sus compras. Se calcula al escribir.</p>
					</fieldset>
					<div class="form-group subreceta-preparacion">
						<label for="sub-preparacion">Preparación <small>(opcional)</small></label>
						<textarea class="form-control" id="sub-preparacion" name="preparacion" maxlength="10000" rows="3"></textarea>
					</div>
				</div>
				<div class="modal-footer">
					<button type="button" class="btn btn-default" data-dismiss="modal">Cancelar</button>
					<button type="submit" class="btn btn-success" id="sub-guardar"><i class="fa fa-save"></i> Guardar subreceta</button>
				</div>
			</form>
		</div>
	</div>
</div>
<template id="plantilla-insumo-subreceta"><?php $filaInsumo(array('id_insumo' => 0, 'cantidad' => ''), 'nueva'); ?></template>

<script>
	document.addEventListener('DOMContentLoaded', function () {
		var RUTA = <?= json_encode($ruta) ?>;
		var INICIAL = <?= json_encode($inicial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var ERROR_INICIAL = <?= json_encode((string)($error ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var AVISO = <?= json_encode((string)($avisoguardado ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var $modal = $('#ModalSubreceta');
		var form = document.getElementById('form-subreceta');
		var filas = document.getElementById('filas-subreceta');
		var agregar = document.getElementById('agregar-insumo-subreceta');
		var errorBox = document.getElementById('sub-error');
		var estado = document.getElementById('sub-estado');
		var titulo = document.getElementById('titulo-form-subreceta');
		var guardar = document.getElementById('sub-guardar');
		var secuencia = 0, consulta = null, enviando = false;
		// v1.104.0: casilla «Actualizar las recetas que la usan» y cuántas recetas la usan como línea
		var casillaVinculada = document.getElementById('sub-vinculada');
		var avisoVinculada = document.getElementById('sub-vinculada-aviso');
		var recetasVinculadas = 0, eraVinculada = false;
		function pintarAvisoVinculada() {
			var soltar = eraVinculada && !casillaVinculada.checked && recetasVinculadas > 0;
			avisoVinculada.hidden = !soltar;
			avisoVinculada.textContent = !soltar ? '' : 'Esta subreceta se usa en ' + (recetasVinculadas === 1 ? '1 receta' : recetasVinculadas + ' recetas')
				+ '. Al guardar sin esta casilla, ' + (recetasVinculadas === 1 ? 'esa receta se queda' : 'esas recetas se quedan')
				+ ' con los insumos que tienen ahora (como líneas normales) y ya no se actualizan solas.';
		}
		casillaVinculada.addEventListener('change', pintarAvisoVinculada);

		// ---------------- listado ----------------
		var tabla = $('#tablaSubrecetas').DataTable({
			ajax: { url: RUTA + '/listado', dataSrc: 'data', cache: false },
			columns: [
				{ data: 'id_subreceta' },
				{ data: 'nombre' },
				{ data: 'rendimiento' },
				{ data: 'insumos' },
				{ data: 'costo_total', render: function (d, type, row) { return type === 'sort' || type === 'type' ? row.costo_total_num : escHtml(d); } },
				{ data: 'costo_porcion', render: function (d, type, row) { return type === 'sort' || type === 'type' ? row.costo_num : escHtml(d); } },
				{ data: 'recetas' },
				{ data: 'vinculada', render: function (d, type) { return type === 'display' ? (d ? '<span class="sub-badge-vinculada"><i class="fa fa-link"></i> Sí</span>' : 'No') : (d ? 1 : 0); } }
			],
			order: [[1, 'asc']],
			pageLength: 10,
			info: false,
			responsive: { details: false },
			createdRow: function (fila) { fila.tabIndex = 0; },
			language: { emptyTable: 'Todavía no hay subrecetas guardadas. Créala con «Nueva subreceta».' }
		});
		$('#tablaSubrecetas tbody').on('click', 'tr', function () {
			var d = tabla.row(this).data();
			if (d) abrir(d.id_subreceta);
		}).on('keydown', 'tr', function (e) {
			if (e.which !== 13 && e.which !== 32) return;
			e.preventDefault();
			var d = tabla.row(this).data();
			if (d) abrir(d.id_subreceta);
		});

		// ---------------- costo (v1.90.0) ----------------
		// Igual que el servidor (Mrecetas::SQL_COSTO_RECETA): 1 unidad de receta = costo neto promedio / medida de receta
		function pesos(n) {
			// Con 2 decimales, igual que la tabla (Subrecetas/listado)
			return '$' + (Number(n) || 0).toLocaleString('es-CL', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		}
		function costoUnidad(n) {
			n = Number(n) || 0;
			return '$' + restoCortar3(n).toLocaleString('es-CL', { minimumFractionDigits: 2, maximumFractionDigits: n > 0 && n < 1 ? 3 : 2 });   // v1.98.0: máximo 3 decimales
		}
		function recalcularCosto() {
			var total = 0;
			filas.querySelectorAll('.subreceta-insumo').forEach(function (fila) {
				var opcion = fila.querySelector('select').selectedOptions[0];
				var cant = parseFloat(String(fila.querySelector('input[name="cantidad[]"]').value).replace(',', '.')) || 0;
				var sale = fila.querySelector('.sub-costo'), uni = fila.querySelector('.sub-costo-unitario'), um = fila.querySelector('.sub-unidad');
				var tiene = !!(opcion && opcion.value && opcion.hasAttribute('costoPP'));
				var cu = tiene ? parseFloat(opcion.getAttribute('costoPP')) || 0 : 0;
				var unidad = tiene ? String(opcion.getAttribute('umedida') || '').toLowerCase() : '';
				um.textContent = unidad ? '(' + unidad + ')' : '';
				if (!tiene) { sale.textContent = '—'; uni.textContent = ''; return; }
				total += cant * cu;
				sale.textContent = pesos(cant * cu);
				uni.textContent = cu > 0 ? costoUnidad(cu) + ' por ' + unidad : 'Sin costo: registra una compra del insumo';
			});
			var porciones = parseFloat(String(form.elements.rendimiento.value).replace(',', '.')) || 0;
			document.getElementById('sub-costo-total').textContent = pesos(total);
			document.getElementById('sub-costo-porciones').textContent = porciones > 0 ? restoNumero3(porciones) : '—';
			document.getElementById('sub-costo-porcion').textContent = porciones > 0 ? pesos(total / porciones) : '—';
		}
		filas.addEventListener('input', recalcularCosto);
		$(filas).on('change', 'select, input', recalcularCosto);   // select2 y el buscador de insumos avisan con jQuery
		form.elements.rendimiento.addEventListener('input', recalcularCosto);

		// ---------------- ventana ----------------
		function habilitarBusqueda(campo) {
			if (!$.fn.select2) return;
			var selector = $(campo);
			selector.select2({
				width: '100%',
				minimumResultsForSearch: 0,
				dropdownCssClass: 'subreceta-opciones-insumo',
				formatNoMatches: function () { return 'No se encontraron insumos.'; },
				matcher: function (termino, nombre, opcion) {
					var codigo = opcion.attr('cbarra') || '';
					return (nombre + ' ' + codigo).toLocaleLowerCase('es-CL').includes(termino.trim().toLocaleLowerCase('es-CL'));
				}
			});
			selector.on('select2-open', function () {
				$('.subreceta-opciones-insumo .select2-input').attr({ 'aria-label': 'Buscar insumo por nombre o código', placeholder: 'Buscar insumo' });
			});
		}
		function enfocarInsumo(campo) {
			if ($(campo).data('select2')) $(campo).select2('focus');
			else campo.focus();
		}
		function destruirSelector(campo) {
			if ($(campo).data('select2')) $(campo).select2('destroy');
		}
		function nuevaFila(datos) {
			var fila = document.getElementById('plantilla-insumo-subreceta').content.cloneNode(true);
			fila.querySelectorAll('label').forEach(function (etiqueta) {
				var campo = fila.getElementById(etiqueta.htmlFor);
				campo.id = campo.id.replace('nueva', String(secuencia));
				etiqueta.htmlFor = campo.id;
			});
			secuencia++;
			var campo = fila.querySelector('select');
			if (datos) {
				var idInsumo = String(datos.id_insumo);
				campo.value = idInsumo;
				if (!campo.value) {   // insumo que ya no está vigente: se ve, pero hay que cambiarlo para guardar
					var opcion = new Option('Insumo no disponible', idInsumo, true, true);
					opcion.dataset.noDisponible = '1';
					campo.add(opcion);
				}
				fila.querySelector('input').value = Number(datos.cantidad);
			}
			filas.appendChild(fila);
			habilitarBusqueda(campo);
			return campo;
		}
		function mostrarError(mensaje) {
			errorBox.hidden = !mensaje;
			errorBox.textContent = mensaje || '';
			if (mensaje) errorBox.focus();
		}
		function mostrarEstado(mensaje) {
			estado.hidden = !mensaje;
			estado.textContent = mensaje || '';
		}
		function llenar(datos) {
			var id = datos ? Number(datos.id_subreceta) || 0 : 0;
			form.elements.id_subreceta.value = id;
			form.elements.nombre.value = datos ? datos.nombre : '';
			form.elements.rendimiento.value = datos ? Number(datos.rendimiento) : 1;
			form.elements.preparacion.value = datos ? datos.preparacion || '' : '';
			eraVinculada = !!(datos && datos.vinculada);
			recetasVinculadas = datos ? Number(datos.recetas) || 0 : 0;
			casillaVinculada.checked = eraVinculada;
			pintarAvisoVinculada();
			titulo.textContent = id ? 'EDITAR SUBRECETA' : 'NUEVA SUBRECETA';
			filas.querySelectorAll('select').forEach(destruirSelector);
			filas.replaceChildren();
			secuencia = 0;
			if (datos && datos.insumos && datos.insumos.length) datos.insumos.forEach(nuevaFila);
			else nuevaFila();
			recalcularCosto();
			mostrarError('');
			mostrarEstado('');
		}
		function abrirVentana() {
			$modal.modal({ backdrop: 'static', keyboard: false });
		}
		function abrir(id) {
			if (consulta) consulta.abort();
			var pendiente = new AbortController();
			consulta = pendiente;
			llenar(null);
			titulo.textContent = 'EDITAR SUBRECETA';
			mostrarEstado('Cargando subreceta…');
			guardar.disabled = true;
			abrirVentana();
			fetch(RUTA + '?id=' + encodeURIComponent(id), { headers: { Accept: 'application/json' }, cache: 'no-store', credentials: 'same-origin', signal: pendiente.signal })
				.then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
				.then(function (datos) {
					if (consulta !== pendiente) return;
					llenar(datos);
					form.elements.nombre.focus();
				})
				.catch(function () {
					if (consulta === pendiente) mostrarEstado('No se pudo abrir la subreceta. Cierra la ventana y vuelve a elegirla.');
				})
				.finally(function () {
					if (consulta === pendiente) { consulta = null; guardar.disabled = false; }
				});
		}
		$('#subreceta-nueva').on('click', function () {
			if (consulta) consulta.abort();
			consulta = null;
			guardar.disabled = false;
			llenar(null);
			abrirVentana();
		});
		$modal.on('shown.bs.modal', function () {
			// El buscador de select2 (fuera de la ventana) necesita recibir el foco: se suelta el "foco atrapado" de Bootstrap
			$(document).off('focusin.bs.modal');
			if (!consulta) form.elements.nombre.focus();
		}).on('hidden.bs.modal', function (e) {
			if (e.target !== this) return;
			if (consulta) { consulta.abort(); consulta = null; }
			filas.querySelectorAll('select').forEach(destruirSelector);
		});

		agregar.addEventListener('click', function () { enfocarInsumo(nuevaFila()); });
		filas.addEventListener('click', function (evento) {
			var fila = evento.target.closest('.subreceta-insumo');
			if (!fila) return;
			var campo = fila.querySelector('select');
			var cantidad = fila.querySelector('input[name="cantidad[]"]');
			var boton = evento.target.closest('[data-buscar-insumo]');
			if (boton) { abrirBuscadorInsumos(campo, cantidad, boton); return; }
			if (!evento.target.closest('[data-quitar-insumo]')) return;
			if (filas.children.length === 1) {
				campo.value = '';
				$(campo).trigger('change');
				cantidad.value = '';
				recalcularCosto();
				enfocarInsumo(campo);
				return;
			}
			destruirSelector(campo);
			fila.remove();
			recalcularCosto();
			agregar.focus();
		});

		// Guardar: las mismas validaciones del servidor (Subrecetas/guardar); el mensaje se muestra en la ventana
		form.addEventListener('submit', function (evento) {
			evento.preventDefault();
			if (enviando) return;
			if (!form.reportValidity()) return;
			if (!avisoVinculada.hidden && !window.confirm(avisoVinculada.textContent + '\n\n¿Guardar de todas formas?')) return;
			enviando = true;
			guardar.disabled = true;
			mostrarError('');
			fetch(form.action, {
				method: 'POST', body: new FormData(form), credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }
			}).then(function (r) {
				return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; });
			}).then(function (res) {
				if (!res.ok || !res.j.ok) { mostrarError(res.j.error || 'No se pudo guardar la subreceta. Intenta de nuevo.'); return; }
				$modal.modal('hide');
				toastr.success(res.j.mensaje || 'Subreceta guardada.');
				tabla.ajax.reload(null, false);
			}).catch(function () {
				mostrarError('No hay conexión con el servidor. Intenta de nuevo.');
			}).finally(function () {
				enviando = false;
				guardar.disabled = false;
			});
		});

		// Volvió del guardado sin JavaScript con un error, o se abrió con Subrecetas?id=N
		if (AVISO) toastr.success(AVISO);
		if (INICIAL) {
			llenar(INICIAL);
			abrirVentana();
			if (ERROR_INICIAL) mostrarError(ERROR_INICIAL);
		}
	});
</script>
<?php endif; ?>
