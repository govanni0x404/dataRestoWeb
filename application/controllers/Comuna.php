<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Comuna extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('Mcomuna'));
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
    $this->load->view('comunas/comunas.php');
    $this->load->view('menuFooter.php');
    $this->load->view('comunas/listadoComunas.php');
    $this->load->view('comunas/jsNuevaComuna.php');
    $this->load->view('funciones.php');
  }

  public function ListadoDeComunas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->Mcomuna->ListadoDeComunas());
  }

  public function grabarNuevaComuna()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $d = $this->input->post('prod');
    if (!is_array($d)) { // sin datos del formulario: no se graba nada
    	echo json_encode(array('error' => 'Datos incompletos'));
    	return;
    }
    $id = intval($d['id_comuna']);
    $miData = array(
      'nombre_comuna' => $d['nombre_comuna'],
      'id_provincia' => $d['id_provincia'],
    );
    $r = $this->Mcomuna->grabarNuevaComuna($id, $miData);
    if ($r && isset($r['id_comuna'])) {
        echo json_encode(array(
            'success' => true,
            'id_comuna' => $r['id_comuna'],
            'message' => 'Comuna grabada exitosamente'
        ));
    } else {
        echo json_encode($r);
    }
  }

  public function ListarComunas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    echo json_encode($this->Mcomuna->ListarComunas());
  }
}
