<?php
/**
 * Prueba de la v1.65.0. ¡GRABA! Úsala SOLO con una COPIA de la base:
 *
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/totem_monitor_v165_test.php http://localhost:8011/index.php COPIA
 *
 * Revisa:
 *  - Configuraciones > Cocina y reservas trae las casillas "Usar tótem" y "Usar monitor de cocina";
 *  - apagadas: los menús no aparecen y Integraciones / Monitor de cocina responden 409 (también a gerencia);
 *  - encendidas: aparecen y se puede entrar;
 *  - no se puede apagar el monitor con un destino que sale en "Monitor", ni el tótem con un tótem vinculado;
 *  - con el monitor apagado no se puede mandar un destino a "Monitor";
 *  - privilegios: un rol sin Insumos, Recetas ni Inventario ya no puede pedir costos ni stock (antes sí).
 * Crea el rol 77 y el usuario 9977 (PRUEBA SIN COSTOS) en la copia.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba graba. Córrela solo contra una COPIA de la base y con PRUEBA_PSQL apuntando a esa copia:\n"
		. "  PRUEBA_PSQL=\"psql -h localhost -U postgres -d copia\" php tests/totem_monitor_v165_test.php http://localhost:8011/index.php COPIA\n";
	exit(1);
}
function sql($q)
{
	$out = shell_exec(getenv('PRUEBA_PSQL') . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	return trim((string)$out);
}
const ROL = 77;
const USUARIO = 9977;

echo "Casillas en Configuraciones (gerencia):\n";
entrar();
pedir(BASE . '/login/postLoginWarmup', array());
revisar('la migración creó las dos columnas', sql("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion'
	AND column_name IN ('usar_integraciones_web', 'usar_monitor_cocina_web')") === '2');
// Punto de partida: nada en uso y las dos apagadas
sql('UPDATE dimpresion SET kds_activo_web = false');
sql("UPDATE dimpresion_sucursal_web SET sale_en = 'papel' WHERE sale_en IN ('monitor', 'ambos')");
sql('UPDATE kds_config_web SET activo = false');
sql('UPDATE integracion_web SET activo = false, revocado = now() WHERE revocado IS NULL');
sql('UPDATE configuracion SET usar_totem_web = false');
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_integraciones_web,usar_monitor_cocina_web'));
revisar('se pueden apagar las dos sin nada en uso', $c === 200 && (json($b)['status'] ?? '') === 'success', "código $c $b");
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('la pantalla muestra "Usar tótem de autoatención" y "Usar monitor de cocina (KDS)"',
	strpos($html, 'name="usar_integraciones_web"') !== false && strpos($html, 'name="usar_monitor_cocina_web"') !== false);
revisar('apagado el monitor, no está la pestaña "Comandas a cocina"', strpos($html, "openTab(event, 'comandas')") === false);
revisar('apagadas, el menú no trae Integraciones ni Monitor de cocina',
	strpos($html, '</i>Integraciones</a>') === false && strpos($html, '</i>Monitor de cocina</a>') === false);
revisar('apagado el tótem, el menú tampoco trae su auditoría', strpos($html, 'index.php/AuditoriaTotem"') === false && strpos(pedir(BASE . '/AuditoriaCaja', null, false)[1], 'index.php/AuditoriaTotem"') === false);
foreach (array('/AuditoriaTotem' => null, '/AuditoriaTotem/pedidos' => array()) as $ruta => $datos) {
	list($c, ) = pedir(BASE . $ruta, $datos);
	revisar("$ruta responde 409 con el tótem apagado", $c === 409, "código $c");
}
list($c, $b) = pedir(BASE . '/Caja/totemPedidos');
revisar('la Caja recibe la pestaña Tótem apagada', $c === 200 && (json($b)['activo'] ?? null) === false);
list($c, $b) = pedir(BASE . '/Caja/kdsPedidos');
$kds = json($b);
revisar('la Caja recibe desactivado el seguimiento de venta directa y mesas', $c === 200
	&& ($kds['directa']['activo'] ?? null) === false && ($kds['mesas']['activo'] ?? null) === false);
list($c, ) = pedir(BASE . '/Caja/kdsReintentar', array('id' => 0));
revisar('apagado el monitor, los reintentos en Caja responden 409', $c === 409, "código $c");
list($c, $b) = pedir(BASE . '/Integraciones', null, false);
revisar('Integraciones apagada responde 409 con el aviso (aunque sea gerencia)', $c === 409 && strpos($b, 'Configuraciones') !== false, "código $c");
list($c, ) = pedir(BASE . '/MonitorCocina', null, false);
revisar('Monitor de cocina apagado responde 409', $c === 409, "código $c");
$dest = (int)sql('SELECT min(id_dimpresion) FROM dimpresion');
list($c, ) = pedir(BASE . '/Configuraciones/guardarComandas', array('id' => $dest, 'sale_en' => 'monitor'));
revisar('con el monitor apagado no se puede mandar un destino a "Monitor"', $c === 409, "código $c");
list($c, $b) = pedir(BASE . '/Configuraciones/impresoraSucursal', array('id_dimpresion' => $dest, 'id_sucursal' => 890, 'sale_en' => 'ambos'));
revisar('con el monitor apagado tampoco se puede seleccionarlo por sucursal', $c === 409 && strpos($b, 'desactivado') !== false, $b);

list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('usar_integraciones_web' => '1', 'usar_monitor_cocina_web' => '1'));
revisar('se encienden las dos', $c === 200 && (json($b)['status'] ?? '') === 'success', "código $c $b");
list($c, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('encendidas, el menú trae Integraciones y Monitor de cocina y vuelve la pestaña',
	strpos($html, '</i>Integraciones</a>') !== false && strpos($html, '</i>Monitor de cocina</a>') !== false
	&& strpos($html, "openTab(event, 'comandas')") !== false && strpos(pedir(BASE . '/AuditoriaCaja', null, false)[1], 'index.php/AuditoriaTotem"') !== false);   // v1.126.0: pestaña de Auditoría
list($c, ) = pedir(BASE . '/AuditoriaTotem', null, false);
revisar('Auditoría del Tótem vuelve a abrir (200)', $c === 200, "código $c");
list($c, ) = pedir(BASE . '/Integraciones', null, false);
revisar('Integraciones encendida abre (200)', $c === 200, "código $c");
list($c, ) = pedir(BASE . '/MonitorCocina', null, false);
revisar('Monitor de cocina encendido abre (200)', $c === 200, "código $c");

sql("UPDATE dimpresion SET kds_activo_web = true WHERE id_dimpresion = $dest");
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_monitor_cocina_web'));
revisar('no deja apagar el monitor con un destino en "Monitor"', (json($b)['status'] ?? '') === 'error'
	&& strpos(json($b)['mensaje'] ?? '', 'Papel') !== false && sql('SELECT usar_monitor_cocina_web FROM configuracion LIMIT 1') === 't', $b);
sql("UPDATE dimpresion SET kds_activo_web = false WHERE id_dimpresion = $dest");
sql("INSERT INTO dimpresion_sucursal_web (id_dimpresion, id_sucursal_intranet, sale_en) VALUES ($dest, 890, 'ambos')
	ON CONFLICT (id_dimpresion, id_sucursal_intranet) DO UPDATE SET sale_en = 'ambos'");
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_monitor_cocina_web'));
revisar('no deja apagar el monitor si una impresora de sucursal aún lo usa', (json($b)['status'] ?? '') === 'error'
	&& strpos(json($b)['mensaje'] ?? '', 'por sucursal') !== false, $b);
sql("UPDATE dimpresion_sucursal_web SET sale_en = 'papel' WHERE id_dimpresion = $dest AND id_sucursal_intranet = 890");
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_monitor_cocina_web'));
list(, $html) = pedir(BASE . '/Configuraciones', null, false);
revisar('apagar solo el monitor mantiene visible Auditoría del Tótem', (json($b)['status'] ?? '') === 'success'
	&& strpos(pedir(BASE . '/AuditoriaCaja', null, false)[1], 'index.php/AuditoriaTotem"') !== false && strpos($html, '</i>Monitor de cocina</a>') === false);

// v1.65.3: "Tótem: venta y carta" (usar_totem_web, de Integraciones) es otra cosa: apagarla no esconde Integraciones
sql('UPDATE configuracion SET usar_totem_web = false');
list($c, ) = pedir(BASE . '/Integraciones', null, false);
revisar('con "Tótem: venta y carta" apagada, Integraciones sigue abriendo', $c === 200, "código $c");
sql('UPDATE configuracion SET usar_totem_web = true');
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_integraciones_web'));
revisar('no deja esconder el tótem mientras está vendiendo', (json($b)['status'] ?? '') === 'error'
	&& strpos(json($b)['mensaje'] ?? '', 'venta y carta') !== false, $b);
sql('UPDATE configuracion SET usar_totem_web = false');

sql("INSERT INTO integracion_web (nombre, clave_hash) VALUES ('TOTEM PRUEBA', md5(random()::text) || md5(random()::text))");
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_integraciones_web'));
revisar('no deja apagar el tótem con un tótem vinculado', (json($b)['status'] ?? '') === 'error'
	&& sql('SELECT usar_integraciones_web FROM configuracion LIMIT 1') === 't', $b);
sql("UPDATE integracion_web SET activo = false, revocado = now() WHERE nombre = 'TOTEM PRUEBA'");
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('_casillas' => 'usar_integraciones_web,usar_monitor_cocina_web'));
revisar('desvinculado todo, se apagan', (json($b)['status'] ?? '') === 'success'
	&& sql('SELECT usar_integraciones_web::text || usar_monitor_cocina_web::text FROM configuracion LIMIT 1') === 'falsefalse', $b);

echo "Privilegios (rol sin Insumos, Recetas ni Inventario; solo Caja):\n";
sql("INSERT INTO rol (id_rol, nombre_rol) SELECT " . ROL . ", 'PRUEBA SIN COSTOS' WHERE NOT EXISTS (SELECT 1 FROM rol WHERE id_rol = " . ROL . ")");
sql("INSERT INTO usuario (id_usuario, nombre_usuario, clave, esadmin, esgarzon, id_rol, vigente) SELECT " . USUARIO . ", 'PRUEBA SIN COSTOS', 'sin-costos-9977', false, false, " . ROL . ", true
	WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE id_usuario = " . USUARIO . ")");
sql('DELETE FROM permiso_web WHERE id_rol = ' . ROL);
sql('INSERT INTO permiso_web (id_rol, modulo, autoriza) VALUES (' . ROL . ", 'Caja', true)");
entrar(USUARIO);
$ins = (int)sql('SELECT min(id_insumo) FROM insumo');
$bod = (int)sql('SELECT min(id_bodega) FROM bodega');
foreach (array('Produccion/obtenerCostoPPP' => array('id_insumo' => $ins), 'Produccion/obtenerDatosInsumoCompleto' => array('id_insumo' => $ins),
	'Recetas/listadoRecetas' => array(), 'Recetas/getInsumosReceta' => array('id_receta' => 1), 'Subrecetas/listado' => array(),
	'Inventario/buscar' => array('id_bodega' => $bod, 'q' => 'a')) as $u => $p) {
	list($c, ) = pedir(BASE . '/' . $u, $p);
	revisar("$u: sin permiso (403)", $c === 403, "código $c");
}
list($c, ) = pedir(BASE . '/Integraciones', null, false);
revisar('Integraciones (apagada) también le responde que está desactivada', $c === 409, "código $c");

echo "Con Productos (Carta) el rol sigue pudiendo usar lo que la Carta pide a Recetas:\n";
sql('INSERT INTO permiso_web (id_rol, modulo, autoriza) VALUES (' . ROL . ", 'Productos', true)");
entrar(USUARIO);
list($c, ) = pedir(BASE . '/Recetas/llenarCboInsumos', array());
revisar('Recetas/llenarCboInsumos con Carta: permitido', $c === 200, "código $c");
list($c, ) = pedir(BASE . '/Produccion/obtenerCostoPPP', array('id_insumo' => $ins));
revisar('pero Produccion/obtenerCostoPPP sigue cerrado (es de Insumos)', $c === 403, "código $c");

terminar('tótem, monitor de cocina y privilegios (v1.65.0)');
