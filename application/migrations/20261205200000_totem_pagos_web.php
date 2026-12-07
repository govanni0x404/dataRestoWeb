<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205200000
 * Timestamp: 2026-12-05 20:00:00
 *
 * Formas de pago del tótem (pedido de Carlos, 05-12-2026; libraries/Totem_resto.php):
 * - integracion_web.id_pago_electronico_web: la máquina de Mantención > Pago electrónico con que cobra cada tótem
 *   (envío directo: Mercado Pago o TUU). NULL = el tótem cobra con la máquina configurada en TotemOne (como antes).
 * - configuracion.totem_pagados_preparacion_web: los pedidos pagados en el tótem pasan directo a «En preparación».
 * - totem_pedido_web.tx_pago_web: el cobro (pago_electronico_web_tx.tx_id) de un pedido cobrado en la máquina de
 *   DataRestoWeb; mientras se cobra, el pedido queda «cobrando».
 * Lo que el tótem ofrece (débito, crédito, QR, pago en caja) va en configuracion.totem_formas_pago_web (jsonb, ya existe).
 *
 * Idempotente (IF NOT EXISTS), sin DEFAULT (no reescribe tablas). Columnas con "_web": el POS de escritorio no las usa.
 */
class Migration_totem_pagos_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("ALTER TABLE IF EXISTS public.integracion_web ADD COLUMN IF NOT EXISTS id_pago_electronico_web integer",
            'ADD COLUMN integracion_web.id_pago_electronico_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS totem_pagados_preparacion_web boolean",
            'ADD COLUMN configuracion.totem_pagados_preparacion_web');
        $this->ejecutar("ALTER TABLE IF EXISTS public.totem_pedido_web ADD COLUMN IF NOT EXISTS tx_pago_web character varying(64)",
            'ADD COLUMN totem_pedido_web.tx_pago_web');
        foreach (array(array('integracion_web', 'id_pago_electronico_web'), array('configuracion', 'totem_pagados_preparacion_web'),
                array('totem_pedido_web', 'tx_pago_web')) as $c) {
            if ($this->tabla($c[0]) && !$this->existe($c[0], $c[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$c[0]}.{$c[1]} después de crearla. Se reintenta en la próxima ejecución.");
            }
        }
    }

    private function tabla($tabla)
    {
        $q = $this->db->query("SELECT to_regclass(?) IS NOT NULL AS hay", array('public.' . $tabla));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && ($fila->hay === 't' || $fila->hay === true);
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
