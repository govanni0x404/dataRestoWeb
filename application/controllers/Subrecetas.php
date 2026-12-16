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

	/** 05-12-2026: filas de la tabla (DataTable) de Subrecetas. */
	public function listado()
	{
		$db = get_tenant_db($this);
		$filas = array();
		foreach ($this->Msubrecetas->catalogo($db, 0, true) as $s) {
			$costo = (float)$s['costo_porcion'];
			$filas[] = array(
				'id_subreceta' => (int)$s['id_subreceta'],
				'nombre' => (string)$s['nombre'],
				'rendimiento' => $this->numeroVisible($s['rendimiento']),
				'insumos' => is_array($s['insumos'] ?? null) ? count($s['insumos']) : 0,
				'costo_porcion' => '$' . number_format($costo, 2, ',', '.'),   // igual que la lista anterior
				'costo_num' => round($costo, 6),
				// v1.90.0 (pedido del usuario: "valoriza las subrecetas"): lo que cuesta preparar la subreceta completa
				'costo_total' => '$' . number_format((float)$s['costo_total'], 2, ',', '.'),
				'costo_total_num' => round((float)$s['costo_total'], 6),
				'recetas' => (int)$s['recetas'],
				'vinculada' => !empty($s['vinculada']),   // v1.104.0
			);
		}
		return $this->output->set_content_type('application/json')->set_output(json_encode(array(
			'disponible' => $this->Msubrecetas->disponible($db), 'data' => $filas)));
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
		$ajax = $this->input->is_ajax_request();
		$db = get_tenant_db($this);
		$id = max(0, (int)$this->input->post('id_subreceta'));
		$datos = array(
			'id_subreceta' => $id,
			'nombre' => trim((string)$this->input->post('nombre')),
			'rendimiento' => (string)$this->input->post('rendimiento'),
			'preparacion' => (string)$this->input->post('preparacion'),
			// v1.104.0: casilla «Actualizar las recetas que la usan»
			'vinculada' => $this->input->post('vinculada') === '1',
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

			$r = $this->Msubrecetas->grabar($db, $id, $datos, $insumos);
			$mensaje = self::mensajeGuardado($r['actualizadas'], $r['desvinculadas']);
			if ($r['actualizadas'] || $r['desvinculadas']) {
				log_message('info', 'Subrecetas: subreceta ' . $r['id'] . ' guardada; recetas actualizadas=' . $r['actualizadas'] . ' desvinculadas=' . $r['desvinculadas']);
			}
			// 05-12-2026: la ventana (modal) guarda por AJAX y recibe JSON; sin JavaScript, como antes (vuelve a la pantalla)
			if ($ajax) return $this->json(200, array('ok' => true, 'id_subreceta' => $r['id'], 'mensaje' => $mensaje,
				'actualizadas' => $r['actualizadas'], 'desvinculadas' => $r['desvinculadas']));
			$this->session->set_flashdata('subreceta_guardada', $mensaje);
			redirect(site_url('Subrecetas'), 'location', 303);
		} catch (RuntimeException $e) {
			if ($ajax) return $this->json(422, array('error' => $e->getMessage()));
			$this->output->set_status_header(422);
			$this->pantalla($db, $datos, $e->getMessage());
		} catch (Throwable $e) {
			if (!$ajax) throw $e;
			log_message('error', 'Subrecetas::guardar: ' . $e->getMessage());
			return $this->json(500, array('error' => 'No se pudo guardar la subreceta. Intenta de nuevo.'));
		}
	}

	/** v1.104.0: «Subreceta guardada. Se actualizaron 3 recetas.» */
	public static function mensajeGuardado($actualizadas, $desvinculadas)
	{
		$m = 'Subreceta guardada.';
		if ($actualizadas > 0) $m .= $actualizadas === 1 ? ' Se actualizó 1 receta.' : ' Se actualizaron ' . $actualizadas . ' recetas.';
		if ($desvinculadas > 0) {
			$m .= $desvinculadas === 1 ? ' 1 receta quedó con los insumos copiados y ya no se actualiza sola.'
				: ' ' . $desvinculadas . ' recetas quedaron con los insumos copiados y ya no se actualizan solas.';
		}
		return $m;
	}

	private function json($status, $datos)
	{
		return $this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($datos, JSON_UNESCAPED_UNICODE));
	}

	/** 10.500000 → 10.5 (como se ve en el formulario) */
	private function numeroVisible($valor)
	{
		$texto = is_scalar($valor) ? (string)$valor : '';
		return strpos($texto, '.') !== false ? rtrim(rtrim($texto, '0'), '.') : $texto;
	}

	private function pantalla($db, $subreceta, $error = '')
	{
		$this->load->view('menuTop.php', array('nombreUsuario' => $this->session->userdata('nombre_usuario')));
		$this->load->view('subrecetas/pantalla.php', array(
			'disponible' => $this->Msubrecetas->disponible($db),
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
