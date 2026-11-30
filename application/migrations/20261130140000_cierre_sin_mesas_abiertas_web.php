<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261130140000
 * Timestamp: 2026-11-30 14:00:00
 *
 * No cerrar la caja con mesas abiertas (pedido del usuario, 30-11-2026, v1.57.0). Configuraciones > Cierre de caja >
 * "No cerrar la caja con mesas abiertas": marcada, la caja no se cierra mientras quede una mesa con pedido (hay que
 * cobrarla o anularla antes); sin marcar, se cierra igual y el pedido se cobra en el turno siguiente (como antes).
 *
 * - configuracion.cierre_sin_mesas_abiertas_web, APAGADA por defecto (lo pidió el usuario): la caja se sigue cerrando
 *   como hasta ahora hasta que alguien la marque.
 *
 * Nombre con "_web": la tabla la comparte el POS de escritorio, que no la usa. Tabla de una fila: el DEFAULT no pesa.
 * Idempotente (IF NOT EXISTS). Funciona en PostgreSQL 10 (VPS). El código no asume que corrió (Mcaja::configuracion).
 */
class Migration_cierre_sin_mesas_abiertas_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS cierre_sin_mesas_abiertas_web boolean DEFAULT false',
            'ADD COLUMN configuracion.cierre_sin_mesas_abiertas_web');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'cierre_sin_mesas_abiertas_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.cierre_sin_mesas_abiertas_web después de crearla. ' .
                'No se marca como aplicada: se reintenta en la próxima ejecución.');
        }
    }

    private function existe($tabla, $columna)
    {
        $q = $this->db->query(
            "SELECT count(*) AS n FROM information_schema.columns
              WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
            array($tabla, $columna));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && (int) $fila->n > 0;
    }

    /** Regla 7: con db_debug en false query() no lanza, devuelve FALSE: se revisa y se lanza. */
    private function ejecutar($sql, $etiqueta)
    {
        $tag = __CLASS__;
        $resultado = null;
        $errorSql  = '';
        try {
            $resultado = $this->db->query($sql);
        } catch (Throwable $e) {
            $resultado = false;
            $errorSql  = $e->getMessage();
        }
        if ($resultado === false) {
            if ($errorSql === '' && method_exists($this->db, 'error')) {
                $err = $this->db->error();
                $errorSql = is_array($err) && !empty($err['message']) ? $err['message'] : 'sin detalle';
            }
            throw new RuntimeException("$tag: $etiqueta no se aplicó: $errorSql");
        }
        return $resultado;
    }

    public function down()
    {
        // No destructivo a propósito. Si hiciera falta, va en una migración nueva.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
