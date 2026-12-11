<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261216100000
 * Timestamp: 2026-12-16 10:00:00
 *
 * v1.78.0 (pedido del usuario: "con admin estoy haciendo un pedido y en el módulo de garzón no sale como ocupada"). Mientras
 * una pantalla (Caja o equipo de garzones) tiene abierta una mesa, la deja anotada aquí; las demás la ven "En uso" con el
 * nombre de quien la atiende, aunque todavía no se envíe nada. Es un aviso, no un bloqueo: la anotación vence sola si
 * el equipo se apaga o pierde el wifi (la pantalla la renueva cada 20 s mientras la mesa sigue abierta).
 *
 * - mesa_en_uso_web   una fila por mesa: quién (id_usuario, nombre), qué pantalla (clave al azar de esa página) y hasta
 *                     cuándo vale. Tabla nueva y chica: no toca mesa ni cotizacion. IF NOT EXISTS: idempotente. PG 10.
 */
class Migration_mesa_en_uso_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('mesa')) return;
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.mesa_en_uso_web (
                id_mesa integer PRIMARY KEY,
                id_usuario integer,
                nombre varchar(60) NOT NULL DEFAULT \'\',
                clave varchar(64) NOT NULL,
                hasta timestamp NOT NULL
            )', 'CREATE TABLE mesa_en_uso_web');
        if (!$this->existe('mesa_en_uso_web', 'hasta')) {
            throw new RuntimeException(__METHOD__ . ': no se pudo crear mesa_en_uso_web. Se reintenta en la próxima ejecución.');
        }
    }

    public function down()
    {
        $this->db->query('DROP TABLE IF EXISTS public.mesa_en_uso_web');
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
