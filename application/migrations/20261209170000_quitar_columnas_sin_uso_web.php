<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261209170000
 * Timestamp: 2026-12-09 17:00:00
 *
 * v1.68.1 (pedido del usuario: "que borren las columnas que no se ocupen, de lo nuevo claro"): se quitan columnas que
 * crearon migraciones de la web (terminan en _web; el POS de escritorio no las conoce) y que ningún código usa ya:
 *  - agregados.valor_extra_web            (v1.35.0) el extra cobra el valor adicional del agregado desde la v1.35.1
 *  - agregados.id_categoria_agregado_web  (v1.35.0) la categoría está en producto.id_categoria_agregado_web desde la v1.35.1
 *  - producto.max_extras_web              (v1.35.0) el tope de extras está en configuracion.agregados_max_extras_web
 *  - configuracion.cierre_sin_mesas_abiertas_web (v1.57.0) desde la v1.66.11 nunca se cierra con mesas abiertas
 *    (sin casilla)
 * Revisado (09-12-2026): ninguna está en application/ ni assets/ fuera de las migraciones. No se tocan las llaves primarias,
 * las fechas de creación (se llenan solas) ni las columnas del POS de escritorio.
 *
 * Solo se ejecuta DROP si la columna existe (sin ALTER repetidos: cada ALTER toma la tabla entera).
 * Idempotente. Funciona en PostgreSQL 10 (VPS).
 */
class Migration_quitar_columnas_sin_uso_web extends CI_Migration
{
    private $columnas = array(
        array('agregados', 'valor_extra_web'),
        array('agregados', 'id_categoria_agregado_web'),
        array('producto', 'max_extras_web'),
        array('configuracion', 'cierre_sin_mesas_abiertas_web'),
    );

    public function up()
    {
        foreach ($this->columnas as $tc) {
            list($t, $c) = $tc;
            if (!$this->existe($t, $c)) continue;
            $this->ejecutar("ALTER TABLE public.$t DROP COLUMN IF EXISTS $c", "DROP COLUMN $t.$c");
            if ($this->existe($t, $c)) {
                throw new RuntimeException(__METHOD__ . ": $t.$c sigue después de quitarla. Se reintenta en la próxima ejecución.");
            }
            log_message('info', __CLASS__ . ": columna sin uso quitada: $t.$c");
        }
    }

    private function tabla($tabla)
    {
        $q = $this->db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?", array($tabla));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && (int) $fila->n > 0;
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
