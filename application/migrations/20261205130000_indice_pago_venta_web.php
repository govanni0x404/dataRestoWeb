<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205130000
 * Timestamp: 2026-12-05 13:00:00
 *
 * v1.64.0: índice pago_venta (id_venta). Casi todos los reportes (Consolidado, Ventas por producto, Detalle de
 * operaciones, Propinas) buscan los pagos de cada venta para quitar las cortesías, y pago_venta (73.000 filas en una base
 * real) no tenía índice por venta: se recorría entera por cada consulta.
 *
 * Igual que 20261119130000_add_indices_reportes: CONCURRENTLY (no bloquea las ventas del POS de escritorio), rehace un
 * índice que quedó inválido, idempotente (IF NOT EXISTS), Regla 7 (se comprueba en el catálogo). Solo índice: no cambia datos.
 */
class Migration_indice_pago_venta_web extends CI_Migration
{
    public function up()
    {
        $indices = array(
            array('ix_pago_venta_venta', 'pago_venta', 'id_venta'),
        );
        foreach ($indices as $ix) {
            list($nombre, $tabla, $columna) = $ix;
            if (!$this->existeColumna($tabla, $columna)) continue;
            if ($this->indice($nombre) === false) {
                $this->ejecutar("DROP INDEX CONCURRENTLY IF EXISTS public.$nombre", "DROP índice inválido $nombre");
            }
            $this->ejecutar("CREATE INDEX CONCURRENTLY IF NOT EXISTS $nombre ON public.$tabla ($columna)", "INDEX $tabla.$columna");
            $this->exigirValido($nombre);
        }
    }

    /** true = existe y es válido; false = existe pero quedó inválido; null = no existe. */
    private function indice($nombre)
    {
        $q = $this->db->query("SELECT i.indisvalid AS ok FROM pg_class c JOIN pg_index i ON i.indexrelid = c.oid
            JOIN pg_namespace n ON n.oid = c.relnamespace WHERE n.nspname = 'public' AND c.relname = ?", array($nombre));
        $f = ($q && method_exists($q, 'row')) ? $q->row() : null;
        if (!$f) return null;
        return $f->ok === true || $f->ok === 't';
    }

    /** Regla 7: comprobar en el catálogo antes de darse por aplicada. */
    private function exigirValido($nombre)
    {
        if ($this->indice($nombre) !== true) {
            throw new RuntimeException(__METHOD__ . ": el índice $nombre no quedó creado y válido. " .
                'No se marca como aplicada: se reintenta en la próxima ejecución.');
        }
    }

    private function existeColumna($tabla, $columna)
    {
        $q = $this->db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = ?", array($tabla, $columna));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && (int) $fila->n > 0;
    }

    /**
     * Regla 7. Con db_debug en false `query()` NO lanza: devuelve FALSE. Por eso se mira el RETORNO
     * y se lanza, para que CI_Migration no grabe la versión de una migración que no hizo su trabajo.
     */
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
        // Los índices no estorban y los usa también el POS de escritorio: no se borran.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
