<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205120000
 * Timestamp: 2026-12-05 12:00:00
 *
 * Multisucursal, respuestas de Carlos a las decisiones del plan (05-12-2026):
 *  - Decisión 4 ("También en dataResto"): usuario_sucursal_web (nueva). Sucursales en que trabaja cada usuario, además de
 *    la de la intranet. Sin filas para un usuario = como antes (la de la intranet).
 *  - Decisión 3 ("Puede pasar que necesiten bodegas independientes en algunas sucursales"): bodega_equivalente_web (nueva).
 *    En la sucursal S, lo que sale de la bodega B (de otra sucursal) sale de la bodega id_bodega_sucursal (de S o central).
 *  - Decisión 1 ("Hacer migración inicial para asociar a su sucursal"): con más de una sucursal, cada recinto sin sucursal
 *    toma la sucursal de sus pedidos del último año (cotizacion.id_sucursal_intranet_web o la sucursal de la caja que los
 *    cobró), solo si una sucursal tiene al menos 3 pedidos y el 90% de ellos. Los demás quedan sin sucursal (se ven en
 *    todas) y Configuraciones > Sucursales los avisa; ahí mismo está el botón para volver a hacerlo. Con una sola sucursal
 *    no se toca ningún recinto (si después llega otra sucursal, se asignan en la pestaña).
 *
 * Idempotente; Regla 7: se revisa en el catálogo y se lanza si falta algo. down no destructivo.
 */
class Migration_multisucursal_usuarios_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.usuario_sucursal_web (
            id_usuario integer NOT NULL,
            id_sucursal_intranet integer NOT NULL,
            id_usuario_modifica integer,
            fecha_modificacion timestamp without time zone DEFAULT now(),
            CONSTRAINT usuario_sucursal_web_pk PRIMARY KEY (id_usuario, id_sucursal_intranet)
        )', 'CREATE TABLE usuario_sucursal_web');
        $this->ejecutar("COMMENT ON TABLE public.usuario_sucursal_web IS 'DataRestoWeb: sucursales (intranet) en que trabaja cada usuario; sin filas = la de la intranet'",
            'COMMENT usuario_sucursal_web');

        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.bodega_equivalente_web (
            id_bodega integer NOT NULL,
            id_sucursal_intranet integer NOT NULL,
            id_bodega_sucursal integer,
            id_usuario integer,
            fecha_modificacion timestamp without time zone DEFAULT now(),
            CONSTRAINT bodega_equivalente_web_pk PRIMARY KEY (id_bodega, id_sucursal_intranet)
        )', 'CREATE TABLE bodega_equivalente_web');
        $this->ejecutar("COMMENT ON TABLE public.bodega_equivalente_web IS 'DataRestoWeb: en una sucursal, la bodega que reemplaza a una bodega de otra sucursal (bodegas independientes)'",
            'COMMENT bodega_equivalente_web');

        foreach (array(array('usuario_sucursal_web', 'id_sucursal_intranet'), array('bodega_equivalente_web', 'id_bodega_sucursal')) as $tc) {
            if (!$this->existe($tc[0], $tc[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$tc[0]}.{$tc[1]} después de crearla. Se reintenta en la próxima ejecución.");
            }
        }

        $this->asociarRecintos();
    }

    /** Decisión 1: recintos sin sucursal => la sucursal de sus pedidos (solo con más de una sucursal y sin dudas). */
    private function asociarRecintos()
    {
        if (!$this->existe('recinto', 'id_sucursal_intranet_web') || !$this->existe('empresa_sucursal', 'id_sucursal_intranet')
                || !$this->existe('mesa', 'id_recinto') || !$this->existe('cotizacion', 'id_mesa')) {
            log_message('info', __METHOD__ . ': sin las columnas de sucursal de recintos o pedidos: no se asocia nada.');
            return;
        }
        $vig = $this->existe('empresa_sucursal', 'vigente') ? ' AND vigente IS NOT FALSE' : '';
        $n = $this->ejecutar("SELECT count(DISTINCT id_sucursal_intranet) AS n FROM empresa_sucursal WHERE COALESCE(id_sucursal_intranet, 0) > 0$vig",
            'contar sucursales')->row();
        if (!$n || (int)$n->n < 2) {
            log_message('info', __METHOD__ . ': una sola sucursal: los recintos quedan como están.');
            return;
        }
        // Sucursal de cada pedido: la grabada en el pedido (04-12-2026) o la de la caja de Control de cajas que lo cobró
        $partes = array();
        if ($this->existe('cotizacion', 'id_sucursal_intranet_web')) $partes[] = 'NULLIF(c.id_sucursal_intranet_web, 0)';
        $join = '';
        if ($this->existe('cotizacion', 'id_caja') && $this->existe('caja', 'id_control_caja') && $this->existe('control_caja', 'id_sucursal')) {
            $sucCc = $this->existe('control_caja', 'id_sucursal_intranet') ? 'COALESCE(cc.id_sucursal_intranet, cc.id_sucursal)' : 'cc.id_sucursal';
            $join = ' LEFT JOIN caja cj ON cj.id_caja = c.id_caja AND c.id_caja > 0 LEFT JOIN control_caja cc ON cc.id_control_caja = cj.id_control_caja';
            $partes[] = "NULLIF($sucCc, 0)";
        }
        if (!$partes) {
            log_message('info', __METHOD__ . ': los pedidos no guardan sucursal: no se asocia nada.');
            return;
        }
        $fecha = $this->existe('cotizacion', 'fecha') ? ' AND c.fecha >= current_date - 365' : '';
        $r = $this->ejecutar("WITH suc AS (
                SELECT DISTINCT id_sucursal_intranet AS s FROM empresa_sucursal WHERE COALESCE(id_sucursal_intranet, 0) > 0$vig
            ), uso AS (
                SELECT m.id_recinto, COALESCE(" . implode(', ', $partes) . ") AS s, count(*) AS n
                FROM cotizacion c JOIN mesa m ON m.id_mesa = c.id_mesa$join
                WHERE c.id_mesa > 0$fecha
                GROUP BY 1, 2
            ), conocido AS (
                SELECT u.* FROM uso u JOIN suc ON suc.s = u.s
            ), total AS (
                SELECT id_recinto, sum(n) AS n FROM conocido GROUP BY 1
            ), mejor AS (
                SELECT DISTINCT ON (id_recinto) id_recinto, s, n FROM conocido ORDER BY id_recinto, n DESC, s
            )
            UPDATE recinto r SET id_sucursal_intranet_web = mejor.s
            FROM mejor JOIN total ON total.id_recinto = mejor.id_recinto
            WHERE r.id_recinto = mejor.id_recinto AND COALESCE(r.id_sucursal_intranet_web, 0) = 0
                AND mejor.n >= 3 AND mejor.n >= 0.9 * total.n
            RETURNING r.id_recinto, r.nombre_recinto, mejor.s", 'asociar recintos a su sucursal');
        foreach ($r->result() as $f) {
            log_message('info', __METHOD__ . ": recinto {$f->id_recinto} ({$f->nombre_recinto}) => sucursal {$f->s} (por sus pedidos)");
        }
    }

    public function down()
    {
        // No destructivo a propósito: se perderían las sucursales de los usuarios y las bodegas equivalentes.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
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
}
