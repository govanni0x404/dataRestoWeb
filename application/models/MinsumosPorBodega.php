<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MinsumosPorBodega extends CI_Model
{
	function __construct()
	{
		parent::__construct();
	}

	public function inventarioPorBodega($id_bodega, $id_grupo_insumo, $filtroStock = '')
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());//redireccionar al login
		}
		$this->load->helper('tenant'); $this->db = get_tenant_db($this);
		/*	$q = "SELECT i.id_insumo, i.nombre_insumo, round(sum(si.saldo)) as saldo, gi.nombre_grupo_insumo, b.nombre_bodega
																		 from stock_insumo si
																		 join insumo i on si.id_insumo = i.id_insumo
																		 join bodega b on si.id_bodega=b.id_bodega
																		 join grupo_insumo gi on i.id_grupo_insumo = gi.id_grupo_insumo
																		 group by i.id_insumo, gi.id_grupo_insumo, b.nombre_bodega
																		 order by nombre_insumo";*/

		// Todas las bodegas: una fila por insumo con el stock total y cuántas bodegas lo tienen (el detalle por bodega
		// se ve en el modal). Una bodega: solo sus filas.
		// v1.92.0 (pedido del usuario: "stock por insumo valorizado"): costo neto promedio de hoy y valor = saldo x costo
		$q = "SELECT i.id_insumo, i.nombre_insumo, u.nombre_umedida, trunc(round(sum(si.saldo)::numeric, 9), 3) as saldo, sum(si.saldo) AS saldo_real, COALESCE(gi.nombre_grupo_insumo, '') AS nombre_grupo_insumo,
				COALESCE(i.costo_neto_ppp, 0) AS costo_unitario,
				count(DISTINCT si.id_bodega) AS bodegas, min(b.nombre_bodega) AS nombre_bodega
			from stock_insumo si
			join insumo i on si.id_insumo = i.id_insumo
			join bodega b on b.id_bodega = si.id_bodega
			-- v1.74.2: LEFT JOIN, el stock de un insumo sin familia o sin unidad igual sale
			left join umedida u on i.id_umedida_inventario = u.id_umedida
			left join grupo_insumo gi on i.id_grupo_insumo = gi.id_grupo_insumo
			where 1=1";
		if ($id_bodega > 0) {
			$q = $q . " and b.id_bodega=" . (int)$id_bodega;
		}
		// 05-12-2026 (multisucursal): stock de bodegas de la sucursal de los reportes y centrales ('' = todas)
		$this->load->helper('sucursal_empresa');
		$q .= reporte_bodega_filtro_sql($this->db, 'si.id_bodega');
		if ($id_grupo_insumo > 0) {
			$q = $q . " and i.id_grupo_insumo=" . (int)$id_grupo_insumo;
		}
		$q = $q . " group by i.id_insumo, i.nombre_insumo, gi.nombre_grupo_insumo, u.nombre_umedida, i.costo_neto_ppp";
		// v1.120.0 (pedido del usuario): solo con stock o solo negativos, según el saldo que se ve (cortado a 3 decimales:
		// un -0,0001 se ve 0 y no cuenta como negativo). Con todas las bodegas es el total del insumo; con una, el de esa bodega.
		$saldoVisto = 'trunc(round(sum(si.saldo)::numeric, 9), 3)';
		if ($filtroStock === 'con') $q .= " having $saldoVisto > 0";
		elseif ($filtroStock === 'negativo') $q .= " having $saldoVisto < 0";
		$q .= " order by i.nombre_insumo";

		$consulta = $this->db->query($q);
		$sampleData = $consulta->result();
		$data = array();

		foreach ($sampleData as $key) {
			array_push(
				$data,
				array(
					"id_insumo" => $key->id_insumo,
					"nombre_insumo" => $key->nombre_insumo,
					"saldo" => $key->saldo,
					"nombre_umedida" => $key->nombre_umedida,
					"nombre_bodega" => (int)$key->bodegas > 1 ? (int)$key->bodegas . ' bodegas' : $key->nombre_bodega,
					"bodegas" => (int)$key->bodegas,
					"nombre_grupo_insumo" => $key->nombre_grupo_insumo,
					"costo_unitario" => $this->pesos($key->costo_unitario),
					// v1.98.0: el valor con el stock real (el saldo que se ve va cortado a 3 decimales), igual que el detalle
					"valor" => $this->pesos((float)$key->saldo_real * (float)$key->costo_unitario),
					"valor_num" => round((float)$key->saldo_real * (float)$key->costo_unitario, 2),
				)
			);
		}
		$results = array(
			"sEcho" => 1,
			"iTotalRecords" => count($data),
			"iTotalDisplayRecords" => count($data),
			"aaData" => $data
		);

		return $results;
	}

	public function detalleStockInsumos($id_insumo)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());//redireccionar al login
		}
		$this->load->helper('tenant'); $this->db = get_tenant_db($this);
		$q = "SELECT i.nombre_insumo, trunc(round(si.saldo::numeric, 9), 3) as saldo, b.nombre_bodega,
				COALESCE(i.costo_neto_ppp, 0) AS costo_unitario, round((si.saldo * COALESCE(i.costo_neto_ppp, 0))::numeric, 2) AS valor
			from stock_insumo si
			join insumo i on si.id_insumo = i.id_insumo
			join bodega b on si.id_bodega = b.id_bodega
			where si.id_insumo = " . (int)$id_insumo . "
			";
		$this->load->helper('sucursal_empresa');
		$q .= reporte_bodega_filtro_sql($this->db, 'si.id_bodega');
		$q .= ' ORDER BY b.nombre_bodega';

		$query = $this->db->query($q)->result();
		return $query;
	}

	/** v1.92.0: $12.345,67 */
	private function pesos($n)
	{
		return '$' . number_format((float)$n, 2, ',', '.');
	}

}
