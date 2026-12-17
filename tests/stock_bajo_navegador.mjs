/**
 * v1.102.0 (pedido del usuario: el aviso "Quedan pocos" de la Caja "se ve mucho texto, no hay alguna forma de ordenarlo"):
 * abre la Caja en un navegador de verdad con insumos ficticios bajo su stock mínimo y revisa que el aviso quede en una
 * línea (totales "sin stock" / "bajo el mínimo" y los primeros nombres) y que "Ver detalle" muestre tarjetas ordenadas,
 * los agotados primero.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/stock_bajo_navegador.mjs URL COPIA
 *
 * Solo en una copia de la base (graba insumos ficticios). Lo corre tests/todas.php (bash tests/bateria_copia.sh).
 * Con PRUEBA_CAPTURAS=/carpeta guarda capturas del aviso cerrado y abierto.
 */
import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { abrirNavegador, esperar } from './lib_navegador.mjs';
import { capturaManual } from './lib_capturas_manual.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/stock_bajo_navegador.mjs URL COPIA (graba datos ficticios: solo en una copia)');
	process.exit(1);
}

// 3 insumos sin stock y 4 bajo el mínimo (mínimo 10). Se puede cargar varias veces sin duplicar.
// Nombres de ejemplo (sirven también para las capturas del manual); se reconocen por su código de barras PAVISO1..7
const filas = [['PAN DE COMPLETO DEMO', 0], ['VIENESA DEMO', 0], ['BEBIDA LATA DEMO', 0], ['PALTA DEMO', 1.5], ['TOMATE DEMO', 4], ['MAYONESA DEMO', 7.25], ['QUESO LAMINADO DEMO', 9]];
const NOMBRES = filas.map((f) => f[0]);
let sql = '';
filas.forEach(([nombre, saldo], i) => {
	const cb = 'PAVISO' + (i + 1);
	sql += `
INSERT INTO insumo (id_insumo, cbarra, nombre_insumo, id_grupo_insumo, umedida_inventario, umedida_receta, id_umedida_inventario,
		id_umedida_receta, id_impto_iva, id_impto_adicional, costo_neto_ppp, costo_bruto_ppp, merma, esreceta, precio_ucompra, vigente, stock_minimo_web)
	SELECT (SELECT max(id_insumo) + 1 FROM insumo), '${cb}', '${nombre}', i.id_grupo_insumo, 1, 1, i.id_umedida_inventario,
		i.id_umedida_receta, i.id_impto_iva, i.id_impto_adicional, 100, 119, 0, false, 100, true, 10
	FROM insumo i WHERE i.nombre_insumo = 'INSUMO BATERIA' AND NOT EXISTS (SELECT 1 FROM insumo WHERE cbarra = '${cb}') LIMIT 1;
UPDATE stock_insumo s SET cantidad_entrada = ${saldo}, cantidad_salida = 0, saldo = CASE WHEN s.id_bodega = (SELECT min(id_bodega) FROM bodega) THEN ${saldo} ELSE 0 END
	FROM insumo i WHERE i.cbarra = '${cb}' AND s.id_insumo = i.id_insumo;`;
});
try {
	execSync(process.env.PRUEBA_PSQL + ' -q -X -v ON_ERROR_STOP=1', { input: sql, stdio: ['pipe', 'ignore', 'pipe'] });
} catch (e) {
	console.log('No pude cargar los insumos ficticios: ' + String(e.stderr || e.message).trim());
	process.exit(1);
}

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const capturar = async (nombre) => {
	if (!process.env.PRUEBA_CAPTURAS) return;
	const c = await nav.cmd('Page.captureScreenshot', { format: 'png', clip: { x: 0, y: 0, width: 1400, height: 420, scale: 1 } });
	writeFileSync(process.env.PRUEBA_CAPTURAS + '/' + nombre + '.png', Buffer.from(c.data, 'base64'));
};
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja' });
	await esperar(1500);
	await nav.evaluar("localStorage.removeItem('restoWeb.stockBajoAbierto')");
	// Con la caja cerrada la pantalla "Abrir caja" tapa la Caja: se abre una (en la COPIA), como lo haría el cajero
	await nav.cmd('Runtime.evaluate', { awaitPromise: true, returnByValue: true, expression: `new Promise(ok => {
		const u = location.href.replace(/\\/Caja.*$/, '/Caja/');
		jQuery.getJSON(u + 'cajasParaAbrir').done(a => {
			const c = (a.cajas_control || [])[0];
			jQuery.post(u + 'abrir', { fondo: '10000', id_control_caja: c ? c.id : 0 }).always(() => ok(1));   // si ya está abierta, no hace nada
		}).fail(() => ok(0));
	})` });
	await nav.cmd('Page.reload');
	let listo = false;
	for (let i = 0; i < 240 && !listo; i++) { await esperar(250); listo = await nav.evaluar("!!document.querySelector('#stockBajo .sb-resumen')"); }   // hasta 60 s: con PostgreSQL 10 en Docker la Caja puede tardar
	revisar('la Caja muestra el aviso de stock bajo', listo);
	const lista = ((await nav.cmd('Runtime.evaluate', { awaitPromise: true, returnByValue: true,
		expression: `fetch(location.href.replace(/\\/Caja.*$/, '/Caja/stockBajo'), {headers: {'X-Requested-With': 'XMLHttpRequest'}}).then(r => r.json()).then(d => d.insumos)` })).result || {}).value || [];
	const agotados = lista.filter((x) => x.saldo <= 0).length, bajos = lista.length - agotados;
	revisar('los insumos ficticios están en la lista', NOMBRES.every((n) => lista.some((x) => x.nombre === n)), JSON.stringify(lista.map((x) => x.nombre)));
	const r = await nav.evaluar(`(() => {
		const b = document.querySelector('#stockBajo'), f = b.querySelector('.sb-fila'), p = [...b.querySelectorAll('.sb-pill')].map(x => x.textContent);
		return { alto: f.getBoundingClientRect().height, pills: p, nombres: b.querySelector('.sb-nombres').textContent,
			detalleOculto: b.querySelector('.sb-detalle').hidden, ver: b.querySelector('.sb-ver').textContent.trim() };
	})()`);
	revisar('el aviso cerrado ocupa una sola línea', r.alto < 44, 'alto ' + r.alto);
	revisar('dice cuántos están sin stock y cuántos bajo el mínimo', r.pills.includes(agotados + ' sin stock') && r.pills.includes(bajos + ' bajo el mínimo'), JSON.stringify(r.pills));
	revisar('muestra los primeros nombres y cuántos más', lista.length <= 4 || r.nombres.includes('y ' + (lista.length - 4) + ' más'), r.nombres);
	revisar('el detalle parte cerrado con el botón "Ver detalle"', r.detalleOculto && r.ver === 'Ver detalle', JSON.stringify(r));
	await capturar('stock-bajo-cerrado');
	const js = nav.evaluar, cmd = nav.cmd;
	await capturaManual(js, cmd, 'StockBajoCerrado.png', '#stockBajo', [['#stockBajo .sb-resumen', 1], ['#stockBajo .sb-ver', 2], ['#stockBajo .sb-cerrar', 3]], 14);
	await nav.evaluar("document.querySelector('#stockBajo .sb-ver').click()");
	await esperar(200);
	const d = await nav.evaluar(`(() => {
		const t = [...document.querySelectorAll('#stockBajo .sb-detalle .sb-item')];
		return { n: t.length, oculto: document.querySelector('#stockBajo .sb-detalle').hidden,
			orden: t.map(x => x.classList.contains('agotado')), textos: t.map(x => x.querySelector('small').textContent),
			nombres: t.map(x => x.querySelector('b').textContent), ver: document.querySelector('#stockBajo .sb-ver').textContent.trim() };
	})()`);
	revisar('"Ver detalle" abre una tarjeta por insumo', !d.oculto && d.n === lista.length, JSON.stringify(d));
	const primeroBajo = d.orden.indexOf(false);
	revisar('los agotados van primero', primeroBajo === -1 || d.orden.slice(primeroBajo).every((x) => !x), JSON.stringify(d.orden));
	const i4 = d.nombres.indexOf('PALTA DEMO'), i1 = d.nombres.indexOf('PAN DE COMPLETO DEMO');
	revisar('cada tarjeta dice lo que queda y el mínimo', i4 >= 0 && /^Quedan 1,5 de 10( |$)/.test(d.textos[i4]) && i1 >= 0 && /^Sin stock · mínimo 10( |$)/.test(d.textos[i1]), JSON.stringify([d.textos[i4], d.textos[i1]]));
	revisar('el botón cambia a "Ocultar"', d.ver === 'Ocultar');
	await capturar('stock-bajo-abierto');
	await capturaManual(js, cmd, 'StockBajoAbierto.png', '#stockBajo', [['#stockBajo .sb-item.agotado', 1], ['#stockBajo .sb-item:not(.agotado)', 2], ['#stockBajo .sb-ver', 3]], 14);
	revisar('se recuerda abierto en este navegador', (await nav.evaluar("localStorage.getItem('restoWeb.stockBajoAbierto')")) === '1');
	await nav.evaluar("document.querySelector('#stockBajo .sb-ver').click()");
	revisar('"Ocultar" lo vuelve a cerrar', await nav.evaluar("document.querySelector('#stockBajo .sb-detalle').hidden"));
	await nav.evaluar("localStorage.removeItem('restoWeb.stockBajoAbierto')");
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas del aviso de stock bajo fallaron` : `OK: ${total} pruebas del aviso de stock bajo en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
