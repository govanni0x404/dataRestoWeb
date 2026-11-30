<?php
defined('BASEPATH') or exit('No direct script access allowed');

class IngresoEventos extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('MingresoEventos'));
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
    $this->load->view('ingresoEvento/ingresoEvento.php');
    $this->load->view('menuFooter.php');
    $this->load->view('ingresoEvento/listadoIngresoEvento.php');
    $this->load->view('ingresoEvento/jsNuevoIngresoEvento.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeIngresoEventos()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->MingresoEventos->ListadoDeIngresoEventos());
  }

  public function grabarNuevoIngresoEvento()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_ingreso_evento']);
    $miData = array(
      'nombre_ingreso_evento' => $d['nombre_ingreso_evento'],
    );
    $r = $this->MingresoEventos->grabarNuevoIngresoEvento($id, $miData);
    echo json_encode($r);
  }
}