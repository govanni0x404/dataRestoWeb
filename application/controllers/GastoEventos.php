<?php
defined('BASEPATH') or exit('No direct script access allowed');

class GastoEventos extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('MgastoEvento'));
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
    $this->load->view('gastoEvento/gastoEvento.php');
    $this->load->view('menuFooter.php');
    $this->load->view('gastoEvento/listadoGastoEvento.php');
    $this->load->view('gastoEvento/jsNuevoGastoEvento.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeGastosEventos()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->MgastoEvento->ListadoDeGastosEventos());
  }

  public function grabarNuevoGastoEvento()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_gasto_evento']);
    $miData = array(
      'nombre_gasto_evento' => $d['nombre_gasto_evento'],
    );
    $r = $this->MgastoEvento->grabarNuevoGastoEvento($id, $miData);
    echo json_encode($r);
  }
}