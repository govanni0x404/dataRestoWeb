<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Herramientas > Integraciones (04-12-2026, fase 1 de la integración con el tótem y el monitor de cocina).
 * Vincula equipos externos (hoy el tótem, TotemOne) con un código de 6 caracteres y muestra los vinculados para revocarlos.
 * Las claves nunca se ven aquí: el código se canjea en ApiTotem/vincular y la clave se entrega una sola vez a TotemOne.
 * Módulo sensible ("Integraciones" en Privilegios): gerencia o un rol autorizado. Ver libraries/IntegracionClaves.php.
 */
class Integraciones extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->library('IntegracionClaves');
		$this->load->helper('tenant');
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('integraciones/integraciones.php');
		$this->load->view('menuFooter.php');
		$this->load->view('integraciones/js.php');
	}

	/** Integraciones, códigos vigentes, empresas y sucursales para elegir, y si falta algo por configurar. */
	public function datos()
	{
		$this->ejecutar(function () {
			$db = get_tenant_db($this);
			$this->load->model('Mempresas');
			$empresas = $this->Mempresas->disponible() ? $this->Mempresas->selector() : array();
			return $this->integracionclaves->listar($db) + array(
				'configurado' => $this->integracionclaves->secreto() !== null,
				'actualizada' => $this->integracionclaves->tablas($db),
				'empresas' => $empresas,
				'id_sucursal_sesion' => (int)$this->session->userdata('id_sucursal'),
				'url' => rtrim(base_url(), '/'),
			);
		});
	}

	public function generarCodigo()
	{
		$this->ejecutar(function () {
			$r = $this->integracionclaves->crearCodigo(get_tenant_db($this), (string)$this->session->userdata('db_server'),
				(string)$this->session->userdata('bd_name'), (string)$this->input->post('tipo'), (int)$this->input->post('id_sucursal'),
				(string)$this->input->post('nombre'), (int)$this->session->userdata('id_usuario'));
			log_message('info', '[INTEGRACION] código generado por ' . $this->session->userdata('nombre_usuario') . ' para la sucursal ' . (int)$this->input->post('id_sucursal'));
			return $r;
		}, true);
	}

	public function anularCodigo()
	{
		$this->ejecutar(function () {
			return array('anulados' => $this->integracionclaves->anularCodigo(get_tenant_db($this), (string)$this->input->post('codigo')));
		}, true);
	}

	public function revocar()
	{
		$this->ejecutar(function () {
			$n = $this->integracionclaves->revocar(get_tenant_db($this), (int)$this->input->post('id'), (int)$this->session->userdata('id_usuario'));
			if (!$n) throw new Exception('La integración no existe o ya estaba revocada', 404);
			log_message('info', '[INTEGRACION] id=' . (int)$this->input->post('id') . ' revocada por ' . $this->session->userdata('nombre_usuario'));
			return array('revocadas' => $n);
		}, true);
	}

	// ---------------- Tótem: venta y carta (04-12-2026, fase 4; libraries/Totem_resto.php) ----------------

	/** Configuración del tótem, sus usuarios y cajas, y la carta con lo que se ve en el tótem. */
	public function totem()
	{
		$this->ejecutar(function () {
			$db = get_tenant_db($this);
			$this->load->library('Totem_resto');
			if (!$this->totem_resto->disponible($db)) return array('disponible' => false);
			return array('disponible' => true) + $this->totem_resto->datosPantalla($db, (int)$this->session->userdata('id_usuario'), (int)$this->session->userdata('id_rol'));
		});
	}

	public function guardarTotem()
	{
		$this->ejecutar(function () {
			$this->load->library('Totem_resto');
			$r = $this->totem_resto->guardarConfig(get_tenant_db($this), $this->input->post());
			log_message('info', '[TOTEM] configuración guardada por ' . $this->session->userdata('nombre_usuario') . ': ' . json_encode($r));
			return array('config' => $r);
		}, true);
	}

	public function cajaTotem()
	{
		$this->ejecutar(function () {
			$this->load->library('Totem_resto');
			// 05-12-2026: id_pago_electronico_web = la máquina con que cobra el tótem (sin el campo no se cambia)
			$maq = $this->input->post('id_pago_electronico_web');
			return $this->totem_resto->guardarCajaTotem(get_tenant_db($this), (int)$this->input->post('id'), (int)$this->input->post('id_usuario'),
				(int)$this->input->post('id_control_caja'), $maq === null || $maq === '' ? null : (int)$maq);
		}, true);
	}

	public function visibilidadTotem()
	{
		$this->ejecutar(function () {
			$this->load->library('Totem_resto');
			$v = (string)$this->input->post('valor');
			$valor = $v === 'si' ? true : ($v === 'no' ? false : null);
			$tipo = (string)$this->input->post('tipo');
			if ($tipo === 'familia' && $valor === null) throw new Exception('Valor no válido', 400);
			$orden = $this->input->post('orden');
			return $this->totem_resto->guardarVisibilidad(get_tenant_db($this), $tipo, (int)$this->input->post('id'), $valor,
				$orden === null || $orden === '' ? null : (int)$orden);
		}, true);
	}

	/** Responde JSON; los errores salen como {error} con su código HTTP (igual que ControlCaja). */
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
			$this->output->set_output(json_encode($accion(), JSON_UNESCAPED_UNICODE));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage()), JSON_UNESCAPED_UNICODE));
		} catch (Throwable $e) {
			log_message('error', 'Integraciones: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
