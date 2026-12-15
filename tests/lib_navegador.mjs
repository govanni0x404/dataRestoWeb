/**
 * Lo común de las pruebas en un navegador de verdad (navegador_test.mjs, decimales_test.mjs): buscar Chrome, entrar con el
 * login local (/login/dev), abrir Chrome sin ventana con las cookies de la sesión y hablarle por el protocolo de DevTools.
 * Necesita Node.js 22 o más nuevo y Chrome o Chromium (o el de Playwright). Otra ruta: NAVEGADOR=/ruta/al/chrome.
 */
import { spawn } from 'node:child_process';
import { existsSync, readdirSync, readFileSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir, homedir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

export const RAIZ = join(dirname(fileURLToPath(import.meta.url)), '..');
export const esperar = (ms) => new Promise((r) => setTimeout(r, ms));

export function buscarNavegador() {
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

/** Pantallas del sistema: controladores con index (menos los de entrada y los de consola). */
export function pantallas() {
	const saltar = new Set(['Login', 'Garzon', 'Welcome', 'Despliegue', 'Respaldo', 'DteCli', 'ApiMovil', 'AgenteImpresion', 'ImagenImpresion']);
	return readdirSync(join(RAIZ, 'application', 'controllers')).filter((f) => f.endsWith('.php')).map((f) => f.slice(0, -4))
		.filter((n) => !saltar.has(n) && /public function index\s*\(/.test(readFileSync(join(RAIZ, 'application', 'controllers', n + '.php'), 'utf8')));
}

/**
 * Entra por /login/dev y abre Chrome con esa sesión. Devuelve { cmd, errores, cerrar } o null si no hay Chrome.
 * cmd(metodo, params) manda una orden de DevTools; errores() da y vacía los errores de JavaScript vistos desde la última vez.
 */
export async function abrirNavegador(BASE) {
	const cookies = {};
	async function pedir(url, form) {
		const h = { 'X-Requested-With': 'XMLHttpRequest', Cookie: Object.entries(cookies).map(([k, v]) => k + '=' + v).join('; ') };
		if (form) h['Content-Type'] = 'application/x-www-form-urlencoded';
		const r = await fetch(url, { method: form ? 'POST' : 'GET', headers: h, body: form ? new URLSearchParams(form) : undefined, redirect: 'manual' });
		for (const c of r.headers.getSetCookie ? r.headers.getSetCookie() : []) { const [kv] = c.split(';'); const i = kv.indexOf('='); cookies[kv.slice(0, i)] = kv.slice(i + 1); }
		return [r.status, await r.text()];
	}
	const nav = buscarNavegador();
	if (!nav) { console.log('No encontré Chrome/Chromium: no puedo hacer la prueba en el navegador (NAVEGADOR=/ruta/al/chrome).'); return null; }
	const [c, html] = await pedir(BASE + '/login/dev');
	const m = html.match(/name="token" value="([a-f0-9]+)"[\s\S]*?name="id_usuario" value="(\d+)"/);
	if (!m) { console.log('No pude entrar por ' + BASE + '/login/dev (código ' + c + ')'); process.exit(1); }
	await pedir(BASE + '/login/dev', { token: m[1], id_usuario: m[2] });

	const puerto = 9400 + Math.floor(Math.random() * 400);
	const perfil = mkdtempSync(join(tmpdir(), 'nav-prueba-'));
	const proc = spawn(nav, ['--headless', '--no-sandbox', '--disable-gpu', `--remote-debugging-port=${puerto}`, `--user-data-dir=${perfil}`, 'about:blank'], { stdio: 'ignore' });
	let ws;
	for (let i = 0; i < 60 && !ws; i++) {
		try { const l = await (await fetch(`http://127.0.0.1:${puerto}/json`)).json(); const p = l.find((x) => x.type === 'page'); if (p) ws = new WebSocket(p.webSocketDebuggerUrl); } catch (e) { /* aún no */ }
		if (!ws) await esperar(250);
	}
	await new Promise((r) => (ws.onopen = r));
	let id = 0; const pend = {}; let errores = [];
	ws.onmessage = (msg) => {
		const d = JSON.parse(msg.data);
		if (d.id && pend[d.id]) { pend[d.id](d.result); delete pend[d.id]; return; }
		if (d.method === 'Runtime.exceptionThrown') {
			const e = d.params.exceptionDetails;
			errores.push(((e.exception && e.exception.description) || e.text || '').split('\n')[0] + (e.url ? ' (' + e.url.split('/').pop() + ':' + e.lineNumber + ')' : ''));
		}
	};
	const cmd = (method, params = {}) => new Promise((r) => { const i = ++id; pend[i] = r; ws.send(JSON.stringify({ id: i, method, params })); });
	await cmd('Runtime.enable');
	await cmd('Network.enable');
	const dom = new URL(BASE);
	for (const [k, v] of Object.entries(cookies)) await cmd('Network.setCookie', { name: k, value: v, domain: dom.hostname, path: '/' });
	return {
		cmd,
		errores: () => { const e = errores; errores = []; return e; },
		/** Valor de una expresión de JavaScript en la página. */
		evaluar: async (expression) => ((await cmd('Runtime.evaluate', { returnByValue: true, expression })).result || {}).value,
		cerrar: async () => {
			await pedir(BASE + '/Login/logout_ci');   // sesión única: no dejar al usuario tomado
			proc.kill();
			try { rmSync(perfil, { recursive: true, force: true }); } catch (e) { /* Chrome puede tardar en soltarla */ }
		},
	};
}
