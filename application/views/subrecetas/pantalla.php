<?php
$ruta = site_url('Subrecetas');
$nombre = $subreceta['nombre'] ?? '';
$idActual = (int)($subreceta['id_subreceta'] ?? 0);
$numeroVisible = static function ($valor) {
	$texto = is_scalar($valor) ? (string)$valor : '';
	return strpos($texto, '.') !== false ? rtrim(rtrim($texto, '0'), '.') : $texto;
};
$filas = ($subreceta['insumos'] ?? array()) ?: array(array('id_insumo' => 0, 'cantidad' => ''));
$filaInsumo = function ($fila, $n) use ($insumos, $numeroVisible) {
	$id = (int)$fila['id_insumo'];
	$enCatalogo = in_array($id, array_map('intval', array_column($insumos, 'id_insumo')), true);
	?>
	<div class="row subreceta-insumo">
		<div class="col-sm-7 form-group bi-con-boton">
			<label for="sub-insumo-<?= $n ?>">Insumo</label>
			<select class="form-control" name="id_insumo[]" id="sub-insumo-<?= $n ?>" required>
				<option value="">Selecciona un insumo</option>
				<?php if ($id > 0 && !$enCatalogo): ?><option value="<?= $id ?>" data-no-disponible="1" selected>Insumo no disponible</option><?php endif; ?>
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
		<div class="col-sm-3 form-group">
			<label for="sub-cantidad-<?= $n ?>">Cantidad</label>
			<input class="form-control" name="cantidad[]" id="sub-cantidad-<?= $n ?>" type="number" inputmode="decimal" min="0.000001" max="99999999.999999" step="0.000001" value="<?= html_escape($numeroVisible($fila['cantidad'])) ?>" required>
		</div>
		<div class="col-sm-2 form-group subreceta-quitar">
			<button type="button" class="btn btn-default" data-quitar-insumo>Quitar</button>
		</div>
	</div>
	<?php
};
?>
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
<div class="subreceta-vista">
	<div>
		<div class="panel panel-default">
			<div class="panel-heading subreceta-cabecera">
				<h2 class="panel-title" id="titulo-listado-subrecetas">Subrecetas guardadas</h2>
				<?php if ($disponible): ?>
					<a class="btn btn-primary" id="subreceta-nueva" href="<?= $ruta ?>">
						<i class="fa fa-plus" aria-hidden="true"></i> Nueva subreceta
					</a>
				<?php endif; ?>
			</div>
			<?php if ($subrecetas): ?>
				<div class="table-responsive" role="region" aria-labelledby="titulo-listado-subrecetas" tabindex="0">
					<table class="table subreceta-listado" id="lista-subrecetas">
						<thead><tr><th scope="col">Nombre</th><th scope="col" class="text-right">Costo por porción</th><th scope="col"><span class="sr-only">Acción</span></th></tr></thead>
						<tbody>
						<?php foreach ($subrecetas as $item): ?>
							<?php $idItem = (int)$item['id_subreceta']; $activa = $idItem === $idActual; ?>
							<tr data-subreceta="<?= $idItem ?>"<?= $activa ? ' class="subreceta-activa"' : '' ?>>
								<th scope="row"><a href="<?= $ruta . '?id=' . $idItem ?>"<?= $activa ? ' aria-current="true"' : '' ?>><?= html_escape($item['nombre']) ?></a></th>
								<td class="text-right subreceta-costo">$<?= number_format((float)$item['costo_porcion'], 2, ',', '.') ?></td>
								<td class="subreceta-flecha"><i class="fa fa-angle-right" aria-hidden="true"></i></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php else: ?>
				<div class="panel-body">Todavía no hay subrecetas guardadas.</div>
			<?php endif; ?>
		</div>
	</div>
	<div>
		<div class="panel panel-success">
			<div class="panel-heading subreceta-cabecera"><h2 class="panel-title" id="titulo-form-subreceta"><?= $idActual ? 'Editar subreceta' : 'Crear subreceta' ?></h2></div>
			<div class="panel-body">
				<?php if (!$disponible): ?>
					<p role="status">Vuelve a iniciar sesión para actualizar el módulo de Subrecetas.</p>
				<?php else: ?>
					<?php if ($error !== ''): ?><div class="alert alert-danger" role="alert" id="error-subreceta" tabindex="-1"><?= html_escape($error) ?></div><?php endif; ?>
					<?php if ($avisoguardado): ?><div class="alert alert-success" role="status" id="aviso-subreceta"><?= html_escape($avisoguardado) ?></div><?php endif; ?>
					<p id="estado-subreceta" role="status" hidden></p>
					<form method="post" action="<?= $ruta . '/guardar' ?>" id="form-subreceta" aria-labelledby="titulo-form-subreceta">
						<input type="hidden" name="csrf_web" value="<?= html_escape(csrf_web_token($this)) ?>">
						<input type="hidden" name="id_subreceta" value="<?= $idActual ?>">
						<div class="form-group">
							<label for="sub-nombre">Nombre</label>
							<input class="form-control" id="sub-nombre" name="nombre" value="<?= html_escape($nombre) ?>" maxlength="100" required>
						</div>
						<div class="form-group">
							<label for="sub-rendimiento">Porciones que rinde</label>
							<input class="form-control" id="sub-rendimiento" name="rendimiento" type="number" inputmode="decimal" min="0.000001" max="99999999.999999" step="0.000001" value="<?= html_escape($numeroVisible($subreceta['rendimiento'] ?? 1)) ?>" aria-describedby="ayuda-rendimiento-subreceta" required>
							<p class="help-block" id="ayuda-rendimiento-subreceta">Por ejemplo, si 800 g de salsa rinden 10 porciones, al agregar 1 porción a una pizza se usarán 80 g.</p>
						</div>
						<fieldset>
							<legend>Insumos</legend>
							<div id="filas-subreceta"><?php foreach ($filas as $n => $fila) $filaInsumo($fila, $n); ?></div>
							<button type="button" class="btn btn-default" id="agregar-insumo-subreceta">Agregar insumo</button>
						</fieldset>
						<div class="form-group subreceta-preparacion">
							<label for="sub-preparacion">Preparación <small>(opcional)</small></label>
							<textarea class="form-control" id="sub-preparacion" name="preparacion" maxlength="10000" rows="3"><?= html_escape($subreceta['preparacion'] ?? '') ?></textarea>
						</div>
						<button type="submit" class="btn btn-primary">Guardar subreceta</button>
					</form>
					<template id="plantilla-insumo-subreceta"><?php $filaInsumo(array('id_insumo' => 0, 'cantidad' => ''), 'nueva'); ?></template>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div>
<style>
	.subreceta-vista { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 18px; align-items: start; }
	.subreceta-vista .subreceta-cabecera { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 8px; min-height: 64px; }
	#subreceta-nueva i { color: inherit; margin-right: 4px; }
	.subreceta-listado { margin-bottom: 0; }
	.subreceta-listado > tbody > tr { cursor: pointer; }
	.subreceta-listado > tbody > tr > * { padding: 13px 16px; vertical-align: middle; }
	.subreceta-listado > tbody > tr:hover > *, .subreceta-listado > tbody > tr:focus-within > * { background-color: var(--t-oscuro-fondo-alt, #f3f7f4); }
	.subreceta-listado > tbody > tr.subreceta-activa > * { background-color: var(--t-primario-suave, #e8f5ec); }
	.subreceta-listado > tbody > tr.subreceta-activa > th { box-shadow: inset 3px 0 var(--t-primario, #15803d); }
	.subreceta-listado th a { color: var(--t-texto, #374151); overflow-wrap: anywhere; }
	.subreceta-listado th a:focus-visible { outline: 2px solid var(--t-primario, #15803d); outline-offset: 3px; }
	.subreceta-costo { white-space: nowrap; font-variant-numeric: tabular-nums; }
	.subreceta-flecha { width: 1%; color: var(--t-enlace, var(--t-primario, #15803d)); }
	.subreceta-quitar { padding-top: 24px; }
	.subreceta-preparacion { margin-top: 16px; }
	@media (max-width: 991px) { .subreceta-vista { grid-template-columns: minmax(0, 1fr); gap: 0; } }
	@media (max-width: 767px) {
		.subreceta-insumo { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: 8px; margin: 0 0 12px; }
		.subreceta-insumo > .form-group { width: auto; min-inline-size: 0; margin: 0; padding: 0; }
		.subreceta-insumo > .bi-con-boton { grid-column: 1 / -1; }
		.subreceta-insumo .bi-boton { right: 0; min-block-size: 44px; }
		.subreceta-vista .form-control { min-block-size: 44px; font-size: 16px; }
		.subreceta-vista .btn { min-block-size: 44px; white-space: normal; }
		.subreceta-listado > tbody > tr > * { padding-inline: 8px; }
	}
</style>
<script>
	document.addEventListener('DOMContentLoaded', function () {
		var form = document.getElementById('form-subreceta');
		if (!form) return;
		var filas = document.getElementById('filas-subreceta');
		var secuencia = filas.children.length;
		var agregar = document.getElementById('agregar-insumo-subreceta');
		var error = document.getElementById('error-subreceta');
		var aviso = document.getElementById('aviso-subreceta');
		var estado = document.getElementById('estado-subreceta');
		var nueva = document.getElementById('subreceta-nueva');
		var listado = document.getElementById('lista-subrecetas');
		var titulo = document.getElementById('titulo-form-subreceta');
		var guardar = form.querySelector('[type="submit"]');
		var consulta = null;
		filas.querySelectorAll('select').forEach(habilitarBusqueda);
		if (error) error.focus();

		function habilitarBusqueda(campo) {
			if (!window.jQuery || !$.fn.select2) return;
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
			if (window.jQuery && $(campo).data('select2')) $(campo).select2('focus');
			else campo.focus();
		}

		function destruirSelector(campo) {
			if (window.jQuery && $(campo).data('select2')) $(campo).select2('destroy');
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
				if (!campo.value) {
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

		function mostrarEstado(mensaje) {
			estado.hidden = !mensaje;
			estado.textContent = mensaje;
		}

		function mostrarFormulario(datos, direccion) {
			var id = datos ? Number(datos.id_subreceta) : 0;
			form.elements.id_subreceta.value = id;
			form.elements.nombre.value = datos ? datos.nombre : '';
			form.elements.rendimiento.value = datos ? Number(datos.rendimiento) : 1;
			form.elements.preparacion.value = datos ? datos.preparacion || '' : '';
			titulo.textContent = id ? 'Editar subreceta' : 'Crear subreceta';
			filas.querySelectorAll('select').forEach(destruirSelector);
			filas.replaceChildren();
			secuencia = 0;
			if (datos && datos.insumos.length) datos.insumos.forEach(nuevaFila);
			else nuevaFila();
			if (error) error.hidden = true;
			if (aviso) aviso.hidden = true;
			mostrarEstado('');
			if (listado) listado.querySelectorAll('tr[data-subreceta]').forEach(function (fila) {
				var activa = Number(fila.dataset.subreceta) === id;
				fila.classList.toggle('subreceta-activa', activa);
				var enlace = fila.querySelector('a');
				if (activa) enlace.setAttribute('aria-current', 'true');
				else enlace.removeAttribute('aria-current');
		});
			history.replaceState(history.state, '', direccion);
			form.elements.nombre.focus();
		}

		function clicNormal(evento) {
			return evento.button === 0 && !evento.ctrlKey && !evento.metaKey && !evento.shiftKey && !evento.altKey;
		}

		nueva.addEventListener('click', function (evento) {
			if (!clicNormal(evento)) return;
			evento.preventDefault();
			if (consulta) consulta.abort();
			consulta = null;
			form.removeAttribute('aria-busy');
			guardar.disabled = false;
			mostrarFormulario(null, nueva.href);
		});

		if (listado) listado.addEventListener('click', async function (evento) {
			var fila = evento.target.closest('tr[data-subreceta]');
			if (!fila || !clicNormal(evento)) return;
			evento.preventDefault();
			if (consulta) consulta.abort();
			var pendiente = new AbortController();
			consulta = pendiente;
			var direccion = fila.querySelector('a').href;
			form.setAttribute('aria-busy', 'true');
			guardar.disabled = true;
			mostrarEstado('Cargando subreceta…');
			try {
				var respuesta = await fetch(direccion, {
					headers: { Accept: 'application/json' }, cache: 'no-store', signal: pendiente.signal
			});
				if (!respuesta.ok) throw new Error();
				var datos = await respuesta.json();
				if (consulta === pendiente) mostrarFormulario(datos, direccion);
			} catch (e) {
				if (consulta === pendiente) mostrarEstado('No se pudo abrir la subreceta. Selecciónala nuevamente para reintentar.');
			} finally {
				if (consulta === pendiente) {
					consulta = null;
					form.removeAttribute('aria-busy');
					guardar.disabled = false;
				}
			}
		});

		agregar.addEventListener('click', function () {
			enfocarInsumo(nuevaFila());
		});
		filas.addEventListener('click', function (evento) {
			var fila = evento.target.closest('.subreceta-insumo');
			if (!fila) return;
			var campo = fila.querySelector('select');
			var cantidad = fila.querySelector('input[name="cantidad[]"]');
			var boton = evento.target.closest('[data-buscar-insumo]');
			if (boton) {
				abrirBuscadorInsumos(campo, cantidad, boton);
				return;
			}
			if (!evento.target.closest('[data-quitar-insumo]')) return;
			if (filas.children.length === 1) {
				campo.value = '';
				campo.dispatchEvent(new Event('change', { bubbles: true }));
				cantidad.value = '';
				enfocarInsumo(campo);
				return;
			}
			destruirSelector(campo);
			fila.remove();
			agregar.focus();
		});
		form.addEventListener('submit', function () {
			guardar.disabled = true;
		});
	});
</script>
