<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110100 (antes 20261204040000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 04:00:00
 *
 * Fase 2 (monitor de cocina): cada destino de impresión dice si sus comandas van al monitor (KDS) y a qué estación.
 * - kds_activo_web: el destino va al monitor. "Sale en: Monitor" además marca la columna existente sin_impresion
 *   (que ya respetan la caja web y la app): así nadie la imprime. "Papel y monitor" deja sin_impresion como está.
 * - kds_estacion_web: código de la estación en el KDS (PAR, FRI, BEB...); vacío = la estación por defecto del KDS.
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_kds_destino_impresion_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("ALTER TABLE public.dimpresion ADD COLUMN IF NOT EXISTS kds_activo_web boolean DEFAULT false", 'ADD COLUMN dimpresion.kds_activo_web');
        $this->ejecutar("ALTER TABLE public.dimpresion ADD COLUMN IF NOT EXISTS kds_estacion_web character varying(10)", 'ADD COLUMN dimpresion.kds_estacion_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('dimpresion', 'kds_activo_web'), array('dimpresion', 'kds_estacion_web')) as $c) {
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
