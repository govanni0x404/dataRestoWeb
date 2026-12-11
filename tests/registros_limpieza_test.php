<?php
/**
 * v1.80.1: el registro se limpia solo (core/MY_Log.php). Corre sin la web, en una carpeta temporal:
 *
 *   php tests/registros_limpieza_test.php
 *
 * - Los archivos de más de RESTO_LOG_DIAS días se borran con la primera anotación del día; los recientes quedan.
 * - Pasado RESTO_LOG_MAX_MB, el archivo del día solo recibe errores; al triple ya no recibe nada.
 */
define('BASEPATH', __DIR__ . '/../system/');
define('APPPATH', __DIR__ . '/../application/');
$dir = sys_get_temp_dir() . '/reglimpieza_' . bin2hex(random_bytes(4)) . '/';
mkdir($dir);
function &get_config() { global $dir; static $c; $c = array('log_path' => $dir, 'log_threshold' => 4, 'log_file_extension' => '', 'log_file_permissions' => 0644, 'log_date_format' => 'Y-m-d H:i:s'); return $c; }
function config_item($k) { $c =& get_config(); return $c[$k] ?? null; }
function is_really_writable($f) { return is_writable($f); }
function is_php($v) { return version_compare(PHP_VERSION, $v, ">="); }
require BASEPATH . 'core/Log.php';
require APPPATH . 'core/MY_Log.php';

$ok = 0; $mal = 0;
function chequeo($c, $t) { global $ok, $mal; if ($c) { $ok++; echo "  OK   $t\n"; } else { $mal++; echo "  MAL  $t\n"; } }
function nueva() { $p = new ReflectionProperty('MY_Log', 'tamanoHoy'); $p->setAccessible(true); $p->setValue(null, null); return new MY_Log(); }

putenv('RESTO_LOG_DIAS=30');
putenv('RESTO_LOG_MAX_MB=1');
$viejo = $dir . 'log-' . date('Y-m-d', strtotime('-40 days')) . '.php';
$limite = $dir . 'log-' . date('Y-m-d', strtotime('-29 days')) . '.php';
$reciente = $dir . 'log-' . date('Y-m-d', strtotime('-2 days')) . '.php';
$otro = $dir . 'migraciones_202601.log';
foreach (array($viejo, $limite, $reciente, $otro) as $f) file_put_contents($f, 'x');
$hoy = $dir . 'log-' . date('Y-m-d') . '.php';

echo "Limpieza por días\n";
nueva()->write_log('error', 'primera del día');
chequeo(!is_file($viejo), 'borra el de hace 40 días');
chequeo(is_file($limite), 'guarda el de hace 29 días');
chequeo(is_file($reciente), 'guarda el de hace 2 días');
chequeo(is_file($otro), 'no toca otros archivos (migraciones)');
chequeo(is_file($hoy) && strpos(file_get_contents($hoy), 'primera del día [consola]') !== false, 'anota el error del día con su marca');

echo "Límite de tamaño (1 MB)\n";
$f = fopen($hoy, 'ab'); fwrite($f, str_repeat("DEBUG - relleno\n", 70000)); fclose($f);   // ~1,1 MB
clearstatcache();
$l = nueva();
$l->write_log('debug', 'zz_debug_sobre_limite');
$l->write_log('error', 'zz_error_sobre_limite');
$t = file_get_contents($hoy);
chequeo(strpos($t, 'zz_debug_sobre_limite') === false, 'sobre el límite ya no anota DEBUG');
chequeo(strpos($t, 'zz_error_sobre_limite') !== false, 'sobre el límite sigue anotando errores');
$f = fopen($hoy, 'ab'); fwrite($f, str_repeat("DEBUG - relleno\n", 140000)); fclose($f);   // > 3 MB
clearstatcache();
$antes = filesize($hoy);
nueva()->write_log('error', 'zz_error_lleno');
clearstatcache();
chequeo(filesize($hoy) === $antes, 'al triple del límite ya no anota nada (el disco no se llena)');

echo "Valores por defecto\n";
putenv('RESTO_LOG_DIAS'); putenv('RESTO_LOG_MAX_MB');
chequeo(MY_Log::dias() === 30 && MY_Log::maxBytes() === 20 * 1048576, '30 días y 20 MB si no se configura');
putenv('RESTO_LOG_DIAS=0'); putenv('RESTO_LOG_MAX_MB=abc');
chequeo(MY_Log::dias() === 30 && MY_Log::maxBytes() === 20 * 1048576, 'un valor inválido usa los de por defecto');

array_map('unlink', glob($dir . '*')); rmdir($dir);
echo "\n$ok OK, $mal MAL\n";
exit($mal ? 1 : 0);
