<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261225100000
 * Timestamp: 2026-12-25 10:00:00
 *
 * v1.115.0 (pedido del usuario: "que de ahora en adelante se configure así, no para los que están, sino para los que se
 * carguen desde ahora"): configuracion.rol_intranet_web. Encendida, los permisos de la web salen del rol que trae la
 * intranet (mismos números que la tabla rol: 1 GERENCIA, 2 ADMINISTRACION, 3 CAJERO, 4 GARZON) en vez del rol del usuario
 * local al que la intranet asocia la cuenta (usuario.id_rol). Ver permisos_web_helper: rol_efectivo_web().
 *
 * - Columna nueva: en false (las bases que ya usan la web siguen igual).
 * - Base nueva para la web (nunca vendió con la Caja web: ninguna venta 'CAJA WEB'): queda en true. Solo cuando la
 *   columna se crea en esta ejecución: si ya estaba, no se toca lo que se eligió en Configuraciones.
 *
 * Columna con "_web": el POS de escritorio no la usa. Idempotente. PostgreSQL 10+.
 */
class Migration_rol_intranet_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $nueva = !$this->existe('configuracion', 'rol_intranet_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS rol_intranet_web boolean DEFAULT false", 'ADD COLUMN configuracion.rol_intranet_web');
        if ($nueva) {
            $this->ejecutar("UPDATE public.configuracion SET rol_intranet_web = true
                WHERE NOT EXISTS (SELECT 1 FROM public.venta WHERE nombre_computador = 'CAJA WEB')", 'UPDATE configuracion.rol_intranet_web (base nueva)');
        }
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'rol_intranet_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.rol_intranet_web después de crearla. Se reintenta en la próxima ejecución.');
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
