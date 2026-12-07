<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026: API para el tótem (TotemOne). Plan: "Plan de integración: DataRestoWeb + Tótem + Monitor de cocina".
 *
 * No usa la sesión de CodeIgniter. Cada llamada trae la clave de la integración en el encabezado X-Resto-Key
 * (ver libraries/IntegracionClaves.php). Solo por HTTPS. Responde JSON: {ok: true, ...} o {ok: false, error}.
 *
 * Fase 1:
 *   GET  index.php/ApiTotem/ping
 *   POST index.php/ApiTotem/vincular   {codigo, url_retorno?, clave_retorno?}   (la única sin clave)
 *        Canjea el código de Herramientas > Integraciones (6 caracteres, 10 minutos, un uso) y entrega la clave
 *        UNA sola vez. url_retorno + clave_retorno: la API de TotemOne para avisarle cambios de estado (fase 5).
 *   GET  index.php/ApiTotem/contexto   empresa, sucursal e integración de la clave
 * Fase 4 (libraries/Totem_resto.php):
 *   GET  index.php/ApiTotem/catalogo?version=   familias y productos visibles en el tótem; sin_cambios si la versión coincide
 *   POST index.php/ApiTotem/validar             {detalle} → total con los precios del servidor y cotizacion_token (10 min)
 *   POST index.php/ApiTotem/pedido              {uuid, numero, pago: pagado|caja, medio, monto, cotizacion_token, nombre,
 *                                                observacion, detalle, papel} → venta + boleta (operaciones para imprimir) o
 *                                                venta en espera. Idempotente por uuid.
 *   GET  index.php/ApiTotem/pedido/<uuid>       estado de un pedido
 *   GET  index.php/ApiTotem/estados?desde=      estados de los pedidos de los últimos 2 días (los que cambiaron desde)
 * 05-12-2026 (formas de pago del tótem; contexto y catalogo traen «pagos»: medios, maquina, en_preparacion):
 *   POST index.php/ApiTotem/cobro                {uuid, medio: debito|credito|qr, ...lo mismo de pedido} → manda el cobro a la
 *                                                máquina del tótem (Pago electrónico de DataRestoWeb). Idempotente por uuid.
 *   GET  index.php/ApiTotem/cobro/<uuid>         cobro {estado: pendiente|aprobado|rechazado|cancelado, mensaje}; aprobado →
 *                                                registra la venta y responde «pedido» (lo mismo que ApiTotem/pedido)
 *   POST index.php/ApiTotem/cancelarCobro/<uuid> Mercado Pago cancela la orden si el cliente no pagó
 * detalle: [{id_producto, cantidad, agregados: [id_agregado], nota}]. Montos en pesos, enteros, sin separador de miles.
 * 05-12-2026 (combos y tamaños): catalogo?capacidades=opciones trae también menús, promos y tamaños (grupos con opciones
 * «m<id>» y «v<id>»); cada línea del detalle puede traer opciones: ["v12", "m34"] (Totem_resto::normalizarDetalle).
 */
class ApiTotem extends CI_Controller
{
	const TIPO = 'totem';
	const VERSION_API = 1;

	function __construct()
	{
		parent::__construct();
		$this->load->library('IntegracionClaves');
	}

	public function ping()
	{
		$this->responder(array('ok' => true, 'servidor' => 'DataRestoWeb', 'api' => self::VERSION_API, 'hora' => date('c')));
	}

	public function vincular()
	{
		if ($this->input->method() !== 'post') return $this->error(405, 'Método no permitido');
		$body = $this->leerBody();
		$this->ejecutar(function () use ($body) {
			$r = $this->integracionclaves->canjear(
				isset($body['codigo']) ? $body['codigo'] : '',
				self::TIPO,
				$this->ip(),
				array('url' => isset($body['url_retorno']) ? $body['url_retorno'] : '', 'clave' => isset($body['clave_retorno']) ? $body['clave_retorno'] : '')
			);
			return array(
				'clave' => $r['clave'],
				'aviso' => 'Guarda esta clave ahora: no volverá a mostrarse.',
				'integracion' => $r['integracion'],
				'api' => self::VERSION_API,
			);
		});
	}

	public function contexto()
	{
		$this->ejecutar(function () {
			$ctx = $this->autenticar('');
			$db = $ctx['db'];
			$i = $ctx['integracion'];
			$empresa = null;
			$e = $db->query("SELECT COALESCE(rut_empresa, 0) AS rut, COALESCE(dv_empresa, '') AS dv, COALESCE(razon_social, '') AS razon_social,
				COALESCE(nombre_fantasia, '') AS nombre_fantasia FROM empresa ORDER BY id_empresa LIMIT 1");
			$e = $e ? $e->row() : null;
			if ($e) {
				$rut = (int)preg_replace('/\D/', '', (string)$e->rut);
				$empresa = array('nombre' => (string)($e->nombre_fantasia !== '' ? $e->nombre_fantasia : $e->razon_social),
					'razon_social' => (string)$e->razon_social, 'rut' => $rut > 0 ? $rut . '-' . strtoupper(trim((string)$e->dv)) : '');
			}
			$sucursal = array('id' => (int)$i->id_sucursal_intranet, 'nombre' => '', 'direccion' => '');
			$hay = $db->query("SELECT to_regclass('public.empresa_sucursal') IS NOT NULL AS hay");
			$hay = $hay ? $hay->row() : null;
			if ($sucursal['id'] > 0 && $hay && ($hay->hay === 't' || $hay->hay === true)) {
				$s = $db->query("SELECT COALESCE(nombre_sucursal, '') AS nombre, COALESCE(direccion, '') AS direccion
					FROM empresa_sucursal WHERE id_sucursal_intranet = ? ORDER BY vigente IS NOT FALSE DESC LIMIT 1", array($sucursal['id']));
				$s = $s ? $s->row() : null;
				if ($s) $sucursal = array('id' => $sucursal['id'], 'nombre' => (string)$s->nombre, 'direccion' => (string)$s->direccion);
			}
			$totem = null;
			$this->load->library('Totem_resto');
			if ($this->totem_resto->disponible($db)) {
				$cfg = $this->totem_resto->config($db);
				$totem = array('activo' => $cfg['activo'], 'usuario' => !empty($i->id_usuario_web), 'caja' => !empty($i->id_control_caja),
					'pagos' => $this->totem_resto->pagosTotem($db, $i));
			}
			return array(
				'api' => self::VERSION_API,
				'id_software' => RESTO_ID_SOFTWARE,
				'totem' => $totem,   // null: la base aún no tiene las migraciones del tótem
				'integracion' => array('id' => (int)$i->id_integracion, 'tipo' => (string)$i->tipo, 'nombre' => (string)$i->nombre,
					'alcances' => array_values(array_filter(array_map('trim', explode(',', (string)$i->alcances))))),
				'empresa' => $empresa,
				'sucursal' => $sucursal,
				'zona_horaria' => 'America/Santiago',
				'hora' => date('c'),
			);
		});
	}

	public function catalogo()
	{
		$this->ejecutar(function () {
			$ctx = $this->conSesion('catalogo');
			$i = $ctx['integracion'];
			// 05-12-2026: lo que entiende TotemOne (capacidades=opciones: grupos por categoría, menús, promos y tamaños)
			$cap = array_filter(array_map('trim', explode(',', (string)$this->input->get('capacidades'))));
			$r = $this->totem_resto->catalogo($ctx['db'], (int)$i->id_usuario_web, 0, (string)$this->input->get('version'), $cap);
			$r['activo'] = $this->totem_resto->config($ctx['db'])['activo'];
			$r['pagos'] = $this->totem_resto->pagosTotem($ctx['db'], $i);   // 05-12-2026: también con sin_cambios
			return $r;
		});
	}

	public function validar()
	{
		if ($this->input->method() !== 'post') return $this->error(405, 'Método no permitido');
		$body = $this->leerBody();
		$this->ejecutar(function () use ($body) {
			$ctx = $this->conSesion('pedidos');
			// 05-12-2026: pago = caja | pagado (por omisión pagado): cada uno revisa lo que necesita para registrarse después
			$r = $this->totem_resto->cotizar($ctx['db'], $ctx['integracion'], isset($body['detalle']) ? $body['detalle'] : null,
				isset($body['pago']) && in_array($body['pago'], array('caja', 'pagado'), true) ? $body['pago'] : '');
			// El tótem manda el total que muestra: si no coincide, 409 con el total correcto (no debe cobrar)
			if (isset($body['total']) && is_numeric($body['total']) && (int)$body['total'] !== (int)$r['total']) {
				$this->responder(array('ok' => false, 'error' => 'El total cambió: ahora es $' . number_format($r['total'], 0, ',', '.') . '. Revisa el pedido antes de cobrar.',
					'codigo' => 'total_distinto') + $r, 409);
				return null;
			}
			return $r;
		});
	}

	/** POST: registra el pedido. GET pedido/<uuid>: su estado. */
	public function pedido($uuid = '')
	{
		if ($this->input->method() === 'get') {
			return $this->ejecutar(function () use ($uuid) {
				$ctx = $this->conSesion('pedidos');
				return array('pedido' => $this->totem_resto->estado($ctx['db'], $ctx['integracion'], rawurldecode((string)$uuid)));
			});
		}
		if ($this->input->method() !== 'post') return $this->error(405, 'Método no permitido');
		$body = $this->leerBody();
		$this->ejecutar(function () use ($body) {
			$ctx = $this->conSesion('pedidos');
			$r = $this->totem_resto->pedido($ctx, $body);
			$this->kdsAhora($ctx['db']);
			return $r;
		});
	}

	/**
	 * 05-12-2026: cobro en la máquina de DataRestoWeb. POST: lo inicia. GET cobro/<uuid>: cómo va; al aprobarse se registra
	 * la venta (y sale a la cocina) y responde también «pedido».
	 */
	public function cobro($uuid = '')
	{
		if ($this->input->method() === 'get') {
			return $this->ejecutar(function () use ($uuid) {
				$ctx = $this->conSesion('pedidos');
				$r = $this->totem_resto->cobroEstado($ctx, rawurldecode((string)$uuid));
				if (!empty($r['registrado_ahora'])) $this->kdsAhora($ctx['db']);
				unset($r['registrado_ahora']);
				return $r;
			});
		}
		if ($this->input->method() !== 'post') return $this->error(405, 'Método no permitido');
		$body = $this->leerBody();
		$this->ejecutar(function () use ($body) {
			$ctx = $this->conSesion('pedidos');
			return $this->totem_resto->cobroIniciar($ctx, $body);
		});
	}

	public function cancelarCobro($uuid = '')
	{
		if ($this->input->method() !== 'post') return $this->error(405, 'Método no permitido');
		$this->ejecutar(function () use ($uuid) {
			$ctx = $this->conSesion('pedidos');
			$r = $this->totem_resto->cobroCancelar($ctx, rawurldecode((string)$uuid));
			if (!empty($r['registrado_ahora'])) $this->kdsAhora($ctx['db']);
			unset($r['registrado_ahora']);
			return $r;
		});
	}

	public function estados()
	{
		$this->ejecutar(function () {
			$ctx = $this->conSesion('pedidos');
			return $this->totem_resto->estados($ctx['db'], $ctx['integracion'], (string)$this->input->get('desde'));
		});
	}

	// ---------------------------------------------------------------------

	/**
	 * Autentica y arma la "sesión" que usan Mcaja y Mventasespera (get_tenant_db lee la base de la sesión), con el usuario
	 * del tótem; usa la misma conexión de la clave. La sesión se destruye al responder: la API no guarda estado.
	 */
	private function conSesion($alcance)
	{
		$ctx = $this->autenticar($alcance);
		$i = $ctx['integracion'];
		$this->load->library('Totem_resto');
		$db = $ctx['db'];
		$rut = '';
		$e = $db->query("SELECT COALESCE(rut_empresa::text, '') AS rut, COALESCE(dv_empresa, '') AS dv FROM empresa ORDER BY id_empresa LIMIT 1");
		$e = $e ? $e->row() : null;
		if ($e && (int)preg_replace('/\D/', '', $e->rut) > 0) $rut = (int)preg_replace('/\D/', '', $e->rut) . '-' . strtoupper(trim((string)$e->dv));
		$this->sesionCreada = true;
		$this->session->set_userdata(array(
			'nombre_conexion' => 'integracion-' . (int)$i->id_integracion, 'db_server' => $ctx['srv'], 'bd_name' => $ctx['bd'],
			'id_usuario' => isset($i->id_usuario_web) ? (int)$i->id_usuario_web : 0, 'nombre_usuario' => 'TOTEM ' . mb_strtoupper((string)$i->nombre),
			'rut_cliente' => $rut, 'id_sucursal' => (int)$i->id_sucursal_intranet,
		));
		$this->{'tenant_' . md5($ctx['srv'] . '|' . $ctx['bd'])} = $db;   // la misma conexión para Mcaja (tenant_helper)
		// 05-12-2026 (combos y tamaños): el tótem conoce los mínimos de agregados por categoría: se exigen
		$this->load->model('Mcaja');
		$this->Mcaja->exigirMinimos = true;
		return $ctx;
	}

	/** Monitor de cocina: lo recién vendido sale al KDS sin esperar a KdsCli. Nunca falla el pedido. */
	private function kdsAhora($db)
	{
		try {
			$this->load->library('Kds_resto');
			if ($this->kds_resto->disponible($db)) $this->kds_resto->trabajar($db, true);
		} catch (Throwable $e) {
			log_message('error', 'ApiTotem: monitor de cocina (envío inmediato): ' . $e->getMessage());
		}
	}

	/** Valida X-Resto-Key (o Authorization: Bearer) y abre la base. Lanza Exception con su código HTTP. */
	private function autenticar($alcance)
	{
		$clave = (string)$this->input->get_request_header('X-Resto-Key', TRUE);
		if ($clave === '') {
			$auth = (string)$this->input->get_request_header('Authorization', TRUE);
			if (stripos($auth, 'Bearer ') === 0) $clave = trim(substr($auth, 7));
		}
		if ($clave === '') throw new Exception('Falta la clave de integración (encabezado X-Resto-Key)', 401);
		return $this->integracionclaves->autenticar($clave, self::TIPO, $alcance, $this->ip());
	}

	/** Ejecuta y responde JSON; los errores salen como {ok: false, error} con su código HTTP. */
	private $sesionCreada = false;

	private function ejecutar($accion)
	{
		try {
			$r = $accion();
			if ($r !== null) $this->responder(array('ok' => true) + $r);   // null: ya respondió (validar con 409)
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			if ($code >= 500) log_message('error', 'ApiTotem/' . $this->router->fetch_method() . ': ' . $e->getMessage());
			$this->error($code, $e->getMessage());
		} catch (Throwable $e) {
			log_message('error', 'ApiTotem/' . $this->router->fetch_method() . ': ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->error(500, 'Error interno del servidor');
		} finally {
			if ($this->sesionCreada) $this->session->sess_destroy();
		}
	}

	private function ip()
	{
		return (string)$this->input->ip_address();
	}

	private function leerBody()
	{
		$json = json_decode($this->input->raw_input_stream, true);
		return is_array($json) ? $json : (array)$this->input->post();
	}

	private function responder($data, $status = 200)
	{
		$this->output
			->set_status_header($status)
			->set_content_type('application/json', 'utf-8')
			->set_header('Cache-Control: no-store')
			->set_output(json_encode($data, JSON_UNESCAPED_UNICODE));
	}

	private function error($status, $mensaje)
	{
		$this->responder(array('ok' => false, 'error' => $mensaje), $status);
	}
}
