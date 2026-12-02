<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261202120000
 * Timestamp: 2026-12-02 12:00:00
 *
 * Comandas con letra dibujada (pedido del usuario, 02-12-2026, v1.60.0). Configuraciones > Impresión > "Comandas con
 * letra dibujada": con "Imprimir en modo texto" marcada, las comandas usan la operación texto_raster del servicio de
 * impresión 3.0 (impresionWeb.exe): destino, mesa, productos, notas y agregados con letra de verdad y del tamaño de la
 * comanda de la página. Boletas y comprobantes no cambian.
 *
 * - configuracion.comanda_dibujada_web, sin valor por defecto (NULL = apagada): el servicio anterior no conoce
 *   texto_raster, así que sigue la comanda de texto de siempre hasta que alguien la marque.
 *
 * Nombre con "_web": la tabla la comparte el POS de escritorio, que no la usa.
 * Idempotente (IF NOT EXISTS). Funciona en PostgreSQL 10 (VPS). El código no asume que corrió (Mcaja::comandaDibujada).
 */
class Migration_comanda_dibujada_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS comanda_dibujada_web boolean',
            'ADD COLUMN configuracion.comanda_dibujada_web');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        if (!$this->existe('configuracion', 'comanda_dibujada_web')) {
            throw new RuntimeException(__METHOD__ . ': falta configuracion.comanda_dibujada_web después de crearla. ' .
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
