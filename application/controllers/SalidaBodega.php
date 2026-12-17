<?php
defined('BASEPATH') or exit('No direct script access allowed');

class SalidaBodega extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model('MsalidaBodega');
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
    $this->load->view('salidaBodega/salidaBodega.php');
    $this->load->view('salidaBodega/funciones.php');
    $this->load->view('menuFooter.php');
    $this->load->view('salidaBodega/js.php');
  }

  public function obtenerStockActualPorBodega()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) > 0) {

      $d = $this->input->post('midata');
      $idInsumo =  $this->input->post('id_insumo');
      $idBodega = $this->input->post('id_bodega');
      $this->load->model('MentradaBodega');   // v1.95.1: la misma consulta de Entrada de bodega (antes, una copia en MsalidaBodega)
      echo json_encode($this->MentradaBodega->obtenerStockActualPorBodega($idInsumo, $idBodega));
    }
  }

  
  public function grabarSalidaBodega(){
    if (strlen((string)$this->session->userdata('nombre_usuario')) > 0) {
      
      // Decodificar el JSON recibido
      $d = json_decode((string)$this->input->post('el_json'), true);

      if (!is_array($d) || (int)($d['id_bodega'] ?? 0) <= 0 || empty($d['fecha'])) {
        echo json_encode(array("error" => "JSON inválido o vacío"));
        return;
      }

      $miData = array(
        'folio' => 0,
        'fecha' => $d['fecha'],
        'id_bodega' => $d['id_bodega'],
        'entrada_a_bodega' => false,
        'id_usuario' => $this->session->userdata('id_usuario'),
        // v1.115.3: la columna (esbodega.observaciones) es de 1.000 caracteres; lo que pase se corta en vez de dar error
        'observaciones' => mb_substr(trim((string)($d['observaciones'] ?? '')), 0, 1000),
      );

      $r = $this->MsalidaBodega->grabarSalidaBodega($miData);
      echo json_encode($r);
    }
  }


  public function grabarDetalleSalidaBodega(){
    if (strlen((string)$this->session->userdata('nombre_usuario'))>0) {
        $d = $this->input->post('detalle');
        $idEsBodega = (int)$this->input->post('id');
        $idBodegaStock = (int)$this->input->post('id_bodega_stock');

        // Validar antes de recorrer (sin detalle PHP avisaba "foreach() argument must be of type array")
        if (!is_array($d) || $idEsBodega <= 0 || $idBodegaStock <= 0) {
          echo json_encode(array("error" => "Datos incompletos"));
          return;
        }

        // 16-11-2026 (QA): se revisa todo antes y se graba todo o nada (helpers/movimiento_bodega_helper.php); una salida no saca más de lo que hay
        $this->load->helper(array('tenant', 'movimiento_bodega', 'kardex'));
        $db = get_tenant_db($this);
        $modelo = $this->MsalidaBodega;
        $r = movimiento_bodega_grabar($db, 'salida', $idEsBodega, $idBodegaStock, $d, $this->session->userdata('id_usuario'), function ($miData, $dataUpdateStock) use ($modelo) {
          return $modelo->grabarDetalleSalidaBodega($miData, $dataUpdateStock);
        });
        echo json_encode($r);
    }// fin validacion de usuario

  }//fin grabarDetalleSalida
  

}