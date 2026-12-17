<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Bodega > Traspasos (multisucursal, 05-12-2026). Ver models/Mtraspaso.php.
 * El acceso lo controla el hook Permisos (módulo "TraspasoBodega" en Privilegios, grupo Bodega).
 */
class TraspasoBodega extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model('Mtraspaso');
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$data = array('nombreUsuario' => $this->session->userdata('nombre_usuario'));
		$this->load->view('menuTop.php', $data);
		$this->load->view('traspasoBodega/traspaso.php');
		$this->load->view('menuFooter.php');
		// v1.115.3: el botón verde abre el mismo buscador de insumos de Recetas y Kardex (sin costos)
		$this->load->view('recetas/buscadorInsumos', array('mostrarCostoBuscador' => false));
		$this->load->view('traspasoBodega/js.php');
	}

	/** Bodegas de origen y destino, y los últimos traspasos. */
	public function datos()
	{
		$this->ejecutar(function () {
			return $this->Mtraspaso->bodegas() + array('historial' => $this->Mtraspaso->historial(50));
		});
	}

	/** GET texto, bodega (origen): insumos con su stock en esa bodega. */
	public function insumos()
	{
		$this->ejecutar(function () {
			return array('insumos' => $this->Mtraspaso->buscarInsumos((string)$this->input->get('texto'), (int)$this->input->get('bodega'),
				(string)$this->input->get('todos') === '1'));
		});
	}

	/** POST origen, destino, observacion, lineas[] = {id_insumo, cantidad}. */
	public function grabar()
	{
		$this->ejecutar(function () {
			$p = $this->input->post();
			$r = $this->Mtraspaso->grabar((int)($p['origen'] ?? 0), (int)($p['destino'] ?? 0), isset($p['lineas']) ? $p['lineas'] : array(),
				(string)($p['observacion'] ?? ''), (int)$this->session->userdata('id_usuario'));
			return $r + array('historial' => $this->Mtraspaso->historial(50));
		}, true);
	}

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
			log_message('error', 'TraspasoBodega: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
