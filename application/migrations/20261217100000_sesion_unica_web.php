<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261217100000
 * Timestamp: 2026-12-17 10:00:00
 *
 * v1.84.0 (pedido del usuario: "que sea una sesión por equipo, que no pueda abrirla en otros equipos"). Hace dos cosas:
 *
 * - configuracion.una_sesion_usuario_web  Configuraciones > Un usuario en un solo equipo. Apagada al crearla: todo sigue
 *                                         como antes (el mismo usuario puede estar abierto en varios equipos).
 * - sesion_usuario_web                    una fila por usuario con la sesión que lo tiene: una clave al azar de esa
 *                                         sesión (no el id de la sesión de PHP), el equipo (navegador y sistema), la IP,
 *                                         cuándo entró y la última señal. Si la última señal tiene más de 5 minutos, el
 *                                         equipo se apagó o cerró el navegador y el usuario queda libre.
 *
 * Tabla nueva y chica: no toca usuario. IF NOT EXISTS en todo: idempotente. PostgreSQL 10 (VPS).
 */
class Migration_sesion_unica_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('configuracion')) return;
        $this->ejecutar('ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS una_sesion_usuario_web boolean DEFAULT false',
            'ADD COLUMN configuracion.una_sesion_usuario_web');
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.sesion_usuario_web (
                id_usuario integer PRIMARY KEY,
                clave varchar(64) NOT NULL,
                equipo varchar(120) NOT NULL DEFAULT \'\',
                ip varchar(45) NOT NULL DEFAULT \'\',
                inicio timestamp NOT NULL DEFAULT now(),
                ultima_senal timestamp NOT NULL DEFAULT now()
            )', 'CREATE TABLE sesion_usuario_web');
        foreach (array(array('configuracion', 'una_sesion_usuario_web'), array('sesion_usuario_web', 'ultima_senal')) as $c) {
            if (!$this->existe($c[0], $c[1])) {
                throw new RuntimeException(__METHOD__ . ': no se pudo crear ' . $c[0] . '.' . $c[1] . '. Se reintenta en la próxima ejecución.');
            }
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS public.sesion_usuario_web');
        $this->db->query('ALTER TABLE public.configuracion DROP COLUMN IF EXISTS una_sesion_usuario_web');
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
