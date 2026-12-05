<?php
defined('BASEPATH') or exit('No direct script access allowed');

class CierresDeCaja extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('McierresDeCaja'));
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
        $this->load->view('cierresdecaja/cierresdecaja.php');
        $this->load->view('menuFooter.php');
        $this->load->view('cierresdecaja/js.php');
    }

    public function tableCierresDeCaja()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->McierresDeCaja->tableCierresDeCaja($desde, $hasta));
    }

    /**
     * v1.62.0 (pedido del usuario): el informe del cierre en PDF se arma con los mismos datos que el ticket del cierre
     * (Mcaja::datosCierre): sistema / rendido / diferencia por forma de pago, cuadre del efectivo, ventas por documento,
     * productos por familia con su costo y ganancia estimada, ingresos y retiros, anulaciones, propinas y atención por
     * garzón e inventario. Logo actual de Datamaule (antes salía el logo viejo). Con listaCajas: consolidado de varias.
     */
    public function cierreCajaPDF()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        $idCaja = (int)$this->input->post('id_caja');
        $listadoCajas = (string)$this->input->post('listaCajas');
        $this->load->model('Mcaja');
        if ($idCaja > 0) {
            $datos = $this->Mcaja->datosCierre($idCaja, true);
        } else {
            $ids = array_filter(array_map('intval', explode(',', $listadoCajas)));
            $datos = $ids ? $this->Mcaja->datosCierreVarias($ids) : null;
        }
        if (!$datos) {
            echo 'No se encontraron datos de la caja para generar el reporte.';
            return;
        }
        $this->load->library('Cierre_pdf');
        $pdf = $this->cierre_pdf->generar($datos, array(
            'desde' => (string)$this->input->post('desde'),
            'hasta' => (string)$this->input->post('hasta'),
            'version' => function_exists('app_version_short') ? app_version_short() : '',
        ));
        $nombre = $idCaja > 0 ? 'Cierre de caja N ' . $idCaja . '.pdf' : 'Cierre de caja consolidado.pdf';
        $this->output->set_content_type('application/pdf')
            ->set_header('Content-Disposition: inline; filename="' . $nombre . '"')
            ->set_output($pdf);
    }
}
