<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mesas extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('Mmesas'));
  }

  public function index()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    
    $data = array(
      'nombreUsuario' => $this->session->userdata('nombre_usuario'),
    );
    
    $this->load->helper(array('tenant', 'sucursal_empresa'));
    $this->load->vars(array('sucPantalla' => sucursal_pantalla(get_tenant_db($this)), 'sucQue' => 'las mesas'));   // v1.74.0
    $this->load->view('menuTop.php', $data);
    $this->load->view('mesas/Mesa.php');
    $this->load->view('menuFooter.php');
    $this->load->view('mesas/listadoMesas.php');
    $this->load->view('mesas/jsNuevaMesa.php');
    $this->load->view('tipoMesa/modalTipoMesa.php');   // v1.21.2: crear tipo de mesa con el mismo modal de Tipos de mesa
    $this->load->view('funciones.php');
  }

  public function ListadoDeMesas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    echo json_encode($this->Mmesas->ListadoDeMesas());
  }

  /** 19-11-2026: los tipos de mesa para el select del formulario (Mantención > Recintos > Tipos de mesa) */
  public function tiposMesa()
  {
    $this->output->set_content_type('application/json', 'utf-8');
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
    }
    $this->load->model('Mtipomesa');
    $this->output->set_output(json_encode(array('tipos' => $this->Mtipomesa->opciones(), 'disponible' => $this->Mtipomesa->conMesa())));
  }

  public function crearMultiplesMesas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    
    // 14-11-2026 (QA): antes no había límite (se crearon 500 mesas en medio segundo). Ahora: solo gerencia,
    // de 1 a 50 por vez y hasta 300 mesas en total (Mmesas::MAX_MESAS).
    if ((int)$this->session->userdata('id_rol') !== 1) {
      echo json_encode(array('error' => 'Solo gerencia puede crear mesas'));
      return;
    }
    $d = $this->input->post('prod');
    $cantidad = (is_array($d) && isset($d['cantidad'])) ? intval($d['cantidad']) : 1;
    if ($cantidad < 1 || $cantidad > Mmesas::MAX_POR_VEZ) {
      echo json_encode(array('error' => 'Se pueden crear de 1 a ' . Mmesas::MAX_POR_VEZ . ' mesas por vez'));
      return;
    }

    // v1.23.1: el tipo de las mesas nuevas se elige al crearlas (0 = el por defecto, "General")
    $idTipo = (is_array($d) && isset($d['id_tipo_mesa'])) ? intval($d['id_tipo_mesa']) : 0;
    $this->load->model('Mtipomesa');
    if ($idTipo > 0 && !$this->Mtipomesa->existe($idTipo)) {
      echo json_encode(array('error' => 'El tipo de mesa no existe'));
      return;
    }
    $r = $this->Mmesas->crearMultiplesMesas($cantidad, $idTipo);
    echo json_encode($r);
  }

  public function editarMesa()
  {
      if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
          redirect(base_url());
      }
      
      $d = $this->input->post('prod');
      if (!is_array($d) || empty($d['id_mesa'])) {
          echo json_encode(array('error' => 'Datos inválidos'));
          return;
      }
      $id = intval($d['id_mesa']);
      
      // Convertir string a booleano correctamente
      $vigente_value = $d['vigente'] ?? '';
      if ($vigente_value === 'true' || $vigente_value === true || $vigente_value === 't') {
          $vigente_bool = true;
      } else {
          $vigente_bool = false;
      }
      
      $miData = array(
        'vigente' => $vigente_bool
      );
      // 19-11-2026: tipo de mesa (0 = sin tipo, el nombre de siempre)
      $this->load->model('Mtipomesa');
      if (array_key_exists('id_tipo_mesa', $d) && $this->Mtipomesa->conMesa()) {
          $idTipo = intval($d['id_tipo_mesa']);
          if ($idTipo > 0 && !$this->Mtipomesa->existe($idTipo)) {
              echo json_encode(array('error' => 'El tipo de mesa no existe'));
              return;
          }
          $miData['id_tipo_mesa_web'] = $this->Mtipomesa->idParaGrabar($idTipo);   // v1.22.0: 0 = el por defecto
      }
      
      $r = $this->Mmesas->editarMesa($id, $miData);
      echo json_encode($r);
  }

  /**
   * v1.21.0: cambia de una vez el tipo de varias mesas (botón "Cambiar varias mesas a otro tipo").
   * POST ids[] (id_mesa) e id_tipo_mesa (0 = sin tipo). Responde {ok, cambiadas} o {error}.
   */
  public function cambiarTipoMesas()
  {
    $this->output->set_content_type('application/json', 'utf-8');
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
    }
    if ($this->input->method() !== 'post') {
      return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
    }
    $this->load->model('Mtipomesa');
    if (!$this->Mtipomesa->conMesa()) {
      return $this->output->set_output(json_encode(array('error' => 'Los tipos de mesa no están disponibles en esta base')));
    }
    $ids = $this->input->post('ids');
    $ids = is_array($ids) ? array_values(array_unique(array_filter(array_map('intval', $ids), function ($n) { return $n > 0; }))) : array();
    if (!$ids) {
      return $this->output->set_output(json_encode(array('error' => 'Marca al menos una mesa')));
    }
    if (count($ids) > Mmesas::MAX_MESAS) {
      return $this->output->set_output(json_encode(array('error' => 'Se pueden cambiar hasta ' . Mmesas::MAX_MESAS . ' mesas por vez')));
    }
    $idTipo = (int)$this->input->post('id_tipo_mesa');
    if ($idTipo > 0 && !$this->Mtipomesa->existe($idTipo)) {
      return $this->output->set_output(json_encode(array('error' => 'El tipo de mesa no existe')));
    }
    $this->output->set_output(json_encode($this->Mmesas->cambiarTipo($ids, $idTipo)));
  }
}
