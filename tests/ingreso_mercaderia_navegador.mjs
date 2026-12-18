/**
 * v1.122.0 (pedido del usuario: "un módulo en la caja para el ingreso de mercancía, fácil de usar, que sume el stock que
 * llegó y dé la opción de imprimir un comprobante"). En un navegador de verdad, como el cajero:
 *  - Caja > Opciones tiene el cuadro "Mercadería" y abre la ventana con la bodega elegida;
 *  - se escribe parte del nombre, Enter agrega el insumo y deja el cursor en "Llegó";
 *  - "1.500" se lee como mil quinientos y "1,5" como uno y medio (formato chileno); "Queda" muestra el stock nuevo;
 *  - Grabar pregunta, graba, el stock sube en la base y ofrece imprimir el comprobante;
 *  - el ingreso aparece en "Ingresos de este turno" y su botón imprime el comprobante.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/ingreso_mercaderia_navegador.mjs URL COPIA
 *
 * ¡ABRE UNA CAJA Y SUBE STOCK! Solo en una copia. Con PRUEBA_CAPTURAS=/carpeta guarda capturas.
 */
import { writeFileSync } from 'node:fs';
import { execSync } from 'node:child_process';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/ingreso_mercaderia_navegador.mjs URL COPIA (sube stock: solo en una copia)');
	process.exit(1);
}
const sql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At', { input: q }).toString().trim().split('\n')[0];
const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const hasta = async (expr, ms = 30000) => { for (let i = 0; i < ms / 250; i++) { if (await nav.evaluar(expr)) return true; await esperar(250); } return false; };
const ajax = (expr) => nav.cmd('Runtime.evaluate', { awaitPromise: true, returnByValue: true, expression: expr }).then((r) => (r.result || {}).value);
const capturar = async (nombre) => {
	if (!process.env.PRUEBA_CAPTURAS) return;
	const c = await nav.cmd('Page.captureScreenshot', { format: 'png' });
	writeFileSync(process.env.PRUEBA_CAPTURAS + '/' + nombre + '.png', Buffer.from(c.data, 'base64'));
};
// Escribe como el teclado en lo que tiene el foco (el campo se enfoca antes)
const escribir = async (selector, texto) => {
	await nav.evaluar(`(() => { const e = document.querySelector(${JSON.stringify(selector)}); e.focus(); e.select && e.select(); })()`);
	await nav.cmd('Input.insertText', { text: texto });
};
const tecla = async (key, code = key, vk = 13) => {
	await nav.cmd('Input.dispatchKeyEvent', { type: 'keyDown', key, code, windowsVirtualKeyCode: vk, text: key === 'Enter' ? '\r' : undefined });
	await nav.cmd('Input.dispatchKeyEvent', { type: 'keyUp', key, code, windowsVirtualKeyCode: vk });
};
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja' });
	await esperar(1500);
	const u = `location.href.replace(/\\/Caja.*$/, '/Caja/')`;
	// Con una caja abierta (si no hay, se abre una con fondo 0)
	await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'estado').done(r => { if (r.caja) return ok(1);
		jQuery.getJSON(${u} + 'cajasParaAbrir').done(a => { const c = (a.cajas_control || [])[0];
			jQuery.post(${u} + 'abrir', { fondo: '0', id_control_caja: c ? c.id : 0 }).always(() => ok(1)); }).fail(() => ok(0)); }).fail(() => ok(0)))`);
	await nav.evaluar('window.__paginaVieja = 1');
	await nav.cmd('Page.reload');
	await hasta(`!window.__paginaVieja && typeof jQuery !== 'undefined' && jQuery('#panelOpciones [data-abrir="mercaderia"]').length === 1`);

	// El cuadro Mercadería en Opciones
	await nav.evaluar(`jQuery('.caja-panel-selector [data-panel="opciones"]').click()`);
	const cuadro = await hasta(`jQuery('#panelOpciones [data-abrir="mercaderia"]').is(':visible')`, 20000);
	revisar('Opciones muestra el cuadro "Mercadería"', cuadro);
	await capturar('mercaderia-opciones');
	await nav.evaluar(`jQuery('#panelOpciones [data-abrir="mercaderia"]').click()`);
	const abre = await hasta(`jQuery('#modalMercaderia').hasClass('in') && jQuery('#mercBodega option').length > 0 && !jQuery('#mercInsumo').prop('disabled') && jQuery('#mercInsumo option').length > 1`);
	revisar('abre la ventana con la bodega elegida', abre, await nav.evaluar(`jQuery('#mercBodega option').length + ' bodegas'`));
	const idBodega = Number(await nav.evaluar(`jQuery('#mercBodega').val()`));
	const ins = Number(sql("SELECT id_insumo FROM insumo WHERE nombre_insumo = 'INSUMO BATERIA' LIMIT 1"));
	const stockAntes = Number(sql(`SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = ${ins} AND id_bodega = ${idBodega}`));

	await capturar('mercaderia-vacia');
	// v1.122.3: el botón verde abre "Buscar insumo" (tarjetas con buscador, como en Recetas) y al tocar uno queda en la tabla
	await nav.evaluar(`jQuery('#mercBtnBuscar').click()`);
	const ventana = await hasta(`jQuery('#ModalBuscarInsumo').hasClass('in') && jQuery('#biLista .bi-ins').length > 0`, 10000);
	const enBase = Number(sql("SELECT count(*) FROM insumo WHERE vigente IS NOT FALSE"));
	const tarjetas = Number(await nav.evaluar(`jQuery('#biLista .bi-ins').length`));
	revisar('el botón verde abre "Buscar insumo" con todos los insumos', ventana && tarjetas === enBase, `tarjetas ${tarjetas}, insumos vigentes ${enBase}`);
	await hasta(`document.activeElement && document.activeElement.id === 'biBuscar'`, 3000);
	await escribir('#biBuscar', 'bater');
	revisar('su buscador filtra las tarjetas', await hasta(`jQuery('#biLista .bi-ins').length >= 1 && jQuery('#biLista .bi-ins[data-id="${ins}"]').length === 1 && jQuery('#biLista .bi-ins').length < ${Math.max(2, tarjetas)}`, 5000)
		|| tarjetas === 1);
	await capturar('mercaderia-buscar-insumo');
	await nav.evaluar(`jQuery('#biLista .bi-ins[data-id="${ins}"]').click()`);
	const desdeVentana = await hasta(`!jQuery('#ModalBuscarInsumo').hasClass('in') && jQuery('#tablaMercaderia tr[data-id="${ins}"]').length === 1
		&& document.activeElement && document.activeElement.classList.contains('merc-cant')`, 8000);
	revisar('al tocarlo queda en la tabla y el cursor en "Llegó"', desdeVentana, await nav.evaluar(`jQuery('#tablaMercaderia tbody tr').length + ' filas; foco en ' + (document.activeElement ? document.activeElement.id || document.activeElement.className : '-')`));
	revisar('la ventana de Mercadería sigue abierta', await nav.evaluar(`jQuery('#modalMercaderia').hasClass('in') && jQuery('body').hasClass('modal-open')`));
	// Se quita y se vuelve a agregar con el combo con buscador (como el lector de códigos: escribir y Enter)
	await nav.evaluar(`jQuery('#tablaMercaderia .merc-quitar[data-id="${ins}"]').click()`);
	await nav.evaluar(`jQuery('#mercInsumo').select2('open')`);
	const drop = await hasta(`jQuery('.select2-drop-active .select2-input:visible').length === 1`, 5000);
	await escribir('.select2-drop-active .select2-input', 'insumo bater');
	const sug = await hasta(`jQuery('.select2-drop-active .select2-result-label').text().includes('INSUMO BATERIA')`, 5000);
	revisar('el combo busca sin mayúsculas y encuentra INSUMO BATERIA', drop && sug, await nav.evaluar(`jQuery('.select2-drop-active .select2-results').text().slice(0, 200)`));
	await capturar('mercaderia-combo');
	await tecla('Enter');
	const fila = await hasta(`jQuery('#tablaMercaderia tr[data-id="${ins}"]').length === 1 && document.activeElement && document.activeElement.classList.contains('merc-cant')`, 5000);
	revisar('Enter lo agrega y deja el cursor en "Llegó"', fila, await nav.evaluar(`jQuery('#tablaMercaderia tbody tr').length + ' filas; foco en ' + (document.activeElement ? document.activeElement.id || document.activeElement.className : '-')`));

	// Formato chileno
	await escribir(`.merc-cant[data-id="${ins}"]`, '1.500');
	const queda1 = await nav.evaluar(`jQuery('#tablaMercaderia tr[data-id="${ins}"] .merc-queda').text()`);
	revisar('"1.500" es mil quinientos', queda1.startsWith(String(stockAntes + 1500).replace('.', ',')), `stock ${stockAntes}, queda "${queda1}"`);
	await escribir(`.merc-cant[data-id="${ins}"]`, '1,5');
	const queda2 = await nav.evaluar(`jQuery('#tablaMercaderia tr[data-id="${ins}"] .merc-queda').text()`);
	revisar('"1,5" es uno y medio, y "Queda" muestra el stock nuevo', queda2.startsWith(String(Math.round((stockAntes + 1.5) * 1000) / 1000).replace('.', ',')), `stock ${stockAntes}, queda "${queda2}"`);
	// v1.122.2: títulos y valores de las columnas alineados (mismo borde derecho en Stock y Queda; Llegó centrado)
	const alin = await nav.evaluar(`(() => { const th = jQuery('#tablaMercaderia thead th'), td = jQuery('#tablaMercaderia tbody tr[data-id="${ins}"] td');
		const der = (e) => Math.round(e.getBoundingClientRect().right), centro = (e) => { const r = e.getBoundingClientRect(); return Math.round(r.left + r.width / 2); };
		const caja = td.eq(2).find('.merc-cant-caja')[0];
		return JSON.stringify({ stock: der(th[1]) - der(td[1]), llego: centro(th[2]) - centro(caja), queda: der(th[3]) - der(td[3]),
			um: td.eq(2).find('.merc-cant-um').text(), texto: getComputedStyle(th[1]).textAlign + '/' + getComputedStyle(td[1]).textAlign }); })()`);
	const a = JSON.parse(alin);
	revisar('las columnas quedan alineadas con sus títulos', Math.abs(a.stock) <= 1 && Math.abs(a.llego) <= 2 && Math.abs(a.queda) <= 1 && a.texto === 'right/right', alin);
	revisar('la unidad va abreviada junto a la cantidad', a.um !== '' && a.um.length <= 4, alin);
	await escribir('#mercNota', 'Proveedor NAVEGADOR');
	await capturar('mercaderia-ventana');

	// Grabar: pregunta, graba y ofrece el comprobante
	await nav.evaluar(`jQuery('#btnMercGrabar').click()`);
	// SweetAlert toma los clics de sus botones cuando termina de aparecer (clase "visible", ~0,5 s); antes, un clic es "Cancelar"
	const pregunta = await hasta(`jQuery('.sweet-alert.visible h2').text() === '¿Grabar el ingreso?'`, 5000);
	revisar('Grabar pregunta antes, con la bodega', pregunta && (await nav.evaluar(`jQuery('.sweet-alert:visible p').text()`)).includes('1 insumo a la bodega'));
	await nav.evaluar(`jQuery('.sweet-alert:visible .confirm').click()`);
	const grabado = await hasta(`/^Ingreso N° \\d+ grabado$/.test(jQuery('.sweet-alert:visible h2').text())`, 20000);
	const titulo = await nav.evaluar(`jQuery('.sweet-alert:visible h2').text()`);
	revisar('graba y ofrece imprimir el comprobante', grabado && (await nav.evaluar(`jQuery('.sweet-alert:visible .confirm').text()`)) === 'Imprimir comprobante',
		titulo + ' / ' + await nav.evaluar(`jQuery('.sweet-alert:visible p').text() + ' / swal visibles: ' + jQuery('.sweet-alert:visible').length + ' / btn ' + jQuery('#btnMercGrabar').prop('disabled')`));
	await capturar('mercaderia-grabado');
	const id = Number((titulo.match(/\d+/) || [0])[0]);
	const stockDespues = Number(sql(`SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = ${ins} AND id_bodega = ${idBodega}`));
	revisar('el stock subió 1,5 en la base', Math.abs(stockDespues - (stockAntes + 1.5)) < 0.001, `antes ${stockAntes}, después ${stockDespues}`);
	revisar('quedó con la caja y la nota', sql(`SELECT (id_caja_web IS NOT NULL)::text || '|' || observaciones FROM esbodega WHERE id_esbodega = ${id}`).endsWith('. Proveedor NAVEGADOR'));
	// "Imprimir comprobante": pide la impresión (por el agente, el servidor o el navegador)
	await hasta(`jQuery('.sweet-alert.visible .confirm').text() === 'Imprimir comprobante'`, 5000);
	await nav.evaluar(`(() => { window.__imp = 0; jQuery(document).ajaxSend((e, x, o) => { if (o.url.includes('imprimirIngresoMercaderia')) window.__imp++; }); jQuery('.sweet-alert:visible .confirm').click(); })()`);
	revisar('"Imprimir comprobante" lo manda a imprimir', await hasta(`window.__imp === 1`, 5000));
	const lista = await hasta(`jQuery('#mercIngresos .merc-ing').first().attr('data-id') === '${id}'`, 10000);
	revisar('aparece en "Ingresos de este turno" como tarjeta con el insumo y la nota', lista
		&& (await nav.evaluar(`jQuery('#mercIngresos .merc-ing').first().text()`)).includes('INSUMO BATERIA')
		&& (await nav.evaluar(`jQuery('#mercIngresos .merc-ing').first().find('.merc-ing-nota').text()`)).includes('Proveedor NAVEGADOR'),
		await nav.evaluar(`jQuery('#mercIngresos').text().slice(0, 200)`));
	revisar('la ventana queda vacía para el siguiente ingreso', await nav.evaluar(`jQuery('#tablaMercaderia .merc-vacio').length === 1 && jQuery('#mercNota').val() === ''`));
	await nav.evaluar(`jQuery('#mercIngresos .merc-reimprimir').first().click()`);
	revisar('el botón de la impresora vuelve a imprimirlo (sin abrir el detalle)', await hasta(`window.__imp === 2`, 5000) && !(await nav.evaluar(`jQuery('#modalMercDetalle').hasClass('in')`)));
	await esperar(800);
	await capturar('mercaderia-lista');
	// v1.123.0: al tocar el ingreso se abre su detalle encima de Mercadería
	await nav.evaluar(`jQuery('#mercIngresos .merc-ing').first().click()`);
	const det = await hasta(`jQuery('#modalMercDetalle').hasClass('in') && jQuery('#mercDetLineas tr').length === 1 && jQuery('#mercDetLineas').text().includes('INSUMO BATERIA')`, 10000);
	revisar('tocar el ingreso abre su detalle con el insumo y lo que llegó', det && (await nav.evaluar(`jQuery('#mercDetLineas .merc-det-llego').text()`)).startsWith('+1,5')
		&& (await nav.evaluar(`jQuery('#mercDetDatos').text()`)).includes('Proveedor NAVEGADOR'), await nav.evaluar(`jQuery('#modalMercDetalle .modal-body').text().replace(/\\s+/g, ' ').slice(0, 300)`));
	revisar('el detalle queda encima de Mercadería (también su fondo)', await nav.evaluar(`(() => { const z = (s) => Number(getComputedStyle(document.querySelector(s)).zIndex);
		const fondos = [...document.querySelectorAll('.modal-backdrop')].map((b) => Number(getComputedStyle(b).zIndex));
		return z('#modalMercDetalle') > z('#modalMercaderia') && fondos.length === 2 && Math.max(...fondos) > z('#modalMercaderia') && Math.max(...fondos) < z('#modalMercDetalle'); })()`));
	await capturar('mercaderia-detalle');
	await nav.evaluar(`jQuery('#mercDetImprimir').click()`);
	revisar('"Imprimir comprobante" del detalle lo imprime', await hasta(`window.__imp === 3`, 5000));
	await nav.evaluar(`jQuery('#modalMercDetalle').modal('hide')`);
	revisar('al cerrar el detalle sigue abierta Mercadería', await hasta(`!jQuery('#modalMercDetalle').hasClass('in') && jQuery('#modalMercaderia').hasClass('in') && jQuery('body').hasClass('modal-open')`, 5000));
	const errores = nav.errores();
	// v1.123.0: en el Kardex se distingue la entrada hecha desde la caja
	await nav.cmd('Page.navigate', { url: BASE + '/InsumosPorBodega/kardex?insumo=' + ins + '&bodega=0' });
	revisar('el Kardex la muestra como "Entrada a bodega desde la caja"', await hasta(`document.body && document.body.innerText.includes('Entrada a bodega desde la caja') && document.body.innerText.includes('Ingreso N° ${id}')`, 15000));
	await capturar('mercaderia-kardex');
	// El comprobante con diseño (la página que el agente imprime como imagen)
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 420, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja/ingresoMercaderiaTicket/' + id });
	revisar('el comprobante con diseño abre', await hasta(`document.querySelector('.ticket') && document.body.innerText.includes('INSUMOS RECIBIDOS')`, 15000));
	await capturar('mercaderia-comprobante');
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas del ingreso de mercadería fallaron` : `OK: ${total} pruebas del ingreso de mercadería en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
