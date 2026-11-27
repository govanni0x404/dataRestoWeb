<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Subrecetas extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model(array('Mrecetas', 'Msubrecetas'));
		$this->load->helper('tenant');
	}

	public function index()
	{
		$db = get_tenant_db($this);
		$id = (int)$this->input->get('id');
		$subreceta = $id > 0 ? $this->Msubrecetas->obtener($db, $id) : null;
		if ($id > 0 && !$subreceta) show_404();
		$this->output->set_header('Vary: Accept');
		if ($this->input->get_request_header('Accept') === 'application/json') {
			return $this->output->set_content_type('application/json')->set_output(json_encode($subreceta));
		}
		$this->pantalla($db, $subreceta);
	}

	public function catalogo()
	{
		$db = get_tenant_db($this);
		return $this->output->set_content_type('application/json')->set_output(json_encode(array(
			'disponible' => $this->Msubrecetas->disponible($db),
			'subrecetas' => $this->Msubrecetas->catalogo($db, (int)$this->input->get('id_receta'), true),
		)));
	}

	public function guardar()
	{
		if ($this->input->method() !== 'post') show_error('Usa el formulario de Subrecetas para guardar.', 405);
		$db = get_tenant_db($this);
		$id = max(0, (int)$this->input->post('id_subreceta'));
		$datos = array(
			'id_subreceta' => $id,
			'nombre' => trim((string)$this->input->post('nombre')),
			'rendimiento' => (string)$this->input->post('rendimiento'),
			'preparacion' => (string)$this->input->post('preparacion'),
			'insumos' => array(),
		);
		$ids = $this->input->post('id_insumo');
		$cantidades = $this->input->post('cantidad');
		foreach (is_array($ids) ? $ids : array() as $i => $idInsumo) {
			$datos['insumos'][] = array('id_insumo' => (int)$idInsumo, 'cantidad' => $cantidades[$i] ?? '');
		}

		try {
			if ($datos['nombre'] === '' || mb_strlen($datos['nombre']) > 100) throw new RuntimeException('Escribe un nombre de hasta 100 caracteres.');
			if (mb_strlen($datos['preparacion']) > 10000) throw new RuntimeException('La preparación admite hasta 10.000 caracteres.');
			$datos['rendimiento'] = $this->cantidad($datos['rendimiento'], 'Indica cuántas porciones rinde la subreceta.');
			$insumos = array();
			foreach ($datos['insumos'] as $linea) {
				$idInsumo = $linea['id_insumo'];
				if ($idInsumo <= 0) throw new RuntimeException('Selecciona el insumo de cada fila.');
				if (isset($insumos[$idInsumo])) throw new RuntimeException('Agrega cada insumo una sola vez e indica su cantidad total.');
				$insumos[$idInsumo] = $this->cantidad($linea['cantidad'], 'Cada insumo debe tener una cantidad mayor que 0.');
			}
			if (!$insumos) throw new RuntimeException('Agrega al menos un insumo a la subreceta.');

			$idGuardado = $this->Msubrecetas->grabar($db, $id, $datos, $insumos);
			$this->session->set_flashdata('subreceta_guardada', 'Subreceta guardada.');
			redirect(site_url('Subrecetas') . '?id=' . $idGuardado, 'location', 303);
		} catch (RuntimeException $e) {
			$this->output->set_status_header(422);
			$this->pantalla($db, $datos, $e->getMessage());
		}
	}

	private function pantalla($db, $subreceta, $error = '')
	{
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('subrecetas/pantalla.php', array(
			'disponible' => $this->Msubrecetas->disponible($db),
			'subrecetas' => $this->Msubrecetas->catalogo($db),
			'insumos' => $this->Mrecetas->llenarCboInsumos(),
			'subreceta' => $subreceta,
			'error' => $error,
			'avisoguardado' => $this->session->flashdata('subreceta_guardada'),
		));
		$this->load->view('menuFooter.php');
		$this->load->view('recetas/buscadorInsumos.php');
	}

	private function cantidad($valor, $mensaje)
	{
		$valor = is_scalar($valor) ? str_replace(',', '.', trim((string)$valor)) : '';
		if (!preg_match('/^\d{1,8}(?:\.\d{1,6})?$/D', $valor) || (float)$valor <= 0) throw new RuntimeException($mensaje);
		return $valor;
	}
}
