<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261211100000
 * Timestamp: 2026-12-11 10:00:00
 *
 * v1.73.0, SEGUNDA PARTE (pedido del usuario: "siento que la tabla promo_web está demás ... revisa promos de sushi igual"):
 * borra lo que quedó de más después de 20261210180000 (primera parte), que pasó esos datos a producto.
 *  - DROP TABLE promo_web: la promo es el producto con es_promo_web, promo_elegir_web y favorito.
 *  - promo_sushi_web: DROP COLUMN vigente (va en producto.vigente), favorito_web (va en producto.favorito) y
 *    fecha_creacion (nadie la usaba). promo_sushi_web y promo_sushi_opcion_web siguen: tienen la configuración real.
 *
 * Antes de borrar, vuelve a copiar a producto lo que falte (por si una promo se grabó entre las dos partes con un archivo
 * viejo): las migraciones corren en orden, así que 20261210180000 ya corrió antes que esta.
 * Ninguna tabla ni vista depende de promo_web (solo su llave primaria). IF EXISTS: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_quitar_promo_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('producto')) return;
        $conElegir   = $this->existe('producto', 'promo_elegir_web');
        $conFavorito = $this->existe('producto', 'favorito');
        $conMarca    = $this->existe('producto', 'es_promo_web');
        $conMarcaSu  = $this->existe('producto', 'es_promo_sushi_web');
        if (!$conElegir || !$conMarca || !$conMarcaSu) {
            // Sin la primera parte no se borra nada: se perderían datos. Se reintenta en la próxima ejecución.
            throw new RuntimeException(__METHOD__ . ': falta la migración 20261210180000 (producto.promo_elegir_web / es_promo_web). No se borra nada.');
        }

        if ($this->tabla('promo_web')) {
            $this->ejecutar('UPDATE public.producto SET es_promo_web = true
                WHERE id_producto IN (SELECT id_producto FROM public.promo_web) AND es_promo_web IS NOT TRUE', 'marcar es_promo_web');
            if ($this->existe('promo_web', 'elegir')) {
                $this->ejecutar('UPDATE public.producto p SET promo_elegir_web = w.elegir FROM public.promo_web w
                    WHERE w.id_producto = p.id_producto AND COALESCE(w.elegir, 0) > 0 AND p.promo_elegir_web IS NULL', 'copiar promo_web.elegir');
            }
            if ($conFavorito && $this->existe('promo_web', 'favorito_web')) {
                $this->ejecutar('UPDATE public.producto p SET favorito = true FROM public.promo_web w
                    WHERE w.id_producto = p.id_producto AND w.favorito_web IS TRUE AND p.favorito IS NULL', 'copiar promo_web.favorito_web');
            }
            $this->ejecutar('DROP TABLE IF EXISTS public.promo_web', 'DROP TABLE promo_web');
        }

        if ($this->tabla('promo_sushi_web')) {
            $this->ejecutar('UPDATE public.producto SET es_promo_sushi_web = true
                WHERE id_producto IN (SELECT id_producto FROM public.promo_sushi_web) AND es_promo_sushi_web IS NOT TRUE', 'marcar es_promo_sushi_web');
            if ($conFavorito && $this->existe('promo_sushi_web', 'favorito_web')) {
                $this->ejecutar('UPDATE public.producto p SET favorito = true FROM public.promo_sushi_web s
                    WHERE s.id_producto = p.id_producto AND s.favorito_web IS TRUE AND p.favorito IS NULL', 'copiar promo_sushi_web.favorito_web');
            }
            foreach (array('vigente', 'favorito_web', 'fecha_creacion') as $col) {
                if ($this->existe('promo_sushi_web', $col)) {
                    $this->ejecutar("ALTER TABLE public.promo_sushi_web DROP COLUMN IF EXISTS $col", "DROP COLUMN promo_sushi_web.$col");
                }
            }
        }

        if ($this->tabla('promo_web')) {
            throw new RuntimeException(__METHOD__ . ': promo_web sigue existiendo después de borrarla. Se reintenta en la próxima ejecución.');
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
        // No destructivo a propósito: los datos ya están en producto. Si hiciera falta, va en una migración nueva.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
