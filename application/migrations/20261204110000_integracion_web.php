<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110000 (antes 20261204030000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 03:00:00
 *
 * Fase 1 de la integración con el tótem (TotemOne) y el monitor de cocina: sistemas vinculados y códigos de vinculación.
 *
 * - integracion_web: un sistema externo vinculado (hoy tipo 'totem'). Guarda solo el HMAC de su clave
 *   (rwi_<id>_<localizador>_<secreto>, ver libraries/IntegracionClaves.php) y sus últimos 4 caracteres para mostrarlos.
 *   alcances: lista separada por comas. url_retorno + clave_retorno_cifrada: la API de ese sistema para avisarle cambios
 *   (la clave cifrada con RESTO_INTEGRACION_KEY). Revocar = activo false + revocado.
 * - codigo_vinculo_web: código de 6 caracteres que muestra Herramientas > Integraciones; vale 10 minutos y un solo uso.
 *
 * Tablas nuevas con "_web": el POS de escritorio no las usa. Idempotente (IF NOT EXISTS). Funciona en PostgreSQL 10.
 */
class Migration_integracion_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.integracion_web (
            id_integracion serial PRIMARY KEY,
            tipo varchar(10) NOT NULL DEFAULT 'totem',
            nombre varchar(80) NOT NULL DEFAULT '',
            id_sucursal_intranet integer NOT NULL DEFAULT 0,
            id_control_caja integer NOT NULL DEFAULT 0,
            clave_hash char(64) NOT NULL,
            clave_ultimos4 varchar(4) NOT NULL DEFAULT '',
            alcances varchar(200) NOT NULL DEFAULT '',
            url_retorno varchar(300) NOT NULL DEFAULT '',
            clave_retorno_cifrada text,
            activo boolean NOT NULL DEFAULT true,
            ultimo_uso timestamp with time zone,
            ultima_ip varchar(64) NOT NULL DEFAULT '',
            creado timestamp with time zone NOT NULL DEFAULT now(),
            creado_por integer NOT NULL DEFAULT 0,
            revocado timestamp with time zone,
            revocado_por integer NOT NULL DEFAULT 0,
            CONSTRAINT integracion_web_clave_uk UNIQUE (clave_hash)
        )", 'CREATE TABLE integracion_web');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS integracion_web_tipo_idx ON public.integracion_web (tipo, activo)", 'índice integracion_web.tipo');
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.codigo_vinculo_web (
            codigo char(6) PRIMARY KEY,
            tipo varchar(10) NOT NULL DEFAULT 'totem',
            id_sucursal_intranet integer NOT NULL DEFAULT 0,
            nombre varchar(80) NOT NULL DEFAULT '',
            vence timestamp with time zone NOT NULL,
            usado timestamp with time zone,
            id_integracion integer NOT NULL DEFAULT 0,
            creado timestamp with time zone NOT NULL DEFAULT now(),
            creado_por integer NOT NULL DEFAULT 0
        )", 'CREATE TABLE codigo_vinculo_web');
        $this->ejecutar("CREATE INDEX IF NOT EXISTS codigo_vinculo_web_vence_idx ON public.codigo_vinculo_web (vence)", 'índice codigo_vinculo_web.vence');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('integracion_web', 'clave_hash'), array('integracion_web', 'revocado_por'), array('codigo_vinculo_web', 'usado')) as $c) {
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
