<?php
defined('BASEPATH') or exit('No direct script access allowed');

class TipoEvento extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('MtipoEvento'));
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
    $this->load->view('tipoEvento/tipoEvento.php');
    $this->load->view('menuFooter.php');
    $this->load->view('tipoEvento/listadoTipoEvento.php');
    $this->load->view('tipoEvento/jsNuevoTipoEvento.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeTipoEventos()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->MtipoEvento->ListadoDeTipoEventos());
  }

  public function grabarNuevoTipoEvento()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_tipo_evento']);
    $miData = array(
      'nombre_tipo_evento' => $d['nombre_tipo_evento'],
    );
    $r = $this->MtipoEvento->grabarNuevoTipoEvento($id, $miData);
    echo json_encode($r);
  }
}