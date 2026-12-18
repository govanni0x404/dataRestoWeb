/**
 * v1.126.0: los centros de Consultas en un navegador de verdad.
 *  - Ventas > Agrupado: indicadores, gráfico y tabla; "Incluir documentos internos" cambia el total; clic en una fila abre
 *    sus ventas y clic en una venta abre su detalle encima; los filtros pasan a Venta por venta (paginado).
 *  - Inventario: pestañas Stock, Kardex y Movimientos; Movimientos con el filtro Tipo (entradas, salidas o ambas).
 *  - Auditoría: sus 4 pestañas abren sin errores.
 *
 *   PRUEBA_PSQL="psql ... -d COPIA" node tests/centros_navegador.mjs URL COPIA      (PRUEBA_CAPTURAS=/carpeta guarda capturas)
 */
import { writeFileSync } from 'node:fs';
import { execSync } from 'node:child_process';
import { abrirNavegador, esperar } from './lib_navegador.mjs';

const BASE = (process.argv[2] || '').replace(/\/$/, '');
if (!BASE || process.argv[3] !== 'COPIA' || !process.env.PRUEBA_PSQL) {
	console.log('Uso: PRUEBA_PSQL="psql ... -d COPIA" node tests/centros_navegador.mjs URL COPIA');
	process.exit(1);
}
const sql = (q) => execSync(process.env.PRUEBA_PSQL + ' -At -c ' + JSON.stringify(q)).toString().trim();
const nav = await abrirNavegador(BASE);
if (!nav) process.exit(0);
let total = 0, fallas = 0;
const revisar = (nombre, ok, detalle = '') => { total++; if (!ok) fallas++; console.log((ok ? '  ok    ' : '  FALLA ') + nombre + (ok || !detalle ? '' : '\n         -> ' + detalle)); };
const hasta = async (expr, ms = 30000) => { for (let i = 0; i < ms / 250; i++) { if (await nav.evaluar(expr)) return true; await esperar(250); } return false; };
const capturar = async (nombre) => {
	if (!process.env.PRUEBA_CAPTURAS) return;
	const c = await nav.cmd('Page.captureScreenshot', { format: 'png' });
	writeFileSync(process.env.PRUEBA_CAPTURAS + '/' + nombre + '.png', Buffer.from(c.data, 'base64'));
};
const abrir = async (ruta) => {
	await nav.cmd('Page.navigate', { url: BASE + '/' + ruta });
	await hasta(`document.readyState === 'complete' && typeof jQuery !== 'undefined'`, 30000);
	await esperar(800);
};
// Período con ventas: los 31 días que terminan en la última venta
const ultima = sql("SELECT COALESCE(max(fecha)::date, current_date)::text FROM venta WHERE COALESCE(mensaje_pedido, '') NOT LIKE 'ANULADA%'");
const desde = sql(`SELECT ('${ultima}'::date - 30)::text`);
try {
	await nav.cmd('Page.enable');
	await nav.cmd('Emulation.setDeviceMetricsOverride', { width: 1400, height: 1000, deviceScaleFactor: 1, mobile: false });
	nav.errores();

	console.log('Ventas > Agrupado:');
	await abrir('CentroVentas');
	revisar('abre con las pestañas Agrupado y Venta por venta', await nav.evaluar(`jQuery('#centroPestanas a').map((i, a) => a.textContent.trim()).get().join('|') === 'Agrupado|Venta por venta'`));
	// v1.127.0: arriba solo Desde, Hasta, Consultar y Filtros; el resto en el panel (cerrado), todo marcado
	revisar('arriba solo Desde, Hasta, Consultar y Filtros; el panel parte cerrado', await nav.evaluar(`jQuery('#cvPanel').prop('hidden') && jQuery('.cv-barra').find('input, select, button').map((i, e) => e.id).get().join('|') === 'cvDesde|cvHasta|cvConsultar|cvBotonFiltros'`));
	await nav.evaluar(`(() => { jQuery('#cvDesde').val('${desde}'); jQuery('#cvHasta').val('${ultima}'); jQuery('#cvBotonFiltros').click(); })()`);
	revisar('Filtros abre el panel con todas las listas marcadas', await nav.evaluar(`!jQuery('#cvPanel').prop('hidden') && jQuery('.cv-multi').length === 6 && jQuery('.cv-multi-items input').length > 0 && jQuery('.cv-multi-items input:not(:checked)').length === 0 && jQuery('#cvFpago .cv-multi-boton').text().trim() === 'Todas'`));
	await capturar('ventas-panel');
	await nav.evaluar(`(() => { jQuery('#cvAgrupar').val('documento'); jQuery('#cvAplicar').click(); })()`);
	revisar('Aplicar consulta y esconde el panel', await nav.evaluar(`jQuery('#cvPanel').prop('hidden') && /Agrupado por <b>Tipo de documento/.test(jQuery('#cvResumenFiltros').html())`));
	await hasta(`/consultado en/.test(jQuery('#cvEstado').text())`);
	const sinInternas = await nav.evaluar(`jQuery('#cvKpis .principal b').text()`);
	await nav.evaluar(`(() => { jQuery('#cvBotonFiltros').click(); jQuery('#cvInternas').prop('checked', true); jQuery('#cvAplicar').click(); })()`);
	await hasta(`jQuery('#cvKpis .principal b').text() !== ${JSON.stringify(sinInternas)} || /consultado en/.test(jQuery('#cvEstado').text())`);
	await hasta(`/consultado en/.test(jQuery('#cvEstado').text()) && jQuery('#cvTabla tbody tr').length > 0 && !jQuery('#cvTabla .dataTables_empty').length`);
	const conInternas = await nav.evaluar(`jQuery('#cvKpis .principal b').text()`);
	revisar('"Incluir documentos internos" suma las ventas internas', conInternas !== sinInternas && conInternas !== '$0', `${sinInternas} -> ${conInternas}`);
	revisar('la tabla tiene filas, total y botones PDF y Excel', await nav.evaluar(`jQuery('#cvTabla tbody tr').length > 0 && jQuery('#cvTabla tfoot').text().includes('$') && jQuery('.buttons-pdf').length === 1 && jQuery('.buttons-excel').length === 1`));
	// Una lista: dejar marcada solo una forma de pago
	await nav.evaluar(`(() => { jQuery('#cvBotonFiltros').click(); jQuery('#cvFpago .cv-multi-boton').click(); })()`);
	revisar('la lista de formas de pago se despliega con casillas', await nav.evaluar(`!jQuery('#cvFpago .cv-multi-lista').prop('hidden') && jQuery('#cvFpago .cv-multi-items input').length > 0`));
	await nav.evaluar(`(() => { jQuery('#cvFpago [data-marcar=0]').click(); })()`);
	revisar('"Quitar todas" la deja en rojo', await nav.evaluar(`jQuery('#cvFpago').hasClass('vacio') && jQuery('#cvFpago .cv-multi-boton').text().trim() === 'Ninguna marcada'`));
	await nav.evaluar(`jQuery('#cvAplicar').click()`);
	revisar('sin ninguna marcada no aplica: avisa y el panel sigue abierto', await nav.evaluar(`!jQuery('#cvPanel').prop('hidden') && /Forma de pago/.test(jQuery('#cvAvisoFiltros').text())`));
	const fpUna = await nav.evaluar(`(() => { const c = jQuery('#cvFpago .cv-multi-items input').first(); c.prop('checked', true).trigger('change'); return c.next('span').text(); })()`);
	revisar('con una marcada el botón dice cuál', await nav.evaluar(`jQuery('#cvFpago').hasClass('parcial') && jQuery('#cvFpago .cv-multi-boton').text().trim() === ${JSON.stringify(fpUna)}`));
	await nav.evaluar(`jQuery('#cvAplicar').click()`);
	revisar('aplicado: panel cerrado, Filtros muestra 2 y el resumen dice la forma de pago', await nav.evaluar(`jQuery('#cvPanel').prop('hidden') && jQuery('#cvNumFiltros').text() === '2' && jQuery('#cvResumenFiltros').text().includes('Forma de pago: ' + ${JSON.stringify(fpUna)})`),
		await nav.evaluar(`jQuery('#cvNumFiltros').text() + ' | ' + jQuery('#cvResumenFiltros').text()`));
	await hasta(`/consultado en/.test(jQuery('#cvEstado').text())`);
	// Cancelar deshace lo cambiado sin consultar
	await nav.evaluar(`(() => { jQuery('#cvBotonFiltros').click(); jQuery('#cvInternas').prop('checked', false); jQuery('#cvCancelar').click(); })()`);
	revisar('Cancelar cierra y deja los filtros como estaban', await nav.evaluar(`jQuery('#cvPanel').prop('hidden') && jQuery('#cvInternas').is(':checked')`));
	// Restablecer vuelve a marcar todo (y quita los "incluir")
	await nav.evaluar(`(() => { jQuery('#cvBotonFiltros').click(); jQuery('#cvRestablecer').click(); })()`);
	revisar('Restablecer marca todas las listas otra vez', await nav.evaluar(`jQuery('.cv-multi-items input:not(:checked)').length === 0 && !jQuery('#cvInternas').is(':checked')`));
	await nav.evaluar(`(() => { jQuery('#cvInternas').prop('checked', true); jQuery('#cvAgrupar').val('dia'); jQuery('#cvAplicar').click(); })()`);
	revisar('aplicado sin filtros: Filtros muestra 1 (internos)', await nav.evaluar(`jQuery('#cvNumFiltros').text() === '1'`));
	// espera a que termine esta consulta ("Consultando…" → "consultado en")
	await hasta(`!/Consultando/.test(jQuery('#cvEstado').text()) && /consultado en/.test(jQuery('#cvEstado').text()) && jQuery('#cvTabla tbody tr').length > 0 && !jQuery('#cvTabla .dataTables_empty').length`);
	await hasta(`!jQuery('#cvPanelGrafico').prop('hidden') || jQuery('#cvTabla tbody tr').length === 1`);
	revisar('Agrupar por día dibuja el gráfico (si hay más de un día)', await nav.evaluar(`jQuery('#cvTabla tbody tr').length === 1 || (!jQuery('#cvPanelGrafico').prop('hidden') && !!Chart.getChart('cvGrafico'))`));
	await capturar('ventas-agrupado');
	await nav.evaluar(`jQuery('#cvTabla tbody tr').first().click()`);
	revisar('clic en una fila abre sus ventas', await hasta(`jQuery('#modalCvGrupo').hasClass('in') && jQuery('#cvGrupoTabla tbody tr[data-venta]').length > 0`, 15000));
	await nav.evaluar(`jQuery('#cvGrupoTabla tbody tr[data-venta]').first().click()`);
	revisar('clic en una venta abre su detalle encima', await hasta(`jQuery('#modalCvVenta').hasClass('in') && jQuery('#cvVentaLineas tbody tr').length > 0 && !/Cargando/.test(jQuery('#cvVentaLineas').text())`, 15000)
		&& await nav.evaluar(`jQuery('#modalCvGrupo').hasClass('in') && Number(jQuery('#modalCvVenta').css('z-index')) > Number(jQuery('#modalCvGrupo').css('z-index'))`));
	revisar('el detalle muestra los pagos', await nav.evaluar(`jQuery('#cvVentaPagos tbody tr').length > 0`));
	await capturar('ventas-detalle');
	await nav.evaluar(`jQuery('#modalCvVenta').modal('hide')`);
	await hasta(`!jQuery('#modalCvVenta').hasClass('in')`, 5000);
	revisar('al cerrar el detalle sigue abierta la lista de ventas', await nav.evaluar(`jQuery('#modalCvGrupo').hasClass('in') && jQuery('body').hasClass('modal-open')`));
	await nav.evaluar(`jQuery('#modalCvGrupo').modal('hide')`);
	await esperar(600);

	console.log('Ventas > Venta por venta:');
	await nav.evaluar(`jQuery('#centroPestanas a[data-pestana=listado]')[0].click()`);
	await hasta(`location.pathname.endsWith('/CentroVentas/listado') && document.readyState === 'complete' && typeof jQuery !== 'undefined' && jQuery('#cvListado').length === 1`);
	await hasta(`/venta/.test(jQuery('#cvListadoTotal').text())`);
	revisar('los filtros pasan de pestaña (período e internos)', await nav.evaluar(`jQuery('#cvDesde').val() === '${desde}' && jQuery('#cvInternas').is(':checked')`));
	revisar('lista las ventas con su total', await nav.evaluar(`jQuery('#cvListado tbody tr').length > 0 && /\\$/.test(jQuery('#cvListadoTotal').text())`), await nav.evaluar(`jQuery('#cvListadoTotal').text()`));
	revisar('el botón Excel lleva los filtros', await nav.evaluar(`jQuery('#cvExcel').attr('href').includes('internas=1') && jQuery('#cvExcel').attr('href').includes('desde=${desde}')`));
	await capturar('ventas-listado');

	console.log('Inventario:');
	await abrir('InsumosPorBodega');
	revisar('Stock: pestañas Stock, Kardex y Movimientos', await nav.evaluar(`jQuery('#centroPestanas a').map((i, a) => a.textContent.trim()).get().join('|') === 'Stock|Kardex|Movimientos'`));
	revisar('el título de la pantalla vieja queda oculto', await nav.evaluar(`jQuery('.content-header:visible').length === 1 && jQuery('.content-header:visible').hasClass('centro-encabezado')`));
	await abrir('InsumosPorBodega/kardex');
	revisar('Kardex abre en su pestaña', await nav.evaluar(`jQuery('#centroPestanas a.activa').data('pestana') === 'kardex'`));
	await abrir('ResumenEntradaBodega');
	revisar('Movimientos: filtro Tipo con entradas, salidas o ambas', await nav.evaluar(`jQuery('#cboTipoMovimiento option').map((i, o) => o.value).get().join('|') === 'todos|entrada|salida'`));
	const mov = sql("SELECT count(*) FILTER (WHERE entrada_a_bodega IS TRUE) || '|' || count(*) FILTER (WHERE entrada_a_bodega IS NOT TRUE) FROM esbodega WHERE fecha_transaccion >= current_date - 365").split('|').map(Number);
	await nav.evaluar(`(() => { const p = jQuery('#date-range-picker').data('daterangepicker'); if (p) { p.setStartDate(moment().subtract(365, 'days')); p.setEndDate(moment()); } jQuery('#ckTodosLosUsuarios, #ckTodasLasBodegas').prop('checked', true).trigger('change'); jQuery('#cboTipoMovimiento').val('todos'); jQuery('#btnFiltrar').click(); })()`);
	await hasta(`jQuery('#tableResumenEntradasBodega tbody tr').length > 0 && !jQuery('.table-loader:visible, #tableLoader:visible').length`, 20000);
	await esperar(1500);
	const tipos = await nav.evaluar(`(() => { const d = jQuery('#tableResumenEntradasBodega').DataTable().rows().data().toArray(); return d.filter(r => r.tipo === 'Entrada').length + '|' + d.filter(r => r.tipo === 'Salida').length; })()`);
	revisar('"Entradas y salidas" trae las dos (como la base)', tipos === mov.join('|') || (mov[0] + mov[1] === 0), `${tipos} vs base ${mov.join('|')}`);
	revisar('el pie separa entradas y salidas', mov[1] === 0 || /Salidas:/.test(await nav.evaluar(`jQuery('#tableResumenEntradasBodega tfoot').text()`)));
	await capturar('inventario-movimientos');

	console.log('Auditoría:');
	await abrir('AuditoriaCaja');
	// El tótem apagado en Configuraciones no tiene pestaña (su pantalla tampoco abre)
	const conTotem = await nav.evaluar(`jQuery('#centroPestanas a[data-pestana=totem]').length === 1`);
	console.log('  (tótem ' + (conTotem ? 'encendido' : 'apagado: sin su pestaña') + ')');
	for (const [ruta, clave] of [['AuditoriaCaja', 'caja'], ['AnulacionVentas', 'anulaciones'], ['ResumenAnulaciones', 'mesas'], ['AuditoriaTotem', 'totem']]) {
		if (clave === 'totem' && !conTotem) continue;
		await abrir(ruta);
		revisar(`${ruta} abre en la pestaña "${clave}"`, await nav.evaluar(`jQuery('#centroPestanas a.activa').data('pestana') === '${clave}' || (jQuery('.centro-encabezado h1').text().includes('Auditoría') && jQuery('#centroPestanas').length === 0)`));
	}
	await capturar('auditoria');

	console.log('Menú Consultas:');
	await abrir('Dashboard');
	const menu = await nav.evaluar(`jQuery('a.dropdown-toggle').filter((i, a) => a.textContent.trim() === 'Consultas').parent().find('ul a').map((i, a) => a.textContent.trim()).get().join('|')`);
	revisar('tiene Ventas, Cierres, Facturación, Inventario, Compras, Auditoría y Clientes', menu === 'Ventas|Cierres de Caja|Facturación|Inventario|Resumen De Compras|Auditoría|Listado De Clientes', menu);
	const errores = nav.errores();
	revisar('sin errores de JavaScript', !errores.length, errores.slice(0, 3).join(' | '));
} catch (e) {
	revisar('sin errores', false, e.message);
} finally {
	await nav.cerrar();
}
console.log(fallas ? `FALLAS: ${fallas} de ${total} pruebas de los centros de Consultas (navegador)` : `OK: ${total} pruebas de los centros de Consultas en el navegador sin fallas`);
process.exit(fallas ? 1 : 0);
