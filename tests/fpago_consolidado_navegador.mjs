/**
 * v1.125.0 (pedido del usuario: Formas de pago > "Es consolidado en caja"; marcada, el monto sale en el recuadro del
 * cierre; desmarcada sale en 0 para que el cajero lo añada). En un navegador de verdad, en Caja > Cierre:
 *  - una tarjeta consolidada trae escrito su monto; una sin consolidar viene vacía y el resumen dice "Se declara al lado";
 *  - si el cajero no la escribe, el aviso nombra la forma de pago que falta.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/fpago_consolidado_navegador.mjs URL COPIA
 * ¡Abre una caja, vende con tarjeta y cambia Formas de pago (las deja como estaban)! Solo en una copia.
 */
import { writeFileSync } from 'node:fs';
import { execSync } from 'node:child_process';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/fpago_consolidado_navegador.mjs URL COPIA (vende: solo en una copia)');
	process.exit(1);
}
const sql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -c ' + JSON.stringify(q)).toString().trim();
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
// Dos tarjetas vigentes: la primera sin consolidar y la segunda consolidada
const tarjetas = sql("SELECT string_agg(id_fpago::text, ',' ORDER BY id_fpago) FROM (SELECT id_fpago FROM fpago WHERE vigente IS TRUE AND escortesia IS NOT TRUE AND nombre_fpago ILIKE '%TARJETA%' ORDER BY id_fpago LIMIT 2) t").split(',').map(Number);
const antes = sql("SELECT string_agg(id_fpago || ':' || (es_consolidado_caja_web IS NOT FALSE), ',') FROM fpago");
try {
	revisar('hay dos tarjetas vigentes', tarjetas.length === 2 && tarjetas.every((x) => x > 0), String(tarjetas));
	if (tarjetas.length < 2) throw new Error('faltan tarjetas');
	const [sinCons, conCons] = tarjetas;
	sql(`UPDATE fpago SET es_consolidado_caja_web = (id_fpago = ${conCons}) WHERE id_fpago IN (${sinCons}, ${conCons})`);
	sql(`UPDATE fpago SET es_consolidado_caja_web = false WHERE nombre_fpago ILIKE '%EFECTIVO%'`);   // empieza en cierre ciego (al final queda como estaba)
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja' });
	await esperar(1500);
	const u = `location.href.replace(/\\/Caja.*$/, '/Caja/')`;
	await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'estado').done(r => { if (r.caja) return ok(0);
		jQuery.getJSON(${u} + 'cajasParaAbrir').done(a => { const c = (a.cajas_control || [])[0];
			jQuery.post(${u} + 'abrir', { fondo: '0', id_control_caja: c ? c.id : 0 }).always(() => ok(1)); }).fail(() => ok(0)); }).fail(() => ok(0)))`);
	// Una venta con cada tarjeta
	const vendidas = await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'catalogo?id_lprecio=1').done(cat => {
		const p = cat.productos.find(x => x.precio > 0 && !x.fraccion && !x.pedir_cantidad && !x.exento);
		const d = cat.documentos.find(x => !x.electronico && !x.requiere_cliente && x.habilitado);
		const vender = (f) => jQuery.ajax({ url: ${u} + 'vender', method: 'POST', contentType: 'application/json', dataType: 'json',
			data: JSON.stringify({ id_mesa: 0, parcial: null, id_tdocumento: d.id_tdocumento, id_lprecio: 1, id_cliente: 0, descuento: 0, propina: 0,
				observacion: 'PRUEBA CONSOLIDADO', retira: '', delivery: null, id_delivery: 0, factura: null,
				detalle: [{ id_producto: p.id_producto, cantidad: 1, agregados: [], nota: '', notas_agregados: {}, menu: [], sushi: null }],
				pagos: [{ id_fpago: f, monto: p.precio }], token: Math.random().toString(16).slice(2) + Date.now() }) });
		const efe = (cat.formas_pago.find(x => x.efectivo) || {}).id_fpago;
		vender(${sinCons}).then(() => vender(${conCons})).then(() => vender(efe)).then(() => ok(p.precio), (x) => ok('error ' + (x && x.responseText || '').slice(0, 200)));
	}).fail(() => ok('sin catálogo')))`);
	revisar('se vende con las dos tarjetas', typeof vendidas === 'number', String(vendidas));
	await nav.evaluar('window.__paginaVieja = 1');
	await nav.cmd('Page.reload');
	await hasta(`!window.__paginaVieja && typeof jQuery !== 'undefined' && jQuery('#lnkCierre').length === 1 && !!(jQuery._data(jQuery('#lnkCierre')[0], 'events') || {}).shown`, 60000);
	await nav.evaluar(`(() => { jQuery('#tabCierre').addClass('active in').siblings('.tab-pane').removeClass('active in'); $('#lnkCierre').trigger('shown.bs.tab'); })()`);
	revisar('el cierre muestra los recuadros de las dos tarjetas', await hasta(`jQuery('.declarado[data-id=${sinCons}]').length === 1 && jQuery('.declarado[data-id=${conCons}]').length === 1`));
	const vSin = await nav.evaluar(`jQuery('.declarado[data-id=${sinCons}]').val()`);
	const vCon = Number(await nav.evaluar(`jQuery('.declarado[data-id=${conCons}]').val()`));
	revisar('sin "Es consolidado en caja": el recuadro viene vacío (en 0) para el cajero', vSin === '', vSin);
	revisar('con "Es consolidado en caja": el recuadro trae el monto vendido', vCon >= vendidas && vCon > 0, `${vCon} (vendido ${vendidas})`);
	const res = await nav.evaluar(`jQuery('#resumenCierre').text()`);
	revisar('el resumen dice "Se declara al lado" para la no consolidada', res.includes('Se declara al lado'), res.slice(0, 300));
	await capturar('cierre-consolidado');
	revisar('con el efectivo desmarcado: "Efectivo contado" viene vacío (cierre ciego)', (await nav.evaluar(`jQuery('#efectivoContado').val()`)) === ''
		&& !(await nav.evaluar(`jQuery('#cierreAyudaCiego').prop('hidden')`)));
	// v1.125.1: efectivo con "Es consolidado en caja": el recuadro trae lo que debería haber
	sql(`UPDATE fpago SET es_consolidado_caja_web = true WHERE nombre_fpago ILIKE '%EFECTIVO%'`);
	const esperado = await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'estado').done(r => ok(r.caja.efectivo_esperado)).fail(() => ok(null)))`);
	await nav.evaluar(`$('#lnkCierre').trigger('shown.bs.tab')`);
	revisar('efectivo marcado: "Efectivo contado" trae lo que debería haber', Number(esperado) > 0 && await hasta(`jQuery('#efectivoContado').val() === '${esperado}'`, 15000),
		`${await nav.evaluar(`jQuery('#efectivoContado').val()`)} (esperado ${esperado})`);
	revisar('y el aviso dice que viene del sistema (no cierre ciego)', await nav.evaluar(`jQuery('#cierreAyudaCiego').prop('hidden') && !jQuery('#cierreAyudaConsolidado').prop('hidden')`));
	await capturar('cierre-efectivo-consolidado');
	sql(`UPDATE fpago SET es_consolidado_caja_web = false WHERE nombre_fpago ILIKE '%EFECTIVO%'`);
	await nav.evaluar(`$('#lnkCierre').trigger('shown.bs.tab')`);
	await hasta(`jQuery('#efectivoContado').val() === ''`, 15000);
	await nav.evaluar(`(() => { jQuery('#efectivoContado').val('0'); jQuery('#btnCerrarCaja').click(); })()`);
	revisar('sin escribirla, el aviso nombra la forma de pago que falta', await hasta(`/Ingresa el total de [A-ZÁÉÍÓÚÑ]/.test(jQuery('.sweet-alert:visible p').text())`, 10000),
		await nav.evaluar(`jQuery('.sweet-alert:visible p').text()`));
	await capturar('cierre-consolidado-aviso');
} catch (e) {
	revisar('sin errores', false, e.message);
} finally {
	for (const par of antes.split(',')) { const [id, v] = par.split(':'); sql(`UPDATE fpago SET es_consolidado_caja_web = ${v} WHERE id_fpago = ${id}`); }
	await nav.cerrar();
}
console.log(fallas ? `FALLAS: ${fallas} de ${total} pruebas de Es consolidado en caja (navegador)` : `OK: ${total} pruebas de Es consolidado en caja en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
