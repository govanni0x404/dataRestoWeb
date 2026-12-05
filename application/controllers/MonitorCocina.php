<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Herramientas > Monitor de cocina (04-12-2026, fase 2 del plan "DataRestoWeb + Tótem + Monitor de cocina").
 * - Vínculo con el KDS por sucursal (multisucursal): código de 6 caracteres del admin del KDS, canales y pausa.
 * - Destinos de impresión: "Sale en" papel, monitor, papel y monitor (y la estación del KDS).
 * - Recintos: a qué sucursal (y por eso a qué monitor) van sus mesas.
 * - Bitácora con "Reintentar" y "Enviar ahora" (lo mismo que hace KdsCli cada 3 s).
 * Módulo sensible ("MonitorCocina" en Privilegios): guarda la clave del KDS. Ver libraries/Kds_resto.php.
 */
class MonitorCocina extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->library('Kds_resto');
		$this->load->helper(array('tenant', 'integracion'));
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) redirect(base_url());
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('monitorCocina/monitorCocina.php');
		$this->load->view('menuFooter.php');
		$this->load->view('monitorCocina/js.php');
	}

	public function datos()
	{
		$this->ejecutar(function () {
			$db = get_tenant_db($this);
			$disponible = $this->kds_resto->disponible($db);
			return array(
				'disponible' => $disponible,
				'configurado' => integracion_secreto() !== null && integracion_cifrador() !== null,
				'sucursales' => $this->sucursales(),
				'vinculos' => $disponible ? $this->kds_resto->configuraciones($db) : array(),
				'destinos' => $disponible ? $this->kds_resto->destinos($db) : array(),
				'recintos' => $disponible ? $this->kds_resto->recintos($db) : array(),
				'bitacora' => $disponible ? $this->kds_resto->bitacora($db) : array(),
			);
		});
	}

	public function vincular()
	{
		$this->ejecutar(function () {
			$idSucursal = (int)$this->input->post('id_sucursal');
			$nombre = '';
			foreach ($this->sucursales() as $s) if ($s['id'] === $idSucursal) $nombre = $s['nombre'];
			$etiqueta = 'DataRestoWeb · ' . trim((string)$this->session->userdata('nombre_cliente')) . ($nombre !== '' ? ' · ' . $nombre : '');
			// 05-12-2026: dirección con la que el KDS llega a este DataRestoWeb para avisar los estados (webhook). Por defecto la
			// de la página; RESTO_KDS_WEBHOOK_URL la cambia cuando el KDS no la alcanza (KDS en Docker y la web en localhost del
			// mismo equipo: http://host.docker.internal:8002). Queda registrada en el KDS al vincular.
			$urlWebhook = trim((string)(function_exists('_resto_env_raw') ? _resto_env_raw('RESTO_KDS_WEBHOOK_URL', '') : getenv('RESTO_KDS_WEBHOOK_URL')));
			if (!preg_match('#^https?://[^\s/]+#i', $urlWebhook)) $urlWebhook = base_url();
			$r = $this->kds_resto->vincular(get_tenant_db($this), (string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'),
				$idSucursal, (string)$this->input->post('url'), (string)$this->input->post('codigo'), $urlWebhook, $etiqueta,
				(int)$this->session->userdata('id_usuario'));
			log_message('info', '[KDS] sucursal ' . $idSucursal . ' vinculada por ' . $this->session->userdata('nombre_usuario'));
			return $r;
		}, true);
	}

	public function guardar()
	{
		$this->ejecutar(function () {
			$c = (array)$this->input->post('canales');
			$si = function ($k) use ($c) { return isset($c[$k]) && $c[$k] !== 'false' && $c[$k] !== '0'; };
			$this->kds_resto->guardar(get_tenant_db($this), (string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'),
				(int)$this->input->post('id_sucursal'), $this->input->post('activo') === '1',
				array('mesas' => $si('mesas'), 'directa' => $si('directa'), 'delivery' => $si('delivery'), 'totem' => $si('totem')));
			return array('ok' => true);
		}, true);
	}

	public function desvincular()
	{
		$this->ejecutar(function () {
			$n = $this->kds_resto->desvincular(get_tenant_db($this), (string)$this->session->userdata('db_server'), (string)$this->session->userdata('bd_name'),
				(int)$this->input->post('id_sucursal'));
			log_message('info', '[KDS] sucursal ' . (int)$this->input->post('id_sucursal') . ' desvinculada por ' . $this->session->userdata('nombre_usuario'));
			return array('desvinculados' => $n);
		}, true);
	}

	public function estaciones()
	{
		$this->ejecutar(function () {
			return array('estaciones' => $this->kds_resto->actualizarEstaciones(get_tenant_db($this), (int)$this->input->post('id_sucursal')));
		}, true);
	}

	public function destino()
	{
		$this->ejecutar(function () {
			$this->kds_resto->guardarDestino(get_tenant_db($this), (int)$this->input->post('id'), (string)$this->input->post('sale_en'),
				(string)$this->input->post('estacion'));
			return array('ok' => true);
		}, true);
	}

	public function recinto()
	{
		$this->ejecutar(function () {
			return array('ok' => (bool)$this->kds_resto->guardarRecinto(get_tenant_db($this), (int)$this->input->post('id'), (int)$this->input->post('id_sucursal')));
		}, true);
	}

	public function reintentar()
	{
		$this->ejecutar(function () {
			return array('reintentadas' => $this->kds_resto->reintentar(get_tenant_db($this), (int)$this->input->post('id')));
		}, true);
	}

	/** Lo mismo que KdsCli en una pasada: sirve sin cron y para probar. */
	public function enviarAhora()
	{
		$this->ejecutar(function () {
			if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
			return $this->kds_resto->trabajar(get_tenant_db($this));
		}, true);
	}

	/** Sucursales para elegir: las de Configuraciones > Datos de la Empresa, y "Toda la empresa" (0). */
	private function sucursales()
	{
		$res = array(array('id' => 0, 'nombre' => 'Toda la empresa'));
		$this->load->model('Mempresas');
		if (!$this->Mempresas->disponible()) return $res;
		$varias = count($this->Mempresas->selector()) > 1;
		foreach ($this->Mempresas->selector() as $e) {
			foreach ($e['sucursales'] as $s) {
				$res[] = array('id' => (int)$s['id'], 'nombre' => $s['nombre'] . ($varias ? ' · ' . $e['nombre'] : ''));
			}
		}
		return $res;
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
			$this->output->set_output(json_encode($accion(), JSON_UNESCAPED_UNICODE));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			if ($code >= 500) log_message('error', 'MonitorCocina: ' . $e->getMessage());
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage()), JSON_UNESCAPED_UNICODE));
		} catch (Throwable $e) {
			log_message('error', 'MonitorCocina: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
