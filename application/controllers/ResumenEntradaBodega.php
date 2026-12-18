<?php
defined('BASEPATH') or exit('No direct script access allowed');

class ResumenEntradaBodega extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('MresumenEntradaBodega'));
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$data = array(
			'nombreUsuario' => $this->session->userdata('nombre_usuario'),
		);
		$data['tipos'] = $this->tiposPermitidos();
		$this->load->view('menuTop.php', $data);
		$this->load->view('centros/pestanas', array('centro' => 'inventario', 'activa' => 'movimientos'));   // v1.126.0
		$this->load->view('resumenEntradaBodega/resumenEntradaBodega.php', $data);
		$this->load->view('menuFooter.php');
		$this->load->view('resumenEntradaBodega/js.php');
	}

	public function resumenEntradaBodega()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		$id_usuario = $this->input->post('id_usuario');
		$id_bodega = $this->input->post('id_bodega');
		// v1.126.0: Entradas, Salidas o Todos, según lo que el rol tenga en Privilegios
		$permitidos = $this->tiposPermitidos();
		$tipo = (string)$this->input->post('tipo');
		if (!in_array($tipo, $permitidos, true)) $tipo = count($permitidos) === 2 ? 'todos' : (string)reset($permitidos);
		if ($tipo === 'todos' && count($permitidos) < 2) $tipo = (string)reset($permitidos);
		echo json_encode($this->MresumenEntradaBodega->resumenEntradaBodega($desde, $hasta, $id_usuario, $id_bodega, $tipo));
	}

	/** v1.126.0: tipos de movimiento que el rol puede ver ('todos' si tiene los dos). */
	private function tiposPermitidos()
	{
		$this->load->helper('permisos_web');
		$t = array();
		if (permiso_web($this, 'ResumenEntradaBodega')) $t[] = 'entrada';
		if (permiso_web($this, 'ResumenSalidaBodega')) $t[] = 'salida';
		if (count($t) === 2) array_unshift($t, 'todos');
		return $t;
	}

	public function detalleResumenEntradaBodega()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_esbodega = $this->input->post('id_esbodega');
		echo json_encode($this->MresumenEntradaBodega->detalleResumenEntradaBodega($id_esbodega));
	}
}