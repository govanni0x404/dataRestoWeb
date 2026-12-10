<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261213100000
 * Timestamp: 2026-12-13 10:00:00
 *
 * v1.76.0 (pedido del usuario: "detalle_promo_web repite datos de detalle_cotizacion, sería bueno sacarla; lo mismo con
 * las promos de sushi"), primera parte: la unión "este producto es parte de esa promo" pasa a una columna de la misma fila:
 *   detalle_cotizacion.id_detalle_promo_padre_web = id_detalle_cotizacion de la fila de la promo (en el pedido)
 *   detalle_venta.id_detalle_promo_padre_web      = id_detalle_venta de la fila de la promo (en la venta cobrada)
 * Sirve para la promo normal y la de sushi (las distinguen las marcas es_detalle_promo_web / es_detalle_promo_sushi_web).
 * Se copian las uniones que ya están en detalle_promo_web y detalle_promo_sushi_web; las tablas quedan (ya no se escriben)
 * y se borran en la segunda parte.
 *
 * Sin DEFAULT (NULL = no es producto de una promo). IF NOT EXISTS / solo filas sin valor: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_promo_padre_en_detalle extends CI_Migration
{
    public function up()
    {
        foreach (array('detalle_cotizacion', 'detalle_venta') as $t) {
            if (!$this->tabla($t)) {
                throw new RuntimeException(__METHOD__ . ': falta la tabla ' . $t . '. Se reintenta en la próxima ejecución.');
            }
            $this->ejecutar('ALTER TABLE public.' . $t . ' ADD COLUMN IF NOT EXISTS id_detalle_promo_padre_web integer', 'ADD COLUMN ' . $t . '.id_detalle_promo_padre_web');
        }
        foreach (array('detalle_promo_web', 'detalle_promo_sushi_web') as $u) {
            if (!$this->tabla($u)) continue;
            $this->ejecutar('UPDATE public.detalle_cotizacion d SET id_detalle_promo_padre_web = x.id_detalle_cotizacion FROM public.' . $u . ' x
                WHERE x.id_detalle_cotizacion_producto = d.id_detalle_cotizacion AND COALESCE(x.id_detalle_cotizacion, 0) > 0
                AND d.id_detalle_promo_padre_web IS NULL', 'copiar ' . $u . ' al pedido');
            $this->ejecutar('UPDATE public.detalle_venta d SET id_detalle_promo_padre_web = x.id_detalle_venta FROM public.' . $u . ' x
                WHERE x.id_detalle_venta_producto = d.id_detalle_venta AND COALESCE(x.id_detalle_venta, 0) > 0
                AND d.id_detalle_promo_padre_web IS NULL', 'copiar ' . $u . ' a la venta');
        }
        foreach (array('detalle_cotizacion', 'detalle_venta') as $t) {
            if (!$this->existe($t, 'id_detalle_promo_padre_web')) {
                throw new RuntimeException(__METHOD__ . ': no se pudo crear ' . $t . '.id_detalle_promo_padre_web. Se reintenta en la próxima ejecución.');
            }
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
