<?php
defined('BASEPATH') or exit('No direct script access allowed');

class ResumenVentasProductosMes extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('MresumenVentasProductosMes'));
    }

    public function index()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        
        $data = array(
            'nombreUsuario' => $this->session->userdata('nombre_usuario'),
        );
        
        $this->load->view('menuTop.php', $data);
        $this->load->view('resumenVentasProductosMes/resumenventasproductosmes.php');
        $this->load->view('menuFooter.php');
        $this->load->view('resumenVentasProductosMes/js.php');
    }

    public function resumenVentasProductos()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        
        echo json_encode($this->MresumenVentasProductosMes->resumenVentasProductos($desde, $hasta));
    }

    public function detalleProductoMes()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        
        $id_producto = $this->input->post('id_producto');
        $mes = $this->input->post('mes');
        
        // v1.20.0: $mes = 'AAAA-MM' (el botón "Ver Detalle" del resumen)
        echo json_encode($this->MresumenVentasProductosMes->detalleProductoMes($id_producto, $mes));
    }

}