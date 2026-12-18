/**
 * v1.119.0 (pedido del usuario: "que el usuario decida con qué valores ingresar la compra"): abre Compras en un navegador
 * de verdad, elige "Netos (sin IVA)", agrega INSUMO BATERIA (IVA 19% + adicional 10%) a 1.000 neto y revisa la grilla
 * (valor neto, total neto y total con IVA) y el pie (Neto, Impuestos y Total). Después vuelve a "Con IVA" y agrega otra
 * línea, que se suma tal cual. No graba la compra.
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d COPIA" node tests/compras_neto_navegador.mjs URL COPIA
 *
 * Solo en una copia (cambia los impuestos del insumo ficticio). Con PRUEBA_CAPTURAS=/carpeta guarda una captura.
 */
import { execSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/compras_neto_navegador.mjs URL COPIA (cambia datos ficticios: solo en una copia)');
	process.exit(1);
}
const sql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -X -v ON_ERROR_STOP=1', { input: q + ';', encoding: 'utf8' }).trim();
sql(`UPDATE insumo SET id_impto_iva = (SELECT id_impuesto FROM impuesto WHERE valor = 19 ORDER BY id_impuesto LIMIT 1),
	id_impto_adicional = (SELECT id_impuesto FROM impuesto WHERE valor = 10 ORDER BY id_impuesto LIMIT 1) WHERE nombre_insumo = 'INSUMO BATERIA'`);
sql('UPDATE configuracion SET compra_valores_neto_web = 0');
const ins = sql("SELECT id_insumo FROM insumo WHERE nombre_insumo = 'INSUMO BATERIA' LIMIT 1");
const prov = sql('SELECT min(id_proveedor) FROM proveedor');

const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const hasta = async (expr, ms = 15000) => { for (let i = 0; i < ms / 200; i++) { if (await nav.evaluar(expr)) return true; await esperar(200); } return false; };
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false });
	await nav.cmd('Page.navigate', { url: BASE + '/Compras' });
	revisar('Compras abre con los productos cargados', await hasta(`document.querySelector('#cboProductosCompra option[value="${ins}"]') !== null && document.querySelector('#cboProveedorCompra option[value="${prov}"]') !== null`));
	revisar('viene con "Con IVA" (lo de Configuraciones)', await nav.evaluar(`document.querySelector('.compras-valores-opciones .activo').dataset.valores === 'bruto' && document.querySelector('#lblUnitarioCompra').textContent === 'Bruto Unitario'`));

	await nav.evaluar(`document.querySelector('.compras-valores-opciones [data-valores="neto"]').click()`);
	const et = await nav.evaluar(`[document.querySelector('#lblUnitarioCompra').textContent, document.querySelector('#lblTotalCompraLinea').textContent, getComputedStyle(document.querySelector('#avisoNetoCompra')).display]`);
	revisar('"Netos" cambia las etiquetas y muestra el aviso', et[0] === 'Neto Unitario' && et[1] === 'Total Neto' && et[2] !== 'none', JSON.stringify(et));

	// Cabecera y producto, como el usuario
	await nav.evaluar(`(() => { $('#cboProveedorCompra').val('${prov}').trigger('change'); $('#FolioDocumento').val('${900000 + Math.floor(Math.random() * 90000)}');
		$('#cboProductosCompra').val('${ins}').trigger('change'); })()`);
	revisar('el aviso dice los impuestos del insumo (29%)', await hasta(`document.querySelector('#avisoNetoCompra').textContent.includes('29% de impuestos')`), await nav.evaluar(`document.querySelector('#avisoNetoCompra').textContent`));
	await nav.evaluar(`(() => { $('#CantidadComprada').val('2'); $('#BrutoUnitario').val('1000').trigger('input'); })()`);
	revisar('el total neto de la línea se calcula (2.000)', await nav.evaluar(`$('#TotalBruto').val() == '2000'`));
	await nav.evaluar(`$('#btnAgregarALista').click()`);
	revisar('la línea entra a la lista', await hasta(`document.querySelectorAll('#detalleCompra tr[data-id]').length === 1`));
	const fila = await nav.evaluar(`[...document.querySelectorAll('#detalleCompra tr[data-id]')[0].children].slice(1, 6).map(td => td.textContent.trim())`);
	revisar('grilla: $1.000 neto, total neto $2.000 y con IVA $2.580', fila[2] === '$1.000neto' && fila[3] === '$2.000' && fila[4] === '$2.580', JSON.stringify(fila));
	const pie = await nav.evaluar(`[$('#txtNetoCompra').text(), $('#txtImpuestosCompra').text(), $('#txtTotalCompra').val()]`);
	revisar('pie: Neto $2.000, Impuestos $580, Total 2.580', pie[0] === '$2.000' && pie[1] === '$580' && pie[2] === '2.580', JSON.stringify(pie));

	// Otra línea con IVA en la misma compra
	await nav.evaluar(`document.querySelector('.compras-valores-opciones [data-valores="bruto"]').click()`);
	await hasta(`document.querySelector('#cboProductosCompra option[value="${ins}"]') !== null`);
	await nav.evaluar(`(() => { $('#cboProductosCompra').val('${ins}').trigger('change'); $('#CantidadComprada').val('1'); $('#BrutoUnitario').val('1290').trigger('input'); $('#btnAgregarALista').click(); })()`);
	revisar('la línea con IVA entra a la lista', await hasta(`document.querySelectorAll('#detalleCompra tr[data-id]').length === 2`));
	const pie2 = await nav.evaluar(`[$('#txtNetoCompra').text(), $('#txtImpuestosCompra').text(), $('#txtTotalCompra').val()]`);
	revisar('pie con las dos: Neto $3.000, Impuestos $870, Total 3.870', pie2[0] === '$3.000' && pie2[1] === '$870' && pie2[2] === '3.870', JSON.stringify(pie2));
	const fila2 = await nav.evaluar(`[...document.querySelectorAll('#detalleCompra tr[data-id]')[1].children].slice(1, 6).map(td => td.textContent.trim())`);
	revisar('la línea con IVA dice "con IVA" y su unidad', fila2[1] === '1 UNIDAD' && fila2[2] === '$1.290con IVA' && fila2[4] === '$1.290', JSON.stringify(fila2));
	if (process.env.PRUEBA_CAPTURAS) {
		await nav.evaluar(`window.scrollTo(0, 0)`);
		const c = await nav.cmd('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
		writeFileSync(process.env.PRUEBA_CAPTURAS + '/compras-neto.png', Buffer.from(c.data, 'base64'));
	}
	const errores = nav.errores();
	revisar('sin errores de JavaScript', errores.length === 0, errores.join(' | '));
} finally {
	await nav.cerrar();
}
console.log(fallas ? `${fallas} de ${total} pruebas de compras netas en el navegador fallaron` : `OK: ${total} pruebas de compras netas en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
