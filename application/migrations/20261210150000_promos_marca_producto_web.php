<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261210150000
 * Timestamp: 2026-12-10 15:00:00
 *
 * v1.71.0 (pedido del usuario: "crea un campo nuevo en producto, no uses ese espack, crea uno nuevo para las promos
 * normales, y para las promos de sushi"): en producto queda marcado qué fila es una promo.
 *  - producto.es_promo_web        boolean  (NULL = no; el código lee IS TRUE): promo normal (Carta > Promos), sus datos
 *    en promo_web y promo_producto_web.
 *  - producto.es_promo_sushi_web  boolean  (NULL = no): promo de sushi (Carta > Promos Sushi), sus datos en promo_sushi_web.
 * Las promos que ya existen se marcan según su tabla. Su código de barras pasa a 'PROMO-<id>' / 'SUSHI-<id>' solo si es
 * uno automático (numérico y no mayor que el id más alto: el criterio de Mproductos::obtenerSiguienteCodigoBarra). Un
 * código propio (ej. un EAN) no se toca. Así las promos ya no gastan números del correlativo de la Carta; los huecos que
 * ya quedaron no se rellenan.
 *
 * No toca producto.espack (es del sistema anterior), id_producto, ventas, boletas ni precios.
 * Reemplaza a 20261210120000_promos_espack_web, que no llegó a publicarse (usaba espack). Una base de desarrollo que la
 * alcanzó a correr queda con espack = true en sus promos: esta migración no lo revierte (no sabe cuáles tenía antes).
 * Sin DEFAULT (Regla 3). IF NOT EXISTS aunque el if ya esté (Regla 9). Idempotente. Funciona en PostgreSQL 10 (VPS).
 * El código no asume que corrió: sin las columnas reconoce las promos por sus tablas, como antes.
 */
class Migration_promos_marca_producto_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('producto')) return;
        foreach (array('promo_web' => array('es_promo_web', 'PROMO-'), 'promo_sushi_web' => array('es_promo_sushi_web', 'SUSHI-')) as $t => $d) {
            list($col, $prefijo) = $d;
            if (!$this->existe('producto', $col)) {
                $this->ejecutar("ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS $col boolean", "ADD COLUMN producto.$col");
            }
            if (!$this->existe('producto', $col)) {
                throw new RuntimeException(__METHOD__ . ": falta producto.$col después de crearla. Se reintenta en la próxima ejecución.");
            }
            if (!$this->tabla($t)) continue;   // la base aún no tiene ese tipo de promo
            $this->ejecutar("UPDATE public.producto SET $col = true
                WHERE id_producto IN (SELECT id_producto FROM public.$t) AND $col IS NOT TRUE", "marcar $col");
            $this->ejecutar("UPDATE public.producto SET cbarra = '$prefijo' || id_producto
                WHERE id_producto IN (SELECT id_producto FROM public.$t)
                  AND trim(cbarra) ~ '^[0-9]{1,18}$'
                  AND trim(cbarra)::bigint <= (SELECT COALESCE(MAX(id_producto), 0) FROM public.producto)
                  AND NOT EXISTS (SELECT 1 FROM public.producto o WHERE o.cbarra = '$prefijo' || producto.id_producto)",
                "código de barras de $t");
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
