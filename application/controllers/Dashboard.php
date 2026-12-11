<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Dashboard extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('Mdashboard', 'Mconfiguraciones'));
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$data = array(
			'nombreUsuario' => $this->session->userdata('nombre_usuario'),
			//'obtenerDesglozeTodosLosMontos' => json_decode($this->Mconfiguraciones->obtenerDesglozeTodosLosMontos(), true),
			// 'obtenerDesglozeSoloMontoTotal' => json_decode($this->Mconfiguraciones->obtenerDesglozeSoloMontoTotal(), true)

		);
		$this->load->view('menuTop.php', $data);
		$this->load->view('dashboard.php', $data);
		$this->load->view('menuFooter.php');
		$this->load->view('js.php', $data);
		$this->load->view('dashboard_analitica_js.php');   // Análisis del período (arriba del Dashboard)
	}

	/**
	 * Panel "Análisis del período" (arriba del Dashboard): KPIs y gráficos con los mismos filtros (caja y período).
	 * Solo lectura; el cálculo está en models/Manalitica.php.
	 */
	public function analitica()
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			$this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
			return;
		}
		try {
			$this->load->model('Manalitica');
			$this->output->set_output(json_encode($this->Manalitica->analitica(
				(int)$this->input->post('id_caja'), $this->input->post('desde'), $this->input->post('hasta'))));
		} catch (Throwable $e) {
			log_message('error', 'Dashboard::analitica: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => $e->getMessage())));
		}
	}

	/** v1.32.1: detalle de las ventas de mesa (por recinto, tipo de mesa o mesa) del período del Dashboard. Solo lectura. */
	public function ventasMesas()
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			$this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
			return;
		}
		try {
			$this->load->model('Manalitica');
			$in = $this->input;
			$this->output->set_output(json_encode($this->Manalitica->ventasMesas((int)$in->post('id_caja'), $in->post('desde'), $in->post('hasta'),
				(int)$in->post('id_recinto'), (int)$in->post('id_tipo'), (int)$in->post('id_mesa'))));
		} catch (Throwable $e) {
			log_message('error', 'Dashboard: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => $e->getMessage())));
		}
	}

	public function empresa()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Mdashboard->empresa());
	}

	public function totalVentas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');

		echo json_encode($this->Mdashboard->totalVentas($id_caja, $desde, $hasta));
	}

	public function resumenCaja()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->resumenCaja($id_caja, $desde, $hasta));
	}

	public function resumenTipoDocumento()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->resumenTipoDocumento($id_caja, $desde, $hasta));
	}

	public function resumenFormaPago()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->resumenFormaPago($id_caja, $desde, $hasta));
	}

	public function resumenCortesias()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->resumenCortesias($id_caja, $desde, $hasta));
	}

	public function resumenVentasPorPagar()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		// $fecha = $this->input->post('fecha');
		echo json_encode($this->Mdashboard->resumenVentasPorPagar(/*$fecha*/));
	}

	public function detalleMesas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_cotizacion = $this->input->post('id_cotizacion');
		echo json_encode($this->Mdashboard->detalleMesas($id_cotizacion));
	}

	public function ventasPorMesas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->ventasPorMesas($id_caja, $desde, $hasta));
	}

	public function detalleAtencion()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->detalleAtencion($id_caja, $desde, $hasta));
	}

	public function pieVentasPorFamilia()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->pieVentasPorFamilia($id_caja, $desde, $hasta));
	}

	public function tableVentasPorFamilia()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->tableVentasPorFamilia($id_caja, $desde, $hasta));
	}

	public function ventasPorProducto()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		$id_familia = $this->input->post('id_familia');
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->ventasPorProducto($id_caja, $id_familia, $desde, $hasta));
	}

	public function cajasAbiertas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		//$fecha = $this->input->post('fecha');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->cajasAbiertas($desde, $hasta));
	}

	public function PDFDetalleCaja()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		$idCaja = $this->input->post('id_caja');
		//$detalleDeCaja = $this->input->post('detalleDeCaja');

		$datosEmpresa = $this->Mdashboard->datosEmpresa();
		$datosCaja = $this->Mdashboard->datosCaja($desde, $hasta, $idCaja);
		$totalSistema = $this->Mdashboard->totalSistema($desde, $hasta, $idCaja);
		$datosTipoDte = $this->Mdashboard->datosTipoDte($desde, $hasta, $idCaja);
		$datosFpago = $this->Mdashboard->datosFpago($desde, $hasta, $idCaja);
		$datosCortesias = $this->Mdashboard->datosCortesias($desde, $hasta, $idCaja);
		$obtenerConfiguracionesRestoWeb = $this->Mconfiguraciones->obtenerConfiguracionesRestoWeb();

		$totalVentasPorTipoDte = 0;
		$totaliVAPorTipoDte = 0;
		$totalNetoPorTipoDte = 0;
		$totalPorTipoDte = 0;

		$totalCantidadPorFpago = 0;
		$totaliVAPorFpago = 0;
		$totalNetoPorFpago = 0;
		$totalPorFpago = 0;
		$totalPropinaPorFpago = 0;

		$totalCantidadCortesias = 0;
		$totaliVAPorCortesias = 0;
		$totalNetoPorCortesias = 0;
		$totalCortesias = 0;

		require('fpdf/fpdf.php');
		$pdf = new FPDF('P', 'mm', 'Legal', 'Detalle De Caja');

		$pdf->AliasNbPages();
		$pdf->AddPage();
		$pdf->Image(FCPATH . 'assets/img/logo.png', 10, 5, 35, 35, 'PNG');

		$pdf->SetFont('Arial', 'B', 12);
		$pdf->SetXY(78, 15);
		$pdf->SetTextColor(0, 0, 0);
		$pdf->MultiCell(0, 10, mb_convert_encoding((string)($datosEmpresa[0]->razon_social), 'ISO-8859-1', 'UTF-8'));
		$pdf->Ln(5);

		$pdf->SetX(95);
		$pdf->Cell(0, 5, mb_convert_encoding((string)('DETALLE DE CAJA '), 'ISO-8859-1', 'UTF-8'));
		$pdf->Ln();
		$pdf->SetX(85);
		$pdf->Ln(15);
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(40, 5, mb_convert_encoding((string)('DESDE: ' . $desde), 'ISO-8859-1', 'UTF-8'), 1);
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->Cell(40, 5, mb_convert_encoding((string)('HASTA : ' . $hasta), 'ISO-8859-1', 'UTF-8'), 1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Ln(10);

		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($totalSistema[0]->monto_total_ventas), 1, 0, 'R');
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('FONDO FIJO'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($datosCaja[0]->fondo_fijo), 1, 0, 'R');
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('DESCUENTOS'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($datosCaja[0]->descuento), 1, 0, 'R');
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('PROPINAS'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($datosCaja[0]->propina), 1, 0, 'R');
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('INGRESOS'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($datosCaja[0]->ingresos), 1, 0, 'R');
		$pdf->Ln();
		$pdf->SetX(15);
		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Cell(60, 5, mb_convert_encoding((string)('RETIROS'), 'ISO-8859-1', 'UTF-8'),1);
		$pdf->SetFont('Arial', '', 11);
		$pdf->Cell(20, 5, mb_convert_encoding((string)('$   '), 'ISO-8859-1', 'UTF-8'),1,0,'C');
		$pdf->Cell(40, 5, number_format($datosCaja[0]->egresos), 1, 0, 'R');
		$pdf->Ln(10);

		$pdf->SetFont('Arial', 'B', 11);
		$pdf->Ln();
		$pdf->SetX(80);
		$pdf->Cell(0, 5, mb_convert_encoding((string)('RESUMEN POR TIPO DE DOCUMENTO'), 'ISO-8859-1', 'UTF-8'));
		$pdf->Ln();
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
				$pdf->SetX(10);
				$pdf->Cell(55, 5, mb_convert_encoding((string)('TIPO DE DOCUMENTO'), 'ISO-8859-1', 'UTF-8'),1);
				$pdf->Cell(30, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(35, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
			} else {
				$pdf->SetX(15);
				$pdf->Cell(80, 5, mb_convert_encoding((string)('TIPO DE DOCUMENTO'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(80, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
			}
		}
		$pdf->SetFont('Arial', '', 11);
		foreach ($datosTipoDte as $row) {
			if ($row->cantidad > 0) {
				foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
					if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
						$pdf->Ln(5);
						$pdf->SetX(10);
						$pdf->Cell(55, 5, mb_convert_encoding((string)($row->nombre_tdocumento), 'ISO-8859-1', 'UTF-8'),1,0,'C');
						$pdf->Cell(30, 5, number_format($row->cantidad),1,0,'C');
						$totalVentasPorTipoDte += $row->cantidad;
						$totalPorTipoDte += $row->total;
						// Mismo orden que el encabezado: NETO, IVA y al final TOTAL VENTAS
						if ($row->id_tdocumento == 5) {
							$pdf->Cell(40, 5, number_format($row->total),1,0,'C');
							$pdf->Cell(35, 5, number_format('0'),1,0,'C');
							$totalNetoPorTipoDte += $row->total;
							$totaliVAPorTipoDte += 0;
						} else {
							$pdf->Cell(40, 5, number_format($row->neto),1,0,'C');
							$pdf->Cell(35, 5, number_format($row->iva),1,0,'C');
							$totalNetoPorTipoDte += $row->neto;
							$totaliVAPorTipoDte += $row->iva;
						}
						$pdf->Cell(40, 5, number_format($row->total),1,0,'C');
					} else {
						$pdf->SetX(15);
						$pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_tdocumento), 'ISO-8859-1', 'UTF-8'));
						$pdf->SetX(110);
						$pdf->Cell(0, 5, number_format($row->cantidad));
						$pdf->SetX(185);
						$pdf->Cell(0, 5, number_format($row->total));
						$totalVentasPorTipoDte += $row->cantidad;
						$totalPorTipoDte += $row->total;
					}
				}
			}
		}

		$pdf->SetFont('Arial', 'B', 11);
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {

				$pdf->Ln(10);
				$pdf->SetX(10);
				$pdf->Cell(55, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(30, 5, number_format($totalVentasPorTipoDte),1,0,'C');
				$pdf->Cell(40, 5, number_format($totalNetoPorTipoDte),1,0,'C');
				$pdf->Cell(35, 5, number_format($totaliVAPorTipoDte),1,0,'C');
				$pdf->Cell(40, 5, number_format($totalPorTipoDte),1,0,'C');
			} else {
				$pdf->Ln(10);
				$pdf->SetX(10);
				$pdf->Cell(80, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, number_format($totalVentasPorTipoDte),1,0,'C');
				$pdf->Cell(80, 5, number_format($totalPorTipoDte),1,0,'C');
			}
		}

		$pdf->Ln(15);
		$pdf->SetX(80);
		$pdf->Cell(0, 5, mb_convert_encoding((string)('RESUMEN POR FORMA DE PAGO'), 'ISO-8859-1', 'UTF-8'));
		$pdf->Ln();
		$pdf->SetFont('Arial', 'B', 11);
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
				$pdf->SetX(10);
				// 6 columnas: anchos que caben en la hoja (antes PROPINAS quedaba fuera del margen)
				$pdf->Cell(44, 5, mb_convert_encoding((string)('FORMA DE PAGO'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(22, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(34, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(34, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(34, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(28, 5, mb_convert_encoding((string)('PROPINAS'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
			} else {
				$pdf->SetX(15);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('FORMA DE PAGO'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(80);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(125);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(180);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('PROPINAS'), 'ISO-8859-1', 'UTF-8'));
				$pdf->Ln();
			}
		}
		$pdf->SetFont('Arial', '', 11);
		foreach ($datosFpago as $row) {
			if ($row->cantidad > 0) {
				foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
					if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
						$pdf->Ln(5);
						$pdf->SetX(10);
						$pdf->Cell(44, 5, mb_convert_encoding((string)($row->nombre_fpago), 'ISO-8859-1', 'UTF-8'),1,0,'C');
						$pdf->Cell(22, 5, number_format($row->cantidad),1,0,'C');
						$pdf->Cell(34, 5, number_format($row->neto),1,0,'C');
						$pdf->Cell(34, 5, number_format($row->iva),1,0,'C');
						$pdf->Cell(34, 5, number_format($row->total),1,0,'C');
						$pdf->Cell(28, 5, number_format($row->propina),1,0,'C');
						$totalCantidadPorFpago += $row->cantidad;
						$totalNetoPorFpago += $row->neto;
						$totaliVAPorFpago += $row->iva;
						$totalPorFpago += $row->total;
						$totalPropinaPorFpago += $row->propina;
					} else {
						$pdf->Ln(5);
						$pdf->SetX(20);
						$pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_fpago), 'ISO-8859-1', 'UTF-8'));
						$pdf->SetX(90);
						$pdf->Cell(0, 5, number_format($row->cantidad));
						$pdf->SetX(133);
						$pdf->Cell(0, 5, number_format($row->total));
						$pdf->SetX(190);
						$pdf->Cell(0, 5, number_format($row->propina));
						$pdf->Ln();
						$pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
						$totalCantidadPorFpago += $row->cantidad;
						$totalPorFpago += $row->total;
						$totalPropinaPorFpago += $row->propina;
					}
				}
			}
		}
		$pdf->SetFont('Arial', 'B', 11);
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
				$pdf->Ln(10);
				$pdf->SetX(10);
				$pdf->Cell(44, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(22, 5, number_format($totalCantidadPorFpago),1,0,'C');
				$pdf->Cell(34, 5, number_format($totalNetoPorFpago),1,0,'C');
				$pdf->Cell(34, 5, number_format($totaliVAPorFpago),1,0,'C');
				$pdf->Cell(34, 5, number_format($totalPorFpago),1,0,'C');
				$pdf->Cell(28, 5, number_format($totalPropinaPorFpago),1,0,'C');
			} else {
				$pdf->Ln(10);
				$pdf->SetX(20);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(90);
				$pdf->Cell(40, 5, number_format($totalCantidadPorFpago));
				$pdf->SetX(133);
				$pdf->Cell(40, 5, number_format($totalPorFpago));
				$pdf->SetX(190);
				$pdf->Cell(40, 5, number_format($totalPropinaPorFpago));
			}
		}


		$pdf->Ln(15);
		$pdf->SetX(85);
		$pdf->Cell(0, 5, mb_convert_encoding((string)('RESUMEN CORTESIAS'), 'ISO-8859-1', 'UTF-8'));
		$pdf->Ln();
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
				$pdf->SetX(10);
				$pdf->Cell(55, 5, mb_convert_encoding((string)('TIPO DE CORTESIA'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(30, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('TOTAL NETO'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('TOTAL IVA'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(40, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Ln();
			} else {
				$pdf->SetX(15);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('TIPO DE CORTESIA'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(100);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('CANTIDAD'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(175);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('TOTAL VENTAS'), 'ISO-8859-1', 'UTF-8'));
				$pdf->Ln();
				$pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
			}
		}
		foreach ($datosCortesias as $row) {
			if ($row->cantidad > 0) {
				foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
					if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
						$pdf->Ln(5);
						$pdf->SetX(10);
						$pdf->Cell(55, 5, mb_convert_encoding((string)($row->nombre_fpago), 'ISO-8859-1', 'UTF-8'),1,0,'C');
						$pdf->Cell(30, 5, number_format($row->cantidad),1,0,'C');
						$pdf->Cell(40, 5, number_format($row->neto),1,0,'C');
						$pdf->Cell(40, 5, number_format($row->iva),1,0,'C');
						$pdf->Cell(40, 5, number_format($row->total),1,0,'C');
						$pdf->Ln();
						$totalCantidadCortesias += $row->cantidad;
						$totalNetoPorCortesias += $row->neto;
						$totaliVAPorCortesias += $row->iva;
						$totalCortesias += $row->total;
					} else {
						$pdf->Ln(5);
						$pdf->SetX(15);
						$pdf->Cell(0, 5, mb_convert_encoding((string)($row->nombre_fpago), 'ISO-8859-1', 'UTF-8'));
						$pdf->SetX(100);
						$pdf->Cell(0, 5, number_format($row->cantidad));
						$pdf->SetX(180);
						$pdf->Cell(0, 5, number_format($row->total));
						$pdf->Ln();
						$pdf->Cell(0, 5, mb_convert_encoding((string)('____________________________________________________________________________________________________'), 'ISO-8859-1', 'UTF-8'));
						$totalCantidadCortesias += $row->cantidad;
						$totalCortesias += $row->total;
					}
				}
			}
		}
		foreach ($obtenerConfiguracionesRestoWeb as $validacion) {
			if ($validacion->desglozar_monto_neto_iva_total_en_reportes == 't') {
				$pdf->Ln(10);
				$pdf->SetX(10);
				$pdf->Cell(55, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'),1,0,'C');
				$pdf->Cell(30, 5, number_format($totalCantidadCortesias),1,0,'C');
				$pdf->Cell(40, 5, number_format($totalNetoPorCortesias),1,0,'C');
				$pdf->Cell(40, 5, number_format($totaliVAPorCortesias),1,0,'C');
				$pdf->Cell(40, 5, number_format($totalCortesias),1,0,'C');
			}else{
				$pdf->Ln(10);
				$pdf->SetX(15);
				$pdf->Cell(0, 5, mb_convert_encoding((string)('TOTALES'), 'ISO-8859-1', 'UTF-8'));
				$pdf->SetX(105);
				$pdf->Cell(40, 5, number_format($totalCantidadCortesias));
				$pdf->SetX(185);
				$pdf->Cell(40, 5, number_format($totalCortesias));
			}
		}
		$pdf->Output('DetalleDeCaja Desde ' . $desde . ' Hasta ' . $hasta . '.pdf', 'I');
	} //fin pdf


	public function obtenerDetalleDeIngresos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->obtenerDetalleDeIngresos($id_caja, $desde, $hasta));
	}
	public function obtenerDetalleDeRetiros()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->obtenerDetalleDeRetiros($id_caja, $desde, $hasta));
	}

	public function obtenerDetalleDeDescuentos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->obtenerDetalleDeDescuentos($id_caja, $desde, $hasta));
	}

	public function obtenerDetalleDePropinas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id_caja = $this->input->post('id_caja');
		$id_usuario = $this->input->post('id_usuario');
		$desde = $this->input->post('desde');
		$hasta = $this->input->post('hasta');
		echo json_encode($this->Mdashboard->obtenerDetalleDePropinas($id_caja, $desde, $hasta,$id_usuario));
	}
}