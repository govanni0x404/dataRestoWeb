<?php
defined('BASEPATH') or exit('No direct script access allowed');

class PerfilDeUsuario extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('MperfilDeUsuario'));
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
		$this->load->view('perfilDeUsuario/perfilDeUsuario.php');
		$this->load->view('menuFooter.php');
		$this->load->view('perfilDeUsuario/js.php');
	}

	public function obtenerDatosDelUsuario()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		//$id_usuario = $this->input->post('id_usuario');
		$id_usuario = $this->session->userdata('id_usuario');
		echo json_encode($this->MperfilDeUsuario->obtenerDatosDelUsuario($id_usuario));
	}

	public function obtenerCorreoAccesoWebIntranet()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		//$id_usuario = $this->input->post('id_usuario');
		$id_usuario = $this->session->userdata('id_usuario');
		echo json_encode($this->MperfilDeUsuario->obtenerCorreoAccesoWebIntranet($id_usuario));
	}

}