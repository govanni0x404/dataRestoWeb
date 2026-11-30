<?php
defined('BASEPATH') or exit('No direct script access allowed');

class ResumenSalidaBodega extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('MresumenSalidaBodega'));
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
		$this->load->view('resumenSalidaBodega/resumenSalidaBodega.php');
		$this->load->view('menuFooter.php');
		$this->load->view('resumenSalidaBodega/js.php');
	}

	public function resumenSalidaBodega()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		$id_usuario = $this->input->post('id_usuario');
		$id_bodega = $this->input->post('id_bodega');
		echo json_encode($this->MresumenSalidaBodega->resumenSalidaBodega($desde, $hasta, $id_usuario, $id_bodega));
	}

	public function detalleResumenSalidaBodega()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_esbodega = $this->input->post('id_esbodega');
		echo json_encode($this->MresumenSalidaBodega->detalleResumenSalidaBodega($id_esbodega));
	}
}