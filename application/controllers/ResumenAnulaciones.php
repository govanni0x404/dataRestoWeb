<?php
defined('BASEPATH') or exit('No direct script access allowed');

class ResumenAnulaciones extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('MresumenAnulaciones'));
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
		$this->load->view('centros/pestanas', array('centro' => 'auditoria', 'activa' => 'mesas'));   // v1.126.0
		$this->load->view('resumenAnulaciones/resumenAnulaciones.php');
		$this->load->view('menuFooter.php');
		$this->load->view('resumenAnulaciones/js.php');
	}

	public function resumenDeAnulaciones()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
        $id_usuario = $this->input->post('id_usuario');
		$todasLasAnulacionesYeliminaciones=$this->input->post('todasLasAnulacionesYeliminaciones');
        $soloAnulaciones=$this->input->post('soloAnulaciones');
        $soloEliminaciones=$this->input->post('soloEliminaciones');
		echo json_encode($this->MresumenAnulaciones->resumenDeAnulaciones($desde, $hasta, $id_usuario,$todasLasAnulacionesYeliminaciones,$soloAnulaciones,$soloEliminaciones));
	}


}