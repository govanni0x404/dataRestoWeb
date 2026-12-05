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
    $id = intval($d['id_provincia'] ?? 0);
    // v1.64.0: nombre vacío o repetido = aviso claro, como en Familias (antes se grababa igual)
    $nombre = trim((string)($d['nombre_provincia'] ?? ''));
    if ($nombre === '') { set_status_header(400); echo json_encode(array('error' => 'Escribe el nombre')); return; }
    $this->load->helper('tenant');
    if (get_tenant_db($this)->query('SELECT 1 FROM provincia WHERE upper(trim(nombre_provincia)) = upper(trim(?)) AND id_provincia <> ? LIMIT 1',
      array($nombre, (int)$id))->row()) {
      set_status_header(409);
      echo json_encode(array('error' => 'Ya existe una provincia llamada "' . $nombre . '"'));
      return;
    }
    $miData = array(
      'nombre_provincia' => $d['nombre_provincia'],
    );
    $r = $this->Mprovincias->grabarNuevaProvincia($id, $miData);
    echo json_encode($r);
  }
}