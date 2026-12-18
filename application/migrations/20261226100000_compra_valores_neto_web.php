<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261226100000
 * Timestamp: 2026-12-26 10:00:00
 *
 * v1.119.0 (pedido del usuario: "en compras, opción de ingresar los valores con neto o con IVA"):
 * configuracion.compra_valores_neto_web, cómo viene elegida la pantalla Compras: 0 = valores con IVA (como siempre),
 * 1 = valores netos (sin IVA ni impuesto adicional). Se cambia en Configuraciones > Valores por defecto > Compras y en
 * cada compra. La compra se sigue grabando con IVA (detalle_compra.bruto_*): el POS de escritorio la lee igual que antes.
 *
 * Columna nueva con "_web": el POS de escritorio no la usa. Idempotente (IF NOT EXISTS). Una sola sentencia (Regla 9).
 * PostgreSQL 10+.
 */
class Migration_compra_valores_neto_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS compra_valores_neto_web integer DEFAULT 0", 'ADD COLUMN configuracion.compra_valores_neto_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'compra_valores_neto_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.compra_valores_neto_web después de crearla. Se reintenta en la próxima ejecución.');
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
