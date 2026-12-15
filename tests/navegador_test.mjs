/**
 * Prueba en un navegador de verdad (21-11-2026): abre cada pantalla y avisa si sale un error de JavaScript al cargarla
 * (por ejemplo usar jQuery antes de que se cargue). caja_js_test.php revisa que el código esté bien escrito; esta revisa
 * que funcione al abrir la página.
 *
 *   node tests/navegador_test.mjs [http://localhost:8001/index.php]
 *
 * Necesita Node.js 22 o más nuevo y Chrome o Chromium (o el de Playwright). Otra ruta: NAVEGADOR=/ruta/al/chrome.
 * Entra con el login local (/login/dev) igual que las otras pruebas. Solo lee: no graba nada.
 */
import { abrirNavegador, pantallas as listaPantallas, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || 'http://localhost:8001/index.php').replace(/\/$/, '');
const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
const { cmd } = nav;
const pantallas = listaPantallas();

let fallas = 0;
console.log('Errores de JavaScript al abrir cada pantalla:');
for (const p of pantallas) {
	nav.errores();
	await cmd('Page.navigate', { url: BASE + '/' + p });
	await esperar(2500);
	// Tablas: una columna de números marcada con un tipo que DataTables no sabe ordenar (ej. "num,") se ordena como texto
	// (1, 10, 2...). Pasó en v1.29.2 con el decimal por defecto.
	const malOrden = (await cmd('Runtime.evaluate', { returnByValue: true, expression: `(function () {
		if (!window.jQuery || !jQuery.fn.dataTable) return [];
		var ord = jQuery.fn.dataTable.ext.type.order, res = [];
		jQuery.fn.dataTable.tables().forEach(function (t) {
			jQuery(t).DataTable().settings()[0].aoColumns.forEach(function (c, i) {
				var tipo = c.sType || '';
				if (/num/.test(tipo) && !ord[tipo + '-pre'] && !ord[tipo + '-asc']) res.push('#' + (t.id || '?') + ' columna ' + (i + 1) + ' tipo "' + tipo + '" sin orden');
			});
		});
		return res;
	})()` })).result.value || [];
	const errores = [...nav.errores(), ...malOrden];
	const ok = errores.length === 0;
	if (!ok) fallas++;
	console.log((ok ? '  ok    ' : '  FALLA ') + p + (ok ? '' : '\n         -> ' + [...new Set(errores)].slice(0, 3).join('\n         -> ')));
}
await nav.cerrar();
console.log(fallas ? `${fallas} de ${pantallas.length} pantallas con errores de JavaScript` : `OK: ${pantallas.length} pantallas abren sin errores de JavaScript`);
process.exit(fallas ? 1 : 0);
