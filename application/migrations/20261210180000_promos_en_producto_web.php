<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261210180000
 * Timestamp: 2026-12-10 18:00:00
 *
 * v1.72.0, PRIMERA PARTE (pedido del usuario: "siento que la tabla promo_web está demás ... revisa promos de sushi igual"):
 * los datos de la cabecera de la promo pasan al producto de la promo.
 *  - producto.promo_elegir_web  integer  (NULL o 0 = promo fija; N = el cliente elige N), desde promo_web.elegir.
 *  - producto.favorito          (ya existe, migración 20261110190000)  "Favorito en la Caja" de la promo, desde
 *    promo_web.favorito_web y promo_sushi_web.favorito_web.
 *  - producto.vigente           una promo de sushi apagada en promo_sushi_web.vigente queda apagada en producto (la Caja
 *    pedía las dos; ahora solo producto.vigente).
 *  - es_promo_web / es_promo_sushi_web: se vuelven a marcar por si alguna promo no quedó marcada (20261210150000).
 *
 * No borra nada: el código nuevo ya no lee promo_web ni promo_sushi_web.vigente / favorito_web / fecha_creacion, pero
 * los sigue actualizando, por si queda un archivo viejo en el servidor. La SEGUNDA PARTE (otra migración, cuando todos
 * los servidores tengan la v1.72.0) borra promo_web y esas 3 columnas de promo_sushi_web.
 *
 * Sin DEFAULT (Regla 3). IF NOT EXISTS aunque el if ya esté (Regla 9). Idempotente: cada UPDATE solo toca lo que falta.
 * Funciona en PostgreSQL 10 (VPS).
 */
class Migration_promos_en_producto_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('producto')) return;
        if (!$this->existe('producto', 'promo_elegir_web')) {
            $this->ejecutar('ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS promo_elegir_web integer', 'ADD COLUMN producto.promo_elegir_web');
        }
        if (!$this->existe('producto', 'promo_elegir_web')) {
            throw new RuntimeException(__METHOD__ . ': falta producto.promo_elegir_web después de crearla. Se reintenta en la próxima ejecución.');
        }
        foreach (array('es_promo_web', 'es_promo_sushi_web') as $col) {   // por si la base no pasó por 20261210150000
            if (!$this->existe('producto', $col)) {
                $this->ejecutar("ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS $col boolean", "ADD COLUMN producto.$col");
            }
        }
        $conFavorito = $this->existe('producto', 'favorito');

        if ($this->tabla('promo_web')) {
            $this->ejecutar('UPDATE public.producto SET es_promo_web = true
                WHERE id_producto IN (SELECT id_producto FROM public.promo_web) AND es_promo_web IS NOT TRUE', 'marcar es_promo_web');
            if ($this->existe('promo_web', 'elegir')) {
                $this->ejecutar('UPDATE public.producto p SET promo_elegir_web = w.elegir FROM public.promo_web w
                    WHERE w.id_producto = p.id_producto AND COALESCE(w.elegir, 0) > 0 AND p.promo_elegir_web IS DISTINCT FROM w.elegir',
                    'copiar promo_web.elegir');
            }
            if ($conFavorito && $this->existe('promo_web', 'favorito_web')) {
                $this->ejecutar('UPDATE public.producto p SET favorito = true FROM public.promo_web w
                    WHERE w.id_producto = p.id_producto AND w.favorito_web IS TRUE AND p.favorito IS NOT TRUE', 'copiar promo_web.favorito_web');
            }
        }
        if ($this->tabla('promo_sushi_web')) {
            $this->ejecutar('UPDATE public.producto SET es_promo_sushi_web = true
                WHERE id_producto IN (SELECT id_producto FROM public.promo_sushi_web) AND es_promo_sushi_web IS NOT TRUE', 'marcar es_promo_sushi_web');
            if ($conFavorito && $this->existe('promo_sushi_web', 'favorito_web')) {
                $this->ejecutar('UPDATE public.producto p SET favorito = true FROM public.promo_sushi_web s
                    WHERE s.id_producto = p.id_producto AND s.favorito_web IS TRUE AND p.favorito IS NOT TRUE', 'copiar promo_sushi_web.favorito_web');
            }
            if ($this->existe('promo_sushi_web', 'vigente')) {
                $this->ejecutar('UPDATE public.producto p SET vigente = false FROM public.promo_sushi_web s
                    WHERE s.id_producto = p.id_producto AND s.vigente IS FALSE AND p.vigente IS TRUE', 'copiar promo_sushi_web.vigente');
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
