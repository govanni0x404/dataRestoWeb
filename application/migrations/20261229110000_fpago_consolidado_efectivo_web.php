<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261229110000
 * Timestamp: 2026-12-29 11:00:00
 *
 * v1.125.1 (usuario: "tengo en efectivo marcado, pero en caja no sale el dinero en el recuadro de efectivo"): ahora
 * "Es consolidado en caja" también vale para el efectivo, y marcado quita el cierre ciego (el recuadro "Efectivo contado"
 * trae lo que debería haber). La migración 20261229100000 dejó el efectivo marcado en todos los locales, cuando para
 * él la casilla no hacía nada: se desmarca una vez, para que ningún local pierda el cierre ciego sin elegirlo.
 * Efectivo = configuracion.vueltofpago (la forma del vuelto) o, si no hay, la que se llama EFECTIVO (como Mcaja::esEfectivo).
 * Una sentencia por llamada (Regla 9). PostgreSQL 10+.
 */
class Migration_fpago_consolidado_efectivo_web extends CI_Migration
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
        $donde = $vuelto > 0 ? 'id_fpago = ' . $vuelto : "nombre_fpago ILIKE '%EFECTIVO%'";
        $this->ejecutar("UPDATE public.fpago SET es_consolidado_caja_web = false WHERE $donde", 'UPDATE fpago efectivo sin consolidar');
        // Regla 7: comprobar
        $q = $this->db->query("SELECT count(*) AS n FROM public.fpago WHERE ($donde) AND es_consolidado_caja_web IS NOT FALSE");
        if (!$q || (int)$q->row()->n !== 0) {
            throw new RuntimeException(__METHOD__ . ': el efectivo sigue marcado como consolidado. Se reintenta en la próxima ejecución.');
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
