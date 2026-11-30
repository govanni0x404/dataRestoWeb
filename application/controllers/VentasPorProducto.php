<?php
defined('BASEPATH') or exit('No direct script access allowed');

class VentasPorProducto extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('MventasPorProducto', 'Mconfiguraciones'));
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
        $this->load->view('ventasPorProducto/ventasPorProducto.php', $data);
        $this->load->view('menuFooter.php');
        $this->load->view('ventasPorProducto/js.php' , $data);
    }

    public function ListadoVentasPorProducto()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->MventasPorProducto->ListadoVentasPorProducto($desde, $hasta));
    }

    public function pieVentasPorProducto()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->MventasPorProducto->pieVentasPorProducto($desde, $hasta));
    }

}