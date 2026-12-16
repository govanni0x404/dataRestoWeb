<?php
/**
 * v1.96.0: mismo RUT, una base por sucursal. Prueba de lógica (no usa base de datos ni servidor web):
 *
 *   php tests/conexion_sucursal_test.php
 *
 * Con respuestas ficticias de la intranet (validarCliente) revisa qué nombre recibe cada base en el diccionario de
 * conexiones, qué sucursales salen como "otra base" y a qué base se entra al elegir una sucursal en Cambiar empresa.
 * Un cliente con una sola base (o con con_sucursal que apunta a la misma) debe quedar exactamente como antes.
 */
define('BASEPATH', __DIR__);
require __DIR__ . '/../application/libraries/ConexionesTenant.php';

/** Sin CodeIgniter: aSucursal() solo necesita esValida(). */
class ConexionesPrueba extends ConexionesTenant
{
	public function __construct() {}
	public function esValida($dbServer, $bdName) { return trim((string)$dbServer) !== '' && trim((string)$bdName) !== ''; }
}

$fallas = 0;
$total = 0;
function revisar($nombre, $ok, $detalle = '')
{
	global $fallas, $total;
	$total++;
	if ($ok) { echo "  ok    $nombre\n"; return; }
	$fallas++;
	echo "  FALLA $nombre\n" . ($detalle !== '' ? "         -> $detalle\n" : '');
}

$RUT = '76123456-7';
$A = array('srv' => 'localhost', 'bd' => 'cliente_x');
$B = array('srv' => 'localhost', 'bd' => 'cliente_y');
$cs = function ($id, $base, $b64 = false) {
	return array('id_sucursal' => $id, 'srv' => $b64 ? base64_encode($base['srv']) : $base['srv'], 'name' => $b64 ? base64_encode($base['bd']) : $base['bd']);
};
$cliente = function ($con, $conSucursal, $sucursales = array(901 => 'SUCURSAL X', 902 => 'SUCURSAL Y')) {
	$lista = array();
	foreach ($sucursales as $id => $n) $lista[] = array('id_sucursal_cliente' => $id, 'nombre_sucursal' => $n);
	$c = array('id' => 1251, 'listasucursales' => $lista, 'con_sucursal' => $conSucursal);
	if ($con) $c['con'] = array(array('srv' => $con['srv'], 'name' => $con['bd']));
	return array($c);   // la intranet responde una lista de clientes
};
/** Lo que hace resolverDesdeIntranet con la base ya elegida (con_sucursal de esa sucursal o `con`). */
$resolver = function ($resultado, $idSucursal) {
	$bases = ConexionesTenant::basesDeSucursales($resultado);
	$par = isset($bases[$idSucursal]) ? $bases[$idSucursal] : ConexionesTenant::basePrincipal($resultado);
	return ConexionesTenant::conBasesDeSucursal(array('ok' => true, 'db_server' => $par['srv'], 'bd_name' => $par['bd'], 'origen' => 'x'), $resultado, $idSucursal);
};
$nombre = function ($con) use ($RUT) { return ConexionesTenant::nombreConexion($RUT, $con['id_sucursal_base']); };

echo "Clientes de hoy (una base): todo igual\n";
$r = $cliente($A, array());
$c = $resolver($r, 901);
revisar('sin con_sucursal: el nombre es el RUT', $nombre($c) === $RUT, $nombre($c));
revisar('sin con_sucursal: no hay sucursales en otra base', $c['otras_bases'] === array(), json_encode($c['otras_bases']));
$r = $cliente($A, array($cs(901, $A), $cs(902, $A)));
foreach (array(901, 902) as $s) {
	$c = $resolver($r, $s);
	revisar("con_sucursal que apunta a la misma base (sucursal $s): el nombre es el RUT", $nombre($c) === $RUT && $c['bd_name'] === 'cliente_x', $nombre($c));
	revisar("con_sucursal a la misma base (sucursal $s): no hay otra base", $c['otras_bases'] === array(), json_encode($c['otras_bases']));
}
$c = (new ConexionesPrueba())->aSucursal($resolver($r, 901), 902);
revisar('misma base: elegir otra sucursal no cambia la base (se elige dentro, como antes)', $c['bd_name'] === 'cliente_x' && empty($c['id_sucursal_elegida']));
revisar('mayúsculas distintas en el nombre de la base = misma base', ConexionesTenant::mismaBase(array('srv' => 'LocalHost', 'bd' => 'Cliente_X'), $A));

echo "Mismo RUT, base X con sucursal X y base Y con sucursal Y\n";
$r = $cliente($A, array($cs(901, $A), $cs(902, $B)));
$x = $resolver($r, 901);
$y = $resolver($r, 902);
revisar('usuario de la sucursal X entra a la base X', $x['bd_name'] === 'cliente_x');
revisar('usuario de la sucursal Y entra a la base Y', $y['bd_name'] === 'cliente_y');
revisar('la base X (la principal) conserva el nombre de siempre', $nombre($x) === $RUT, $nombre($x));
revisar('la base Y se anota aparte: RUT_s902', $nombre($y) === $RUT . '_s902', $nombre($y));
revisar('desde X, la sucursal Y sale como otra base', $x['otras_bases'] === array(array('id' => 902, 'nombre' => 'SUCURSAL Y')), json_encode($x['otras_bases']));
revisar('desde Y, la sucursal X sale como otra base', $y['otras_bases'] === array(array('id' => 901, 'nombre' => 'SUCURSAL X')), json_encode($y['otras_bases']));
revisar('el nombre RUT_s902 sirve para el agente de impresión, los garzones y Configuraciones',
	preg_match('/^[A-Za-z0-9_-]+$/', $nombre($y)) && preg_match('/^[A-Za-z0-9_-]{1,80}$/', $nombre($y)));

$t = new ConexionesPrueba();
$c = $t->aSucursal($x, 902);
revisar('Cambiar empresa: desde X, elegir la sucursal Y entra a la base Y', $c['bd_name'] === 'cliente_y' && (int)$c['id_sucursal_elegida'] === 902, json_encode(array($c['bd_name'], $c['id_sucursal_elegida'] ?? null)));
revisar('... y queda anotada como RUT_s902', $nombre($c) === $RUT . '_s902', $nombre($c));
revisar('... y desde ahí la sucursal X sale como otra base', $c['otras_bases'] === array(array('id' => 901, 'nombre' => 'SUCURSAL X')), json_encode($c['otras_bases']));
$c = $t->aSucursal($y, 901);
revisar('Cambiar empresa: desde Y, elegir la sucursal X vuelve a la base X con el RUT', $c['bd_name'] === 'cliente_x' && $nombre($c) === $RUT, $c['bd_name'] . ' ' . $nombre($c));
$c = $t->aSucursal($x, 901);
revisar('elegir la sucursal en que ya se está no cambia nada', $c['bd_name'] === 'cliente_x' && empty($c['id_sucursal_elegida']));
$c = $t->aSucursal($x, 999);
revisar('una sucursal que la intranet no informa no cambia la base', $c['bd_name'] === 'cliente_x' && empty($c['id_sucursal_elegida']));
$c = $t->aSucursal($x, 0);
revisar('sin sucursal elegida no cambia la base', $c['bd_name'] === 'cliente_x');

echo "La sucursal X no está en con_sucursal (usa la base principal `con`)\n";
$r = $cliente($A, array($cs(902, $B)));
$x = $resolver($r, 901);
$y = $resolver($r, 902);
revisar('usuario de X entra a la principal con el RUT; el de Y a su base como RUT_s902', $x['bd_name'] === 'cliente_x' && $nombre($x) === $RUT && $y['bd_name'] === 'cliente_y' && $nombre($y) === $RUT . '_s902');
revisar('desde Y, la sucursal X (de la principal) sale como otra base', $y['otras_bases'] === array(array('id' => 901, 'nombre' => 'SUCURSAL X')), json_encode($y['otras_bases']));
revisar('desde X, la sucursal Y sale como otra base', $x['otras_bases'] === array(array('id' => 902, 'nombre' => 'SUCURSAL Y')), json_encode($x['otras_bases']));
$c = $t->aSucursal($y, 901);
revisar('desde Y, elegir X vuelve a la base principal con el RUT', $c['bd_name'] === 'cliente_x' && $nombre($c) === $RUT && (int)$c['id_sucursal_elegida'] === 901, $c['bd_name'] . ' ' . $nombre($c));
$c = $t->aSucursal($y, 777);
revisar('una sucursal que no es del cliente no cambia la base', $c['bd_name'] === 'cliente_y' && empty($c['id_sucursal_elegida']));
$r = $cliente($A, array($cs(902, $A)));
revisar('con_sucursal de una sola sucursal y en la misma base: nada cambia', $resolver($r, 901)['otras_bases'] === array() && $resolver($r, 902)['otras_bases'] === array() && (int)$resolver($r, 902)['id_sucursal_base'] === 0);

echo "Otras formas de la respuesta\n";
$r = $cliente(null, array($cs(902, $B, true), $cs(901, $A, true)));
$x = $resolver($r, 901);
$y = $resolver($r, 902);
revisar('sin `con`: la principal es la de la sucursal de menor id (X)', $nombre($x) === $RUT && $nombre($y) === $RUT . '_s902', $nombre($x) . ' / ' . $nombre($y));
revisar('valores en base64 se leen igual', $y['bd_name'] === 'cliente_y');
$r = $cliente($A, array($cs(901, $A), $cs(902, $B)));
$r[0]['listasucursales'][1]['vigente'] = 'f';
revisar('una sucursal no vigente de otra base no se ofrece', $resolver($r, 901)['otras_bases'] === array());
$r = $cliente($A, array($cs(901, $A), $cs(902, $B)));
$c = $resolver($r[0], 902);   // un solo cliente, sin la lista
revisar('respuesta como un solo cliente (sin lista) se lee igual', $c['bd_name'] === 'cliente_y' && (int)$c['id_sucursal_base'] === 902);
revisar('nombre vacío queda vacío', ConexionesTenant::nombreConexion('', 902) === '');

echo "v1.98.1: registro al entrar con varias sucursales (BASE_SUCURSAL ingreso_bases)\n";
$r = $cliente($A, array(), array(901 => 'SUCURSAL X'));
revisar('una sucursal y una base: no se anota', ConexionesTenant::diagnosticoIngreso($resolver($r, 901), 901) === null);
$r = $cliente($A, array());   // dos sucursales, la intranet no informa con_sucursal (el caso de Pueblo Chico)
$d = ConexionesTenant::diagnosticoIngreso($resolver($r, 902), 902);
revisar('dos sucursales sin con_sucursal: se anota como error y dice que entra a la principal',
	$d !== null && $d['error'] === true && strpos($d['detalle'], 'sucursal 902') !== false && $d['base'] === 'localhost/cliente_x'
	&& $d['sucursales_sin_base_propia'] === '901 SUCURSAL X, 902 SUCURSAL Y', json_encode($d, JSON_UNESCAPED_UNICODE));
$r = $cliente($A, array($cs(901, $A)));   // solo la sucursal X informada
$d = ConexionesTenant::diagnosticoIngreso($resolver($r, 902), 902);
revisar('falta la base de la sucursal del usuario: error y la nombra', $d['error'] === true && $d['sucursales_sin_base_propia'] === '902 SUCURSAL Y', json_encode($d, JSON_UNESCAPED_UNICODE));
$r = $cliente($A, array($cs(901, $A), $cs(902, $B)));
$d = ConexionesTenant::diagnosticoIngreso($resolver($r, 902), 902);
revisar('cada sucursal con su base: se anota sin error y entra a la suya', $d['error'] === false && $d['base'] === 'localhost/cliente_y'
	&& $d['sucursales_sin_base_propia'] === '' && $d['detalle'] === 'Entra a la base de su sucursal.', json_encode($d, JSON_UNESCAPED_UNICODE));
$r = $cliente($A, array($cs(901, $A), $cs(902, $A)));
$d = ConexionesTenant::diagnosticoIngreso($resolver($r, 901), 901);
revisar('con_sucursal a la misma base: lo dice sin error', $d['error'] === false && strpos($d['detalle'], 'una sola base') !== false, json_encode($d, JSON_UNESCAPED_UNICODE));

echo "v1.98.2: lista de la ventana Cambiar empresa con sucursales en otra base\n";
$otras = array(array('id' => 932, 'nombre' => 'HELADERIA'));
$l = ConexionesTenant::listaConOtrasBases(array(), 193, 'RESTAURANT', $otras);
revisar('base sin su sucursal anotada: sale la actual (nombre de la intranet) y la de otra base',
	$l === array(array('id' => 193, 'nombre' => 'RESTAURANT'), array('id' => 932, 'nombre' => 'HELADERIA', 'otra_base' => true)), json_encode($l));
$l = ConexionesTenant::listaConOtrasBases(array(array('id' => 932, 'nombre' => 'HELADERIA', 'caja' => false)), 193, 'RESTAURANT', $otras);
revisar('base copiada de otra (trae la sucursal de la otra base): esa sale como otra base, no como de esta',
	array_column($l, 'id') === array(193, 932) && !empty($l[1]['otra_base']), json_encode($l));
$l = ConexionesTenant::listaConOtrasBases(array(array('id' => 193, 'nombre' => 'RESTAURANT LOCAL', 'caja' => true)), 193, 'RESTAURANT', $otras);
revisar('base con su sucursal: se usa la fila de la base (nombre y caja) y luego la otra base',
	$l[0]['nombre'] === 'RESTAURANT LOCAL' && $l[0]['caja'] === true && count($l) === 2, json_encode($l));
$l = ConexionesTenant::listaConOtrasBases(array(), 193, '', $otras);
revisar('sin nombre de la intranet: "Sucursal 193"', $l[0]['nombre'] === 'Sucursal 193', json_encode($l));
$r = $cliente($A, array($cs(901, $A), $cs(902, $B)));
revisar('nombre de la sucursal según la intranet', ConexionesTenant::nombreSucursalCliente($r, 902) === 'SUCURSAL Y' && ConexionesTenant::nombreSucursalCliente($r, 5) === '');

echo "v1.103.0: Registros, filtro Solo esta empresa por RUT\n";
$lin = '[BASE_SUCURSAL] ingreso_bases: {"fecha":"2026-12-15 16:35:57","evento":"ingreso_bases","resultado":"ok","rut":"76.884.851-3","correo":"x@y"}';
revisar('la línea de ingreso es de la empresa (RUT con puntos = sin puntos)', ConexionesTenant::registroEsDeRut($lin, '76884851-3'));
revisar('no es de otra empresa', !ConexionesTenant::registroEsDeRut($lin, '66666666-6'));
revisar('sin RUT en la sesión no se mezcla', !ConexionesTenant::registroEsDeRut($lin, ''));
revisar('una línea que no es de sucursales no se toma por su RUT', !ConexionesTenant::registroEsDeRut('ERROR algo "rut":"76884851-3"', '76884851-3'));
revisar('dígito verificador K da lo mismo en mayúscula o minúscula', ConexionesTenant::registroEsDeRut('[BASE_SUCURSAL] x: {"rut":"12.345.678-k"}', '12345678-K'));

echo $fallas ? "FALLARON $fallas de $total pruebas de conexión por sucursal\n" : "OK: $total pruebas de conexión por sucursal sin fallas\n";
exit($fallas ? 1 : 0);
