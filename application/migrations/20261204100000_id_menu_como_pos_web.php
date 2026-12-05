<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204100000
 * Timestamp: 2026-12-04 10:00:00
 *
 * v1.61.8 (pedido del usuario, como el POS de escritorio): en un MENÚ, detalle_cotizacion.id_menu es el
 * id_detalle_cotizacion de la línea principal del menú, en ella misma y en cada plato elegido. La web guardaba ahí el
 * número del menú de la Carta (menu.id_menu) y unía los platos con id_detalle_menu_web. Esta migración pasa los pedidos
 * que ya grabó la web a la forma del POS:
 *  1. Línea principal (es_menu) grabada por la web con el número del menú de su producto → id_menu = su propio id.
 *  2. Plato del menú (es_detalle_menu) unido por id_detalle_menu_web a una línea principal ya pasada → id_menu = ese id.
 * No toca las promos (id_menu = 0, tablas propias) ni lo grabado por el POS. id_detalle_menu_web se deja como está
 * (no destructivo; la web ya no lo escribe para el menú).
 *
 * Idempotente (solo cambia lo que aún no está en la forma nueva). Funciona en PostgreSQL 10 (VPS). El código lee
 * ambas formas (Mcaja::lineasDeCotizacion), así que no asume que corrió.
 */
class Migration_id_menu_como_pos_web extends CI_Migration
{
    public function up()
    {
        foreach (array('id_detalle_cotizacion', 'id_menu', 'es_menu', 'es_detalle_menu', 'id_producto', 'nombre_computador') as $c) {
            if (!$this->existe('detalle_cotizacion', $c)) return;   // base sin menús en mesas: nada que pasar
        }
        if (!$this->existe('producto', 'id_menu')) return;

        // 1. Líneas principales de menú grabadas por la web: el número del menú de la Carta pasa a ser su propio id
        $this->ejecutar("UPDATE public.detalle_cotizacion h SET id_menu = h.id_detalle_cotizacion
              FROM public.producto p
             WHERE p.id_producto = h.id_producto
               AND h.es_menu IS TRUE
               AND COALESCE(h.id_menu, 0) > 0
               AND h.id_menu <> h.id_detalle_cotizacion
               AND h.id_menu = COALESCE(p.id_menu, 0)
               AND h.nombre_computador IN ('CAJA WEB', 'APP MOVIL')", 'UPDATE líneas principales de menú');

        // 2. Platos de esos menús: id_menu = la línea principal (la que ya dice id_detalle_menu_web)
        if ($this->existe('detalle_cotizacion', 'id_detalle_menu_web')) {
            $this->ejecutar("UPDATE public.detalle_cotizacion d SET id_menu = d.id_detalle_menu_web
                  FROM public.detalle_cotizacion h
                 WHERE h.id_detalle_cotizacion = d.id_detalle_menu_web
                   AND d.es_detalle_menu IS TRUE
                   AND COALESCE(d.id_detalle_menu_web, 0) > 0
                   AND COALESCE(d.id_menu, 0) <> d.id_detalle_menu_web
                   AND h.es_menu IS TRUE
                   AND h.id_menu = h.id_detalle_cotizacion", 'UPDATE platos de menú');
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
