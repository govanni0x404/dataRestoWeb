<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Envío directo a la máquina (30-11-2026, v1.55.0, migración 20261130120000).
 *
 * Las máquinas inalámbricas cobran por internet: el cobro se crea en la nube del proveedor y la máquina lo toma. Con la
 * casilla "Enviar directo a la máquina" (Mantención > Pago electrónico, solo Mercado Pago y TUU) es el SERVIDOR web el
 * que le habla al proveedor, sin pasar por el programa ApiPagoElectronico del equipo de la caja. Sin la casilla todo
 * sigue igual (Mpagoelectronico + el navegador llamando a localhost:5005).
 *
 * Las reglas son las mismas del programa (Integracion_Maquinas_Pos: server/api_server.py y pos/tuu_module.py):
 *  - Mercado Pago Point (API de Orders): POST /v1/orders con X-Idempotency-Key "mp_<tx>" (reintentar no crea otra
 *    orden), GET /v1/orders/<id> para el estado y POST /v1/orders/<id>/cancel mientras el cliente no haya pagado.
 *    Aprobado = status "processed" con status_detail "accredited" (o approved / success).
 *  - TUU (Haulmer, pago remoto): POST /RemotePayment/v2/Create con idempotencyKey "tuu_" + sha1(tx) (se puede consultar
 *    aunque la creación no haya respondido), GET /RemotePayment/v2/GetPaymentRequest/<clave>. NO se puede cancelar por
 *    API: se cancela en la máquina. Aprobado = "Completed" con sequenceNumber y el mismo monto; si no, sin confirmar.
 *  - Ante una respuesta ambigua (sin respuesta, 5xx) nunca se da por rechazado: queda "sin confirmar" en la barra de
 *    cobros sin terminar de la Caja, que pregunta el estado antes de volver a cobrar.
 *  - Una máquina con un cobro directo sin terminar no recibe otro (podría cobrar dos veces).
 *
 * El navegador no ve la API key: la usa solo el servidor. Cada petición y su respuesta queda en
 * pago_electronico_web_log (sin la API key), y la consulta repetida mientras se espera solo se anota si el estado cambió.
 *
 * Respuestas: imitan las del programa (estado APROBADO / RECHAZADO / PENDIENTE, result.message,
 * result.authorization_code), así la Caja las interpreta con el mismo PagoPos.interpretar.
 */
class Mpagodirecto extends CI_Model
{
	const MP_ORDENES = 'https://api.mercadopago.com/v1/orders';
	const MP_TERMINALES = 'https://api.mercadopago.com/terminals/v1/list';
	const TUU_API = 'https://integrations.payment.haulmer.com';
	/** Los proveedores que admiten el envío directo (pago_electronico_web.tipo) */
	const TIPOS = array('MERCADOPAGO', 'HAULMER');
	/** Estados de una orden Point en los que ya no se puede cobrar. Cualquier otro = el cliente todavía puede pagar. */
	const MP_FINALES = array('processed', 'canceled', 'expired', 'failed', 'refunded', 'rejected', 'approved', 'success');
	const MP_ESTADOS = array('created' => 'Orden enviada, esperando que la máquina la tome',
		'at_terminal' => 'El cobro está en la pantalla de la máquina, esperando al cliente',
		'action_required' => 'La máquina pide una acción al cliente');
	const TUU_FINALES = array('Completed', 'Failed', 'Canceled');
	const TUU_ESTADOS = array('Pending' => 'Solicitud registrada, esperando que la máquina la tome (¿está en Modo Integración?)',
		'Sent' => 'Solicitud enviada a la máquina', 'Processing' => 'La máquina está procesando el cobro');
	const TUU_ERRORES = array(
		'MR-100' => 'TUU no encuentra el número de serie de la máquina (revisa el Terminal ID)',
		'MR-161' => 'TUU no encuentra el número de serie de la máquina (revisa el Terminal ID)',
		'KEY-002' => 'Falta la API key de TUU',
		'KEY-003' => 'La API key de TUU no es válida',
		'MR-191' => 'La clave del cobro ya fue usada',
		'MR-180' => 'La máquina ya tiene 5 solicitudes pendientes: revísala',
		'RP-030' => 'La configuración de la máquina no permite propina',
		'RP-031' => 'La configuración de la máquina no permite vuelto',
		'RP-032' => 'La configuración de la máquina no permite este método de pago (débito / crédito)',
	);
	const TUU_MONTO_MIN = 100;
	const TUU_MONTO_MAX = 99999999;
	const REINTENTOS = 3;

	/** Pruebas: function ($metodo, $url, $headers, $cuerpo, $timeout) => array('code', 'json', 'ambiguo') */
	public $transporte = null;
	/** Pruebas: function ($segundos) en vez de sleep */
	public $pausa = null;

	private $db2 = null;
	private $hay = null;

	/** ¿Están las columnas y la tabla de la migración 20261130120000? */
	public function disponible()
	{
		if ($this->hay === null) {
			$r = $this->q("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND (
				(table_name = 'pago_electronico_web' AND column_name = 'envio_directo')
				OR (table_name = 'pago_electronico_web_tx' AND column_name IN ('directo', 'id_externo'))
				OR (table_name = 'pago_electronico_web_log' AND column_name = 'detalle'))")->row();
			$this->hay = $r && (int)$r->n === 4;
		}
		return $this->hay;
	}

	public static function admite($tipo)
	{
		return in_array((string)$tipo, self::TIPOS, true);
	}

	private function exigir()
	{
		if (!$this->disponible()) {
			throw new Exception('El envío directo aún no está disponible: falta actualizar la base de datos. Vuelve a ingresar al sistema en unos minutos.', 409);
		}
	}

	// ---------------- Caja ----------------

	/**
	 * Manda a la máquina un cobro ya registrado (Caja/pagoElectronicoIniciar, estado "enviando"). Responde enseguida
	 * con estado PENDIENTE: el resultado se pregunta con estado(). Si el proveedor rechazó crear el cobro (datos mal
	 * configurados), lanza una excepción con el motivo: no se envió nada a la máquina.
	 */
	public function cobrar($caja, $txId, $credito)
	{
		$this->exigir();
		$tx = $this->tx($caja, $txId);
		if ($tx->estado !== 'enviando' || $this->bool($tx->directo)) {
			throw new Exception('Este cobro ya se envió a la máquina. Usa "Consultar estado" en los cobros sin terminar.', 409);
		}
		$m = $this->maquina($tx->id_pago_electronico_web);
		if (!$m || !$this->bool($m->envio_directo) || !self::admite($m->tipo)) {
			throw new Exception('La máquina de esta caja ya no tiene el envío directo. Revisa Mantención > Pago electrónico y vuelve a cobrar.', 409);
		}
		if ((string)$m->api_key === '') {
			throw new Exception('Falta la API key de ' . $this->proveedor($m) . ' en Mantención > Pago electrónico.', 400);
		}
		$monto = (int)$tx->monto;
		if ($m->tipo === 'HAULMER' && ($monto < self::TUU_MONTO_MIN || $monto > self::TUU_MONTO_MAX)) {
			throw new Exception('TUU cobra montos desde $' . self::TUU_MONTO_MIN . '. No se envió nada a la máquina.', 400);
		}
		// Caja y Tótem pueden pedir la misma máquina al mismo tiempo. El bloqueo cubre la consulta y la marca, no la llamada al proveedor.
		$maquina = (int)$m->id_pago_electronico_web;
		$this->q("SELECT pg_advisory_lock(hashtext('pago_directo'), ?)", array($maquina));
		try {
			$otro = $this->q("SELECT t.tx_id, t.descripcion, t.monto FROM pago_electronico_web_tx t
				WHERE t.id_pago_electronico_web = ? AND t.tx_id <> ? AND t.directo IS TRUE AND t.estado IN ('enviando', 'pendiente')
				ORDER BY t.id_pago_electronico_web_tx DESC LIMIT 1", array($maquina, $tx->tx_id))->row();
			if ($otro) {
				throw new Exception('La máquina tiene otro cobro sin terminar ($' . number_format((int)$otro->monto, 0, ',', '.') . ', '
					. $otro->descripcion . '). Resuélvelo arriba, en los cobros sin terminar, antes de cobrar otra venta.', 409);
			}
			$idExterno = $m->tipo === 'HAULMER' ? self::claveTuu($tx->tx_id) : null;
			$marcado = $this->q("UPDATE pago_electronico_web_tx SET directo = TRUE, id_externo = ?, fecha_actualizacion = now()
				WHERE tx_id = ? AND estado = 'enviando' AND directo IS NOT TRUE RETURNING tx_id", array($idExterno, $tx->tx_id))->row();
			if (!$marcado) throw new Exception('Este cobro ya se envió a la máquina. Usa "Consultar estado" en los cobros sin terminar.', 409);
		} finally {
			$this->q("SELECT pg_advisory_unlock(hashtext('pago_directo'), ?)", array($maquina));
		}
		@set_time_limit(120);
		return $m->tipo === 'MERCADOPAGO' ? $this->crearMp($tx, $m) : $this->crearTuu($tx, $m, $credito);
	}

	/** Qué dice el proveedor del cobro. 404 = no se envió (no se cobró). */
	public function estado($caja, $txId)
	{
		$this->exigir();
		$tx = $this->tx($caja, $txId);
		if (!$this->bool($tx->directo)) throw new Exception('Este cobro no se envió a la máquina: no se cobró.', 404);
		$m = $this->maquina($tx->id_pago_electronico_web);
		if (!$m || (string)$m->api_key === '') {
			return $this->respuesta($tx->tx_id, 'PENDIENTE', 'La máquina ya no tiene API key para consultar este cobro. Revisa la máquina: si cobró usa Aprobar; si no, Cancelar.');
		}
		$r = $m->tipo === 'MERCADOPAGO' ? $this->estadoMp($tx, $m) : $this->estadoTuu($tx, $m);
		// Aprobado: queda guardado aunque la pantalla de la Caja se haya cerrado (así sale arriba con "Registrar venta")
		if ($r['estado'] === 'APROBADO' && in_array($tx->estado, array('enviando', 'pendiente'), true)) {
			$this->q("UPDATE pago_electronico_web_tx SET estado = 'aprobado', mensaje = ?, respuesta = ?::jsonb,
					codigo_autorizacion = NULLIF(?, ''), fecha_actualizacion = now()
				WHERE tx_id = ? AND estado IN ('enviando', 'pendiente')",
				array('Aprobado en ' . $this->proveedor($m), json_encode($r, JSON_UNESCAPED_UNICODE),
					mb_substr((string)$r['result']['authorization_code'], 0, 80), $tx->tx_id));
		}
		return $r;
	}

	/** Mercado Pago: pide cancelar la orden (solo si el cliente no ha pagado). TUU no se puede cancelar por API. */
	public function cancelar($caja, $txId)
	{
		$this->exigir();
		$tx = $this->tx($caja, $txId);
		if (!$this->bool($tx->directo)) throw new Exception('Este cobro no se envió a la máquina.', 404);
		$m = $this->maquina($tx->id_pago_electronico_web);
		if (!$m) throw new Exception('La máquina de este cobro ya no existe.', 404);
		if ($m->tipo === 'HAULMER') {
			throw new Exception('TUU no permite cancelar el cobro desde el sistema: cancélalo en la máquina (Modo Integración). La Caja verá solo que se canceló.', 409);
		}
		if ((string)$tx->id_externo === '') {
			throw new Exception('No se sabe si Mercado Pago creó la orden: revisa la máquina y cancélala allí si aparece.', 409);
		}
		$id = (string)$tx->id_externo;
		$r = $this->http('POST', $this->url('MP_ORDENES') . '/' . rawurlencode($id) . '/cancel', $this->headersMp($m, 'cancel_' . $id), new stdClass(), 10);
		$this->log($tx->tx_id, $m, 'cancelar_orden', $r['code'], $this->okHttp($r) ? 'Mercado Pago aceptó cancelar la orden ' . $id : $this->errorMp($r), $r['json']);
		if (!$this->okHttp($r)) {
			throw new Exception('Mercado Pago no canceló la orden (' . $this->errorMp($r) . '). El cliente puede estar pagando: cancela en la máquina o espera.', 409);
		}
		return array('transaction_id' => $tx->tx_id, 'estado' => 'CANCELANDO', 'message' => 'Se pidió a Mercado Pago cancelar la orden.');
	}

	// ---------------- Mantención > Pago electrónico ----------------

	/** Prueba la API key (y en Mercado Pago, que el terminal sea de la cuenta) sin cobrar nada. */
	public function probar($idMaquina, $tipo, $terminal, $apiKey)
	{
		$this->exigir();
		if (!self::admite($tipo)) throw new Exception('El envío directo es solo para Mercado Pago y TUU.', 400);
		$terminal = trim((string)$terminal);
		$m = (object)array('id_pago_electronico_web' => (int)$idMaquina ?: null, 'tipo' => $tipo, 'api_key' => trim((string)$apiKey), 'terminal_id' => $terminal);
		if ($m->api_key === '') throw new Exception('Escribe la API key para probar la conexión.', 400);
		if ($tipo === 'MERCADOPAGO') {
			$r = $this->http('GET', $this->url('MP_TERMINALES') . '?limit=50', $this->headersMp($m), null, 10);
			if ($r['code'] === null) return $this->resultadoPrueba($m, false, 'No se pudo conectar con Mercado Pago desde el servidor (' . $this->texto($r) . ').', $r);
			if ($r['code'] === 401 || $r['code'] === 403) return $this->resultadoPrueba($m, false, 'Mercado Pago rechazó el access token: revisa que esté bien copiado y vigente.', $r);
			if ($r['code'] !== 200) return $this->resultadoPrueba($m, false, $this->errorMp($r), $r);
			$lista = isset($r['json']['data']['terminals']) && is_array($r['json']['data']['terminals']) ? $r['json']['data']['terminals'] : array();
			$encontrado = null;
			foreach ($lista as $t) {
				if (is_array($t) && isset($t['id']) && strcasecmp((string)$t['id'], $terminal) === 0) $encontrado = $t;
			}
			if (!$encontrado) {
				$ids = array_filter(array_map(function ($t) { return is_array($t) && isset($t['id']) ? (string)$t['id'] : null; }, $lista));
				return $this->resultadoPrueba($m, false, 'El access token es válido, pero el terminal "' . $terminal . '" no es de esta cuenta.'
					. ($ids ? ' Terminales de la cuenta: ' . implode(', ', $ids) . '.' : ' La cuenta no tiene terminales Point.'), $r);
			}
			$modo = strtoupper((string)($encontrado['operating_mode'] ?? ''));
			if ($modo !== '' && $modo !== 'PDV') {
				return $this->resultadoPrueba($m, false, 'El terminal está en modo ' . $modo . ': para cobrar desde el sistema debe estar en modo PDV (integrado).', $r);
			}
			return $this->resultadoPrueba($m, true, 'Conexión correcta con Mercado Pago: el access token es válido y el terminal ' . $encontrado['id'] . ' es de la cuenta.', $r);
		}
		// TUU no tiene una consulta de la máquina: se pregunta por un cobro que no existe. 404 = la API key sirve.
		$r = $this->http('GET', $this->url('TUU_API') . '/RemotePayment/v2/GetPaymentRequest/' . self::claveTuu('prueba-' . bin2hex(random_bytes(6))), $this->headersTuu($m), null, 10);
		if ($r['code'] === null) return $this->resultadoPrueba($m, false, 'No se pudo conectar con TUU desde el servidor (' . $this->texto($r) . ').', $r);
		if ($r['code'] === 404) return $this->resultadoPrueba($m, true, 'Conexión correcta con TUU: la API key es válida. El número de serie de la máquina se revisa al cobrar.', $r);
		if ($r['code'] === 401 || $r['code'] === 403 || in_array($this->codigoTuu($r['json']), array('KEY-002', 'KEY-003'), true)) {
			return $this->resultadoPrueba($m, false, 'TUU rechazó la API key: revisa que esté bien copiada.', $r);
		}
		return $this->resultadoPrueba($m, false, $this->errorTuu($r), $r);
	}

	/** El registro (log) de una máquina, lo más nuevo primero. */
	public function registro($idMaquina, $limite = 150)
	{
		$this->exigir();
		$res = array();
		foreach ($this->q("SELECT l.tx_id, l.evento, l.http_status, l.mensaje, l.detalle, to_char(l.fecha, 'DD/MM/YYYY HH24:MI:SS') AS fecha
				FROM pago_electronico_web_log l WHERE l.id_pago_electronico_web = ?
				ORDER BY l.id_pago_electronico_web_log DESC LIMIT ?", array((int)$idMaquina, max(1, min(500, (int)$limite))))->result() as $f) {
			$res[] = array('tx_id' => (string)$f->tx_id, 'evento' => $f->evento, 'http' => $f->http_status === null ? null : (int)$f->http_status,
				'mensaje' => (string)$f->mensaje, 'detalle' => json_decode((string)$f->detalle, true), 'fecha' => $f->fecha);
		}
		return $res;
	}

	// ---------------- Mercado Pago ----------------

	private function crearMp($tx, $m)
	{
		$timeout = max(30, min(300, (int)$m->timeout_seg));
		$payload = array(
			'type' => 'point',
			'external_reference' => $tx->tx_id,
			// La orden vence sola poco después de que la Caja deja de esperar: no deja la máquina tomada
			'expiration_time' => 'PT' . ($timeout + 10) . 'S',
			'transactions' => array('payments' => array(array('amount' => (string)(int)$tx->monto))),
			'config' => array('point' => array('terminal_id' => (string)$m->terminal_id, 'print_on_terminal' => 'no_ticket')),
			'description' => 'Venta POS',
		);
		$ambiguo = false;
		$r = null;
		for ($i = 1; $i <= self::REINTENTOS; $i++) {
			$r = $this->http('POST', $this->url('MP_ORDENES'), $this->headersMp($m, 'mp_' . $tx->tx_id), $payload, 15);
			$id = $this->okHttp($r) && isset($r['json']['id']) ? (string)$r['json']['id'] : '';
			$this->log($tx->tx_id, $m, 'crear_orden', $r['code'], $id !== '' ? 'Orden creada ' . $id . ' (intento ' . $i . ')'
				: 'Intento ' . $i . ': ' . $this->errorMp($r), array('enviado' => $payload, 'respuesta' => $r['json']));
			if ($id !== '') {
				$this->q('UPDATE pago_electronico_web_tx SET id_externo = ?, fecha_actualizacion = now() WHERE tx_id = ?', array(mb_substr($id, 0, 80), $tx->tx_id));
				return $this->respuesta($tx->tx_id, 'PENDIENTE', 'Cobro enviado a la máquina Mercado Pago');
			}
			if ($r['code'] !== null && $r['code'] >= 400 && $r['code'] < 500 && $r['code'] !== 429) {
				$this->noEnviado($tx);
				throw new Exception($this->errorMp($r) . '. No se envió nada a la máquina.', $r['code'] === 401 || $r['code'] === 403 ? 403 : 400);
			}
			$ambiguo = $ambiguo || $r['ambiguo'] || ($r['code'] !== null && $r['code'] >= 500);
			if ($i < self::REINTENTOS) $this->dormir(2);
		}
		if (!$ambiguo) {
			$this->noEnviado($tx);
			throw new Exception('No se pudo conectar con Mercado Pago (' . $this->errorMp($r) . '). No se envió nada a la máquina: intenta de nuevo.', 502);
		}
		return $this->respuesta($tx->tx_id, 'PENDIENTE', 'Mercado Pago no respondió al crear la orden: pudo quedar en la máquina. Revísala antes de volver a cobrar.');
	}

	private function estadoMp($tx, $m)
	{
		$id = (string)$tx->id_externo;
		if ($id === '') {
			return $this->respuesta($tx->tx_id, 'PENDIENTE', 'No se sabe si Mercado Pago creó la orden. Revisa la máquina: si cobró usa Aprobar; si no, Cancelar.');
		}
		$r = $this->http('GET', $this->url('MP_ORDENES') . '/' . rawurlencode($id), $this->headersMp($m), null, 10);
		$o = $r['json'];
		if ($r['code'] !== 200 || !is_array($o) || empty($o['status'])) {
			$this->logConsulta($tx, $m, 'error:' . $r['code'], $r, 'No se pudo consultar la orden ' . $id . ': ' . $this->errorMp($r));
			return $this->respuesta($tx->tx_id, 'PENDIENTE', 'No se pudo consultar a Mercado Pago (' . $this->errorMp($r) . ').');
		}
		$status = (string)$o['status'];
		$detalle = isset($o['status_detail']) ? (string)$o['status_detail'] : '';
		$pago = isset($o['transactions']['payments'][0]) && is_array($o['transactions']['payments'][0]) ? $o['transactions']['payments'][0] : array();
		$data = array('status' => $status, 'status_detail' => $detalle, 'order_id' => $id, 'response' => $o);
		if (!in_array($status, self::MP_FINALES, true)) {
			$texto = isset(self::MP_ESTADOS[$status]) ? self::MP_ESTADOS[$status] : 'El cliente aún no completa el pago';
			$this->logConsulta($tx, $m, $status, $r, 'Orden ' . $id . ': ' . $status . ' — ' . $texto);
			return $this->respuesta($tx->tx_id, 'PENDIENTE', $texto, '', $o, $data);
		}
		$aprobado = in_array($status, array('approved', 'success'), true) || ($status === 'processed' && in_array($detalle, array('', 'accredited'), true));
		if ($aprobado) {
			$codigo = (string)($pago['reference_id'] ?? ($pago['id'] ?? $id));
			$this->logConsulta($tx, $m, $status, $r, 'APROBADO — orden ' . $id . ($codigo !== '' ? ' — referencia ' . $codigo : ''));
			return $this->respuesta($tx->tx_id, 'APROBADO', '', $codigo, $o, $data);
		}
		$motivo = $status === 'canceled' ? 'Se canceló el cobro' : ($status === 'expired' ? 'Se acabó el tiempo para pagar en la máquina'
			: 'La máquina no aprobó el pago') . ($detalle !== '' && $detalle !== $status ? ' (' . $detalle . ')' : '');
		$this->logConsulta($tx, $m, $status, $r, 'NO cobrado — orden ' . $id . ': ' . $motivo);
		return $this->respuesta($tx->tx_id, 'RECHAZADO', $motivo, '', $o, $data);
	}

	private function headersMp($m, $idempotencia = null)
	{
		$h = array('Authorization: Bearer ' . $m->api_key, 'Content-Type: application/json', 'Accept: application/json');
		if ($idempotencia) $h[] = 'X-Idempotency-Key: ' . $idempotencia;
		return $h;
	}

	private function errorMp($r)
	{
		if ($r['code'] === null) return 'sin respuesta de Mercado Pago: ' . $this->texto($r);
		if ($r['code'] === 401) return 'Mercado Pago rechazó el access token (inválido o vencido)';
		if ($r['code'] === 403) return 'El access token no tiene permiso sobre este terminal (¿terminal de otra cuenta?)';
		if ($r['code'] === 404) return 'Mercado Pago no encuentra el terminal (¿Terminal ID mal escrito o no vinculado?)';
		if ($r['code'] === 429) return 'demasiadas solicitudes a Mercado Pago';
		$j = $r['json'];
		$detalle = '';
		if (is_array($j)) {
			if (!empty($j['errors']) && is_array($j['errors'])) {
				$detalle = implode('; ', array_map(function ($e) {
					return is_array($e) ? (string)($e['message'] ?? ($e['code'] ?? json_encode($e))) : (string)$e;
				}, $j['errors']));
			}
			if ($detalle === '') $detalle = (string)($j['message'] ?? ($j['error'] ?? ''));
		}
		return 'Mercado Pago respondió error ' . $r['code'] . ($detalle !== '' ? ': ' . $detalle : '');
	}

	// ---------------- TUU ----------------

	/** Determinista y de 36 caracteres (máximo de TUU), igual que el programa: se puede consultar con solo el tx. */
	public static function claveTuu($txId)
	{
		return 'tuu_' . substr(sha1((string)$txId), 0, 32);
	}

	private function crearTuu($tx, $m, $credito)
	{
		$clave = self::claveTuu($tx->tx_id);
		$payload = array(
			'idempotencyKey' => $clave,
			'amount' => (int)$tx->monto,
			'device' => (string)$m->terminal_id,
			'paymentMethod' => $credito ? 1 : 2,
			// -1 = la máquina no pregunta propina ni vuelto
			'tipAmount' => -1,
			'cashbackAmount' => -1,
			'description' => 'Venta POS',
		);
		$url = $this->url('TUU_API') . '/RemotePayment/v2/Create';
		$r = null;
		for ($i = 1; $i <= self::REINTENTOS; $i++) {
			$r = $this->http('POST', $url, $this->headersTuu($m), $payload, 15);
			$ok = $r['code'] === 200 || $r['code'] === 201;
			$codigo = $this->codigoTuu($r['json']);
			$this->log($tx->tx_id, $m, 'crear_solicitud', $r['code'], $ok ? 'Solicitud creada ' . $clave . ' (intento ' . $i . ')'
				: 'Intento ' . $i . ': ' . $this->errorTuu($r), array('enviado' => $payload, 'respuesta' => $r['json']));
			if ($ok) return $this->respuesta($tx->tx_id, 'PENDIENTE', 'Cobro enviado a la máquina TUU');
			if ($r['code'] !== null && $r['code'] >= 400 && $r['code'] < 500 && $codigo !== 'MR-191') {
				// Rechazo claro (datos mal configurados, 429...): TUU no registró nada
				$this->noEnviado($tx);
				throw new Exception($this->errorTuu($r) . ($r['code'] === 429 ? '. Espera 1 minuto antes de volver a cobrar' : '')
					. '. No se envió nada a la máquina.', in_array($codigo, array('KEY-002', 'KEY-003'), true) || $r['code'] === 401 ? 403 : 400);
			}
			if ($r['code'] === null && !$r['ambiguo']) {
				// No llegó a TUU (sin conexión): se puede reintentar con la misma clave
				if ($i < self::REINTENTOS) $this->dormir(3);
				continue;
			}
			// Sin respuesta clara (5xx, se cortó, o "la clave ya existe"): se pregunta a TUU antes de reintentar
			$g = $this->http('GET', $this->url('TUU_API') . '/RemotePayment/v2/GetPaymentRequest/' . $clave, $this->headersTuu($m), null, 10);
			$this->log($tx->tx_id, $m, 'verificar_solicitud', $g['code'], $g['code'] === 200 ? 'TUU sí registró la solicitud' : ($g['code'] === 404 ? 'TUU no conoce la solicitud' : $this->errorTuu($g)), $g['json']);
			if ($g['code'] === 200 && is_array($g['json']) && !empty($g['json']['status'])) {
				return $this->respuesta($tx->tx_id, 'PENDIENTE', 'Cobro enviado a la máquina TUU');
			}
			if ($g['code'] !== 404) {
				return $this->respuesta($tx->tx_id, 'PENDIENTE', 'No se pudo confirmar si TUU registró el cobro: revisa la máquina antes de volver a cobrar.');
			}
			if ($i < self::REINTENTOS) $this->dormir(3);
		}
		$this->noEnviado($tx);
		throw new Exception('No se pudo enviar el cobro a TUU (' . $this->errorTuu($r) . '). No se envió nada a la máquina: intenta de nuevo.', 502);
	}

	private function estadoTuu($tx, $m)
	{
		$clave = (string)$tx->id_externo !== '' ? (string)$tx->id_externo : self::claveTuu($tx->tx_id);
		$r = $this->http('GET', $this->url('TUU_API') . '/RemotePayment/v2/GetPaymentRequest/' . $clave, $this->headersTuu($m), null, 10);
		if ($r['code'] === 404) {
			$this->logConsulta($tx, $m, '404', $r, 'TUU no conoce la solicitud ' . $clave);
			throw new Exception('TUU no tiene registrado este cobro: no se cobró.', 404);
		}
		$info = $r['json'];
		if ($r['code'] !== 200 || !is_array($info) || empty($info['status'])) {
			$this->logConsulta($tx, $m, 'error:' . $r['code'], $r, 'No se pudo consultar la solicitud ' . $clave . ': ' . $this->errorTuu($r));
			return $this->respuesta($tx->tx_id, 'PENDIENTE', 'No se pudo consultar a TUU (' . $this->errorTuu($r) . ').');
		}
		$status = (string)$info['status'];
		$seq = isset($info['sequenceNumber']) ? (string)$info['sequenceNumber'] : '';
		if (!in_array($status, self::TUU_FINALES, true)) {
			$texto = isset(self::TUU_ESTADOS[$status]) ? self::TUU_ESTADOS[$status] : 'La máquina aún no termina el cobro';
			$this->logConsulta($tx, $m, $status, $r, 'Solicitud ' . $clave . ': ' . $status . ' — ' . $texto);
			return $this->respuesta($tx->tx_id, 'PENDIENTE', $texto, '', $info);
		}
		if ($status === 'Completed') {
			$montoOk = isset($info['amount']) && is_numeric($info['amount']) && (int)$info['amount'] === (int)$tx->monto;
			if ($seq === '' || !$montoOk) {
				$motivo = $seq === '' ? 'TUU informa el pago completado sin número de secuencia: revisa la máquina'
					: 'TUU informa el pago por $' . number_format((int)$info['amount'], 0, ',', '.') . ' y la venta es por $' . number_format((int)$tx->monto, 0, ',', '.') . ': revisa la máquina';
				$this->logConsulta($tx, $m, 'Completed?', $r, 'SIN CONFIRMAR — ' . $motivo);
				return $this->respuesta($tx->tx_id, 'PENDIENTE', $motivo, '', $info);
			}
			$codigo = (string)($info['authorizationCode'] ?? ($info['transactionReference'] ?? $seq));
			$this->logConsulta($tx, $m, $status, $r, 'APROBADO — secuencia ' . $seq);
			return $this->respuesta($tx->tx_id, 'APROBADO', '', $codigo, $info);
		}
		$motivo = $status === 'Canceled' ? 'Se canceló el cobro en la máquina'
			: ($seq !== '' ? 'El banco o el cliente rechazó el pago' : 'La máquina no pudo leer la tarjeta: no se cobró');
		$this->logConsulta($tx, $m, $status, $r, 'NO cobrado — ' . $motivo);
		return $this->respuesta($tx->tx_id, 'RECHAZADO', $motivo, '', $info);
	}

	private function headersTuu($m)
	{
		return array('X-API-Key: ' . $m->api_key, 'Content-Type: application/json', 'Accept: application/json');
	}

	private function codigoTuu($body)
	{
		$texto = is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE);
		return preg_match('/\b(?:MR|KEY|RP)-\d{3}\b/', (string)$texto, $x) ? $x[0] : null;
	}

	private function errorTuu($r)
	{
		if ($r['code'] === null) return 'sin respuesta de TUU: ' . $this->texto($r);
		$codigo = $this->codigoTuu($r['json']);
		if ($codigo && isset(self::TUU_ERRORES[$codigo])) return self::TUU_ERRORES[$codigo] . ' (' . $codigo . ')';
		if ($r['code'] === 401) return 'TUU rechazó la API key';
		if ($r['code'] === 429) return 'TUU acepta 1 cobro por minuto en cada máquina';
		$j = $r['json'];
		$detalle = is_array($j) ? (string)($j['message'] ?? ($j['error'] ?? ($j['title'] ?? ''))) : '';
		return 'TUU respondió error ' . $r['code'] . ($codigo ? ' ' . $codigo : '') . ($detalle !== '' ? ': ' . $detalle : '');
	}

	// ---------------- Apoyo ----------------

	/** El cobro, solo si es de esta caja (igual que Mpagoelectronico::txDeCaja). */
	private function tx($caja, $txId)
	{
		$txId = (string)$txId;
		if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $txId)) throw new Exception('Cobro inválido', 400);
		$f = $this->q('SELECT tx_id, id_pago_electronico_web, id_control_caja, monto, estado, directo, id_externo
			FROM pago_electronico_web_tx WHERE tx_id = ?', array($txId))->row();
		if (!$f) throw new Exception('El cobro no existe', 404);
		if ((int)$f->id_control_caja !== (int)($caja->id_control_caja ?? 0)) throw new Exception('Ese cobro es de otra caja', 403);
		return $f;
	}

	/** La máquina con su API key (solo para el servidor). */
	private function maquina($id)
	{
		return $this->q('SELECT id_pago_electronico_web, tipo, terminal_id, api_key, timeout_seg, envio_directo
			FROM pago_electronico_web WHERE id_pago_electronico_web = ?', array((int)$id))->row();
	}

	/** El proveedor rechazó crear el cobro: queda como no enviado (Consultar estado dirá que no se cobró). */
	private function noEnviado($tx)
	{
		$this->q('UPDATE pago_electronico_web_tx SET directo = NULL, id_externo = NULL, fecha_actualizacion = now() WHERE tx_id = ?', array($tx->tx_id));
	}

	private function proveedor($m)
	{
		return $m->tipo === 'MERCADOPAGO' ? 'Mercado Pago' : 'TUU';
	}

	private function respuesta($txId, $estado, $mensaje, $codigo = '', $respuesta = null, $data = null)
	{
		$r = array('transaction_id' => $txId, 'estado' => $estado, 'directo' => true,
			'result' => array('message' => $mensaje, 'authorization_code' => (string)$codigo, 'response' => $respuesta));
		if ($data !== null) $r['data'] = $data;
		return $r;
	}

	private function resultadoPrueba($m, $ok, $mensaje, $r)
	{
		$this->log(null, $m, 'probar_conexion', $r['code'], ($ok ? 'OK: ' : 'Falló: ') . $mensaje, $r['json']);
		return array('ok' => $ok, 'mensaje' => $mensaje);
	}

	/** Las consultas repetidas mientras se espera: se anota solo cuando cambia lo que responde el proveedor. */
	private function logConsulta($tx, $m, $marca, $r, $mensaje)
	{
		try {
			$u = $this->q("SELECT detalle->>'marca' AS marca FROM pago_electronico_web_log WHERE tx_id = ? AND evento = 'consultar_estado'
				ORDER BY id_pago_electronico_web_log DESC LIMIT 1", array($tx->tx_id))->row();
			if ($u && (string)$u->marca === (string)$marca) return;
		} catch (Exception $e) {
			// sin registro anterior: se anota
		}
		$this->log($tx->tx_id, $m, 'consultar_estado', $r['code'], $mensaje, array('marca' => (string)$marca, 'respuesta' => $r['json']));
	}

	/** Nunca corta un cobro: si el registro falla, queda en el log de PHP. */
	private function log($txId, $m, $evento, $http, $mensaje, $detalle)
	{
		try {
			$json = json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
			// La API key nunca va al registro (por si el proveedor la repitiera en su respuesta)
			if ($m && (string)$m->api_key !== '' && strlen((string)$m->api_key) >= 6) $json = str_replace((string)$m->api_key, '***', $json);
			$this->q('INSERT INTO pago_electronico_web_log (tx_id, id_pago_electronico_web, evento, http_status, mensaje, detalle) VALUES (?, ?, ?, ?, ?, ?::jsonb)',
				array($txId, $m && $m->id_pago_electronico_web ? (int)$m->id_pago_electronico_web : null, $evento, $http,
					mb_substr((string)$mensaje, 0, 400), $json === false ? 'null' : $json));
		} catch (Throwable $e) {
			log_message('error', 'Mpagodirecto: no se guardó el registro ' . $evento . ' de ' . $txId . ': ' . $e->getMessage());
		}
	}

	private function okHttp($r)
	{
		return $r['code'] === 200 || $r['code'] === 201;
	}

	private function texto($r)
	{
		$j = $r['json'];
		return is_array($j) && isset($j['message']) ? (string)$j['message'] : (is_string($j) ? mb_substr($j, 0, 200) : 'error de red');
	}

	private function dormir($segundos)
	{
		if ($this->pausa) call_user_func($this->pausa, $segundos);
		else sleep($segundos);
	}

	/**
	 * Petición HTTPS al proveedor. Devuelve code (null = sin respuesta), json (el cuerpo decodificado, o el texto) y
	 * ambiguo (true = la petición pudo llegar aunque no hubo respuesta: tiempo agotado, conexión cortada).
	 */
	private function http($metodo, $url, $headers, $cuerpo = null, $timeout = 15)
	{
		if ($this->transporte) return call_user_func($this->transporte, $metodo, $url, $headers, $cuerpo, $timeout);
		if (!function_exists('curl_init')) throw new Exception('El servidor no tiene la extensión cURL de PHP: no puede hablar con la máquina.', 500);
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 6,
			CURLOPT_TIMEOUT => $timeout, CURLOPT_HTTPHEADER => $headers, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
		));
		if ($cuerpo !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
		$txt = curl_exec($ch);
		$errno = curl_errno($ch);
		$error = curl_error($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);
		if ($txt === false || $errno || $code === 0) {
			// Sin DNS, sin conexión o falla TLS: la petición no salió. Lo demás (tiempo agotado, corte) es ambiguo.
			$noSalio = in_array($errno, array(5, 6, 7, 35, 60), true);
			return array('code' => null, 'json' => array('message' => $error !== '' ? $error : 'error de red ' . $errno), 'ambiguo' => !$noSalio);
		}
		$j = json_decode((string)$txt, true);
		return array('code' => $code, 'json' => is_array($j) ? $j : mb_substr((string)$txt, 0, 2000), 'ambiguo' => false);
	}

	/**
	 * La dirección del proveedor. Solo para pruebas en el equipo de desarrollo: RESTO_PAGO_DIRECTO_PRUEBA=http://127.0.0.1:PUERTO
	 * cambia Mercado Pago y TUU por un simulador local. Cualquier otra dirección se ignora (nunca sale a otro servidor).
	 */
	private function url($cual)
	{
		$base = constant('self::' . $cual);
		$prueba = rtrim((string)getenv('RESTO_PAGO_DIRECTO_PRUEBA'), '/');
		if ($prueba !== '' && preg_match('#^http://(127\.0\.0\.1|localhost)(:\d+)?$#', $prueba)) {
			return $prueba . (string)parse_url($base, PHP_URL_PATH);
		}
		return $base;
	}

	private function bool($v)
	{
		return $v === true || $v === 't' || $v === 1 || $v === '1';
	}

	private function db()
	{
		if ($this->db2 === null) {
			$this->load->helper('tenant');
			$this->db2 = get_tenant_db($this);
			$this->db2->db_debug = FALSE;
		}
		return $this->db2;
	}

	private function q($sql, $binds = array())
	{
		$db = $this->db();
		$r = $db->query($sql, $binds);
		if ($r === FALSE) {
			$e = $db->error();
			log_message('error', 'Mpagodirecto: ' . $e['message'] . ' | ' . $sql);
			throw new Exception($e['message'] ? trim(preg_replace('/^ERROR:\s*/', '', $e['message'])) : 'Error de base de datos', 500);
		}
		return $r;
	}
}
