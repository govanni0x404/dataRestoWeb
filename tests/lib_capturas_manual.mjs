/**
 * v1.103.0: capturas para el manual de uso (docs/Manual-DataRestoWeb.odt) desde las pruebas de navegador, con datos
 * ficticios. Solo actúa con MANUAL_CAPTURAS=/carpeta; sin esa variable no hace nada y la prueba sigue igual.
 *
 *   MANUAL_CAPTURAS=/carpeta python3 tests/dos_bases/ejecutar.py --respaldo ...   (Cambiar empresa, DATAMAULE)
 *   MANUAL_CAPTURAS=/carpeta python3 tests/una_base/ejecutar.py --respaldo ...    (Cambiar sucursal, gerencia)
 *   MANUAL_CAPTURAS=/carpeta bash tests/bateria_copia.sh --solo stock_bajo_navegador.mjs   (aviso de stock bajo)
 *
 * Como el resto del manual: cada control señalado lleva un recuadro negro y su número en un círculo. Los nombres de
 * prueba ("EMPRESA FICTICIA", "SUCURSAL X PRUEBA") se cambian solo para la foto por nombres de demostración y después
 * la pantalla vuelve a quedar como estaba (las comprobaciones de la prueba no cambian).
 */
import { writeFileSync } from 'node:fs';

const RENOMBRES = [
	['EMPRESA FICTICIA DOS BASES', 'RESTAURANTE DEMO SPA'],
	['EMPRESA FICTICIA MULTISUCURSAL', 'RESTAURANTE DEMO SPA'],
	['SOCIEDAD PARRILLA PRUEBA LIMITADA', 'PARRILLA DEMO LIMITADA'],
	['PARRILLA FICTICIA', 'PARRILLA DEMO'],
	['EMPRESA FICTICIA', 'RESTAURANTE DEMO'],
	['SUCURSAL X PRUEBA', 'LOCAL CENTRO'],
	['SUCURSAL Y PRUEBA', 'LOCAL COSTANERA'],
	['GERENCIA X', 'ADMINISTRADOR'],
	['GERENCIA Y', 'ADMINISTRADOR'],
];
const INICIALES = [['EF', 'RD'], ['PF', 'PD']];

/**
 * js(expr) evalúa en la página y devuelve el valor; cmd(método, parámetros) habla con Chrome.
 * marcas: [[selector, número], ...]. selector: lo que sale en la foto (con margen en px alrededor).
 */
export async function capturaManual(js, cmd, nombre, selector, marcas, margen = 30) {
	const carpeta = process.env.MANUAL_CAPTURAS;
	if (!carpeta) return false;
	const ancho = await js('innerWidth'), alto = await js('innerHeight');
	await cmd('Emulation.setDeviceMetricsOverride', { width: ancho, height: alto, deviceScaleFactor: 2, mobile: false });
	await js(`(() => {
		const ren = ${JSON.stringify(RENOMBRES)}, ini = ${JSON.stringify(INICIALES)}, antes = [];
		const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT); let n;
		while ((n = w.nextNode())) {
			let v = n.nodeValue;
			for (const [a, b] of ren) if (v.includes(a)) v = v.split(a).join(b);
			for (const [a, b] of ini) if (v.trim() === a) v = v.replace(a, b);
			v = v.replace(/ DEMO \\d{6}\\b/g, ' DEMO');   // (dentro de una plantilla: \\d llega como \d)   // nombres de prueba con número ("SALSA DEMO 123456")
			if (v !== n.nodeValue) { antes.push([n, n.nodeValue]); n.nodeValue = v; }
		}
		window.__manualAntes = antes;
		for (const [sel, num] of ${JSON.stringify(marcas)}) {
			const el = document.querySelector(sel); if (!el) continue;
			const r = el.getBoundingClientRect();
			const b = document.createElement('div'); b.className = 'marca-manual';
			Object.assign(b.style, { position: 'fixed', left: (r.left - 4) + 'px', top: (r.top - 4) + 'px', width: (r.width + 8) + 'px', height: (r.height + 8) + 'px',
				border: '3px solid #000', borderRadius: '6px', zIndex: 99999, pointerEvents: 'none', boxSizing: 'border-box' });
			const c = document.createElement('div'); c.className = 'marca-manual'; c.textContent = num;
			Object.assign(c.style, { position: 'fixed', left: (r.right - 10) + 'px', top: (r.top - 18) + 'px', width: '26px', height: '26px', lineHeight: '22px',
				borderRadius: '50%', background: '#fff', border: '2px solid #000', color: '#000', font: 'bold 16px Arial,sans-serif', textAlign: 'center',
				zIndex: 100000, pointerEvents: 'none', boxSizing: 'border-box' });
			document.body.append(b, c);
		}
	})()`);
	await new Promise((r) => setTimeout(r, 300));
	const r = await js(`(() => { const r = document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect(); return { x: r.left, y: r.top, w: r.width, h: r.height }; })()`);
	const clip = { x: Math.max(0, r.x - margen), y: Math.max(0, r.y - margen), width: Math.min(ancho, r.w + 2 * margen), height: r.h + 2 * margen, scale: 1 };
	const { data } = await cmd('Page.captureScreenshot', { format: 'png', clip });
	writeFileSync(carpeta + '/' + nombre, Buffer.from(data, 'base64'));
	await js(`(() => { document.querySelectorAll('.marca-manual').forEach((x) => x.remove());
		for (const [n, v] of (window.__manualAntes || [])) n.nodeValue = v; window.__manualAntes = []; })()`);
	await cmd('Emulation.setDeviceMetricsOverride', { width: ancho, height: alto, deviceScaleFactor: 1, mobile: false });
	console.log('captura del manual: ' + nombre + ' ' + Math.round(clip.width) + ' x ' + Math.round(clip.height));
	return true;
}
