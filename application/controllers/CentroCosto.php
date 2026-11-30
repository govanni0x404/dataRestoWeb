<?php
defined('BASEPATH') or exit('No direct script access allowed');

class CentroCosto extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model('McentroCosto');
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
    $this->load->view('centroCosto/centroCosto.php');
    $this->load->view('menuFooter.php');
    $this->load->view('centroCosto/listadoCentroCosto.php');
    $this->load->view('centroCosto/jsNuevoCentroCosto.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeCentroDeCostos()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->McentroCosto->ListadoDeCentroDeCostos());
  }

  public function grabarNuevoCentroCosto()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_ccosto']);
    $miData = array(
      'nombre_ccosto' => $d['nombre_ccosto'],
      'esingreso' => $d['esingreso'],
    );
    $r = $this->McentroCosto->grabarNuevoCentroCosto($id, $miData);
    echo json_encode($r);
  }
}
