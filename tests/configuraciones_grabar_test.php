<?php
/**
 * v1.79.1: Configuraciones > Grabar con una base de cliente que rechaza un campo (columna antigua del POS con otra regla).
 * Antes: error 500 genérico y no se grababa nada. Ahora: se graba lo demás y el aviso dice qué campo y por qué.
 * Simula la base del cliente con una restricción que rechaza "Bodega de mermas" en SIN DEFINIR (0) y la quita al final.
 * Graba en la base: correr SOLO contra una COPIA, por ejemplo
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d prueba_garzon" php tests/configuraciones_grabar_test.php http://127.0.0.1:8020/index.php COPIA
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA') { echo "Esta prueba graba en la base: agrega COPIA como segundo argumento (solo contra una copia)\n"; exit(1); }
$psql = getenv('PRUEBA_PSQL') ?: '';
if ($psql === '') { echo "(Sin PRUEBA_PSQL no se puede revisar la base: no se corrió la prueba)\nOK: 0 pruebas de grabar configuraciones (omitida)\n"; exit(0); }
function uno($q) { return trim((string)shell_exec($GLOBALS['psql'] . ' -At -c ' . escapeshellarg($q) . ' 2>&1')); }

entrar();
$antes = uno('SELECT minutos_bloqueo_reserva_web FROM configuracion LIMIT 1');
$bodega = uno('SELECT COALESCE(id_bodega_merma_inventario, 0) FROM configuracion LIMIT 1');
uno('UPDATE configuracion SET id_bodega_merma_inventario = NULL');
uno('ALTER TABLE configuracion ADD CONSTRAINT prueba_bodega_merma CHECK (id_bodega_merma_inventario IS NULL OR id_bodega_merma_inventario <> 0)');

echo "Base que rechaza un campo:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('id_bodega_merma_inventario' => '0', 'minutos_bloqueo_reserva_web' => '7'));
$r = json($b);
revisar('no es un error 500', $c === 200, "código $c " . substr($b, 0, 200));
revisar('responde "parcial"', ($r['status'] ?? '') === 'parcial', $b);
revisar('el aviso nombra el campo rechazado', strpos($r['mensaje'] ?? '', 'configuracion.id_bodega_merma_inventario') !== false, $r['mensaje'] ?? '');
revisar('y dice el motivo de la base', strpos($r['mensaje'] ?? '', 'prueba_bodega_merma') !== false, $r['mensaje'] ?? '');
revisar('lo demás sí quedó grabado', uno('SELECT minutos_bloqueo_reserva_web FROM configuracion LIMIT 1') === '7');

echo "Sin campos rechazados:\n";
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('minutos_bloqueo_reserva_web' => '8'));
revisar('graba normal', $c === 200 && (json($b)['status'] ?? '') === 'success', "código $c $b");
revisar('con el valor nuevo', uno('SELECT minutos_bloqueo_reserva_web FROM configuracion LIMIT 1') === '8');

echo "tipo_auth_dte como número (base de cliente donde la columna es de otro sistema, v1.79.3):\n";
$tipoAntes = uno('SELECT data_type FROM information_schema.columns WHERE table_name = \'configuracion\' AND column_name = \'tipo_auth_dte\'');
$valorAntes = uno('SELECT tipo_auth_dte FROM configuracion LIMIT 1');
uno('ALTER TABLE configuracion ALTER COLUMN tipo_auth_dte TYPE integer USING NULL');
uno('UPDATE configuracion SET tipo_auth_dte = 2');
list($c, $b) = pedir(BASE . '/Configuraciones/guardar', array('tipo_auth_dte' => 'basic', 'minutos_bloqueo_reserva_web' => '9'));
revisar('graba sin aviso de error', $c === 200 && (json($b)['status'] ?? '') === 'success', "código $c $b");
revisar('no toca la columna del otro sistema', uno('SELECT tipo_auth_dte FROM configuracion LIMIT 1') === '2');
revisar('y lo demás se grabó', uno('SELECT minutos_bloqueo_reserva_web FROM configuracion LIMIT 1') === '9');
list($c, $html) = abrirPagina(BASE . '/Configuraciones');
revisar('la pantalla lo explica y no deja cambiarlo', $c === 200 && strpos($html, 'la usa otro sistema') !== false && preg_match('/id="cboTipoAuthDte"[^>]*disabled/', $html), "código $c");
uno('ALTER TABLE configuracion ALTER COLUMN tipo_auth_dte TYPE ' . ($tipoAntes === 'character varying' ? 'varchar(10)' : 'varchar(10)') . ' USING NULL');
uno('UPDATE configuracion SET tipo_auth_dte = ' . ($valorAntes === '' ? 'NULL' : "'" . str_replace("'", '', $valorAntes) . "'"));
list($c, $html) = abrirPagina(BASE . '/Configuraciones');
revisar('con la columna de texto se puede elegir como siempre', $c === 200 && !preg_match('/id="cboTipoAuthDte"[^>]*disabled/', $html) && strpos($html, 'la usa otro sistema') === false);

uno('ALTER TABLE configuracion DROP CONSTRAINT prueba_bodega_merma');
uno("UPDATE configuracion SET minutos_bloqueo_reserva_web = " . ($antes === '' ? 'NULL' : (int)$antes) . ", id_bodega_merma_inventario = " . ((int)$bodega ?: 'NULL'));
terminar('grabar configuraciones');
