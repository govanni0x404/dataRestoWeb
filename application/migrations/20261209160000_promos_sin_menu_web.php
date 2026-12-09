<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261209160000
 * Timestamp: 2026-12-09 16:00:00
 *
 * v1.68.0 (pedido del usuario: "las promos normales, y de sushi, tamaños, todo es diferente a los menús, es uno u otro"):
 * las promos normales creadas antes de v1.41.0 se guardaban como un MENÚ (tablas menu / categoria_menu /
 * detalle_categoria_menu). Desde v1.41.0 sus productos están en promo_producto_web y ese menú quedó no vigente, pero
 * seguía en la tabla menu (ej. "PROMO 1" salía en Productos > Menús). Aquí:
 *  1. Se borra el menú que quedó de cada promo normal (con sus categorías y sus productos de categoría), solo si:
 *     - la promo ya tiene sus productos en promo_producto_web (no se pierde nada),
 *     - ningún producto de la Carta usa ese menú (producto.id_menu),
 *     - ninguna otra tabla apunta a sus categorías (categoria_producto / producto_cambio).
 *  2. Se quita promo_web.id_menu: la promo ya no tiene ninguna unión con los menús.
 *  Las ventas ya grabadas no se tocan (no apuntan a estas tablas). Las promos de sushi y los tamaños nunca usaron menús.
 *
 * Idempotente. Funciona en PostgreSQL 10 (VPS). El código no asume que corrió (revisa la columna).
 */
class Migration_promos_sin_menu_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('promo_web') || !$this->existe('promo_web', 'id_menu')) {
            return;   // ya corrió, o la base no tiene promos normales
        }
        $hayMenus = $this->tabla('menu') && $this->tabla('categoria_menu') && $this->tabla('detalle_categoria_menu');
        if ($hayMenus) {
            $tieneProductos = $this->tabla('promo_producto_web');
            if (!$tieneProductos) {
                throw new RuntimeException(__METHOD__ . ': falta promo_producto_web. Se reintenta en la próxima ejecución.');
            }
            // Qué menús son sobras de promos (y se pueden borrar sin perder nada)
            $otras = '';
            if ($this->existe('categoria_producto', 'id_categoria_menu')) {
                $otras .= ' AND NOT EXISTS (SELECT 1 FROM public.categoria_producto x JOIN public.categoria_menu c ON c.id_categoria_menu = x.id_categoria_menu WHERE c.id_menu = w.id_menu)';
            }
            if ($this->existe('producto_cambio', 'id_categoria_menu')) {
                $otras .= ' AND NOT EXISTS (SELECT 1 FROM public.producto_cambio x JOIN public.categoria_menu c ON c.id_categoria_menu = x.id_categoria_menu WHERE c.id_menu = w.id_menu)';
            }
            $sobras = "SELECT DISTINCT w.id_menu FROM public.promo_web w
                WHERE COALESCE(w.id_menu, 0) > 0
                  AND EXISTS (SELECT 1 FROM public.promo_producto_web pp WHERE pp.id_producto_promo = w.id_producto)
                  AND NOT EXISTS (SELECT 1 FROM public.producto p WHERE COALESCE(p.id_menu, 0) = w.id_menu)" . $otras;

            $this->db->trans_begin();
            try {
                $this->ejecutar("CREATE TEMP TABLE promos_menus_sobra ON COMMIT DROP AS $sobras", 'menús que sobran');
                $n = (int)$this->ejecutar('SELECT count(*) AS n FROM promos_menus_sobra', 'contar')->row()->n;
                $this->ejecutar('DELETE FROM public.detalle_categoria_menu WHERE id_categoria_menu IN
                    (SELECT id_categoria_menu FROM public.categoria_menu WHERE id_menu IN (SELECT id_menu FROM promos_menus_sobra))', 'DELETE detalle_categoria_menu');
                $d = $this->db->affected_rows();
                $this->ejecutar('DELETE FROM public.categoria_menu WHERE id_menu IN (SELECT id_menu FROM promos_menus_sobra)', 'DELETE categoria_menu');
                $c = $this->db->affected_rows();
                $this->ejecutar('DELETE FROM public.menu WHERE id_menu IN (SELECT id_menu FROM promos_menus_sobra)', 'DELETE menu');
                $m = $this->db->affected_rows();
                $this->ejecutar('UPDATE public.promo_web SET id_menu = 0 WHERE id_menu IN (SELECT id_menu FROM promos_menus_sobra)', 'UPDATE promo_web');
                $this->db->trans_commit();
            } catch (Throwable $e) {
                $this->db->trans_rollback();
                throw $e;
            }
            log_message('info', __CLASS__ . ": menús de promos borrados: $m (de $n), categorías: $c, productos de categoría: $d");

            // Si alguna promo antigua aún depende de su menú (no se pasó a promo_producto_web), no se quita la unión
            $pendiente = $this->ejecutar('SELECT count(*) AS n FROM public.promo_web WHERE COALESCE(id_menu, 0) > 0', 'pendientes')->row();
            if ((int)$pendiente->n > 0) {
                log_message('error', __CLASS__ . ': ' . (int)$pendiente->n . ' promo(s) aún unidas a un menú: promo_web.id_menu se mantiene.');
                return;
            }
        }
        $this->ejecutar('ALTER TABLE public.promo_web DROP COLUMN IF EXISTS id_menu', 'DROP COLUMN promo_web.id_menu');
        if ($this->existe('promo_web', 'id_menu')) {
            throw new RuntimeException(__METHOD__ . ': promo_web.id_menu sigue después de quitarla. Se reintenta en la próxima ejecución.');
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
