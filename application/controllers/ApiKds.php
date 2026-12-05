<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026: estados que manda el monitor de cocina (KDS) a DataRestoWeb. Ver libraries/Kds_resto.php.
 *
 *   POST index.php/ApiKds/webhook/<id_kds_config>/<localizador>
 *
 * Sin sesión. El localizador (firmado con RESTO_INTEGRACION_SECRET) dice a qué base va, y el cuerpo viene firmado por el
 * KDS (KDS-Signature, HMAC con el secreto del vínculo). KDS-Delivery evita aplicar dos veces la misma entrega.
 * Responde 401/404 cuando no corresponde: el KDS deja de reintentar con esos códigos.
 */
class ApiKds extends CI_Controller
{
	public function webhook($idConfig = 0, $localizador = '')
	{
		if ($this->input->method() !== 'post') return $this->responder(405, array('ok' => false, 'error' => 'Método no permitido'));
		$this->load->helper('integracion');
		$par = integracion_leer_localizador((string)$localizador, 'kds|' . (int)$idConfig);
		if (!$par) return $this->responder(404, array('ok' => false, 'error' => 'Dirección no válida'));
		$this->load->library('ConexionesTenant');
		$db = $this->conexionestenant->conectar($par[0], $par[1], array('db_debug' => FALSE));
		if (!$db || empty($db->conn_id)) {
			log_message('error', sprintf('[KDS][webhook] sin conexión a srv="%s" bd="%s"', $par[0], $par[1]));
			return $this->responder(503, array('ok' => false, 'error' => 'Base no disponible'));
		}
		$this->load->library('Kds_resto');
		try {
			$r = $this->kds_resto->recibir($db, (int)$idConfig, $this->input->raw_input_stream,
				(string)$this->input->get_request_header('KDS-Signature', TRUE), (string)$this->input->get_request_header('KDS-Delivery', TRUE),
				(string)$this->input->get_request_header('KDS-Event', TRUE));
			$this->responder(200, array('ok' => true) + $r);
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			if ($code >= 500 || $code === 401) log_message('error', '[KDS][webhook] ' . $e->getMessage() . ' config=' . (int)$idConfig);
			$this->responder($code, array('ok' => false, 'error' => $e->getMessage()));
		} catch (Throwable $e) {
			log_message('error', '[KDS][webhook] ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->responder(500, array('ok' => false, 'error' => 'Error interno del servidor'));
		}
	}

	private function responder($status, $data)
	{
		$this->output->set_status_header($status)->set_content_type('application/json', 'utf-8')
			->set_output(json_encode($data, JSON_UNESCAPED_UNICODE));
	}
}
