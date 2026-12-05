<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205140000
 * Timestamp: 2026-12-05 14:00:00
 *
 * v1.65.0 (pedido del usuario): el tótem y el monitor de cocina se activan con una casilla en Configuraciones >
 * Cocina y reservas, como la pantalla de cocina y las reservas (20261121140000).
 * - configuracion.usar_integraciones_web   Herramientas > Integraciones (tótem). No es usar_totem_web: esa es del tótem
 *                                          ("Tótem: venta y carta" dentro de Integraciones, 20261204110700) y no se toca.
 *   (v1.65.3: esta migración nunca quedó aplicada en una base, falló antes por un error de escritura; se corrige aquí)
 * - configuracion.usar_monitor_cocina_web  Herramientas > Monitor de cocina y la pestaña "Comandas a cocina"
 *
 * Apagadas al crearlas, salvo que la base ya los use (tótem vendiendo o vinculado, un monitor vinculado o un destino que
 * sale en el monitor): esas quedan encendidas, para no cortar a un cliente que ya trabaja con ellos.
 * Idempotente (IF NOT EXISTS; el UPDATE solo enciende lo que está en uso, y apagar exige que nada lo esté).
 */
class Migration_usar_totem_monitor_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS usar_integraciones_web boolean DEFAULT false", 'ADD COLUMN configuracion.usar_integraciones_web');
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS usar_monitor_cocina_web boolean DEFAULT false", 'ADD COLUMN configuracion.usar_monitor_cocina_web');

        $totem = array();
        if ($this->existe('configuracion', 'usar_totem_web')) $totem[] = 'usar_totem_web IS TRUE';
        if ($this->existe('integracion_web', 'activo')) $totem[] = 'EXISTS (SELECT 1 FROM public.integracion_web WHERE activo AND revocado IS NULL)';
        if ($totem) {
            $this->ejecutar("UPDATE public.configuracion SET usar_integraciones_web = true WHERE usar_integraciones_web IS NOT TRUE
                AND (" . implode(' OR ', $totem) . ")", 'encender usar_integraciones_web (en uso)');
        }
        $enUso = array();
        if ($this->existe('kds_config_web', 'activo')) $enUso[] = 'EXISTS (SELECT 1 FROM public.kds_config_web WHERE activo)';
        if ($this->existe('dimpresion', 'kds_activo_web')) $enUso[] = 'EXISTS (SELECT 1 FROM public.dimpresion WHERE kds_activo_web)';
        if ($enUso) {
            $this->ejecutar("UPDATE public.configuracion SET usar_monitor_cocina_web = true WHERE usar_monitor_cocina_web IS NOT TRUE
                AND (" . implode(' OR ', $enUso) . ")", 'encender usar_monitor_cocina_web (en uso)');
        }
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array('usar_integraciones_web', 'usar_monitor_cocina_web') as $col) {
            if (!$this->existe('configuracion', $col)) {
                throw new RuntimeException(__METHOD__ . ": falta configuracion.$col después de crearla. Se reintenta en la próxima ejecución.");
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
