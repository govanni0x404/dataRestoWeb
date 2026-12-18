<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261228100000
 * Timestamp: 2026-12-28 10:00:00
 *
 * v1.124.0 (pedido del usuario: "opciones para imprimir o no las ventas por familia y las ventas por documento, puede
 * que algunos clientes no las deseen. Y en los cierres, cuando haya diferencia, explicar de forma sencilla por qué"):
 * casillas de Configuraciones > Cierre de caja > "Qué sale en el cierre impreso" (ticket y PDF):
 *  - configuracion.ver_ventas_documento_cierre_web: sección "Ventas por documento".
 *  - configuracion.ver_ventas_familia_cierre_web: sección "Ventas por familia".
 *  - configuracion.ver_explicacion_diferencia_cierre_web: "¿Por qué la diferencia?" cuando la caja no cuadra.
 * Las tres en true: el cierre sigue saliendo como antes (más la explicación). Sin la columna, también se muestran.
 * v1.124.1: la explicación pasa a venir apagada (migración 20261228110000).
 *
 * Columnas nuevas con "_web": el POS de escritorio no las usa. Idempotente (IF NOT EXISTS). Una sentencia por llamada
 * (Regla 9). PostgreSQL 10+.
 */
class Migration_cierre_secciones_opcionales_web extends CI_Migration
{
    const COLUMNAS = array('ver_ventas_documento_cierre_web', 'ver_ventas_familia_cierre_web', 'ver_explicacion_diferencia_cierre_web');

    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        foreach (self::COLUMNAS as $c) {
            $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS $c boolean DEFAULT true", "ADD COLUMN configuracion.$c");
        }
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (self::COLUMNAS as $c) {
            if (!$this->existe('configuracion', $c)) {
                throw new RuntimeException(__METHOD__ . ": falta configuracion.$c después de crearla. Se reintenta en la próxima ejecución.");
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
