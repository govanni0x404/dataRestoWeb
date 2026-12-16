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
// v1.105.0 (pedido del usuario: "que sea con una tabla, y arriba lo busco y añado, que quede ese cuadrado verde"): un solo
// selector arriba (con el buscador de cuadrícula) y los insumos agregados en una tabla con su cantidad, costo y quitar.
$opcionesInsumo = function () use ($insumos) {
	foreach ($insumos as $insumo): ?>
		<option value="<?= (int)$insumo->id_insumo ?>" cbarra="<?= html_escape($insumo->cbarra ?? '') ?>"
			nombreInsumo="<?= html_escape($insumo->nombre_insumo) ?>" grupo="<?= html_escape($insumo->nombre_grupo_insumo) ?>"
			umedida="<?= html_escape($insumo->nombre_umedida) ?>" costoPP="<?= html_escape($insumo->costo_receta) ?>"
			esReceta="<?= html_escape($insumo->esreceta) ?>"><?= html_escape($insumo->nombre_insumo . ' · ' . $insumo->nombre_umedida) ?></option>
	<?php endforeach;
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
	.subreceta-preparacion { margin-top: 16px; }
	/* v1.90.0 (pedido del usuario: "valoriza las subrecetas"): costo de cada insumo, total y por porción */
	.sub-unidad { text-transform: none; letter-spacing: 0; color: var(--t-texto-tenue); }
	/* v1.105.0: barra para buscar y agregar, y tabla de insumos */
	.sub-agregar { display: grid; grid-template-columns: minmax(0, 1fr) 150px auto; gap: 10px; align-items: end; padding: 12px 14px;
		border: 1px solid var(--t-borde, #e5e7eb); border-radius: 10px; background: var(--t-fondo-alt, #f9fafb); }
	.sub-agregar .form-group { margin: 0; min-inline-size: 0; }
	.sub-agregar #sub-agregar-boton { min-block-size: 34px; white-space: nowrap; }
	.sub-agregar-aviso { margin: 6px 0 0; font-size: 12.5px; color: var(--t-texto-suave); min-block-size: 18px; }
	.sub-tabla-caja { margin-top: 10px; border: 1px solid var(--t-borde, #e5e7eb); border-radius: 10px; overflow-x: auto; }
	.sub-tabla { width: 100%; margin: 0; border-collapse: collapse; }
	.sub-tabla th { font-size: 11.5px; text-transform: uppercase; letter-spacing: .3px; color: var(--t-texto-suave); font-weight: 700;
		padding: 9px 12px; background: var(--t-fondo-alt, #f9fafb); border-bottom: 1px solid var(--t-borde, #e5e7eb); white-space: nowrap; }
	.sub-tabla td { padding: 8px 12px; border-bottom: 1px solid var(--t-borde, #e5e7eb); vertical-align: middle; }
	.sub-tabla tbody tr:last-child td { border-bottom: 0; }
	.sub-tabla .num { text-align: center; white-space: nowrap; }   /* v1.105.0: cantidad y costos centrados */
	.sub-tabla .sub-nombre b { display: block; }
	.sub-tabla .sub-nombre small { color: var(--t-texto-tenue); }
	.sub-tabla .sub-cant { display: flex; align-items: center; gap: 6px; justify-content: center; }
	.sub-tabla .sub-cant input { inline-size: 110px; text-align: center; }
	.sub-tabla .sub-cant span { color: var(--t-texto-tenue); font-size: 12px; min-inline-size: 48px; text-align: left; }
	.sub-tabla .sub-quitar { color: var(--t-peligro, #c9372c); }
	.sub-tabla tr.sub-no-disponible td { background: var(--t-peligro-fondo, #fef2f2); }
	.sub-tabla tr.sub-resaltada td { background: var(--t-primario-suave, #e8f5ec); transition: background .6s; }
	.sub-tabla-vacia td { text-align: center; color: var(--t-texto-tenue); padding: 22px 12px !important; }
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
		.sub-agregar { grid-template-columns: minmax(0, 1fr) 120px; }
		.sub-agregar #sub-agregar-boton { grid-column: 1 / -1; min-block-size: 44px; }
		.sub-agregar .bi-boton { min-block-size: 44px; }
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
						<div class="sub-agregar">
							<div class="form-group bi-con-boton">
								<label for="sub-agregar-insumo">Insumo</label>
								<select class="form-control" id="sub-agregar-insumo">
									<option value="">Busca o elige un insumo</option>
									<?php $opcionesInsumo(); ?>
								</select>
								<button type="button" class="bi-boton" id="sub-buscar-insumo" aria-label="Buscar insumo" aria-haspopup="dialog">
									<i class="fa fa-th-large" aria-hidden="true"></i>
								</button>
							</div>
							<div class="form-group">
								<label for="sub-agregar-cantidad">Cantidad <span class="sub-unidad" id="sub-agregar-unidad"></span></label>
								<input class="form-control" id="sub-agregar-cantidad" type="number" inputmode="decimal" min="0.000001" max="99999999.999999" step="0.000001" autocomplete="off">
							</div>
							<button type="button" class="btn btn-success" id="sub-agregar-boton"><i class="fa fa-plus"></i> Agregar</button>
						</div>
						<p class="sub-agregar-aviso" id="sub-agregar-aviso" role="status"></p>
						<div class="sub-tabla-caja">
							<table class="sub-tabla" id="sub-tabla-insumos" aria-label="Insumos de la subreceta">
								<thead>
									<tr><th scope="col">Insumo</th><th scope="col" class="num">Cantidad</th><th scope="col" class="num">Costo unitario</th><th scope="col" class="num">Costo</th><th scope="col"><span class="sr-only">Quitar</span></th></tr>
								</thead>
								<tbody id="filas-subreceta"></tbody>
							</table>
						</div>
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

<script>
	document.addEventListener('DOMContentLoaded', function () {
		var RUTA = <?= json_encode($ruta) ?>;
		var INICIAL = <?= json_encode($inicial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var ERROR_INICIAL = <?= json_encode((string)($error ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var AVISO = <?= json_encode((string)($avisoguardado ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
		var $modal = $('#ModalSubreceta');
		var form = document.getElementById('form-subreceta');
		var filas = document.getElementById('filas-subreceta');
		var selAgregar = document.getElementById('sub-agregar-insumo');
		var cantAgregar = document.getElementById('sub-agregar-cantidad');
		var botonAgregar = document.getElementById('sub-agregar-boton');
		var avisoAgregar = document.getElementById('sub-agregar-aviso');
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
		/** v1.105.0: datos del insumo desde la lista (nombre, código, unidad y costo por unidad de receta) */
		function datosInsumo(id) {
			var o = selAgregar.querySelector('option[value="' + Number(id) + '"]');
			if (!o || !Number(id)) return null;
			return { nombre: o.getAttribute('nombreInsumo') || o.textContent, codigo: o.getAttribute('cbarra') || '',
				unidad: String(o.getAttribute('umedida') || '').toLowerCase(), costo: parseFloat(o.getAttribute('costoPP')) || 0 };
		}
		function recalcularCosto() {
			var total = 0;
			filas.querySelectorAll('tr[data-id]').forEach(function (fila) {
				var ins = datosInsumo(fila.dataset.id);
				var cant = parseFloat(String(fila.querySelector('input[name="cantidad[]"]').value).replace(',', '.')) || 0;
				var cu = ins ? ins.costo : 0;
				total += cant * cu;
				fila.querySelector('.sub-cu').textContent = !ins ? '—' : (cu > 0 ? costoUnidad(cu) + ' / ' + ins.unidad : 'Sin costo');
				fila.querySelector('.sub-total').textContent = ins ? pesos(cant * cu) : '—';
				fila.querySelector('.sub-cu').title = ins && !(cu > 0) ? 'Registra una compra del insumo para tener su costo' : '';
			});
			var porciones = parseFloat(String(form.elements.rendimiento.value).replace(',', '.')) || 0;
			document.getElementById('sub-costo-total').textContent = pesos(total);
			document.getElementById('sub-costo-porciones').textContent = porciones > 0 ? restoNumero3(porciones) : '—';
			document.getElementById('sub-costo-porcion').textContent = porciones > 0 ? pesos(total / porciones) : '—';
		}
		filas.addEventListener('input', recalcularCosto);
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
		function enfocarInsumo() {
			if ($(selAgregar).data('select2')) $(selAgregar).select2('focus');
			else selAgregar.focus();
		}
		function pintarVacia() {
			var vacia = filas.querySelector('.sub-tabla-vacia');
			var hay = !!filas.querySelector('tr[data-id]');
			if (hay && vacia) vacia.remove();
			if (!hay && !vacia) {
				var tr = document.createElement('tr');
				tr.className = 'sub-tabla-vacia';
				tr.innerHTML = '<td colspan="5">Todavía no hay insumos. Búscalos arriba y pulsa «Agregar».</td>';
				filas.appendChild(tr);
			}
		}
		/** Una fila de la tabla: el insumo (id_insumo[] oculto), su cantidad (cantidad[]), costos y quitar. */
		function filaInsumo(id, cantidad) {
			var ins = datosInsumo(id);
			var tr = document.createElement('tr');
			tr.dataset.id = String(Number(id));
			if (!ins) tr.className = 'sub-no-disponible';
			var nombre = document.createElement('td');
			nombre.className = 'sub-nombre';
			var b = document.createElement('b');
			b.textContent = ins ? ins.nombre : 'Insumo no disponible (N° ' + Number(id) + ')';
			var sm = document.createElement('small');
			sm.textContent = ins ? (ins.codigo ? 'Cód. ' + ins.codigo : '') : 'Ya no está vigente: quítalo para poder guardar.';
			var oculto = document.createElement('input');
			oculto.type = 'hidden'; oculto.name = 'id_insumo[]'; oculto.value = String(Number(id));
			nombre.append(b, sm, oculto);
			var tdCant = document.createElement('td');
			tdCant.className = 'num';
			var caja = document.createElement('div');
			caja.className = 'sub-cant';
			var campo = document.createElement('input');
			campo.className = 'form-control input-sm'; campo.type = 'number'; campo.name = 'cantidad[]'; campo.inputMode = 'decimal';
			campo.min = '0.000001'; campo.max = '99999999.999999'; campo.step = '0.000001'; campo.required = true;
			campo.value = String(Number(cantidad));
			campo.setAttribute('aria-label', 'Cantidad de ' + (ins ? ins.nombre : 'insumo no disponible'));
			var uni = document.createElement('span');
			uni.textContent = ins ? ins.unidad : '';
			caja.append(campo, uni);
			tdCant.append(caja);
			var cu = document.createElement('td'); cu.className = 'num sub-cu';
			var total = document.createElement('td'); total.className = 'num sub-total';
			var tdQuitar = document.createElement('td'); tdQuitar.className = 'text-center';
			var quitar = document.createElement('button');
			quitar.type = 'button'; quitar.className = 'btn btn-link sub-quitar'; quitar.dataset.quitarInsumo = '';
			quitar.setAttribute('aria-label', 'Quitar ' + (ins ? ins.nombre : 'insumo'));
			quitar.innerHTML = '<i class="fa fa-trash-o" aria-hidden="true"></i>';
			tdQuitar.append(quitar);
			tr.append(nombre, tdCant, cu, total, tdQuitar);
			filas.appendChild(tr);
			return tr;
		}
		/** Agrega lo elegido arriba. Si el insumo ya está en la tabla, suma la cantidad. Devuelve false si falta algo. */
		function agregarElegido(silencioso) {
			var id = Number(selAgregar.value);
			var cant = parseFloat(String(cantAgregar.value).replace(',', '.'));
			if (!id) { if (!silencioso) { avisoAgregar.textContent = 'Elige un insumo.'; enfocarInsumo(); } return false; }
			if (!(cant > 0)) { if (!silencioso) { avisoAgregar.textContent = 'Escribe la cantidad (mayor que 0).'; cantAgregar.focus(); } return false; }
			var ins = datosInsumo(id);
			var fila = filas.querySelector('tr[data-id="' + id + '"]');
			if (fila) {
				var campo = fila.querySelector('input[name="cantidad[]"]');
				campo.value = String(Number(((parseFloat(campo.value) || 0) + cant).toPrecision(14)));
				avisoAgregar.textContent = 'Se sumó a ' + ins.nombre + ': ahora son ' + restoNumero3(Number(campo.value)) + ' ' + ins.unidad + '.';
			} else {
				fila = filaInsumo(id, cant);
				avisoAgregar.textContent = 'Se agregó ' + ins.nombre + '.';
			}
			fila.classList.add('sub-resaltada');
			setTimeout(function () { fila.classList.remove('sub-resaltada'); }, 900);
			$(selAgregar).val('').trigger('change');
			cantAgregar.value = '';
			pintarVacia();
			recalcularCosto();
			if (!silencioso) enfocarInsumo();
			return true;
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
			filas.replaceChildren();
			(datos && datos.insumos ? datos.insumos : []).forEach(function (f) { filaInsumo(f.id_insumo, f.cantidad); });
			$(selAgregar).val('').trigger('change');
			cantAgregar.value = '';
			avisoAgregar.textContent = '';
			document.getElementById('sub-agregar-unidad').textContent = '';
			pintarVacia();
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
		});

		habilitarBusqueda(selAgregar);
		$(selAgregar).on('change', function () {
			var ins = datosInsumo(selAgregar.value);
			document.getElementById('sub-agregar-unidad').textContent = ins && ins.unidad ? '(' + ins.unidad + ')' : '';
			if (ins) { avisoAgregar.textContent = ''; setTimeout(function () { cantAgregar.focus(); }, 0); }
		});
		document.getElementById('sub-buscar-insumo').addEventListener('click', function () { abrirBuscadorInsumos(selAgregar, cantAgregar, this); });
		botonAgregar.addEventListener('click', function () { agregarElegido(false); });
		cantAgregar.addEventListener('keydown', function (e) {   // Enter en la cantidad agrega (no guarda la subreceta)
			if (e.key !== 'Enter') return;
			e.preventDefault();
			agregarElegido(false);
		});
		filas.addEventListener('click', function (evento) {
			var boton = evento.target.closest('[data-quitar-insumo]');
			if (!boton) return;
			boton.closest('tr').remove();
			pintarVacia();
			recalcularCosto();
			enfocarInsumo();
		});

		// Guardar: las mismas validaciones del servidor (Subrecetas/guardar); el mensaje se muestra en la ventana
		form.addEventListener('submit', function (evento) {
			evento.preventDefault();
			if (enviando) return;
			// Lo elegido arriba sin pulsar «Agregar» también entra; sin insumos en la tabla no se puede guardar
			if (selAgregar.value && cantAgregar.value) agregarElegido(true);
			if (!filas.querySelector('tr[data-id]')) { mostrarError('Agrega al menos un insumo a la subreceta: búscalo arriba y pulsa «Agregar».'); enfocarInsumo(); return; }
			if (filas.querySelector('tr.sub-no-disponible')) { mostrarError('Quita los insumos que ya no están disponibles (en rojo) para poder guardar.'); return; }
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
