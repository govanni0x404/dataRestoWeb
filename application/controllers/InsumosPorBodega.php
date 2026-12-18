<?php
defined('BASEPATH') or exit('No direct script access allowed');

class InsumosPorBodega extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('MinsumosPorBodega'));
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$data = array(
			'nombreUsuario' => $this->session->userdata('nombre_usuario'),
		);
		$this->load->view('menuTop.php', $data);
		$this->load->view('centros/pestanas', array('centro' => 'inventario', 'activa' => 'stock'));   // v1.126.0
		$this->load->view('insumosporbodega/insumosporbodega.php');
		$this->load->view('menuFooter.php');
		$this->load->view('insumosporbodega/js.php');
	}

	public function kardex()
	{
		$this->load->model('Mkardex');
		$filtros = array(
			'insumo' => max(0, (int)$this->input->get('insumo')),
			'bodega' => $this->input->get('todas') === '1' ? 0 : max(0, (int)$this->input->get('bodega')),
			'desde' => $this->fechaKardex($this->input->get('desde')),
			'hasta' => $this->fechaKardex($this->input->get('hasta')),
			'pagina' => min(1000000, max(1, (int)$this->input->get('pagina'))),
		);
		$error = $filtros['desde'] !== '' && $filtros['hasta'] !== '' && $filtros['desde'] > $filtros['hasta']
			? 'La fecha Desde debe ser anterior o igual a Hasta.' : '';
		$data = $this->Mkardex->consultar($filtros) + compact('filtros', 'error');
		$this->load->view('menuTop.php');
		$this->load->view('centros/pestanas', array('centro' => 'inventario', 'activa' => 'kardex'));   // v1.126.0
		$this->load->view('insumosporbodega/kardex', $data);
		$this->load->view('menuFooter.php');
		$this->load->view('recetas/buscadorInsumos', array('mostrarCostoBuscador' => false));
		$this->load->view('insumosporbodega/kardex_filtros');
	}

	private function fechaKardex($fecha)
	{
		if (!is_string($fecha) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $fecha, $partes)) return '';
		return checkdate((int)$partes[2], (int)$partes[3], (int)$partes[1]) ? $fecha : '';
	}

	public function inventarioPorBodega()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_bodega = $this->input->post('id_bodega');
		$id_grupo_insumo = $this->input->post('id_grupo_insumo');
		// v1.120.0: filtro Stock: '' = todos, 'con' = mayor a 0, 'negativo' = menor a 0 (otro valor = todos)
		$filtro = (string)$this->input->post('filtro_stock');
		echo json_encode($this->MinsumosPorBodega->inventarioPorBodega($id_bodega, $id_grupo_insumo, in_array($filtro, array('con', 'negativo'), true) ? $filtro : ''));
	}

	public function detalleStockInsumos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$id_insumo = $this->input->post('id_insumo');
		echo json_encode($this->MinsumosPorBodega->detalleStockInsumos($id_insumo));
	}

}