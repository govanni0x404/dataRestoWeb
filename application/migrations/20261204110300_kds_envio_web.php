<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110300 (antes 20261204042000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 04:20:00
 *
 * Fase 2 (monitor de cocina): cola de envío al KDS y marcas de lo ya enviado.
 * - kds_comanda_web: una comanda (mesa + hora de envío, o una venta directa) = un pedido en el KDS. accion: crear,
 *   actualizar (PUT con las líneas vigentes), anular o entregar. estado: pendiente, enviada, error (no se reintenta
 *   solo) o cerrada. intentos y proximo_intento: reintentos con espera creciente.
 * - kds_linea_web: qué línea (origen c = detalle_cotizacion, v = detalle_venta) ya está en qué comanda.
 * - kds_webhook_recibido_web: id de entrega (KDS-Delivery) de lo que mandó el KDS, para no aplicarlo dos veces.
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_kds_envio_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kds_comanda_web (
            id_kds_comanda bigserial PRIMARY KEY,
            clave character varying(80) NOT NULL,
            external_id character varying(100) NOT NULL,
            id_sucursal_intranet integer NOT NULL DEFAULT 0,
            origen character(1) NOT NULL,
            grupo integer NOT NULL DEFAULT 0,
            canal character varying(10) NOT NULL DEFAULT 'pos',
            accion character varying(12) NOT NULL DEFAULT 'crear',
            cuerpo jsonb,
            huella character varying(64) NOT NULL DEFAULT '',
            estado character varying(12) NOT NULL DEFAULT 'pendiente',
            intentos smallint NOT NULL DEFAULT 0,
            proximo_intento timestamp with time zone NOT NULL DEFAULT now(),
            ultimo_error text,
            kds_id character varying(40),
            kds_estado character varying(12),
            enviada boolean NOT NULL DEFAULT false,
            creado timestamp with time zone NOT NULL DEFAULT now(),
            actualizado timestamp with time zone NOT NULL DEFAULT now(),
            CONSTRAINT kds_comanda_web_clave_uk UNIQUE (clave),
            CONSTRAINT kds_comanda_web_external_uk UNIQUE (external_id)
        )", 'CREATE TABLE kds_comanda_web');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS kds_comanda_web_estado_idx ON public.kds_comanda_web (estado, proximo_intento)", 'índice kds_comanda_web.estado');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS kds_comanda_web_creado_idx ON public.kds_comanda_web (creado)", 'índice kds_comanda_web.creado');
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kds_linea_web (
            origen character(1) NOT NULL,
            id_detalle integer NOT NULL,
            id_kds_comanda bigint NOT NULL,
            CONSTRAINT kds_linea_web_pk PRIMARY KEY (origen, id_detalle)
        )", 'CREATE TABLE kds_linea_web');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS kds_linea_web_comanda_idx ON public.kds_linea_web (id_kds_comanda)", 'índice kds_linea_web.comanda');
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kds_webhook_recibido_web (
            id_entrega character varying(80) PRIMARY KEY,
            evento character varying(40) NOT NULL DEFAULT '',
            recibido timestamp with time zone NOT NULL DEFAULT now()
        )", 'CREATE TABLE kds_webhook_recibido_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('kds_comanda_web', 'enviada'), array('kds_linea_web', 'id_kds_comanda'), array('kds_webhook_recibido_web', 'recibido')) as $c) {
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
