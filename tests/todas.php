<?php
/**
 * Corre todas las pruebas automáticas de una vez (v1.27.0).
 *
 *   php tests/todas.php                                         (web en http://localhost:8001/index.php)
 *   php tests/todas.php http://localhost:8002/index.php COPIA   (también las que graban ventas: SOLO con una copia de la base)
 *   PRUEBA_SOLO=kardex_test.php,decimales_test.mjs php tests/todas.php ...   (solo esas pruebas)
 *
 * Termina con 0 si todas pasaron y 1 si alguna falló.
 */
$base = $argv[1] ?? 'http://localhost:8001/index.php';
$copia = ($argv[2] ?? '') === 'COPIA';
$pruebas = array(
	'totales_test.php' => array(),                       // cálculo de totales (no necesita la web)
	'cierre_explicacion_test.php' => array(),            // v1.124.0: "¿Por qué la diferencia?" del cierre (no necesita la web)
	'registros_limpieza_test.php' => array(),            // v1.80.1: el registro se borra a los 30 días y tiene tope por día (no necesita la web)
	'conexion_sucursal_test.php' => array(),             // v1.96.0: mismo RUT con una base por sucursal: nombre en el diccionario y Cambiar empresa (no necesita la web)
	'humo_test.php' => array($base),                     // todas las pantallas y consultas sin errores
	'consultas_sesion_test.php' => array($base),         // consultas con "?" y sesión vencida
	'caja_js_test.php' => array($base),                  // la Caja dividida completa y el JavaScript de cada pantalla
	'respaldo_test.php' => array($base),                 // respaldos de la base y fotos en webp
	'cierre_pdf_test.php' => array($base),               // v1.62.0: PDF y ticket del cierre de caja detallados (solo lee)
	'insumos_produccion_test.php' => array($base),       // v1.63.0: módulo Producción, insumos con receta de producción (solo lee)
	'navegador_test.mjs' => array($base),                // cada pantalla abre en un navegador sin errores de JavaScript (Node + Chrome)
	'tema_claro_test.mjs' => array($base),               // v1.52.1: modo claro por defecto aunque el dispositivo esté en oscuro (Node + Chrome)
);
if ($copia) {
	$pruebas['venta_caja_test.php'] = array($base, 'COPIA');   // abrir, cobrar, anular y cerrar (graba)
	$pruebas['registros_test.php'] = array($base);   // v1.80.0: Configuraciones > Registros y empresa/usuario/ruta en cada error (PRUEBA_PSQL)
	$pruebas['stock_bajo_test.php'] = array($base, 'COPIA');   // aviso de stock bajo de la Caja (crea un insumo)
	$pruebas['doble_comanda_test.php'] = array($base, 'COPIA');   // un producto en dos impresoras y el agregado en la suya
	$pruebas['privilegios_test.php'] = array($base, 'COPIA');   // lo nuevo con un rol que no es gerencia (ver el archivo)
	$pruebas['agregados_mesa_test.php'] = array($base, 'COPIA');   // v1.30.3: máximo de agregados, agregados unidos en la mesa, descuento 0
	$pruebas['promo_sushi_opciones_test.php'] = array($base, 'COPIA');   // v1.32.0: promos de sushi: varios a la vez, salsas, máximos, precio por envoltorio, fija
	$pruebas['anular_varias_test.php'] = array($base, 'COPIA');
	$pruebas['recetas_unidades_test.php'] = array($base, 'COPIA');   // v1.34.0: kilos y gramos en insumos, recetas y producción   // v1.33.0: anular todas las ventas en espera y varias mesas a la vez
	$pruebas['agregados_extras_categorias_test.php'] = array($base, 'COPIA');   // v1.35.0: agregados extra con costo y categorías de agregados
	$pruebas['promos_test.php'] = array($base, 'COPIA');   // v1.36.0: promos normales (Carta > Promos)
	$pruebas['receta_produccion_test.php'] = array($base, 'COPIA');   // v1.37.0: receta de producción completa, costos y producción
	$pruebas['unidades_volumen_test.php'] = array($base, 'COPIA');   // v1.37.16: litros y mililitros en insumos, recetas y producción
	$pruebas['tablas_union_test.php'] = array($base, 'COPIA');   // v1.41.0: tablas de agregados varios y promos (revisa la base con PRUEBA_PSQL)
	$pruebas['stock_comanda_test.php'] = array($base, 'COPIA');   // v1.52.0: insumos al enviar la comanda o al cobrar (revisa la base con PRUEBA_PSQL)
	$pruebas['inventario_cierre_test.php'] = array($base, 'COPIA');   // v1.56.2: inventario de insumos al cierre de turno (revisa la base con PRUEBA_PSQL)
	$pruebas['kardex_test.php'] = array($base, 'COPIA');   // v1.58.5: Kardex de insumos, cada origen y saldos que cuadran (revisa la base con PRUEBA_PSQL)
	$pruebas['venta_directa_pedido_test.php'] = array($base, 'COPIA');   // v1.59.0: la venta directa deja su pedido (cotización) como una mesa (revisa la base con PRUEBA_PSQL)
	$pruebas['comanda_dibujada_test.php'] = array($base, 'COPIA');   // v1.60.0: comandas en texto con letra dibujada (servicio de impresión 3.0)
	$pruebas['cierre_mesas_test.php'] = array($base, 'COPIA');   // v1.57.0: no cerrar la caja con mesas abiertas (revisa la base con PRUEBA_PSQL)
	$pruebas['mayusculas_test.php'] = array($base, 'COPIA');   // v1.89.0: los mantenedores guardan en mayúsculas, menos correos, claves y códigos (PRUEBA_PSQL)
	$pruebas['mesas_sin_recinto_test.php'] = array($base, 'COPIA');   // v1.61.2: mesas sin recinto no salen en la Caja (salvo con pedido)
	$pruebas['mesa_bloqueada_test.php'] = array($base, 'COPIA');   // v1.71.1: mesa bloqueada con pedido: Liberar quita el bloqueo y conserva el pedido
	$pruebas['menu_id_menu_test.php'] = array($base, 'COPIA');   // v1.61.8: id_menu del menú como el POS (línea principal) y migración
	if (getenv('PRUEBA_PSQL')) $pruebas['compras_neto_test.php'] = array($base, 'COPIA');   // v1.119.0: compras con valores netos o con IVA (PRUEBA_PSQL)
	if (getenv('PRUEBA_PSQL')) $pruebas['subrecetas_vinculadas_test.php'] = array($base, 'COPIA');   // v1.104.0: subreceta en una línea que actualiza sus recetas (PRUEBA_PSQL)
	// Las pruebas de sucursales (una base y dos bases, con intranet ficticia) van aparte: bash tests/bateria_copia.sh --sucursales
	if (getenv('PRUEBA_PSQL')) $pruebas['correcciones_v164_test.php'] = array($base, 'COPIA');   // v1.64.0: inventario sin negativos, coma decimal, impuestos y maestros
	if (getenv('PRUEBA_PSQL')) $pruebas['totem_monitor_v165_test.php'] = array($base, 'COPIA');   // v1.65.0: casillas del tótem y del monitor; consultas de costos con privilegios
	if (getenv('PRUEBA_PSQL')) $pruebas['usuario_datamaule_test.php'] = array($base, 'COPIA');   // v1.65.2: solo DATAMAULE toca el usuario DATAMAULE
	if (getenv('PRUEBA_PSQL')) $pruebas['garzones_test.php'] = array($base, 'COPIA');   // v1.77.0: equipo de garzones: PIN, mesas, pedidos y precuenta sin cobrar
	if (getenv('PRUEBA_PSQL')) $pruebas['configuraciones_grabar_test.php'] = array($base, 'COPIA');   // v1.79.1: base que rechaza un campo al grabar Configuraciones
	if (getenv('PRUEBA_PSQL')) $pruebas['creditos_test.php'] = array($base, 'COPIA');   // v1.66.17 y v1.67.0: créditos de clientes: tope, pago, anulación de ventas y de pagos, devolución, plazo y un mes completo sin diferencias
	// v1.65.4: necesita la web levantada con MIPDV_SMTP_HOST=127.0.0.1 MIPDV_SMTP_PORT=2526 (ver el comentario de correo_test.php)
	if (getenv('PRUEBA_PSQL') && getenv('PRUEBA_CORREO')) $pruebas['correo_test.php'] = array($base, 'COPIA');
	// v1.55.0: envío directo a Mercado Pago / TUU, con el simulador (ver el comentario de pago_directo_test.php)
	if (getenv('PRUEBA_SIMULADOR') && getenv('PRUEBA_PSQL')) $pruebas['pago_directo_test.php'] = array($base, 'COPIA');
	if (getenv('PRUEBA_COMBOS')) $pruebas['combos_tamanos_test.php'] = array($base, 'COPIA');   // necesita la carta de la pizzería de prueba
	$pruebas['precuenta_app_test.php'] = array($base, 'COPIA');
	$pruebas['comandas_app_servidor_test.php'] = array($base, 'COPIA');
	$pruebas['propinas_caja_test.php'] = array($base, 'COPIA');   // v1.85.0: propinas con tarjeta pagadas desde la caja o aparte (PRUEBA_PSQL)
	$pruebas['sesion_unica_test.php'] = array($base, 'COPIA');   // v1.84.0: un usuario en un solo equipo (PRUEBA_PSQL)
	$pruebas['mesa_venta_directa_test.php'] = array($base, 'COPIA');   // v1.81.5: la venta directa exige la mesa de venta directa; comprobante al anular (PRUEBA_PSQL)   // v1.81.3: comandas y precuentas de la app impresas por el servidor con la caja abierta (PRUEBA_PSQL, PRUEBA_SRV, PRUEBA_BD)   // v1.81.1: precuentas de la app antigua (API2) impresas por la Caja web (PRUEBA_PSQL)
	$pruebas['api_movil_test.php'] = array($base, 'COPIA');   // 10-12-2026: API de la app DataResto (token, sesión web, impresión Bluetooth / agente)
	if (is_file(__DIR__ . '/cocina_reservas_test.php')) $pruebas['cocina_reservas_test.php'] = array($base, 'COPIA');   // pantalla de cocina y reservas (rama de prueba)
	if (getenv('PRUEBA_PSQL')) $pruebas['decimales_test.mjs'] = array($base, 'COPIA');   // v1.98.0: ninguna pantalla muestra más de 3 decimales (al final: carga un insumo ficticio)
	if (getenv('PRUEBA_PSQL')) $pruebas['stock_bajo_navegador.mjs'] = array($base, 'COPIA');   // v1.102.0: aviso de stock bajo de la Caja en una línea y con detalle ordenado
	if (getenv('PRUEBA_PSQL')) $pruebas['caja_quitar_uno_navegador.mjs'] = array($base, 'COPIA');   // v1.106.0: «−» en la tarjeta de Productos para quitar uno
	if (getenv('PRUEBA_PSQL')) $pruebas['compras_neto_navegador.mjs'] = array($base, 'COPIA');   // v1.119.0: Compras con Netos: etiquetas, grilla y pie (no graba)
	if (getenv('PRUEBA_PSQL')) $pruebas['stock_filtro_navegador.mjs'] = array($base, 'COPIA');   // v1.120.0: Stock de Insumos: Todos, Solo con stock y Solo negativos
	if (getenv('PRUEBA_PSQL')) $pruebas['ingreso_mercaderia_test.php'] = array($base, 'COPIA');   // v1.122.0: Caja > Mercadería: graba, sube stock, comprobante y Configuraciones (sube stock)
	if (getenv('PRUEBA_PSQL')) $pruebas['cierre_secciones_test.php'] = array($base, 'COPIA');   // v1.124.0: ventas por documento / familia y explicación de la diferencia, opcionales (cambia Configuraciones)
	if (getenv('PRUEBA_PSQL')) $pruebas['centro_ventas_test.php'] = array($base, 'COPIA');   // v1.126.0: Consultas > Ventas (cifras, filtros, permisos)
	if (getenv('PRUEBA_PSQL')) $pruebas['centro_ventas_tiempos_test.php'] = array($base, 'COPIA');   // v1.126.0: un año en pocos segundos (con --base de una base grande)
	if (getenv('PRUEBA_PSQL')) $pruebas['centros_navegador.mjs'] = array($base, 'COPIA');   // v1.126.0: Ventas, Inventario y Auditoría en el navegador
	if (getenv('PRUEBA_PSQL')) $pruebas['fpago_consolidado_test.php'] = array($base, 'COPIA');   // v1.125.0: Formas de pago > Es consolidado en caja (vende con tarjeta)
	if (getenv('PRUEBA_PSQL')) $pruebas['fpago_consolidado_navegador.mjs'] = array($base, 'COPIA');   // v1.125.0: recuadros del Cierre según Es consolidado en caja
	if (getenv('PRUEBA_PSQL')) $pruebas['ingreso_mercaderia_navegador.mjs'] = array($base, 'COPIA');   // v1.122.0: Caja > Mercadería como el cajero (buscar, Enter, 1.500 / 1,5, grabar, comprobante)
	if (getenv('PRUEBA_PSQL')) $pruebas['cierre_reimprimir_navegador.mjs'] = array($base, 'COPIA');   // v1.121.0: aviso de qué contar al cerrar y PDF/Ticket en Cierres de caja (abre y cierra una caja)
	if (getenv('PRUEBA_PSQL')) $pruebas['subrecetas_navegador.mjs'] = array($base, 'COPIA');   // v1.104.0: subreceta vinculada en una línea (Subrecetas y Recetas)
}

// v1.98.0: PRUEBA_SOLO="kardex_test.php,decimales_test.mjs" corre solo esas (bash tests/bateria_copia.sh --solo ...)
if (getenv('PRUEBA_SOLO')) {
	$solo = array_map('trim', explode(',', getenv('PRUEBA_SOLO')));
	$pruebas = array_intersect_key($pruebas, array_flip($solo));
	if (!$pruebas) { echo 'PRUEBA_SOLO no coincide con ninguna prueba de la lista: ' . getenv('PRUEBA_SOLO') . "\n"; exit(1); }
}

$php = escapeshellarg(PHP_BINARY);
$fallaron = array();
foreach ($pruebas as $archivo => $args) {
	if (!is_file(__DIR__ . '/' . $archivo)) continue;
	echo "\n=== $archivo ===\n";
	// v1.65.4: las pruebas que necesitan una mesa libre: antes, si no queda ninguna, se liberan (tests/liberar_mesas.php)
	// 15-12-2026: antes de toda prueba que busca una mesa libre (no solo tres), para que el orden de la batería no las haga fallar
	if ($copia && substr($archivo, -4) === '.php' && preg_match('/mesa libre/i', (string)file_get_contents(__DIR__ . '/' . $archivo))) {
		passthru($php . ' ' . escapeshellarg(__DIR__ . '/liberar_mesas.php') . ' ' . escapeshellarg($base) . ' COPIA');
	}
	$programa = substr($archivo, -4) === '.mjs' ? 'node' : $php;   // las pruebas .mjs corren con Node.js
	passthru($programa . ' ' . escapeshellarg(__DIR__ . '/' . $archivo) . ' ' . implode(' ', array_map('escapeshellarg', $args)), $cod);
	if ($cod !== 0) $fallaron[] = $archivo;
}
echo "\n";
if (!$copia) echo "(No corrí venta_caja_test.php ni stock_bajo_test.php: graban datos. Úsala con una copia: php tests/todas.php <url de la copia> COPIA)\n";
if ($fallaron) { echo 'FALLARON: ' . implode(', ', $fallaron) . "\n"; exit(1); }
echo "TODAS LAS PRUEBAS PASARON\n";
exit(0);
