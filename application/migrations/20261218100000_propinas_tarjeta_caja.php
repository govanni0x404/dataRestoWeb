<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261218100000
 * Timestamp: 2026-12-18 10:00:00
 *
 * v1.85.0 (pedido del usuario: un cliente no podía hacer retiros porque el efectivo esperado salía negativo).
 *
 * - configuracion.propinas_tarjeta_desde_caja  Configuraciones > Propinas > "Las propinas con tarjeta se pagan en efectivo
 *                                              desde la caja". Marcada al crearla (DEFAULT true también llena las filas que
 *                                              ya existen): la caja sigue descontando todas las propinas del efectivo, como
 *                                              siempre. Desmarcada, del efectivo solo salen las propinas pagadas en efectivo.
 * - caja.propinas_tarjeta_desde_caja           con qué regla se cerró cada caja (se graba al cerrar). Así un cierre antiguo
 *                                              se reimprime igual aunque después se cambie la opción. Vacía en las cajas
 *                                              anteriores = se cerraron descontando todas las propinas.
 *
 * IF NOT EXISTS: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_propinas_tarjeta_caja extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('configuracion')) return;
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS propinas_tarjeta_desde_caja boolean DEFAULT true',
            'ADD COLUMN configuracion.propinas_tarjeta_desde_caja');
        if ($this->tabla('caja')) {
            $this->ejecutar('ALTER TABLE public.caja ADD COLUMN IF NOT EXISTS propinas_tarjeta_desde_caja boolean',
                'ADD COLUMN caja.propinas_tarjeta_desde_caja');
        }
        foreach (array('configuracion', 'caja') as $t) {
            if ($this->tabla($t) && !$this->existe($t, 'propinas_tarjeta_desde_caja')) {
                throw new RuntimeException(__METHOD__ . ': no se pudo crear ' . $t . '.propinas_tarjeta_desde_caja. Se reintenta en la próxima ejecución.');
            }
        }
    }

    public function down()
    {
        $this->db->query('ALTER TABLE public.caja DROP COLUMN IF EXISTS propinas_tarjeta_desde_caja');
        $this->db->query('ALTER TABLE public.configuracion DROP COLUMN IF EXISTS propinas_tarjeta_desde_caja');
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
