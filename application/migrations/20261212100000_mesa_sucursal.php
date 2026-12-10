<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261212100000
 * Timestamp: 2026-12-12 10:00:00
 *
 * v1.74.0 (pedido del usuario: "las mesas se deben poder manejar por sucursal, si estoy en una me salen las mesas que cree
 * en esa sucursal"): mesa.id_sucursal_intranet_web = la sucursal (intranet) donde se creó la mesa. Una mesa con recinto
 * es de la sucursal de su recinto (recinto.id_sucursal_intranet_web); esta columna sirve para las mesas que todavía no
 * tienen recinto. NULL = de todas las sucursales (como antes).
 *
 * Las mesas que ya están en un recinto con sucursal quedan con esa sucursal. Sin DEFAULT. IF NOT EXISTS: idempotente.
 * PostgreSQL 10 (VPS).
 */
class Migration_mesa_sucursal extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('mesa')) return;
        $this->ejecutar('ALTER TABLE public.mesa ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer', 'ADD COLUMN mesa.id_sucursal_intranet_web');
        if ($this->existe('recinto', 'id_sucursal_intranet_web')) {
            $this->ejecutar('UPDATE public.mesa m SET id_sucursal_intranet_web = r.id_sucursal_intranet_web FROM public.recinto r
                WHERE r.id_recinto = m.id_recinto AND COALESCE(r.id_sucursal_intranet_web, 0) > 0 AND m.id_sucursal_intranet_web IS NULL',
                'copiar la sucursal del recinto a sus mesas');
        }
        if (!$this->existe('mesa', 'id_sucursal_intranet_web')) {
            throw new RuntimeException(__METHOD__ . ': no se pudo crear mesa.id_sucursal_intranet_web. Se reintenta en la próxima ejecución.');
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
