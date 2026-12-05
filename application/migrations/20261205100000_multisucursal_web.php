<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261205100000
 * Timestamp: 2026-12-05 10:00:00
 *
 * Multisucursal (pedido de Carlos, 05-12-2026: "cuando una empresa tiene sucursales, los recintos no son los mismos, las
 * mesas y ubicaciones tampoco, bodegas para compras, etc."). Las sucursales vienen de la intranet (empresa_sucursal,
 * id_sucursal_intranet): aquí no se crea ninguna lista de sucursales, solo lo que cada cosa física necesita para saber de
 * cuál es y la configuración propia de cada una.
 *
 *  - sucursal_config_web (nueva): por sucursal de la intranet, bodega de venta, de compra y de merma, lista de precios e
 *    impresora de la caja. Sin fila o en 0 = el valor de Configuraciones (como antes).
 *  - bodega.id_sucursal_intranet_web: sucursal de la bodega; vacío = bodega central (la ven todas).
 *  - mesa.numero_web: número visible de la mesa dentro de su sucursal ("Mesa 1" en cada local); vacío = id_mesa (como antes).
 *  - compra.id_bodega_web: bodega donde entra la compra; vacío = la bodega de compras de Configuraciones (como antes).
 *  - detalle_venta.id_bodega_web: bodega que descuenta la línea (la resuelve la web con varias sucursales); vacío = la del
 *    producto (como antes). La usa f_addconsolidado desde la migración 20261205110000.
 *  - dimpresion_sucursal_web (nueva): impresora (ruta, IP, puerto) y "Sale en" de un destino en una sucursal; sin fila = el
 *    destino como está.
 *  - agente_impresion.id_sucursal_intranet_web y cola_impresion.id_sucursal_intranet_web: el agente de cada local toma solo
 *    los trabajos de su sucursal (y los sin sucursal, como antes).
 *  - traspaso_bodega_web / detalle_traspaso_bodega_web (nuevas): traspasos de insumos entre bodegas (Bodega > Traspasos).
 *    Tablas propias: las transferencia_bodega del POS de escritorio pueden tener triggers propios en algunas bases.
 *
 * Columnas nuevas con "_web": el POS de escritorio no las usa (sus filas quedan en NULL = como hoy). Todo sin DEFAULT
 * (PostgreSQL 10 reescribiría la tabla). Idempotente; Regla 7: se revisa en el catálogo y se lanza si falta algo.
 * down no destructivo.
 */
class Migration_multisucursal_web extends CI_Migration
{
    public function up()
    {
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.sucursal_config_web (
            id_sucursal_intranet integer NOT NULL,
            id_bodega_venta integer,
            id_bodega_compra integer,
            id_bodega_merma integer,
            id_lprecio integer,
            id_dimpresion_caja integer,
            id_usuario integer,
            fecha_modificacion timestamp without time zone DEFAULT now(),
            CONSTRAINT sucursal_config_web_pk PRIMARY KEY (id_sucursal_intranet)
        )', 'CREATE TABLE sucursal_config_web');
        $this->ejecutar("COMMENT ON TABLE public.sucursal_config_web IS 'DataRestoWeb: configuración por sucursal de la intranet (bodegas, lista, impresora de la caja); 0/NULL = la de Configuraciones'",
            'COMMENT sucursal_config_web');

        $this->ejecutar('ALTER TABLE public.bodega ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer', 'ADD COLUMN bodega.id_sucursal_intranet_web');
        $this->ejecutar("COMMENT ON COLUMN public.bodega.id_sucursal_intranet_web IS 'DataRestoWeb: sucursal (intranet) de la bodega; NULL = central'",
            'COMMENT bodega.id_sucursal_intranet_web');
        $this->ejecutar('ALTER TABLE public.mesa ADD COLUMN IF NOT EXISTS numero_web integer', 'ADD COLUMN mesa.numero_web');
        $this->ejecutar("COMMENT ON COLUMN public.mesa.numero_web IS 'DataRestoWeb: número visible de la mesa en su sucursal; NULL = id_mesa'",
            'COMMENT mesa.numero_web');
        $this->ejecutar('ALTER TABLE public.compra ADD COLUMN IF NOT EXISTS id_bodega_web integer', 'ADD COLUMN compra.id_bodega_web');
        $this->ejecutar("COMMENT ON COLUMN public.compra.id_bodega_web IS 'DataRestoWeb: bodega donde entra la compra; NULL = configuracion.id_bodega_compra'",
            'COMMENT compra.id_bodega_web');
        $this->ejecutar('ALTER TABLE public.detalle_venta ADD COLUMN IF NOT EXISTS id_bodega_web integer', 'ADD COLUMN detalle_venta.id_bodega_web');
        $this->ejecutar("COMMENT ON COLUMN public.detalle_venta.id_bodega_web IS 'DataRestoWeb: bodega que descuenta la línea (varias sucursales); NULL = la del producto'",
            'COMMENT detalle_venta.id_bodega_web');

        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.dimpresion_sucursal_web (
            id_dimpresion integer NOT NULL,
            id_sucursal_intranet integer NOT NULL,
            ruta_windows character varying(250),
            ip character varying(60),
            puerto integer,
            sale_en character varying(12),
            fecha_modificacion timestamp without time zone DEFAULT now(),
            CONSTRAINT dimpresion_sucursal_web_pk PRIMARY KEY (id_dimpresion, id_sucursal_intranet)
        )', 'CREATE TABLE dimpresion_sucursal_web');
        $this->ejecutar("COMMENT ON TABLE public.dimpresion_sucursal_web IS 'DataRestoWeb: impresora y Sale en de un destino en una sucursal; sin fila = el destino como está'",
            'COMMENT dimpresion_sucursal_web');

        // Las tablas del agente las crea 20261116100000; si una base no las tuviera, no se crean aquí (no es de esta migración)
        if ($this->hayTabla('agente_impresion')) {
            $this->ejecutar('ALTER TABLE public.agente_impresion ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer',
                'ADD COLUMN agente_impresion.id_sucursal_intranet_web');
        }
        if ($this->hayTabla('cola_impresion')) {
            $this->ejecutar('ALTER TABLE public.cola_impresion ADD COLUMN IF NOT EXISTS id_sucursal_intranet_web integer',
                'ADD COLUMN cola_impresion.id_sucursal_intranet_web');
        }

        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.traspaso_bodega_web (
            id_traspaso serial NOT NULL,
            fecha timestamp without time zone DEFAULT now(),
            id_bodega_origen integer NOT NULL,
            id_bodega_destino integer NOT NULL,
            id_usuario integer,
            id_sucursal_intranet integer,
            observacion character varying(250),
            CONSTRAINT traspaso_bodega_web_pk PRIMARY KEY (id_traspaso)
        )', 'CREATE TABLE traspaso_bodega_web');
        $this->ejecutar('CREATE TABLE IF NOT EXISTS public.detalle_traspaso_bodega_web (
            id_detalle_traspaso serial NOT NULL,
            id_traspaso integer NOT NULL,
            id_insumo integer NOT NULL,
            cantidad double precision NOT NULL,
            costo_unitario double precision,
            CONSTRAINT detalle_traspaso_bodega_web_pk PRIMARY KEY (id_detalle_traspaso)
        )', 'CREATE TABLE detalle_traspaso_bodega_web');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_detalle_traspaso_bodega_web_traspaso ON public.detalle_traspaso_bodega_web (id_traspaso)',
            'INDEX ix_detalle_traspaso_bodega_web_traspaso');
        $this->ejecutar('CREATE INDEX IF NOT EXISTS ix_traspaso_bodega_web_fecha ON public.traspaso_bodega_web (fecha)',
            'INDEX ix_traspaso_bodega_web_fecha');

        foreach (array(array('sucursal_config_web', 'id_bodega_venta'), array('bodega', 'id_sucursal_intranet_web'), array('mesa', 'numero_web'),
                array('compra', 'id_bodega_web'), array('detalle_venta', 'id_bodega_web'), array('dimpresion_sucursal_web', 'sale_en'),
                array('traspaso_bodega_web', 'id_bodega_destino'), array('detalle_traspaso_bodega_web', 'cantidad')) as $tc) {
            if (!$this->existe($tc[0], $tc[1])) {
                throw new RuntimeException(__METHOD__ . ": falta {$tc[0]}.{$tc[1]} después de crearla. Se reintenta en la próxima ejecución.");
            }
        }
    }

    private function hayTabla($tabla)
    {
        $q = $this->db->query('SELECT to_regclass(?) IS NOT NULL AS hay', array('public.' . $tabla));
        $f = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $f && ($f->hay === 't' || $f->hay === true);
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
        // No destructivo a propósito: se perdería la sucursal de bodegas, compras, ventas y la configuración de cada sucursal.
        log_message('info', __METHOD__ . ': sin cambios (down no destructivo).');
    }
}
