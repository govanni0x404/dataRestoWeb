<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110400 (antes 20261204043000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 04:30:00
 *
 * Fase 2 (decisión del 04-12-2026: la cocina ve el número de atención y el folio). Contador diario por sucursal para la
 * venta directa y el tótem.
 * - numero_atencion_web: (fecha, sucursal) => último número entregado ese día. Se toma con UPDATE ... RETURNING dentro
 *   de la transacción de la venta: dos cajas a la vez no repiten número.
 * - venta.numero_atencion_web: el número de la venta ("45"; en el tótem, el de TotemOne: "A-117").
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_numero_atencion_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.numero_atencion_web (
            fecha date NOT NULL,
            id_sucursal_intranet integer NOT NULL DEFAULT 0,
            ultimo integer NOT NULL DEFAULT 0,
            CONSTRAINT numero_atencion_web_pk PRIMARY KEY (fecha, id_sucursal_intranet)
        )", 'CREATE TABLE numero_atencion_web');
        $this->ejecutar("ALTER TABLE public.venta ADD COLUMN IF NOT EXISTS numero_atencion_web character varying(20)", 'ADD COLUMN venta.numero_atencion_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('numero_atencion_web', 'ultimo'), array('venta', 'numero_atencion_web')) as $c) {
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
