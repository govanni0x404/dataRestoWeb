<?php
/**
 * v1.65.2: el nombre DATAMAULE abre Respaldos y Migraciones. Revisa que gerencia (otro usuario) no pueda crear, renombrar
 * ni modificar un usuario DATAMAULE, y que el propio DATAMAULE sí. ¡GRABA! Solo con una COPIA de la base:
 *   PRUEBA_PSQL="psql -h localhost -U postgres -d copia" php tests/usuario_datamaule_test.php http://localhost:8011/index.php COPIA
 * Crea el usuario 9988 GERENTE PRUEBA (gerencia) en la copia. Supone que DATAMAULE es el usuario 1.
 */
require __DIR__ . '/lib_pruebas.php';
if (($argv[2] ?? '') !== 'COPIA' || !getenv('PRUEBA_PSQL')) {
	echo "Esta prueba graba. Córrela solo contra una COPIA de la base, con PRUEBA_PSQL apuntando a esa copia.\n";
	exit(1);
}
shell_exec(getenv('PRUEBA_PSQL') . ' -At -c ' . escapeshellarg("DELETE FROM usuario WHERE id_usuario = 9988; INSERT INTO usuario (id_usuario, nombre_usuario, clave, esadmin, esgarzon, id_rol, vigente) VALUES (9988, 'GERENTE PRUEBA', '98765', true, false, 1, true)") . ' 2>&1');
entrar(9988);   // GERENTE PRUEBA (gerencia, pero no DATAMAULE)
list($c, $b) = pedir(BASE . '/Usuario/grabarNuevoUsuario', array('prod' => array('nombre_usuario' => 'Datamaule', 'clave_usuario' => '55443', 'clave_confirmar' => '55443', 'id_rol' => 1, 'vigente' => 'true')));
revisar('gerencia no puede crear un usuario "Datamaule"', strpos($b, 'reservado') !== false, $b);
list($c, $b) = pedir(BASE . '/Usuario/editarUsuario', array('prod' => array('id_usuario' => 1, 'nombre_usuario' => 'DATAMAULE', 'clave_usuario' => '', 'id_rol' => 1, 'vigente' => 'false')));
revisar('gerencia no puede modificar ni dar de baja al usuario DATAMAULE', strpos($b, 'solo lo puede modificar') !== false, $b);
list($c, $b) = pedir(BASE . '/Usuario/editarUsuario', array('prod' => array('id_usuario' => 9988, 'nombre_usuario' => 'DATAMAULE ', 'clave_usuario' => '', 'id_rol' => 1, 'vigente' => 'true')));
revisar('ni renombrarse a sí mismo como DATAMAULE', strpos($b, 'reservado') !== false, $b);
list($c, ) = pedir(BASE . '/Configuraciones/migraciones');
revisar('y no ve Migraciones (403)', $c === 403, "código $c");
list($c, ) = pedir(BASE . '/Configuraciones/respaldos');
revisar('ni Respaldos (403)', $c === 403, "código $c");
list($c, $b) = pedir(BASE . '/Usuario/editarUsuario', array('prod' => array('id_usuario' => 9988, 'nombre_usuario' => 'GERENTE PRUEBA 2', 'clave_usuario' => '', 'id_rol' => 1, 'vigente' => 'true')));
revisar('pero sí puede modificar a otros usuarios normales', strpos($b, 'error') === false, $b);
entrar(1);      // DATAMAULE
list($c, $b) = pedir(BASE . '/Usuario/editarUsuario', array('prod' => array('id_usuario' => 1, 'nombre_usuario' => 'DATAMAULE', 'clave_usuario' => '', 'id_rol' => 1, 'vigente' => 'true')));
revisar('DATAMAULE sí puede modificar su usuario', strpos($b, 'error') === false, $b);
list($c, ) = pedir(BASE . '/Configuraciones/migraciones');
revisar('y ve Migraciones (200)', $c === 200, "código $c");
terminar('usuario DATAMAULE reservado');
