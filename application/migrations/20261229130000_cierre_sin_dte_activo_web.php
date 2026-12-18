<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261229130000
 * Timestamp: 2026-12-29 13:00:00
 *
 * v1.125.3 (pedido del usuario: "lo de documentos pendientes de envío al SII, que vaya activo por defecto igual"):
 * Configuraciones > Cierre de caja > "No cerrar la caja con documentos pendientes de envío al SII"
 * (configuracion.cierre_sin_dte_pendiente_web, migración 20261202150000):
 *  - DEFAULT true (una base nueva la trae encendida);
 *  - se enciende una vez en las bases existentes (después cada local la puede apagar; esta migración no vuelve a correr).
 * Una sentencia por llamada (Regla 9). PostgreSQL 10+.
 */
class Migration_cierre_sin_dte_activo_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'cierre_sin_dte_pendiente_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.cierre_sin_dte_pendiente_web (migración 20261202150000). Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.configuracion ALTER COLUMN cierre_sin_dte_pendiente_web SET DEFAULT true', 'SET DEFAULT configuracion.cierre_sin_dte_pendiente_web');
        $this->ejecutar('UPDATE public.configuracion SET cierre_sin_dte_pendiente_web = true WHERE cierre_sin_dte_pendiente_web IS DISTINCT FROM true', 'UPDATE configuracion.cierre_sin_dte_pendiente_web');
        // Regla 7: comprobar
        $q = $this->db->query('SELECT count(*) AS n FROM public.configuracion WHERE cierre_sin_dte_pendiente_web IS DISTINCT FROM true');
        if (!$q || (int)$q->row()->n !== 0) {
            throw new RuntimeException(__METHOD__ . ': la opción sigue apagada. Se reintenta en la próxima ejecución.');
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
