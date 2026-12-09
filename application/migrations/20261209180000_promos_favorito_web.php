<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261209180000
 * Timestamp: 2026-12-09 18:00:00
 *
 * v1.69.0 (pedido del usuario: "las promos quiero ponerlas en favoritos igual, tanto las normales y de sushi, y salga en
 * la caja"): cada promo tiene su casilla "Favorito en la Caja" en Carta > Promos y en Promos Sushi.
 *  - promo_web.favorito_web        boolean  (NULL = no; el código lee favorito_web IS TRUE)
 *  - promo_sushi_web.favorito_web  boolean
 * Va en las tablas de las promos (no en producto.favorito, que es la estrella de los productos de la Carta), para que
 * promos y productos queden separados.
 *
 * Sin DEFAULT (Regla 3). Solo se hace el ALTER si falta la columna. Idempotente. Funciona en PostgreSQL 10 (VPS).
 * El código no asume que corrió (revisa las columnas): sin ellas, las promos no salen en Favoritos, como antes.
 */
class Migration_promos_favorito_web extends CI_Migration
{
    public function up()
    {
        foreach (array('promo_web', 'promo_sushi_web') as $t) {
            if (!$this->tabla($t)) continue;   // la base aún no tiene ese tipo de promo: la tabla se crea con su migración
            if (!$this->existe($t, 'favorito_web')) {
                $this->ejecutar("ALTER TABLE public.$t ADD COLUMN IF NOT EXISTS favorito_web boolean", "ADD COLUMN $t.favorito_web");
            }
            if (!$this->existe($t, 'favorito_web')) {
                throw new RuntimeException(__METHOD__ . ": falta $t.favorito_web después de crearla. Se reintenta en la próxima ejecución.");
            }
        }
    }

    private function tabla($tabla)
    {
        $q = $this->db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ?", array($tabla));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && (int) $fila->n > 0;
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
