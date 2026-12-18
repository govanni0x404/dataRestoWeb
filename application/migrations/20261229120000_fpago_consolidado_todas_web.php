<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261229120000
 * Timestamp: 2026-12-29 12:00:00
 *
 * v1.125.2 (pedido del usuario: "haz que el consolidado vaya activo para todos menos efectivo"): marca una vez
 * "Es consolidado en caja" en todas las formas de pago salvo el efectivo (el cierre trae escrito lo de tarjetas,
 * transferencias, etc.). El efectivo queda como lo dejó la migración 20261229110000 (desmarcado: cierre ciego).
 * Después cada local puede cambiarlo en Mantención > Formas de pago (esta migración no vuelve a correr).
 * Efectivo = configuracion.vueltofpago o, si no hay, el que se llama EFECTIVO (como Mcaja::esEfectivo).
 * Una sentencia por llamada (Regla 9). PostgreSQL 10+.
 */
class Migration_fpago_consolidado_todas_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('fpago', 'es_consolidado_caja_web')) {
            throw new RuntimeException(__METHOD__ . ': falta fpago.es_consolidado_caja_web (migración 20261229100000). Se reintenta en la próxima ejecución.');
        }
        $vuelto = 0;
        if ($this->existe('configuracion', 'vueltofpago')) {
            $r = $this->db->query('SELECT COALESCE(vueltofpago, 0) AS v FROM public.configuracion LIMIT 1')->row();
            $vuelto = $r ? (int)$r->v : 0;
        }
        $efectivo = $vuelto > 0 ? 'id_fpago = ' . $vuelto : "nombre_fpago ILIKE '%EFECTIVO%'";
        $this->ejecutar("UPDATE public.fpago SET es_consolidado_caja_web = true WHERE NOT ($efectivo)", 'UPDATE fpago consolidado salvo efectivo');
        // Regla 7: comprobar
        $q = $this->db->query("SELECT count(*) AS n FROM public.fpago WHERE NOT ($efectivo) AND es_consolidado_caja_web IS FALSE");
        if (!$q || (int)$q->row()->n !== 0) {
            throw new RuntimeException(__METHOD__ . ': quedan formas de pago sin consolidar. Se reintenta en la próxima ejecución.');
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
