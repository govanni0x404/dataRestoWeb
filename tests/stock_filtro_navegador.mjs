/**
 * v1.120.0 (pedido del usuario: "en las consultas de stock, ver solo los que tienen stock negativo, solo los que tienen
 * stock, o todos"): abre Consultas > Stock de Insumos en un navegador de verdad con tres insumos ficticios (5, -2,5 y 0)
 * y revisa el filtro Stock: Todos (los tres), Solo con stock (el de 5) y Solo negativos (el de -2,5); con una bodega,
 * el saldo de esa bodega; el título del Excel/PDF dice el filtro y una lista vacía dice por qué.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/stock_filtro_navegador.mjs URL COPIA
 *
 * Solo en una copia de la base (graba insumos ficticios). Con PRUEBA_CAPTURAS=/carpeta guarda una captura.
 */
import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/stock_filtro_navegador.mjs URL COPIA (graba datos ficticios: solo en una copia)');
	process.exit(1);
}
const sql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -X -v ON_ERROR_STOP=1', { input: q + ';', encoding: 'utf8' }).trim();
// Tres insumos en una familia propia, en la primera bodega (se pueden cargar varias veces sin duplicar)
const FILAS = [['FILTRO CON STOCK DEMO', 5], ['FILTRO NEGATIVO DEMO', -2.5], ['FILTRO EN CERO DEMO', 0]];
sql(`INSERT INTO grupo_insumo (id_grupo_insumo, nombre_grupo_insumo)
	SELECT (SELECT COALESCE(max(id_grupo_insumo), 0) + 1 FROM grupo_insumo), 'FAMILIA FILTRO DEMO' WHERE NOT EXISTS (SELECT 1 FROM grupo_insumo WHERE nombre_grupo_insumo = 'FAMILIA FILTRO DEMO')`);
FILAS.forEach(([nombre, saldo], i) => {
	const cb = 'PFILTRO' + (i + 1);
	sql(`INSERT INTO insumo (id_insumo, cbarra, nombre_insumo, id_grupo_insumo, umedida_inventario, umedida_receta, id_umedida_inventario,
			id_umedida_receta, id_impto_iva, id_impto_adicional, costo_neto_ppp, costo_bruto_ppp, merma, esreceta, precio_ucompra, vigente)
		SELECT (SELECT max(id_insumo) + 1 FROM insumo), '${cb}', '${nombre}', (SELECT id_grupo_insumo FROM grupo_insumo WHERE nombre_grupo_insumo = 'FAMILIA FILTRO DEMO'),
			1, 1, i.id_umedida_inventario, i.id_umedida_receta, i.id_impto_iva, i.id_impto_adicional, 100, 119, 0, false, 100, true
		FROM insumo i WHERE i.nombre_insumo = 'INSUMO BATERIA' AND NOT EXISTS (SELECT 1 FROM insumo WHERE cbarra = '${cb}') LIMIT 1`);
	sql(`INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo)
		SELECT i.id_insumo, (SELECT min(id_bodega) FROM bodega), 0, 0, 0 FROM insumo i
		WHERE i.cbarra = '${cb}' AND NOT EXISTS (SELECT 1 FROM stock_insumo s WHERE s.id_insumo = i.id_insumo)`);
	sql(`UPDATE stock_insumo s SET cantidad_entrada = GREATEST(${saldo}, 0), cantidad_salida = GREATEST(-(${saldo}), 0), saldo = ${saldo}
		FROM insumo i WHERE i.cbarra = '${cb}' AND s.id_insumo = i.id_insumo`);
});
const familia = sql("SELECT id_grupo_insumo FROM grupo_insumo WHERE nombre_grupo_insumo = 'FAMILIA FILTRO DEMO'");
const bodega = sql('SELECT min(id_bodega) FROM bodega');

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const hasta = async (expr, ms = 15000) => { for (let i = 0; i < ms / 200; i++) { if (await nav.evaluar(expr)) return true; await esperar(200); } return false; };
// Consulta como el usuario: familia de prueba, bodega (0 = todas) y el filtro; devuelve los nombres de la tabla
const consultar = async (filtro, idBodega = 0) => {
	await nav.evaluar(`(() => {
		$('#ckTodasLasFamilias').prop('checked', false); $('#cboFamiliasInsumos').attr('disabled', false).val('${familia}');
		$('#ckTodasLasBodegas').prop('checked', ${idBodega ? 'false' : 'true'}); $('#cboBodegas').attr('disabled', ${idBodega ? 'false' : 'true'}).val('${idBodega || ''}');
		$('#cboFiltroStock').val('${filtro}'); window.__listo = false;
		$(document).one('ajaxComplete', () => setTimeout(() => { window.__listo = true; }, 300));
		$('#btnFiltrar').click();
	})()`);
	await hasta('window.__listo === true');
	return nav.evaluar(`$('#tableInventarioPorBodega').DataTable().rows().data().toArray().map(r => r.nombre_insumo + '|' + r.saldo)`);
};
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 900, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/InsumosPorBodega' });
	revisar('Stock de Insumos abre con el filtro Stock en "Todos"', await hasta(`$('#cboFiltroStock').length === 1 && $('#cboFiltroStock').val() === '' && $('#cboFamiliasInsumos option[value="${familia}"]').length === 1`));
	const opciones = await nav.evaluar(`$('#cboFiltroStock option').map((i, o) => o.textContent).get()`);
	revisar('tiene las tres opciones', JSON.stringify(opciones) === JSON.stringify(['Todos', 'Solo con stock (mayor a 0)', 'Solo negativos (menor a 0)']), JSON.stringify(opciones));

	let r = await consultar('');
	revisar('Todos: los tres insumos', r.length === 3, JSON.stringify(r));
	r = await consultar('con');
	revisar('Solo con stock: solo el de 5', r.length === 1 && r[0].startsWith('FILTRO CON STOCK DEMO|'), JSON.stringify(r));
	r = await consultar('negativo');
	revisar('Solo negativos: solo el de -2,5', r.length === 1 && r[0].startsWith('FILTRO NEGATIVO DEMO|'), JSON.stringify(r));
	const tabla = await nav.evaluar(`[...document.querySelectorAll('#tableInventarioPorBodega tbody td')].map(td => td.textContent.trim())`);
	revisar('la tabla muestra el saldo negativo con coma (-2,5)', tabla.includes('-2,5'), JSON.stringify(tabla));
	revisar('el Excel y el PDF llevan el filtro en el título', await nav.evaluar(`$('#tableInventarioPorBodega').DataTable().button(1).node().length === 1 && $('#tableInventarioPorBodega').DataTable().init().buttons[1].title === 'Stock Por Bodega - Solo negativos'`));
	if (process.env.PRUEBA_CAPTURAS) {
		const c = await nav.cmd('Page.captureScreenshot', { format: 'png' });
		writeFileSync(process.env.PRUEBA_CAPTURAS + '/stock-negativos.png', Buffer.from(c.data, 'base64'));
	}
	r = await consultar('negativo', bodega);
	revisar('con una bodega: Solo negativos mira esa bodega', r.length === 1 && r[0].startsWith('FILTRO NEGATIVO DEMO|'), JSON.stringify(r));

	// Lista vacía: el negativo pasa a 0
	sql("UPDATE stock_insumo s SET cantidad_salida = 0, saldo = 0 FROM insumo i WHERE i.cbarra = 'PFILTRO2' AND s.id_insumo = i.id_insumo");
	r = await consultar('negativo');
	const vacio = await nav.evaluar(`$('#tableInventarioPorBodega tbody td.dataTables_empty').text()`);
	revisar('sin negativos, la tabla lo dice', r.length === 0 && vacio === 'Ningún insumo tiene stock negativo con estos filtros.', JSON.stringify([r, vacio]));
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas del filtro de stock fallaron` : `OK: ${total} pruebas del filtro de stock en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
