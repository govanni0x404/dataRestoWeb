<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MresumenDeCompras extends CI_Model
{
	function __construct()
	{
		parent::__construct();
	}

	/**
	 * 05-12-2026 (multisucursal): compras que entraron a bodegas de la sucursal de los reportes o centrales (la de la compra,
	 * compra.id_bodega_web; sin ella, la de compras de Configuraciones). '' = todas.
	 */
	private function filtroSucursal()
	{
		$this->load->helper(array('tenant', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		$bodega = suc_columna($db, 'compra', 'id_bodega_web')
			? 'COALESCE(NULLIF(c.id_bodega_web, 0), (SELECT cf.id_bodega_compra FROM configuracion cf LIMIT 1))'
			: '(SELECT cf.id_bodega_compra FROM configuracion cf LIMIT 1)';
		return reporte_bodega_filtro_sql($db, $bodega);
	}

	public function resumenDeCompras($desde, $hasta)
	{
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        
		// Sin fechas (o con fechas inválidas) se muestra el mes actual
		$jsDateTS = strtotime((string)$desde);
		$de = $jsDateTS !== false && trim((string)$desde) !== '' ? date('Y-m-d', $jsDateTS) : date('Y-m-01');
		$jsDateTS = strtotime((string)$hasta);
		$a = $jsDateTS !== false && trim((string)$hasta) !== '' ? date('Y-m-d', $jsDateTS) : date('Y-m-t');

        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
		$q = "SELECT c.id_compra, p.nombre_proveedor, td.nombre_tdocumento, c.numero_documento, to_char(c.fecha, 'DD-MM-YYYY') as fecha, c.total
			from compra c 
			join proveedor p on c.id_proveedor = p.id_proveedor
			join tdocumento td on c.id_tdocumento = td.id_tdocumento
			where fecha between ? and ?" . $this->filtroSucursal() . "
			order by c.id_compra desc";

		$consulta = $this->db->query($q, array($de, $a));
		$sampleData = $consulta->result();
		$data = array();

		foreach ($sampleData as $key) {
			array_push($data, array(
				// "btn_compras" => '<button onclick="resumenComprasPDF(' . $key->id_compra . ')" type="submit" class="btn btn-danger"><i class="fa fa-file-text-o"></i></button>',
				"id_compra" => $key->id_compra,
				"nombre_proveedor" => $key->nombre_proveedor,
				"nombre_tdocumento" => $key->nombre_tdocumento,
				'numero_documento' => $key->numero_documento,
				'fecha' => $key->fecha,
				'total' => $key->total,
				"btnVerDetalleCompras" => '<button type="button" onclick="detalleFacturas(' . $key->id_compra . ')" class="btn btn-labeled btn-success m-b-5"><span class="btn-label"><i class="glyphicon glyphicon-ok"></i></span>Ver Detalle</button>',				"test" => "",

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

	public function detalleFacturas($id_compra)
	{
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        
        $this->load->helper('tenant'); $this->db = get_tenant_db($this);
		$q = "SELECT i.nombre_insumo, dc.cantidad, round(dc.bruto_unitario) as bruto_unitario, round(dc.bruto_total) as total
			from detalle_compra dc 
			join insumo i on dc.id_insumo = i.id_insumo
			where dc.id_compra = " . (int)$id_compra;
		$q .= ' AND dc.id_compra IN (SELECT c.id_compra FROM compra c WHERE 1 = 1' . $this->filtroSucursal() . ')';

		$consulta = $this->db->query($q);
		$sampleData = $consulta->result();
		$data = array();

		foreach ($sampleData as $key) {
			array_push($data, array(
				"nombre_insumo" => $key->nombre_insumo,
				"cantidad" => $key->cantidad,
				"bruto_unitario" => $key->bruto_unitario,
				'total' => $key->total,
				"test" => "",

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

	public function resumenDeComprasPDF($idCompra, $listadoCompras)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		
		$this->load->helper('tenant'); $this->db = get_tenant_db($this);
		$q = "SELECT c.id_compra, p.nombre_proveedor, td.nombre_tdocumento, c.numero_documento, to_char(c.fecha, 'DD-MM-YYYY') as fecha, c.total
			from compra c 
			join proveedor p on c.id_proveedor = p.id_proveedor
			join tdocumento td on c.id_tdocumento = td.id_tdocumento
			where c.id_compra = " . (int)$idCompra . $this->filtroSucursal() . "
			order by c.id_compra desc";

		$consulta = $this->db->query($q);
		return $consulta->result();
	}
}