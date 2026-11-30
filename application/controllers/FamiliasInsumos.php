<?php
defined('BASEPATH') or exit('No direct script access allowed');

class FamiliasInsumos extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('MfamiliasInsumo'));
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
        $this->load->view('familiasInsumo/familiaInsumo.php');
        $this->load->view('menuFooter.php');
        $this->load->view('familiasInsumo/listadoFamiliaInsumo.php');
        $this->load->view('familiasInsumo/jsNuevaFamilia.php');
        $this->load->view('funciones.php');
    }

    public function ListadoFamiliasInsumo()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        echo json_encode($this->MfamiliasInsumo->ListadoFamiliasInsumo());
    }

    public function grabarNuevaFamiliaInsumo()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $d = $this->input->post('prod');
        $id = intval($d['id_grupo_insumo']);
        $miData = array(
            'nombre_grupo_insumo' => $d['nombre_grupo_insumo'],
        );
        $r = $this->MfamiliasInsumo->grabarNuevaFamiliaInsumo($id, $miData);
        echo json_encode($r);
    }

    public function ListarFamiliasInsumo()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        echo json_encode($this->MfamiliasInsumo->ListarFamiliasInsumo());
    }
}
