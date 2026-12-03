<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261202150000
 * Timestamp: 2026-12-02 15:00:00
 *
 * Documentos pendientes de envío al SII (pedido del usuario, 02-12-2026, v1.61.0):
 *
 * - configuracion.cierre_sin_dte_pendiente_web: Configuraciones > Cierre de caja > "No cerrar la caja con documentos
 *   pendientes de envío al SII". Sin DEFAULT: NULL = apagada, la caja se cierra como hasta ahora (solo avisa).
 * - dte_envio_web: registro de cada intento de emisión ante el proveedor (Cloud Apps / SimpleFactura): fecha, si
 *   resultó, folio, código HTTP, el mensaje y lo que respondió el proveedor (recortado). Lo ve la Caja en
 *   Ventas > "Ver envíos" para saber por qué no tomó folio. No guarda lo que se envía (ni claves).
 *
 * Nombres con "_web": la base la comparte el POS de escritorio, que no los usa.
 * Idempotente (IF NOT EXISTS). Funciona en PostgreSQL 10 (VPS). El código no asume que corrió (Mdte / Mcaja revisan).
 */
class Migration_dte_pendientes_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion') || !$this->existe('venta', 'id_venta')) {
            throw new RuntimeException(__METHOD__ . ': faltan las tablas configuracion o venta. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS cierre_sin_dte_pendiente_web boolean',
            'ADD COLUMN configuracion.cierre_sin_dte_pendiente_web');
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.dte_envio_web (
                id_envio serial PRIMARY KEY,
                id_venta integer NOT NULL,
                fecha timestamp without time zone NOT NULL DEFAULT now(),
                origen varchar(20) NOT NULL DEFAULT \'emision\',
                ok boolean NOT NULL DEFAULT false,
                folio integer NOT NULL DEFAULT 0,
                http integer NOT NULL DEFAULT 0,
                ms integer NOT NULL DEFAULT 0,
                mensaje varchar(500) NOT NULL DEFAULT \'\',
                respuesta text
            )', 'CREATE TABLE dte_envio_web');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS dte_envio_web_venta_idx ON public.dte_envio_web (id_venta, id_envio)',
            'CREATE INDEX dte_envio_web_venta_idx');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'cierre_sin_dte_pendiente_web') || !$this->existe('dte_envio_web', 'respuesta')) {
            throw new RuntimeException(__METHOD__ . ': faltan configuracion.cierre_sin_dte_pendiente_web o dte_envio_web después de crearlas. ' .
                'No se marca como aplicada: se reintenta en la próxima ejecución.');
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
