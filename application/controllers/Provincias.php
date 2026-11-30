<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Provincias extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('Mprovincias'));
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
    $this->load->view('provincia/provincia.php');
    $this->load->view('menuFooter.php');
    $this->load->view('provincia/listadoProvincia.php');
    $this->load->view('provincia/jsNuevaProvincia.php');
    $this->load->view('funciones.php');
  }

  public function ListadoProvincias()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->Mprovincias->ListadoProvincias());
  }

  public function ListadoDeProvinciasDatatable()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->Mprovincias->ListadoDeProvinciasDatatable());
  }

  public function grabarNuevaProvincia()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_provincia']);
    $miData = array(
      'nombre_provincia' => $d['nombre_provincia'],
    );
    $r = $this->Mprovincias->grabarNuevaProvincia($id, $miData);
    echo json_encode($r);
  }
}