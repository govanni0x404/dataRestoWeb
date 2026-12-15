<?php
/**
 * Multisucursal, v1.96.2. La sucursal pertenece al usuario en la intranet; solo DATAMAULE cambia de sucursal.
 * Ejecuta el escenario completo en un PostgreSQL temporal, sin modificar la base de la web instalada.
 *
 *   php tests/multisucursal_test.php /ruta/al/respaldo.dump
 *   PRUEBA_MULTISUCURSAL_RESPALDO=/ruta/al/respaldo.dump php tests/todas.php URL COPIA
 */
$respaldo = getenv('PRUEBA_MULTISUCURSAL_RESPALDO') ?: ($argv[1] ?? '');
if (!is_file($respaldo)) {
    fwrite(STDERR, "Indica un respaldo local: php tests/multisucursal_test.php /ruta/al/respaldo.dump\n");
    exit(1);
}
$cmd = 'python3 ' . escapeshellarg(__DIR__ . '/una_base/ejecutar.py') . ' --respaldo ' . escapeshellarg($respaldo);
if (in_array('--sin-navegador', $argv, true)) $cmd .= ' --sin-navegador';
passthru($cmd, $codigo);
exit($codigo);
