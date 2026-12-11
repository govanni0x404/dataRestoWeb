<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261215100000
 * Timestamp: 2026-12-15 10:00:00
 *
 * v1.77.0 (pedido del usuario: "un módulo de garzones: en el local hay un equipo para garzones; al activarlo ese equipo
 * queda con un login de PIN y solo sirve para tomar pedidos en las mesas"). Hace cuatro cosas:
 *
 * - usuario.pin_garzon_web             PIN de 4 números con que el garzón entra en el equipo de garzones. NULL = no
 *                                      entra como garzón. Sin DEFAULT: los usuarios que ya existen quedan sin PIN.
 * - ux_usuario_pin_garzon_web          el PIN es único en la empresa (solo entre los que tienen PIN).
 * - configuracion.usar_garzones_web    Configuraciones > Módulo de garzones (apagado al crearla: todo sigue como antes).
 * - configuracion.garzon_volver_pin_web  después de enviar el pedido el equipo vuelve solo a la pantalla del PIN
 *                                      (encendida al crearla, como pidió el usuario).
 * - equipo_garzon_web                  equipos (tablet, celular) vinculados como equipo de garzones: su sucursal y el
 *                                      resumen (sha256) de la llave que guarda el navegador. La llave nunca se guarda.
 *
 * configuracion tiene una sola fila: el DEFAULT no pesa. IF NOT EXISTS en todo: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_modulo_garzones_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('usuario') || !$this->tabla('configuracion')) return;

        $this->ejecutar('ALTER TABLE public.usuario ADD COLUMN IF NOT EXISTS pin_garzon_web varchar(4)', 'ADD COLUMN usuario.pin_garzon_web');
        $this->ejecutar('CREATE UNIQUE INDEX IF NOT EXISTS ux_usuario_pin_garzon_web ON public.usuario (pin_garzon_web) WHERE pin_garzon_web IS NOT NULL',
            'CREATE UNIQUE INDEX ux_usuario_pin_garzon_web');

        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS usar_garzones_web boolean DEFAULT false',
            'ADD COLUMN configuracion.usar_garzones_web');
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS garzon_volver_pin_web boolean DEFAULT true',
            'ADD COLUMN configuracion.garzon_volver_pin_web');

        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.equipo_garzon_web (
                id_equipo_garzon serial PRIMARY KEY,
                nombre varchar(60) NOT NULL,
                id_sucursal_intranet integer,
                llave_hash varchar(64) NOT NULL,
                vigente boolean NOT NULL DEFAULT true,
                fecha_creacion timestamp NOT NULL DEFAULT now(),
                id_usuario_crea integer,
                ultimo_uso timestamp,
                fecha_baja timestamp,
                id_usuario_baja integer
            )', 'CREATE TABLE equipo_garzon_web');

        foreach (array(array('usuario', 'pin_garzon_web'), array('configuracion', 'usar_garzones_web'),
            array('configuracion', 'garzon_volver_pin_web'), array('equipo_garzon_web', 'llave_hash')) as $c) {
            if (!$this->existe($c[0], $c[1])) {
                throw new RuntimeException(__METHOD__ . ': no se pudo crear ' . $c[0] . '.' . $c[1] . '. Se reintenta en la próxima ejecución.');
            }
        }
        $q = $this->db->query("SELECT count(*) AS n FROM pg_indexes WHERE schemaname = 'public' AND indexname = 'ux_usuario_pin_garzon_web'");
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        if (!$fila || (int)$fila->n !== 1) {
            throw new RuntimeException(__METHOD__ . ': no se pudo crear ux_usuario_pin_garzon_web. Se reintenta en la próxima ejecución.');
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS public.equipo_garzon_web');
        $this->db->query('DROP INDEX IF EXISTS public.ux_usuario_pin_garzon_web');
        $this->db->query('ALTER TABLE public.usuario DROP COLUMN IF EXISTS pin_garzon_web');
        $this->db->query('ALTER TABLE public.configuracion DROP COLUMN IF EXISTS usar_garzones_web');
        $this->db->query('ALTER TABLE public.configuracion DROP COLUMN IF EXISTS garzon_volver_pin_web');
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
