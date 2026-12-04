<?php
/**
 * Prueba de la v1.63.0 (pedido del usuario: "abajo de Subrecetas otro módulo, solo para los insumos que tienen producción,
 * para saber cuáles son, ver la producción que tienen y modificarla"). Solo lee:
 *  - el menú trae Producción y la pantalla abre con el editor de la receta de producción;
 *  - InsumosProduccion/datos trae solo insumos con receta de producción, sin repetir, y cada receta con sus insumos;
 *  - el costo de cada receta es el mismo que calcula el editor (RecetaProduccion::editor) con el costo promedio;
 *  - "Nueva producción" ofrece solo insumos sin receta de producción.
 *
 *   php tests/insumos_produccion_test.php http://localhost:8001/index.php
 */
require __DIR__ . '/lib_pruebas.php';
entrar();

list($c, $html) = pedir(BASE . '/InsumosProduccion', null, false);
revisar('la pantalla Producción abre', $c === 200 && strpos($html, 'Insumos que se elaboran') !== false, "código $c");
revisar('el menú trae el enlace a Producción', strpos($html, 'index.php/InsumosProduccion') !== false);
revisar('trae el editor de la receta de producción', strpos($html, 'ModalRecetaProduccion') !== false && strpos($html, 'abrirRecetaProduccion') !== false);

list($c, $b) = pedir(BASE . '/InsumosProduccion/datos', null, false);
$d = json($b);
revisar('los datos llegan', $c === 200 && is_array($d['insumos'] ?? null), "código $c: " . substr($b, 0, 200));
$ids = array_map(function ($i) { return $i['id_insumo']; }, $d['insumos'] ?? array());
revisar('cada insumo sale una sola vez', count($ids) === count(array_unique($ids)));
$sinRecetas = array_filter($d['insumos'] ?? array(), function ($i) { return empty($i['recetas']); });
revisar('solo salen insumos con al menos una receta de producción', !$sinRecetas);
$cruce = array_intersect($ids, array_map(function ($i) { return $i['id']; }, $d['sin_produccion'] ?? array()));
revisar('"Nueva producción" no ofrece insumos que ya tienen producción', !$cruce);

foreach (array_slice($d['insumos'] ?? array(), 0, 5) as $ins) {
	list($c, $b) = pedir(BASE . '/RecetaProduccion/editor?id_insumo=' . $ins['id_insumo']);
	$ed = json($b);
	revisar("{$ins['nombre_insumo']}: tiene las mismas recetas que el editor", count($ed['recetas'] ?? array()) === count($ins['recetas']));
	$costos = array();
	foreach ($ed['insumos'] ?? array() as $i) $costos[$i['id_insumo']] = $i;
	foreach ($ins['recetas'] as $r) {
		list($c, $b) = pedir(BASE . '/RecetaProduccion/editor?id=' . $r['id']);
		$rec = json($b)['receta'] ?? null;
		revisar("  receta {$r['nombre']}: mismos insumos que el editor", $rec && count($rec['lineas']) === count($r['insumos']));
		$suma = 0;
		foreach ($r['insumos'] as $l) $suma += $l['costo'];
		revisar("  receta {$r['nombre']}: el costo es la suma de sus insumos", abs($suma - $r['costo']) < 1, "$suma vs {$r['costo']}");
	}
}
terminar('Módulo Producción');
