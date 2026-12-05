<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110600 (antes 20261204051000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 05:10:00
 *
 * Fase 4: qué se ve en el tótem (Herramientas > Integraciones > Tótem).
 * - familia.totem_visible_web (por defecto sí) y familia.totem_orden_web (orden en el tótem; vacío = por nombre).
 * - producto.totem_visible_web: NULL = lo que diga su familia; true / false = el producto manda.
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_totem_catalogo_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("ALTER TABLE public.familia ADD COLUMN IF NOT EXISTS totem_visible_web boolean DEFAULT true", 'ADD COLUMN familia.totem_visible_web');
        $this->ejecutar("ALTER TABLE public.familia ADD COLUMN IF NOT EXISTS totem_orden_web integer", 'ADD COLUMN familia.totem_orden_web');
        $this->ejecutar("ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS totem_visible_web boolean", 'ADD COLUMN producto.totem_visible_web');
        foreach (array(array('familia', 'totem_visible_web'), array('familia', 'totem_orden_web'), array('producto', 'totem_visible_web')) as $c) {
            if (!$this->existe($c[0], $c[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$c[0]}.{$c[1]} después de crearla. Se reintenta en la próxima ejecución.");
            }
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
