<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Migración: 20261219100000
 * Timestamp: 2026-12-19 10:00:00
 *
 * v1.89.0 (pedido del usuario: "que todo se muestre, se guarde y edite en mayúsculas" en los mantenedores; decidió pasar
 * también a mayúsculas lo ya guardado y dejar como se escriben correos, claves, direcciones web, rutas, servidores,
 * impresoras y códigos técnicos).
 *
 * - f_mayus_web(text)        upper() más las letras con tilde y la ñ (en una base con locale C, upper() no las cambia).
 * - f_mayusculas_web()       trigger BEFORE INSERT OR UPDATE OF <columnas>: pasa a mayúsculas solo las columnas que recibe
 *                            como argumentos. Así se guarda igual venga de la web, de una importación o de otro sistema.
 * - trg_mayusculas_web       uno por tabla de mantenedor, con la lista exacta de columnas de nombres (MAPA). No toca
 *                            correos (mail), claves, PIN, códigos de barra, rutas, IP, terminales ni campos técnicos
 *                            (umedida.tipo_web es 'peso'/'volumen' y el código lo compara así).
 * - Datos ya guardados       se pasan a mayúsculas. Si dos filas chocan en un índice único (ej. "Coca" y "COCA" en
 *                            fpago.nombre_fpago), esa fila queda como estaba y se anota en el log.
 *
 * Los triggers del POS en estas tablas (f_addptolprecio, f_addinsumostock, f_add_sucursal_cliente...) solo actúan en
 * INSERT: actualizar los nombres no crea filas. Solo tablas y columnas que existan. Idempotente. PostgreSQL 10 (VPS):
 * EXECUTE PROCEDURE, jsonb_populate_record y FOREACH sobre TG_ARGV.
 */
class Migration_mayusculas_mantenedores_web extends CI_Migration
{
    /** tabla => columnas de nombres que se guardan en mayúsculas */
    const MAPA = array(
        'producto' => array('nombre_producto', 'descripcion_corta', 'detalle_preparacion', 'variante_web'),
        'insumo' => array('nombre_insumo', 'observaciones'),
        'familia' => array('nombre_familia', 'alias'),
        'subfamilia' => array('nombre_subfamilia'),
        'grupo_insumo' => array('nombre_grupo_insumo'),
        'familia_receta' => array('nombre_familia_receta'),
        'seccion' => array('nombre_seccion'),
        'receta' => array('nombre_receta', 'preparacion'),
        'subreceta_web' => array('nombre'),
        'receta_produccion' => array('nombre_receta_produccion'),
        'cliente' => array('nombre_cliente', 'direccion', 'giro', 'referencia_direccion', 'dv'),
        'proveedor' => array('nombre_proveedor', 'nombre_fantasia', 'direccion', 'giro', 'dv'),
        'direcciones_cliente' => array('direccion'),
        'sucursal_cliente' => array('nombre_sucursal_cliente'),
        'solicitante_cliente' => array('nombre'),
        'bodega' => array('nombre_bodega'),
        'lprecio' => array('nombre_lprecio'),
        'umedida' => array('nombre_umedida'),
        'recinto' => array('nombre_recinto'),
        'sector' => array('nombre_sector'),
        'mesa_plano' => array('nombre'),
        'tipo_mesa_web' => array('nombre', 'prefijo'),
        'usuario' => array('nombre_usuario'),
        'rol' => array('nombre_rol'),
        'fpago' => array('nombre_fpago'),
        'tdocumento' => array('nombre_tdocumento'),
        'impuesto' => array('nombre_impuesto', 'observacion'),
        'turno' => array('nombre_turno'),
        'comuna' => array('nombre_comuna'),
        'provincia' => array('nombre_provincia'),
        'ccosto' => array('nombre_ccosto'),
        'canal_venta' => array('nombre_canal_venta'),
        'dimpresion' => array('nombre_dimpresion'),
        'control_caja' => array('nombre_caja'),
        'categoria_agregado_web' => array('nombre'),
        'categoria_menu' => array('nombre_categoria_menu'),
        'menu' => array('nombre_menu'),
        'variante_grupo_web' => array('nombre', 'titulo'),
    );

    public function up()
    {
        $this->ejecutar("CREATE OR REPLACE FUNCTION public.f_mayus_web(t text) RETURNS text LANGUAGE sql IMMUTABLE AS \$f\$
                SELECT translate(upper(t), 'áéíóúàèìòùâêîôûäëïöüñç', 'ÁÉÍÓÚÀÈÌÒÙÂÊÎÔÛÄËÏÖÜÑÇ')
            \$f\$", 'CREATE FUNCTION f_mayus_web');
        $this->ejecutar("CREATE OR REPLACE FUNCTION public.f_mayusculas_web() RETURNS trigger LANGUAGE plpgsql AS \$f\$
            DECLARE
                cambios jsonb := '{}'::jsonb;
                fila jsonb := to_jsonb(NEW);
                col text;
                valor text;
            BEGIN
                FOREACH col IN ARRAY TG_ARGV LOOP
                    valor := fila ->> col;
                    IF valor IS NOT NULL AND valor IS DISTINCT FROM public.f_mayus_web(valor) THEN
                        cambios := cambios || jsonb_build_object(col, public.f_mayus_web(valor));
                    END IF;
                END LOOP;
                IF cambios <> '{}'::jsonb THEN
                    NEW := jsonb_populate_record(NEW, cambios);
                END IF;
                RETURN NEW;
            END
            \$f\$", 'CREATE FUNCTION f_mayusculas_web');

        foreach (self::MAPA as $tabla => $columnas) {
            $cols = $this->columnasTexto($tabla, $columnas);
            if (!$cols) continue;
            $lista = implode(', ', $cols);
            $args = implode(', ', array_map(function ($c) { return "'" . $c . "'"; }, $cols));
            $this->ejecutar("DROP TRIGGER IF EXISTS trg_mayusculas_web ON public.$tabla", "DROP TRIGGER $tabla");
            $this->ejecutar("CREATE TRIGGER trg_mayusculas_web BEFORE INSERT OR UPDATE OF $lista ON public.$tabla
                FOR EACH ROW EXECUTE PROCEDURE public.f_mayusculas_web($args)", "CREATE TRIGGER $tabla");

            // Datos ya guardados: el trigger los pasa a mayúsculas al "actualizarlos". De una vez; si choca con un índice
            // único, fila por fila y las que chocan quedan como estaban.
            $set = implode(', ', array_map(function ($c) { return "$c = $c"; }, $cols));
            $donde = implode(' OR ', array_map(function ($c) { return "$c IS DISTINCT FROM public.f_mayus_web($c)"; }, $cols));
            $this->ejecutar("DO \$d\$
                DECLARE r record;
                BEGIN
                    BEGIN
                        UPDATE public.$tabla SET $set WHERE $donde;
                    EXCEPTION WHEN unique_violation THEN
                        FOR r IN SELECT ctid AS fila FROM public.$tabla WHERE $donde LOOP
                            BEGIN
                                UPDATE public.$tabla SET $set WHERE ctid = r.fila;
                            EXCEPTION WHEN unique_violation THEN NULL;
                            END;
                        END LOOP;
                    END;
                END
                \$d\$", "convertir $tabla");
            $q = $this->db->query("SELECT count(*) AS n FROM public.$tabla WHERE $donde");
            $quedan = $q ? (int)$q->row()->n : 0;
            if ($quedan > 0) {
                log_message('error', __CLASS__ . ": $tabla: $quedan fila(s) no se pasaron a mayúsculas porque chocan con otra igual (índice único)");
            }
        }
        if (!$this->existeFuncion('f_mayusculas_web')) {
            throw new RuntimeException(__METHOD__ . ': no se pudo crear f_mayusculas_web. Se reintenta en la próxima ejecución.');
        }
    }

    public function down()
    {
        foreach (array_keys(self::MAPA) as $tabla) {
            if ($this->tabla($tabla)) $this->db->query("DROP TRIGGER IF EXISTS trg_mayusculas_web ON public.$tabla");
        }
        $this->db->query('DROP FUNCTION IF EXISTS public.f_mayusculas_web()');
        $this->db->query('DROP FUNCTION IF EXISTS public.f_mayus_web(text)');
    }

    /** Las columnas de texto de la lista que existen en la tabla (vacío si la tabla no existe). */
    private function columnasTexto($tabla, $columnas)
    {
        if (!$this->tabla($tabla)) return array();
        $q = $this->db->query("SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ?
            AND data_type IN ('character varying', 'text', 'character')", array($tabla));
        $hay = array();
        foreach (($q ? $q->result() : array()) as $f) $hay[$f->column_name] = true;
        return array_values(array_filter($columnas, function ($c) use ($hay) { return isset($hay[$c]); }));
    }

    private function existeFuncion($nombre)
    {
        $q = $this->db->query("SELECT count(*) AS n FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace WHERE n.nspname = 'public' AND p.proname = ?", array($nombre));
        return $q && (int)$q->row()->n > 0;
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
        $q = $this->db->query("SELECT count(*) AS n FROM information_schema.tables WHERE table_schema = 'public' AND table_name = ? AND table_type = 'BASE TABLE'", array($tabla));
        $fila = ($q && method_exists($q, 'row')) ? $q->row() : null;
        return $fila && (int) $fila->n > 0;
    }
}
