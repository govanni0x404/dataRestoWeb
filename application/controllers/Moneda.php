<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Moneda extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('Mmoneda'));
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
    $this->load->view('moneda/moneda.php');
    $this->load->view('menuFooter.php');
    $this->load->view('moneda/listadoMoneda.php');
    $this->load->view('moneda/jsNuevaMoneda.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeMonedas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->Mmoneda->ListadoDeMonedas());
  }

  public function grabarNuevaMoneda()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_moneda']);
    $miData = array(
      'nombre_moneda' => $d['nombre_moneda'],
    );
    $r = $this->Mmoneda->grabarNuevaMoneda($id, $miData);
    echo json_encode($r);
  }
}