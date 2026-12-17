/**
 * v1.106.0 (pedido del usuario: "en la caja, en Productos, si selecciono un producto 4 veces, no me deja bajar a una, tengo
 * que salir y borrar para seleccionar de nuevo"): la tarjeta del producto en la ventana Productos tiene un «−» que quita uno.
 * Revisa: tocar 4 veces = 4; «−» baja a 3 y luego a 1 sin cerrar la ventana; en la última unidad pregunta (Cancelar la deja,
 * Sí la quita y el «−» desaparece); el «−» no suma (no dispara el clic de la tarjeta).
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/caja_quitar_uno_navegador.mjs URL COPIA
 *
 * Solo en una copia de la base. Lo corre tests/todas.php (bash tests/bateria_copia.sh).
 */
import { execSync } from 'node:child_process';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/caja_quitar_uno_navegador.mjs URL COPIA (solo en una copia)');
	process.exit(1);
}

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const js = async (e) => { try { return await nav.evaluar(e); } catch (x) { return null; } };
const esperarQue = async (e, n = 60) => { for (let i = 0; i < n; i++) { if (await js(e)) return true; await esperar(150); } return false; };
const psql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -X -q -v ON_ERROR_STOP=1', { input: q + ';' }).toString().trim();
const agruparAntes = psql('SELECT agrupar_productos_web FROM configuracion LIMIT 1');
async function probar(agrupar) {
	psql('UPDATE configuracion SET agrupar_productos_web = ' + agrupar);
	const modo = agrupar ? '[agrupando iguales] ' : '[una línea por toque] ';
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Caja' });
	await esperar(1500);
	await nav.cmd('Runtime.evaluate', { awaitPromise: true, returnByValue: true, expression: `new Promise(ok => {
		const u = location.href.replace(/\\/Caja.*$/, '/Caja/');
		jQuery.getJSON(u + 'cajasParaAbrir').done(a => {
			const c = (a.cajas_control || [])[0];
			jQuery.post(u + 'abrir', { fondo: '10000', id_control_caja: c ? c.id : 0 }).always(() => ok(1));
		}).fail(() => ok(0));
	})` });
	await nav.cmd('Page.reload');
	revisar(modo + 'la Caja carga con el botón Productos', await esperarQue("!!document.querySelector('#btnCatalogo') && jQuery('#btnCatalogo').is(':visible')", 300));
	await esperar(800);
	await js("localStorage.setItem('cajaWeb.cerrarProductosAlElegir', '0'); document.querySelector('#chkCerrarAlElegir').checked = false");
	// El botón se ve antes de que llegue el catálogo, y mientras no llega no abre nada (abrirCatalogo: if (!catalogo) return).
	// Con una base lenta (PostgreSQL 10 en Docker) el primer clic llegaba antes: se vuelve a presionar, como una persona.
	let abierta = false;
	for (let i = 0; i < 40 && !abierta; i++) {
		await js("document.querySelector('#modalProductos').classList.contains('in') || document.querySelector('#btnCatalogo').click()");
		abierta = await esperarQue("document.querySelector('#modalProductos').classList.contains('in')", 4);
	}
	revisar(modo + 'se abre la ventana Productos', abierta);
	await esperar(400);
	// Un producto simple: sin opciones, sin tamaños y no pesable (no tiene "+ opciones" y no es tarjeta de grupo)
	const id = await js(`(() => { const b = [...document.querySelectorAll('#productos .caja-producto[data-id]')].find(x => !x.querySelector('.opciones') && !x.dataset.grupo);
		return b ? b.dataset.id : null; })()`);
	revisar(modo + 'hay un producto simple en la grilla', !!id);
	const tarjeta = `document.querySelector('#productos .caja-producto[data-id="${id}"]')`;
	const enVenta = () => js(`(() => { const t = ${tarjeta}; const b = t && t.querySelector('.en-venta'); return b ? b.textContent : '0'; })()`);
	revisar(modo + 'sin agregar, la tarjeta no tiene «−»', await js(`!${tarjeta}.querySelector('.quitar-uno')`));
	for (let i = 0; i < 4; i++) { await js(`${tarjeta}.click()`); await esperar(120); }
	revisar(modo + 'tocar 4 veces deja 4 en la venta', (await enVenta()) === '4', await enVenta());
	revisar(modo + 'la tarjeta muestra el «−»', await js(`!!${tarjeta}.querySelector('.quitar-uno')`));
	await js(`${tarjeta}.querySelector('.quitar-uno').click()`);
	await esperar(200);
	revisar(modo + 'el «−» baja a 3 (y no suma uno)', (await enVenta()) === '3', await enVenta());
	revisar(modo + 'la ventana sigue abierta', await js("document.querySelector('#modalProductos').classList.contains('in')"));
	revisar(modo + 'la venta (detrás) también dice 3', await js(`document.querySelector('#modalProductosItems').textContent`) === '3');
	await js(`${tarjeta}.querySelector('.quitar-uno').click()`); await esperar(200);
	await js(`${tarjeta}.querySelector('.quitar-uno').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }))`); await esperar(200);
	revisar(modo + 'con clic y con Enter baja a 1', (await enVenta()) === '1', await enVenta());
	await js(`${tarjeta}.querySelector('.quitar-uno').click()`);
	revisar(modo + 'en la última unidad pregunta antes de quitar', await esperarQue("!!document.querySelector('.sweet-alert.visible, .sweet-alert.showSweetAlert')"));
	await js("document.querySelector('.sweet-alert button.cancel').click()");
	await esperar(500);
	revisar(modo + 'Cancelar la deja en 1', (await enVenta()) === '1', await enVenta());
	await js(`${tarjeta}.querySelector('.quitar-uno').click()`);
	await esperarQue("!!document.querySelector('.sweet-alert.visible, .sweet-alert.showSweetAlert')");
	await js("document.querySelector('.sweet-alert button.confirm').click()");
	await esperar(600);
	revisar(modo + 'Sí, quitar: sale de la venta y la tarjeta queda sin «−» ni número',
		(await enVenta()) === '0' && await js(`!${tarjeta}.querySelector('.quitar-uno')`) && await js(`document.querySelector('#modalProductosItems').textContent`) === '0');
	revisar(modo + 'la ventana Productos sigue abierta para seguir eligiendo', await js("document.querySelector('#modalProductos').classList.contains('in')"));
	}
try {
	await probar(false);
	await probar(true);
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	psql('UPDATE configuracion SET agrupar_productos_web = ' + (agruparAntes === 't' ? 'true' : agruparAntes === 'f' ? 'false' : 'NULL'));
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas de quitar uno en Productos fallaron` : `OK: ${total} pruebas de quitar uno en Productos sin fallas`);
process.exit(fallas ? 1 : 0);
