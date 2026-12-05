<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110500 (antes 20261204050000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 05:00:00
 *
 * Fase 4 de la integración con el tótem (TotemOne). Un pedido del tótem por fila, con el uuid de TotemOne como llave:
 * el mismo pedido enviado dos veces (reintento) devuelve lo ya registrado en vez de vender otra vez.
 * - pago: pagado (cobrado en el tótem: venta directa con boleta) o caja (paga en la caja: venta en espera).
 * - estado: registrado, pago_pendiente, en_caja, anulado, error. El de cocina (en preparación, listo) se lee del monitor.
 * - venta.origen_web: 'totem' en las ventas que registra la API del tótem (la caja web no lo pone).
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_totem_pedido_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.totem_pedido_web (
            uuid character varying(80) NOT NULL,
            id_integracion integer NOT NULL DEFAULT 0,
            numero character varying(20),
            pago character varying(10) NOT NULL DEFAULT 'pagado',
            medio character varying(30),
            estado character varying(20) NOT NULL DEFAULT 'registrado',
            id_venta integer,
            id_venta_espera integer,
            folio bigint,
            total integer NOT NULL DEFAULT 0,
            cuerpo jsonb,
            respuesta jsonb,
            creado timestamp with time zone NOT NULL DEFAULT now(),
            actualizado timestamp with time zone NOT NULL DEFAULT now(),
            CONSTRAINT totem_pedido_web_pk PRIMARY KEY (uuid)
        )", 'CREATE TABLE totem_pedido_web');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS ix_totem_pedido_web_venta ON public.totem_pedido_web (id_venta)", 'INDEX venta');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS ix_totem_pedido_web_espera ON public.totem_pedido_web (id_venta_espera)", 'INDEX espera');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS ix_totem_pedido_web_creado ON public.totem_pedido_web (id_integracion, creado)", 'INDEX creado');
        $this->ejecutar("ALTER TABLE public.venta ADD COLUMN IF NOT EXISTS origen_web character varying(12)", 'ADD COLUMN venta.origen_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('totem_pedido_web', 'uuid'), array('totem_pedido_web', 'respuesta'), array('venta', 'origen_web')) as $c) {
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
