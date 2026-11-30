<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261130120000
 * Timestamp: 2026-11-30 12:00:00
 *
 * Envío directo a la máquina (pedido del usuario, 30-11-2026, v1.55.0). Las máquinas inalámbricas (Mercado Pago Point
 * y TUU) cobran por internet: con la casilla "Enviar directo a la máquina" (Mantención > Pago electrónico) el servidor
 * web le habla a Mercado Pago o a TUU sin pasar por el programa ApiPagoElectronico del equipo de la caja. Sin marcar,
 * todo sigue igual (la Caja llama al programa en localhost:5005).
 *
 * - pago_electronico_web.envio_directo: la casilla. Sin DEFAULT: NULL = apagada (como antes).
 * - pago_electronico_web_tx.directo: el cobro se mandó directo (NULL = por el programa).
 * - pago_electronico_web_tx.id_externo: el id del cobro en Mercado Pago (orden) o en TUU (clave de idempotencia), para
 *   consultarlo o cancelarlo después.
 * - pago_electronico_web_log: el registro (log) de cada petición del servidor a Mercado Pago o TUU y su respuesta. La
 *   API key nunca se guarda aquí.
 *
 * Idempotente (IF NOT EXISTS), columnas sin DEFAULT (no reescriben la tabla). Funciona en PostgreSQL 10 (VPS). El
 * código no asume que esta migración ya corrió: sin las columnas, la casilla no aparece y todo va por el programa.
 */
class Migration_pago_directo_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('pago_electronico_web', 'modelo') || !$this->existe('pago_electronico_web_tx', 'tx_id')) {
            throw new RuntimeException(__METHOD__ . ': faltan las tablas del pago electrónico (migración 20261119100000). '
                . 'Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar('ALTER TABLE public.pago_electronico_web ADD COLUMN IF NOT EXISTS envio_directo boolean',
            'ADD COLUMN pago_electronico_web.envio_directo');
        $this->ejecutar('ALTER TABLE public.pago_electronico_web_tx ADD COLUMN IF NOT EXISTS directo boolean',
            'ADD COLUMN pago_electronico_web_tx.directo');
        $this->ejecutar('ALTER TABLE public.pago_electronico_web_tx ADD COLUMN IF NOT EXISTS id_externo character varying(80)',
            'ADD COLUMN pago_electronico_web_tx.id_externo');

        $this->ejecutar("CREATE TABLE IF NOT EXISTS public.pago_electronico_web_log (
            id_pago_electronico_web_log serial PRIMARY KEY,
            tx_id character varying(64),
            id_pago_electronico_web integer,
            evento character varying(40) NOT NULL,
            http_status integer,
            mensaje character varying(400),
            detalle jsonb,
            fecha timestamp with time zone NOT NULL DEFAULT now()
        )", 'CREATE pago_electronico_web_log');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_pago_electronico_web_log_tx ON public.pago_electronico_web_log (tx_id)',
            'INDEX pago_electronico_web_log.tx_id');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_pago_electronico_web_log_maquina ON public.pago_electronico_web_log (id_pago_electronico_web, fecha)',
            'INDEX pago_electronico_web_log.maquina');
        $this->ejecutar("COMMENT ON TABLE public.pago_electronico_web_log IS 'Caja web: peticiones directas a Mercado Pago / TUU y sus respuestas (sin API key)'",
            'COMMENT pago_electronico_web_log');

        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('pago_electronico_web', 'envio_directo'), array('pago_electronico_web_tx', 'directo'),
                     array('pago_electronico_web_tx', 'id_externo'), array('pago_electronico_web_log', 'detalle')) as $tc) {
            if (!$this->existe($tc[0], $tc[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$tc[0]}.{$tc[1]} después de crearla. " .
                    'No se marca como aplicada: se reintenta en la próxima ejecución.');
            }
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
        // No destructivo a propósito: se perdería el registro de los cobros. Si hiciera falta, va en una migración nueva.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
