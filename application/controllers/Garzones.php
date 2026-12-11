<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.77.1: Mesas > Garzones. Crear y editar a los garzones con su PIN de 4 números y su sucursal (models/Mgarzones.php).
 * El permiso es el módulo "Garzones" de Privilegios (hooks/Permisos.php); gerencia siempre entra.
 */
class Garzones extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('Mgarzones');
	}

	public function index()
	{
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('garzones/garzones.php');
		$this->load->view('menuFooter.php');
		$this->load->view('garzones/js.php');
	}

	public function datos()
	{
		$this->responder(function () { return $this->Mgarzones->datos(); });
	}

	public function guardar()
	{
		$this->responder(function () {
			return $this->Mgarzones->guardar($this->input->post(), (int)$this->session->userdata('id_usuario'));
		}, true);
	}

	private function responder($accion, $soloPost = false)
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if ($soloPost && $this->input->method() !== 'post') {
			return $this->output->set_status_header(405)->set_output(json_encode(array('error' => 'Método no permitido')));
		}
		try {
			$this->output->set_output(json_encode($accion(), JSON_UNESCAPED_UNICODE));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage()), JSON_UNESCAPED_UNICODE));
		} catch (Throwable $e) {
			log_message('error', 'Garzones: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
