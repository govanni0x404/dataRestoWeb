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
    $id = intval($d['id_moneda'] ?? 0);
    // v1.64.0: nombre vacío o repetido = aviso claro, como en Familias (antes se grababa igual)
    $nombre = trim((string)($d['nombre_moneda'] ?? ''));
    if ($nombre === '') { set_status_header(400); echo json_encode(array('error' => 'Escribe el nombre')); return; }
    $this->load->helper('tenant');
    if (get_tenant_db($this)->query('SELECT 1 FROM moneda WHERE upper(trim(nombre_moneda)) = upper(trim(?)) AND id_moneda <> ? LIMIT 1',
      array($nombre, (int)$id))->row()) {
      set_status_header(409);
      echo json_encode(array('error' => 'Ya existe una moneda llamada "' . $nombre . '"'));
      return;
    }
    $miData = array(
      'nombre_moneda' => $d['nombre_moneda'],
    );
    $r = $this->Mmoneda->grabarNuevaMoneda($id, $miData);
    echo json_encode($r);
  }
}