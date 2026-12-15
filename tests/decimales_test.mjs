/**
 * v1.98.0 (pedido del usuario: "que el máximo de decimales que se muestren sea 3, no que redondee"): abre cada pantalla
 * en un navegador de verdad y avisa si muestra un número con más de 3 decimales (en el texto o en un campo).
 * También avisa si redondea en vez de cortar (stock ficticio 12,3456789 mostrado como 12,346).
 * Antes carga en la COPIA un insumo ficticio con stock, costo, stock mínimo y cantidad en receta llenos de decimales.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/decimales_test.mjs URL COPIA
 *
 * Solo en una copia de la base (graba el insumo ficticio). Lo corre tests/todas.php al final (bash tests/bateria_copia.sh).
 * Revisa lo que se ve al abrir cada pantalla y, además, Stock por bodega con datos, su detalle y el Kardex del insumo.
 */
import { execSync } from 'node:child_process';
import { abrirNavegador, pantallas as listaPantallas, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/decimales_test.mjs URL COPIA (graba datos ficticios: solo en una copia)');
	process.exit(1);
}

// Insumo ficticio con decimales largos (se puede cargar varias veces sin duplicar)
const sql = `
INSERT INTO insumo (id_insumo, cbarra, nombre_insumo, id_grupo_insumo, umedida_inventario, umedida_receta, id_umedida_inventario,
		id_umedida_receta, id_impto_iva, id_impto_adicional, costo_neto_ppp, costo_bruto_ppp, merma, esreceta, precio_ucompra, vigente, stock_minimo_web)
	SELECT (SELECT max(id_insumo) + 1 FROM insumo), 'PDEC1', 'INSUMO DECIMALES', i.id_grupo_insumo, 1, 1, i.id_umedida_inventario,
		i.id_umedida_receta, i.id_impto_iva, i.id_impto_adicional, 1234.5678912, 1469.1357913, 0, false, 1235, true, 2.7182818
	FROM insumo i WHERE i.nombre_insumo = 'INSUMO BATERIA' AND NOT EXISTS (SELECT 1 FROM insumo WHERE cbarra = 'PDEC1') LIMIT 1;
INSERT INTO stock_insumo (id_stock_insumo, id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo)
	SELECT (SELECT COALESCE(max(id_stock_insumo), 0) + 1 FROM stock_insumo), i.id_insumo, (SELECT min(id_bodega) FROM bodega), 20.1234567, 7.7777778, 12.3456789
	FROM insumo i WHERE i.cbarra = 'PDEC1' AND NOT EXISTS (SELECT 1 FROM stock_insumo s WHERE s.id_insumo = i.id_insumo);
-- Al crear el insumo la base ya le abre stock en 0 en cada bodega: se fija el de la primera bodega
UPDATE stock_insumo s SET cantidad_entrada = 20.1234567, cantidad_salida = 7.7777778, saldo = 12.3456789
	FROM insumo i WHERE i.cbarra = 'PDEC1' AND s.id_insumo = i.id_insumo AND s.id_bodega = (SELECT min(id_bodega) FROM bodega);
INSERT INTO detalle_receta (id_detalle_receta, id_receta, id_insumo, cantidad, costo_pp, costo_total, es_receta, vigente, um_receta)
	SELECT (SELECT COALESCE(max(id_detalle_receta), 0) + 1 FROM detalle_receta), r.id_receta, i.id_insumo, 0.1234567, 1234.5678912, 152.4157, false, true, 1
	FROM receta r, insumo i WHERE r.nombre_receta = 'RECETA BATERIA' AND i.cbarra = 'PDEC1'
		AND NOT EXISTS (SELECT 1 FROM detalle_receta d WHERE d.id_insumo = i.id_insumo);
`;
try {
	execSync(process.env.PRUEBA_PSQL + ' -q -X -v ON_ERROR_STOP=1', { input: sql, stdio: ['pipe', 'ignore', 'pipe'] });
} catch (e) {
	console.log('No pude cargar el insumo ficticio: ' + String(e.stderr || e.message).trim());
	process.exit(1);
}

const idInsumo = Number(execSync(process.env.PRUEBA_PSQL + " -X -A -t -c \"SELECT id_insumo FROM insumo WHERE cbarra = 'PDEC1'\"").toString().trim());

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
const pantallas = listaPantallas();

// Números con 4 o más decimales: "12,3456" o "12.3456" (no confunde "1.234.567", que son miles)
const buscar = `(function () {
	var re = /\\d[.,]\\d{4,}/g, res = [];
	function revisar(texto, donde) {
		var m; texto = String(texto || '');
		while ((m = re.exec(texto))) res.push(donde + ': "' + texto.slice(Math.max(0, m.index - 25), m.index + m[0].length + 10).replace(/\\s+/g, ' ') + '"');
		// El stock ficticio es 12,3456789: "12,346" es que lo redondeó (debe cortar: "12,345")
		if (/(^|[^\\d])12[.,]346(?!\\d)/.test(texto)) res.push(donde + ': redondeó el stock 12,3456789 a "12,346" (debe mostrar 12,345)');
	}
	revisar(document.body.innerText, 'texto');
	document.querySelectorAll('input:not([type=hidden]), textarea').forEach(function (el) { if (el.offsetParent) revisar(el.value, 'campo ' + (el.id || el.name || '?')); });
	return { malos: res, ve: document.body.innerText.indexOf('INSUMO DECIMALES') >= 0 };
})()`;

let fallas = 0;
const conInsumo = [];
console.log('Números con más de 3 decimales en cada pantalla:');
for (const p of pantallas) {
	await nav.cmd('Page.navigate', { url: BASE + '/' + p });
	await esperar(2500);
	const r = (await nav.evaluar(buscar)) || {};
	const malos = r.malos || [];
	if (r.ve) conInsumo.push(p);
	nav.errores();
	if (malos.length) fallas++;
	console.log((malos.length ? '  FALLA ' : '  ok    ') + p + (malos.length ? '\n         -> ' + [...new Set(malos)].slice(0, 4).join('\n         -> ') : ''));
}
// Pantallas que muestran el stock solo después de elegir algo
const recorridos = [
	['Stock por bodega (todas)', '/InsumosPorBodega', "$('#ckTodasLasBodegas,#ckTodasLasFamilias').prop('checked', true); $('#btnFiltrar').click();"
		+ " setTimeout(function () { $('#tableInventarioPorBodega').DataTable().search('INSUMO DECIMALES').draw(); }, 1500);", '12,345'],
	['Detalle de stock del insumo', '/InsumosPorBodega', 'stockInsumos(' + idInsumo + "); setTimeout(function () { $('#modalDetalleInsumos').modal('show'); }, 800);", '12,345'],
	['Kardex del insumo', '/InsumosPorBodega/kardex?insumo=' + idInsumo, '', ''],
];
for (const [nombre, url, accion, debeVer] of recorridos) {
	await nav.cmd('Page.navigate', { url: BASE + url });
	await esperar(2000);
	if (accion) { await nav.evaluar(accion); await esperar(3000); }
	const r = (await nav.evaluar(buscar)) || {};
	const malos = r.malos || [];
	if (r.ve) conInsumo.push(nombre);
	// El stock 12,3456789 se debe ver cortado: "12,345" (si no aparece, la pantalla no mostró el stock ficticio)
	if (debeVer && !(await nav.evaluar('document.body.innerText.indexOf(' + JSON.stringify(debeVer) + ') >= 0'))) malos.push('no muestra el stock ficticio como "' + debeVer + '"');
	nav.errores();
	if (process.env.DEPURAR) console.log('     ', await nav.evaluar("(document.body.innerText.match(/.*INSUMO DECIMALES.*/g) || []).join(' | ') + ' || detalle: ' + ($('#tableDetalleInsumos').text() || '').slice(0, 200)"));
	if (malos.length) fallas++;
	console.log((malos.length ? '  FALLA ' : '  ok    ') + nombre + (r.ve ? '' : ' (no se vio el insumo)') + (malos.length ? '\n         -> ' + [...new Set(malos)].slice(0, 4).join('\n         -> ') : ''));
}
await nav.cerrar();
// Si el insumo ficticio no sale en ninguna pantalla, la prueba no revisó nada
console.log('El insumo ficticio se ve en: ' + (conInsumo.join(', ') || 'ninguna pantalla'));
if (!conInsumo.length) { console.log('FALLA: el insumo con decimales no apareció en ninguna pantalla (la prueba no sirvió)'); process.exit(1); }
console.log(fallas ? `${fallas} de ${pantallas.length} pantallas muestran más de 3 decimales` : `OK: ${pantallas.length} pantallas muestran 3 decimales como máximo`);
process.exit(fallas ? 1 : 0);
