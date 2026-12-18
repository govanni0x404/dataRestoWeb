<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Consultas > Auditoría del tótem (05-12-2026, pedido de Carlos): los pedidos del tótem de un período con lo que pasó con
 * cada uno (cobro, carga en la caja, productos quitados y anulaciones con su justificación y quién lo hizo, venta) y sus
 * observaciones. Solo lectura; el cálculo está en libraries/Totem_resto.php (auditoria).
 */
class AuditoriaTotem extends CI_Controller
{
	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$data = array('nombreUsuario' => $this->session->userdata('nombre_usuario'));
		$this->load->view('menuTop.php', $data);
		$this->load->view('centros/pestanas', array('centro' => 'auditoria', 'activa' => 'totem'));   // v1.126.0
		$this->load->view('auditoriaTotem/auditoriaTotem.php');
		$this->load->view('menuFooter.php');
		$this->load->view('auditoriaTotem/js.php');
	}

	/** POST desde, hasta (AAAA-MM-DD). */
	public function pedidos()
	{
		$this->output->set_content_type('application/json', 'utf-8');
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			$this->output->set_status_header(401)->set_output(json_encode(array('error' => 'Sesión expirada, vuelve a ingresar')));
			return;
		}
		try {
			$this->load->helper('tenant');
			$this->load->library('Totem_resto');
			$db = get_tenant_db($this);
			if (!$this->totem_resto->disponible($db)) {
				$r = array('disponible' => false, 'pedidos' => array());
			} else {
				$r = array('disponible' => true) + $this->totem_resto->auditoria($db, $this->input->post('desde'), $this->input->post('hasta'));
			}
			$this->output->set_output(json_encode($r, JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)));
		} catch (Throwable $e) {
			log_message('error', 'AuditoriaTotem: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'No se pudo leer la auditoría del tótem.')));
		}
	}
}
