<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205220000
 * Timestamp: 2026-12-05 22:00:00
 *
 * Combos, tamaños y bebidas como en una pizzería (pedido de Carlos, 05-12-2026; ver claude/combos-agrandar-rossi.md):
 * - producto_categoria_agregado_web.minimo: cuántos agregados de esa categoría hay que elegir en ESE producto (0 = opcional).
 *   La tabla ya existía (20261124140000) con «maximo»; ahora la Caja y el tótem la usan: tope y mínimo por producto y
 *   categoría (ej. Pizza Base: Proteínas hasta 2, Bebida 1 sola; Salmón: Acompañamiento obligatorio).
 * - variante_grupo_web: grupos de tamaños (ej. «Pizza Pepperoni»: Mediana / Familiar). Cada tamaño sigue siendo un
 *   producto propio (precio por lista, receta, stock, DTE y comanda como siempre); el grupo solo los junta para elegir.
 * - producto.id_variante_grupo_web / variante_web / orden_variante_web: a qué grupo pertenece el producto, su etiqueta
 *   (ej. «Familiar») y su orden dentro del grupo. NULL = no es un tamaño de nada (como hasta ahora).
 *
 * Idempotente (IF NOT EXISTS), sin DEFAULT en las columnas nuevas de tablas existentes (no reescribe tablas en PG 10).
 * Columnas y tablas con "_web": el POS de escritorio no las usa.
 */
class Migration_combos_variantes_web extends CI_Migration
{
    public function up()
    {
        if (!$this->tabla('producto')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla producto. Se reintenta en la próxima ejecución.');
        }
        // Topes por producto y categoría (la tabla la crea 20261124140000; si no está, se crea igual que allá)
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.producto_categoria_agregado_web (
                id_producto integer NOT NULL,
                id_categoria_agregado integer NOT NULL,
                maximo integer NOT NULL DEFAULT 0,
                PRIMARY KEY (id_producto, id_categoria_agregado)
            )', 'CREATE TABLE producto_categoria_agregado_web');
        $this->ejecutar('ALTER TABLE public.producto_categoria_agregado_web ADD COLUMN IF NOT EXISTS minimo integer',
            'ADD COLUMN producto_categoria_agregado_web.minimo');

        // Grupos de tamaños
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.variante_grupo_web (
                id_variante_grupo serial PRIMARY KEY,
                nombre varchar(60) NOT NULL,
                titulo varchar(30) NOT NULL DEFAULT \'Tamaño\',
                vigente boolean NOT NULL DEFAULT true,
                eliminado boolean NOT NULL DEFAULT false,
                creado timestamp NOT NULL DEFAULT now()
            )', 'CREATE TABLE variante_grupo_web');
        $this->ejecutar('ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS id_variante_grupo_web integer', 'ADD COLUMN producto.id_variante_grupo_web');
        $this->ejecutar('ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS variante_web varchar(30)', 'ADD COLUMN producto.variante_web');
        $this->ejecutar('ALTER TABLE public.producto ADD COLUMN IF NOT EXISTS orden_variante_web integer', 'ADD COLUMN producto.orden_variante_web');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS producto_variante_grupo_web_idx ON public.producto (id_variante_grupo_web) WHERE id_variante_grupo_web IS NOT NULL',
            'INDEX producto_variante_grupo_web_idx');

        $deben = array(array('producto_categoria_agregado_web', 'minimo'), array('variante_grupo_web', 'titulo'),
            array('producto', 'id_variante_grupo_web'), array('producto', 'variante_web'), array('producto', 'orden_variante_web'));
        foreach ($deben as $d) {
            if (!$this->existe($d[0], $d[1])) {
                throw new RuntimeException(__METHOD__ . ': falta ' . $d[0] . '.' . $d[1] . ' después de crearla. Se reintenta en la próxima ejecución.');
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
