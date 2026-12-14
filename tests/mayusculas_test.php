<?php
/**
 * v1.89.0: los mantenedores guardan y muestran en mayúsculas (migración 20261219100000, trigger trg_mayusculas_web).
 * Revisa que lo que entra por la pantalla (Insumos) y directo a la base quede en mayúsculas, con tildes y ñ; que los
 * correos, códigos de barra y campos técnicos queden como se escriben; y que la pantalla convierta al escribir.
 * ¡CREA UN INSUMO Y CAMBIA UN CLIENTE! Solo con una COPIA:
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_x" php tests/mayusculas_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba cambia datos: córrela solo contra una COPIA (segundo argumento COPIA y PRUEBA_PSQL).\n";
	exit(1);
}
function sql($q) { return trim((string)shell_exec(getenv('PRUEBA_PSQL') . ' -Atqc ' . escapeshellarg($q) . ' 2>&1')); }
entrar();
list(, $b) = pedir(BASE . '/Login/postLoginWarmup', array());
revisar('se aplican las migraciones', !empty(json($b)['ok']), $b);

echo "Base:\n";
revisar('existe la función f_mayusculas_web', sql("SELECT count(*) FROM pg_proc WHERE proname = 'f_mayusculas_web'") === '1');
revisar('las tablas de mantenedores tienen el trigger (producto, insumo, cliente, familia, usuario)',
	sql("SELECT count(DISTINCT c.relname) FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid WHERE t.tgname = 'trg_mayusculas_web'
		AND c.relname IN ('producto', 'insumo', 'cliente', 'familia', 'usuario')") === '5');
revisar('f_mayus_web convierte tildes y ñ', sql("SELECT public.f_mayus_web('piña con camarón y ü')") === 'PIÑA CON CAMARÓN Y Ü');

echo "Insumo creado desde la pantalla (Insumos > Crear Insumo):\n";
list(, $b) = pedir(BASE . '/Insumos/llenarCboGrupoInsumo', array());
$grupo = (int)(json($b)[0]['id_grupo_insumo'] ?? 0);
$cod = 'may-' . substr((string)time(), -6);
list($c, $b) = pedir(BASE . '/Insumos/grabarInsumo', array('prod' => array('id_insumo' => 0, 'cbarra' => $cod, 'nombre_insumo' => 'papa con cáscara ñ',
	'id_grupo_insumo' => $grupo, 'id_impto_iva' => 1, 'id_impto_adicional' => 0, 'umedida_inventario' => 1, 'id_umedida_inventario' => 1,
	'umedida_receta' => 1, 'id_umedida_receta' => 1, 'costo_neto_ppp' => 0, 'costo_bruto_ppp' => 0, 'precio_ucompra' => 0,
	'observaciones' => 'se pela antes de usar', 'inv_cierre' => 0)));
$fila = sql("SELECT nombre_insumo || '|' || COALESCE(observaciones, '') || '|' || cbarra FROM insumo WHERE cbarra = '$cod'");
revisar('se crea el insumo', $fila !== '', "código $c " . substr($b, 0, 200));
revisar('el nombre queda en mayúsculas, con tilde y ñ', strpos($fila, 'PAPA CON CÁSCARA Ñ|') === 0, $fila);
revisar('las observaciones también', strpos($fila, '|SE PELA ANTES DE USAR|') !== false, $fila);
revisar('el código interno queda como se escribió', substr($fila, -strlen($cod)) === $cod, $fila);
list(, $b) = pedir(BASE . '/Insumos/listadoInsumos', array());
revisar('la tabla de Insumos lo muestra en mayúsculas', strpos($b, 'PAPA CON C') !== false || strpos($b, 'PAPA CON CÁSCARA') !== false, substr($b, 0, 120));
$id = (int)sql("SELECT id_insumo FROM insumo WHERE cbarra = '$cod'");
sql("UPDATE insumo SET nombre_insumo = 'papa editada' WHERE id_insumo = $id");
revisar('al editar también queda en mayúsculas', sql("SELECT nombre_insumo FROM insumo WHERE id_insumo = $id") === 'PAPA EDITADA');

echo "Cliente (lo que no se toca):\n";
$cli = (int)sql('SELECT min(id_cliente) FROM cliente');
if ($cli) {
	sql("UPDATE cliente SET nombre_cliente = 'juan pérez', direccion = 'calle ñuble 45', mail = 'Ventas@Ejemplo.cl', dv = 'k' WHERE id_cliente = $cli");
	$c = sql("SELECT nombre_cliente || '|' || direccion || '|' || mail || '|' || dv FROM cliente WHERE id_cliente = $cli");
	revisar('nombre, dirección y DV en mayúsculas; el correo como se escribió', $c === 'JUAN PÉREZ|CALLE ÑUBLE 45|Ventas@Ejemplo.cl|K', $c);
}
revisar('el tipo de unidad (peso/volumen) no se toca', sql("SELECT count(*) FROM umedida WHERE tipo_web IN ('PESO', 'VOLUMEN')") === '0');
revisar('las claves de los usuarios no se tocan', sql("SELECT count(*) FROM pg_trigger t JOIN pg_class c ON c.oid = t.tgrelid
	WHERE t.tgname = 'trg_mayusculas_web' AND c.relname = 'usuario' AND pg_get_triggerdef(t.oid) LIKE '%clave%'") === '0');

echo "Pantalla:\n";
list(, $html) = pedir(BASE . '/Insumos', null, false);
revisar('los mantenedores pasan a mayúsculas al escribir', strpos($html, "toLocaleUpperCase('es-CL')") !== false);
list(, $html) = pedir(BASE . '/Dashboard', null, false);
revisar('las demás pantallas no (ej. Dashboard)', strpos($html, "toLocaleUpperCase('es-CL')") === false);

sql("DELETE FROM stock_insumo WHERE id_insumo = $id");
sql("DELETE FROM insumo WHERE id_insumo = $id");
terminar('mayúsculas');
