<?php
/**
 * v1.124.0 (pedido del usuario: "cuando haya diferencia, el sistema explique de forma sencilla por qué"): prueba de
 * Mcaja::explicacionDiferencia, las frases que salen en el cierre (ticket y PDF). No usa la base de datos ni la web.
 *
 *   php tests/cierre_explicacion_test.php
 */
error_reporting(E_ALL);
define('BASEPATH', __DIR__);
class CI_Model { public function __get($k) { return null; } }
require dirname(__DIR__) . '/application/models/Mcaja.php';

$total = 0; $fallas = 0;
function revisar($nombre, $ok, $detalle = '') {
	global $total, $fallas;
	$total++;
	if (!$ok) $fallas++;
	echo ($ok ? '  ok    ' : '  FALLA ') . $nombre . ($ok || $detalle === '' ? '' : "\n         -> " . $detalle) . "\n";
}
// Un cierre de mentira: efectivo (esperado / rendido) y otras formas de pago
function cierre($efE, $efR, $otras = array(), $res = array(), $config = array('cierre_explicacion' => true)) {
	$formas = array(1 => array('nombre' => 'EFECTIVO', 'efectivo' => true, 'esperado' => $efE, 'rendido' => $efR));
	$i = 2;
	foreach ($otras as $o) $formas[$i++] = array('nombre' => $o[0], 'efectivo' => false, 'esperado' => $o[1], 'rendido' => $o[2]);
	return array('cerrada' => true, 'formas' => $formas, 'config' => $config,
		'resumen' => $res + array('fondo' => 0, 'efectivo_ventas' => $efE, 'propinas_efectivo' => 0, 'propinas_desde_caja' => 0, 'ingresos' => 0, 'egresos' => 0));
}
$texto = function ($d) { return implode(' | ', Mcaja::explicacionDiferencia($d)); };

echo "Sin diferencia o sin explicación:\n";
revisar('caja cuadrada: no explica nada', Mcaja::explicacionDiferencia(cierre(10000, 10000, array(array('TARJETA', 5000, 5000)))) === array());
$d = cierre(10000, 9000); $d['cerrada'] = false;
revisar('caja abierta (informe X): no explica nada', Mcaja::explicacionDiferencia($d) === array());
revisar('sin la opción (viene desmarcada desde v1.124.1): no explica nada', Mcaja::explicacionDiferencia(cierre(10000, 9000, array(), array(), array())) === array());
revisar('con "Explicar la diferencia" apagada: no explica nada', Mcaja::explicacionDiferencia(cierre(10000, 9000, array(), array(), array('cierre_explicacion' => false))) === array());

echo "Efectivo:\n";
$t = $texto(cierre(25000, 20000, array(), array('fondo' => 5000, 'efectivo_ventas' => 20000)));
revisar('falta el fondo justo: dice que se contó sin el fondo', strpos($t, 'Falta $5.000 en efectivo: se contaron $20.000 y el sistema esperaba $25.000.') !== false
	&& strpos($t, 'fondo $5.000 + ventas en efectivo $20.000 = $25.000') !== false && strpos($t, 'sin el fondo') !== false, $t);
$t = $texto(cierre(8800, 0, array(), array('fondo' => 60000, 'efectivo_ventas' => 0, 'egresos' => 51200)));
revisar('falta justo lo de los retiros: dice que no hay que restarlos', strpos($t, '- retiros $51.200 = $8.800') !== false && strpos($t, 'Falta $8.800') !== false
	&& strpos($t, 'justo lo de los retiros') === false, $t);   // 8.800 no es 51.200: aquí no calza
$t = $texto(cierre(60000, 8800, array(), array('fondo' => 60000, 'efectivo_ventas' => 51200, 'egresos' => 51200)));
revisar('falta 51.200 con retiros de 51.200: "se restaron los retiros"', strpos($t, 'justo lo de los retiros') !== false && strpos($t, 'No hay que restarlos') !== false, $t);
$t = $texto(cierre(0, 20000, array(), array('fondo' => 0, 'efectivo_ventas' => 0)));
revisar('sobra sin otra pista: causas habituales de cuando sobra', strpos($t, 'Sobra $20.000 en efectivo') !== false && strpos($t, 'vuelto de menos') !== false, $t);
$t = $texto(cierre(30000, 27000));
revisar('falta sin otra pista: causas habituales de cuando falta', strpos($t, 'vuelto de más') !== false, $t);
$t = $texto(cierre(30000, 30000 - 2000 + 2000, array(), array('ingresos' => 3000, 'propinas_desde_caja' => 1500)));
revisar('cuadrada con ingresos y propinas: nada', $t === '', $t);
$t = $texto(cierre(31500, 30000, array(), array('fondo' => 0, 'efectivo_ventas' => 30000, 'ingresos' => 3000, 'propinas_desde_caja' => 1500)));
revisar('lo esperado nombra ingresos y propinas pagadas', strpos($t, 'ventas en efectivo $30.000 - propinas a garzones $1.500 + ingresos $3.000 = $31.500') !== false, $t);

echo "Otras formas de pago:\n";
$t = $texto(cierre(10000, 15000, array(array('TARJETA', 20000, 15000))));
revisar('sobra en efectivo lo que falta en tarjeta: venta registrada con tarjeta y pagada en efectivo',
	strpos($t, 'En total la caja cuadra') === 0 && strpos($t, 'se registró con TARJETA y se pagó en efectivo') !== false && substr_count($t, 'TARJETA') === 2, $t);
$t = $texto(cierre(10000, 6000, array(array('TRANSFERENCIA', 0, 4000))));
revisar('falta en efectivo lo que sobra en transferencia: venta registrada en efectivo y pagada con transferencia', strpos($t, 'se registró en efectivo y se pagó con TRANSFERENCIA') !== false, $t);
$t = $texto(cierre(10000, 10000, array(array('TARJETA', 20000, 18000))));
revisar('solo falta en tarjeta: revisar los vouchers', $t === 'Falta $2.000 en TARJETA: el sistema registra $20.000 y se declararon $18.000. Revisa los comprobantes (vouchers o transferencias) o si una venta quedó con esta forma de pago por error.', $t);
$t = $texto(cierre(10000, 10000, array(array('TARJETA', 20000, 21000))));
revisar('solo sobra en tarjeta', strpos($t, 'Sobra $1.000 en TARJETA') === 0, $t);

echo $fallas ? "$fallas de $total pruebas de la explicación de la diferencia fallaron\n" : "OK: $total pruebas de la explicación de la diferencia sin fallas\n";
exit($fallas ? 1 : 0);
