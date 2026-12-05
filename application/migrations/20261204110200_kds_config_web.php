<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110200 (antes 20261204041000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 04:10:00
 *
 * Fase 2 (monitor de cocina, multisucursal): un vínculo con el KDS por sucursal de la intranet (0 = toda la base).
 * - kds_config_web: URL del KDS, clave de la fuente y secreto del webhook cifrados con RESTO_INTEGRACION_KEY (con los
 *   últimos 4 a la vista), local del KDS, casillas por canal, estaciones leídas del KDS, último envío bueno y error.
 *   activo_desde: al activar, solo se envían comandas desde ese momento (no las de las horas anteriores).
 * - recinto.id_sucursal_intranet_web: la sucursal de las mesas de ese recinto (para saber a qué KDS va la comanda).
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_kds_config_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.kds_config_web (
            id_kds_config serial PRIMARY KEY,
            id_sucursal_intranet integer NOT NULL DEFAULT 0,
            activo boolean NOT NULL DEFAULT false,
            url_api character varying(200) NOT NULL DEFAULT '',
            clave_cifrada text,
            clave_ultimos4 character varying(4) NOT NULL DEFAULT '',
            secreto_webhook_cifrado text,
            local_nombre character varying(80) NOT NULL DEFAULT '',
            local_codigo character varying(40) NOT NULL DEFAULT '',
            canal_mesas boolean NOT NULL DEFAULT true,
            canal_directa boolean NOT NULL DEFAULT true,
            canal_delivery boolean NOT NULL DEFAULT true,
            canal_totem boolean NOT NULL DEFAULT true,
            estaciones jsonb NOT NULL DEFAULT '[]'::jsonb,
            vinculado timestamp with time zone,
            activo_desde timestamp with time zone,
            vinculado_por integer NOT NULL DEFAULT 0,
            ultimo_ok timestamp with time zone,
            ultimo_error text,
            ultimo_error_en timestamp with time zone,
            CONSTRAINT kds_config_web_sucursal_uk UNIQUE (id_sucursal_intranet)
        )", 'CREATE TABLE kds_config_web');
        $this->ejecutar("ALTER TABLE public.recinto ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer", 'ADD COLUMN recinto.id_sucursal_intranet_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('kds_config_web', 'secreto_webhook_cifrado'), array('kds_config_web', 'canal_totem'), array('kds_config_web', 'activo_desde'), array('recinto', 'id_sucursal_intranet_web')) as $c) {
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
