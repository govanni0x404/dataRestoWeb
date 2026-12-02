<?php
/**
 * Prueba de la v1.56.2: inventario de insumos al cierre de turno (Insumos > "Inventario en cierre de turno").
 *  - el cuadro del cierre muestra una sola fila por insumo y bodega, con la suma de sus filas de stock;
 *  - al cerrar, el stock total (suma de saldos) queda igual a lo contado, también con dos filas en la misma bodega,
 *    y en cada fila se conserva saldo = entrada - salida;
 *  - queda guardado en inventario_turno / detalle_inventario_turno el stock antes y lo contado;
 *  - si falta contar un insumo no se cierra nada;
 *  - la lista de Insumos no repite el insumo por cada cierre.
 *
 * Revisa la base directo con psql: PRUEBA_PSQL = comando que recibe el SQL por -c, por ejemplo
 *   PRUEBA_PSQL="docker exec pg10prueba psql -U postgres -d DataRestoWeb" php tests/inventario_cierre_test.php http://localhost:8002/index.php COPIA
 * ¡CREA INSUMOS DE PRUEBA, CAMBIA EL STOCK Y CIERRA LA CAJA! Solo con una COPIA de la base.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') {
	echo "Esta prueba cambia el stock y cierra la caja. Córrela solo contra una COPIA de la base:\n"
		. "  PRUEBA_PSQL=\"docker exec pg10prueba psql -U postgres -d DataRestoWeb\" php tests/inventario_cierre_test.php http://localhost:8002/index.php COPIA\n";
	exit(1);
}
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar el stock: no se corrió la prueba)\nOK: 0 pruebas de inventario al cierre (omitida)\n"; exit(0); }
function sql($q)
{
	$out = shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1');
	$filas = array();
	foreach (preg_split('/\R/', trim((string)$out)) as $l) if ($l !== '') $filas[] = explode('|', $l);
	return $filas;
}
function uno($q) { $f = sql($q); return $f ? $f[0][0] : null; }
function caja() { list(, $b) = pedir(BASE . '/Caja/estado'); return json($b)['caja'] ?? null; }
function cerrar($inventario)
{
	$cf = caja();
	$declarado = array();
	foreach ($cf['por_forma_pago'] ?? array() as $f) if (empty($f['efectivo'])) $declarado[(int)$f['id_fpago']] = (int)$f['monto'] + (int)$f['propina'];
	$datos = array('efectivo_contado' => max(0, (int)($cf['efectivo_esperado'] ?? 0)), 'declarado' => $declarado, 'fondo_siguiente' => '');
	foreach ($inventario as $clave => $cant) $datos['inventario'][$clave] = $cant;
	return pedir(BASE . '/Caja/cerrar', $datos);
}
/** Suma de saldos y filas con saldo distinto de entrada - salida, del insumo en la bodega. */
function stock($ins, $bod)
{
	return array((float)uno("SELECT COALESCE(sum(saldo), 0) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bod"),
		(int)uno("SELECT count(*) FROM stock_insumo WHERE id_insumo = $ins AND id_bodega = $bod
			AND abs(COALESCE(saldo, 0) - (COALESCE(cantidad_entrada, 0) - COALESCE(cantidad_salida, 0))) > 0.0005"));
}

entrar();
pedir(BASE . '/Login/postLoginWarmup', array());

echo "Preparar (solo en la COPIA):\n";
$bod = (int)uno('SELECT min(id_bodega) FROM bodega');
$grupo = (int)uno('SELECT min(id_grupo_insumo) FROM grupo_insumo');
revisar('hay bodega y grupo de insumos', $bod > 0 && $grupo > 0);
sql('UPDATE configuracion SET inventario_cierre_caja = true');
// v1.57.0: las mesas que haya dejado abiertas otra prueba no traban este cierre (eso lo prueba cierre_mesas_test.php)
sql("UPDATE caja_venta_espera SET estado = 'anulada' WHERE estado = 'espera'");
if (uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'cierre_sin_mesas_abiertas_web'") === '1') {
	sql('UPDATE configuracion SET cierre_sin_mesas_abiertas_web = false');
}
sql('UPDATE insumo SET inventario_cierre_turno = false');
$a = (int)uno("INSERT INTO insumo (nombre_insumo, id_grupo_insumo, inventario_cierre_turno, vigente, umedida_inventario, umedida_receta)
	VALUES ('ZZ PRUEBA CIERRE A', $grupo, true, true, 1, 1) RETURNING id_insumo");
$b = (int)uno("INSERT INTO insumo (nombre_insumo, id_grupo_insumo, inventario_cierre_turno, vigente, umedida_inventario, umedida_receta)
	VALUES ('ZZ PRUEBA CIERRE B', $grupo, true, true, 1, 1) RETURNING id_insumo");
revisar('se crean dos insumos marcados', $a > 0 && $b > 0);
// A: dos filas de stock en la misma bodega (pasa en bases del POS): 10 + 5 = 15
sql("INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo) VALUES ($a, $bod, 12, 2, 10)");
sql("INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo) VALUES ($a, $bod, 5, 0, 5)");
// B: una fila con 3,5
sql("INSERT INTO stock_insumo (id_insumo, id_bodega, cantidad_entrada, cantidad_salida, saldo) VALUES ($b, $bod, 4, 0.5, 3.5)");

if (!caja()) {
	list(, $bb) = pedir(BASE . '/Caja/estado');
	$ap = json($bb);
	$control = 0;
	foreach (array('cajas', 'controles', 'cajas_libres') as $k) if (!empty($ap[$k][0]['id_control_caja'])) { $control = (int)$ap[$k][0]['id_control_caja']; break; }
	pedir(BASE . '/Caja/abrir', array('fondo' => '0', 'id_control_caja' => $control));
}
revisar('hay una caja abierta', is_array(caja()));

echo "Cuadro de inventario del cierre:\n";
list($c, $bb) = pedir(BASE . '/Caja/inventarioCierre');
$filas = json($bb)['insumos'] ?? array();
$porClave = array();
foreach ($filas as $f) $porClave[$f['clave']][] = $f;
revisar('responde', $c === 200, "código $c: " . substr($bb, 0, 200));
revisar('salen solo los dos insumos marcados', count($filas) === 2, json_encode($filas));
revisar('A sale una sola vez aunque tenga dos filas de stock', count($porClave["$a:$bod"] ?? array()) === 1);
revisar('A muestra la suma de sus filas (15)', abs(($porClave["$a:$bod"][0]['stock'] ?? -1) - 15) < 0.001, json_encode($porClave["$a:$bod"] ?? null));
revisar('B muestra 3,5', abs(($porClave["$b:$bod"][0]['stock'] ?? -1) - 3.5) < 0.001);

echo "Cerrar sin contar todo:\n";
list($c, $bb) = cerrar(array("$a:$bod" => 7));
revisar('no se cierra si falta un insumo', $c === 400 && strpos($bb, 'ZZ PRUEBA CIERRE B') !== false, "código $c: " . substr($bb, 0, 200));
revisar('la caja sigue abierta', is_array(caja()));
revisar('el stock no cambió', stock($a, $bod)[0] == 15 && stock($b, $bod)[0] == 3.5);
$usuarioCaja = (int)uno('SELECT id_usuario FROM caja WHERE id_caja = ' . (int)caja()['id_caja']);
revisar('el cierre incompleto no aparece en el Kardex', (int)uno(
	"SELECT count(*) FROM kardex_insumo_web WHERE origen = 'cierre' AND id_insumo IN ($a, $b)") === 0);

echo "Cerrar con lo contado (A = 7, B = 6,25):\n";
$idCaja = (int)caja()['id_caja'];
list($c, $bb) = cerrar(array("$a:$bod" => '7', "$b:$bod" => '6,25'));
$r = json($bb);
if ($c === 409) {
	echo "  (no se puede cerrar: " . ($r['error'] ?? $bb) . ")\n";
} else {
	revisar('la caja se cierra', $c === 200 && !empty($r['id_caja']), "código $c: " . substr($bb, 0, 300));
	revisar('informa 2 insumos, 2 con diferencia', ($r['inventario']['insumos'] ?? 0) === 2 && ($r['inventario']['con_diferencia'] ?? 0) === 2, json_encode($r['inventario'] ?? null));
	list($sa, $malA) = stock($a, $bod);
	list($sb, $malB) = stock($b, $bod);
	revisar('A queda en 7 (suma de sus dos filas)', abs($sa - 7) < 0.0005, "quedó $sa");
	revisar('B queda en 6,25', abs($sb - 6.25) < 0.0005, "quedó $sb");
	revisar('en todas las filas saldo = entrada - salida', $malA === 0 && $malB === 0, "A: $malA, B: $malB");
	$det = sql("SELECT d.id_insumo, d.stock, d.cantidad FROM inventario_turno t JOIN detalle_inventario_turno d ON d.id_inventario_turno = t.id_inventario_turno
		WHERE t.id_caja = $idCaja ORDER BY d.id_insumo");
	revisar('queda el registro del inventario de esta caja (2 líneas)', count($det) === 2, json_encode($det));
	revisar('guarda el stock antes (15 y 3,5) y lo contado (7 y 6,25)', $det && (float)$det[0][1] == 15 && (float)$det[0][2] == 7
		&& (float)$det[1][1] == 3.5 && (float)$det[1][2] == 6.25, json_encode($det));
	revisar('una sola cabecera por bodega', (int)uno("SELECT count(*) FROM inventario_turno WHERE id_caja = $idCaja") === 1);
	$kardex = sql("SELECT id_insumo, id_usuario, cantidad FROM kardex_insumo_web
		WHERE origen = 'cierre' AND referencia = $idCaja AND id_bodega = $bod ORDER BY id_insumo");
	revisar('el Kardex registra una salida de 8 y una entrada de 2,75 con el usuario del cierre',
		count($kardex) === 2
		&& (int)$kardex[0][0] === $a && (int)$kardex[0][1] === $usuarioCaja && (float)$kardex[0][2] === -8.0
		&& (int)$kardex[1][0] === $b && (int)$kardex[1][1] === $usuarioCaja && (float)$kardex[1][2] === 2.75,
		json_encode($kardex));
	list($codigoKardex, $htmlKardex) = abrirPagina(BASE . "/InsumosPorBodega/kardex?insumo=$a&bodega=$bod");
	$docKardex = new DOMDocument();
	@$docKardex->loadHTML($htmlKardex);
	$xpath = new DOMXPath($docKardex);
	$nodos = $xpath->query("//td[contains(@class, 'kardex-origen')][contains(normalize-space(.), 'Caja N° $idCaja')]/following-sibling::td[contains(@class, 'kardex-cantidad')]");
	$saldosKardex = array();
	foreach ($nodos as $nodo) $saldosKardex[] = trim($nodo->textContent);
	revisar('el Kardex muestra 15 antes, sin entrada, salida 8 y 7 después',
		$codigoKardex === 200 && $saldosKardex === array('15', '', '−8', '7'), json_encode($saldosKardex, JSON_UNESCAPED_UNICODE));
}

echo "Lista de Insumos:\n";
list($c, $bb) = pedir(BASE . '/Insumos/listadoInsumos');
$lista = json($bb)['aaData'] ?? array();
$veces = 0; $ultimo = null;
foreach ($lista as $x) if ((int)$x['id_insumo'] === $a) { $veces++; $ultimo = $x['inv_c_caja']; }
revisar('A sale una sola vez en Insumos', $veces === 1, "salió $veces veces");
revisar('con lo último contado (7)', (float)$ultimo == 7, "vino $ultimo");
revisar('Insumos no repite ningún insumo', count($lista) === count(array_unique(array_column($lista, 'id_insumo'))));

if (uno("SELECT count(*) FROM information_schema.columns WHERE table_name = 'configuracion' AND column_name = 'cierre_sin_mesas_abiertas_web'") === '1') {
	sql('UPDATE configuracion SET cierre_sin_mesas_abiertas_web = false');
}
terminar('inventario al cierre de turno');
