<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204230000
 * Timestamp: 2026-12-04 23:00:00
 *
 * Sucursal del pedido de mesa (cotizacion.id_sucursal_intranet_web), pedido de Carlos: los garzones pueden tomar pedidos
 * desde la app sin que haya una caja abierta, y entonces el monitor de cocina (KDS) no sabía a qué sucursal mandarlos.
 * Al grabar el pedido se guarda la sucursal de la caja (Control de cajas) o, sin caja, la sucursal con que inició sesión
 * el usuario (web) o el garzón (app). Libraries/Kds_resto.php la usa si el recinto de la mesa no tiene sucursal.
 *
 * - Columna nueva con "_web": el POS de escritorio no la usa ni la necesita (sus pedidos quedan en NULL, como hoy).
 * - Idempotente (ADD COLUMN IF NOT EXISTS). Regla 7: se comprueba en el catálogo. down no destructivo.
 */
class Migration_cotizacion_sucursal_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar('ALTER TABLE public.cotizacion ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer', 'ADD COLUMN cotizacion.id_sucursal_intranet_web');
        $this->ejecutar("COMMENT ON COLUMN public.cotizacion.id_sucursal_intranet_web IS 'DataRestoWeb: sucursal (intranet) donde se tomó el pedido: la de la caja o la del usuario sin caja'",
            'COMMENT cotizacion.id_sucursal_intranet_web');
        if (!$this->existe('cotizacion', 'id_sucursal_intranet_web')) {
            throw new RuntimeException(__METHOD__ . ': falta cotizacion.id_sucursal_intranet_web después de crearla. Se reintenta en la próxima ejecución.');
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
        // No destructivo a propósito: se perdería la sucursal de los pedidos ya tomados.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
