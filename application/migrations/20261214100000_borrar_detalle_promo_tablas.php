<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261214100000
 * Timestamp: 2026-12-14 10:00:00
 *
 * v1.76.1 (pedido del usuario: "ya probé, funciona bien, haz la parte 2"), segunda parte de la 20261213100000: se borran
 * las tablas detalle_promo_web y detalle_promo_sushi_web. Repetían datos de detalle_cotizacion / detalle_venta; la unión
 * "este producto es de esa promo" ya está en la columna id_detalle_promo_padre_web de la misma fila.
 *
 * Solo si las dos columnas existen (si no, se reintenta en la próxima ejecución). Antes de borrar se vuelve a copiar a la
 * columna cualquier unión que falte (por si un servidor con la versión anterior anotó algo en las tablas). Idempotente
 * (IF EXISTS). PostgreSQL 10 (VPS).
 */
class Migration_borrar_detalle_promo_tablas extends CI_Migration
{
    public function up()
    {
        foreach (array('detalle_cotizacion', 'detalle_venta') as $t) {
            if (!$this->existe($t, 'id_detalle_promo_padre_web')) {
                throw new RuntimeException(__METHOD__ . ': falta ' . $t . '.id_detalle_promo_padre_web (migración 20261213100000). Se reintenta en la próxima ejecución.');
            }
        }
        foreach (array('detalle_promo_web', 'detalle_promo_sushi_web') as $u) {
            if (!$this->tabla($u)) continue;
            $this->ejecutar('UPDATE public.detalle_cotizacion d SET id_detalle_promo_padre_web = x.id_detalle_cotizacion FROM public.' . $u . ' x
                WHERE x.id_detalle_cotizacion_producto = d.id_detalle_cotizacion AND COALESCE(x.id_detalle_cotizacion, 0) > 0
                AND d.id_detalle_promo_padre_web IS NULL', 'copiar ' . $u . ' al pedido');
            $this->ejecutar('UPDATE public.detalle_venta d SET id_detalle_promo_padre_web = x.id_detalle_venta FROM public.' . $u . ' x
                WHERE x.id_detalle_venta_producto = d.id_detalle_venta AND COALESCE(x.id_detalle_venta, 0) > 0
                AND d.id_detalle_promo_padre_web IS NULL', 'copiar ' . $u . ' a la venta');
            $this->ejecutar('DROP TABLE IF EXISTS public.' . $u, 'DROP TABLE ' . $u);
        }
    }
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
}
