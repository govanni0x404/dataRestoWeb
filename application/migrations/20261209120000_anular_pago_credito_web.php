<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Anular un pago de crédito en la Caja (pestaña Créditos), v1.67.0.
 * El pago no se borra: queda marcado como anulado, con quién, cuándo y por qué. Sus ventas vuelven a quedar como deuda
 * y deja de sumar en el cierre de la caja.
 * Solo agrega columnas con valor por defecto: los pagos existentes quedan vigentes. Compatible con PostgreSQL 10.
 * La migración se puede volver a ejecutar.
 */
class Migration_anular_pago_credito_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('pago_credito_cliente', 'id_pago_credito')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla pago_credito_cliente. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.pago_credito_cliente ADD COLUMN IF NOT EXISTS anulado boolean NOT NULL DEFAULT false',
            'ADD COLUMN pago_credito_cliente.anulado');
        $this->ejecutar('ALTER TABLE public.pago_credito_cliente ADD COLUMN IF NOT EXISTS fecha_anulacion timestamp',
            'ADD COLUMN pago_credito_cliente.fecha_anulacion');
        $this->ejecutar('ALTER TABLE public.pago_credito_cliente ADD COLUMN IF NOT EXISTS id_usuario_anula integer',
            'ADD COLUMN pago_credito_cliente.id_usuario_anula');
        $this->ejecutar('ALTER TABLE public.pago_credito_cliente ADD COLUMN IF NOT EXISTS motivo_anulacion varchar(200)',
            'ADD COLUMN pago_credito_cliente.motivo_anulacion');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array('anulado', 'fecha_anulacion', 'id_usuario_anula', 'motivo_anulacion') as $col) {
            if (!$this->existe('pago_credito_cliente', $col)) {
                throw new RuntimeException(__METHOD__ . ": falta pago_credito_cliente.$col después de crearla. " .
                    'No se marca como aplicada: se reintenta en la próxima ejecución.');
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
