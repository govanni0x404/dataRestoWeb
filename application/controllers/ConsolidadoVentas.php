<?php
defined('BASEPATH') or exit('No direct script access allowed');

class ConsolidadoVentas extends CI_Controller
{
    function __construct()
    {
        parent::__construct();
        $this->load->model(array('MconsolidadoVentas', 'Mconfiguraciones'));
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
        $this->load->view('consolidadoVentas/consolidadoVentas.php');
        $this->load->view('menuFooter.php');
        $this->load->view('consolidadoVentas/js.php');
    }

    public function documento()
    {
        $this->mostrarConsulta('documento', 'Ventas por tipo de documento', 'Tipo de documento', 'Documentos');
    }

    public function horario()
    {
        $this->mostrarConsulta('horario', 'Ventas por horario', 'Horario', 'Documentos');
    }

    public function familia()
    {
        $this->mostrarConsulta('familia', 'Ventas por familia', 'Familia', 'Unidades');
    }

    private function mostrarConsulta($tipo, $titulo, $columnaGrupo, $columnaCantidad)
    {
        $desde = $this->input->get('desde') ?? date('Y-m-d', strtotime('-6 days'));
        $hasta = $this->input->get('hasta') ?? date('Y-m-d');
        $desde = is_string($desde) ? $desde : '';
        $hasta = is_string($hasta) ? $hasta : '';

        $modelo = $this->MconsolidadoVentas;
        $filas = array();
        $error = '';
        if (!$this->fechaValida($desde) || !$this->fechaValida($hasta)) {
            $error = 'Ingresa las dos fechas del período.';
        } elseif ($desde > $hasta) {
            $error = 'La fecha Desde debe ser anterior o igual a Hasta.';
        } elseif ($tipo === 'documento') {
            $filas = $modelo->VentasPorDocumento($desde, $hasta);
        } elseif ($tipo === 'horario') {
            $filas = $modelo->VentasPorHorario($desde, $hasta);
        } else {
            $filas = $modelo->ResumenVentasPorFamilia($desde, $hasta);
        }

        $this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
        $this->load->view('consolidadoVentas/consulta.php', compact(
            'tipo', 'titulo', 'columnaGrupo', 'columnaCantidad', 'desde', 'hasta', 'filas', 'error'
        ));
        $this->load->view('menuFooter.php');
    }

    private function fechaValida($fecha)
    {
        // El atributo date del formulario envía fechas ISO. También se valida al entrar directamente por URL.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha)) {
            return false;
        }
        $partes = explode('-', $fecha);
        return checkdate((int)$partes[1], (int)$partes[2], (int)$partes[0]);
    }

    public function ResumenConsolidadoVentas()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->MconsolidadoVentas->ResumenConsolidadoVentas($desde, $hasta));
    }

    public function MontoTotalventas()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        echo json_encode($this->MconsolidadoVentas->MontoTotalventas($this->input->post('desde'), $this->input->post('hasta')));
    }

    public function ResumenVentasPorFamilia()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->MconsolidadoVentas->ResumenVentasPorFamilia($desde, $hasta));
    }

    public function ResumenVentasPorCanal()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        echo json_encode($this->MconsolidadoVentas->ResumenVentasPorCanal($desde, $hasta));
    }

    public function PDFConsolidadoDeVentas()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url()); //redireccionar al login
        }
        $desde = $this->input->post('desde');
        $hasta = $this->input->post('hasta');
        $idCaja = $this->input->post('id_caja');
        //$detalleDeCaja = $this->input->post('detalleDeCaja');

        $datosEmpresa = $this->MconsolidadoVentas->datosEmpresa();
        $detalleConsolidado = $this->MconsolidadoVentas->detalleConsolidado($desde, $hasta);
        $totalSistema = $this->MconsolidadoVentas->totalSistema($desde, $hasta);
        $datosVentasPorFamilia = $this->MconsolidadoVentas->datosVentasPorFamilia($desde, $hasta);
        $datosCanalDeVentas = $this->MconsolidadoVentas->datosCanalDeVentas($desde, $hasta);
        $obtenerConfiguracionesRestoWeb = $this->Mconfiguraciones->obtenerConfiguracionesRestoWeb();

        $totalCantidadPorFamilia = 0;
        $totaliVAPorFamilia = 0;
        $totalNetoPorFamilia = 0;
        $totalPorFamilia = 0;

        $totalCantidadPorCanalDeVentas = 0;
        $totaliVAPorCanalDeVentas = 0;
        $totalNetoPorCanalDeVentas = 0;
        $totalPorCanalDeVentas = 0;

        require('fpdf/fpdf.php');
        $pdf = new FPDF('P', 'mm', 'Legal', 'Detalle Consolidado De Ventas');
        $pdf->AliasNbPages();
        $pdf->AddPage();
        $pdf->SetFont('Arial', '', 10);



        $pdf->Image(FCPATH . 'assets/img/logo.png', 10, 5, 35, 35, 'PNG');

        $pdf->SetXY(78, 15);
        $pdf->Cell(0, 10, mb_convert_encoding((string)($datosEmpresa[0]->razon_social), 'ISO-8859-1', 'UTF-8'));

        $pdf->Ln(10);

        /*if ($idCaja > 0) {*/
        $pdf->SetX(85);

        $pdf->Cell(0, 5, mb_convert_encoding((string)('DETALLE CONSOLIDADO DE VENTAS '), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        $pdf->SetX(85);
        $pdf->Ln(15);
        $pdf->SetX(10);
        $pdf->Cell(0, 5, mb_convert_encoding((string)('DESDE: ' . $desde), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        $pdf->Cell(0, 5, mb_convert_encoding((string)('HASTA : ' . $hasta), 'ISO-8859-1', 'UTF-8'));

        foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
            if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                $pdf->Ln(10);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD DE VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);   // v1.20.1: sin "$" (es una cantidad, no plata)
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->cantidad_ventas), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_neto), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_iva), 0, 0, 'R');
                $pdf->Ln();
                // v1.20.1: impuesto adicional (ILA), para que neto + IVA + ILA cuadre con el total
                if ((int)($detalleConsolidado[0]->total_ila ?? 0) !== 0) {
                    $pdf->Cell(0, 5, 'TOTAL ILA');
                    $pdf->SetX(70);
                    $pdf->Cell(0, 5, '$   ');
                    $pdf->SetX(70);
                    $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_ila), 0, 0, 'R');
                    $pdf->Ln();
                }
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_ventas), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL DESCUENTOS  (-) '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_descuento), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL GENERAL '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_general), 0, 0, 'R');
                $pdf->Ln(5);
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('MONTO TOTAL VENTAS '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($totalSistema[0]->monto_total_ventas), 0, 0, 'R');
                $pdf->Ln(10);
            } else {
                $pdf->Ln(10);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD DE VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);   // v1.20.1: sin "$" (es una cantidad, no plata)
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->cantidad_ventas), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_ventas), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL DESCUENTOS  (-) '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_descuento), 0, 0, 'R');
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL GENERAL '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($detalleConsolidado[0]->total_general), 0, 0, 'R');
                $pdf->Ln(5);
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('MONTO TOTAL VENTAS '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($totalSistema[0]->monto_total_ventas), 0, 0, 'R');
                $pdf->Ln(10);
            }
        }

        $pdf->Ln();
        $pdf->SetX(88);
        $pdf->Cell(0, 5, mb_convert_encoding((string)('VENTAS POR FAMILIA'), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
            if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('FAMILIA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(55);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD DE VENTA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(105);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(140);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(170);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
            } else {
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('FAMILIA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(90);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD DE VENTA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(175);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
            }
        }

        foreach ($datosVentasPorFamilia as $row) {
            if ($row->monto_total > 0) {
                foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
                    if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                        $pdf->Ln();
                        $pdf->SetX(15);
                        $pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_familia), 'ISO-8859-1', 'UTF-8'));
                        $pdf->SetX(70);
                        $pdf->Cell(0, 5, number_format($row->cantidad));
                        $pdf->SetX(100);
                        $pdf->Cell(23, 5, number_format($row->monto_neto), 0, 0, 'R');
                        $pdf->SetX(130);
                        $pdf->Cell(28, 5, number_format($row->monto_iva), 0, 0, 'R');
                        $pdf->SetX(155);
                        $pdf->Cell(35, 5, number_format($row->monto_total), 0, 0, 'R');
                        $pdf->Ln();
                        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
                        $totalCantidadPorFamilia += $row->cantidad;
                        $totalNetoPorFamilia += $row->monto_neto;
                        $totaliVAPorFamilia += $row->monto_iva;
                        $totalPorFamilia += $row->monto_total;
                    } else {
                        $pdf->Ln();
                        $pdf->SetX(15);
                        $pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_familia), 'ISO-8859-1', 'UTF-8'));
                        $pdf->SetX(107);
                        $pdf->Cell(0, 5, number_format($row->cantidad));
                        $pdf->SetX(162);
                        $pdf->Cell(35, 5, number_format($row->monto_total), 0, 0, 'R');
                        $pdf->Ln();
                        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
                        $totalCantidadPorFamilia += $row->cantidad;
                        $totalPorFamilia += $row->monto_total;
                    }
                }
            }
        }

        foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
            if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                $pdf->Ln(10);
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($totalCantidadPorFamilia));
                $pdf->SetX(110);
                $pdf->Cell(23, 5, number_format($totalNetoPorFamilia));
                $pdf->SetX(145);
                $pdf->Cell(28, 5, number_format($totaliVAPorFamilia));
                $pdf->SetX(177);
                $pdf->Cell(35, 5, number_format($totalPorFamilia));
            } else {
                $pdf->Ln(10);
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(107);
                $pdf->Cell(40, 5, number_format($totalCantidadPorFamilia));
                $pdf->SetX(185);
                $pdf->Cell(35, 5, number_format($totalPorFamilia));
            }
        }

        $pdf->Ln(15);
        $pdf->SetX(88);
        $pdf->Cell(0, 5, mb_convert_encoding((string)('VENTAS POR CANAL'), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
        $pdf->Ln();
        foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
            if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANAL DE VENTA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(55);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(105);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(140);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(170);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
            } else {
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANAL DE VENTA'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(93);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(175);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
                $pdf->Ln();
                $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
            }
        }
        foreach ($datosCanalDeVentas as $row) {
            if ($row->total_ventas > 0) {
                foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
                    if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                        $pdf->Ln();
                        $pdf->SetX(15);
                        $pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_canal_venta), 'ISO-8859-1', 'UTF-8'));
                        $pdf->SetX(70);
                        $pdf->Cell(0, 5, number_format($row->cantidad_ventas));
                        $pdf->SetX(100);
                        $pdf->Cell(23, 5, number_format($row->total_neto), 0, 0, 'R');
                        $pdf->SetX(130);
                        $pdf->Cell(28, 5, number_format($row->total_iva), 0, 0, 'R');
                        $pdf->SetX(157);
                        $pdf->Cell(35, 5, number_format($row->total_ventas), 0, 0, 'R');
                        $pdf->Ln();
                        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
                        $totalCantidadPorCanalDeVentas += $row->cantidad_ventas;
                        $totalNetoPorCanalDeVentas += $row->total_neto;
                        $totaliVAPorCanalDeVentas += $row->total_iva;
                        $totalPorCanalDeVentas += $row->total_ventas;
                    } else {
                        $pdf->Ln();
                        $pdf->SetX(15);
                        $pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_canal_venta), 'ISO-8859-1', 'UTF-8'));
                        $pdf->SetX(107);
                        $pdf->Cell(0, 5, number_format($row->cantidad_ventas));
                        $pdf->SetX(163);
                        $pdf->Cell(35, 5, number_format($row->total_ventas), 0, 0, 'R');
                        $pdf->Ln();
                        $pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
                        $totalCantidadPorCanalDeVentas += $row->cantidad_ventas;
                        $totalPorCanalDeVentas += $row->total_ventas;
                    }
                }
            }
        }
        foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
            if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
                $pdf->Ln(10);
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(70);
                $pdf->Cell(40, 5, number_format($totalCantidadPorCanalDeVentas));
                $pdf->SetX(110);
                $pdf->Cell(23, 5, number_format($totalNetoPorCanalDeVentas));
                $pdf->SetX(145);
                $pdf->Cell(28, 5, number_format($totaliVAPorCanalDeVentas));
                $pdf->SetX(177);
                $pdf->Cell(35, 5, number_format($totalPorCanalDeVentas));
            } else {
                $pdf->Ln(10);
                $pdf->SetX(15);
                $pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
                $pdf->SetX(107);
                $pdf->Cell(40, 5, number_format($totalCantidadPorCanalDeVentas));
                $pdf->SetX(185);
                $pdf->Cell(35, 5, number_format($totalPorCanalDeVentas));
            }
        }

        //$pdf->Ln(170);
        //$pdf->SetX(75);
        //$pdf->Cell(0, 5, mb_convert_encoding((string)('SOLUCIONES INFORMATICAS  DATAMAULE.CL'), 'ISO-8859-1', 'UTF-8'));


        $pdf->Output('DetalleConsolidadoVentas Desde ' . $desde . ' Hasta ' . $hasta . '.pdf', 'I');
    } //fin pdf
}
