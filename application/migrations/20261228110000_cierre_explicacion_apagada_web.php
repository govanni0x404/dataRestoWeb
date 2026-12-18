<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261228110000
 * Timestamp: 2026-12-28 11:00:00
 *
 * v1.124.1 (pedido del usuario: "pon que por defecto vaya desmarcada"): "Explicar la diferencia" del cierre
 * (configuracion.ver_explicacion_diferencia_cierre_web, migración 20261228100000) pasa a venir apagada:
 *  - DEFAULT false para las bases nuevas;
 *  - se apaga una vez en las que ya la tenían (se creó el mismo día, encendida por defecto: nadie la eligió aún).
 *    Quien la quiera la marca en Configuraciones > Cierre de caja.
 * Solo corre una vez (CI3 la marca como aplicada). Una sentencia por llamada (Regla 9). PostgreSQL 10+.
 */
class Migration_cierre_explicacion_apagada_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'ver_explicacion_diferencia_cierre_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.ver_explicacion_diferencia_cierre_web (migración 20261228100000). Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar("ALTER TABLE public.configuracion ALTER COLUMN ver_explicacion_diferencia_cierre_web SET DEFAULT false", 'SET DEFAULT false');
        $this->ejecutar("UPDATE public.configuracion SET ver_explicacion_diferencia_cierre_web = false WHERE ver_explicacion_diferencia_cierre_web IS DISTINCT FROM false", 'UPDATE a false');
        // Regla 7: comprobar antes de darse por aplicada
        $q = $this->db->query("SELECT count(*) AS n FROM public.configuracion WHERE ver_explicacion_diferencia_cierre_web IS DISTINCT FROM false");
        $f = ($q && method_exists($q, 'row')) ? $q->row() : null;
        if (!$f || (int)$f->n > 0) {
            throw new RuntimeException(__METHOD__ . ': ver_explicacion_diferencia_cierre_web sigue encendida. Se reintenta en la próxima ejecución.');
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
