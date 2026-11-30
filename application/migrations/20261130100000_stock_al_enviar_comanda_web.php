<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261130100000
 * Timestamp: 2026-11-30 10:00:00
 *
 * Descontar insumos al enviar la comanda (pedido del usuario, 30-11-2026, v1.52.0). Configuraciones > Inventario >
 * "Descontar insumos al enviar la comanda": marcada, los insumos de la receta salen del stock al enviar la comanda de
 * la mesa (y vuelven al anularla); sin marcar, salen al cobrar en la Caja, como siempre.
 *
 * - configuracion.stock_al_enviar_comanda_web, APAGADA por defecto: la Caja sigue descontando al cobrar hasta que
 *   alguien la marque.
 *
 * Nombre con "_web": la tabla la comparte el POS de escritorio, que no la usa. Tabla de una fila: el DEFAULT no pesa.
 * Idempotente (IF NOT EXISTS). Funciona en PostgreSQL 10 (VPS). El código no asume que corrió (Mcaja::configuracion).
 */
class Migration_stock_al_enviar_comanda_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS stock_al_enviar_comanda_web boolean DEFAULT false',
            'ADD COLUMN configuracion.stock_al_enviar_comanda_web');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'stock_al_enviar_comanda_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.stock_al_enviar_comanda_web después de crearla. ' .
                'No se marca como aplicada: se reintenta en la próxima ejecución.');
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
