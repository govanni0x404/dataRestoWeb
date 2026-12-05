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
    $id = intval($d['id_comuna'] ?? 0);
    // v1.64.0: nombre vacío o repetido = aviso claro, como en Familias (antes se grababa igual)
    $nombre = trim((string)($d['nombre_comuna'] ?? ''));
    if ($nombre === '') { set_status_header(400); echo json_encode(array('error' => 'Escribe el nombre')); return; }
    if ((int)($d['id_provincia'] ?? 0) <= 0) { set_status_header(400); echo json_encode(array('error' => 'Elige la provincia')); return; }
    $this->load->helper('tenant');
    if (get_tenant_db($this)->query('SELECT 1 FROM comuna WHERE upper(trim(nombre_comuna)) = upper(trim(?)) AND id_comuna <> ? AND id_provincia = ? LIMIT 1',
      array($nombre, (int)$id, (int)($d['id_provincia'] ?? 0)))->row()) {
      set_status_header(409);
      echo json_encode(array('error' => 'Ya existe una comuna llamada "' . $nombre . '"'));
      return;
    }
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
