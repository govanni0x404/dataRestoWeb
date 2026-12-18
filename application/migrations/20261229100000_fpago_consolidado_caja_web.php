<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261229100000
 * Timestamp: 2026-12-29 10:00:00
 *
 * v1.125.0 (pedido del usuario: "quita 'Completar solos los pagos con tarjeta y otros', eso se toma desde las formas de
 * pago: que se llame 'Es consolidado en caja'; marcada, el monto de las ventas de esa forma de pago sale en el recuadro
 * del cierre de caja; desmarcada sale en 0 para que el cajero lo añada"):
 *  - fpago.es_consolidado_caja_web (DEFAULT true: las formas que cree el POS de escritorio vienen marcadas, como antes).
 *  - Cada forma de pago toma lo que tenía Configuraciones > "Completar solos los pagos con tarjeta y otros"
 *    (configuracion.mostrar_recaudacion_cierre_no_efectivo; vacía = marcada): el cierre sigue igual en cada local.
 * No aplica al efectivo (se cuenta en caja, cierre ciego) ni a cortesías y créditos (no se rinden / los pone el sistema).
 *
 * Columna nueva con "_web": el POS de escritorio no la usa. Una sentencia por llamada (Regla 9). PostgreSQL 10+.
 */
class Migration_fpago_consolidado_caja_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('fpago', 'id_fpago')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla fpago. Se reintenta en la próxima ejecución.');
        }
        $nueva = !$this->existe('fpago', 'es_consolidado_caja_web');
        $this->ejecutar("ALTER TABLE public.fpago ADD COLUMN IF NOT EXISTS es_consolidado_caja_web boolean DEFAULT true", 'ADD COLUMN fpago.es_consolidado_caja_web');
        // Solo la primera vez (si se reintenta con la columna ya creada, no se pisa lo que el usuario haya elegido)
        if ($nueva && $this->existe('configuracion', 'mostrar_recaudacion_cierre_no_efectivo')) {
            $this->ejecutar("UPDATE public.fpago SET es_consolidado_caja_web = COALESCE((SELECT mostrar_recaudacion_cierre_no_efectivo FROM public.configuracion LIMIT 1), true)",
                'UPDATE fpago.es_consolidado_caja_web desde configuracion');
        }
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('fpago', 'es_consolidado_caja_web')) {
            throw new RuntimeException(__METHOD__ . ': falta fpago.es_consolidado_caja_web después de crearla. Se reintenta en la próxima ejecución.');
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
