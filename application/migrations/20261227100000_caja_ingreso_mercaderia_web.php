<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261227100000
 * Timestamp: 2026-12-27 10:00:00
 *
 * v1.122.0 (pedido del usuario: "un módulo en la caja para que el cajero pueda realizar ingreso de mercancía, para
 * cuando llega, para que no se le descuadre el stock de los insumos"):
 *  - configuracion.caja_ingreso_mercaderia_web: muestra el cuadro "Mercadería" en Caja > Opciones (true = sí, como
 *    viene). Se apaga en Configuraciones > Inventario.
 *  - esbodega.id_caja_web: caja desde la que se hizo el ingreso (NULL = entrada hecha en Bodega > Entrada de bodega).
 *    Sirve para listar los ingresos del turno y reimprimir su comprobante.
 * El ingreso se graba como una entrada de bodega normal (esbodega + detalle_esbodega + stock_insumo): el POS de
 * escritorio, el kardex y Consultas lo leen igual que antes.
 *
 * Columnas nuevas con "_web": el POS de escritorio no las usa. Idempotente (IF NOT EXISTS). Una sentencia por llamada
 * (Regla 9). PostgreSQL 10+.
 */
class Migration_caja_ingreso_mercaderia_web extends CI_Migration
{
    public function up()
    {
        if (!$this->existe('configuracion', 'id_configuracion')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla configuracion. Se reintenta en la próxima ejecución.');
        }
        if (!$this->existe('esbodega', 'id_esbodega')) {
            throw new RuntimeException(__METHOD__ . ': falta la tabla esbodega. Se reintenta en la próxima ejecución.');
        }
        $this->ejecutar("ALTER TABLE public.configuracion ADD COLUMN IF NOT EXISTS caja_ingreso_mercaderia_web boolean DEFAULT true", 'ADD COLUMN configuracion.caja_ingreso_mercaderia_web');
        $this->ejecutar("ALTER TABLE public.esbodega ADD COLUMN IF NOT EXISTS id_caja_web integer", 'ADD COLUMN esbodega.id_caja_web');
        // Regla 7: comprobar en el catálogo antes de darse por aplicada
        foreach (array(array('configuracion', 'caja_ingreso_mercaderia_web'), array('esbodega', 'id_caja_web')) as $c) {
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
