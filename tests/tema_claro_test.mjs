/**
 * Prueba de la v1.52.1 (pedido del usuario: "por defecto que vaya en modo claro"): abre el Dashboard en un navegador de
 * verdad con el dispositivo en modo OSCURO y revisa que:
 *  - sin nada elegido, la web sale en modo claro (la hoja oscura no se aplica);
 *  - "Tema del dispositivo" sigue al dispositivo (aquí, oscuro);
 *  - "Modo oscuro" sale oscuro y "Modo claro" sale claro.
 *
 *   node tests/tema_claro_test.mjs [http://localhost:8001/index.php]
 *
 * Necesita Node.js 22 o más nuevo y Chrome o Chromium (NAVEGADOR=/ruta/al/chrome). Solo lee: no graba nada en la base.
 */
import { spawn } from 'node:child_process';
import { existsSync, readdirSync, mkdtempSync } from 'node:fs';
import { tmpdir, homedir } from 'node:os';
import { join } from 'node:path';

const BASE = (process.argv[2] || 'http://localhost:8001/index.php').replace(/\/$/, '');
const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

function buscarNavegador() {
	if (process.env.NAVEGADOR && existsSync(process.env.NAVEGADOR)) return process.env.NAVEGADOR;
	const pw = join(homedir(), '.cache', 'ms-playwright');
	if (existsSync(pw)) {
		for (const d of readdirSync(pw).sort().reverse()) {
			for (const f of ['chrome-headless-shell-linux64/chrome-headless-shell', 'chrome-linux/chrome']) if (existsSync(join(pw, d, f))) return join(pw, d, f);
		}
	}
	const fijos = ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
		'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser'];
	for (const f of fijos) if (existsSync(f)) return f;
	return '';
}

let cookies = {};
async function pedir(url, form) {
	const h = { 'X-Requested-With': 'XMLHttpRequest', Cookie: Object.entries(cookies).map(([k, v]) => k + '=' + v).join('; ') };
	if (form) h['Content-Type'] = 'application/x-www-form-urlencoded';
	const r = await fetch(url, { method: form ? 'POST' : 'GET', headers: h, body: form ? new URLSearchParams(form) : undefined, redirect: 'manual' });
	for (const c of r.headers.getSetCookie ? r.headers.getSetCookie() : []) { const [kv] = c.split(';'); const i = kv.indexOf('='); cookies[kv.slice(0, i)] = kv.slice(i + 1); }
	return [r.status, await r.text()];
}

const nav = buscarNavegador();
if (!nav) { console.log('No encontré Chrome/Chromium: no puedo hacer la prueba del tema (NAVEGADOR=/ruta/al/chrome).'); process.exit(0); }
const [c, html] = await pedir(BASE + '/login/dev');
const m = html.match(/name="token" value="([a-f0-9]+)"[\s\S]*?name="id_usuario" value="(\d+)"/);
if (!m) { console.log('No pude entrar por ' + BASE + '/login/dev (código ' + c + ')'); process.exit(1); }
await pedir(BASE + '/login/dev', { token: m[1], id_usuario: m[2] });

const puerto = 9800 + Math.floor(Math.random() * 150);
const perfil = mkdtempSync(join(tmpdir(), 'tema-prueba-'));
const proc = spawn(nav, ['--headless', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${puerto}`, `--user-data-dir=${perfil}`, 'about:blank'], { stdio: 'ignore' });
let ws;
for (let i = 0; i < 60 && !ws; i++) {
	try { const l = await (await fetch(`http://127.0.0.1:${puerto}/json`)).json(); const p = l.find((x) => x.type === 'page'); if (p) ws = new WebSocket(p.webSocketDebuggerUrl); } catch (e) { /* aún no */ }
	if (!ws) await esperar(250);
}
await new Promise((r) => (ws.onopen = r));
let id = 0; const pend = {};
ws.onmessage = (msg) => { const d = JSON.parse(msg.data); if (d.id && pend[d.id]) { pend[d.id](d.result); delete pend[d.id]; } };
const cmd = (method, params = {}) => new Promise((r) => { const i = ++id; pend[i] = r; ws.send(JSON.stringify({ id: i, method, params })); });
const evaluar = async (expr) => (await cmd('Runtime.evaluate', { returnByValue: true, expression: expr })).result.value;
await cmd('Network.enable');
const dom = new URL(BASE);
for (const [k, v] of Object.entries(cookies)) await cmd('Network.setCookie', { name: k, value: v, domain: dom.hostname, path: '/' });
// El dispositivo está en modo oscuro
await cmd('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: 'dark' }] });

let fallas = 0, total = 0;
function revisar(nombre, ok, detalle) {
	total++;
	if (!ok) fallas++;
	console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok ? '' : '\n         -> ' + detalle));
}
// Fondo del body: oscuro si su luminosidad es baja
const estado = `(function () {
	var rgb = getComputedStyle(document.body).backgroundColor.match(/\\d+/g).map(Number);
	return { tema: document.documentElement.dataset.tema || '', hoja: document.getElementById('restoTemaOscuro').media,
		opcion: (document.getElementById('restoApariencia') || {}).value, oscuro: (rgb[0] + rgb[1] + rgb[2]) / 3 < 100, fondo: rgb.join(',') };
})()`;
async function abrir(elegido) {
	await cmd('Page.navigate', { url: BASE + '/Dashboard' });
	await esperar(1500);
	await evaluar(elegido === null ? "localStorage.removeItem('restoWeb.apariencia')" : `localStorage.setItem('restoWeb.apariencia', '${elegido}')`);
	await cmd('Page.navigate', { url: BASE + '/Dashboard' });
	// Espera a que la página termine de cargar (con una base lenta, como PostgreSQL 10 en Docker, 2,5 s no alcanzaban)
	await esperar(1000);
	for (let i = 0; i < 120; i++) {
		if (await evaluar("document.readyState === 'complete' && !!document.body && !!document.getElementById('restoTemaOscuro')")) break;
		await esperar(500);
	}
	await esperar(500);
	return evaluar(estado);
}

console.log('Tema con el dispositivo en modo oscuro:');
let e = await abrir(null);
revisar('sin nada elegido: modo claro', e.tema === 'light' && e.hoja === 'not all' && e.opcion === 'light' && !e.oscuro, JSON.stringify(e));
e = await abrir('system');
revisar('"Tema del dispositivo": sigue al dispositivo (oscuro)', e.tema === '' && e.opcion === 'system' && e.oscuro, JSON.stringify(e));
e = await abrir('dark');
revisar('"Modo oscuro": oscuro', e.tema === 'dark' && e.hoja === 'screen' && e.opcion === 'dark' && e.oscuro, JSON.stringify(e));
e = await abrir('light');
revisar('"Modo claro": claro', e.tema === 'light' && e.opcion === 'light' && !e.oscuro, JSON.stringify(e));
e = await abrir('cualquier cosa');
revisar('un valor guardado desconocido (de la versión anterior): modo claro', e.tema === 'light' && !e.oscuro, JSON.stringify(e));
// Elegir en el menú lo guarda
await evaluar("(function(){ var o = document.getElementById('restoApariencia'); o.value = 'system'; o.dispatchEvent(new Event('change')); })()");
await esperar(300);
const guardado = await evaluar("localStorage.getItem('restoWeb.apariencia') + '|' + (document.documentElement.dataset.tema || '')");
revisar('elegir "Tema del dispositivo" en el menú lo guarda y lo aplica', guardado === 'system|', guardado);

proc.kill();
console.log(fallas ? `${fallas} de ${total} pruebas del tema fallaron` : `OK: ${total} pruebas del tema claro por defecto sin fallas`);
process.exit(fallas ? 1 : 0);
