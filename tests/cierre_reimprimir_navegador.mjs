/**
 * v1.121.0 (pedidos del usuario tras revisar el cierre 1656 de un cliente, con "falta dinero" por restar los retiros dos
 * veces; y "en Consultas > Cierres de caja no me sale para reimprimir el cierre"). En un navegador de verdad:
 *  - Caja > Cierre: el aviso de qué contar dice el fondo y, con un retiro, "Retiros de este turno" y que no se resten;
 *    sigue siendo cierre ciego (no aparece el efectivo esperado);
 *  - Consultas > Cierres de caja: la caja cerrada tiene los botones PDF y Ticket a la vista, también en una pantalla
 *    angosta (antes la columna quedaba escondida); Ticket abre el ticket del cierre (CierresDeCaja/cierreTicket).
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/cierre_reimprimir_navegador.mjs URL COPIA
 *
 * ¡ABRE Y CIERRA UNA CAJA! Solo en una copia. Con PRUEBA_CAPTURAS=/carpeta guarda capturas.
 */
import { writeFileSync } from 'node:fs';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/cierre_reimprimir_navegador.mjs URL COPIA (abre y cierra una caja: solo en una copia)');
	process.exit(1);
}
const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const hasta = async (expr, ms = 60000) => { for (let i = 0; i < ms / 250; i++) { if (await nav.evaluar(expr)) return true; await esperar(250); } return false; };
const ajax = (expr) => nav.cmd('Runtime.evaluate', { awaitPromise: true, returnByValue: true, expression: expr }).then((r) => (r.result || {}).value);
const capturar = async (nombre) => {
	if (!process.env.PRUEBA_CAPTURAS) return;
	const c = await nav.cmd('Page.captureScreenshot', { format: 'png' });
	writeFileSync(process.env.PRUEBA_CAPTURAS + '/' + nombre + '.png', Buffer.from(c.data, 'base64'));
};
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja' });
	await esperar(1500);
	// Caja abierta con fondo 60.000 y un retiro de 51.200 (como el cierre 1656)
	const u = `location.href.replace(/\\/Caja.*$/, '/Caja/')`;
	// Si la copia ya tiene una caja abierta (de otro día), se cierra antes: la prueba necesita una caja de hoy con fondo 60.000
	await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'estado').done(r => { if (!r.caja) return ok(0);
		jQuery.post(${u} + 'cerrar', { efectivo_contado: 0, fondo_siguiente: '' }).always(() => ok(1)); }).fail(() => ok(0)))`);
	await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'cajasParaAbrir').done(a => {
		const c = (a.cajas_control || [])[0];
		jQuery.post(${u} + 'abrir', { fondo: '60000', id_control_caja: c ? c.id : 0 }).always(() => ok(1));
	}).fail(() => ok(0)))`);
	const mov = await ajax(`new Promise(ok => jQuery.post(${u} + 'movimiento', { tipo: 'egreso', monto: 51200, observacion: 'PAGOS PRUEBA' }).always((r, e, x) => ok(typeof r === 'object' ? r : (x && x.responseText) || r)))`);
	revisar('se registra un retiro de $51.200', mov && mov.ok === true, JSON.stringify(mov));
	await nav.evaluar('window.__paginaVieja = 1');   // para saber cuándo terminó de cargar la página nueva
	await nav.cmd('Page.reload');
	// Espera a que la Caja conecte sus eventos (si no, la pestaña se abre antes y no carga el resumen)
	await hasta(`!window.__paginaVieja && typeof jQuery !== 'undefined' && jQuery('#lnkCierre').length === 1 && !!(jQuery._data(jQuery('#lnkCierre')[0], 'events') || {}).shown`);
	// El mismo evento que dispara la pestaña Cierre (carga el resumen y el aviso); se muestra la pestaña para la captura
	await nav.evaluar(`(() => { jQuery('#tabCierre').addClass('active in').siblings('.tab-pane').removeClass('active in'); $('#lnkCierre').trigger('shown.bs.tab'); })()`);
	revisar('el aviso de qué contar aparece con los retiros del turno', await hasta(`!jQuery('#cierreAvisoRetiros').prop('hidden') && jQuery('#cierreAvisoRetiros b').text() === '$51.200'`, 30000),
		await nav.evaluar(`jQuery('#cierreAvisoContar').text()`));
	const aviso = await nav.evaluar(`jQuery('#cierreAvisoContar').text().replace(/\\s+/g, ' ').trim()`);
	revisar('dice el fondo y que no se resten los retiros', aviso.includes('con el fondo de $60.000') && aviso.includes('No restes los retiros'), aviso);
	revisar('sigue siendo cierre ciego (no dice lo esperado)', !/esperad/i.test(await nav.evaluar(`jQuery('#tabCierre').text()`)) || (await nav.evaluar(`jQuery('#tabCierre .cierre-ayuda').text()`)).includes('Cierre ciego'));
	await capturar('cierre-aviso');
	// La confirmación repite el efectivo contado y los retiros
	await nav.evaluar(`(() => { jQuery('#efectivoContado').val('46600'); jQuery('.declarado').val('0'); jQuery('#btnCerrarCaja').click(); })()`);
	const conf = await hasta(`jQuery('.sweet-alert:visible p').text().includes('Efectivo contado: $46.600')`, 20000);
	const txtConf = await nav.evaluar(`jQuery('.sweet-alert:visible p').text()`);
	// Si antes sale el inventario de cierre, la prueba no lo llena: igual revisa la confirmación si llegó
	revisar('la confirmación repite el efectivo y los retiros', conf && txtConf.includes('sin restar los retiros ($51.200)'), txtConf);
	await nav.evaluar(`jQuery('.sweet-alert:visible .cancel').click()`);

	// Cerrar la caja por el servidor (como lo haría el cajero) para probar Cierres de caja
	const idCaja = await ajax(`new Promise(ok => jQuery.getJSON(${u} + 'estado').done(r => ok(r.caja ? r.caja.id_caja : 0)).fail(() => ok(0)))`);
	const cerrar = await ajax(`new Promise(ok => jQuery.post(${u} + 'cerrar', { efectivo_contado: 46600, fondo_siguiente: '' }).always((r, e, x) => ok(typeof r === 'object' ? r : (x && x.responseText) || r)))`);
	revisar('la caja se cierra', cerrar && !cerrar.error, JSON.stringify(cerrar).slice(0, 300));

	for (const [ancho, nombre] of [[1400, 'normal'], [1100, 'angosta']]) {
		await nav.cmd('Emulation.setDeviceMetricsOverride', { width: ancho, height: 900, deviceScaleFactor: 1, mobile: false });
		await nav.cmd('Page.navigate', { url: BASE + '/CierresDeCaja' });
		const hay = await hasta(`typeof jQuery !== 'undefined' && jQuery('#tableCierresDeCaja tbody tr').filter((i, tr) => jQuery(tr).find('td').first().text().trim() === '${idCaja}').length === 1`, 30000);
		revisar(`Cierres de caja muestra la caja ${idCaja} (pantalla ${nombre})`, hay);
		const btn = await nav.evaluar(`(() => { const tr = jQuery('#tableCierresDeCaja tbody tr').filter((i, tr) => jQuery(tr).find('td').first().text().trim() === '${idCaja}');
			const b = tr.find('.cc-acciones button'); return b.map((i, x) => x.offsetWidth > 0 ? x.textContent.trim() : '').get(); })()`);
		revisar(`los botones PDF y Ticket se ven (pantalla ${nombre})`, JSON.stringify(btn) === JSON.stringify(['PDF', 'Ticket']), JSON.stringify(btn));
		await capturar('cierres-' + nombre);
	}
	// El ticket que abre el botón
	const t = await ajax(`fetch(location.href.replace(/\\/CierresDeCaja.*$/, '/CierresDeCaja/cierreTicket/${idCaja}')).then(r => r.text().then(b => ({ s: r.status, b })))`);
	revisar('Ticket abre el ticket del cierre', t && t.s === 200 && t.b.includes('CIERRE DE CAJA') && t.b.includes('window.print()'), t ? t.s + ' ' + t.b.slice(0, 200) : '');
	const abierta = await ajax(`fetch(location.href.replace(/\\/CierresDeCaja.*$/, '/CierresDeCaja/cierreTicket/999999')).then(r => r.status)`);
	revisar('una caja que no existe da 404', abierta === 404, String(abierta));
	// v1.122.1: Ticket sale directo a la impresora (agente de este equipo); sin agente, se abre el cuadro de impresión
	const imp = await ajax(`new Promise(ok => jQuery.post(location.href.replace(/\\/CierresDeCaja.*$/, '/CierresDeCaja/imprimirCierre'), { id_caja: ${idCaja} })
		.always((r, e, x) => ok(typeof r === 'object' ? r : { s: x && x.status })))`);
	const textoImp = JSON.stringify(imp || {});
	revisar('imprimirCierre entrega el cierre para la impresora (o pide el navegador si no hay impresora)',
		imp && ((imp.local && imp.destino && /CIERRE DE CAJA/.test(textoImp)) || imp.navegador === true), textoImp.slice(0, 300));
	const imp404 = await ajax(`new Promise(ok => jQuery.post(location.href.replace(/\\/CierresDeCaja.*$/, '/CierresDeCaja/imprimirCierre'), { id_caja: 999999 }).always((r, e, x) => ok(x && x.status !== undefined ? x.status : (r && r.status))))`);
	revisar('imprimirCierre de una caja que no existe da 404', imp404 === 404, String(imp404));
	revisar('la página trae el cliente del agente de impresión', await nav.evaluar(`!!window.ImpresionLocal && !!window.LOCAL_PRINT_CONFIG`));
	await nav.evaluar(`jQuery('.cc-acciones button[onclick="cierreCajaTicket(${idCaja})"]').click()`);
	// Aquí no hay agente de impresión: avisa y abre el cuadro de impresión del navegador (marco escondido con el ticket)
	const respaldo = await hasta(`jQuery('iframe[src*="CierresDeCaja/cierreTicket/${idCaja}?imprimir=1"]').length === 1`, 20000);
	revisar('Ticket intenta la impresora y, sin agente, abre el cuadro de impresión', respaldo,
		await nav.evaluar(`'aviso: ' + jQuery('#toast-container').text().slice(0, 200)`));
	await capturar('cierres-ticket-sin-agente');
	// v1.123.1 (cierre 20 del usuario: 3.957 puntos de alto salía como jeroglíficos): una imagen larga va en trozos de unos
	// 1.000 puntos, cortados en una fila en blanco, y el papel se corta una sola vez al final
	const trozos = await ajax(`(() => {
		const c = document.createElement('canvas'); c.width = 512; c.height = 3957;
		const x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, 512, 3957); x.fillStyle = '#000';
		for (let y = 10; y < 3950; y += 30) x.fillRect(20, y, 470, 18);   // renglones de 18 puntos con 12 en blanco
		const t = ImagenDocumento.enTrozos(c);
		// Cada corte va en una fila en blanco: la primera fila de cada trozo (desde el segundo) es blanca
		const partido = t.slice(1).some((p) => { const d = p.getContext('2d').getImageData(0, 0, 512, 1).data; for (let i = 0; i < d.length; i += 4) if (d[i] < 128) return true; return false; });
		return { n: t.length, altos: t.map((p) => p.height), suma: t.reduce((a, p) => a + p.height, 0), partido };
	})()`);
	revisar('una imagen de 3.957 puntos sale en trozos de hasta 1.000, sin partir un renglón', trozos && trozos.n >= 4 && trozos.suma === 3957
		&& trozos.altos.every((h) => h <= 1200) && !trozos.partido, JSON.stringify(trozos));
	const corta = await ajax(`(() => { const c = document.createElement('canvas'); c.width = 512; c.height = 1138; return ImagenDocumento.enTrozos(c).length; })()`);
	revisar('una de 1.138 puntos (como los cierres que salían bien) sigue yendo entera', corta === 1, String(corta));
	const ops = await ajax(`new Promise((ok) => {
		const antes = ImpresionLocal.imprimir;
		ImpresionLocal.imprimir = (d, o) => { ImpresionLocal.imprimir = antes; ok(o.map((x) => x.accion)); return Promise.resolve({}); };
		const u = ['a', 'b', 'c', 'd']; u.fin = [false, false, false, true]; u.ancho = 512;
		ImagenDocumento.enviar(u, { nombre: 'X' }, 1);
	})`);
	revisar('los trozos van seguidos y el papel se corta una vez, al final', JSON.stringify(ops) === JSON.stringify(['img_url', 'img_url', 'img_url', 'img_url', 'feed', 'cut']), JSON.stringify(ops));
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas del cierre fallaron` : `OK: ${total} pruebas del aviso del cierre y la reimpresión sin fallas`);
process.exit(fallas ? 1 : 0);
