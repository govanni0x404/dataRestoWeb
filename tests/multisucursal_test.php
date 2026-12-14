<?php
/**
 * Multisucursal (05-12-2026): lo que cada sucursal ve y descuenta. GRABA: usar SOLO con una copia de la base.
 *
 *   php tests/multisucursal_test.php http://localhost:8002/index.php COPIA [id_producto] [id_proveedor] [stock_al_pedir]
 *
 *   id_producto: uno con receta y destino de impresión (por defecto 44); id_proveedor: para probar compras (sin él se saltan);
 *   stock_al_pedir: la base tiene marcado "descontar al enviar la comanda" y la caja de S2 una bodega (prueba la decisión 2)
 *
 * La base de prueba necesita DOS sucursales vigentes de la intranet en empresa_sucursal (las trae la intranet) y una caja de
 * Control de cajas vigente en cada una, además de mesas, cajeros, un insumo y un producto con receta: en una copia todo eso
 * se carga con tests/multisucursal_datos.sql (ahí están los comandos para armar la copia y correr esta prueba). Con una sola sucursal
 * la prueba revisa que todo siga como antes (sin pestaña ni filtros) y termina.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba graba datos: úsala con una copia de la base y el argumento COPIA\n"; exit(1); }

entrar(1);   // gerencia

list($c, $b) = pedir(BASE . '/SucursalTrabajo/actual');
$est = json($b);
revisar('SucursalTrabajo/actual responde', $c === 200 && isset($est['multisucursal']), "$c $b");
if (empty($est['multisucursal'])) {
	list($c, $b) = pedir(BASE . '/Configuraciones');
	revisar('una sucursal: sin pestaña Sucursales', $c === 200 && strpos($b, "openTab(event, 'sucursales')") === false);
	terminar('multisucursal (base de una sola sucursal)');
}
$ids = array_column($est['sucursales'], 'id');
revisar('dos sucursales o más', count($ids) >= 2, json_encode($est['sucursales']));
list($S1, $S2) = $ids;
revisar('gerencia puede elegir sucursal', !empty($est['puede_elegir']));

// ---------------- F1: sucursal de trabajo y configuración ----------------
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => $S2));
$j = json($b);
// Con la caja abierta manda la sucursal de la caja; si no, la elegida
revisar('elegir la sucursal 2', $c === 200 && ($j['origen'] === 'caja' ? $j['id_sucursal'] === $est['id_sucursal'] : ($j['id_sucursal'] === $S2 && $j['origen'] === 'elegida')), "$c $b");
pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => 0));
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => 123456789));
revisar('una sucursal ajena se rechaza', $c === 400, "$c $b");
list($c, $html) = pedir(BASE . '/Configuraciones');
revisar('pestaña Sucursales visible', $c === 200 && strpos($html, "openTab(event, 'sucursales')") !== false);
// v1.95.0: la sucursal se elige en la ventana Cambiar empresa (lista Sucursal); ya no hay opción Sucursal en el menú
revisar('menú con la ventana de empresa y sucursal', strpos($html, 'id="modalCambioClienteSucursal"') !== false && strpos($html, 'id="ceSelSucursal"') !== false
	&& strpos($html, 'id="modalSucursalTrabajo"') === false && strpos($html, 'id="restoOpcionSucursal"') === false);

list($c, $b) = pedir(BASE . '/Configuraciones/multisucursal');
$d = json($b);
revisar('Configuraciones/multisucursal', $c === 200 && !empty($d['disponible']) && count($d['sucursales']) >= 2, "$c $b");
$bodegas = array_column($d['bodegas'], 'id');
$recintos = $d['recintos'];


// Un cajero (no administrador) que abre caja en la sucursal 2: su sucursal de trabajo es la de su caja
function como($idUsuario) { entrar($idUsuario); }
function abrirCajaEn($idSucursal)
{
	list(, $b) = pedir(BASE . '/Caja/estado');
	$e = json($b);
	if (!empty($e['caja'])) return true;
	list(, $b) = pedir(BASE . '/Caja/cajasParaAbrir?id_sucursal=' . (int)$idSucursal);
	$ap = json($b);
	$control = (int)($ap['cajas_control'][0]['id'] ?? $ap['cajas_control'][0]['id_control_caja'] ?? 0);
	list($c, $b) = pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
	return $c === 200;
}
function sectores()
{
	list($c, $b) = pedir(BASE . '/Caja/mesas');
	$m = json($b);
	return array(array_column($m['sectores'] ?? array(), 'id'), $m['mesas'] ?? array(), $c, $b);
}
function post($metodo, $datos) { list($c, $b) = pedir(BASE . '/Configuraciones/' . $metodo, $datos); return array($c, json($b), $b); }

// ---------------- F2: recintos y mesas ----------------
echo "Recintos y mesas por sucursal:\n";
$porNombre = array();
foreach ($recintos as $r) $porNombre[$r['id']] = $r;
$rIds = array_column(array_filter($recintos, function ($r) { return $r['vigente'] && $r['mesas'] > 0; }), 'id');
revisar('hay tres recintos con mesas para probar', count($rIds) >= 3, json_encode($recintos));
list($R1, $R2, $R3) = $rIds;
foreach (array(array($R1, $S1), array($R2, 0), array($R3, $S2)) as $par) {
	list($c, $j, $b) = post('recintoSucursal', array('id_recinto' => $par[0], 'id_sucursal' => $par[1]));
	revisar("recinto {$par[0]} => sucursal {$par[1]}", $c === 200, "$c $b");
}
list($c, , $b) = post('recintoSucursal', array('id_recinto' => $R1, 'id_sucursal' => 999999));
revisar('un recinto a una sucursal ajena se rechaza', $c === 400, "$c $b");

// v1.95.1: gerencia trabaja con su caja abierta en S1 (si no la tiene, se abre aquí)
revisar('gerencia tiene su caja abierta en S1', abrirCajaEn($S1));
list($sec1, $mesas1, $c, $b) = sectores();
revisar('gerencia (caja en S1): ve S1 y los sin sucursal', $c === 200 && in_array($R1, $sec1) && in_array($R2, $sec1) && !in_array($R3, $sec1), "$c " . json_encode($sec1));

como(4);   // cajero
revisar('el cajero abre caja en la sucursal 2', abrirCajaEn($S2));
list($c, $b) = pedir(BASE . '/SucursalTrabajo/actual');
$j = json($b);
revisar('su sucursal de trabajo es la de su caja', ($j['id_sucursal'] ?? 0) === $S2 && ($j['origen'] ?? '') === 'caja', $b);
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => $S1));
revisar('un cajero no puede elegir otra sucursal', $c === 403, "$c $b");
list($sec2, $mesas2, $c, $b) = sectores();
revisar('cajero (caja en S2): ve S2 y los sin sucursal', in_array($R3, $sec2) && in_array($R2, $sec2) && !in_array($R1, $sec2), json_encode($sec2));
$mesaDeS1 = 0;
foreach ($mesas1 as $m) if ($m['id_recinto'] === $R1) { $mesaDeS1 = $m['id_mesa']; break; }
list($c, $b) = pedir(BASE . '/Caja/detalleMesa?id_mesa=' . $mesaDeS1);
revisar('una mesa de la otra sucursal se rechaza', $c === 409, "$c $b");

como(1);
list($c, , $b) = post('numerarMesas', array());
revisar('numerar con un recinto sin sucursal se rechaza', $c === 409, "$c $b");
post('recintoSucursal', array('id_recinto' => $R2, 'id_sucursal' => $S1));
list($c, $d, $b) = post('numerarMesas', array());
revisar('numerar las mesas desde 1 en cada sucursal', $c === 200 && !empty($d['numeradas']), "$c $b");
como(4);
list($sec2, $mesas2) = sectores();
$primera = $mesas2 ? $mesas2[0] : array();
revisar('en S2 la primera mesa se llama "... 1"', $primera && preg_match('/(?<!\d)1$/', $primera['nombre_tipo']), json_encode($primera));

// ---------------- F3: ventas en espera por sucursal ----------------
echo "Ventas en espera:\n";
function cuerpoJson($url, $datos)
{
	$ch = curl_init(BASE . $url);
	curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $GLOBALS['__cookies'], CURLOPT_COOKIEFILE => $GLOBALS['__cookies'],
		CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($datos), CURLOPT_TIMEOUT => 60,
		CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $GLOBALS['__token'])));
	$b = (string)curl_exec($ch);
	$c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return array($c, json($b), $b);
}
$PROD = (int)($argv[3] ?? 44);   // un producto con receta y destino de impresión (CHORRILLANA MEDIANA en la base de prueba)
como(4);
$nombreEspera = 'PRUEBA SUCURSAL ' . substr(md5(uniqid('', true)), 0, 6);
list($c, $j, $b) = cuerpoJson('/Caja/ponerEnEspera', array('uid' => bin2hex(random_bytes(12)), 'nombre' => $nombreEspera,
	'lineas' => array(array('id_producto' => $PROD, 'cantidad' => 1, 'nombre' => 'X')), 'total' => 1));
revisar('el cajero de S2 deja una venta en espera', $c === 200, "$c $b");
list($c, $b) = pedir(BASE . '/Caja/esperas');
revisar('S2 ve su espera', strpos($b, $nombreEspera) !== false);
como(1);
list($c, $b) = pedir(BASE . '/Caja/esperas');
revisar('S1 no ve la espera de S2', $c === 200 && strpos($b, $nombreEspera) === false, "$c");

// ---------------- F4: bodegas y stock ----------------
echo "Bodegas y stock:\n";
list($c, $b) = pedir(BASE . '/Bodegas/grabarNuevaBodega', array('prod' => array('id_bodega' => 0, 'nombre_bodega' => 'BODEGA NORTE PRUEBA')));
list($c, $d, $b) = post('multisucursal', array());
list($c, $b) = pedir(BASE . '/Configuraciones/multisucursal');
$d = json($b);
$B1 = 0; $BN = 0;
foreach ($d['bodegas'] as $x) { if ($x['nombre'] === 'BODEGA NORTE PRUEBA') $BN = $x['id']; elseif (!$B1) $B1 = $x['id']; }
revisar('hay una bodega nueva para S2', $BN > 0 && $B1 > 0, json_encode($d['bodegas']));
list($c, , $b) = post('bodegaSucursal', array('id_bodega' => $B1, 'id_sucursal' => $S1));
revisar("bodega $B1 => S1", $c === 200, "$c $b");
list($c, , $b) = post('bodegaSucursal', array('id_bodega' => $BN, 'id_sucursal' => $S2));
revisar("bodega $BN => S2", $c === 200, "$c $b");
list($c, , $b) = post('guardarMultisucursal', array('id_sucursal' => $S2, 'campo' => 'id_bodega_venta', 'valor' => $B1));
revisar('una bodega de S1 no puede ser la de venta de S2', $c === 400, "$c $b");
foreach (array('id_bodega_venta', 'id_bodega_compra') as $campo) {
	list($c, , $b) = post('guardarMultisucursal', array('id_sucursal' => $S2, 'campo' => $campo, 'valor' => $BN));
	revisar("S2: $campo = bodega norte", $c === 200, "$c $b");
}
list($c, , $b) = post('bodegaSucursal', array('id_bodega' => $BN, 'id_sucursal' => $S1));
revisar('no se mueve a S1 una bodega elegida en la configuración de S2', $c === 409, "$c $b");

como(4);
list($c, $b) = pedir(BASE . '/Productos/ListadoDeBodega', array('sucursal' => 1));
$ids = array_map('intval', array_column(json($b), 'id_bodega'));
revisar('S2 ve su bodega y no la de S1', in_array($BN, $ids, true) && !in_array($B1, $ids, true), $b);
list(, $b) = pedir(BASE . '/Caja/catalogo?id_lprecio=1');
$cat = json($b);
$efectivo = null; $doc = null;
foreach ($cat['formas_pago'] ?? array() as $f) if (!empty($f['efectivo'])) { $efectivo = $f; break; }
foreach ($cat['documentos'] ?? array() as $x) if (empty($x['electronico']) && empty($x['requiere_cliente']) && !empty($x['habilitado'])) { $doc = $x; break; }
$precio = 0;
foreach ($cat['productos'] ?? array() as $p) if ((int)$p['id_producto'] === $PROD) $precio = (int)$p['precio'];
revisar('el catálogo tiene el producto de prueba', $precio > 0 && $efectivo && $doc);
$venta = array('id_mesa' => 0, 'parcial' => null, 'id_tdocumento' => (int)$doc['id_tdocumento'], 'id_lprecio' => 1, 'id_cliente' => 0,
	'descuento' => 0, 'propina' => 0, 'observacion' => 'PRUEBA MULTISUCURSAL', 'retira' => '', 'delivery' => null, 'id_delivery' => 0, 'factura' => null,
	'detalle' => array(array('id_producto' => $PROD, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'notas_agregados' => new stdClass(), 'menu' => array(), 'sushi' => null)),
	'pagos' => array(array('id_fpago' => (int)$efectivo['id_fpago'], 'monto' => $precio)), 'token' => bin2hex(random_bytes(16)));
list($c, $r, $b) = cuerpoJson('/Caja/vender', $venta);
$GLOBALS['venta_s2'] = (int)($r['id_venta'] ?? 0);
revisar('S2 vende un producto cuya bodega es de S1', $c === 200 && $GLOBALS['venta_s2'] > 0, "$c " . substr($b, 0, 300));
echo "  (id_venta S2: {$GLOBALS['venta_s2']}, bodega norte: $BN, bodega S1: $B1)\n";

// ---------------- F6: impresoras por sucursal ----------------
echo "Impresión:\n";
como(1);
list($c, , $b) = post('impresoraSucursal', array('id_dimpresion' => 1, 'id_sucursal' => $S2, 'ruta' => 'COCINA_NORTE', 'ip' => '', 'puerto' => 0, 'sale_en' => 'papel'));
revisar('COCINA en S2: otra impresora y en papel', $c === 200, "$c $b");
como(4);
list($c, $r, $b) = cuerpoJson('/Caja/vender', array_replace($venta, array('token' => bin2hex(random_bytes(16)))));
$comanda = $r['comanda_id'] ?? ($r['comanda']['id'] ?? '');
if ($comanda !== '') {
	list($c, $b) = pedir(BASE . '/Caja/comandaLocal', array('comanda_id' => $comanda));
	$j = json($b);
	$rutas = array_map(function ($x) { return $x['destino']['ruta_windows'] ?? ''; }, $j['comandas'] ?? array());
	revisar('la comanda de S2 sale en la impresora de S2', in_array('COCINA_NORTE', $rutas, true), "$c $b");
} else {
	revisar('la venta devuelve la comanda', false, substr($b, 0, 300));
}

// ---------------- F5: compras y traspasos ----------------
echo "Compras y traspasos:\n";
como(1);
$idProv = (int)($argv[4] ?? 0);
list($c, $html) = pedir(BASE . '/Compras');
revisar('Compras muestra la bodega de la compra', $c === 200 && strpos($html, 'cboBodegaCompra') !== false);
list(, $b) = pedir(BASE . '/Compras/ListadoTipoDeDocumento');
$idDocCompra = (int)(json($b)[0]['id_tdocumento'] ?? 0);
if ($idProv > 0 && $idDocCompra > 0) {
	$compra = function ($bodega, $folio) use ($idProv, $idDocCompra) {
		return pedir(BASE . '/Compras/grabarCompraCompleta', array(
			'compra' => array('id_proveedor' => $idProv, 'id_tdocumento' => $idDocCompra, 'numero_documento' => $folio, 'fecha' => date('Y-m-d'), 'id_bodega' => $bodega),
			'detalle' => array(array('id_insumo' => 9, 'cantidad' => '100', 'bruto_unitario' => '1000', 'bruto_total' => '100000'))));
	};
	list($c, $b) = $compra($BN, (string)mt_rand(100000, 999999));
	revisar('S1 no compra a una bodega de S2', $c === 400 && strpos($b, 'otra sucursal') !== false, "$c $b");
	list($c, $b) = $compra(0, (string)mt_rand(100000, 999999));
	revisar('S1 compra a su bodega por defecto', $c === 200 && empty(json($b)['error']), "$c $b");
	$GLOBALS['folio_ok'] = true;
}
list($c, $b) = pedir(BASE . '/TraspasoBodega/datos');
$t = json($b);
$origenes = array_column($t['origen'] ?? array(), 'id');
revisar('traspasos: S1 puede sacar de su bodega y no de la de S2', in_array($B1, $origenes) && !in_array($BN, $origenes), $b);
list($c, $b) = pedir(BASE . '/TraspasoBodega/grabar', array('origen' => $BN, 'destino' => $B1, 'lineas' => array(array('id_insumo' => 9, 'cantidad' => '1'))));
revisar('no se saca de una bodega de otra sucursal', $c === 400, "$c $b");
list($c, $b) = pedir(BASE . '/TraspasoBodega/grabar', array('origen' => $B1, 'destino' => $BN, 'lineas' => array(array('id_insumo' => 9, 'cantidad' => '99999'))));
revisar('no se traspasa más de lo que hay', $c === 409, "$c $b");
if (!empty($GLOBALS['folio_ok'])) {
	// La compra dejó 100 de CARNE CHURRASCO (insumo 9) en la bodega de S1: se traspasan 5 a la de S2
	list($c, $b) = pedir(BASE . '/TraspasoBodega/grabar', array('origen' => $B1, 'destino' => $BN, 'observacion' => 'PRUEBA', 'lineas' => array(array('id_insumo' => 9, 'cantidad' => '5'))));
	revisar('traspaso de 5 de la bodega de S1 a la de S2', $c === 200, "$c " . substr($b, 0, 200));
}

// ---------------- F7: reportes ----------------
echo "Reportes:\n";
$hoy = date('Y-m-d');
$totales = array();
foreach (array($S1, $S2, -1) as $s) {
	pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => $s));
	list($c, $b) = pedir(BASE . '/ConsolidadoVentas/MontoTotalventas', array('desde' => $hoy, 'hasta' => $hoy));
	$totales[$s] = $b;
}
pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => 0));
$monto = function ($b) { $j = json($b); return (int)round((float)($j[0]['monto_total_ventas'] ?? -1)); };
echo "  ventas de hoy: S1 " . $monto($totales[$S1]) . ", S2 " . $monto($totales[$S2]) . ", todas " . $monto($totales[-1]) . "\n";
revisar('Consolidado de ventas: S2 tiene sus ventas de la prueba', $monto($totales[$S2]) > 0);
revisar('Consolidado de ventas: S1 + S2 = Todas', $monto($totales[$S1]) + $monto($totales[$S2]) === $monto($totales[-1]));

list($c, $d, $b) = post('recintosPorUso', array());
revisar('asignar recintos según sus pedidos (decisión 1) responde', $c === 200 && isset($d['asignados']), "$c " . substr($b, 0, 200));

// ---------------- F8: usuarios por sucursal (decisión 4) y permiso "Ver todas las sucursales" (decisión 7) ----------------
echo "Usuarios por sucursal:\n";
como(1);
list($c, $d, $b) = post('multisucursal', array());
revisar('la pestaña trae los usuarios', $c === 200 && !empty($d['usuarios']), "$c " . substr($b, 0, 200));
list($c, , $b) = post('usuarioSucursal', array('id_usuario' => 3, 'id_sucursal' => $S2, 'asignar' => 1));
revisar('usuario 3: solo S2', $c === 200, "$c $b");
foreach (array($S1, $S2) as $s) post('usuarioSucursal', array('id_usuario' => 5, 'id_sucursal' => $s, 'asignar' => 1));
como(3);
list($c, $b) = pedir(BASE . '/SucursalTrabajo/actual');
$j = json($b);
revisar('usuario 3 trabaja en S2 (la suya) y no elige', ($j['id_sucursal'] ?? 0) === $S2 && empty($j['puede_elegir']), $b);
list($c, $b) = pedir(BASE . '/Caja/cajasParaAbrir?id_sucursal=' . $S1);
$ap = json($b);
$sucApertura = array();
foreach ($ap['empresas'] ?? array() as $e) foreach ($e['sucursales'] as $x) $sucApertura[] = $x['id'];
revisar('al abrir caja, usuario 3 solo ve S2', $sucApertura === array($S2), $b);
como(5);
list($c, $b) = pedir(BASE . '/SucursalTrabajo/actual');
$j = json($b);
revisar('usuario 5 (S1 y S2) elige entre las dos, sin "Todas"', !empty($j['puede_elegir']) && count($j['elegibles']) === 2 && empty($j['puede_ver_todas']), $b);
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => $S2));
revisar('usuario 5 elige S2', $c === 200 && (json($b)['id_sucursal'] ?? 0) === $S2, "$c $b");
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => -1));
revisar('usuario 5 no puede elegir "Todas"', $c === 403, "$c $b");
como(1);
list($c, $b) = pedir(BASE . '/PrivilegiosUsuario/guardar', array('id_rol' => 3, 'modulo' => 'TodasLasSucursales', 'autoriza' => 1));
revisar('gerencia da "Ver todas las sucursales" al rol 3', $c === 200, "$c $b");
como(5);
list($c, $b) = pedir(BASE . '/SucursalTrabajo/elegir', array('id_sucursal' => -1));
revisar('con el permiso, usuario 5 elige "Todas"', $c === 200 && (json($b)['origen'] ?? '') === 'todas', "$c $b");
como(1);
pedir(BASE . '/PrivilegiosUsuario/guardar', array('id_rol' => 3, 'modulo' => 'TodasLasSucursales', 'autoriza' => 0));
foreach (array(array(3, $S2), array(5, $S1), array(5, $S2)) as $p) post('usuarioSucursal', array('id_usuario' => $p[0], 'id_sucursal' => $p[1], 'asignar' => 0));

// ---------------- F9: bodegas equivalentes (decisión 3) y stock al pedir / al pagar (decisión 2) ----------------
echo "Bodegas equivalentes:\n";
pedir(BASE . '/Bodegas/grabarNuevaBodega', array('prod' => array('id_bodega' => 0, 'nombre_bodega' => 'BAR NORTE PRUEBA')));
list($c, $d) = post('multisucursal', array());
$BB = 0;
foreach ($d['bodegas'] as $x) if ($x['nombre'] === 'BAR NORTE PRUEBA') $BB = $x['id'];
post('bodegaSucursal', array('id_bodega' => $BB, 'id_sucursal' => $S2));
list($c, $d, $b) = post('multisucursal', array());
$fila = null;
foreach ($d['equivalentes'] ?? array() as $x) if ($x['id_sucursal'] === $S2 && $x['id_bodega'] === $B1) $fila = $x;
revisar('S2 ofrece equivalente para la bodega de S1 que usa la carta', $fila !== null, json_encode($d['equivalentes'] ?? null));
list($c, , $b) = post('bodegaEquivalente', array('id_bodega' => $B1, 'id_sucursal' => $S2, 'id_bodega_sucursal' => $B1));
revisar('el equivalente no puede ser de otra sucursal', $c === 400, "$c $b");
list($c, , $b) = post('bodegaEquivalente', array('id_bodega' => $B1, 'id_sucursal' => $S2, 'id_bodega_sucursal' => $BB));
revisar('en S2, lo de la bodega de S1 sale de BAR NORTE', $c === 200, "$c $b");
como(4);
list($c, $r, $b) = cuerpoJson('/Caja/vender', array_replace($venta, array('token' => bin2hex(random_bytes(16)))));
$GLOBALS['venta_equivalente'] = (int)($r['id_venta'] ?? 0);
revisar('S2 vende con la bodega equivalente', $c === 200 && $GLOBALS['venta_equivalente'] > 0, "$c " . substr($b, 0, 200));
echo "  (venta {$GLOBALS['venta_equivalente']}: debe descontar de BAR NORTE = $BB)\n";
// Al pedir: con "descontar al enviar la comanda", sale de la sucursal de quien pide aunque su caja tenga otra bodega
list($c, $b) = pedir(BASE . '/Caja/mesas');
$mesaS2 = 0;
foreach (json($b)['mesas'] ?? array() as $m) if ($m['id_recinto'] === $R3 && $m['estado'] === 'libre') { $mesaS2 = $m['id_mesa']; break; }
if (!empty($argv[5]) && $argv[5] === 'stock_al_pedir') {
	list($c, $r, $b) = cuerpoJson('/Caja/enviarMesa', array('id_mesa' => $mesaS2, 'id_lprecio' => 1, 'observacion' => '', 'detalle' => array(
		array('id_producto' => $PROD, 'cantidad' => 1, 'agregados' => array(), 'nota' => '', 'menu' => array(), 'sushi' => null))));
	revisar("S2 envía una comanda a la mesa $mesaS2", $c === 200, "$c " . substr($b, 0, 200));
	echo "  (mesa $mesaS2: el consumo de la comanda debe ser de BAR NORTE = $BB, no de la bodega de la caja)\n";
}

terminar('multisucursal');
