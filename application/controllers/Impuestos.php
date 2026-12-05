<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Impuestos extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('Mimpuestos'));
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
        $this->load->view('impuestos/impuestos.php');
        $this->load->view('menuFooter.php');
        $this->load->view('impuestos/listadoImpuestos.php');
        $this->load->view('impuestos/jsNuevoImpuesto.php');
        $this->load->view('funciones.php');
    }

    public function ListadoDeImpuestos()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        echo json_encode($this->Mimpuestos->ListadoDeImpuestos());
    }

    public function grabarNuevoImpuesto()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $d = $this->input->post('prod');
        if (!is_array($d)) { // sin datos del formulario: no se graba nada
        	echo json_encode(array('error' => 'Datos incompletos'));
        	return;
        }
        $id = intval($d['id_impuesto'] ?? 0);
        // v1.64.0: el servidor también revisa nombre y tasa (antes se grababa lo que llegara)
        $nombre = trim((string)($d['nombre_impuesto'] ?? ''));
        $valor = str_replace(',', '.', trim((string)($d['valor'] ?? '')));
        if ($nombre === '') { set_status_header(400); echo json_encode(array('error' => 'Escribe el nombre del impuesto')); return; }
        if (!is_numeric($valor) || (float)$valor < 0 || (float)$valor > 100) {
            set_status_header(400); echo json_encode(array('error' => 'La tasa debe ser un número entre 0 y 100')); return;
        }
        $miData = array(
            'nombre_impuesto' => mb_substr($nombre, 0, 100),
            'valor' => (float)$valor,
            'observacion' => (string)($d['observacion'] ?? ''),
            'codigo_sii' => (string)($d['codigo_sii'] ?? ''),
        );
        // v1.64.0: "recuperable" no está en la pantalla: se pone en false solo al crear. Antes cada modificación lo
        // dejaba en false y borraba lo que tuviera el impuesto
        if ($id <= 0) $miData['recuperable'] = false;
        $r = $this->Mimpuestos->grabarNuevoImpuesto($id, $miData);
        echo json_encode($r);
    }
}