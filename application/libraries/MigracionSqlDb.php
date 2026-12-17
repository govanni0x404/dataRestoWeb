<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.118.0 (pedido del usuario: "ver las migraciones que dieron error y su SQL, para copiarlo y ejecutarlo directo en la
 * base"). Conexión aparte que corre el up() de una migración, anota el SQL que ejecuta y al final DESHACE TODO (ROLLBACK).
 *
 * Por qué una transacción normal y no de solo lectura: las migraciones comprueban en el catálogo que cada cambio quedó
 * hecho (Regla 7) antes de seguir. Con solo lectura esa comprobación fallaba y el SQL quedaba cortado en la primera
 * sentencia. Aquí cada paso se ejecuta de verdad dentro de la transacción (así la migración ve lo anterior y llega al
 * final) y nada queda guardado porque termina en ROLLBACK.
 *
 *  - Cada consulta corre en un SAVEPOINT. Se anota todo lo que no sea una lectura (SELECT/SHOW/EXPLAIN sin setval ni
 *    nextval). Una escritura que falla se anota igual, marcada, porque es la que hay que correr a mano.
 *  - CREATE/DROP INDEX CONCURRENTLY no se puede en una transacción: se anota tal cual y se responde TRUE.
 *  - BEGIN/COMMIT/ROLLBACK y trans_*() de la migración no se ejecutan (un COMMIT guardaría los cambios).
 *  - lock_timeout 3 s (si la tabla está ocupada, falla en vez de esperar y frenar la Caja) y statement_timeout 20 s.
 *
 * No se carga con $this->load->library(): lo usa MigracionesResto::sqlDe con require_once, cuando el driver de
 * PostgreSQL ya está cargado (extiende CI_DB_postgre_driver para que load->dbforge() lo acepte).
 */
class MigracionSqlDb extends CI_DB_postgre_driver
{
	/** @var string[] SQL que la migración ejecuta, en orden */
	public $sentencias = array();

	/** @var string último error (la migración lo pide con error()) */
	private $ultimoError = '';

	private $enCurso = false;

	public function empezar()
	{
		$this->db_debug = FALSE;
		$this->save_queries = FALSE;
		$this->initialize();
		if (!$this->conn_id) return false;
		if ($this->_execute('BEGIN') === false) return false;
		$this->enCurso = true;
		$this->_execute("SET LOCAL lock_timeout = '3s'");
		$this->_execute("SET LOCAL statement_timeout = '20s'");
		return true;
	}

	/** Deshace todo lo que corrió la migración y cierra la conexión. */
	public function terminar()
	{
		if ($this->conn_id) {
			if ($this->enCurso) @$this->_execute('ROLLBACK');
			$this->enCurso = false;
			$this->close();
		}
	}

	private static function esLectura($sql)
	{
		if (preg_match('/\b(setval|nextval)\s*\(/i', $sql)) return false;
		if (preg_match('/^(SELECT|SHOW|EXPLAIN|VALUES|TABLE)\b/i', $sql)) return true;
		// WITH ... SELECT sin INSERT/UPDATE/DELETE adentro
		return (bool)preg_match('/^WITH\b/i', $sql) && !preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $sql);
	}

	public function query($sql, $binds = FALSE, $return_object = NULL)
	{
		if ($binds !== FALSE) {
			$sql = $this->compile_binds($sql, $binds);
		}
		$sql = trim((string)$sql);
		$limpio = ltrim(preg_replace('#^(\s+|--[^\n]*(\n|$)|/\*.*?\*/)+#s', '', $sql));
		if (preg_match('/^(BEGIN|COMMIT|ROLLBACK|START\s+TRANSACTION|END|SAVEPOINT|RELEASE|ABORT)\b/i', $limpio)) {
			return TRUE;
		}
		$lectura = self::esLectura($limpio);
		// Sin parent::query(): ese anota cada error como "Query error" en el registro del servidor
		$this->_execute('SAVEPOINT migracion_sql');
		$r = @$this->_execute($sql);
		if ($r === FALSE) {
			$msg = $this->conn_id ? trim((string)pg_last_error($this->conn_id)) : '';
			$this->_execute('ROLLBACK TO SAVEPOINT migracion_sql');
			if (preg_match('/transaction block|bloque de transacci/i', $msg)) {
				$this->sentencias[] = $sql;   // CONCURRENTLY: no corre en una transacción; a mano sí
				$this->ultimoError = '';
				return TRUE;
			}
			if (!$lectura) {
				$this->sentencias[] = '-- OJO: al armar este SQL, la siguiente sentencia dio error en esta base:' . "\n-- "
					. str_replace("\n", "\n-- ", mb_substr($msg, 0, 500)) . "\n" . $sql;
			}
			$this->ultimoError = $msg;
			return FALSE;
		}
		$this->_execute('RELEASE SAVEPOINT migracion_sql');
		$this->ultimoError = '';
		if (!$lectura) $this->sentencias[] = $sql;
		$this->result_id = $r;
		if (!is_bool($return_object)) $return_object = !$this->is_write_type($sql);
		if (!$return_object) return TRUE;
		$driver = $this->load_rdriver();
		return new $driver($this);
	}

	public function error()
	{
		return array('code' => '', 'message' => $this->ultimoError);
	}

	// La transacción la maneja empezar()/terminar(): las de la migración no se tocan
	public function trans_start($test_mode = FALSE) { return TRUE; }
	public function trans_begin($test_mode = FALSE) { return TRUE; }
	public function trans_complete() { return TRUE; }
	public function trans_commit() { return TRUE; }
	public function trans_rollback() { return TRUE; }
	public function trans_status() { return TRUE; }
}
