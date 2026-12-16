<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.108.0 (pedido del usuario): Consultas > Facturación. Listado de los documentos tributarios (boletas, facturas, notas
 * de crédito...) de todas las cajas, filtrado por tipo de documento y fecha. Solo el listado, sin detalle de productos.
 * Abajo, para el documento elegido:
 *  - Folio 0:  lo deja sin folio y con un número interno nuevo (Mcaja::folioCeroDte), para reenviarlo y que tome otro folio.
 *  - Reenviar: lo vuelve a mandar al proveedor de facturación (Mcaja::reenviarDte, el mismo de la Caja).
 *  - Anular:   anula la venta con las reglas de la Caja (Mcaja::anularVenta): su caja abierta, sin folio del SII, motivo y,
 *              si Configuraciones lo pide, la clave de un administrador.
 * Permiso: módulo FacturacionDocumentos (Privilegios de Usuario > Consultas). Gerencia entra siempre.
 */
class FacturacionDocumentos extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model('Mcaja');
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('facturacionDocumentos/facturacionDocumentos.php');
		$this->load->view('menuFooter.php');
		$this->load->view('facturacionDocumentos/js.php');
	}

	/** Tipos de documento para el filtro, y quién puede autorizar una anulación. */
	public function listarTipos()
	{
		$this->responder(function () {
			return array('tipos' => $this->Mcaja->tiposDocumentoFacturacion()) + $this->Mcaja->autorizadoresAnulacion();
		});
	}

	/** Documentos del rango (desde y hasta en DD-MM-AAAA o DD/MM/AAAA) y tipo (0 = todos). */
	public function listarDocumentos()
	{
		$this->responder(function () {
			$desde = $this->fecha($this->input->post('desde'));
			$hasta = $this->fecha($this->input->post('hasta'));
			if (!$desde || !$hasta) throw new Exception('Elige un rango de fechas válido', 400);
			if ($hasta < $desde) list($desde, $hasta) = array($hasta, $desde);
			return array('documentos' => $this->Mcaja->documentosFacturacion($desde, $hasta, (int)$this->input->post('id_tdocumento')));
		});
	}

	public function folioCero()
	{
		$this->responder(function () {
			return $this->Mcaja->folioCeroDte((int)$this->input->post('id_venta'), (int)$this->session->userdata('id_usuario'));
		}, true);
	}

	public function reenviar()
	{
		$this->responder(function () {
			return $this->Mcaja->reenviarDte((int)$this->input->post('id_venta'));
		}, true);
	}

	public function anular()
	{
		$this->responder(function () {
			$idVenta = (int)$this->input->post('id_venta');
			$caja = $this->Mcaja->cajaParaAnular($idVenta);
			if (!$caja) throw new Exception('Documento no encontrado', 404);
			if ($caja->cerrada) throw new Exception('Su caja ya está cerrada: el documento no se puede anular', 409);
			$aut = $this->input->post('autorizacion');
			$a = $this->Mcaja->anularVenta($caja, (int)$this->session->userdata('id_usuario'), (int)$this->session->userdata('id_rol'),
				$idVenta, $this->input->post('motivo'), is_array($aut) ? $aut : array());
			return array('ok' => true, 'documento' => $a['documento'], 'folio' => $a['folio']);
		}, true);
	}

	/** DD-MM-AAAA o DD/MM/AAAA -> AAAA-MM-DD (null si no es fecha). */
	private function fecha($t)
	{
		if (!preg_match('#^(\d{2})[-/](\d{2})[-/](\d{4})$#', trim((string)$t), $m) || !checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return null;
		return $m[3] . '-' . $m[2] . '-' . $m[1];
	}

	private function responder($accion, $soloPost = false)
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			return $this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
		}
		if ($soloPost && $this->input->method() !== 'post') {
			return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
		}
		try {
			$this->output->set_output(json_encode($accion()));
		} catch (AutorizacionRequerida $e) {
			// La pantalla pide la clave de un administrador y reintenta (igual que la Caja)
			$this->output->set_status_header(403)->set_output(json_encode(array('error' => $e->getMessage(), 'autorizacion' => true)));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
		} catch (Throwable $e) {
			log_message('error', 'FacturacionDocumentos: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
