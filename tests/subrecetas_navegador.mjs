/**
 * v1.104.0 (pedido del usuario: subreceta que entra en la receta como una sola línea y se actualiza sola): revisa en un
 * navegador de verdad
 *  - Subrecetas: la casilla «Actualizar las recetas que la usan», la columna «Se actualiza sola» y el aviso al apagarla;
 *  - Recetas: la subreceta vinculada se ve como UNA línea con sus porciones (y «Ver insumos»), el botón cambia a
 *    «Agregar subreceta», agregarla otra vez suma porciones y al grabar quedan las porciones nuevas.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/subrecetas_navegador.mjs URL COPIA
 *
 * Solo en una copia de la base (graba insumos, una subreceta y una receta ficticios). Lo corre tests/todas.php.
 * Con MANUAL_CAPTURAS=/carpeta guarda las capturas del manual (tests/lib_capturas_manual.mjs).
 */
import { execSync } from 'node:child_process';
import { abrirNavegador, esperar } from './lib_navegador.mjs';
import { capturaManual } from './lib_capturas_manual.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/subrecetas_navegador.mjs URL COPIA (graba datos ficticios: solo en una copia)');
	process.exit(1);
}
const psql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -X -q -v ON_ERROR_STOP=1', { input: q + ';', encoding: 'utf8' }).trim();
const suf = String(Date.now()).slice(-6);

// Insumos ficticios ($100 y $50 la unidad), copiando grupo, unidades e impuestos de un insumo de la copia
for (const [cb, nombre, costo] of [['SNA', 'TOMATE PERA DEMO', 100], ['SNB', 'ACEITE OLIVA DEMO', 50]]) {
	psql(`INSERT INTO insumo (id_insumo, cbarra, nombre_insumo, id_grupo_insumo, umedida_inventario, umedida_receta, id_umedida_inventario,
		id_umedida_receta, id_impto_iva, id_impto_adicional, costo_neto_ppp, costo_bruto_ppp, merma, esreceta, precio_ucompra, vigente)
		SELECT (SELECT max(id_insumo) + 1 FROM insumo), '${cb}${suf}', '${nombre} ${suf}', i.id_grupo_insumo, 1, 1, i.id_umedida_inventario,
		i.id_umedida_receta, i.id_impto_iva, i.id_impto_adicional, ${costo}, ${costo * 1.19}, 0, false, ${costo}, true
		FROM insumo i WHERE i.vigente IS TRUE AND i.id_umedida_receta IS NOT NULL ORDER BY i.id_insumo LIMIT 1`);
}
const A = Number(psql(`SELECT id_insumo FROM insumo WHERE cbarra = 'SNA${suf}'`)), B = Number(psql(`SELECT id_insumo FROM insumo WHERE cbarra = 'SNB${suf}'`));
const SUB = 'SALSA POMODORO DEMO ' + suf, REC = 'PIZZA MARGARITA DEMO ' + suf;

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
// Mientras la página cambia (navegar, recargar) Chrome puede no devolver resultado: cuenta como «todavía no»
const js = async (expression) => { const r = await nav.cmd('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true }); return r && r.result ? r.result.value : undefined; };
const esperarQue = async (cond, ms = 15000) => { for (let i = 0; i < ms / 200; i++) { if (await js(cond)) return true; await esperar(200); } return false; };
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Subrecetas' });
	await esperarQue("document.readyState === 'complete' && !!window.jQuery && !!document.querySelector('#form-subreceta')");
	revisar('la ventana de la subreceta tiene la casilla «Actualizar las recetas que la usan»', await js(
		"!!document.querySelector('#sub-vinculada') && document.querySelector('label[for=sub-vinculada]').textContent.includes('Actualizar las recetas que la usan')"));
	// La subreceta se graba como lo hace la ventana (mismo formulario, con su clave anti-CSRF)
	const guardada = await js(`(() => { const f = new FormData(document.querySelector('#form-subreceta'));
		f.set('id_subreceta', '0'); f.set('nombre', ${JSON.stringify(SUB)}); f.set('rendimiento', '2'); f.set('preparacion', ''); f.set('vinculada', '1');
		f.delete('id_insumo[]'); f.delete('cantidad[]');
		f.append('id_insumo[]', '${A}'); f.append('cantidad[]', '4'); f.append('id_insumo[]', '${B}'); f.append('cantidad[]', '2');
		return fetch(${JSON.stringify(BASE + '/Subrecetas/guardar')}, { method: 'POST', body: f, credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(r => r.json()); })()`);
	const idSub = Number(guardada && guardada.id_subreceta);
	// Otra sin la casilla (se copia como siempre): 6 tomates y 3 aceites, rinde 3 (2 y 1 por porción)
	const copiada = await js(`(() => { const f = new FormData(document.querySelector('#form-subreceta'));
		f.set('id_subreceta', '0'); f.set('nombre', ${JSON.stringify('SALSA COPIADA DEMO ' + suf)}); f.set('rendimiento', '3'); f.set('preparacion', ''); f.delete('vinculada');
		f.delete('id_insumo[]'); f.delete('cantidad[]');
		f.append('id_insumo[]', '${A}'); f.append('cantidad[]', '6'); f.append('id_insumo[]', '${B}'); f.append('cantidad[]', '3');
		return fetch(${JSON.stringify(BASE + '/Subrecetas/guardar')}, { method: 'POST', body: f, credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(r => r.json()); })()`);
	const idCop = Number(copiada && copiada.id_subreceta);
	revisar('se guarda otra subreceta sin la casilla', idCop > 0, JSON.stringify(copiada));
	revisar('se guarda una subreceta con la casilla (4 tomates y 2 aceites, rinde 2 porciones)', idSub > 0, JSON.stringify(guardada));

	// Receta con la subreceta en una línea (1,5 porciones), grabada como la pantalla
	await nav.cmd('Page.navigate', { url: BASE + '/Recetas' });
	await esperarQue("document.readyState === 'complete' && !!window.tableRecetas && !!window.recSubrecetasEnvio");
	const rec = await js(`new Promise(ok => jQuery.post(base_url + 'index.php/Recetas/llenarFamiliaReceta', {}, f => jQuery.post(base_url + 'index.php/Recetas/llenarSeccionReceta', {}, s => {
		const fam = JSON.parse(f)[0].id_familia_receta, sec = JSON.parse(s)[0].id_seccion;
		jQuery.post(base_url + 'index.php/Recetas/grabarReceta', { prod: { id_receta: 0, nombre_receta: ${JSON.stringify(REC)}, rendimiento: 1, precio_venta: 8900,
			id_umedida: ${JSON.stringify(psql("SELECT min(id_umedida) FROM umedida"))}, id_familia_receta: fam, id_seccion: sec, preparacion: '' },
			reemplazar_insumos: '1', subrecetas: JSON.stringify([{ id_subreceta: ${idSub}, porciones: '1.5' }]) }, r => ok(JSON.parse(r)));
	})))`);
	const idRec = Number(rec && rec.id_receta);
	revisar('se graba una receta solo con la subreceta (1,5 porciones)', rec && rec.status === 'success' && idRec > 0, JSON.stringify(rec));

	// Subrecetas: columna y aviso al apagar la casilla
	await nav.cmd('Page.navigate', { url: BASE + '/Subrecetas' });
	await esperarQue("document.readyState === 'complete' && !!window.jQuery && jQuery('#tablaSubrecetas').DataTable().rows().count() > 0");
	// v1.105.0: la ventana carga los insumos en una tabla; arriba se busca y se agrega
	const SUB3 = 'SALSA TABLA DEMO ' + suf;
	await js("document.querySelector('#subreceta-nueva').click()");
	await esperarQue("document.querySelector('#ModalSubreceta').classList.contains('in')");
	await esperar(400);
	revisar('la ventana nueva parte con la tabla vacía y su mensaje', await js(
		"!document.querySelector('#filas-subreceta tr[data-id]') && document.querySelector('#filas-subreceta .sub-tabla-vacia').textContent.includes('Búscalos arriba')"));
	revisar('arriba están el selector con el cuadrado verde para buscar, la cantidad y «Agregar»', await js(
		"!!document.querySelector('.sub-agregar #sub-agregar-insumo') && !!document.querySelector('.sub-agregar #sub-buscar-insumo.bi-boton') && !!document.querySelector('#sub-agregar-cantidad') && document.querySelector('#sub-agregar-boton').textContent.includes('Agregar')"));
	await js(`(() => { document.querySelector('#sub-nombre').value = ${JSON.stringify(SUB3)}; document.querySelector('#sub-rendimiento').value = '2'; })()`);
	const agregarArriba = (id, cant) => js(`(() => { jQuery('#sub-agregar-insumo').val('${id}').trigger('change'); document.querySelector('#sub-agregar-cantidad').value = '${cant}';
		document.querySelector('#sub-agregar-boton').click(); return document.querySelectorAll('#filas-subreceta tr[data-id]').length; })()`);
	await agregarArriba(A, 4);
	revisar('al agregar, el insumo entra a la tabla con su unidad y costo ($400)', await js(
		`(() => { const tr = document.querySelector('#filas-subreceta tr[data-id="${A}"]'); return !!tr && tr.querySelector('input[name="cantidad[]"]').value === '4' && tr.querySelector('.sub-total').textContent.includes('400'); })()`));
	revisar('y la barra de arriba queda limpia para el siguiente', await js("document.querySelector('#sub-agregar-insumo').value === '' && document.querySelector('#sub-agregar-cantidad').value === ''"));
	await agregarArriba(A, 1);
	revisar('el mismo insumo otra vez suma la cantidad (5) en la misma fila', await js(
		`document.querySelectorAll('#filas-subreceta tr[data-id="${A}"]').length === 1 && document.querySelector('#filas-subreceta tr[data-id="${A}"] input[name="cantidad[]"]').value === '5'
		&& document.querySelector('#sub-agregar-aviso').textContent.includes('Se sumó')`));
	await agregarArriba(B, 2);
	revisar('con 2 insumos el costo total es $600 y por porción $300', await js(
		"document.querySelectorAll('#filas-subreceta tr[data-id]').length === 2 && document.querySelector('#sub-costo-total').textContent.includes('600') && document.querySelector('#sub-costo-porcion').textContent.includes('300')"),
		await js("document.querySelector('#sub-costo-total').textContent + ' / ' + document.querySelector('#sub-costo-porcion').textContent"));
	await js(`document.querySelector('#filas-subreceta tr[data-id="${B}"] [data-quitar-insumo]').click()`);
	revisar('quitar saca la fila y recalcula ($500)', await js(`!document.querySelector('#filas-subreceta tr[data-id="${B}"]') && document.querySelector('#sub-costo-total').textContent.includes('500')`));
	await js(`(() => { jQuery('#sub-agregar-insumo').val('${B}').trigger('change'); const c = document.querySelector('#sub-agregar-cantidad'); c.value = '2';
		c.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })); })()`);
	revisar('Enter en la cantidad agrega el insumo (y no guarda la ventana)', await js(
		`!!document.querySelector('#filas-subreceta tr[data-id="${B}"]') && document.querySelector('#ModalSubreceta').classList.contains('in')`));
	await js(`document.querySelector('#filas-subreceta tr[data-id="${A}"] input[name="cantidad[]"]').value = '6'; document.querySelector('#filas-subreceta').dispatchEvent(new Event('input', { bubbles: true }))`);
	revisar('cambiar la cantidad en la tabla recalcula ($700)', await js("document.querySelector('#sub-costo-total').textContent.includes('700')"));
	await capturaManual(js, nav.cmd, 'SubrecetaTabla.png', '#ModalSubreceta fieldset', [['.sub-agregar .bi-con-boton', 1], ['#sub-agregar-cantidad', 2], ['#sub-agregar-boton', 3],
		['#filas-subreceta tr[data-id] input[name="cantidad[]"]', 4], ['#filas-subreceta tr[data-id] [data-quitar-insumo]', 5]], 14);
	await js("document.querySelector('#sub-guardar').click()");
	await esperarQue("!document.querySelector('#ModalSubreceta').classList.contains('in')");
	await esperar(600);
	revisar('se guarda desde la ventana con sus 2 insumos (6 tomates y 2 aceites)',
		psql(`SELECT string_agg(d.id_insumo || ':' || d.cantidad::float, ' ' ORDER BY d.id_insumo) FROM detalle_subreceta_web d JOIN subreceta_web s ON s.id_subreceta = d.id_subreceta WHERE s.nombre = '${SUB3}'`) === `${A}:6 ${B}:2`,
		psql(`SELECT string_agg(d.id_insumo || ':' || d.cantidad, ' ') FROM detalle_subreceta_web d JOIN subreceta_web s ON s.id_subreceta = d.id_subreceta WHERE s.nombre = '${SUB3}'`));
	await js(`jQuery('#tablaSubrecetas').DataTable().ajax.reload(null, false)`);
	await esperar(800);
	await js(`jQuery('#tablaSubrecetas').DataTable().search(${JSON.stringify(SUB3)}).draw()`);
	await esperar(300);
	await js("document.querySelector('#tablaSubrecetas tbody tr').click()");
	await esperarQue("document.querySelector('#ModalSubreceta').classList.contains('in') && document.querySelectorAll('#filas-subreceta tr[data-id]').length === 2");
	revisar('al volver a abrirla, la tabla muestra sus 2 insumos con sus cantidades', await js(
		`document.querySelector('#filas-subreceta tr[data-id="${A}"] input[name="cantidad[]"]').value === '6' && document.querySelector('#filas-subreceta tr[data-id="${B}"] input[name="cantidad[]"]').value === '2'`));
	await js("jQuery('#ModalSubreceta').modal('hide')");
	await esperar(400);
	await js("document.querySelector('#subreceta-nueva').click()");
	await esperarQue("document.querySelector('#ModalSubreceta').classList.contains('in')");
	await js("document.querySelector('#sub-nombre').value = 'SIN INSUMOS DEMO'; document.querySelector('#sub-guardar').click()");
	await esperar(300);
	revisar('sin insumos en la tabla no deja guardar y dice qué hacer', await js(
		"!document.querySelector('#sub-error').hidden && document.querySelector('#sub-error').textContent.includes('Agrega al menos un insumo')"));
	await js("jQuery('#ModalSubreceta').modal('hide')");
	await esperar(400);
	await js(`jQuery('#tablaSubrecetas').DataTable().search(${JSON.stringify(SUB)}).draw()`);
	await esperar(300);
	revisar('el listado muestra «Se actualiza sola: Sí» y usada en 1 receta', await js(
		"(() => { const td = [...document.querySelectorAll('#tablaSubrecetas tbody tr:first-child td')].map(x => x.textContent.trim()); return td.includes('Sí') && td[6] === '1'; })()"),
		await js("[...document.querySelectorAll('#tablaSubrecetas tbody tr:first-child td')].map(x => x.textContent.trim()).join(' | ')"));
	await js("document.querySelector('#tablaSubrecetas tbody tr').click()");
	await esperarQue("document.querySelector('#ModalSubreceta').classList.contains('in') && document.querySelector('#sub-nombre').value !== ''");
	await esperar(400);
	revisar('al abrirla, la casilla viene marcada y sin aviso', await js("document.querySelector('#sub-vinculada').checked && document.querySelector('#sub-vinculada-aviso').hidden"));
	await capturaManual(js, nav.cmd, 'SubrecetaVinculada.png', '.sub-vinculada', [['.sub-vinculada-check', 1]], 16);
	await js("document.querySelector('#sub-vinculada').click()");
	revisar('al apagarla avisa que la usa 1 receta y que se quedará con los insumos copiados', await js(
		"!document.querySelector('#sub-vinculada-aviso').hidden && document.querySelector('#sub-vinculada-aviso').textContent.includes('se usa en 1 receta') && document.querySelector('#sub-vinculada-aviso').textContent.includes('ya no se actualizan solas')"));
	await js("document.querySelector('#sub-vinculada').click()");
	revisar('al volver a marcarla el aviso desaparece', await js("document.querySelector('#sub-vinculada-aviso').hidden"));
	await js("jQuery('#ModalSubreceta').modal('hide')");

	// Recetas: la subreceta en una línea
	await nav.cmd('Page.navigate', { url: BASE + '/Recetas' });
	await esperarQue("document.readyState === 'complete' && !!window.tableRecetas && tableRecetas.rows().count() > 0");
	await js(`tableRecetas.search(${JSON.stringify(REC)}).draw()`);
	await esperar(400);
	await js("tableRecetas.row({ search: 'applied' }).select()");
	const linea = await esperarQue("document.querySelectorAll('#tableInsumoReceta tbody tr.rec-fila-sub').length === 1 && !document.querySelector('#btnGrabarInsumo').disabled");
	const fila = await js(`(() => { const tr = document.querySelector('#tableInsumoReceta tbody tr.rec-fila-sub'); if (!tr) return null; const td = tr.children;
		return { filas: document.querySelectorAll('#tableInsumoReceta tbody tr').length, nombre: td[3].textContent, porciones: tr.querySelector('input[type=text]').value,
			unidad: td[6].textContent, total: td[8].textContent, insumos: [...tr.querySelectorAll('.rec-sub-detalle li')].map(x => x.textContent) }; })()`);
	revisar('la receta muestra la subreceta en UNA línea (no sus 2 insumos)', linea && fila && fila.filas === 1 && fila.nombre.includes(SUB), JSON.stringify(fila));
	revisar('la línea dice 1,5 porciones y cuesta $375 (1,5 x $250)', fila && Number(fila.porciones) === 1.5 && fila.unidad === 'porciones' && fila.total === '375.00', JSON.stringify(fila));
	revisar('«Ver insumos» lista lo que lleva cada porción (2 tomates y 1 aceite)', fila && fila.insumos.length === 2 && fila.insumos.some(x => x.includes('TOMATE PERA DEMO') && x.includes(': 2 ')), JSON.stringify(fila && fila.insumos));
	revisar('el resumen cuenta el costo de la línea ($375)', await js("document.querySelector('#rrTotal').textContent === '$375'"), await js("document.querySelector('#rrTotal').textContent"));
	await esperarQue(`!!document.querySelector('#rec-sub-elegir option[value="${idSub}"]')`);
	await js(`jQuery('#rec-sub-elegir').val('${idSub}').trigger('change')`);
	revisar('al elegir la subreceta el botón dice «Agregar subreceta (1 línea, se actualiza sola)»', await js(
		"document.querySelector('#rec-sub-agregar').textContent.includes('Agregar subreceta (1 línea, se actualiza sola)') && !document.querySelector('#rec-sub-ayuda').hidden"));
	if (process.env.MANUAL_CAPTURAS) {   // más ancho, para que la tabla de la receta se vea completa
		await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1700, height: 1000, deviceScaleFactor: 1, mobile: false });
		await esperar(500);
		await capturaManual(js, nav.cmd, 'RecetaSubrecetaAgregar.png', '#rec-subrecetas', [['#rec-subrecetas .select2-container', 1], ['#rec-sub-agregar', 2]], 14);
		await capturaManual(js, nav.cmd, 'RecetaSubrecetaLinea.png', '#tableInsumoReceta', [['#tableInsumoReceta tbody tr.rec-fila-sub td:nth-child(4)', 1],
			['#tableInsumoReceta tbody tr.rec-fila-sub input[type=text]', 2], ['#tableInsumoReceta tbody tr.rec-fila-sub td:nth-child(9)', 3]], 18);
		await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1366, height: 900, deviceScaleFactor: 1, mobile: false });
	}
	await js("document.querySelector('#rec-sub-agregar').click()");
	revisar('agregarla otra vez suma 1 porción en la misma línea (2,5)', await js(
		"document.querySelectorAll('#tableInsumoReceta tbody tr.rec-fila-sub').length === 1 && Number(document.querySelector('#tableInsumoReceta tbody tr.rec-fila-sub input[type=text]').value) === 2.5"));
	await js("document.querySelector('#btnGrabarInsumo').click()");
	await esperarQue(`!document.querySelector('#modalReceta').classList.contains('in')`);
	await esperar(800);
	revisar('al grabar quedan 2,5 porciones y los insumos detrás: 5 tomates y 2,5 aceites',
		Number(psql(`SELECT porciones FROM receta_subreceta_web WHERE id_receta = ${idRec} AND id_subreceta = ${idSub}`)) === 2.5
		&& Number(psql(`SELECT sum(cantidad) FROM detalle_receta WHERE id_receta = ${idRec} AND id_insumo = ${A} AND vigente`)) === 5
		&& Number(psql(`SELECT sum(cantidad) FROM detalle_receta WHERE id_receta = ${idRec} AND id_insumo = ${B} AND vigente`)) === 2.5,
		psql(`SELECT string_agg(id_insumo || ':' || cantidad || ':' || COALESCE(id_subreceta_web, 0), ' ') FROM detalle_receta WHERE id_receta = ${idRec} AND vigente`));

	// Subreceta sin la casilla: el botón de siempre copia sus insumos como líneas normales
	await nav.cmd('Page.navigate', { url: BASE + '/Recetas' });
	await esperarQue("document.readyState === 'complete' && !!window.tableRecetas && !!document.querySelector('#btnNuevaReceta')");
	await js("document.querySelector('#btnNuevaReceta').click()");
	await esperarQue(`!!document.querySelector('#rec-sub-elegir option[value="${idCop}"]')`);
	await js(`jQuery('#rec-sub-elegir').val('${idCop}').trigger('change')`);
	revisar('con la subreceta sin casilla el botón dice «Agregar insumos de la subreceta»', await js(
		"document.querySelector('#rec-sub-agregar').textContent.includes('Agregar insumos de la subreceta') && document.querySelector('#rec-sub-ayuda').hidden"));
	await js("document.querySelector('#rec-sub-agregar').click()");
	const copiadas = await js(`[...document.querySelectorAll('#tableInsumoReceta tbody tr')].map(tr => ({ sub: tr.classList.contains('rec-fila-sub'), id: Number(tr.children[1].textContent), cant: Number(tr.querySelector('input[type=text]').value) }))`);
	revisar('copia sus 2 insumos como líneas normales (2 tomates y 1 aceite), sin línea de subreceta', Array.isArray(copiadas) && copiadas.length === 2 && copiadas.every(x => !x.sub)
		&& copiadas.some(x => x.id === A && x.cant === 2) && copiadas.some(x => x.id === B && x.cant === 1), JSON.stringify(copiadas));
	await js("jQuery('#modalReceta').modal('hide')");

	// La receta desde la Carta (Productos) usa la misma ventana: la subreceta marcada entra en una línea y se graba
	const REC2 = 'PIZZA CARTA DEMO ' + suf;
	await nav.cmd('Page.navigate', { url: BASE + '/Productos' });
	await esperarQue("document.readyState === 'complete' && typeof AbrirModalNuevoReceta === 'function'");
	await js('AbrirModalNuevoReceta()');
	await esperarQue(`!!document.querySelector('#rec-sub-elegir option[value="${idSub}"]') && document.querySelectorAll('#cboUnMedida option').length > 1
		&& document.querySelectorAll('#cboGrupoReceta option').length > 1 && document.querySelectorAll('#cboSeccionReceta option').length > 1`);
	await js(`jQuery('#rec-sub-elegir').val('${idSub}').trigger('change')`);
	await js("document.querySelector('#rec-sub-agregar').click()");
	revisar('en la Carta la subreceta también entra en una sola línea', await js("document.querySelectorAll('#tableInsumoReceta tbody tr.rec-fila-sub').length === 1 && document.querySelectorAll('#tableInsumoReceta tbody tr').length === 1"));
	await js(`(() => { jQuery('#nombreReceta').val(${JSON.stringify(REC2)}); jQuery('#rendimientoReceta').val('1'); jQuery('#brutoSugerido').val('9900');
		for (const id of ['#cboUnMedida', '#cboGrupoReceta', '#cboSeccionReceta']) { const o = [...document.querySelectorAll(id + ' option')].find(x => Number(x.value) > 0); jQuery(id).val(o.value).trigger('change'); } })()`);
	await js("document.querySelector('#btnGrabarInsumo').click()");
	await esperarQue(`!document.querySelector('#modalReceta').classList.contains('in')`);
	await esperar(800);
	const idRec2 = Number(psql(`SELECT COALESCE(max(id_receta), 0) FROM receta WHERE nombre_receta = '${REC2}'`));
	revisar('la receta de la Carta queda grabada con la subreceta enlazada (1 porción: 2 tomates y 1 aceite)', idRec2 > 0
		&& Number(psql(`SELECT porciones FROM receta_subreceta_web WHERE id_receta = ${idRec2} AND id_subreceta = ${idSub}`)) === 1
		&& Number(psql(`SELECT sum(cantidad) FROM detalle_receta WHERE id_receta = ${idRec2} AND id_insumo = ${A} AND id_subreceta_web = ${idSub} AND vigente`)) === 2,
		idRec2 ? psql(`SELECT string_agg(id_insumo || ':' || cantidad || ':' || COALESCE(id_subreceta_web, 0), ' ') FROM detalle_receta WHERE id_receta = ${idRec2} AND vigente`) : 'no se grabó');
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' / '));
} catch (e) {
	revisar('la prueba terminó sin errores', false, String(e && e.stack || e));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas fallaron en subrecetas en el navegador` : `OK: ${total} pruebas de subrecetas en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
