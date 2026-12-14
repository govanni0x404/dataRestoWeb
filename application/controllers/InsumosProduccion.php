<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.63.0 (pedido del usuario): módulo "Producción", bajo Subrecetas. Lista solo los insumos que tienen receta de
 * producción, con lo que lleva cada receta y cuánto cuesta, y deja modificarla con el mismo editor de Insumos
 * (views/insumos/recetaProduccion.php → RecetaProduccion::editor / guardarCompleta). Permiso: el de Insumos
 * (hooks/Permisos.php, $modulo).
 */
class InsumosProduccion extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		$this->load->model('MrecetaProduccion');
	}

	public function index()
	{
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('insumos/produccion.php');
		$this->load->view('menuFooter.php');
		$this->load->view('umedida/jsEquivalencias.php');
		$this->load->view('insumos/recetaProduccion.php');
		$this->load->view('produccion/modalProduccion.php');   // v1.88.0: Realizar producción, la misma ventana de Insumos
		$this->load->view('insumos/produccionJs.php');
	}

	/** Los insumos con producción y los que aún no tienen (no empieza con "listado": no es una consulta libre). */
	public function datos()
	{
		return $this->output->set_content_type('application/json')->set_output(json_encode(array(
			'insumos' => $this->MrecetaProduccion->insumosConProduccion(),
			'sin_produccion' => $this->MrecetaProduccion->insumosSinProduccion(),
		)));
	}
}
