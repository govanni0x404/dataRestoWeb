<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261204110700 (antes 20261204052000: renumerada en v1.64.0 para que corra después de 20261204100000)
 * Timestamp: 2026-12-04 05:20:00
 *
 * Fase 4: configuración del tótem (Herramientas > Integraciones > Tótem).
 * - configuracion.usar_totem_web: sin esto la API del tótem responde 403 y el tótem se muestra fuera de servicio.
 * - configuracion.id_lprecio_totem_web / id_tdocumento_totem_web: lista de precios y documento (vacío = la pública y
 *   la boleta de Configuraciones).
 * - configuracion.totem_formas_pago_web: {"tarjeta": id_fpago, "qr": id_fpago}: con qué forma de pago queda la venta.
 * - integracion_web.id_usuario_web: el usuario con que vende cada tótem (su caja se abre sola con el primer pedido del
 *   día). La caja de Control de cajas ya estaba en integracion_web.id_control_caja (fase 1).
 *
 * Idempotente (IF NOT EXISTS). Tablas y columnas nuevas con "_web": el POS de escritorio no las usa. PostgreSQL 10+.
 */
class Migration_configuracion_totem_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS usar_totem_web boolean DEFAULT false", 'ADD COLUMN configuracion.usar_totem_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS id_lprecio_totem_web integer", 'ADD COLUMN configuracion.id_lprecio_totem_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS id_tdocumento_totem_web integer", 'ADD COLUMN configuracion.id_tdocumento_totem_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS totem_formas_pago_web jsonb", 'ADD COLUMN configuracion.totem_formas_pago_web');
        $this->ejecutar("ALTER TABLE IF EXISTS public.integracion_web ADD COLUMN IF NOT EXISTS id_usuario_web integer", 'ADD COLUMN integracion_web.id_usuario_web');
        foreach (array(array('configuracion', 'usar_totem_web'), array('configuracion', 'id_lprecio_totem_web'), array('configuracion', 'id_tdocumento_totem_web'),
                array('configuracion', 'totem_formas_pago_web'), array('integracion_web', 'id_usuario_web')) as $c) {
            if (!$this->existe($c[0], $c[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$c[0]}.{$c[1]} después de crearla. Se reintenta en la próxima ejecución.");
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
        // No destructivo a propósito. Si hiciera falta, va en una migración nueva.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
