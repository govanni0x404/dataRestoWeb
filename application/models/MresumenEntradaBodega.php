<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MresumenEntradaBodega extends CI_Model
{
	function __construct()
	{
		parent::__construct();
	}

    /**
     * Fecha recibida (DD-MM-YYYY o YYYY-MM-DD) a Y-m-d. Si viene vacía o inválida usa hoy: antes PHP 8 avisaba
     * "Undefined variable $de/$a" y la consulta iba con NULL.
     */
    private function fechaSql($fecha)
    {
        $ts = strtotime((string)$fecha);
        return date('Y-m-d', $ts !== false ? $ts : time());
    }

	/**
	 * v1.126.0 (Inventario > Movimientos): entradas y salidas de bodega en una sola consulta. $tipo: 'entrada', 'salida'
	 * o 'todos' (antes Salida de stock era una copia de esta pantalla con entrada_a_bodega = false).
	 */
	public function resumenEntradaBodega($desde, $hasta, $id_usuario, $id_bodega, $tipo = 'entrada')
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        
        $de = $this->fechaSql($desde);
        $a = $this->fechaSql($hasta) . ' 23:59:59'; // Incluye hasta el final del día

        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        // v1.91.0: valor del movimiento (suma de sus líneas valorizadas; vacío si es anterior a la valorización)
        $valor = $this->db->field_exists('costo_total_web', 'detalle_esbodega')
            ? '(SELECT sum(d.costo_total_web) FROM detalle_esbodega d WHERE d.id_esbodega = eb.id_esbodega)' : 'NULL::numeric';
        $q = "SELECT eb.id_esbodega, b.nombre_bodega, eb.fecha, u.nombre_usuario, to_char(eb.fecha_transaccion, 'HH24:MI:SS') AS hora, eb.observaciones,
        (eb.entrada_a_bodega IS TRUE) AS es_entrada,
        $valor AS valor_total
        from esbodega eb 
        join bodega b on eb.id_bodega=b.id_bodega
        join usuario u on eb.id_usuario=u.id_usuario
        where eb.fecha_transaccion between ? and ?";
        if ($tipo === 'entrada') $q .= ' AND eb.entrada_a_bodega IS TRUE';
        elseif ($tipo === 'salida') $q .= ' AND eb.entrada_a_bodega IS NOT TRUE';
        // 05-12-2026 (multisucursal): movimientos de bodegas de la sucursal de los reportes y centrales ('' = todas)
        $this->load->helper('sucursal_empresa');
        $q .= reporte_bodega_filtro_sql($this->db, 'eb.id_bodega');
        
        if ($id_usuario > 0) {
            $q = $q . " and u.id_usuario=" . (int)$id_usuario;
        }
		if ($id_bodega > 0) {
            $q = $q . " and b.id_bodega=" . (int)$id_bodega;
        }
        $consulta = $this->db->query($q, array($de, $a));
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "id_esbodega" => $key->id_esbodega,
                "nombre_bodega" => $key->nombre_bodega,
                "tipo" => ($key->es_entrada === 't' || $key->es_entrada === true) ? 'Entrada' : 'Salida',
                'fecha' => $key->fecha. ' / ' . $key->hora,
                'nombre_usuario' => $key->nombre_usuario,
                'observaciones' => $key->observaciones,
                'valor_total' => $this->pesos($key->valor_total),
                'valor_total_num' => $key->valor_total === null ? -1 : (float)$key->valor_total,
                'btn_ver_detalle' => ('<button onclick="VerModalDetalleEntradaBodega(' . (int)$key->id_esbodega . ')" type="button" class="btn btn-success btn-md"><i class="fa fa-file-text"></i>VER DETALLE</button>'),
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

	public function detalleResumenEntradaBodega($id_esbodega)
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }

        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
        $valor = $this->db->field_exists('costo_total_web', 'detalle_esbodega')   // v1.91.0
            ? 'deb.costo_unitario_web, deb.costo_total_web' : 'NULL::numeric AS costo_unitario_web, NULL::numeric AS costo_total_web';
        $q = "SELECT deb.id_esbodega, i.nombre_insumo, u.nombre_umedida, deb.cantidad, deb.stock_anterior, deb.nuevo_stock, $valor from detalle_esbodega deb
		left join insumo i on deb.id_insumo=i.id_insumo
        left join umedida u on i.id_umedida_inventario=u.id_umedida
		where deb.id_esbodega=" . (int)$id_esbodega;
        $this->load->helper('sucursal_empresa');
        $q .= ' AND deb.id_esbodega IN (SELECT eb.id_esbodega FROM esbodega eb WHERE 1 = 1'
            . reporte_bodega_filtro_sql($this->db, 'eb.id_bodega') . ')';

        $consulta = $this->db->query($q);
        $sampleData = $consulta->result();
        $data = array();

        foreach ($sampleData as $key) {
            array_push($data, array(
                "nombre_insumo" => $key->nombre_insumo,
                "nombre_umedida" => $key->nombre_umedida,
                "cantidad" => $key->cantidad,
                "stock_anterior" => $key->stock_anterior,
                "nuevo_stock" => $key->nuevo_stock,
                "costo_unitario" => $this->pesos($key->costo_unitario_web),
                "valor" => $this->pesos($key->costo_total_web),
                "valor_num" => $key->costo_total_web === null ? 0 : (float)$key->costo_total_web,
            ));
        }
        $results = array(
            "sEcho" => 1,
            "iTotalRecords" => count($data),
            "iTotalDisplayRecords" => count($data),
            "aaData" => $data
        );

        return $results;
    }

	
    /** v1.91.0: $12.345,67 ("Sin valor" en los movimientos anteriores a la valorización) */
    private function pesos($n)
    {
        return $n === null ? 'Sin valor' : '$' . number_format((float)$n, 2, ',', '.');
    }
}
