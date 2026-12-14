<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261220100000
 * Timestamp: 2026-12-20 10:00:00
 *
 * v1.91.0 (pedido del usuario: "has la entrada y salida de bodega valorizada").
 *
 * - detalle_esbodega.costo_unitario_web  costo neto promedio (costo_neto_ppp) del insumo por unidad de inventario, en el
 *                                        momento de grabar la entrada o salida. Así el movimiento sigue valiendo lo mismo
 *                                        aunque después cambie el costo del insumo.
 * - detalle_esbodega.costo_total_web     cantidad x costo unitario.
 *
 * Los movimientos anteriores quedan vacíos (NULL = "sin valor": no se sabe a qué costo entraron; no se inventa).
 * IF NOT EXISTS: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_valor_bodega_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('detalle_esbodega')) return;
        $this->ejecutar('ALTER TABLE public.detalle_esbodega ADD COLUMN IF NOT EXISTS costo_unitario_web numeric(18,6)',
            'ADD COLUMN detalle_esbodega.costo_unitario_web');
        $this->ejecutar('ALTER TABLE public.detalle_esbodega ADD COLUMN IF NOT EXISTS costo_total_web numeric(18,2)',
            'ADD COLUMN detalle_esbodega.costo_total_web');
        foreach (array('costo_unitario_web', 'costo_total_web') as $c) {
            if (!$this->existe('detalle_esbodega', $c)) {
                throw new RuntimeException(__METHOD__ . ': no se pudo crear detalle_esbodega.' . $c . '. Se reintenta en la próxima ejecución.');
            }
        }
    }

    public function down()
    {
        $this->db->query('ALTER TABLE public.detalle_esbodega DROP COLUMN IF EXISTS costo_total_web');
        $this->db->query('ALTER TABLE public.detalle_esbodega DROP COLUMN IF EXISTS costo_unitario_web');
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
