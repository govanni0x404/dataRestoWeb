<?php
defined('BASEPATH') or exit('No direct script access allowed');

class CanalDeVenta extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('McanalDeVenta'));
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
    $this->load->view('canalVenta/canalVenta.php');
    $this->load->view('menuFooter.php');
    $this->load->view('canalVenta/listadoCanalVenta.php');
    $this->load->view('canalVenta/jsNuevoCanalVenta.php');
    $this->load->view('funciones.php');
  }

  public function ListadoCanalDeVenta()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->McanalDeVenta->ListadoCanalDeVenta());
  }

  public function grabarNuevoCanalDeVenta()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_canal_venta']);
    $miData = array(
      'nombre_canal_venta' => $d['nombre_canal_venta'],
      'id_lprecio' => $d['id_lprecio'],
      'vigente' => $d['vigente'],
      'cortesia' => $d['cortesia'],
    );
    $r = $this->McanalDeVenta->grabarNuevoCanalDeVenta($id, $miData);
    echo json_encode($r);
  }
}
