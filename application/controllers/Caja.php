<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Caja web (punto de venta). Las acciones responden JSON; ticket() y pdf() imprimen documentos.
 * Cada usuario trabaja sobre su propia caja abierta (caja.nombre_computador = 'CAJA WEB').
 */
class Caja extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model('Mcaja');
		// 05-12-2026: la Caja web conoce los mínimos de agregados por categoría del producto: se exigen al vender
		$this->Mcaja->exigirMinimos = true;
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$this->Mcaja->registrarModulo();
		if (!$this->esGarzon() && !$this->Mcaja->tienePermiso($this->idRol())) {
			show_error('Tu rol no tiene acceso a la Caja. Pide que te habiliten el módulo "Caja" en Privilegios de Usuario.', 403, 'Sin acceso');
		}
		$data = array(
			'nombreUsuario' => $this->session->userdata('nombre_usuario'),
		);
		// v1.77.0: equipo de garzones: la misma Caja, solo con las mesas y sin nada de cobrar (ver datosGarzon y hooks/Permisos.php)
		$garzon = $this->datosGarzon();
		if ($garzon) {
			$data['modo_garzon'] = $garzon;
			$this->load->view('menuTop.php', $data);
			$this->load->view('caja/caja.php', array('modo_garzon' => $garzon));
			$this->load->view('menuFooter.php');
			// v1.78.1: el equipo de garzones también imprime con el agente de impresión de ese equipo (localhost:5050), como
			// la Caja, cuando el local no tiene un agente conectado a la cola del servidor (ver comandaGarzon)
			$this->load->view('caja/impresionLocal.php', array('impresion_local' => $this->impresionLocalVista()));
			$this->load->view('pagoElectronico/cliente.php');
			$this->load->view('caja/js.php', array('modo_garzon' => $garzon));
			return;
		}
		$this->load->view('menuTop.php', $data);
		$this->load->view('caja/caja.php');
		$this->load->view('menuFooter.php');
		$this->load->view('caja/impresionLocal.php', array('impresion_local' => $this->impresionLocalVista()));
		// v1.122.3: la ventana "Buscar insumo" (botón verde de Recetas y Traspaso) para Opciones > Mercadería
		$this->load->view('recetas/buscadorInsumos', array('mostrarCostoBuscador' => false));
		$this->load->view('pagoElectronico/cliente.php');   // 19-11-2026: cobro en la máquina POS
		$this->load->view('caja/js.php');
	}

	/** Datos del agente de impresión del equipo para views/caja/impresionLocal.php (null = sin impresión local). */
	private function impresionLocalVista()
	{
		// Impresión local (12-11-2026): con Configuraciones > Imprimir documentos en el equipo de la caja, la pantalla manda
		// los documentos al agente de impresión del equipo. La dirección y la clave del agente solo van si está marcada.
		$local = false;
		try { $local = !empty($this->Mcaja->opciones()['impresion_local']); } catch (Exception $e) {}
		$this->config->load('impresion_local', true);
		// 18-11-2026: firma para subir las imágenes a imprimir sin esperar el candado de la sesión
		$firma = null;
		if ($local) {
			$this->load->library('Imagen_impresion');
			$firma = $this->imagen_impresion->firma();
		}
		return $local ? array(
			'url' => (string)$this->config->item('impresion_local_url', 'impresion_local'),
			'clave' => (string)$this->config->item('impresion_local_clave', 'impresion_local'),
			'firma_imagen' => $firma,
		) : null;
	}

	public function estado()
	{
		$this->ejecutar(function () {
			// v1.77.0: el garzón no abre caja: la pantalla parte directo en las mesas
			if ($this->esGarzon()) {
				$this->soltarSesion();
				return array('caja' => array('id_caja' => 0, 'garzon' => true, 'apertura' => '', 'caja_control' => null, 'cierre_ciego' => true));
			}
			$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
			// 18-11-2026: con la caja abierta solo se lee: se suelta la sesión para no frenar la impresión que corre a la
			// vez (después de cobrar se piden estado, boleta y comanda juntos). La apertura (abajo) sí escribe.
			if ($caja) {
				$this->soltarSesion();
				return array('caja' => $this->resumenVisible($this->Mcaja->resumenCaja($caja)));
			}
			// Herramientas > Control de cajas: al abrir se elige empresa, sucursal y una caja libre (sin cajas, como antes)
			// v1.72.2: una caja por sucursal: en la sucursal elegida no hay; se elige sucursal y caja (las abiertas, en gris)
			return array('caja' => null, 'fondo_sugerido' => $this->Mcaja->fondoSugerido($this->idUsuario())) + $this->apertura(0);
		});
	}

	/** Cajas libres de la sucursal elegida al abrir (12-11-2026). */
	public function cajasParaAbrir()
	{
		$this->ejecutar(function () {
			$this->cajaNoAbierta();
			return $this->apertura((int)$this->input->get('id_sucursal'));
		});
	}

	/** La Caja abierta en el navegador mantiene viva la sesión (y el acceso a la intranet) mientras se trabaja en ella. */
	public function mantenerSesion()
	{
		$this->ejecutar(function () {
			$this->load->model('Mlogin');
			$this->Mlogin->renovarBearerSiCorresponde();
			return array('ok' => true);
		});
	}

	private function cajaNoAbierta()
	{
		if ($this->Mcaja->cajaAbierta($this->idUsuario())) throw new Exception('Ya tienes una caja abierta', 409);
	}

	/**
	 * Para abrir la caja: empresas y sucursales (Configuraciones > Datos de la Empresa, más la de inicio de sesión) y las
	 * cajas de Control de cajas de la sucursal elegida que no están en uso (sin turno abierto en la tabla caja).
	 * Sin la migración de empresas/sucursales: las cajas de la sucursal de la sesión, como antes.
	 */
	private function apertura($idSucursal)
	{
		$this->load->model(array('Mcontrolcaja', 'Mempresas'));
		$res = array('empresas' => array(), 'id_empresa' => 0, 'id_sucursal' => 0, 'cajas_control' => array(), 'cajas_en_uso' => 0,
			'hay_cajas' => false, 'exige_caja' => false);
		try {
			$res['hay_cajas'] = $this->Mcontrolcaja->hayCajasVigentes();
			// 04-12-2026: con Control de cajas en la base, abrir exige una caja de control (Mcaja::abrirCaja)
			$res['exige_caja'] = $this->Mcontrolcaja->disponible();
			$res['sin_caja_local'] = Mcaja::abrirSinCajaLocal();   // v1.65.1: en el computador de pruebas se abre sin caja
			$empresas = $this->Mempresas->selector();
			// La empresa de inicio de sesión sin sucursales guardadas: se traen de la intranet una vez por sesión
			if ($empresas && !empty($empresas[0]['sesion']) && !$empresas[0]['sucursales'] && !$this->session->userdata('empresa_sesion_sinc')) {
				$this->session->set_userdata('empresa_sesion_sinc', 1);
				try {
					$this->Mempresas->sincronizarEmpresaSesion();
				} catch (Exception $e) {
					log_message('error', 'Caja::apertura empresa de la sesión: ' . $e->getMessage());
				}
				$empresas = $this->Mempresas->selector();
			}
			// 05-12-2026 (multisucursal, decisión 4): con sucursales asignadas en DataRestoWeb, abre caja solo en ellas
			$this->load->helper(array('tenant', 'sucursal_empresa'));
			$dbSuc = get_tenant_db($this);
			foreach ($empresas as &$e) {
				$e['sucursales'] = array_values(array_filter($e['sucursales'], function ($s) use ($dbSuc) { return usuario_en_sucursal($dbSuc, (int)$s['id']); }));
			}
			unset($e);
			if (!$empresas) {
				$cajas = $this->Mcontrolcaja->paraAbrir($this->idUsuario());
			} else {
				$idEmpresa = null;
				$buscar = function ($id) use ($empresas, &$idEmpresa) {
					foreach ($empresas as $e) foreach ($e['sucursales'] as $s) {
						if ($s['id'] === $id) { $idEmpresa = $e['id']; return true; }
					}
					return false;
				};
				if (!$idSucursal || !$buscar($idSucursal)) {
					// 05-12-2026 (multisucursal): la sucursal elegida en el menú; si no, la de la intranet
					$idSucursal = (int)$this->session->userdata('id_sucursal_trabajo') ?: (int)$this->session->userdata('id_sucursal');
					if (!$buscar($idSucursal)) $idSucursal = (int)$this->session->userdata('id_sucursal');
					if (!$buscar($idSucursal)) {
						$idSucursal = 0;
						foreach ($empresas as $e) {
							if ($e['sucursales']) { $idSucursal = $e['sucursales'][0]['id']; $idEmpresa = $e['id']; break; }
						}
						if ($idEmpresa === null) $idEmpresa = $empresas[0]['id'];
					}
				}
				$res['empresas'] = $empresas;
				$res['id_empresa'] = $idEmpresa;
				$res['id_sucursal'] = $idSucursal;
				$cajas = $idSucursal ? $this->Mcontrolcaja->paraAbrir($this->idUsuario(), $idSucursal) : array();
			}
			// v1.72.2 (pedido del usuario): las que están en uso también se muestran, en gris y sin poder elegirlas
			// (ocupada_por: el usuario, o "ti (caja N° X)" si es tuya). 05-12-2026: las de un tótem no (las abre el tótem solo)
			$deTotem = $this->cajasDeTotem();
			foreach ($cajas as $c) {
				if (isset($deTotem[(int)$c['id']])) continue;
				if ($c['ocupada_por'] !== '') $res['cajas_en_uso']++;
				$res['cajas_control'][] = $c;
			}
		} catch (Exception $e) {
			log_message('error', 'Caja::apertura: ' . $e->getMessage());
		}
		return $res;
	}

	public function catalogo()
	{
		$this->ejecutar(function () {
			return $this->Mcaja->catalogo((int)$this->input->get('id_lprecio'), $this->idUsuario(), $this->idRol());
		});
	}

	public function abrir()
	{
		$this->ejecutar(function () {
			// 16-11-2026 (QA): "abc" abría la caja con $0. Se aceptan números con o sin puntos de miles y el signo $;
			// vacío = $0. Cualquier otra cosa se rechaza.
			$txt = trim((string)$this->input->post('fondo'));
			$limpio = str_replace(array('.', ' ', '$'), '', $txt);
			if ($limpio !== '' && !ctype_digit($limpio)) {
				throw new Exception('El fondo de apertura debe ser un monto en pesos (solo números)', 400);
			}
			if (strlen($limpio) > 10) throw new Exception('El fondo de apertura es demasiado alto', 400);
			$fondo = $limpio === '' ? 0 : (int)$limpio;
			// 05-12-2026: la caja de un tótem no se abre a mano (la abre el tótem con su usuario: Totem_resto::cajaTotem)
			$idControl = (int)$this->input->post('id_control_caja');
			$deTotem = $this->cajasDeTotem();
			if ($idControl > 0 && isset($deTotem[$idControl])) {
				throw new Exception('Esa caja es del tótem "' . $deTotem[$idControl] . '": la abre el tótem solo. Elige otra caja.', 409);
			}
			$this->Mcaja->abrirCaja($this->idUsuario(), $fondo, $idControl);
			// v1.72.2: con una caja por sucursal, abrir en una sucursal te deja trabajando en ella (menú > Sucursal)
			if ($idControl > 0) {
				$this->load->helper(array('tenant', 'sucursal_empresa'));
				$db = get_tenant_db($this);
				$suc = sucursal_control_caja($db, $idControl);
				if ($suc > 0 && isset(sucursales_base($db)[$suc]) && es_multisucursal($db) && puede_elegir_sucursal($db)) {
					$this->session->set_userdata('id_sucursal_trabajo', $suc);
				}
			}
			return array('ok' => true);
		}, true);
	}

	/**
	 * 05-12-2026: cajas de Control de cajas asignadas a un tótem vigente (Herramientas > Integraciones > Tótem):
	 * id_control_caja => nombre del tótem. No se ofrecen ni se abren en la Caja. Sin la tabla de integraciones, ninguna.
	 */
	private function cajasDeTotem()
	{
		$res = array();
		try {
			$this->load->helper('tenant');
			$db = get_tenant_db($this);
			$hay = $db->query("SELECT to_regclass('public.integracion_web') IS NOT NULL AS hay");
			$hay = $hay ? $hay->row() : null;
			if (!$hay || ($hay->hay !== 't' && $hay->hay !== true)) return $res;
			$q = $db->query("SELECT id_control_caja, nombre FROM integracion_web WHERE tipo = 'totem' AND activo IS TRUE AND revocado IS NULL
				AND COALESCE(id_control_caja, 0) > 0");
			foreach ($q ? $q->result() : array() as $r) $res[(int)$r->id_control_caja] = (string)$r->nombre;
		} catch (Throwable $e) {
			log_message('error', 'Caja: cajas de los tótems: ' . $e->getMessage());
		}
		return $res;
	}

	public function clientes()
	{
		$this->ejecutar(function () {
			return array('clientes' => $this->Mcaja->buscarClientes($this->input->get('q')));
		});
	}

	/** v1.24.16: ficha de un cliente para editarlo sin salir de la Caja. */
	public function fichaCliente()
	{
		$this->ejecutar(function () {
			return $this->Mcaja->fichaCliente((int)$this->input->get('id_cliente'));
		});
	}

	/** Factura: la ficha del cliente y los giros / direcciones / solicitantes usados antes en sus facturas. */
	public function receptorCliente()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->receptorCliente((int)$this->input->get('id_cliente'));
		});
	}

	public function guardarCliente()
	{
		$this->ejecutar(function () {
			return $this->Mcaja->guardarCliente($this->input->post());
		}, true);
	}

	/** El cajero cambió la lista de precios: si no es la pública, se pide la clave de administración. */
	public function autorizarLista()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$b = $this->cuerpoJson();
			return $this->Mcaja->autorizarLista($this->idUsuario(), $this->idRol(),
				isset($b['id_lprecio']) ? (int)$b['id_lprecio'] : 0, isset($b['autorizacion']) ? $b['autorizacion'] : null);
		}, true);
	}

	public function vender()
	{
		$this->ejecutar(function () {
			$body = json_decode($this->input->raw_input_stream, true);
			if (!is_array($body)) throw new Exception('Datos de venta inválidos', 400);
			unset($body['numero_atencion_externo'], $body['origen_web']);   // 04-12-2026: solo los pone la API del tótem
			// 05-12-2026: pedido del tótem que se cobra (se enlaza la venta y queda en su auditoría)
			$totemUuid = isset($body['totem_uuid']) && is_string($body['totem_uuid']) ? $body['totem_uuid'] : '';
			unset($body['totem_uuid']);
			$caja = $this->cajaRequerida();
			// 19-11-2026: venta cobrada en la máquina POS: solo con el cobro aprobado, y una sola vez
			$txPago = isset($body['pago_electronico_tx']) ? (string)$body['pago_electronico_tx'] : '';
			unset($body['pago_electronico_tx']);
			$this->load->model('Mpagoelectronico');
			if ($txPago !== '') {
				$tx = $this->Mpagoelectronico->txDeCaja($caja, $txPago);
				if ($tx['estado'] === 'registrada') throw new Exception('Esa venta ya quedó registrada', 409);
				if ($tx['estado'] !== 'aprobado') throw new Exception('El pago en la máquina no está aprobado: no se puede registrar la venta', 409);
				if (($body['token'] ?? null) !== ($tx['venta']['token'] ?? null)
					|| ($body['pagos'] ?? null) != ($tx['venta']['pagos'] ?? null)) {
					throw new Exception('Los datos de pago no coinciden con los del cobro aprobado.', 409);
				}
			} elseif ($this->Mpagoelectronico->montoElectronico($body, $caja) > 0) {
				throw new Exception('La venta tiene un pago electrónico pendiente de aprobación en la máquina.', 409);
			}
			$r = $this->Mcaja->registrarVenta($caja, $this->idUsuario(), $this->idRol(), $body);
			if ($totemUuid !== '' && empty($body['id_mesa'])) $this->totemCobrado($caja, $totemUuid, $r, $body);
			if ($txPago !== '') {
				try {
					$this->Mpagoelectronico->marcarRegistrada($caja, $txPago, (int)$r['id_venta']);
				} catch (Exception $e) {
					log_message('error', 'Caja::vender: no se marcó registrado el cobro ' . $txPago . ': ' . $e->getMessage());
				}
			}
			// Venta directa: la comanda la arma el servidor con lo vendido; la pantalla solo recibe su número.
			// 19-11-2026 (auditoría): la venta ya quedó guardada; si armar la comanda falla, se responde igual la venta (sin
			// comanda) en vez de un error 500 que hacía creer que no se cobró
			try {
				$r['comanda_id'] = $this->guardarComanda($r['comanda'], array('id_venta' => (int)$r['id_venta'], 'directa' => true,
					'observacion' => $r['observacion'], 'retira' => isset($r['retira']) ? $r['retira'] : '',
					'delivery' => !empty($r['id_delivery']) ? $this->etiquetaDelivery($r['id_delivery'], $r['delivery_nombre']) : '',
					'entrega' => !empty($r['delivery_entrega']) ? $r['delivery_entrega'] : null));
			} catch (Throwable $e) {
				log_message('error', 'Caja::vender: venta ' . (int)$r['id_venta'] . ' guardada, pero no se armó la comanda: ' . $e->getMessage());
				$r['comanda_id'] = null;
			}
			unset($r['comanda'], $r['observacion'], $r['retira'], $r['delivery_nombre'], $r['delivery_entrega']);
			return $r;
		}, true);
	}

	// ---------------- pago electrónico (19-11-2026) ----------------
	// La máquina POS de la caja (Herramientas > Control de cajas) y sus cobros sin terminar. El navegador llama al
	// programa ApiPagoElectronico del equipo; aquí solo queda el registro de cada cobro (Mpagoelectronico).

	/** La máquina de esta caja (null = cobra como antes) y los cobros sin terminar (la barra de arriba). */
	public function pagoElectronico()
	{
		$this->ejecutar(function () {
			// v1.39.4: solo lee la sesión: suelta su candado para no hacer esperar a la boleta que se imprime a la vez
			$usuario = (string)$this->session->userdata('nombre_usuario');
			$this->soltarSesion();
			$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
			$this->load->model('Mpagoelectronico');
			$idControl = $caja && isset($caja->id_control_caja) ? (int)$caja->id_control_caja : 0;
			return array('maquina' => $this->Mpagoelectronico->paraCaja($idControl), 'pendientes' => $this->Mpagoelectronico->pendientes($idControl),
				'formas_electronicas' => $this->Mpagoelectronico->formasTarjeta(),
				'usuario' => $usuario);
		});
	}

	/** Antes de mandar el cobro a la máquina: se registra con la venta, para no perderla si algo se corta. */
	public function pagoElectronicoIniciar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->load->model('Mpagoelectronico');
			return $this->Mpagoelectronico->crearTx($this->cajaRequerida(), $this->idUsuario(), isset($b['monto']) ? $b['monto'] : 0,
				isset($b['descripcion']) ? $b['descripcion'] : '', isset($b['venta']) ? $b['venta'] : null, (int)($b['id_maquina'] ?? 0));
		}, true);
	}

	/** Lo que respondió la máquina (o lo que decidió el cajero en la barra de pendientes). */
	public function pagoElectronicoActualizar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->load->model('Mpagoelectronico');
			return $this->Mpagoelectronico->actualizarTx($this->cajaRequerida(), isset($b['tx_id']) ? $b['tx_id'] : '', isset($b['estado']) ? (string)$b['estado'] : '',
				isset($b['mensaje']) ? (string)$b['mensaje'] : '', isset($b['respuesta']) && is_array($b['respuesta']) ? $b['respuesta'] : null,
				isset($b['codigo']) ? (string)$b['codigo'] : '');
		}, true);
	}

	/** El cobro con su venta guardada: para volver a enviarlo o registrarlo desde la barra de pendientes. */
	public function pagoElectronicoVenta()
	{
		$this->ejecutar(function () {
			$this->load->model('Mpagoelectronico');
			return $this->Mpagoelectronico->txDeCaja($this->cajaRequerida(), (string)$this->input->get('tx_id'));
		});
	}

	// ---------------- envío directo a la máquina (30-11-2026, v1.55.0) ----------------
	// Mercado Pago y TUU con la casilla "Enviar directo a la máquina": el servidor le habla al proveedor (Mpagodirecto)
	// en vez del programa del equipo. La Caja usa estos tres igual que /pago, /pago/estado y /pago/cancelar del programa.
	// Sueltan la sesión al tiro: la Caja pregunta el estado cada pocos segundos mientras se cobra.

	/** Manda a la máquina el cobro ya registrado por pagoElectronicoIniciar. Responde enseguida (PENDIENTE). */
	public function pagoDirectoCobrar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$this->soltarSesion();
			$this->load->model('Mpagodirecto');
			return $this->Mpagodirecto->cobrar($caja, isset($b['tx_id']) ? (string)$b['tx_id'] : '', !empty($b['credito']));
		}, true);
	}

	/** Qué dice Mercado Pago / TUU del cobro (APROBADO, RECHAZADO o PENDIENTE; 404 = no se envió). */
	public function pagoDirectoEstado()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			$this->soltarSesion();
			$this->output->set_header('Cache-Control: no-store');
			$this->load->model('Mpagodirecto');
			return $this->Mpagodirecto->estado($caja, (string)$this->input->get('tx_id'));
		});
	}

	/** Mercado Pago: pide cancelar la orden. TUU: responde que se cancela en la máquina. */
	public function pagoDirectoCancelar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$this->soltarSesion();
			$this->load->model('Mpagodirecto');
			return $this->Mpagodirecto->cancelar($caja, isset($b['tx_id']) ? (string)$b['tx_id'] : '');
		}, true);
	}

	// ---------------- delivery (18-11-2026) ----------------
	// Módulo aparte de venta directa y mesas (Mcaja, sección Delivery). Cobrar ahora = vender con body.delivery;
	// cobrar al entregar = deliveryGuardar; cobrarlo después = vender con body.id_delivery.

	/** Texto grande de la comanda: "DELIVERY N° 12 · JUAN" */
	private function etiquetaDelivery($id, $nombre)
	{
		return 'DELIVERY N° ' . (int)$id . ($nombre !== '' ? ' · ' . mb_strtoupper(mb_substr($nombre, 0, 30)) : '');
	}

	/** Delivery a cobrar al entregar: se guarda el pedido y sale la comanda. */
	public function deliveryGuardar()
	{
		$this->ejecutar(function () {
			$body = $this->cuerpoJson();
			$r = $this->Mcaja->guardarDeliveryPendiente($this->cajaRequerida(), $this->idUsuario(), $this->idRol(), $body);
			$nombre = isset($body['delivery']['nombre']) && is_scalar($body['delivery']['nombre']) ? trim((string)$body['delivery']['nombre']) : '';
			return array('id_delivery' => $r['id_delivery'], 'total' => $r['total'],
				'comanda_id' => $this->guardarComanda($r['comanda'], array('directa' => true, 'observacion' => $r['observacion'],
					'delivery' => $this->etiquetaDelivery($r['id_delivery'], $nombre), 'entrega' => $r['entrega'])));
		}, true);
	}

	/** Pedidos de la pestaña Delivery. ?todos=1: también los entregados y anulados de hoy. */
	public function deliverys()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$this->soltarSesion();
			return array('pedidos' => $this->Mcaja->listarDelivery((bool)$this->input->get('todos')));
		});
	}

	/**
	 * 05-12-2026: pedidos del tótem (pestaña «Tótem» de la Caja; Totem_resto::pedidosCaja). todos=1: todos los de hoy; si no,
	 * los pendientes. Solo los tótems de la sucursal de esta caja (o sin sucursal). activo = false: la pestaña no se muestra.
	 */
	public function totemPedidos()
	{
		$this->ejecutar(function () {
			$this->load->helper('permisos_web');
			if (modulo_apagado($this, 'Integraciones') !== null) {
				return array('activo' => false, 'pedidos' => array(), 'pendientes' => 0, 'por_cobrar' => 0);
			}
			$caja = $this->cajaRequerida();
			$suc = $this->Mcaja->sucursalCaja($caja);
			$this->soltarSesion();
			try {
				$this->load->helper('tenant');
				$this->load->library('Totem_resto');
				$db = get_tenant_db($this);
				$debug = $db->db_debug;
				$db->db_debug = FALSE;
				try {
					return $this->totem_resto->pedidosCaja($db, (bool)$this->input->get('todos'), $suc);
				} finally {
					$db->db_debug = $debug;
				}
			} catch (Throwable $e) {
				log_message('error', 'Caja: pedidos del tótem: ' . $e->getMessage());
				return array('activo' => false, 'pedidos' => array(), 'pendientes' => 0, 'por_cobrar' => 0);
			}
		});
	}

	/** Lo guardado de un delivery pendiente, para cargarlo en la venta y cobrarlo. */
	public function deliveryCobrar()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$this->soltarSesion();
			return $this->Mcaja->deliveryParaCobrar((int)$this->input->get('id_delivery'));
		});
	}

	/** Cambia el estado de un delivery (en camino, entregado, anulado) y, si viene, el repartidor. */
	public function deliveryEstado()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$b = $this->cuerpoJson();
			$rep = array_key_exists('id_repartidor', $b) ? (int)$b['id_repartidor'] : null;
			return $this->Mcaja->cambiarEstadoDelivery((int)(isset($b['id_delivery']) ? $b['id_delivery'] : 0),
				(string)(isset($b['estado']) ? $b['estado'] : ''), $rep, isset($b['motivo']) ? $b['motivo'] : '');
		}, true);
	}

	// ---------------- mesas ----------------

	public function mesas()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			// 18-11-2026: solo lee la sesión; se suelta para no frenar lo que corre a la vez (después de cobrar, la comanda
			// esperaba ~3 s a que terminara la lista de mesas; medido con ?medir=1)
			$this->soltarSesion();
			$r = $this->Mcaja->mesas();
			// v1.78.0: mesas abiertas en otra pantalla (Caja o equipo de garzones), aunque no tengan nada enviado
			if (!empty($r['mesas'])) {
				$uso = $this->Mcaja->mesasEnUso($this->claveUso((string)$this->input->get('uso')));
				foreach ($r['mesas'] as $i => $m) if (isset($uso[$m['id_mesa']])) $r['mesas'][$i]['en_uso'] = $uso[$m['id_mesa']] !== '' ? $uso[$m['id_mesa']] : 'otro equipo';
			}
			return $r;
		});
	}

	/** v1.78.0: clave al azar de la página (js: tokenUso). Vacía o con otra forma = ninguna (no coincide con nada). */
	private function claveUso($c)
	{
		return preg_match('/^[a-f0-9]{32}$/', $c) ? $c : '-';
	}

	/**
	 * v1.78.0: POST id_mesa, uso (clave de la página), soltar (1 = cerró la mesa). La pantalla la llama al abrir una mesa,
	 * cada 20 s mientras sigue abierta y al cerrarla. Devuelve en_uso = nombre de quien ya la tenía abierta en otra pantalla.
	 */
	public function mesaEnUso()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			$clave = $this->claveUso((string)$this->input->post('uso'));
			if ($clave === '-') throw new Exception('Recarga la página', 400);
			$idUsuario = $this->idUsuario();
			$this->soltarSesion();
			return $this->Mcaja->marcarMesaEnUso((int)$this->input->post('id_mesa'), $clave, $idUsuario,
				(string)$this->session->userdata('nombre_usuario'), (string)$this->input->post('soltar') === '1');
		}, true);
	}

	/**
	 * 05-12-2026: pedidos pendientes en el monitor de cocina (KDS) de la sucursal de esta caja, separados en venta directa y
	 * mesas, con su estado (Kds_resto::pedidosCaja). Sin vínculo activo: activo = false y la Caja no muestra nada.
	 */
	public function kdsPedidos()
	{
		$this->ejecutar(function () {
			$inactivo = array('directa' => array('activo' => false, 'pedidos' => array(), 'listos' => 0),
				'mesas' => array('activo' => false, 'pedidos' => array(), 'listos' => 0));
			$this->load->helper('permisos_web');
			if (modulo_apagado($this, 'MonitorCocina') !== null) return $inactivo;
			$caja = $this->cajaRequerida(true);
			$suc = $this->Mcaja->sucursalCaja($caja);
			$this->soltarSesion();
			try {
				$this->load->helper('tenant');
				$this->load->library('Kds_resto');
				$db = get_tenant_db($this);
				$debug = $db->db_debug;
				$db->db_debug = FALSE;
				try {
					return $this->kds_resto->pedidosCaja($db, $suc);
				} finally {
					$db->db_debug = $debug;
				}
			} catch (Throwable $e) {
				log_message('error', 'Caja: pedidos del monitor de cocina: ' . $e->getMessage());
				return $inactivo;
			}
		});
	}

	/** 05-12-2026: vuelve a mandar al monitor de cocina un pedido que quedó con error (se envía al tiro: kdsAhora). */
	public function kdsReintentar()
	{
		$this->ejecutar(function () {
			$this->load->helper('permisos_web');
			$apagado = modulo_apagado($this, 'MonitorCocina');
			if ($apagado !== null) throw new Exception($apagado, 409);
			$this->cajaRequerida();
			$this->load->helper('tenant');
			$this->load->library('Kds_resto');
			return array('reintentadas' => $this->kds_resto->reintentar(get_tenant_db($this), (int)$this->input->post('id')));
		}, true);
	}

	public function guardarPlanoMesas()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->guardarPlanoMesas($this->cuerpoJson());
		}, true);
	}

	public function detalleMesa()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			// 18-11-2026: solo lee la sesión: abrir una mesa ya no espera a que termine la lista de mesas
			$this->soltarSesion();
			return $this->Mcaja->detalleMesa((int)$this->input->get('id_mesa'));
		});
	}

	/**
	 * v1.24.13: vista rápida de una mesa (al dejar el mouse encima en la pestaña Mesas): solo mirar lo que lleva, sin abrirla
	 * ni bloquearla (no valida si otra caja o el POS la tiene abierta).
	 */
	public function vistaMesa()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			$this->soltarSesion();
			$id = (int)$this->input->get('id_mesa');
			$d = $this->Mcaja->detalleMesa($id, false);
			$d['nombre'] = $this->Mcaja->etiquetaMesa($id);
			return $d;
		});
	}

	/**
	 * 14-11-2026: comandas de la app de garzones (Configuraciones > Imprimir las comandas de la app). La pantalla lo
	 * consulta cada pocos segundos con la caja abierta; cada pedido nuevo de la app vuelve como una comanda guardada y la
	 * pantalla la imprime igual que las suyas (imprimirComanda / comandaLocal), cada producto en su destino de impresión.
	 */
	public function comandasApp()
	{
		$this->ejecutar(function () {
			// v1.81.3: basta con que haya una caja web abierta en el local (de cualquier usuario), no la de quien mira
			if ($this->esGarzon()) return array('comandas' => array(), 'precuentas' => array());
			$caja = $this->Mcaja->cajaWebAbierta();
			if (!$caja) return array('comandas' => array(), 'precuentas' => array(), 'sin_caja' => true);
			$res = array();
			foreach ($this->Mcaja->tomarComandasApp() as $p) {
				$id = $this->guardarComanda($p['lineas'], array('id_mesa' => $p['id_mesa'], 'atiende' => $p['garzon'], 'caja' => (int)$caja->id_caja,
					'observacion' => 'Pedido de la app' . ($p['garzon'] !== '' ? ' - ' . $p['garzon'] : '')));
				if ($id) $res[] = array('comanda_id' => $id, 'id_mesa' => $p['id_mesa'], 'mesa' => $this->Mcaja->etiquetaMesa($p['id_mesa']));
			}
			// v1.81.1: precuentas pedidas desde la app antigua (API2 generarPrecuenta): la pantalla las imprime como su botón
			$pre = array();
			foreach ($this->Mcaja->tomarPrecuentasApp() as $idMesa) $pre[] = array('id_mesa' => $idMesa, 'mesa' => $this->Mcaja->etiquetaMesa($idMesa));
			return array('comandas' => $res, 'precuentas' => $pre);
		}, true);
	}

	/**
	 * v1.81.3 (pedido del usuario: "que imprima desde la app cuando tenga la caja abierta, no importa si no está en la caja
	 * o está en el login"): comandas y precuentas de la app impresas por el servidor (con el agente de Windows del local
	 * conectado van a su cola; si no, directo a la impresora). La llaman las demás pantallas de la web cada 3 s
	 * (menuTop.php) y la consola sin nadie conectado (trabajarApp). Solo con una caja web abierta y la opción encendida.
	 */
	public function comandasAppServidor()
	{
		$this->ejecutar(function () {
			if ($this->esGarzon()) return array('comandas' => array(), 'precuentas' => array());
			return $this->imprimirAppServidor((bool)$this->input->post('local'));
		}, true);
	}

	/**
	 * v1.81.4 (usuario: desde otra pantalla salía "BARRA: El destino no tiene una ruta ni una IP y puerto válidos"): sin
	 * un agente conectado a la cola del servidor, el servidor no llega a las impresoras del local. Entonces, si la pantalla
	 * tiene el agente de su equipo (local = true, localhost:5050, como la Caja), se le devuelven las comandas y la
	 * precuenta armadas y las imprime ella. La consola (sin pantalla) en ese caso no toma nada: quedan esperando.
	 */
	private function imprimirAppServidor($local = false)
	{
		$res = array('comandas' => array(), 'precuentas' => array());
		if (!$this->Mcaja->comandasAppActivas()) return $res + array('apagada' => true);
		$caja = $this->Mcaja->cajaWebAbierta();
		if (!$caja) return $res + array('sin_caja' => true);
		$this->load->model('Mcola_impresion');
		$this->Mcola_impresion->conectar(null, false);
		$conAgente = $this->Mcola_impresion->hayAgenteActivo();
		if (!$conAgente && !$local) return $res + array('sin_agente' => true);
		$enEquipo = !$conAgente;
		// v1.81.6 (usuario: "salen con el formato malo, no con el formato de imagen"): como la Caja, con el diseño de la página
		// (imagen) salvo Configuraciones > "Imprimir en modo texto"; la firma deja subir la imagen sin esperar la sesión
		if ($enEquipo && !empty($this->Mcaja->opciones()['documentos_navegador'])) {
			$this->load->library('Imagen_impresion');
			$res['imagen'] = true;
			$res['firma'] = $this->imagen_impresion->firma();
		}
		foreach ($this->Mcaja->tomarComandasApp() as $p) {
			$mesa = $this->Mcaja->etiquetaMesa($p['id_mesa']);
			$id = $this->guardarComanda($p['lineas'], array('id_mesa' => $p['id_mesa'], 'atiende' => $p['garzon'], 'caja' => (int)$caja->id_caja,
				'observacion' => 'Pedido de la app' . ($p['garzon'] !== '' ? ' - ' . $p['garzon'] : '')));
			if (!$id) continue;
			if ($enEquipo) {
				$c = $this->datosComanda(false, true, $id);
				$res['comandas'][] = array('mesa' => $mesa, 'local' => true, 'comanda_id' => $id, 'grupos' => $c ? $this->gruposLocales($c) : array());
				continue;
			}
			try {
				$imp = $this->imprimirComandaServidor($id);
			} catch (Throwable $e) {
				$imp = array(array('destino' => '', 'ok' => false, 'detalle' => $e->getMessage()));
			}
			foreach ($imp as $x) {
				if (empty($x['ok'])) log_message('error', 'Comanda de la app (' . $mesa . ') sin imprimir en ' . $x['destino'] . ': ' . $x['detalle']);
			}
			$res['comandas'][] = array('mesa' => $mesa, 'impresion' => $imp);
		}
		foreach ($this->Mcaja->tomarPrecuentasApp() as $idMesa) {
			$mesa = $this->Mcaja->etiquetaMesa($idMesa);
			try {
				$r = $this->precuentaServidor($idMesa, $enEquipo);
				if (!empty($r['local'])) {
					$res['precuentas'][] = array('mesa' => $mesa, 'id_mesa' => (int)$idMesa, 'local' => true, 'destino' => $r['destino'], 'operaciones' => $r['operaciones']);
					continue;
				}
				list($ok, $detalle) = array(!empty($r['ok']), (string)$r['detalle']);
			} catch (Throwable $e) {
				list($ok, $detalle) = array(false, $e->getMessage());
			}
			if (!$ok) log_message('error', 'Precuenta de la app (' . $mesa . ') sin imprimir: ' . $detalle);
			$res['precuentas'][] = array('mesa' => $mesa, 'ok' => (bool)$ok, 'detalle' => $detalle);
		}
		return $res;
	}

	/**
	 * v1.81.3: precuenta de la mesa sin descuento, en la impresora de la caja, como la del equipo de garzones: por la cola
	 * del agente o directo; con $enEquipo devuelve las operaciones para el agente del equipo de la pantalla.
	 */
	private function precuentaServidor($idMesa, $enEquipo = false)
	{
		$d = $this->Mcaja->precuentaMesa((int)$idMesa);
		if (!$d) throw new Exception('La mesa no tiene un pedido abierto', 404);
		$d['descuento'] = 0;
		$destino = $this->Mcaja->destinoCaja();
		if (!$destino) throw new Exception('No hay impresora de la caja elegida en Configuraciones', 409);
		$this->load->library('Ticket_impresion');
		$antes = isset($_POST['local']) ? $_POST['local'] : null;
		if ($enEquipo) $_POST['local'] = '1'; else unset($_POST['local']);
		try {
			return $this->enviarAImpresora($destino, $this->ticket_impresion->precuenta($d, $this->papelTicket()));
		} finally {
			if ($antes === null) unset($_POST['local']); else $_POST['local'] = $antes;
		}
	}

	/**
	 * v1.81.3: lo mismo sin nadie conectado (la web en el login o cerrada). Solo consola. Recorre cada $intervalo s,
	 * durante $segundos, las empresas del diccionario de conexiones (las que han entrado en este servidor).
	 *   php index.php Caja trabajarApp            (cron cada minuto: * * * * * cd /ruta && php index.php Caja trabajarApp)
	 *   php index.php Caja trabajarApp 10 3       (prueba: 10 segundos)
	 *   php index.php Caja trabajarApp 55 3 <servidor> <base>   solo esa base
	 * Un candado evita dos procesos a la vez. Con la pantalla abierta en el local también imprime ella: cada pedido lo toma
	 * uno solo (Mcaja::tomarComandasApp / tomarPrecuentasApp marcan en la misma transacción).
	 */
	public function trabajarApp($segundos = 55, $intervalo = 3, $servidor = '', $base = '')
	{
		if (!is_cli()) show_404();
		$segundos = max(3, min(300, (int)$segundos));
		$intervalo = max(1, min(30, (int)$intervalo));
		$h = @fopen(APPPATH . 'cache/comandas_app_cli.lock', 'c');
		if (!$h || !flock($h, LOCK_EX | LOCK_NB)) {
			echo date('c') . " Caja/trabajarApp: ya hay otro proceso trabajando\n";
			return;
		}
		$this->load->library('ConexionesTenant');
		$bases = array();
		foreach ($this->conexionestenant->todas() as $nombre => $par) {
			if (!is_array($par) || empty($par['srv']) || empty($par['bd'])) continue;
			if ($servidor !== '' && ($par['srv'] !== (string)$servidor || ($base !== '' && $par['bd'] !== (string)$base))) continue;
			$bases[$par['srv'] . '|' . $par['bd']] = array('nombre' => (string)$nombre, 'srv' => (string)$par['srv'], 'bd' => (string)$par['bd']);
		}
		// Una base que aún no está en el diccionario (nadie entró desde este servidor): se usa tal cual
		if ($servidor !== '' && $base !== '' && !$bases) $bases[$servidor . '|' . $base] = array('nombre' => 'CLI-' . $base, 'srv' => (string)$servidor, 'bd' => (string)$base);
		$sinConexion = array();
		$avisado = array();
		$fin = microtime(true) + $segundos;
		try {
			do {
				$inicio = microtime(true);
				foreach ($bases as $k => $b) {
					if (isset($sinConexion[$k])) continue;
					// La sesión de la consola apunta a esta base: Mcaja y la impresión la usan como en la web
					$_SESSION = array('nombre_conexion' => $b['nombre'], 'db_server' => $b['srv'], 'bd_name' => $b['bd'], 'nombre_usuario' => 'APP', 'id_usuario' => 0);
					$this->Mcaja = new Mcaja();
					$this->Mcaja->exigirMinimos = true;
					try {
						$this->load->helper('tenant');
						$db = get_tenant_db($this);
						if (!$db || !$db->conn_id) throw new Exception('sin conexión');
						$r = $this->imprimirAppServidor();
					} catch (Throwable $e) {
						$sinConexion[$k] = true;   // no se reintenta en esta vuelta (el cron la vuelve a probar en un minuto)
						echo date('c') . ' ' . $b['bd'] . ': ' . $e->getMessage() . "\n";
						continue;
					}
					if (!empty($r['sin_agente']) && empty($avisado[$k])) {
						$avisado[$k] = true;
						echo date('c') . ' ' . $b['bd'] . ": sin agente de impresión conectado a la cola: lo de la app queda para la web abierta en el local\n";
					}
					foreach ($r['comandas'] as $c) {
						echo date('c') . ' ' . $b['bd'] . ': comanda de la app ' . $c['mesa'] . ' -> ' . implode(', ', array_map(function ($x) { return $x['destino'] . ' ' . ($x['ok'] ? 'ok' : 'FALLÓ (' . $x['detalle'] . ')'); }, $c['impresion'])) . "\n";
					}
					foreach ($r['precuentas'] as $p) {
						echo date('c') . ' ' . $b['bd'] . ': precuenta de la app ' . $p['mesa'] . ' -> ' . ($p['ok'] ? 'ok' : 'FALLÓ') . ' (' . $p['detalle'] . ")\n";
					}
				}
				$dormir = $intervalo - (microtime(true) - $inicio);
				if ($dormir > 0 && microtime(true) + $dormir < $fin) usleep((int)($dormir * 1000000));
			} while (microtime(true) + 0.5 < $fin);
		} finally {
			$_SESSION = array();
			flock($h, LOCK_UN);
			fclose($h);
		}
	}

	public function enviarMesa()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			unset($b['desde_app']);   // marca reservada a ApiMovil/pedidoMesa
			$r = $this->Mcaja->enviarMesa($this->cajaRequerida(true), $this->idUsuario(), $b, $this->idRol());
			// v1.22.1: el mensaje general de la mesa sale solo en la primera comanda después de escribirlo o cambiarlo
			// (Mcaja::mensajeParaComanda); los productos agregados después van solo con su nota o agregado
			$r['comanda_id'] = $this->guardarComanda($r['comanda'], array('id_mesa' => (int)($b['id_mesa'] ?? 0),
				'observacion' => $this->observacionMesa($r['mensaje_mesa'] ?? '')));
			unset($r['comanda']);
			return $this->comandaGarzon($r);
		}, true);
	}

	/** 19-11-2026: guarda o borra el mensaje general de la mesa (sale en sus comandas). */
	/** v1.29.0: llegó el cliente de la reserva de esta mesa (la mesa se desbloquea). */
	public function reservaLlego()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			return $this->Mcaja->reservaLlego((int)$this->input->post('id_mesa'), (int)$this->input->post('id_reserva'));
		}, true);
	}

	public function guardarMensajeMesa()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->cajaRequerida(true);
			return $this->Mcaja->guardarMensajeMesa((int)($b['id_mesa'] ?? 0), $b['mensaje'] ?? '');
		}, true);
	}

	/**
	 * v1.32.0 (pedido del usuario): dejar una promo de sushi FIJA con lo armado (en la Caja ya no se pregunta), o quitarla.
	 * Solo un administrador (la carta cambia para todos).
	 */
	public function fijarPromoSushi()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			return $this->Mcaja->fijarPromoSushi($this->idUsuario(), $this->idRol(), (int)($b['id_producto'] ?? 0),
				!empty($b['fija']), isset($b['sushi']) && is_array($b['sushi']) ? $b['sushi'] : array());
		}, true);
	}

	private function observacionMesa($mensaje)
	{
		$mensaje = trim((string)$mensaje);
		return $mensaje === '' ? '' : 'MENSAJE DE LA MESA: ' . $mensaje;
	}

	// ---------------- Dividir cuenta guardado en la base (models/Mdivisioncuenta.php) ----------------

	/** División del pedido abierto de la mesa. disponible = false si falta la migración (la pantalla la guarda en el computador). */
	public function division()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$this->load->model('Mdivisioncuenta');
			if (!$this->Mdivisioncuenta->disponible()) return array('disponible' => false);
			return array('disponible' => true) + $this->Mdivisioncuenta->leer((int)$this->input->get('id_mesa'));
		});
	}

	public function guardarDivision()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->cajaRequerida();
			$this->load->model('Mdivisioncuenta');
			if (!$this->Mdivisioncuenta->disponible()) throw new Exception('Falta actualizar la base de datos', 409);
			return $this->Mdivisioncuenta->guardar($this->idUsuario(), $b);
		}, true);
	}

	public function borrarDivision()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->cajaRequerida();
			$this->load->model('Mdivisioncuenta');
			if (!$this->Mdivisioncuenta->disponible()) return array('ok' => true);
			return $this->Mdivisioncuenta->borrar((int)($b['id_cotizacion'] ?? 0));
		}, true);
	}

	/** Opciones de la mesa > Cambiar garzón: usuarios que pueden atenderla. */
	public function garzones()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return array('garzones' => $this->Mcaja->garzones());
		});
	}

	/** Cambia quién atiende la mesa (queda en la auditoría de caja). */
	public function cambiarGarzon()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$r = $this->Mcaja->cambiarGarzonMesa($b);
			$this->load->model('Mventasespera');
			$this->Mventasespera->garzonCambiado($caja, $this->idUsuario(), $r);
			return $r;
		}, true);
	}

	public function anularLineaMesa()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$r = $this->Mcaja->anularLineaMesa($this->cajaRequerida(true), $this->idUsuario(), $this->idRol(), $b);
			$r['comanda_id'] = $this->guardarComanda($r['anuladas'] ?? array(), array('id_mesa' => (int)($b['id_mesa'] ?? 0),
				'anulacion' => true, 'motivo' => (string)($b['motivo'] ?? '')));
			return $this->comandaGarzon($r);
		}, true);
	}

	public function anularPedidoMesa()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$r = $this->Mcaja->anularPedidoMesa($this->cajaRequerida(), $this->idUsuario(), $this->idRol(), $b);
			$r['comanda_id'] = $this->guardarComanda($r['anuladas'] ?? array(), array('id_mesa' => (int)($b['id_mesa'] ?? 0),
				'anulacion' => true, 'motivo' => (string)($b['motivo'] ?? '')));
			return $r;
		}, true);
	}

	/** v1.33.0: Mesas > Anular varias (Configuraciones). Una comanda de anulación por mesa. */
	public function anularVariasMesas()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$r = $this->Mcaja->anularVariasMesas($this->cajaRequerida(), $this->idUsuario(), $this->idRol(), $b);
			foreach ($r['mesas'] as $i => $m) {
				$r['mesas'][$i]['comanda_id'] = $this->guardarComanda($m['anuladas'], array('id_mesa' => $m['id_mesa'],
					'anulacion' => true, 'motivo' => (string)($b['motivo'] ?? '')));
				unset($r['mesas'][$i]['anuladas']);
			}
			return $r;
		}, true);
	}

	public function moverMesa()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$r = $this->Mcaja->moverMesa($this->cajaRequerida(), $this->idUsuario(), $b);
			$r['comanda_id'] = $this->guardarComanda($r['movidas'] ?? array(), array('id_mesa' => (int)($b['id_mesa_destino'] ?? 0),
				'traslado_desde' => (int)($b['id_mesa'] ?? 0)));
			return $r;
		}, true);
	}

	/** Volver a enviar a cocina lo ya pedido en la mesa (todo, o las líneas indicadas). */
	public function reenviarComanda()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			$b = $this->cuerpoJson();
			$idMesa = (int)($b['id_mesa'] ?? 0);
			$ids = isset($b['ids_detalle']) && is_array($b['ids_detalle']) ? $b['ids_detalle'] : array();
			$lineas = $this->Mcaja->comandaReenvio($idMesa, $ids);
			if (!$lineas) throw new Exception('No hay productos enviados para volver a mandar', 400);
			return $this->comandaGarzon(array('comanda_id' => $this->guardarComanda($lineas, array('id_mesa' => $idMesa, 'reenvio' => true,
				'observacion' => $this->observacionMesa($this->Mcaja->mensajeMesa($idMesa))))));
		}, true);
	}

	// ---------------- comandas ----------------
	// La comanda la arma el servidor en la misma acción que graba el pedido (venta, envío a mesa, anulación, cambio de
	// mesa, reenvío) y queda en la sesión; la pantalla solo recibe su número. Así no se puede mandar a cocina un pedido
	// que no está registrado, ni cambiar productos o cantidades desde el navegador.

	const SESION_COMANDAS = 'caja_comandas';

	/** Guarda la comanda y devuelve su número (null si no hay productos). */
	private function guardarComanda($lineas, $meta)
	{
		if (!is_array($lineas) || !$lineas) return null;
		$todas = $this->session->userdata(self::SESION_COMANDAS);
		$todas = is_array($todas) ? $todas : array();
		// Solo las recientes: las de más de 15 minutos o más allá de las últimas 30 se descartan
		$todas = array_filter($todas, function ($c) { return isset($c['t']) && $c['t'] > time() - 900; });
		$todas = array_slice($todas, -29, null, true);
		$id = bin2hex(random_bytes(8));
		// 19-11-2026: quién atiende (sale en la comanda); por defecto el usuario de la Caja
		if (!isset($meta['atiende'])) $meta['atiende'] = (string)$this->session->userdata('nombre_usuario');
		if (!isset($meta['caja'])) {
			$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
			$meta['caja'] = $caja ? (int)$caja->id_caja : 0;
		}
		$todas[$id] = array('t' => time(), 'lineas' => array_values($lineas)) + $meta;
		$this->session->set_userdata(self::SESION_COMANDAS, $todas);
		return $id;
	}

	/** La comanda guardada; $usar = true la quita (se imprime una sola vez). */
	private function comandaGuardada($id, $usar)
	{
		$todas = $this->session->userdata(self::SESION_COMANDAS);
		if (!is_array($todas) || !is_string($id) || !isset($todas[$id])) return null;
		$c = $todas[$id];
		if ($usar) {
			unset($todas[$id]);
			$this->session->set_userdata(self::SESION_COMANDAS, $todas);
		}
		return $c;
	}

	/** Precuenta de la mesa en ticket (impresora de la caja); ?descuento= muestra el descuento que se aplicará. */
	public function precuenta()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) redirect(base_url());
		// v1.78.2: el equipo de garzones la usa para imprimir la precuenta con el diseño de la página, como la Caja
		$garzon = $this->esGarzon();
		if (!$garzon && !$this->Mcaja->tienePermiso($this->idRol())) show_error('Tu rol no tiene acceso a la Caja', 403, 'Sin acceso');
		$sucursalGarzon = $garzon ? (int)$this->session->userdata('id_sucursal_trabajo') : 0;
		$this->soltarSesion();
		// Dividir cuenta: precuenta de una parte (sel = "id_detalle:cantidad,...", la de un comensal) o de la mesa con su
		// división en partes iguales (partes, parte = cuál se destaca, inicio = partes ya cobradas)
		$sel = array();
		foreach (explode(',', (string)$this->input->get('sel')) as $par) {
			if (count($sel) >= 300) break;
			$x = explode(':', $par);
			if (count($x) === 2 && (int)$x[0] > 0 && is_numeric($x[1]) && (float)$x[1] > 0) $sel[] = array('id_detalle' => (int)$x[0], 'cantidad' => (float)$x[1]);
		}
		try {
			$d = $this->Mcaja->precuentaMesa((int)$this->input->get('id_mesa'), $sel ?: null, (int)$this->input->get('partes'));
		} catch (Exception $e) {
			show_error($e->getMessage(), 409, 'Precuenta');
		}
		if (!$d) show_error('La mesa no tiene un pedido abierto', 404);
		if ($garzon) $d['empresa'] = $this->empresaSucursalGarzon(isset($d['empresa']) ? $d['empresa'] : null, $sucursalGarzon);
		$d['descuento'] = $garzon ? 0 : max(0, (int)$this->input->get('descuento'));   // el garzón no hace descuentos
		$d['papel'] = $this->papelTicket();
		$d['titulo'] = mb_substr(trim((string)$this->input->get('titulo')), 0, 60);
		$d['parte'] = max(0, (int)$this->input->get('parte'));
		$d['inicio'] = max(0, (int)$this->input->get('inicio'));
		$this->load->view('caja/precuenta.php', $d);
	}

	public function liberarMesa()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida(true);
			return $this->Mcaja->liberarMesa($this->idUsuario(), $this->idRol(), $this->cuerpoJson());
		}, true);
	}

	private function cuerpoJson()
	{
		$body = json_decode($this->input->raw_input_stream, true);
		if (!is_array($body)) throw new Exception('Datos inválidos', 400);
		return $body;
	}

	/**
	 * v1.27.0: insumos con stock igual o menor a su stock mínimo (aviso rojo arriba de la Caja). Solo lee y suelta la
	 * sesión al tiro: nunca hace esperar a un cobro ni a una impresión.
	 */
	public function stockBajo()
	{
		$this->ejecutar(function () {
			$this->soltarSesion();
			return array('insumos' => $this->Mcaja->stockBajo());
		});
	}

	public function ventas()
	{
		$this->ejecutar(function () {
			return array('ventas' => $this->Mcaja->ventasCaja($this->cajaRequerida()->id_caja));
		});
	}

	/** Opciones > Documentos: documentos tributarios (cod_sii > 10) de un día, para verlos y reimprimirlos. */
	public function documentosEmitidos()
	{
		$this->ejecutar(function () {
			$fecha = (string)$this->input->get('fecha');
			if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !checkdate((int)substr($fecha, 5, 2), (int)substr($fecha, 8, 2), (int)substr($fecha, 0, 4))) {
				$fecha = date('Y-m-d');
			}
			// v1.61.1: pendientes=1 → los que no tomaron folio, de cualquier día y caja
			$pend = (string)$this->input->get('pendientes') === '1';
			return array('fecha' => $fecha, 'pendientes' => $pend, 'documentos' => $this->Mcaja->documentosEmitidos($fecha, $pend));
		});
	}

	// ---------------- Ventas en espera y auditoría (10-11-2026, models/Mventasespera.php) ----------------

	/** Opciones > Ventas en espera: las que siguen sin resolver, de todas las cajas. disponible = false si falta la migración. */
	public function esperas()
	{
		$this->ejecutar(function () {
			$this->load->model('Mventasespera');
			if (!$this->Mventasespera->disponible()) return array('disponible' => false, 'esperas' => array());
			$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
			return array('disponible' => true, 'esperas' => $this->Mventasespera->pendientes($caja ? (int)$caja->id_caja : 0));
		});
	}

	/** Opciones > Poner en espera: guarda la venta directa con un nombre. */
	public function ponerEnEspera()
	{
		$this->ejecutar(function () {
			$this->load->model('Mventasespera');
			$caja = $this->cajaRequerida();
			$b = $this->cuerpoJson();
			$r = $this->Mventasespera->crear($caja, $this->idUsuario(), $b, 'manual');
			$this->totemEnEspera($caja, $b, $r);   // 05-12-2026: un pedido del tótem sigue siendo el mismo pedido
			return $r;
		}, true);
	}

	/** Saca una venta de la espera para cargarla en la venta (la pantalla exige que la venta actual esté vacía). */
	public function recuperarEspera()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$this->load->model('Mventasespera');
			$r = $this->Mventasespera->recuperar($this->cajaRequerida(), $this->idUsuario(), (int)($b['id'] ?? 0));
			// 05-12-2026: pedido del tótem (pago en caja): la pantalla pide justificación para quitar productos o anularlo
			try {
				$t = $this->totem_resto_db() ? $this->totem_resto->pedidoDeEspera($this->totemDb, (int)$r['id']) : null;
				if ($t) $r['totem'] = $t;
			} catch (Throwable $e) {
				log_message('error', 'Caja::recuperarEspera: pedido del tótem de la espera ' . (int)$r['id'] . ': ' . $e->getMessage());
			}
			return $r;
		}, true);
	}

	/** Anula una venta en espera con su justificación (y la clave de administrador si Configuraciones la pide para anular). */
	public function anularEspera()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$this->Mcaja->autorizarAnulacionEspera($this->idUsuario(), $this->idRol(), $b['autorizacion'] ?? null);
			$this->load->model('Mventasespera');
			return $this->Mventasespera->anular($caja, $this->idUsuario(), (int)($b['id'] ?? 0), $b['motivo'] ?? '');
		}, true);
	}

	/** v1.33.0: Ventas en espera > Anular todas (solo con la casilla de Configuraciones; la clave se pide una vez). */
	public function anularEsperasTodas()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			if (empty($this->Mcaja->opciones()['anular_todas_esperas'])) {
				throw new Exception('Anular todas las ventas en espera no está habilitado en Configuraciones.', 403);
			}
			$this->Mcaja->autorizarAnulacionEspera($this->idUsuario(), $this->idRol(), $b['autorizacion'] ?? null);
			$this->load->model('Mventasespera');
			return $this->Mventasespera->anularVarias($caja, $this->idUsuario(), $b['ids'] ?? array(), $b['motivo'] ?? '');
		}, true);
	}

	/**
	 * Salir de la Caja con una venta en curso: por el menú (confirmado por el cajero) o al recargar / cerrar la página
	 * (lo manda el navegador al salir). La venta directa pasa a espera y lo no enviado de una mesa queda como omitido.
	 * Acepta JSON o el campo "datos" (navegadores que solo pueden avisar con sendBeacon).
	 */
	public function registrarSalida()
	{
		$this->ejecutar(function () {
			$b = json_decode($this->input->raw_input_stream, true);
			if (!is_array($b)) $b = json_decode((string)$this->input->post('datos'), true);
			if (!is_array($b)) throw new Exception('Datos inválidos', 400);
			// Lo que se mandó al cerrar la página debe ser de esta misma empresa (pudo cambiarse en otra pestaña)
			$huella = md5($this->session->userdata('nombre_conexion') . '|' . $this->session->userdata('db_server') . '|' . $this->session->userdata('bd_name'));
			if (!isset($b['empresa']) || !is_string($b['empresa']) || !hash_equals($huella, $b['empresa'])) {
				throw new Exception('La venta pendiente es de otra empresa', 409);
			}
			$this->load->model('Mventasespera');
			$caja = $this->cajaRequerida();
			$r = $this->Mventasespera->salida($caja, $this->idUsuario(), $b);
			if (!empty($b['espera']) && is_array($b['espera']) && !empty($r['espera'])) $this->totemEnEspera($caja, $b['espera'], $r['espera']);
			return $r;
		}, true);
	}

	// ---------------- Pedido del tótem cargado en la venta: auditoría (05-12-2026, pedido de Carlos) ----------------
	// Quitar o bajar productos del pedido pide justificación (totemQuitar) y vaciar la venta lo anula con justificación
	// (totemAnular, con la clave de administrador si Configuraciones la pide para anular ventas en espera). Si vuelve a
	// quedar en espera o se cobra, se enlaza (totemEnEspera, totemCobrado). Consultas > Auditoría del tótem.

	private $totemDb = null;

	/** Carga Totem_resto y la base de la empresa; false si la base no tiene el tótem. */
	private function totem_resto_db()
	{
		$this->load->helper('tenant');
		$this->load->library('Totem_resto');
		if ($this->totemDb === null) $this->totemDb = get_tenant_db($this);
		return $this->totem_resto->disponible($this->totemDb);
	}

	/** El pedido del tótem cargado en la venta de esta caja (su espera «recuperada» por esta caja y sin cobrar). */
	private function pedidoTotemCargado($caja, $uuid)
	{
		$p = $this->totem_resto_db() ? $this->totem_resto->pedidoCargado($this->totemDb, $uuid) : null;
		if (!$p) throw new Exception('Pedido del tótem no encontrado', 404);
		if ($p['id_venta'] || $p['espera'] !== 'recuperada' || $p['id_caja_cierre'] !== (int)$caja->id_caja) {
			throw new Exception('Este pedido del tótem ya no está cargado en esta caja: se cobró, se anuló o lo tiene otra caja.', 409);
		}
		return $p;
	}

	private function motivoTotem($m)
	{
		$m = trim(preg_replace('/\s+/u', ' ', (string)$m));
		if (mb_strlen($m) < 5) throw new Exception('Escribe la justificación (al menos 5 caracteres).', 400);
		return mb_substr($m, 0, 250);
	}

	/** Quitar o bajar un producto del pedido del tótem: queda con su justificación en la auditoría. */
	public function totemQuitar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$p = $this->pedidoTotemCargado($caja, $b['uuid'] ?? '');
			$motivo = $this->motivoTotem($b['motivo'] ?? '');
			$quitado = round((float)($b['quitado'] ?? 0), 3);
			if ($quitado <= 0) throw new Exception('Nada que quitar', 400);
			$this->load->model('Mventasespera');
			$this->Mventasespera->eventoTotem($caja, $this->idUsuario(), 'totem_linea_quitada', array(
				'id_venta_espera' => $p['id_venta_espera'], 'monto' => max(0, (int)round((float)($b['monto'] ?? 0))), 'unidades' => $quitado, 'motivo' => $motivo,
				'detalle' => array('totem' => array('uuid' => $p['uuid'], 'numero' => $p['numero']), 'id_producto' => (int)($b['id_producto'] ?? 0),
					'nombre' => mb_substr(trim((string)($b['nombre'] ?? '')), 0, 120), 'quitado' => $quitado,
					'quedan' => max(0, round((float)($b['quedan'] ?? 0), 3))),
			));
			return array('ok' => true);
		}, true);
	}

	/** Anular el pedido del tótem cargado en la venta (el cliente se arrepintió en la caja), con su justificación. */
	public function totemAnular()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$caja = $this->cajaRequerida();
			$p = $this->pedidoTotemCargado($caja, $b['uuid'] ?? '');
			$motivo = $this->motivoTotem($b['motivo'] ?? '');
			$this->Mcaja->autorizarAnulacionEspera($this->idUsuario(), $this->idRol(), $b['autorizacion'] ?? null);
			$this->load->model('Mventasespera');
			return $this->Mventasespera->anularRecuperada($caja, $this->idUsuario(), $p['id_venta_espera'], $motivo,
				array('uuid' => $p['uuid'], 'numero' => $p['numero'], 'totem' => $p['totem']));
		}, true);
	}

	/** El pedido del tótem cargado en la venta volvió a quedar en espera: la nueva espera es la del mismo pedido. Nunca falla. */
	private function totemEnEspera($caja, $p, $nueva)
	{
		$uuid = isset($p['totem']['uuid']) && is_string($p['totem']['uuid']) ? $p['totem']['uuid'] : '';
		if ($uuid === '' || empty($nueva['id'])) return;
		try {
			if (!$this->totem_resto_db()) return;
			$t = $this->totem_resto->pedidoCargado($this->totemDb, $uuid);
			if (!$t || $t['id_venta'] || $t['espera'] !== 'recuperada' || $t['id_venta_espera'] === (int)$nueva['id']) return;
			$this->totem_resto->enlazarEspera($this->totemDb, $uuid, (int)$nueva['id']);
			$this->load->model('Mventasespera');
			$this->Mventasespera->eventoTotem($caja, $this->idUsuario(), 'totem_en_espera', array('id_venta_espera' => (int)$nueva['id'],
				'detalle' => array('totem' => array('uuid' => $uuid, 'numero' => $t['numero']), 'anterior' => $t['id_venta_espera'],
					'nombre' => (string)($nueva['nombre'] ?? ''))));
		} catch (Throwable $e) {
			log_message('error', 'Caja: pedido del tótem ' . $uuid . ' vuelto a la espera ' . (int)$nueva['id'] . ': ' . $e->getMessage());
		}
	}

	/** Se cobró el pedido del tótem: se enlaza la venta y queda lo pedido contra lo cobrado. Nunca falla (la venta ya está). */
	private function totemCobrado($caja, $uuid, $r, $body)
	{
		try {
			if (!$this->totem_resto_db()) return;
			$p = $this->totem_resto->pedidoCargado($this->totemDb, $uuid);
			if (!$p || $p['id_venta'] || $p['espera'] !== 'recuperada') return;
			$this->totem_resto->marcarCobrado($this->totemDb, $uuid, (int)$r['id_venta']);
			$cant = array();
			foreach ((array)($body['detalle'] ?? array()) as $l) {
				$id = (int)($l['id_producto'] ?? 0);
				if ($id > 0) $cant[(string)$id] = ($cant[(string)$id] ?? 0) + (float)($l['cantidad'] ?? 0);
			}
			$this->load->model('Mventasespera');
			$this->Mventasespera->eventoTotem($caja, $this->idUsuario(), 'totem_cobrado', array('id_venta_espera' => $p['id_venta_espera'],
				'monto' => (int)$r['total'], 'detalle' => array('totem' => array('uuid' => $uuid, 'numero' => $p['numero']), 'id_venta' => (int)$r['id_venta'],
					'folio' => (int)($r['folio'] ?? 0), 'pedido' => (int)$p['total'], 'cobrado' => (int)$r['total'], 'cantidades' => $cant,
					'descuento' => (float)($body['descuento'] ?? 0))));
		} catch (Throwable $e) {
			log_message('error', 'Caja::vender: venta ' . (int)($r['id_venta'] ?? 0) . ' del pedido del tótem ' . $uuid . ' sin enlazar: ' . $e->getMessage());
		}
	}

	/** Eventos de auditoría que informa la pantalla: venta vaciada y productos de mesa no enviados que se descartan. */
	public function auditar()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			// v1.77.0: el garzón no tiene caja: lo que deja sin enviar queda en el registro del sistema, no en la auditoría de caja
			if ($this->esGarzon()) {
				log_message('info', 'Garzón ' . $this->session->userdata('nombre_usuario') . ': ' . (string)($b['evento'] ?? '') . ' en la mesa '
					. (int)($b['id_mesa'] ?? 0) . ' (productos sin enviar descartados)');
				return array('ok' => true);
			}
			$this->load->model('Mventasespera');
			return $this->Mventasespera->eventoPantalla($this->cajaRequerida(), $this->idUsuario(), (string)($b['evento'] ?? ''), $b);
		}, true);
	}

	public function anular()
	{
		$this->ejecutar(function () {
			$a = $this->Mcaja->anularVenta($this->cajaRequerida(), $this->idUsuario(), $this->idRol(),
				(int)$this->input->post('id_venta'), $this->input->post('motivo'), $this->input->post('autorizacion'));
			$cfg = $a['config'];
			unset($a['config']);
			$res = array('ok' => true);
			// Configuraciones > Imprimir comprobantes de anulación
			if ($cfg['imprimir_anulacion']) {
				$this->load->library('Ticket_impresion');
				$res['impresion'] = $this->enviarAImpresora($this->Mcaja->destinoCaja(), $this->ticket_impresion->anulacion($a, $this->papelTicket()));
			}
			// Configuraciones > Informes por correo > Informar anulaciones
			if ($cfg['correo_anulaciones']) {
				$m = '$' . number_format($a['total'], 0, ',', '.');
				$e = function ($t) { return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8'); };
				$html = '<h3>Venta anulada</h3><table cellpadding="4">'
					. '<tr><td><b>Documento</b></td><td>' . $e($a['documento']) . ' N° ' . (int)$a['folio'] . '</td></tr>'
					. '<tr><td><b>Monto</b></td><td>' . $m . '</td></tr>'
					. '<tr><td><b>Fecha</b></td><td>' . $e($a['fecha']) . '</td></tr>'
					. '<tr><td><b>Anulada por</b></td><td>' . $e($a['usuario']) . '</td></tr>'
					. '<tr><td><b>Caja</b></td><td>N° ' . (int)$a['id_caja'] . '</td></tr>'
					. '<tr><td><b>Motivo</b></td><td>' . $e($a['motivo']) . '</td></tr></table>';
				list($ok, $detalle) = $this->correo('Anulación: ' . $a['documento'] . ' N° ' . (int)$a['folio'] . ' (' . $m . ')', $html);
				$res['correo'] = array('ok' => $ok, 'detalle' => $detalle);
			}
			return $res;
		}, true);
	}

	// ---------------- Créditos de clientes ----------------

	/** Clientes con deuda de crédito (pestaña Créditos). */
	public function clientesConDeuda()
	{
		$this->ejecutar(function () {
			return array('clientes' => $this->Mcaja->clientesConDeuda());
		});
	}

	/** Ventas a crédito pendientes del cliente, con su detalle, y sus últimos pagos. */
	public function creditosCliente()
	{
		$this->ejecutar(function () {
			return $this->Mcaja->creditosCliente((int)$this->input->get_post('id_cliente'));
		});
	}

	/** Registra el pago de las ventas elegidas e imprime el comprobante en la impresora de la caja. */
	public function pagarCredito()
	{
		$this->ejecutar(function () {
			$c = $this->Mcaja->registrarPagoCredito($this->cajaRequerida(), $this->idUsuario(), array(
				'id_cliente' => $this->input->post('id_cliente'),
				'id_fpago' => $this->input->post('id_fpago'),
				'ids' => (array)$this->input->post('ids'),
				'paga_con' => (int)$this->input->post('paga_con'),
				'observacion' => $this->input->post('observacion'),
			));
			$this->load->library('Ticket_impresion');
			$imp = $this->enviarAImpresora($this->Mcaja->destinoCaja(), $this->ticket_impresion->pagoCredito($c, $this->papelTicket()));
			unset($c['empresa']);
			return array('ok' => true, 'pago' => $c, 'impresion' => $imp);
		}, true);
	}

	/**
	 * v1.67.0: anula un pago de crédito (la deuda vuelve al cliente y, si fue en efectivo, el dinero sale de la caja).
	 * Pide motivo y la clave de administrador como anular una venta. Con "Imprimir comprobantes de anulación" sale el
	 * comprobante del pago marcado ANULADO.
	 */
	public function anularPagoCredito()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			$c = $this->Mcaja->anularPagoCredito($this->idUsuario(), $this->idRol(), (int)$this->input->post('id_pago'),
				$this->input->post('motivo'), $this->input->post('autorizacion'));
			$cfg = $c['config'];
			unset($c['config']);
			$res = array('ok' => true);
			if (!empty($cfg['imprimir_anulacion'])) {
				$this->load->library('Ticket_impresion');
				$res['impresion'] = $this->enviarAImpresora($this->Mcaja->destinoCaja(), $this->ticket_impresion->pagoCredito($c, $this->papelTicket()));
			}
			unset($c['empresa']);
			$res['pago'] = $c;
			return $res;
		}, true);
	}

	/** Reimprime el comprobante de un pago de crédito. */
	public function reimprimirPagoCredito()
	{
		$this->ejecutar(function () {
			$c = $this->Mcaja->comprobantePagoCredito((int)$this->input->post('id_pago'));
			$this->load->library('Ticket_impresion');
			return $this->enviarAImpresora($this->Mcaja->destinoCaja(), $this->ticket_impresion->pagoCredito($c, $this->papelTicket()));
		}, true);
	}

	/** Abre la gaveta de dinero (pulso a la impresora de la caja). Puede pedir clave de administrador (Configuraciones). */
	public function abrirGaveta()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			$this->Mcaja->autorizarGaveta($this->idUsuario(), $this->idRol(), $this->input->post('autorizacion'));
			// 19-11-2026: con la impresión en el equipo de la caja (agente local), el servidor no llega a la impresora (en
			// Linux daba "El servidor no es Windows"): aquí solo se autoriza y se anota, y la pantalla la abre por el agente.
			if ($this->input->post('local')) {
				$destino = $this->Mcaja->destinoCaja();
				if (!$destino) throw new Exception('No hay impresora de la caja: elígela en Configuraciones (la gaveta va conectada a ella)', 409);
				$this->load->model('Mventasespera');
				$this->Mventasespera->gaveta($caja, $this->idUsuario());
				return array('ok' => true, 'local' => true, 'destino' => $destino);
			}
			$this->load->library('Ticket_impresion');
			$r = $this->enviarAImpresora($this->Mcaja->destinoCaja(), Ticket_impresion::gaveta());
			if (!$r['ok']) throw new Exception('No se pudo abrir la gaveta: ' . $r['detalle'], 409);
			// Auditoría de caja: gaveta abierta sin venta (si falla, no afecta la apertura)
			$this->load->model('Mventasespera');
			$this->Mventasespera->gaveta($caja, $this->idUsuario());
			return $r;
		}, true);
	}

	/**
	 * v1.24.18: abre la gaveta después de cobrar (en efectivo, o con cualquier pago si la opción del POS está apagada).
	 * Lo pide la pantalla con el número de la venta recién registrada; el servidor decide (Mcaja::gavetaConVenta). Sin clave
	 * de administrador y sin anotarse como "gaveta abierta sin venta" (hay venta).
	 */
	public function gavetaVenta()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			if (!$this->Mcaja->gavetaConVenta($caja->id_caja, (int)$this->input->post('id_venta'))) return array('abrir' => false);
			$destino = $this->Mcaja->destinoCaja();
			if (!$destino) return array('abrir' => false, 'detalle' => 'No hay impresora de la caja en Configuraciones (la gaveta va conectada a ella)');
			if (!empty($destino['sin_impresion'])) return array('abrir' => false, 'detalle' => 'La impresora de la caja es "sin impresión"');
			if ($this->input->post('local')) return array('abrir' => true, 'local' => true, 'destino' => $destino);
			$this->load->library('Ticket_impresion');
			$r = $this->enviarAImpresora($destino, Ticket_impresion::gaveta());
			return array('abrir' => true, 'ok' => $r['ok'], 'detalle' => $r['detalle']);
		}, true);
	}

	/** Cierre de caja / informe X a la impresora del cierre (Configuraciones > Impresora para cierre de caja). */
	public function imprimirCierre()
	{
		$this->ejecutar(function () {
			$this->validarCajaPropia((int)$this->input->post('id_caja'), false);
			$datos = $this->Mcaja->datosCierre((int)$this->input->post('id_caja'));
			if (!$datos) throw new Exception('La caja no existe', 404);
			$this->load->library('Ticket_impresion');
			// v1.69.1: por el agente del equipo (local=1) el texto va a 40 columnas (28 en 58 mm), como lo convierte Escpos_operaciones
			$ancho = $this->input->post('local') ? ($this->papelTicket() == 58 ? 28 : 40) : null;
			return $this->enviarAImpresora($this->Mcaja->destinoCierre(), $this->ticket_impresion->cierre($datos, $this->papelTicket(), $ancho));
		}, true);
	}

	/**
	 * Manda bytes ESC/POS a un destino de impresión: por el agente de impresión si está activo, si no directo desde el
	 * servidor. Devuelve {ok, navegador, detalle}; navegador = true si hay que imprimir desde la pantalla.
	 */
	private function enviarAImpresora($destino, $bytes)
	{
		if (!$destino) return array('ok' => false, 'navegador' => true, 'detalle' => 'No hay impresora de caja en Configuraciones');
		// v1.23.2: destino "sin impresión" (casilla, o nombre / ruta de Windows "SIN IMPRESION"): no se imprime y no es error
		if (!empty($destino['sin_impresion'])) return array('ok' => true, 'sin_impresion' => true, 'navegador' => false, 'detalle' => 'destino sin impresión');
		// 19-11-2026 (auditoría): con la impresión en el equipo de la caja (la pantalla manda local=1) el servidor no imprime:
		// devuelve las operaciones y la pantalla las manda al agente local (cierre, informe X, anulación, pago de crédito)
		if ($this->input->post('local')) {
			$this->load->library('Escpos_operaciones');
			return array('ok' => false, 'local' => true, 'navegador' => false, 'detalle' => '',
				'destino' => array('nombre' => $destino['nombre'], 'ip' => $destino['ip'], 'puerto' => $destino['puerto'], 'ruta_windows' => $destino['ruta_windows'], 'sin_impresion' => !empty($destino['sin_impresion'])),
				'operaciones' => Escpos_operaciones::convertir($bytes, $this->papelTicket() == 58 ? 28 : 40));
		}
		$this->load->library('Comanda_impresion');
		$this->load->model('Mcola_impresion');
		$this->Mcola_impresion->conectar(null, false);
		if ($this->Mcola_impresion->hayAgenteActivo()) {
			$ipOk = Comanda_impresion::ipPermitida(trim((string)$destino['ip']), $destino['puerto']);
			$this->Mcola_impresion->encolar($destino['nombre'], Mcola_impresion::nombreImpresora($destino['ruta_windows']),
				$ipOk ? trim((string)$destino['ip']) : '', $ipOk ? (int)$destino['puerto'] : 0, $bytes);
			return array('ok' => true, 'navegador' => false, 'detalle' => 'en cola para el agente (' . $destino['nombre'] . ')');
		}
		list($ok, $detalle) = $this->comanda_impresion->enviar($destino, $bytes);
		return array('ok' => $ok, 'navegador' => !$ok, 'detalle' => $detalle);
	}

	/** Correo a los destinatarios de Configuraciones > Informes por correo. Devuelve [ok, detalle]. */
	private function correo($asunto, $html)
	{
		$this->load->helper('tenant');
		$this->load->library('Correo_resto');
		return $this->correo_resto->enviar($this, get_tenant_db($this), $asunto, $html);
	}

	/** Reintenta emitir ante el SII un documento electrónico pendiente. */
	public function reenviarDte()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->reenviarDte((int)$this->input->post('id_venta'));
		}, true);
	}

	/** v1.107.0: da un número interno nuevo a un documento pendiente rechazado por número repetido y lo reenvía. */
	public function renumerarDte()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->renumerarYReenviarDte((int)$this->input->post('id_venta'));
		}, true);
	}

	/**
	 * v1.109.0: Opciones > Pendientes SII > "Anular envío": la boleta o factura que no tomó folio pasa a comprobante interno
	 * (no va al SII). Pide la autorización de anular venta (403 {autorizacion: true} si falta).
	 */
	public function anularEnvioDte()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->anularEnvioDte($this->idUsuario(), $this->idRol(), (int)$this->input->post('id_venta'),
				$this->input->post('motivo'), $this->input->post('autorizacion'));
		}, true);
	}

	/** v1.109.1: Opciones > Reimprimir: documentos de esta caja (anteriores=1: también de cajas anteriores; buscar: folio, documento o cliente). */
	public function documentosReimprimir()
	{
		$this->ejecutar(function () {
			$anteriores = (string)$this->input->get('anteriores') === '1';
			return array('anteriores' => $anteriores, 'documentos' => $this->Mcaja->documentosParaReimprimir($this->cajaRequerida()->id_caja,
				$anteriores, mb_substr((string)$this->input->get('buscar'), 0, 60)));
		});
	}

	/** v1.109.0: Opciones > Anular: documentos de esta caja (anteriores=1: también de cajas anteriores; buscar: folio, documento o cliente). */
	public function documentosAnular()
	{
		$this->ejecutar(function () {
			$anteriores = (string)$this->input->get('anteriores') === '1';
			return array('anteriores' => $anteriores, 'documentos' => $this->Mcaja->documentosParaAnular($this->cajaRequerida()->id_caja,
				$anteriores, mb_substr((string)$this->input->get('buscar'), 0, 60)));
		});
	}

	/** v1.61.0: documentos de la caja abierta que no tomaron folio (para "Reenviar pendientes" y el aviso del cierre). */
	public function dtePendientes()
	{
		$this->ejecutar(function () {
			return array('pendientes' => $this->Mcaja->dtePendientesCaja($this->cajaRequerida()->id_caja));
		});
	}

	/** v1.61.1: cuántos documentos no tomaron folio (en esta caja y en total), para los indicadores de Opciones. */
	public function dteResumen()
	{
		$this->ejecutar(function () {
			$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
			return $this->Mcaja->dteResumen($caja ? (int)$caja->id_caja : 0);
		});
	}

	/** v1.61.0: lo que respondió el proveedor en cada intento de emisión de una venta (Ventas > "Ver envíos"). */
	public function enviosDte()
	{
		$this->ejecutar(function () {
			return $this->Mcaja->enviosDte((int)$this->input->get('id_venta'));
		});
	}

	/** Venta a devolver: por id_venta o por documento + folio (de cualquier caja). */
	public function devolucionVenta()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return $this->Mcaja->ventaParaDevolucion((int)$this->input->get('id_venta'),
				(int)$this->input->get('id_tdocumento'), (int)$this->input->get('folio'));
		});
	}

	public function devolver()
	{
		$this->ejecutar(function () {
			$body = json_decode($this->input->raw_input_stream, true);
			if (!is_array($body)) throw new Exception('Datos de devolución inválidos', 400);
			return $this->Mcaja->registrarDevolucion($this->cajaRequerida(), $this->idUsuario(), $this->idRol(), $body);
		}, true);
	}

	public function movimientos()
	{
		$this->ejecutar(function () {
			return array('movimientos' => $this->Mcaja->movimientosCaja($this->cajaRequerida()->id_caja));
		});
	}

	public function movimiento()
	{
		$this->ejecutar(function () {
			$this->Mcaja->registrarMovimiento($this->cajaRequerida(), $this->input->post('tipo'),
				$this->input->post('monto'), $this->input->post('observacion'), !$this->esGerencia());
			return array('ok' => true);
		}, true);
	}

	public function cerrar()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			// v1.86.0 (pedido del usuario): ya no se exige cobrar o anular las mesas antes de cerrar; pasan al turno siguiente
			// v1.61.0: con Configuraciones > Cierre de caja > "No cerrar con documentos pendientes de envío al SII"
			$dte = $this->Mcaja->dteQueImpidenCierre($caja->id_caja);
			if ($dte) {
				$nombres = array_map(function ($d) { return $d['documento'] . ' de las ' . $d['hora']; }, $dte);
				throw new Exception('No se puede cerrar la caja con documentos pendientes de envío al SII (' . implode(', ', array_slice($nombres, 0, 8))
					. (count($nombres) > 8 ? ' y ' . (count($nombres) - 8) . ' más' : '') . '). Reenvíalos desde Ventas y vuelve a cerrar.', 409);
			}
			// Las ventas en espera pendientes también deben resolverse antes del cierre.
			$this->load->model('Mventasespera');
			$pendientes = $this->Mventasespera->bloqueanCierre($caja->id_caja);
			if ($pendientes) {
				throw new Exception('No se puede cerrar la caja con ventas en espera pendientes ('
					. implode(', ', array_map(function ($e) { return $e->nombre; }, $pendientes))
					. '). Cárgalas y cóbralas, o anúlalas en Opciones > Ventas en espera.', 409);
			}
			$declarado = array();
			foreach ((array)$this->input->post('declarado') as $idFpago => $monto) {
				$declarado[(int)$idFpago] = (int)$monto;
			}
			$fondoSiguiente = $this->input->post('fondo_siguiente');
			// Inventario de insumos marcados "al cierre de turno": {"idInsumo:idBodega": cantidad contada}
			$r = $this->Mcaja->cerrarCaja($caja, $this->idUsuario(),
				(int)$this->input->post('efectivo_contado'),
				(int)$fondoSiguiente, $declarado,
				(array)$this->input->post('inventario'));
			// Configuraciones > Informes por correo > Enviar cierre de caja por correo
			$cfg = $this->Mcaja->opciones();
			if ($cfg['correo_cierre']) {
				$datos = $this->Mcaja->datosCierre($r['id_caja']);
				$datos['papel'] = 80;
				$datos['correo'] = true;
				$html = $this->load->view('caja/cierre_ticket.php', $datos, true);
				list($ok, $detalle) = $this->correo('Cierre de caja N° ' . $r['id_caja'] . ' - ' . date('d/m/Y H:i'), $html);
				$r['correo'] = array('ok' => $ok, 'detalle' => $detalle);
			}
			return $r;
		}, true);
	}

	/** Insumos con inventario al cierre de turno y su stock actual (para el cuadro previo al cierre). */
	public function inventarioCierre()
	{
		$this->ejecutar(function () {
			$this->cajaRequerida();
			return array('insumos' => $this->Mcaja->insumosInventarioCierre());
		});
	}

	/**
	 * v1.122.0 (pedido del usuario): Opciones > Mercadería. El cajero ingresa la mercadería que llega y el stock sube.
	 * Se apaga en Configuraciones > Inventario (configuracion.caja_ingreso_mercaderia_web, migración 20261227100000).
	 */
	private function ingresoMercaderiaActivo()
	{
		if (empty($this->Mcaja->opciones()['ingreso_mercaderia'])) {
			throw new Exception('El ingreso de mercadería está apagado en Configuraciones > Inventario', 403);
		}
	}

	/** Bodegas, insumos con su stock en la bodega elegida e ingresos de este turno. GET id_bodega (0 = la de la caja). */
	public function ingresoMercaderia()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			$this->ingresoMercaderiaActivo();
			$this->load->model('Mingreso_mercaderia');
			return $this->Mingreso_mercaderia->datos($caja, (int)$this->input->get('id_bodega'), $this->Mcaja->opciones());
		});
	}

	/** Graba el ingreso: POST id_bodega, nota, lineas (JSON [{id_insumo, cantidad}]). Devuelve {ok, id, lineas}. */
	public function grabarIngresoMercaderia()
	{
		$this->ejecutar(function () {
			$caja = $this->cajaRequerida();
			$this->ingresoMercaderiaActivo();
			$this->load->model('Mingreso_mercaderia');
			$lineas = json_decode((string)$this->input->post('lineas'), true);
			$r = $this->Mingreso_mercaderia->grabar($caja, $this->idUsuario(), (int)$this->input->post('id_bodega'),
				(string)$this->input->post('nota'), $lineas);
			return array('ok' => true) + $r;
		}, true);
	}

	/** Caja abierta del cajero para ver un comprobante de ingreso: 0 = gerencia (ve todos). */
	private function cajaComprobanteIngreso()
	{
		if ($this->esGerencia()) return 0;
		$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
		if (!$caja) throw new Exception('No tienes una caja abierta', 409);
		return (int)$caja->id_caja;
	}

	/**
	 * v1.123.0 (pedido del usuario: "al presionar un ingreso, que se pueda ver el detalle en un modal encima"): el ingreso
	 * con sus insumos (stock antes, llegó, quedó), los mismos datos del comprobante. GET id. Solo los de la caja abierta
	 * (gerencia: cualquiera).
	 */
	public function detalleIngresoMercaderia()
	{
		$this->ejecutar(function () {
			$this->load->model('Mingreso_mercaderia');
			$c = $this->Mingreso_mercaderia->comprobante((int)$this->input->get('id'), $this->cajaComprobanteIngreso());
			if (!$c) throw new Exception('El ingreso no existe o es de otra caja', 404);
			unset($c['empresa']);
			return array('ingreso' => $c);
		});
	}

	/** Comprobante del ingreso a la impresora de la caja (por el agente o el servidor). POST id, local. */
	public function imprimirIngresoMercaderia()
	{
		$this->ejecutar(function () {
			$this->load->model('Mingreso_mercaderia');
			$c = $this->Mingreso_mercaderia->comprobante((int)$this->input->post('id'), $this->cajaComprobanteIngreso());
			if (!$c) throw new Exception('El ingreso no existe o es de otra caja', 404);
			$this->load->library('Ticket_impresion');
			$ancho = $this->input->post('local') ? ($this->papelTicket() == 58 ? 28 : 40) : null;
			return $this->enviarAImpresora($this->Mcaja->destinoCaja(), $this->ticket_impresion->ingresoMercaderia($c, $this->papelTicket(), $ancho));
		}, true);
	}

	/** Comprobante del ingreso en ticket 80mm o 58mm, para imprimir desde el navegador (?imprimir=1 abre la impresión). */
	public function ingresoMercaderiaTicket($id = 0)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$c = null;
		$this->accesoVista(function () use ($id, &$c) {
			$this->load->model('Mingreso_mercaderia');
			$c = $this->Mingreso_mercaderia->comprobante((int)$id, $this->cajaComprobanteIngreso());
		});
		if (!$c) show_404();
		$c['papel'] = $this->papelTicket();
		$this->load->view('caja/ingreso_mercaderia_ticket.php', $c);
	}

	/** Ancho del papel de la impresora de esta caja (POS80 / POS58); lo elige cada computador. */
	private function papelTicket()
	{
		$papel = $this->input->get('papel') ?: $this->input->cookie('caja_papel');
		// Si este computador no eligió el papel, el de Configuraciones > Impresión de documentos > Formato (58 u 80)
		if (!$papel) $papel = $this->Mcaja->opciones()['formato_papel'];
		return (int)$papel === 58 ? 58 : 80;
	}

	/** Ticket 80mm o 58mm listo para imprimir. */
	public function ticket($idVenta = 0)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->accesoVista(function () use ($idVenta) { $this->validarVentaPropia((int)$idVenta); });
		$this->soltarSesion();
		$doc = $this->Mcaja->documento((int)$idVenta);
		if (!$doc) show_404();
		$this->load->model('Mdte');
		$doc['timbre'] = $doc['emitido'] ? $this->Mdte->timbre($doc['ted']) : null;
		$doc['papel'] = $this->papelTicket();
		$this->load->view('caja/ticket.php', $doc);
	}

	/**
	 * Líneas de la comanda enviadas por la Caja (campo "datos", JSON), ya saneadas.
	 * $porProducto = true (impresión local): también en venta directa cada producto va a SU destino de impresión.
	 */
	private function datosComanda($usar, $porProducto = false, $id = null)
	{
		if ($id === null) $id = $this->input->post('comanda_id');
		if ($id === null) $id = $this->input->get('comanda_id');
		$datos = $this->comandaGuardada((string)$id, $usar);
		if (!is_array($datos) || empty($datos['lineas']) || !is_array($datos['lineas'])) return null;
		// Sin caracteres de control: la nota la escribe el garzón y un ESC podría mandar comandos a la impresora (abrir cajón, cortar)
		$texto = function ($v, $max) { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max); };
		$lineas = array();
		foreach ($datos['lineas'] as $l) {
			if (!is_array($l) || empty($l['id_producto'])) continue;
			$agregados = array();
			foreach ((isset($l['agregados']) && is_array($l['agregados'])) ? $l['agregados'] : array() as $a) {
				$a = $texto($a, 80);
				if ($a !== '') $agregados[] = $a;
			}
			$linea = array(
				'id_producto' => (int)$l['id_producto'],
				'nombre' => $texto(isset($l['nombre']) ? $l['nombre'] : '', 120),
				'cantidad' => max(0, (float)(isset($l['cantidad']) ? $l['cantidad'] : 0)),
				'agregados' => $agregados,
				'nota' => $texto(isset($l['nota']) ? $l['nota'] : '', 200),
			);
			// v1.69.2: producto de una promo normal (se junta bajo el nombre de la promo, ver juntarPromos)
			if (!empty($l['promo']) && !empty($l['promo_grupo'])) {
				$linea['promo'] = $texto($l['promo'], 120);
				$linea['promo_grupo'] = $texto($l['promo_grupo'], 40);
				$linea['promo_cantidad'] = max(0, (float)(isset($l['promo_cantidad']) ? $l['promo_cantidad'] : 0));
				$linea['promo_nota'] = $texto(isset($l['promo_nota']) ? $l['promo_nota'] : '', 200);
			}
			$lineas[] = $linea;
		}
		// Agrupa por destino de impresión; los productos sin destino (o "sin impresión") no salen en ninguna comanda
		$destinos = $this->Mcaja->destinosComanda(array_column($lineas, 'id_producto'));
		// 17-11-2026 (pedido del usuario): depende de Configuraciones > Modo de la caja.
		// - Solo venta directa: hay una sola impresora, la de la caja; la comanda sale completa ahí, después de la boleta
		//   (la misma impresora de la boleta: destinoCierre, que si no hay elegida es la de la caja).
		// - Mesas o ambos: hay más impresoras; la comanda de la venta directa va al destino de impresión de cada producto,
		//   igual que la de las mesas.
		// $porProducto ya no se usa: antes el agente local siempre separaba por producto y el envío por servidor nunca.
		$caja = null;
		if (!empty($datos['directa']) && empty($datos['id_mesa']) && $this->Mcaja->modoCaja() === 'directa') {
			$caja = $this->Mcaja->destinoCierre();
		}
		$grupos = array();
		$agregar = function ($d, $l) use (&$grupos) {
			if (!isset($grupos[$d['id']])) $grupos[$d['id']] = array('nombre' => $d['nombre'], 'destino' => $d, 'lineas' => array());
			$grupos[$d['id']]['lineas'][] = $l;
		};
		// v1.30.0 (pedido del usuario): un producto puede salir en DOS comandas (ej. arroz con carne: el arroz en la cocina y
		// la carne en la parrilla) y un agregado puede salir en SU destino (ej. la salsa en la barra). Solo los productos y
		// agregados marcados (Carta); los demás salen como siempre. Con una sola impresora (modo venta directa) no se separa.
		$rutas = $caja ? array('segundo' => array(), 'agregados' => array()) : $this->Mcaja->rutasComanda(array_column($lineas, 'id_producto'));
		foreach ($lineas as $l) {
			$pid = $l['id_producto'];
			$principal = isset($destinos[$pid]) ? ($caja ? $caja : $destinos[$pid]) : null;
			$segundo = isset($rutas['segundo'][$pid]) ? $rutas['segundo'][$pid] : null;
			if ($segundo && $principal && $segundo['id'] === $principal['id']) $segundo = null;
			// Cada destino recibe las indicaciones de los agregados que prepara.
			// Los agregados preparados en otro lado se omiten de la hoja del producto.
			$propios = array();
			$rutasAgregados = array();
			foreach ($l['agregados'] as $a) {
				$k = Mcaja::nombreAgregadoComanda($a);
				$r = isset($rutas['agregados'][$pid][$k]) ? $rutas['agregados'][$pid][$k] : null;
				$rutasAgregados[] = array('texto' => $a, 'ruta' => $r);
				if ($r && (!$principal || $r['destino']['id'] !== $principal['id'])
					&& (!$segundo || $r['destino']['id'] !== $segundo['id'])) $propios[] = array($a, $r);
			}
			foreach (array_filter(array($principal, $segundo)) as $d) {
				$base = $l;
				$base['agregados'] = array();
				foreach ($rutasAgregados as $a) {
					$r = $a['ruta'];
					if (!$r || $r['destino']['id'] === $d['id']) $base['agregados'][] = $a['texto'];
				}
				$agregar($d, $base);
			}
			foreach ($propios as $p) {
				$agregar($p[1]['destino'], array('id_producto' => $p[1]['id_producto'], 'nombre' => $p[0], 'cantidad' => $l['cantidad'],
					'agregados' => array(), 'nota' => ''));
			}
		}
		foreach ($grupos as $k => $g) $grupos[$k]['lineas'] = self::juntarPromos($g['lineas']);
		$idVenta = isset($datos['id_venta']) ? (int)$datos['id_venta'] : 0;
		$doc = $idVenta ? $this->Mcaja->documento($idVenta) : null;
		// Quien retira (venta directa): de la venta; si la base aún no tiene la columna, el de la comanda guardada
		if ($doc && empty($doc['venta']->nombre_retira) && !empty($datos['retira'])) $doc['venta']->nombre_retira = $texto($datos['retira'], 60);
		return array(
			'grupos' => $grupos,
			'venta' => $doc ? $doc['venta'] : null,
			'observacion' => $texto(isset($datos['observacion']) ? $datos['observacion'] : '', 230),   // 230: cabe el prefijo del mensaje de la mesa
			// 18-11-2026: el delivery va con su número y nombre en grande, donde va la mesa
			'mesa' => !empty($datos['id_mesa']) ? $this->Mcaja->etiquetaMesa((int)$datos['id_mesa'])
				: (!empty($datos['delivery']) ? $texto($datos['delivery'], 60) : ''),
			'aviso' => $this->avisoComanda($datos),
			'entrega' => $this->entregaComanda($datos, $texto),
			'atiende' => $texto(isset($datos['atiende']) ? $datos['atiende'] : '', 60),
			'info' => $this->infoComanda($datos, $doc, $texto),
		);
	}

	/**
	 * v1.69.2 (pedido del usuario: "en la comanda debe salir el nombre de la promo y el de los productos que la conforman,
	 * no debe decir eso de menú"): en la hoja de cada impresora, los productos de una misma promo normal se juntan en una
	 * línea con el nombre y la cantidad de la promo, y sus productos van debajo como agregados ("+ 2 COMPLETO"), con su
	 * indicación ("» SIN CEBOLLA") y sus propios agregados. La nota de la promo va como la nota del producto.
	 */
	public static function juntarPromos($lineas)
	{
		$res = array();
		$pos = array();
		$num = function ($n) { return decimales_max3((float)$n, ',', '.'); };
		foreach ($lineas as $l) {
			if (empty($l['promo_grupo'])) { $res[] = $l; continue; }
			$k = $l['promo_grupo'];
			if (!isset($pos[$k])) {
				$pos[$k] = count($res);
				$res[] = array('id_producto' => $l['id_producto'], 'nombre' => $l['promo'], 'cantidad' => $l['promo_cantidad'] > 0 ? $l['promo_cantidad'] : 1,
					'agregados' => array(), 'nota' => isset($l['promo_nota']) ? (string)$l['promo_nota'] : '');
			}
			$q = (float)$l['cantidad'];
			$res[$pos[$k]]['agregados'][] = ($q != 1 ? $num($q) . ' ' : '') . $l['nombre'] . ($l['nota'] !== '' ? ' » ' . $l['nota'] : '');
			foreach ($l['agregados'] as $a) $res[$pos[$k]]['agregados'][] = '  ' . $a;
		}
		return $res;
	}

	/**
	 * 19-11-2026 (pedido del usuario: "más información, que el papel sea más largo"): filas de datos de la comanda,
	 * [[etiqueta, valor], ...]: fecha, hora, recinto, N° de pedido, caja y quién atiende.
	 */
	private function infoComanda($datos, $doc, $texto)
	{
		$t = isset($datos['t']) ? (int)$datos['t'] : time();
		$info = array(array('Fecha', date('d/m/Y', $t)), array('Hora', date('H:i:s', $t)));
		if (!empty($datos['id_mesa'])) {
			$m = $this->Mcaja->infoComandaMesa((int)$datos['id_mesa']);
			if ($m['recinto'] !== '') $info[] = array('Recinto', $texto($m['recinto'], 40));
			if ($m['pedido'] > 0) $info[] = array('Pedido N°', (string)$m['pedido']);
		} elseif ($doc && !empty($doc['venta']->folio)) {
			$info[] = array('Documento', $texto($doc['venta']->nombre_tdocumento . ' N° ' . $doc['venta']->folio, 40));
		}
		if (!empty($datos['caja'])) $info[] = array('Caja N°', (string)(int)$datos['caja']);
		$atiende = $doc && !empty($doc['venta']->nombre_usuario) ? $doc['venta']->nombre_usuario : (isset($datos['atiende']) ? $datos['atiende'] : '');
		if (trim((string)$atiende) !== '') $info[] = array('Atiende', $texto($atiende, 40));
		return $info;
	}

	/**
	 * 18-11-2026: líneas de la entrega de un delivery (dirección, referencia, teléfono) para la comanda. El repartidor sale
	 * con la comanda: ahí ve a dónde va sin volver a la caja. array() si no es delivery.
	 */
	private function entregaComanda($datos, $texto)
	{
		if (empty($datos['entrega']) || !is_array($datos['entrega'])) return array();
		$e = $datos['entrega'];
		$res = array();
		foreach (array('direccion' => 'Direccion: ', 'referencia' => 'Ref.: ', 'telefono' => 'Fono: ') as $k => $etq) {
			$v = $texto(isset($e[$k]) && is_scalar($e[$k]) ? $e[$k] : '', 250);
			if ($v !== '') $res[] = $etq . $v;
		}
		return $res;
	}

	/** Comanda especial: anulación, cambio de mesa o reenvío de algo ya enviado. null = comanda normal. */
	private function avisoComanda($datos)
	{
		if (!empty($datos['anulacion'])) {
			return array('tipo' => 'anulacion', 'motivo' => mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)(isset($datos['motivo']) ? $datos['motivo'] : ''))), 0, 100));
		}
		if (!empty($datos['traslado_desde'])) return array('tipo' => 'traslado', 'desde' => $this->Mcaja->etiquetaMesa((int)$datos['traslado_desde']));
		if (!empty($datos['reenvio'])) return array('tipo' => 'reenvio');
		return null;
	}

	/**
	 * Comanda en pantalla (vista previa / respaldo): una hoja por destino de impresión.
	 * La impresión normal es imprimirComanda, que va directo a la impresora de cada destino.
	 */
	public function comanda()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->soltarSesion();
		$c = $this->datosComanda(false);
		if (!$c) show_404();
		// 16-11-2026: ?solo=1,4 = solo esos destinos (los que salen en la impresora de la caja; el resto va por el agente)
		$solo = array_filter(array_map('intval', explode(',', (string)$this->input->get('solo'))));
		if ($solo) {
			$c['grupos'] = array_filter($c['grupos'], function ($g) use ($solo) { return in_array((int)$g['destino']['id'], $solo, true); });
		}
		$c['papel'] = $this->papelTicket();
		$this->load->view('caja/comanda.php', $c);
	}

	/**
	 * Envía la comanda de cada destino de impresión a SU impresora (ruta de Windows o IP y puerto configurados
	 * en Destino de impresión). La boleta/factura sigue saliendo por la impresora de la caja.
	 * Responde por destino: [{destino, ok, detalle}].
	 */
	public function imprimirComanda()
	{
		$this->ejecutar(function () {
			return array('comandas' => $this->imprimirComandaServidor((string)$this->input->post('comanda_id')));
		}, true);
	}

	/**
	 * Imprime una comanda guardada desde el servidor: con un agente de impresión conectado va a la cola, si no se manda
	 * directo. v1.77.0: también la usa el equipo de garzones apenas se graba el pedido (comandaGarzon).
	 */
	private function imprimirComandaServidor($comandaId)
	{
		$c = $this->datosComanda(false, false, $comandaId);
		if (!$c) throw new Exception('La comanda ya se imprimió o venció: vuelve a enviarla desde la mesa', 400);
		$this->load->library('Comanda_impresion');
		$this->load->model('Mcola_impresion');
		$this->Mcola_impresion->conectar(null, false);
		// Con un agente de Windows conectado, la comanda va a la cola y la imprime el equipo que tiene la impresora;
		// si no, el servidor intenta enviarla directo (ruta de Windows o IP y puerto)
		$conAgente = $this->Mcola_impresion->hayAgenteActivo();
		$res = array();
		foreach ($c['grupos'] as $g) {
			$bytes = $this->comanda_impresion->armar($g, $c['venta'], $c['observacion'], $c['mesa'], $c['aviso'], $c['entrega']);
			if ($conAgente) {
				$d = $g['destino'];
				$ipOk = Comanda_impresion::ipPermitida(trim((string)$d['ip']), $d['puerto']);
				$this->Mcola_impresion->encolar($g['nombre'], Mcola_impresion::nombreImpresora($d['ruta_windows']), $ipOk ? trim((string)$d['ip']) : '', $ipOk ? (int)$d['puerto'] : 0, $bytes);
				$ok = true;
				$detalle = 'en cola para el agente';
			} else {
				list($ok, $detalle) = $this->comanda_impresion->enviar($g['destino'], $bytes);
			}
			$res[] = array('destino' => $g['nombre'], 'ok' => $ok, 'detalle' => $detalle);
		}
		// Impresa en todos sus destinos: se descarta (no se puede volver a mandar la misma). Si alguno falló
		// queda guardada para reintentar.
		if (!in_array(false, array_column($res, 'ok'), true)) {
			$this->comandaGuardada((string)$comandaId, true);
		}
		return $res;
	}

	/**
	 * Comanda para imprimir en el local por el agente de impresión del equipo (12-11-2026, como mipdv_web): las
	 * impresoras están en el local y el sistema en un servidor, así que la pantalla le manda cada comanda al agente
	 * (localhost:5050). Una comanda por destino de impresión de los productos (cocina, barra...), también en venta
	 * directa, con todo lo de esa venta o mesa junto. Devuelve {comandas: [{destino, nombre, operaciones}]}; la
	 * comanda queda guardada hasta que la pantalla avise que salió completa (comandaImpresa).
	 */
	public function comandaLocal()
	{
		$this->ejecutar(function () {
			$this->soltarSesion();
			$c = $this->datosComanda(false, true);
			if (!$c) throw new Exception('La comanda ya se imprimió o venció: vuelve a enviarla desde la mesa', 400);
			return array('comandas' => $this->gruposLocales($c));
		}, true);
	}

	/** Grupos de una comanda (uno por destino) con las operaciones para el agente de impresión del equipo. */
	private function gruposLocales($c)
	{
		$this->load->library('Comanda_local');
		$dibujada = $this->Mcaja->comandaDibujada();   // v1.60.0: letra dibujada (servicio de impresión 3.0)
		$res = array();
		foreach ($c['grupos'] as $g) {
			$d = $g['destino'];
			$res[] = array(
				'nombre' => $g['nombre'],
				'id' => (int)$d['id'],
				'destino' => array('nombre' => $d['nombre'], 'ip' => $d['ip'], 'puerto' => $d['puerto'], 'ruta_windows' => $d['ruta_windows'], 'sin_impresion' => !empty($d['sin_impresion'])),
				'operaciones' => $this->comanda_local->operaciones($g, $c['venta'], $c['observacion'], $c['mesa'], $c['aviso'], $c['entrega'], $c['atiende'], $c['info'], $dibujada),
			);
		}
		return $res;
	}

	/** La comanda salió en todos sus destinos por el agente local: se descarta (no se puede volver a mandar la misma). */
	public function comandaImpresa()
	{
		$this->ejecutar(function () {
			$this->comandaGuardada((string)$this->input->post('comanda_id'), true);
			return array('ok' => true);
		}, true);
	}

	/**
	 * Boleta / factura / comprobante directo a la impresora de la caja (Configuraciones > destino de impresión de la caja),
	 * por el agente de impresión o enviada por el servidor, igual que las comandas. Responde {ok, detalle, navegador}:
	 * navegador = true cuando no hay cómo mandarla a la impresora y la pantalla debe imprimirla desde el navegador.
	 */
	public function imprimirTicket()
	{
		$this->ejecutar(function () {
			$idVenta = (int)$this->input->post('id_venta');
			if ($idVenta) $this->validarVentaPropia($idVenta);
			$doc = $idVenta ? $this->Mcaja->documento($idVenta) : null;
			if (!$doc) throw new Exception('La venta no existe', 404);
			$this->load->model('Mdte');
			$this->load->library('Ticket_impresion');
			$papel = $this->papelTicket();
			$timbre = $doc['emitido'] ? $this->Mdte->timbreMatriz($doc['ted'], Ticket_impresion::puntos($papel)) : null;
			$bytes = $this->ticket_impresion->armar($doc, $papel, $timbre);
			// Configuraciones > Impresión de documentos > Copias
			$bytes = str_repeat($bytes, $this->Mcaja->opciones()['copias_documento']);
			return $this->enviarAImpresora($this->Mcaja->destinoDocumentos(), $bytes);
		}, true);
	}

	/**
	 * Documento para imprimir en el equipo de la caja por el agente de impresión local (12-11-2026, como mipdv_web), con
	 * Configuraciones > Imprimir documentos en el equipo de la caja. Destino: Configuraciones > Impresora para cierre de
	 * caja ("La de la caja" = la impresora de la caja). Devuelve {destino, operaciones}: las operaciones de PrinterJob
	 * (Ticket_local, mismo contenido que imprimirTicket) con las copias de Configuraciones; la pantalla se las manda al
	 * agente (assets/js/impresion-local/impresionLocal.js) y, si no puede, imprime como antes (imprimirTicket).
	 */
	public function ticketLocal()
	{
		$this->ejecutar(function () {
			$this->soltarSesion();
			$idVenta = (int)$this->input->post('id_venta');
			if ($idVenta) $this->validarVentaPropia($idVenta);
			$doc = $idVenta ? $this->Mcaja->documento($idVenta) : null;
			if (!$doc) throw new Exception('La venta no existe', 404);
			$destino = $this->Mcaja->destinoCierre();
			if (!$destino) throw new Exception('No hay impresora elegida en Configuraciones > Impresora para cierre de caja', 409);
			$this->load->library('Ticket_local');
			// v1.60.1: Configuraciones > "Letra dibujada" (servicio de impresión 3.0), la misma opción de las comandas
			$ops = $this->ticket_local->operaciones($doc, $this->papelTicket(), $this->Mcaja->comandaDibujada());
			$todas = array();
			$copias = (int)$this->Mcaja->opciones()['copias_documento'];
			for ($i = 0; $i < $copias; $i++) $todas = array_merge($todas, $ops);
			return array(
				'destino' => array('nombre' => $destino['nombre'], 'ip' => $destino['ip'], 'puerto' => $destino['puerto'], 'ruta_windows' => $destino['ruta_windows'], 'sin_impresion' => !empty($destino['sin_impresion'])),
				'operaciones' => $todas,
				'copias' => max(1, $copias),   // 17-11-2026: para la boleta como imagen (imagenDocumento.js)
			);
		}, true);
	}

	/**
	 * 10-12-2026 (app DataResto en React Native): imprime desde el teléfono las operaciones que entregan ticketLocal,
	 * comandaLocal, precuentaLocal, imprimirCierre / reimprimirPagoCredito (con local=1) y gavetaVenta (con local=1), sin
	 * el agente del equipo de la caja:
	 *  - modo "bytes": devuelve los bytes ESC/POS en base64 (libraries/Operaciones_escpos.php) y el teléfono los manda a
	 *    su impresora Bluetooth. Es lo mismo que imprime la Caja web.
	 *  - modo "cola": los deja en la cola del agente de Windows del local (Mcola_impresion), igual que imprimirComanda. La
	 *    impresora se busca de nuevo en la base por el nombre del destino (no se usa la IP que manda el teléfono); sin
	 *    destino, la impresora de documentos de la caja.
	 * POST JSON {operaciones: [{accion, valor}], papel: 58|80 (opcional), modo: "bytes"|"cola", destino: {nombre}}
	 */
	public function imprimirOperaciones()
	{
		$this->ejecutar(function () {
			$b = $this->cuerpoJson();
			$ops = isset($b['operaciones']) && is_array($b['operaciones']) ? array_values($b['operaciones']) : array();
			if (!$ops || count($ops) > 3000) throw new Exception('No hay nada que imprimir (o son demasiadas operaciones)', 400);
			$modo = isset($b['modo']) && $b['modo'] === 'cola' ? 'cola' : 'bytes';
			$nombre = isset($b['destino']['nombre']) && is_scalar($b['destino']['nombre']) ? trim((string)$b['destino']['nombre']) : '';
			$destino = $nombre !== '' ? $this->Mcaja->destinoPorNombre($nombre) : null;
			if (!$destino && $modo === 'cola') $destino = $this->Mcaja->destinoDocumentos();
			$this->load->library('Comanda_local');
			$papel = isset($b['papel']) && in_array((int)$b['papel'], array(58, 80), true) ? (int)$b['papel']
				: Comanda_local::papel($destino ? $destino : array('nombre' => $nombre));
			$this->load->library('Operaciones_escpos');
			$bytes = $this->operaciones_escpos->bytes($ops, $papel);
			$omitidas = array_values(array_unique($this->operaciones_escpos->omitidas));
			if ($modo === 'bytes') {
				$this->soltarSesion();
				return array('ok' => true, 'papel' => $papel, 'bytes' => base64_encode($bytes), 'omitidas' => $omitidas);
			}
			if (!$destino) throw new Exception('No hay impresora elegida en Configuraciones > Impresora para cierre de caja', 409);
			if (!empty($destino['sin_impresion'])) return array('ok' => true, 'sin_impresion' => true, 'detalle' => 'destino sin impresión', 'omitidas' => $omitidas);
			$this->load->library('Comanda_impresion');
			$this->load->model('Mcola_impresion');
			$this->Mcola_impresion->conectar(null, false);
			if ($this->Mcola_impresion->hayAgenteActivo()) {
				$ipOk = Comanda_impresion::ipPermitida(trim((string)$destino['ip']), $destino['puerto']);
				$this->Mcola_impresion->encolar($destino['nombre'], Mcola_impresion::nombreImpresora($destino['ruta_windows']),
					$ipOk ? trim((string)$destino['ip']) : '', $ipOk ? (int)$destino['puerto'] : 0, $bytes);
				return array('ok' => true, 'detalle' => 'en cola para el agente (' . $destino['nombre'] . ')', 'omitidas' => $omitidas);
			}
			list($ok, $detalle) = $this->comanda_impresion->enviar($destino, $bytes);
			return array('ok' => (bool)$ok, 'detalle' => $detalle, 'omitidas' => $omitidas);
		}, true);
	}

	/**
	 * 17-11-2026: imagen de una boleta, precuenta o comanda con el diseño de la página, dibujada por la Caja
	 * (assets/js/impresion-local/imagenDocumento.js). Se guarda 10 minutos (libraries/Imagen_impresion.php) y se responde
	 * la dirección donde la descarga el agente de impresión (ImagenImpresion/ver/<clave>.png, sin sesión).
	 */
	public function subirImagenImpresion()
	{
		$this->ejecutar(function () {
			$this->soltarSesion();
			$this->load->library('Imagen_impresion');
			$clave = $this->imagen_impresion->guardar(isset($_FILES['imagen']) ? $_FILES['imagen'] : null);
			// Solo la ruta: la pantalla le pone la dirección con que se abrió la Caja (la que el equipo de la caja alcanza;
			// base_url podría decir localhost)
			return array('url' => $this->imagen_impresion->rutaPublica($clave));
		}, true);
	}

	/**
	 * 16-11-2026: precuenta para el agente de impresión local (sale directo en la impresora de la caja, sin el cuadro de
	 * impresión del navegador). Mismos parámetros que precuenta(): id_mesa, sel, partes, parte, inicio, descuento, titulo.
	 */
	public function precuentaLocal()
	{
		$this->ejecutar(function () {
			$this->soltarSesion();
			$sel = array();
			foreach (explode(',', (string)$this->input->post('sel')) as $par) {
				if (count($sel) >= 300) break;
				$x = explode(':', $par);
				if (count($x) === 2 && (int)$x[0] > 0 && is_numeric($x[1]) && (float)$x[1] > 0) $sel[] = array('id_detalle' => (int)$x[0], 'cantidad' => (float)$x[1]);
			}
			$d = $this->Mcaja->precuentaMesa((int)$this->input->post('id_mesa'), $sel ?: null, (int)$this->input->post('partes'));
			if (!$d) throw new Exception('La mesa no tiene un pedido abierto', 404);
			$d['descuento'] = max(0, (int)$this->input->post('descuento'));
			$d['titulo'] = mb_substr(trim((string)$this->input->post('titulo')), 0, 60);
			$d['parte'] = max(0, (int)$this->input->post('parte'));
			$d['inicio'] = max(0, (int)$this->input->post('inicio'));
			$destino = $this->Mcaja->destinoCierre();
			if (!$destino) throw new Exception('No hay impresora elegida en Configuraciones > Impresora para cierre de caja', 409);
			$this->load->library('Ticket_local');
			return array(
				'destino' => array('nombre' => $destino['nombre'], 'ip' => $destino['ip'], 'puerto' => $destino['puerto'], 'ruta_windows' => $destino['ruta_windows'], 'sin_impresion' => !empty($destino['sin_impresion'])),
				'operaciones' => $this->ticket_local->precuenta($d, $this->papelTicket(), $this->Mcaja->comandaDibujada()),   // v1.60.3: letra dibujada
			);
		}, true);
	}

	/** Cierre (caja cerrada) o informe X (caja abierta) en ticket 80mm o 58mm. */
	public function cierreTicket($idCaja = 0)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->accesoVista(function () use ($idCaja) { $this->validarCajaPropia((int)$idCaja, false); });
		$datos = $this->Mcaja->datosCierre((int)$idCaja);
		if (!$datos) show_404();
		$datos['papel'] = $this->papelTicket();
		$this->load->view('caja/cierre_ticket.php', $datos);
	}

	/** Documento tamaño carta en PDF. */
	public function pdf($idVenta = 0)
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url());
		}
		$this->accesoVista(function () use ($idVenta) { $this->validarVentaPropia((int)$idVenta); });
		$doc = $this->Mcaja->documento((int)$idVenta);
		if (!$doc) show_404();
		$v = $doc['venta'];
		$e = $doc['empresa'];
		$t = function ($s) {
			return mb_convert_encoding((string)((string)$s), 'ISO-8859-1', 'UTF-8');
		};
		$m = function ($n) {
			return '$' . number_format((float)$n, 0, ',', '.');
		};

		require('fpdf/fpdf.php');
		$pdf = new FPDF('P', 'mm', 'Letter');
		$pdf->SetTitle($t($v->nombre_tdocumento . ' ' . $v->folio));
		// Con crédito de confianza va también la copia cedible, en otra hoja
		foreach (!empty($doc['cedible']) ? array('', 'CEDIBLE') : array('') as $copia) {
			$pdf->AddPage();
			$pdf->SetMargins(15, 15, 15);

			// Empresa (izquierda) y recuadro del documento (derecha)
			$razon = $t($e ? ($e->razon_social ?: $e->nombre_fantasia) : '');
			// Nombres largos: letra más chica para no chocar con el recuadro del documento
			$tam = 13;
			do {
				$pdf->SetFont('Arial', 'B', $tam);
			} while ($pdf->GetStringWidth($razon) > 115 && --$tam > 8);
			$pdf->SetXY(15, 15);
			$pdf->Cell(110, 7, $razon, 0, 2);
			$pdf->SetFont('Arial', '', 9);
			if ($e) {
				if ($e->giro) $pdf->MultiCell(110, 4.5, $t('Giro: ' . $e->giro));
				$pdf->SetX(15);
				$pdf->Cell(110, 4.5, $t(trim($e->direccion_empresa . (!empty($e->comuna) ? ', ' . $e->comuna : ''))), 0, 2);
				if ($e->telefono) $pdf->Cell(110, 4.5, $t('Fono: ' . $e->telefono), 0, 2);
			}
			$pdf->SetDrawColor(200, 0, 0);
			$pdf->SetTextColor(200, 0, 0);
			$pdf->SetLineWidth(0.6);
			$pdf->Rect(135, 15, 66, 28);
			$pdf->SetFont('Arial', 'B', 11);
			$pdf->SetXY(135, 18);
			if ($e) $pdf->Cell(66, 6, $t('R.U.T.: ' . number_format((float)$e->rut_empresa, 0, ',', '.') . '-' . $e->dv_empresa), 0, 2, 'C');
			$pdf->MultiCell(66, 6, $t(mb_strtoupper($v->nombre_tdocumento)), 0, 'C');
			$pdf->SetX(135);
			$pdf->Cell(66, 6, $t('N° ' . $v->folio), 0, 2, 'C');
			// Oficina del SII bajo el recuadro (exigido en la representación impresa del DTE)
			if ($doc['sii'] && $doc['sii']['oficina']) {
				$pdf->SetXY(135, 44);
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(66, 5, $t($doc['sii']['oficina']), 0, 2, 'C');
			}
			$pdf->SetTextColor(0, 0, 0);
			$pdf->SetDrawColor(0, 0, 0);
			$pdf->SetLineWidth(0.2);

			// Cliente
			$pdf->SetXY(15, 50);
			$pdf->SetFont('Arial', '', 9);
			$rut = $v->rut ? number_format((float)$v->rut, 0, ',', '.') . '-' . $v->dv : '';
			$filas = array(
				array('Fecha', $v->fecha_texto, 'Cajero', $v->nombre_usuario),
			);
			if (!empty($v->nombre_retira)) $filas[] = array('Retira', $v->nombre_retira, '', '');
			if ($rut) {
				$filas[] = array('Cliente', $v->nombre_cliente, 'RUT', $rut);
				$filas[] = array('Giro', $v->giro, 'Dirección', $v->direccion);
				if ($v->comuna) $filas[] = array('Comuna', $v->comuna, '', '');
				if (!empty($v->solicitante)) $filas[] = array('Solicita', $v->solicitante, '', '');
			}
			if ($doc['nc']) $filas[] = array('Ref.', $doc['referencia'], '', '');
			foreach ($filas as $f) {
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(20, 6, $t($f[0]), 'LTB');
				$pdf->SetFont('Arial', '', 9);
				$pdf->Cell(75, 6, $t(mb_substr((string)$f[1], 0, 45)), 'TB');
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(20, 6, $t($f[2]), 'TB');
				$pdf->SetFont('Arial', '', 9);
				$pdf->Cell(71, 6, $t(mb_substr((string)$f[3], 0, 40)), 'TBR', 1);
			}
			// Motivo de la factura (glosa libre, hasta 200 caracteres): ocupa todo el ancho
			if ($rut && !empty($v->motivo_factura)) {
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(20, 6, 'Motivo', 'LTB');
				$pdf->SetFont('Arial', '', 9);
				$pdf->MultiCell(166, 6, $t($v->motivo_factura), 'TBR');
			}

			// Detalle
			$pdf->Ln(4);
			$pdf->SetFont('Arial', 'B', 9);
			$pdf->SetFillColor(235, 235, 235);
			$pdf->Cell(20, 7, 'Cant.', 1, 0, 'C', true);
			$pdf->Cell(106, 7, $t('Descripción'), 1, 0, 'L', true);
			$pdf->Cell(30, 7, 'P. Unitario', 1, 0, 'R', true);
			$pdf->Cell(30, 7, 'Total', 1, 1, 'R', true);
			$pdf->SetFont('Arial', '', 9);
			foreach ($doc['detalle'] as $d) {
				$pdf->Cell(20, 6, decimales_max3((float)$d->cantidad), 'LR', 0, 'C');
				$pdf->Cell(106, 6, $t(mb_substr($d->nombre, 0, 60) . ($d->exento ? ' (EXENTO)' : '')), 'LR');
				$pdf->Cell(30, 6, $m($d->precio_mostrar), 'LR', 0, 'R');
				$pdf->Cell(30, 6, $m($d->monto_mostrar), 'LR', 1, 'R');
			}
			$pdf->Cell(186, 0, '', 'T', 1);

			// Totales
			$pdf->Ln(3);
			$totales = array(array($v->en_neto ? 'Subtotal neto' : 'Subtotal', $v->subtotal_mostrar));
			if ((int)$v->descuento_mostrar > 0) $totales[] = array('Descuento', -$v->descuento_mostrar);
			$totales[] = array('Monto neto', $v->neto);
			$totales[] = array('IVA (19%)', $v->iva);
			if ((int)abs((int)($v->ila ?? 0)) > 0) $totales[] = array('Impuesto adicional (ILA)', $v->ila);   // v1.20.1
			if ($v->monto_exento > 0) $totales[] = array('Monto exento', $v->monto_exento);
			$totales[] = array('TOTAL', $v->total);
			$propina = isset($v->valor_propina) ? (int)$v->valor_propina : 0;
			if ($propina > 0) {
				$totales[] = array('Propina', $propina);
				$totales[] = array('Total c/propina', $v->total + $propina);
			}
			foreach ($totales as $i => $tt) {
				$ultimo = $tt[0] === 'TOTAL';
				$pdf->SetFont('Arial', $ultimo ? 'B' : '', $ultimo ? 11 : 9);
				$pdf->Cell(126, 6, '');
				$pdf->Cell(30, 6, $t($tt[0]), $ultimo ? 'LTB' : 0);
				$pdf->Cell(30, 6, $m($tt[1]), $ultimo ? 'RTB' : 0, 1, 'R');
			}

			// Pagos
			if ($doc['pagos']) {
				$pdf->Ln(2);
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(186, 5, $t($doc['nc'] ? 'Devuelto en' : 'Forma de pago'), 0, 1);
				$pdf->SetFont('Arial', '', 9);
				foreach ($doc['pagos'] as $p) {
					$linea = $p->nombre_fpago . ': ' . $m($p->paga_con) . ((int)$p->vuelto > 0 ? '  (vuelto ' . $m($p->vuelto) . ')' : '');
					$pdf->Cell(186, 5, $t($linea), 0, 1);
				}
			}

			$pdf->Ln(4);
			$pdf->SetFont('Arial', 'I', 8);
			if ($doc['anulada']) {
				$pdf->SetTextColor(200, 0, 0);
				$pdf->MultiCell(186, 5, $t('DOCUMENTO ANULADO. ' . $v->mensaje_pedido), 0, 'C');
				$pdf->SetTextColor(0, 0, 0);
			} elseif ($v->mensaje_pedido) {
				$pdf->MultiCell(186, 5, $t('Observación: ' . $v->mensaje_pedido));
			}
			if ($doc['electronico'] && !$doc['emitido']) {
				$pdf->MultiCell(186, 5, $t('Documento pendiente de envío al SII.'), 0, 'C');
			} elseif ($doc['emitido']) {
				// Timbre electrónico (PDF417 del TED), abajo a la izquierda como en los DTE impresos
				$this->load->model('Mdte');
				$png = $this->Mdte->timbre($doc['ted'], 'png');
				if ($png) {
					$tmp = tempnam(sys_get_temp_dir(), 'ted') . '.png';
					file_put_contents($tmp, $png);
					$pdf->Ln(4);
					$y = $pdf->GetY();
					$pdf->Image($tmp, 15, $y, 70);
					@unlink($tmp);
					$pdf->SetXY(15, $y + 37);
					$pdf->SetFont('Arial', 'B', 8);
					$pdf->Cell(70, 4, $t('Timbre Electrónico SII'), 0, 2, 'C');
					$pdf->SetFont('Arial', '', 7);
					if ($doc['sii']['resolucion']) $pdf->Cell(70, 4, $t($doc['sii']['resolucion']), 0, 2, 'C');
					$pdf->Cell(70, 4, $t('Verifique documento: ' . $doc['sii']['verificacion']), 0, 2, 'C');
					foreach ($doc['sii']['publicidad'] as $i => $linea) {
						if ($i === 0) $pdf->Ln(2);
						$pdf->Cell(70, 4, $t($linea), 0, 2, 'C');
					}
				}
			}
			// Copia cedible: recuadro de acuse de recibo (Ley 19.983) y leyenda CEDIBLE
			if ($copia) {
				$yAcuse = max($pdf->GetY() + 6, 200);
				if ($yAcuse > 215) {
					$pdf->AddPage();
					$yAcuse = 20;
				}
				// El recuadro va completo al pie, sin salto de página automático
				$pdf->SetAutoPageBreak(false);
				$pdf->SetLineWidth(0.3);
				$pdf->Rect(100, $yAcuse, 101, 44);
				$pdf->SetXY(102, $yAcuse + 2);
				$pdf->SetFont('Arial', 'B', 9);
				$pdf->Cell(97, 5, $t('ACUSE DE RECIBO'), 0, 2, 'C');
				$pdf->SetFont('Arial', '', 8);
				foreach (array(array('Nombre:', 'R.U.T.:'), array('Fecha:', 'Recinto:'), array('Firma:', '')) as $par) {
					$pdf->SetX(102);
					$pdf->Cell(48, 7, $t($par[0]), 'B');
					$pdf->Cell(1, 7, '');
					$pdf->Cell(48, 7, $t($par[1]), $par[1] ? 'B' : 0, 2);
					$pdf->SetX(102);
				}
				$pdf->SetXY(102, $yAcuse + 29);
				$pdf->SetFont('Arial', '', 6);
				$pdf->MultiCell(97, 3, $t('El acuse de recibo que se declara en este acto, de acuerdo a lo dispuesto en la letra b) del Art. 4°, y la letra c) del Art. 5° de la Ley 19.983, acredita que la entrega de mercaderías o servicio(s) prestado(s) ha(n) sido recibido(s).'));
				$pdf->SetXY(100, $yAcuse + 46);
				$pdf->SetFont('Arial', 'B', 14);
				$pdf->Cell(101, 7, 'CEDIBLE', 0, 2, 'R');
				$pdf->SetAutoPageBreak(true, 20);
			}
		}

		$pdf->Output('I', $t($v->nombre_tdocumento . '_' . $v->folio . '.pdf'));
	}

	// ---------------------------------------------------------------

	private function idUsuario()
	{
		return (int)$this->session->userdata('id_usuario');
	}

	// ---------------- v1.77.0: equipo de garzones (controllers/Garzon.php, helpers/garzones_helper.php) ----------------

	/** ¿Entró un garzón con su PIN? Entonces la Caja solo muestra las mesas y no cobra. */
	private function esGarzon()
	{
		return (bool)$this->session->userdata('modo_garzon');
	}

	/** Lo que la pantalla necesita del garzón (null si no es garzón): nombre, sucursal y si vuelve al PIN al enviar. */
	private function datosGarzon()
	{
		if (!$this->esGarzon()) return null;
		$this->load->helper(array('garzones', 'tenant', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		$suc = (int)$this->session->userdata('id_sucursal_trabajo');
		$nombres = sucursales_base($db);
		return array(
			'nombre' => (string)$this->session->userdata('nombre_usuario'),
			'sucursal' => $suc > 0 && isset($nombres[$suc]) && count($nombres) > 1 ? $nombres[$suc] : '',
			'volver_pin' => garzon_config($db)['volver_pin'],
			'salir' => base_url() . 'index.php/Garzon/salir',
			// v1.79.0: abierto desde el menú: "Salir" devuelve la sesión de quien lo abrió y vuelve al menú
			'menu' => $this->session->userdata('garzon_desde_menu') ? base_url() . 'index.php/Garzon/volverMenu' : '',
		);
	}

	/**
	 * La precuenta de la Caja lleva la dirección de la sucursal de la caja abierta (Mcaja::empresaPrecuenta). El garzón no
	 * tiene caja: se usa la sucursal de su equipo (empresa_sucursal, como sucursal_de_caja()). Sin dirección, la de la empresa.
	 */
	private function empresaSucursalGarzon($empresa, $suc = null)
	{
		if ($suc === null) $suc = (int)$this->session->userdata('id_sucursal_trabajo');   // (precuenta() ya soltó la sesión: la pasa)
		if (!$empresa || $suc <= 0) return $empresa;
		$this->load->helper(array('tenant', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		if (!sucursal_empresa_disponible($db)) return $empresa;
		$r = $db->query("SELECT COALESCE(es.nombre_sucursal, '') AS nombre_sucursal, trim(COALESCE(es.direccion, '')) AS direccion,
				trim(COALESCE(co.nombre_comuna, es.comuna, '')) AS comuna, trim(COALESCE(es.telefono, '')) AS telefono,
				COALESCE(NULLIF(es.codigo_sii, 0), es.codigo_sii_manual, 0) AS codigo_sii
			FROM empresa_sucursal es
			LEFT JOIN comuna co ON co.id_comuna = es.id_comuna AND es.id_comuna > 0
			WHERE es.id_sucursal_intranet = ? AND es.vigente IS NOT FALSE AND es.id_empresa = (SELECT min(id_empresa) FROM empresa)
			ORDER BY es.id_empresa_sucursal LIMIT 1", array($suc));
		$s = $r ? $r->row() : null;
		if (!$s) return $empresa;
		$s->codigo_sii = (int)$s->codigo_sii;
		return empresa_con_sucursal($empresa, $s);
	}

	/**
	 * El equipo de garzones no tiene agente de impresión propio: la comanda recién grabada (envío, anulación o reenvío) se
	 * manda al tiro desde el servidor (cola del agente del local o directo), en la misma petición. Así sale aunque el
	 * garzón vuelva al PIN apenas envía. Fuera del modo garzón devuelve $r tal cual (la pantalla la imprime como siempre).
	 */
	private function comandaGarzon($r)
	{
		if (!$this->esGarzon() || empty($r['comanda_id'])) return $r;
		// v1.78.1 (usuario: "desde garzones no envía las comandas; con admin en la caja sí"): sin un agente conectado a la
		// cola del servidor, la comanda la imprime la pantalla del garzón con el agente de su equipo, igual que la Caja
		$this->load->model('Mcola_impresion');
		$this->Mcola_impresion->conectar(null, false);
		if (!$this->Mcola_impresion->hayAgenteActivo()) return $r;
		try {
			$r['impresion'] = $this->imprimirComandaServidor((string)$r['comanda_id']);
		} catch (Exception $e) {
			$r['impresion'] = array(array('destino' => 'cocina', 'ok' => false, 'detalle' => $e->getMessage()));
		}
		$r['comanda_id'] = null;
		return $r;
	}

	/**
	 * v1.77.0: precuenta pedida desde el equipo de garzones. Sale en la impresora de la caja de la sucursal (la misma de la
	 * Caja: Configuraciones > Impresora de la caja o Sucursales), por la cola del agente de impresión del local.
	 */
	public function precuentaGarzon()
	{
		$this->ejecutar(function () {
			if (!$this->esGarzon()) throw new Exception('Solo para el equipo de garzones', 403);
			$d = $this->Mcaja->precuentaMesa((int)$this->input->post('id_mesa'));
			if (!$d) throw new Exception('La mesa no tiene un pedido abierto', 404);
			$d['descuento'] = 0;
			$d['atiende'] = (string)$this->session->userdata('nombre_usuario');
			$d['empresa'] = $this->empresaSucursalGarzon(isset($d['empresa']) ? $d['empresa'] : null);
			$destino = $this->Mcaja->destinoCaja();
			if (!$destino) throw new Exception('No hay impresora de la caja elegida en Configuraciones: pídele a un administrador que la elija', 409);
			$this->load->library('Ticket_impresion');
			// v1.78.1: con agente en la cola del servidor, sale por la cola; si no, la pantalla (local=1) la manda al agente de su equipo
			if ($this->input->post('local')) {
				$this->load->model('Mcola_impresion');
				$this->Mcola_impresion->conectar(null, false);
				if ($this->Mcola_impresion->hayAgenteActivo()) unset($_POST['local']);
			}
			$r = $this->enviarAImpresora($destino, $this->ticket_impresion->precuenta($d, $this->papelTicket()));
			if (!empty($r['local'])) return array('local' => true, 'destino' => $r['destino'], 'operaciones' => $r['operaciones']);
			if (!$r['ok']) throw new Exception('La precuenta no salió en ' . $destino['nombre'] . ': ' . $r['detalle'], 409);
			return array('ok' => true, 'destino' => $destino['nombre'], 'sin_impresion' => !empty($r['sin_impresion']));
		}, true);
	}

	private function idRol()
	{
		return (int)$this->session->userdata('id_rol');
	}

	/** 14-11-2026: gerencia (rol 1) ve todas las cajas y lo esperado; los demás roles, solo lo suyo y con cierre ciego. */
	private function esGerencia()
	{
		return $this->idRol() === 1;
	}

	/**
	 * Cierre ciego (QA 14-11-2026): sin gerencia no se entrega nada que permita calcular el efectivo esperado
	 * (antes Caja/estado devolvía efectivo_esperado y lo cobrado en efectivo).
	 */
	private function resumenVisible($res)
	{
		if ($this->esGerencia() || !is_array($res)) return $res;
		// v1.125.1: el local marcó el efectivo como "Es consolidado en caja" (Formas de pago): no hay cierre ciego, el cajero
		// recibe lo que debería haber en la gaveta (lo demás sigue oculto)
		if (!empty($res['efectivo_consolidado'])) return $res;
		foreach (array('efectivo_esperado', 'efectivo_ventas', 'propinas_efectivo', 'ventas', 'propinas_desde_caja', 'propinas_aparte') as $k) unset($res[$k]);
		if (!empty($res['por_forma_pago']) && is_array($res['por_forma_pago'])) {
			foreach ($res['por_forma_pago'] as $i => $f) {
				if (!empty($f['efectivo'])) { $res['por_forma_pago'][$i]['monto'] = null; $res['por_forma_pago'][$i]['propina'] = null; }
			}
		}
		$res['cierre_ciego'] = true;
		return $res;
	}

	/** Sin gerencia: solo cajas propias, y el informe X (caja abierta) no, porque mostraría lo esperado. */
	private function validarCajaPropia($idCaja, $permitirAbierta)
	{
		$c = $this->Mcaja->duenoCaja((int)$idCaja);
		if (!$c) throw new Exception('La caja no existe', 404);
		$this->load->helper(array('tenant', 'sucursal_empresa'));
		if (!usuario_en_sucursal(get_tenant_db($this), (int)$c->id_sucursal)) throw new Exception('Esa caja es de otra sucursal', 403);
		if ($this->esGerencia()) return;
		if ((int)$c->id_usuario !== $this->idUsuario()) throw new Exception('Esa caja es de otro usuario', 403);
		if (!$permitirAbierta && !$c->cerrada) {
			throw new Exception('Cierre ciego: el informe X de una caja abierta solo lo puede ver gerencia', 403);
		}
	}

	/** Sin gerencia: solo documentos de ventas hechas en una caja propia. */
	private function validarVentaPropia($idVenta)
	{
		$idCaja = $this->Mcaja->cajaDeVenta((int)$idVenta);
		if ($idCaja === null) throw new Exception('La venta no existe', 404);
		$this->validarCajaPropia($idCaja, true);
	}

	/** Para las páginas (ticket, PDF): sin permiso, página de error en vez de JSON. */
	private function accesoVista($validar)
	{
		try {
			if (!$this->Mcaja->tienePermiso($this->idRol())) throw new Exception('Tu rol no tiene acceso a la Caja', 403);
			$validar();
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 403;
			show_error(html_escape($e->getMessage()), $code);
			exit;
		}
	}

	/**
	 * v1.77.0: $garzon = true en lo que también hace el garzón (mesas y pedidos): sin caja abierta devuelve null. En todo
	 * lo demás el garzón no pasa (hooks/Permisos.php ya lo frena; esto es por si se agrega un método a la lista).
	 */
	private function cajaRequerida($garzon = false)
	{
		if ($this->esGarzon()) {
			if ($garzon) return null;
			throw new Exception('En el equipo de garzones solo se toman pedidos de las mesas', 403);
		}
		$caja = $this->Mcaja->cajaAbierta($this->idUsuario());
		if (!$caja) throw new Exception('No tienes una caja abierta', 409);
		return $caja;
	}

	/** Ejecuta la acción y responde JSON; los errores salen como {error} con su código HTTP. */
	/**
	 * 18-11-2026: suelta el candado de la sesión (sesiones en archivos: PHP atiende de a una las peticiones de un mismo
	 * usuario). Solo en lo que lee la sesión sin cambiarla (boleta, precuenta, comanda y sus imágenes), para que la
	 * Caja pueda preparar la boleta y la comanda a la vez. La sesión se sigue pudiendo leer; lo que se cambie después
	 * ya no se guarda.
	 */
	private function soltarSesion()
	{
		if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
	}

	/**
	 * 04-12-2026: después de grabar algo que cambia las comandas (enviar a la mesa, vender, anular, mover o cobrar), manda
	 * los cambios al monitor de cocina (KDS) apenas se graban, con tiempo límite corto (libraries/Kds_resto.php). Si la
	 * empresa no usa el monitor no hace nada. Nunca cambia la respuesta de la Caja: lo que no salga aquí lo manda KdsCli.
	 */
	private function kdsAhora()
	{
		static $acciones = array('enviarmesa', 'vender', 'anular', 'anularlineamesa', 'anularpedidomesa', 'anularvariasmesas', 'movermesa',
			'deliveryguardar', 'deliverycobrar', 'deliveryestado', 'liberarmesa', 'reenviarcomanda', 'kdsreintentar');
		if (!in_array(strtolower($this->router->fetch_method()), $acciones, true)) return;
		try {
			$this->load->helper('tenant');
			$db = get_tenant_db($this);
			$this->load->library('Kds_resto');
			if (!$this->kds_resto->disponible($db)) return;
			$debug = $db->db_debug;
			$db->db_debug = FALSE;
			try {
				$this->kds_resto->trabajar($db, true);
			} finally {
				$db->db_debug = $debug;
			}
		} catch (Throwable $e) {
			log_message('error', 'Caja: monitor de cocina (envío inmediato): ' . $e->getMessage());
		}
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
			// v1.77.0: el garzón entra por el módulo de garzones (lo que puede hacer lo fija hooks/Permisos.php), no por
			// el privilegio "Caja" de su rol
			if (!$this->esGarzon() && !$this->Mcaja->tienePermiso($this->idRol())) {
				throw new Exception('Tu rol no tiene acceso a la Caja', 403);
			}
			$this->output->set_output(json_encode($accion()));
			$this->kdsAhora();   // 04-12-2026: monitor de cocina (solo después de una acción que cambia comandas)
		} catch (AutorizacionRequerida $e) {
			// La pantalla pide la clave de un administrador y reintenta
			$this->output->set_status_header(403)->set_output(json_encode(array(
				'error' => $e->getMessage(), 'autorizacion' => true, 'motivo' => $e->motivo)));
		} catch (Exception $e) {
			$code = $e->getCode() >= 400 && $e->getCode() < 600 ? $e->getCode() : 500;
			$this->output->set_status_header($code)->set_output(json_encode(array('error' => $e->getMessage())));
		}
		catch (Throwable $e) {
			// Errores de PHP (tipos, métodos): JSON igual, para que la Caja muestre el mensaje y no una página HTML
			log_message('error', 'Caja web: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
			$this->output->set_status_header(500)->set_output(json_encode(array('error' => 'Error interno del servidor. Revisa el registro (log).')));
		}
	}
}
