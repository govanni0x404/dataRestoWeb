<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mkardex extends CI_Model
{
    const POR_PAGINA = 50;

    public function consultar($filtros)
    {
        $this->load->helper('tenant');
        $db = get_tenant_db($this);
        $insumos = $db->query('SELECT i.id_insumo, i.nombre_insumo, i.vigente, i.cbarra, u.nombre_umedida, g.nombre_grupo_insumo
            FROM insumo i
            LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_inventario
            LEFT JOIN grupo_insumo g ON g.id_grupo_insumo = i.id_grupo_insumo
            ORDER BY i.nombre_insumo, i.id_insumo')->result();
        // 05-12-2026 (multisucursal): las bodegas de la sucursal de trabajo y las centrales
        $this->load->helper('sucursal_empresa');
        $bodegas = $db->query('SELECT b.id_bodega, b.nombre_bodega FROM bodega b WHERE 1 = 1' . bodega_filtro_sql($db, 'b') . ' ORDER BY b.nombre_bodega')->result();
        // v1.64.0: el kardex y el stock también se limitan a esas bodegas (antes solo la lista: "Todas" o una bodega
        // escrita a mano mostraban movimientos y stock de otras sucursales). null = sin filtro (una sola sucursal).
        $filtros['permitidas'] = bodega_filtro_sql($db, 'b') === '' ? null : array_map('intval', array_column($bodegas, 'id_bodega'));
        if ($filtros['permitidas'] !== null && $filtros['bodega'] > 0 && !in_array((int)$filtros['bodega'], $filtros['permitidas'], true)) {
            $filtros['bodega'] = 0;
        }
        $insumo = array_column($insumos, null, 'id_insumo')[$filtros['insumo']] ?? null;
        $r = $db->query("SELECT to_regclass('public.kardex_insumo_web') IS NOT NULL
            AND to_regclass('public.kardex_corte_web') IS NOT NULL AS disponible")->row();
        $disponible = in_array($r->disponible, array(true, 't'), true);
        $movimientos = array();
        $siguiente = false;
        $resumen = null;
        if ($disponible && $insumo) {
            list($desde, $params) = $this->consulta($db, $filtros);
            $movimientos = $this->movimientos($db, $desde, $params, $filtros['pagina']);
            $siguiente = count($movimientos) > self::POR_PAGINA;
            if ($siguiente) array_pop($movimientos);
            $this->marcarEntradasCaja($db, $movimientos);
            $resumen = $this->resumen($db, $desde, $params, $filtros);
        }
        return compact('insumos', 'insumo', 'bodegas', 'disponible', 'movimientos', 'siguiente', 'resumen');
    }

    /**
     * v1.58.5: resumen arriba de la tabla. Stock actual (de la bodega elegida o de todas) y, en lo que muestra la
     * consulta (fechas y bodega), cuánto entró, cuánto salió y cuántos movimientos hay.
     */
    private function resumen($db, $desde, $params, $filtros)
    {
        $t = $db->query("SELECT count(*) AS movimientos,
                COALESCE(sum(GREATEST(m.cantidad, 0)), 0) AS entradas, COALESCE(sum(GREATEST(-m.cantidad, 0)), 0) AS salidas
            FROM $desde", $params)->row();
        $stock = $db->query('SELECT COALESCE(round(sum(saldo::numeric), 9), 0) AS stock FROM stock_insumo
            WHERE id_insumo = ?' . ($filtros['bodega'] > 0 ? ' AND id_bodega = ?' : $this->sqlPermitidas($filtros, 'id_bodega', false)),
            $filtros['bodega'] > 0 ? array($filtros['insumo'], $filtros['bodega']) : array($filtros['insumo']))->row();
        return array('stock' => (float)$stock->stock, 'entradas' => (float)$t->entradas, 'salidas' => (float)$t->salidas,
            'movimientos' => (int)$t->movimientos);
    }

    /**
     * v1.123.0 (pedido del usuario: "pon que es una entrada a bodega, pero desde la caja, para que se diferencie"): las
     * entradas que se grabaron en Caja > Opciones > Mercadería (esbodega.id_caja_web) salen como "entrada_caja", con el
     * número de la caja. Sin la columna (migración 20261227100000) quedan como entrada a bodega.
     */
    private function marcarEntradasCaja($db, $movimientos)
    {
        $ids = array();
        foreach ($movimientos as $m) if ($m->origen === 'entrada_bodega' && (int)$m->referencia > 0) $ids[(int)$m->referencia] = true;
        if (!$ids) return;
        $col = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = current_schema()
            AND table_name = 'esbodega' AND column_name = 'id_caja_web'");
        if (!$col || !$col->num_rows()) return;
        $r = $db->query('SELECT id_esbodega, id_caja_web FROM esbodega WHERE id_caja_web IS NOT NULL AND id_esbodega IN ('
            . implode(',', array_keys($ids)) . ')');
        $cajas = array();
        foreach ($r ? $r->result() : array() as $e) $cajas[(int)$e->id_esbodega] = (int)$e->id_caja_web;
        foreach ($movimientos as $m) {
            if ($m->origen === 'entrada_bodega' && isset($cajas[(int)$m->referencia])) {
                $m->origen = 'entrada_caja';
                $m->id_caja = $cajas[(int)$m->referencia];
            }
        }
    }

    private function movimientos($db, $desde, $params, $pagina)
    {
        $params[] = self::POR_PAGINA + 1;
        $params[] = ($pagina - 1) * self::POR_PAGINA;
        // Los documentos antiguos pueden traer saldos por defecto o redondeo propio.
        $filas = $db->query("SELECT m.*, b.nombre_bodega,
                to_char(m.fecha, 'DD/MM/YYYY') AS dia,
                CASE WHEN m.con_hora THEN to_char(m.fecha, 'HH24:MI:SS') END AS hora,
                COALESCE(NULLIF(trim(m.usuario), ''), NULLIF(trim(u.nombre_usuario), '')) AS nombre_usuario
            FROM $desde
            ORDER BY m.fecha DESC NULLS LAST, m.historico, m.orden DESC, m.origen
            LIMIT ? OFFSET ?", $params)->result();
        foreach ($filas as $fila) {
            if (!in_array($fila->historico, array(true, 't'), true)) continue;
            if ($fila->stock_antes === null || $fila->stock_despues === null
                || abs((float)$fila->stock_despues - (float)$fila->stock_antes - (float)$fila->cantidad) > 0.000001) {
                $fila->stock_antes = $fila->stock_despues = null;
            }
        }
        return $filas;
    }

    /** "FROM ..." de los movimientos del insumo con los filtros, y sus parámetros (lo usan la tabla y el resumen). */
    private function consulta($db, $filtros)
    {
        $idInsumo = $filtros['insumo'];
        // Se parte del saldo de cada bodega y se revierten los movimientos posteriores.
        // La ventana va antes del rango de fechas y la paginación, que solo deciden qué filas mostrar.
        $sql = array("SELECT k.orden, k.fecha, true AS con_hora, k.id_bodega, k.id_usuario,
            k.usuario, k.origen, k.referencia, k.cantidad, false AS historico,
            k.stock_despues - k.cantidad AS stock_antes, k.stock_despues
            FROM (
                SELECT k.id_movimiento AS orden, k.fecha, k.id_bodega, k.id_usuario, k.usuario,
                    k.origen, k.referencia, k.cantidad,
                    COALESCE(s.saldo, 0) - COALESCE(sum(k.cantidad) OVER (
                        PARTITION BY k.id_bodega ORDER BY k.fecha DESC, k.id_movimiento DESC
                        ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                    ), 0) AS stock_despues
                FROM kardex_insumo_web k
                LEFT JOIN (
                    SELECT id_bodega, round(sum(saldo::numeric), 9) AS saldo
                    FROM stock_insumo WHERE id_insumo = ? GROUP BY id_bodega
                ) s ON s.id_bodega IS NOT DISTINCT FROM k.id_bodega
                WHERE k.id_insumo = ?
            ) k");
        $params = array($idInsumo, $idInsumo);
        $cortes = $db->query('SELECT fuente, ultimo_id FROM kardex_corte_web')->result();
        $historicos = $this->fuentesHistoricas();
        foreach ($cortes as $corte) {
            if ((int)$corte->ultimo_id <= 0 || !isset($historicos[$corte->fuente])) continue;
            $sql[] = $historicos[$corte->fuente];
            $params[] = $idInsumo;
            $params[] = (int)$corte->ultimo_id;
        }
        $donde = array();
        if ($filtros['bodega'] > 0) {
            $donde[] = 'm.id_bodega = ?';
            $params[] = $filtros['bodega'];
        } elseif (($p = $this->sqlPermitidas($filtros, 'm.id_bodega', true)) !== '') {
            $donde[] = substr($p, 5);   // sin el " AND "
        }
        if ($filtros['desde'] !== '') {
            $donde[] = 'm.fecha >= ?::date';
            $params[] = $filtros['desde'];
        }
        if ($filtros['hasta'] !== '') {
            $donde[] = 'm.fecha < ?::date + 1';
            $params[] = $filtros['hasta'];
        }
        $desde = "(" . implode(" UNION ALL ", $sql) . ") m
            LEFT JOIN bodega b ON b.id_bodega = m.id_bodega
            LEFT JOIN usuario u ON u.id_usuario = m.id_usuario
            " . ($donde ? 'WHERE ' . implode(' AND ', $donde) : '');
        return array($desde, $params);
    }

    /** Los documentos antiguos aportan los datos que guardaron en su momento. */
    private function fuentesHistoricas()
    {
        return array(
            'detalle_esbodega' => "SELECT d.id_detalle_esbodega, COALESCE(d.fecha_transaccion, e.fecha_transaccion, e.fecha::timestamp),
                (d.fecha_transaccion IS NOT NULL OR e.fecha_transaccion IS NOT NULL), e.id_bodega, e.id_usuario, NULL,
                CASE WHEN e.entrada_a_bodega THEN 'entrada_bodega' ELSE 'salida_bodega' END,
                e.id_esbodega, abs(d.cantidad)::numeric * CASE WHEN e.entrada_a_bodega THEN 1 ELSE -1 END, true,
                d.stock_anterior::numeric, d.nuevo_stock::numeric
                FROM detalle_esbodega d JOIN esbodega e ON e.id_esbodega = d.id_esbodega
                WHERE d.id_insumo = ? AND d.id_detalle_esbodega <= ? AND d.cantidad IS NOT NULL AND e.entrada_a_bodega IS NOT NULL",
            'detalle_compra' => "SELECT d.id_detalle_compra, COALESCE(c.fecha_transaccion AT TIME ZONE 'America/Santiago', c.fecha),
                c.fecha_transaccion IS NOT NULL, NULL, c.id_usuario, NULL, 'compra', c.id_compra, d.cantidad, true, NULL::numeric, NULL::numeric
                FROM detalle_compra d JOIN compra c ON c.id_compra = d.id_compra
                WHERE d.id_insumo = ? AND d.id_detalle_compra <= ?",
            'produccion' => "SELECT p.id_produccion, COALESCE(p.fecha_transaccion AT TIME ZONE 'America/Santiago', p.fecha::timestamp),
                p.fecha_transaccion IS NOT NULL, p.id_bodega, p.id_usuario, NULL, 'produccion', p.id_produccion, p.cantidad::numeric, true, p.stock_actual::numeric, p.nuevo_stock::numeric
                FROM produccion p WHERE p.id_insumo = ? AND p.id_produccion <= ? AND p.cantidad IS NOT NULL",
            'detalle_inventario' => "SELECT d.id_detalle_inventario, COALESCE(i.fecha_movimiento, i.fecha_inventario::timestamp),
                i.fecha_movimiento IS NOT NULL, COALESCE(NULLIF(d.id_bodega, 0), i.id_bodega), i.id_usuario,
                NULL, 'inventario', i.id_inventario, d.diferencia, true, d.actual, d.nuevo
                FROM detalle_inventario d JOIN inventario i ON i.id_inventario = d.id_inventario
                WHERE d.id_insumo = ? AND d.id_detalle_inventario <= ? AND d.diferencia IS NOT NULL",
            'detalle_inventario_turno' => "SELECT d.id_detalle_inventario_turno, COALESCE(d.fecha_hora, t.fecha_hora),
                true, t.id_bodega, c.id_usuario_rendicion, NULL, 'cierre', t.id_caja,
                (d.cantidad::numeric - d.stock::numeric), true, d.stock::numeric, d.cantidad::numeric
                FROM detalle_inventario_turno d JOIN inventario_turno t ON t.id_inventario_turno = d.id_inventario_turno
                LEFT JOIN caja c ON c.id_caja = t.id_caja
                WHERE d.id_insumo = ? AND d.id_detalle_inventario_turno <= ? AND d.cantidad IS NOT NULL AND d.stock IS NOT NULL",
        );
    }

    /**
     * v1.64.0 (multisucursal): " AND col IN (...)" con las bodegas que se pueden ver; '' sin filtro. $conNulos: también
     * lo sin bodega (compras antiguas del POS), que no es de ninguna sucursal en particular.
     */
    private function sqlPermitidas($filtros, $col, $conNulos)
    {
        if (!isset($filtros['permitidas']) || $filtros['permitidas'] === null) return '';
        $ids = $filtros['permitidas'] ? implode(',', array_map('intval', $filtros['permitidas'])) : '-1';
        return ' AND ' . ($conNulos ? "($col IS NULL OR $col IN ($ids))" : "$col IN ($ids)");
    }
}
