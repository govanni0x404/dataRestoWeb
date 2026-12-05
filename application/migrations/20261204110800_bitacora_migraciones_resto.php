<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110800 (antes 20261204060000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 06:00:00
 *
 * Bitácora de migraciones en la base (como migracion_aplicada de mipdv_web), para Configuraciones > Migraciones.
 * MigracionesResto anota aquí cada migración aplicada o fallida: cuándo, cuánto duró, versión antes y después, quién
 * y desde dónde la lanzó, el hash del archivo y el error completo. Antes solo quedaba en application/logs del
 * servidor donde corrió.
 *
 * - Tabla propia de resportesResto (migracion_aplicada_resto): si la base la comparte con miPDV, no se mezcla con su
 *   migracion_aplicada (mismo criterio que migrations_resto).
 * - Idempotente (IF NOT EXISTS). Regla 7: se comprueba en el catálogo antes de darse por aplicada.
 */
class Migration_bitacora_migraciones_resto extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.migracion_aplicada_resto (
            id               bigserial PRIMARY KEY,
            version          bigint        NOT NULL,
            nombre_archivo   varchar(255)  NOT NULL DEFAULT '',
            hash_archivo     varchar(32)   NOT NULL DEFAULT '',
            resultado        varchar(8)    NOT NULL,
            origen           varchar(32)   NOT NULL DEFAULT '',
            mensaje          text          NOT NULL DEFAULT '',
            duracion_ms      integer       NOT NULL DEFAULT 0,
            version_antes    bigint,
            version_despues  bigint,
            aplicada_en      timestamp     NOT NULL DEFAULT now(),
            usuario_nombre   varchar(120)  NOT NULL DEFAULT '',
            remote_ip        varchar(64)   NOT NULL DEFAULT ''
        )", 'CREATE TABLE migracion_aplicada_resto');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_migracion_aplicada_resto_fecha ON public.migracion_aplicada_resto (aplicada_en DESC)',
            'INDEX migracion_aplicada_resto (aplicada_en)');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_migracion_aplicada_resto_version ON public.migracion_aplicada_resto (version)',
            'INDEX migracion_aplicada_resto (version)');
        $this->ejecutar("COMMENT ON TABLE public.migracion_aplicada_resto IS 'resportesResto: bitácora de migraciones (MigracionesResto)'",
            'COMMENT migracion_aplicada_resto');

        foreach (array('id', 'version', 'nombre_archivo', 'resultado', 'origen', 'mensaje', 'duracion_ms', 'aplicada_en', 'usuario_nombre') as $c) {
            if (!$this->existe('migracion_aplicada_resto', $c)) {
                throw new RuntimeException(__METHOD__ . ": falta migracion_aplicada_resto.$c después de crearla. Se reintenta en la próxima ejecución.");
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
        // No destructivo a propósito: se perdería la historia de las migraciones de la base.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
