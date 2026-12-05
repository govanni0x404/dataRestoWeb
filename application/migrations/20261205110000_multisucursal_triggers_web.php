<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205110000
 * Timestamp: 2026-12-05 11:00:00
 *
 * Multisucursal (05-12-2026): los triggers de stock que comparte el POS de escritorio leen la bodega elegida por la web,
 * cuando la hay. Con la columna vacía (POS de escritorio, bases de una sola sucursal) hacen exactamente lo mismo que antes.
 *
 *  - f_addconsolidado (detalle_venta): la bodega de cada línea pasa de la del producto a
 *      COALESCE(NULLIF(<detalle_venta>.id_bodega_web, 0), <la del producto>)
 *  - f_addptocomprado (detalle_compra): la compra suma en
 *      COALESCE(<compra.id_bodega_web de su compra>, configuracion.id_bodega_compra)
 *  - f_manejo_stock_menu (detalle_cotizacion): productos con stock propio descuentan de
 *      COALESCE(<bodega de venta de la sucursal del pedido (sucursal_config_web)>, configuracion.id_bodega_venta)
 *
 * Cómo: NO se reescribe la función con un cuerpo fijo. Cada base puede tener otra versión (la instala el POS de escritorio)
 * y pisarla con la de una base de pruebas la retrocedería (Regla 5). Se lee la función instalada (pg_get_functiondef), se
 * cambia SOLO la expresión de la bodega y se vuelve a crear con la marca @migracion (Regla 1) dentro del cuerpo.
 *  - Ya cambiada (lleva la marca): no se toca (idempotente).
 *  - La expresión no está (otra versión de la función): queda como estaba y se anota en el log. No se lanza: esa base sigue
 *    funcionando como antes y la web resuelve la bodega en lo que hace ella misma. No es un "aplicada sin hacer su trabajo"
 *    (Regla 7): el trabajo es condicional a que la función tenga la forma conocida, y el log lo dice.
 *  - Después de reemplazarla se comprueba que el cuerpo instalado tenga la marca; si no, se lanza (Regla 7).
 * down no destructivo.
 */
class Migration_multisucursal_triggers_web extends CI_Migration
{
    private $marca = '-- @migracion 20261205110000';

    public function up()
    {
        $this->parchar('f_addconsolidado', array('detalle_venta' => 'id_bodega_web'),
            '/\(\s*SELECT\s+p\.id_bodega\s+FROM\s+(?:public\.)?producto\s+p\s+WHERE\s+p\.id_producto\s*=\s*(detalle_venta|d)\.id_producto\s*\)/i',
            'COALESCE(NULLIF($1.id_bodega_web, 0), (SELECT p.id_bodega FROM public.producto p WHERE p.id_producto = $1.id_producto))');

        $this->parchar('f_addptocomprado', array('compra' => 'id_bodega_web'),
            '/\(\s*SELECT\s+cf\.id_bodega_compra\s+FROM\s+(?:public\.)?configuracion\s+cf\s*\)/i',
            'COALESCE((SELECT NULLIF(cw.id_bodega_web, 0) FROM public.compra cw WHERE cw.id_compra = new.id_compra), (SELECT cf.id_bodega_compra FROM public.configuracion cf))');

        $this->parchar('f_manejo_stock_menu', array('cotizacion' => 'id_sucursal_intranet_web', 'sucursal_config_web' => 'id_bodega_venta'),
            '/\(\s*select\s+id_bodega_venta\s+from\s+(?:public\.)?configuracion\s+limit\s+1\s*\)/i',
            'COALESCE((SELECT NULLIF(sw.id_bodega_venta, 0) FROM public.cotizacion cw JOIN public.sucursal_config_web sw ON sw.id_sucursal_intranet = cw.id_sucursal_intranet_web WHERE cw.id_cotizacion = new.id_cotizacion), (select id_bodega_venta from configuracion limit 1))');
    }

    /**
     * Cambia en la función $funcion (sin argumentos, de trigger) la expresión $patron por $reemplazo.
     * $requiere: tabla => columna que el reemplazo usa (sin ellas no se toca).
     */
    private function parchar($funcion, $requiere, $patron, $reemplazo)
    {
        $q = $this->db->query("SELECT p.oid FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname = 'public' AND p.proname = ? AND p.pronargs = 0 LIMIT 1", array($funcion));
        $f = ($q && method_exists($q, 'row')) ? $q->row() : null;
        if (!$f) {
            log_message('info', __CLASS__ . ": $funcion no existe en esta base: nada que cambiar.");
            return;
        }
        foreach ($requiere as $tabla => $columna) {
            if (!$this->existe($tabla, $columna)) {
                throw new RuntimeException(__CLASS__ . ": falta $tabla.$columna (migración 20261205100000) para cambiar $funcion. Se reintenta en la próxima ejecución.");
            }
        }
        $def = $this->definicion((int)$f->oid);
        if ($def === '') throw new RuntimeException(__CLASS__ . ": no se pudo leer la definición de $funcion.");
        if (strpos($def, $this->marca) !== false) {
            log_message('info', __CLASS__ . ": $funcion ya tiene la marca: sin cambios.");
            return;
        }
        $nuevo = preg_replace($patron, $reemplazo, $def, -1, $n);
        if ($nuevo === null || $n === 0) {
            log_message('error', __CLASS__ . ": $funcion no tiene la expresión conocida de la bodega (otra versión): queda como estaba. "
                . 'Con varias sucursales, esta base sigue descontando como antes en lo que haga este trigger.');
            return;
        }
        // Regla 1: la marca dentro del cuerpo, justo después del delimitador ($function$ u otro)
        $conMarca = preg_replace('/(\bAS\s+(\$[A-Za-z_0-9]*\$))\r?\n?/', "$1\n" . $this->marca . "\n", $nuevo, 1, $m);
        if ($conMarca === null || $m !== 1) throw new RuntimeException(__CLASS__ . ": no se encontró el inicio del cuerpo de $funcion.");
        $this->ejecutar($conMarca, "CREATE OR REPLACE FUNCTION $funcion");
        if (strpos($this->definicion((int)$f->oid), $this->marca) === false) {
            throw new RuntimeException(__CLASS__ . ": $funcion no quedó con la marca después de reemplazarla. Se reintenta en la próxima ejecución.");
        }
        log_message('info', __CLASS__ . ": $funcion cambiada ($n expresión(es) de bodega).");
    }

    private function definicion($oid)
    {
        $q = $this->db->query('SELECT pg_get_functiondef(?::oid) AS d', array((int)$oid));
        $f = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $f ? (string)$f->d : '';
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
        // No destructivo: con las columnas vacías los triggers hacen lo mismo que antes; volver atrás no aporta nada.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
