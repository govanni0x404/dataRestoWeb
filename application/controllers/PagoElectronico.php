<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Mantención > Pago electrónico (19-11-2026): las máquinas POS y los datos que la Caja manda en la petición al programa
 * ApiPagoElectronico del equipo de la caja. Ver Mpagoelectronico. Módulo sensible (tiene la clave del programa): solo
 * gerencia o un rol autorizado en Privilegios.
 */
class PagoElectronico extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model('Mpagoelectronico');
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$data = array('nombreUsuario' => $this->session->userdata('nombre_usuario'));
		$this->load->view('menuTop.php', $data);
		$this->load->view('pagoElectronico/pagoElectronico.php');
		$this->load->view('menuFooter.php');
		$this->load->view('pagoElectronico/cliente.php');
		$this->load->view('pagoElectronico/js.php');
	}

	public function datos()
	{
		$this->ejecutar(function () {
			return $this->Mpagoelectronico->listar();
		});
	}

	public function guardar()
	{
		$this->ejecutar(function () {
			$r = $this->Mpagoelectronico->guardar($this->input->post());
			return $r + $this->Mpagoelectronico->listar();
		}, true);
	}

	public function clavePrueba()
	{
		$this->output->set_header('Cache-Control: no-store');
		$this->ejecutar(function () {
			return array('api_key' => $this->Mpagoelectronico->clavePrueba(
				(int)$this->input->post('id'), (string)$this->input->post('tipo')));
		}, true);
	}

	/**
	 * v1.55.0, envío directo: prueba la API key (y el terminal de Mercado Pago) desde el servidor, sin cobrar. Sin API
	 * key escrita, usa la guardada de esa máquina.
	 */
	public function probarDirecto()
	{
		$this->output->set_header('Cache-Control: no-store');
		$this->ejecutar(function () {
			$id = (int)$this->input->post('id');
			$tipo = (string)$this->input->post('tipo');
			$clave = trim((string)$this->input->post('api_key'));
			if ($clave === '' && $id > 0 && !$this->input->post('borrar_api_key')) $clave = $this->Mpagoelectronico->clavePrueba($id, $tipo);
			$this->load->model('Mpagodirecto');
			return $this->Mpagodirecto->probar($id, $tipo, (string)$this->input->post('terminal_id'), $clave);
		}, true);
	}

	/** v1.55.0: el registro (log) de las peticiones directas de una máquina a Mercado Pago / TUU. */
	public function registro()
	{
		$this->ejecutar(function () {
			$this->load->model('Mpagodirecto');
			return array('registro' => $this->Mpagodirecto->registro((int)$this->input->get('id')));
		});
	}

	/** Responde JSON; los errores salen como {error} con su código HTTP. */
	private function ejecutar($accion, $soloPost = false)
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
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
		} catch (Throwable $e) {
			log_message('error', 'PagoElectronico: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
