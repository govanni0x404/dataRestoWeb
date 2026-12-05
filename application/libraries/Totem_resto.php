<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026 (fase 4 de la integración con el tótem, TotemOne): lo que hace appRestoWeb con un pedido del tótem.
 * La llama controllers/ApiTotem.php (sin sesión de usuario: la arma con el usuario y la caja del tótem) y
 * controllers/Integraciones.php (Herramientas > Integraciones > Tótem).
 *
 * - catalogo(): familias y productos de la Caja (Mcaja::catalogo) que se ven en el tótem, con sus agregados. Los menús,
 *   las promos de sushi y los productos por kilo o con cantidad libre no van al tótem (se venden en la caja).
 * - cotizar(): total con los precios del servidor (Mcaja::cotizarDetalle) y un cotizacion_token de 10 minutos.
 * - pedido(): idempotente por el uuid de TotemOne (totem_pedido_web).
 *     pagado: venta directa en la caja del tótem (Mcaja::registrarVenta, con su boleta), comandas en papel de los destinos
 *             con papel (cola del agente) y al monitor de cocina (Kds_resto). Devuelve las operaciones de la boleta
 *             (Ticket_local) para imprimirlas en el tótem.
 *     caja:   venta en espera con origen "totem" (Mventasespera): la cobra cualquier caja y va a cocina al cobrarla.
 * - estados(): cómo va cada pedido (anulado, en la caja, en preparación, listo, entregado). TotemOne lo consulta cada
 *   pocos segundos: el tótem suele estar en la red del local y el servidor no siempre lo alcanza.
 *
 * Caja propia del tótem (decisión del 04-12-2026): cada tótem vende con su usuario (integracion_web.id_usuario_web) y su
 * caja de Control de cajas (integracion_web.id_control_caja). La caja se abre sola con el primer pedido del día y la del
 * día anterior se cierra sola (sin efectivo); si no se puede cerrar (ventas en espera, inventario al cierre), se sigue
 * usando y se avisa en Herramientas > Integraciones.
 */
class Totem_resto
{
	const TZ = 'America/Santiago';
	const VIGENCIA_COTIZACION = 600;   // 10 minutos
	const MAX_LINEAS = 100;
	const DIAS_ESTADOS = 2;

	private $CI;

	public function __construct()
	{
		$this->CI =& get_instance();
	}

	// =====================================================================
	// Configuración (Herramientas > Integraciones > Tótem)
	// =====================================================================

	/** ¿Corrieron las migraciones de la fase 4 (20261204050000 a 20261204052000)? */
	public function disponible($db)
	{
		$q = $db->query("SELECT (to_regclass('public.totem_pedido_web') IS NOT NULL
			AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'configuracion' AND column_name = 'usar_totem_web')
			AND EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'integracion_web' AND column_name = 'id_usuario_web')) AS ok");
		$r = $q ? $q->row() : null;
		return $r && ($r->ok === 't' || $r->ok === true);
	}

	private function exigir($db)
	{
		if (!$this->disponible($db)) {
			throw new Exception('La base de la empresa no está actualizada para el tótem: corre las migraciones (php index.php despliegue esquema).', 409);
		}
	}

	/** usar_totem_web, lista, documento y formas de pago guardadas (0 = la de Configuraciones). */
	public function config($db)
	{
		$this->exigir($db);
		$r = $db->query('SELECT (usar_totem_web IS TRUE) AS activo, COALESCE(id_lprecio_totem_web, 0) AS id_lprecio,
			COALESCE(id_tdocumento_totem_web, 0) AS id_tdocumento, COALESCE(totem_formas_pago_web::text, \'\') AS formas
			FROM configuracion ORDER BY 1 LIMIT 1')->row();
		$formas = $r ? json_decode((string)$r->formas, true) : null;
		return array(
			'activo' => $r && ($r->activo === 't' || $r->activo === true),
			'id_lprecio' => $r ? (int)$r->id_lprecio : 0,
			'id_tdocumento' => $r ? (int)$r->id_tdocumento : 0,
			'formas_pago' => array(
				'tarjeta' => is_array($formas) && isset($formas['tarjeta']) ? (int)$formas['tarjeta'] : 0,
				'qr' => is_array($formas) && isset($formas['qr']) ? (int)$formas['qr'] : 0,
			),
		);
	}

	/** Pantalla: configuración, listas, documentos, formas de pago, familias y productos con su visibilidad. */
	public function datosPantalla($db, $idUsuario, $idRol)
	{
		$cfg = $this->config($db);
		$this->CI->load->model('Mcaja');
		$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], $idUsuario, $idRol);
		$vis = $this->visibilidad($db);
		$excluidos = $this->excluidos($cat);
		$familias = array();
		foreach ($cat['familias'] as $f) {
			$id = (int)$f['id_familia'];
			$familias[$id] = array('id' => $id, 'nombre' => (string)$f['nombre_familia'],
				'visible' => isset($vis['familias'][$id]) ? $vis['familias'][$id]['visible'] : true,
				'orden' => isset($vis['familias'][$id]) ? $vis['familias'][$id]['orden'] : null, 'productos' => array());
		}
		foreach ($cat['productos'] as $p) {
			$id = (int)$p['id_producto'];
			$fam = (int)$p['id_familia'];
			if (!isset($familias[$fam])) continue;
			$familias[$fam]['productos'][] = array('id' => $id, 'nombre' => (string)$p['nombre'], 'precio' => (int)round((float)$p['precio']),
				'visible' => array_key_exists($id, $vis['productos']) ? $vis['productos'][$id] : null,
				'no_disponible' => isset($excluidos[$id]) ? $excluidos[$id] : '');
		}
		$fpagos = array();
		foreach ($cat['formas_pago'] as $f) {
			if (!empty($f['cortesia']) || !empty($f['credito'])) continue;
			$fpagos[] = array('id' => (int)$f['id_fpago'], 'nombre' => (string)$f['nombre'], 'efectivo' => !empty($f['efectivo']));
		}
		$docs = array();
		foreach ($cat['documentos'] as $d) {
			if (!empty($d['requiere_cliente']) || !empty($d['es_factura'])) continue;
			$docs[] = array('id' => (int)$d['id_tdocumento'], 'nombre' => (string)$d['nombre'], 'habilitado' => !empty($d['habilitado']));
		}
		$listas = array();
		foreach ($cat['listas_precio'] as $l) $listas[] = array('id' => (int)$l['id_lprecio'], 'nombre' => (string)$l['nombre_lprecio']);
		$usuarios = array();
		foreach ($db->query("SELECT id_usuario, nombre_usuario FROM usuario WHERE vigente IS NOT FALSE AND COALESCE(nombre_usuario, '') <> ''
			ORDER BY nombre_usuario LIMIT 500")->result() as $u) {
			$usuarios[] = array('id' => (int)$u->id_usuario, 'nombre' => (string)$u->nombre_usuario);
		}
		$cajas = array();
		if ($db->query("SELECT to_regclass('public.control_caja') IS NOT NULL AS hay")->row()->hay !== 'f') {
			$this->CI->load->helper('sucursal_empresa');
			foreach ($db->query('SELECT cc.id_control_caja, COALESCE(cc.caja_n, 0) AS caja_n, COALESCE(cc.nombre_caja, \'\') AS nombre,
					COALESCE(' . control_caja_sucursal_sql($db, 'cc') . ', 0) AS id_sucursal
				FROM control_caja cc WHERE cc.vigente IS NOT FALSE AND COALESCE(cc.id_control_caja_web, 0) > 0
					AND (cc.id_software IS NULL OR cc.id_software = ?) ORDER BY cc.caja_n, cc.id_control_caja', array((int)RESTO_ID_SOFTWARE))->result() as $c) {
				$cajas[] = array('id' => (int)$c->id_control_caja, 'nombre' => trim(((int)$c->caja_n ? 'Caja ' . (int)$c->caja_n . ' · ' : '') . $c->nombre, ' ·'),
					'id_sucursal' => (int)$c->id_sucursal);
			}
		}
		$conf = $cat['config'];
		return array(
			'config' => $cfg,
			'listas' => $listas,
			'documentos' => $docs,
			'formas_pago' => $fpagos,
			'familias' => array_values($familias),
			'usuarios' => $usuarios,
			'cajas' => $cajas,
			'por_defecto' => array('id_lprecio' => (int)$conf['id_lprecio_publico'], 'id_tdocumento' => (int)$this->documentoPorDefecto($cat)),
			'integraciones' => $this->integracionesTotem($db),
		);
	}

	/** Tótems vinculados con su usuario, su caja y la caja abierta (o el aviso de la que no se pudo cerrar). */
	private function integracionesTotem($db)
	{
		$res = array();
		foreach ($db->query("SELECT i.id_integracion, i.nombre, COALESCE(i.id_control_caja, 0) AS id_control_caja, COALESCE(i.id_usuario_web, 0) AS id_usuario,
				(SELECT to_char(c.fecha_movimiento, 'DD-MM-YYYY HH24:MI') FROM caja c WHERE c.cerrada IS NOT TRUE AND c.id_usuario = i.id_usuario_web
					AND c.nombre_computador = 'CAJA WEB' ORDER BY c.id_caja DESC LIMIT 1) AS caja_abierta,
				(SELECT count(*) FROM totem_pedido_web t WHERE t.id_integracion = i.id_integracion AND t.creado > now() - interval '1 day') AS pedidos_dia
			FROM integracion_web i WHERE i.tipo = 'totem' AND i.activo IS TRUE AND i.revocado IS NULL ORDER BY i.id_integracion")->result() as $r) {
			$res[] = array('id' => (int)$r->id_integracion, 'nombre' => (string)$r->nombre, 'id_control_caja' => (int)$r->id_control_caja,
				'id_usuario' => (int)$r->id_usuario, 'caja_abierta' => (string)$r->caja_abierta, 'pedidos_dia' => (int)$r->pedidos_dia);
		}
		return $res;
	}

	public function guardarConfig($db, $p)
	{
		$this->exigir($db);
		$formas = array('tarjeta' => (int)(isset($p['fpago_tarjeta']) ? $p['fpago_tarjeta'] : 0), 'qr' => (int)(isset($p['fpago_qr']) ? $p['fpago_qr'] : 0));
		$activo = !empty($p['activo']) && $p['activo'] !== 'false' && $p['activo'] !== '0';
		if ($activo && $formas['tarjeta'] <= 0) throw new Exception('Elige con qué forma de pago quedan las ventas pagadas con tarjeta en el tótem', 400);
		$db->query('UPDATE configuracion SET usar_totem_web = ?, id_lprecio_totem_web = ?, id_tdocumento_totem_web = ?, totem_formas_pago_web = ?::jsonb',
			array($activo, (int)$p['id_lprecio'] ?: null, (int)$p['id_tdocumento'] ?: null, json_encode($formas)));
		return $this->config($db);
	}

	/** Usuario y caja con que vende un tótem vinculado. */
	public function guardarCajaTotem($db, $idIntegracion, $idUsuario, $idControlCaja)
	{
		$this->exigir($db);
		if ($idUsuario > 0 && !$db->query('SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array((int)$idUsuario))->row()) {
			throw new Exception('El usuario no existe o no está vigente', 400);
		}
		$otro = $idUsuario > 0 ? $db->query("SELECT nombre FROM integracion_web WHERE id_usuario_web = ? AND id_integracion <> ? AND activo IS TRUE AND revocado IS NULL LIMIT 1",
			array((int)$idUsuario, (int)$idIntegracion))->row() : null;
		if ($otro) throw new Exception('Ese usuario ya vende en el tótem "' . $otro->nombre . '": cada tótem necesita su propio usuario (su caja es la de ese usuario)', 409);
		$db->query("UPDATE integracion_web SET id_usuario_web = ?, id_control_caja = ? WHERE id_integracion = ? AND tipo = 'totem'",
			array((int)$idUsuario ?: null, max(0, (int)$idControlCaja), (int)$idIntegracion));   // id_control_caja: NOT NULL DEFAULT 0 (fase 1)
		if ($db->affected_rows() < 1) throw new Exception('El tótem no existe', 404);
		return array('ok' => true);
	}

	/** Casillas "se ve en el tótem": familias (true/false) y productos (true/false/null = lo de su familia). */
	public function guardarVisibilidad($db, $tipo, $id, $valor, $orden = null)
	{
		$this->exigir($db);
		if ($tipo === 'familia') {
			$db->query('UPDATE familia SET totem_visible_web = ?, totem_orden_web = COALESCE(?, totem_orden_web) WHERE id_familia = ?',
				array($valor !== false, $orden, (int)$id));
		} elseif ($tipo === 'producto') {
			$db->query('UPDATE producto SET totem_visible_web = ? WHERE id_producto = ?', array($valor === null ? null : (bool)$valor, (int)$id));
		} else {
			throw new Exception('Tipo no válido', 400);
		}
		return array('ok' => true);
	}

	// =====================================================================
	// Catálogo
	// =====================================================================

	private function visibilidad($db)
	{
		$res = array('familias' => array(), 'productos' => array());
		$cols = array();
		foreach ($db->query("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = 'public'
			AND table_name IN ('familia', 'producto') AND column_name IN ('totem_visible_web', 'totem_orden_web')")->result() as $c) {
			$cols[$c->table_name . '.' . $c->column_name] = true;
		}
		if (isset($cols['familia.totem_visible_web'])) {
			foreach ($db->query('SELECT id_familia, (totem_visible_web IS NOT FALSE) AS v, totem_orden_web AS o FROM familia')->result() as $f) {
				$res['familias'][(int)$f->id_familia] = array('visible' => $f->v === 't' || $f->v === true, 'orden' => $f->o === null ? null : (int)$f->o);
			}
		}
		if (isset($cols['producto.totem_visible_web'])) {
			foreach ($db->query('SELECT id_producto, totem_visible_web AS v FROM producto WHERE totem_visible_web IS NOT NULL')->result() as $p) {
				$res['productos'][(int)$p->id_producto] = $p->v === 't' || $p->v === true;
			}
		}
		return $res;
	}

	/** id_producto => motivo, de lo que no se vende en el tótem (se vende en la caja). */
	private function excluidos($cat)
	{
		$res = array();
		foreach ($cat['menus'] as $m) $res[(int)$m['id_producto']] = 'menú (se elige en la caja)';
		foreach ($cat['sushis'] as $s) $res[(int)$s['id_producto']] = 'promo armable (se arma en la caja)';
		foreach ($cat['productos'] as $p) {
			$id = (int)$p['id_producto'];
			if (isset($res[$id])) continue;
			if (!empty($p['fraccion']) || !empty($p['pedir_cantidad'])) $res[$id] = 'se vende por cantidad libre (kilo, porción)';
			elseif ((float)$p['precio'] <= 0) $res[$id] = 'sin precio en la lista del tótem';
		}
		return $res;
	}

	private function documentoPorDefecto($cat)
	{
		$conf = $cat['config'];
		foreach ($cat['documentos'] as $d) {
			if ((int)$d['id_tdocumento'] === (int)$conf['id_boleta'] && !empty($d['habilitado'])) return (int)$d['id_tdocumento'];
		}
		foreach ($cat['documentos'] as $d) {
			if (!empty($d['habilitado']) && empty($d['requiere_cliente']) && empty($d['es_factura'])) return (int)$d['id_tdocumento'];
		}
		return (int)$conf['id_tdocumento_defecto'];
	}

	/**
	 * Lo que ve el tótem. version: huella del contenido (si el tótem ya la tiene, responde sin_cambios).
	 * Los agregados de cada producto son un grupo de opciones sin costo (hasta el máximo del producto).
	 */
	public function catalogo($db, $idUsuario, $idRol, $version = '')
	{
		$cfg = $this->config($db);
		$this->CI->load->model('Mcaja');
		$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], $idUsuario, $idRol);
		$vis = $this->visibilidad($db);
		$excluidos = $this->excluidos($cat);
		$agregados = array();
		foreach ($cat['agregados'] as $a) $agregados[(int)$a['id_producto_maestro']][] = $a;
		$familias = array();
		foreach ($cat['familias'] as $f) {
			$id = (int)$f['id_familia'];
			$v = isset($vis['familias'][$id]) ? $vis['familias'][$id] : array('visible' => true, 'orden' => null);
			if (!$v['visible']) continue;
			$familias[$id] = array('id' => $id, 'nombre' => (string)$f['nombre_familia'], 'orden' => $v['orden']);
		}
		$productos = array();
		$conProductos = array();
		foreach ($cat['productos'] as $p) {
			$id = (int)$p['id_producto'];
			$fam = (int)$p['id_familia'];
			if (isset($excluidos[$id])) continue;
			$visible = array_key_exists($id, $vis['productos']) ? $vis['productos'][$id] : isset($familias[$fam]);
			if (!$visible || !isset($familias[$fam])) continue;
			$grupos = array();
			$max = (int)$p['max_agregados'];
			if ($max !== 0 && !empty($agregados[$id])) {
				$opciones = array();
				// Sin "Extras con cobro" cada agregado cobra su valor (Mcaja::armarLineas); con extras, los que caben en el
				// máximo del producto van sin costo (los extras con cobro, sobre el máximo, se venden en la caja)
				$conExtras = !empty($p['extras']);
				foreach ($agregados[$id] as $a) {
					$opciones[] = array('id' => (int)$a['id_agregado'], 'nombre' => (string)$a['nombre'], 'precio' => $conExtras ? 0 : (int)$a['valor']);
				}
				$grupos[] = array('id' => 'ag-' . $id, 'nombre' => 'Agregados', 'min' => 0, 'max' => $max < 0 ? count($opciones) : min($max, count($opciones)),
					'opciones' => $opciones);
			}
			$productos[] = array('id' => $id, 'id_familia' => $fam, 'nombre' => (string)$p['nombre'], 'precio' => (int)round((float)$p['precio']),
				'exento' => !empty($p['exento']), 'imagen' => $p['imagen'] ?: null, 'codigo' => (string)$p['cbarra'], 'grupos' => $grupos);
			$conProductos[$fam] = true;
		}
		$familias = array_values(array_filter($familias, function ($f) use ($conProductos) { return isset($conProductos[$f['id']]); }));
		usort($familias, function ($a, $b) {
			$oa = $a['orden'] === null ? PHP_INT_MAX : $a['orden'];
			$ob = $b['orden'] === null ? PHP_INT_MAX : $b['orden'];
			return $oa === $ob ? strcmp($a['nombre'], $b['nombre']) : ($oa < $ob ? -1 : 1);
		});
		foreach ($familias as $i => $f) $familias[$i]['orden'] = $i + 1;
		$cuerpo = array('id_lprecio' => (int)$cat['id_lprecio'], 'moneda' => 'CLP', 'familias' => $familias, 'productos' => $productos);
		$huella = substr(sha1(json_encode($cuerpo)), 0, 16);
		if ($version !== '' && hash_equals($huella, (string)$version)) return array('version' => $huella, 'sin_cambios' => true);
		return array('version' => $huella, 'sin_cambios' => false) + $cuerpo;
	}

	// =====================================================================
	// Validar (antes de cobrar)
	// =====================================================================

	/** detalle del tótem => el de la Caja: [{id_producto, cantidad, agregados: [id_agregado], nota}] */
	public function normalizarDetalle($detalle)
	{
		if (!is_array($detalle) || !$detalle) throw new Exception('El pedido no tiene productos', 400);
		if (count($detalle) > self::MAX_LINEAS) throw new Exception('El pedido tiene más de ' . self::MAX_LINEAS . ' líneas', 400);
		$res = array();
		foreach ($detalle as $l) {
			if (!is_array($l)) throw new Exception('Línea de pedido no válida', 400);
			$id = (int)(isset($l['id_producto']) ? $l['id_producto'] : 0);
			$cant = isset($l['cantidad']) ? $l['cantidad'] : 0;
			if ($id <= 0 || !is_numeric($cant) || (float)$cant <= 0 || abs((float)$cant - round((float)$cant)) > 0.0001) {
				throw new Exception('Cada línea necesita id_producto y una cantidad entera mayor a cero', 400);
			}
			$ag = array();
			foreach ((isset($l['agregados']) && is_array($l['agregados'])) ? $l['agregados'] : array() as $a) {
				if ((int)$a > 0) $ag[] = (int)$a;
			}
			$nota = isset($l['nota']) && is_scalar($l['nota']) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$l['nota'])), 0, 150) : '';
			$res[] = array('id_producto' => $id, 'cantidad' => (int)round((float)$cant), 'agregados' => array_slice($ag, 0, 20), 'nota' => $nota);
		}
		return $res;
	}

	private function huellaDetalle($detalle)
	{
		return substr(sha1(json_encode($detalle)), 0, 24);
	}

	public function cotizar($db, $integracion, $detalle)
	{
		$cfg = $this->config($db);
		if (!$cfg['activo']) throw new Exception('El tótem está desactivado en la empresa (Herramientas > Integraciones > Tótem)', 403);
		$detalle = $this->normalizarDetalle($detalle);
		$this->CI->load->model('Mcaja');
		$c = $this->CI->Mcaja->cotizarDetalle($cfg['id_lprecio'], $detalle, $cfg['id_tdocumento']);
		$vence = time() + self::VIGENCIA_COTIZACION;
		return array('total' => $c['total'], 'lineas' => $c['lineas'], 'vence' => date('c', $vence),
			'cotizacion_token' => $this->token((int)$integracion->id_integracion, $this->huellaDetalle($detalle), $c['total'], $vence));
	}

	private function token($idIntegracion, $huella, $total, $vence)
	{
		$this->CI->load->helper('integracion');
		$datos = $idIntegracion . '.' . $huella . '.' . (int)$total . '.' . (int)$vence;
		return $datos . '.' . substr(hash_hmac('sha256', 'cotizacion|' . $datos, (string)integracion_secreto()), 0, 32);
	}

	/** null si es válido; si no, el motivo. */
	private function revisarToken($token, $idIntegracion, $detalle, $total)
	{
		$this->CI->load->helper('integracion');
		$p = explode('.', (string)$token);
		if (count($p) !== 5) return 'cotización no válida';
		$datos = implode('.', array_slice($p, 0, 4));
		if (!hash_equals(substr(hash_hmac('sha256', 'cotizacion|' . $datos, (string)integracion_secreto()), 0, 32), $p[4])) return 'cotización no válida';
		if ((int)$p[0] !== (int)$idIntegracion) return 'la cotización es de otro tótem';
		if ($p[1] !== $this->huellaDetalle($detalle)) return 'el pedido cambió después de validarlo';
		if ((int)$p[2] !== (int)$total) return 'el monto cobrado no es el validado';
		if ((int)$p[3] < time() - 120) return 'la cotización venció (vale 10 minutos)';   // 2 minutos de gracia: el cobro ya se hizo
		return null;
	}

	// =====================================================================
	// Pedido
	// =====================================================================

	/**
	 * @param array $ctx db, srv, bd, integracion (de IntegracionClaves::autenticar)
	 * @param array $b   uuid, numero, pago (pagado|caja), medio (tarjeta|qr), monto, cotizacion_token, nombre, observacion,
	 *                   detalle, papel (58|80)
	 */
	public function pedido($ctx, $b)
	{
		$db = $ctx['db'];
		$i = $ctx['integracion'];
		$this->exigir($db);
		$uuid = isset($b['uuid']) && is_scalar($b['uuid']) ? trim((string)$b['uuid']) : '';
		if (!preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $uuid)) throw new Exception('Falta el uuid del pedido (8 a 80 caracteres: letras, números, . _ : -)', 400);
		$pago = isset($b['pago']) && $b['pago'] === 'caja' ? 'caja' : 'pagado';
		$numero = $this->texto(isset($b['numero']) ? $b['numero'] : '', 20);
		$nombre = $this->texto(isset($b['nombre']) ? $b['nombre'] : '', 60);
		$obs = $this->texto(isset($b['observacion']) ? $b['observacion'] : '', 150);
		$medio = isset($b['medio']) && $b['medio'] === 'qr' ? 'qr' : 'tarjeta';
		$detalle = $this->normalizarDetalle(isset($b['detalle']) ? $b['detalle'] : null);

		$clave = 'totem:' . $uuid;
		$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
		try {
			$prev = $db->query('SELECT estado, respuesta::text AS respuesta FROM totem_pedido_web WHERE uuid = ?', array($uuid))->row();
			if ($prev && $prev->estado !== 'error') {
				$r = json_decode((string)$prev->respuesta, true);
				return (is_array($r) ? $r : array()) + array('duplicado' => true);
			}
			$cfg = $this->config($db);
			if (!$cfg['activo']) throw new Exception('El tótem está desactivado en la empresa (Herramientas > Integraciones > Tótem)', 403);
			$caja = $this->cajaTotem($db, $i);
			$cuerpo = array('numero' => $numero, 'pago' => $pago, 'medio' => $medio, 'nombre' => $nombre, 'observacion' => $obs, 'detalle' => $detalle,
				'monto' => isset($b['monto']) ? (int)$b['monto'] : null);
			if ($pago === 'caja') {
				$res = $this->pedidoEnCaja($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $detalle);
				$fila = array('estado' => 'pago_pendiente', 'id_venta' => null, 'id_venta_espera' => $res['id_venta_espera'], 'folio' => null, 'total' => $res['total']);
			} else {
				$res = $this->pedidoPagado($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $medio, $detalle, $b);
				$fila = array('estado' => 'registrado', 'id_venta' => $res['id_venta'], 'id_venta_espera' => null, 'folio' => $res['folio'], 'total' => $res['total']);
			}
			$res = array('uuid' => $uuid, 'numero' => $numero, 'pago' => $pago, 'estado' => $fila['estado']) + $res;
			$db->query('INSERT INTO totem_pedido_web (uuid, id_integracion, numero, pago, medio, estado, id_venta, id_venta_espera, folio, total, cuerpo, respuesta)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?::jsonb, ?::jsonb)
				ON CONFLICT (uuid) DO UPDATE SET estado = EXCLUDED.estado, id_venta = EXCLUDED.id_venta, id_venta_espera = EXCLUDED.id_venta_espera,
					folio = EXCLUDED.folio, total = EXCLUDED.total, cuerpo = EXCLUDED.cuerpo, respuesta = EXCLUDED.respuesta, actualizado = now()',
				array($uuid, (int)$i->id_integracion, $numero, $pago, $pago === 'pagado' ? $medio : null, $fila['estado'], $fila['id_venta'],
					$fila['id_venta_espera'], $fila['folio'], (int)$fila['total'], json_encode($cuerpo, JSON_UNESCAPED_UNICODE),
					json_encode($res, JSON_UNESCAPED_UNICODE)));
			return $res + array('duplicado' => false);
		} catch (Exception $e) {
			// Lo que no se pudo registrar queda anotado (para la pantalla); el mismo uuid se puede volver a enviar
			try {
				$db->query("INSERT INTO totem_pedido_web (uuid, id_integracion, numero, pago, estado, total, cuerpo, respuesta)
					VALUES (?, ?, ?, ?, 'error', ?, ?::jsonb, ?::jsonb)
					ON CONFLICT (uuid) DO UPDATE SET estado = 'error', respuesta = EXCLUDED.respuesta, actualizado = now()
					WHERE totem_pedido_web.estado = 'error'",
					array($uuid, (int)$i->id_integracion, $numero, $pago, isset($b['monto']) ? (int)$b['monto'] : 0,
						json_encode(array('detalle' => $detalle), JSON_UNESCAPED_UNICODE),
						json_encode(array('error' => $e->getMessage(), 'codigo' => $e->getCode()), JSON_UNESCAPED_UNICODE)));
			} catch (Throwable $e2) {
				log_message('error', 'Totem_resto: no se anotó el error del pedido ' . $uuid . ': ' . $e2->getMessage());
			}
			throw $e;
		} finally {
			$db->query('SELECT pg_advisory_unlock(hashtext(?))', array($clave));
		}
	}

	private function pedidoPagado($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $medio, $detalle, $b)
	{
		$monto = isset($b['monto']) && is_numeric($b['monto']) ? (int)$b['monto'] : 0;
		if ($monto <= 0) throw new Exception('Falta el monto cobrado', 400);
		$motivo = $this->revisarToken(isset($b['cotizacion_token']) ? $b['cotizacion_token'] : '', (int)$i->id_integracion, $detalle, $monto);
		if ($motivo !== null) throw new Exception('No se registra el pedido: ' . $motivo . '. Revisa el cobro en el tótem.', 409);
		$this->CI->load->model('Mcaja');
		$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], (int)$i->id_usuario_web, 0);
		$idTdoc = $cfg['id_tdocumento'] ?: $this->documentoPorDefecto($cat);
		$idFpago = (int)$cfg['formas_pago'][$medio] ?: (int)$cfg['formas_pago']['tarjeta'];
		if ($idFpago <= 0) throw new Exception('Falta elegir la forma de pago del tótem (Herramientas > Integraciones > Tótem)', 409);
		$token = 'totem_' . substr(sha1($uuid), 0, 40);
		// Reintento después de una venta ya grabada (se cortó la respuesta): se devuelve esa venta
		$ya = $db->query('SELECT t.id_venta FROM caja_venta_token t WHERE t.token = ? AND t.id_venta IS NOT NULL', array($token));
		$ya = $ya ? $ya->row() : null;
		if ($ya) {
			$v = $db->query('SELECT id_venta, COALESCE(folio, 0) AS folio, COALESCE(total, 0) AS total FROM venta WHERE id_venta = ?', array((int)$ya->id_venta))->row();
			$r = array('id_venta' => (int)$v->id_venta, 'folio' => (int)$v->folio, 'total' => (int)$v->total, 'dte' => null, 'comanda' => array());
		} else {
			$p = array(
				'id_mesa' => 0,
				'id_tdocumento' => $idTdoc,
				'id_lprecio' => $cfg['id_lprecio'] ?: (int)$cat['config']['id_lprecio_publico'],
				'id_cliente' => 0,
				'descuento' => 0,
				'propina' => 0,
				'observacion' => trim('Tótem' . ($numero !== '' ? ' ' . $numero : '') . ($obs !== '' ? ' · ' . $obs : '')),
				'retira' => $nombre !== '' ? $nombre : ($numero !== '' ? 'Tótem ' . $numero : ''),
				'detalle' => $detalle,
				'pagos' => array(array('id_fpago' => $idFpago, 'monto' => $monto)),
				'token' => $token,
				'numero_atencion_externo' => $numero,
				'origen_web' => 'totem',
			);
			// La lista del tótem es la autorizada para esta "sesión" (Mcaja::exigirLista)
			$this->CI->session->set_userdata(Mcaja::SESION_LISTA, (int)$p['id_lprecio']);
			try {
				$r = $this->CI->Mcaja->registrarVenta($caja, (int)$i->id_usuario_web, $this->rolUsuario($db, (int)$i->id_usuario_web), $p);
			} catch (Exception $e) {
				if (strpos($e->getMessage(), 'Falta pagar') === 0 || strpos($e->getMessage(), 'Solo se puede dar vuelto') === 0) {
					throw new Exception('El total del pedido cambió después de cobrarlo en el tótem (' . $e->getMessage() . '). Atiéndelo en la caja.', 409);
				}
				throw $e;
			}
		}
		$idVenta = (int)$r['id_venta'];
		$comandas = $this->comandasPapel($r['comanda'], $idVenta, $numero, $nombre);
		$doc = $this->CI->Mcaja->documento($idVenta);
		$papel = isset($b['papel']) && (int)$b['papel'] === 58 ? 58 : 80;
		$this->CI->load->library('Ticket_local');
		$ops = $doc ? $this->CI->ticket_local->operaciones($doc, $papel, $this->CI->Mcaja->comandaDibujada()) : array();
		$dte = isset($r['dte']) && is_array($r['dte']) ? $r['dte'] : null;
		$v = $doc ? $doc['venta'] : null;
		return array(
			'id_venta' => $idVenta,
			'folio' => $v ? (int)$v->folio : (int)$r['folio'],
			'total' => $v ? (int)$v->total : (int)$r['total'],
			'numero_atencion' => $v && !empty($v->numero_atencion_web) ? (string)$v->numero_atencion_web : $numero,
			'documento' => array(
				'tipo' => $v ? (string)$v->nombre_tdocumento : '',
				'folio' => $v ? (int)$v->folio : (int)$r['folio'],
				'dte' => !$doc || empty($doc['electronico']) ? 'no_aplica' : (!empty($doc['emitido']) ? 'emitido' : 'pendiente'),
				'mensaje_dte' => $dte && empty($dte['ok']) && !empty($dte['error']) ? (string)$dte['error'] : '',
				'papel' => $papel,
				'operaciones' => $ops,
			),
			'comandas' => $comandas,
		);
	}

	private function pedidoEnCaja($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $detalle)
	{
		$this->CI->load->model('Mcaja');
		$c = $this->CI->Mcaja->cotizarDetalle($cfg['id_lprecio'], $detalle, $cfg['id_tdocumento']);
		$nombres = array();
		$ids = array_values(array_unique(array_column($detalle, 'id_producto')));
		foreach ($db->query('SELECT id_producto, nombre_producto FROM producto WHERE id_producto IN ?', array($ids))->result() as $p) {
			$nombres[(int)$p->id_producto] = (string)$p->nombre_producto;
		}
		$precios = array();
		foreach ($c['lineas'] as $l) {
			if (!isset($precios[$l['id_producto']])) $precios[$l['id_producto']] = (int)$l['unitario'];
		}
		$lineas = array();
		foreach ($detalle as $l) {
			$lineas[] = array('id_producto' => $l['id_producto'], 'nombre' => isset($nombres[$l['id_producto']]) ? $nombres[$l['id_producto']] : 'Producto ' . $l['id_producto'],
				'precio' => isset($precios[$l['id_producto']]) ? $precios[$l['id_producto']] : 0, 'cantidad' => $l['cantidad'],
				'agregados' => $l['agregados'], 'extras' => array(), 'nota' => $l['nota']);
		}
		$etiqueta = 'Tótem' . ($numero !== '' ? ' ' . $numero : '');
		$this->CI->load->model('Mventasespera');
		$e = $this->CI->Mventasespera->crear($caja, (int)$i->id_usuario_web, array(
			'uid' => 'totem_' . substr(sha1($uuid), 0, 36),
			'nombre' => $etiqueta . ($nombre !== '' ? ' · ' . $nombre : '') . ' (paga en caja)',
			'lineas' => $lineas,
			'total' => $c['total'],
			'observacion' => trim($etiqueta . ($nombre !== '' ? ' · ' . $nombre : '') . ($obs !== '' ? ' · ' . $obs : '')),
			'id_tdocumento' => $cfg['id_tdocumento'],
			'id_lprecio' => $cfg['id_lprecio'],
		), 'totem');
		return array('id_venta_espera' => (int)$e['id'], 'total' => (int)$c['total'],
			'mensaje' => 'Paga en la caja: ' . $etiqueta . ' por $' . number_format($c['total'], 0, ',', '.'));
	}

	private function rolUsuario($db, $idUsuario)
	{
		$r = $db->query('SELECT COALESCE(id_rol, 0) AS id_rol FROM usuario WHERE id_usuario = ?', array((int)$idUsuario))->row();
		return $r ? (int)$r->id_rol : 0;
	}

	/**
	 * La caja abierta del usuario del tótem; la abre con el primer pedido del día. La de un día anterior se cierra sola
	 * (sin efectivo: lo cobrado con tarjeta queda como lo dice el sistema); si no se puede, se sigue usando.
	 */
	public function cajaTotem($db, $i)
	{
		$idUsuario = (int)$i->id_usuario_web;
		if ($idUsuario <= 0) throw new Exception('Falta elegir el usuario del tótem "' . $i->nombre . '" (Herramientas > Integraciones > Tótem)', 409);
		if (!$db->query('SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array($idUsuario))->row()) {
			throw new Exception('El usuario del tótem ya no está vigente (Herramientas > Integraciones > Tótem)', 409);
		}
		$this->CI->load->model('Mcaja');
		$caja = $this->CI->Mcaja->cajaAbierta($idUsuario);
		if ($caja && substr((string)$caja->fecha, 0, 10) < date('Y-m-d')) {
			try {
				// Las mismas reglas de Caja::cerrar (sin la de mesas: el tótem no atiende mesas)
				if ($this->CI->Mcaja->dteQueImpidenCierre($caja->id_caja)) throw new Exception('tiene documentos pendientes de envío al SII');
				$this->CI->load->model('Mventasespera');
				if ($this->CI->Mventasespera->disponible() && $this->CI->Mventasespera->bloqueanCierre($caja->id_caja)) {
					throw new Exception('tiene pedidos con pago en caja sin cobrar (ventas en espera)');
				}
				$this->CI->Mcaja->cerrarCaja($caja, $idUsuario, 0, 0, array(), array());
				log_message('info', '[TOTEM] caja ' . (int)$caja->id_caja . ' del tótem ' . (int)$i->id_integracion . ' cerrada al cambiar el día');
				$caja = null;
			} catch (Throwable $e) {
				log_message('error', '[TOTEM] no se cerró sola la caja ' . (int)$caja->id_caja . ' del tótem ' . (int)$i->id_integracion . ': ' . $e->getMessage());
			}
		}
		if (!$caja) {
			try {
				$this->CI->Mcaja->abrirCaja($idUsuario, 0, (int)$i->id_control_caja);
			} catch (Exception $e) {
				throw new Exception('No se pudo abrir la caja del tótem: ' . $e->getMessage() . ' (Herramientas > Integraciones > Tótem)', 409);
			}
			$caja = $this->CI->Mcaja->cajaAbierta($idUsuario);
			if (!$caja) throw new Exception('No se pudo abrir la caja del tótem', 409);
		}
		return $caja;
	}

	/**
	 * Comandas en papel de la venta (los destinos con "Papel" o "Papel y monitor"; los de solo monitor tienen
	 * sin_impresion y no salen). No hay un navegador abierto: van a la cola del agente de impresión (Mcola_impresion),
	 * como las de la app de garzones. Sin agente, se intentan directo a la impresora.
	 */
	private function comandasPapel($lineas, $idVenta, $numero, $nombre)
	{
		if (!is_array($lineas) || !$lineas) return array();
		$texto = function ($v, $max) { return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $max); };
		$limpias = array();
		foreach ($lineas as $l) {
			if (empty($l['id_producto'])) continue;
			$ag = array();
			foreach ((isset($l['agregados']) && is_array($l['agregados'])) ? $l['agregados'] : array() as $a) {
				$a = $texto($a, 80);
				if ($a !== '') $ag[] = $a;
			}
			$limpias[] = array('id_producto' => (int)$l['id_producto'], 'nombre' => $texto(isset($l['nombre']) ? $l['nombre'] : '', 120),
				'cantidad' => max(0, (float)(isset($l['cantidad']) ? $l['cantidad'] : 0)), 'agregados' => $ag,
				'nota' => $texto(isset($l['nota']) ? $l['nota'] : '', 200));
		}
		// 05-12-2026 (multisucursal): las impresoras y el agente de la sucursal de la caja del tótem
		$sucursal = $this->CI->Mcaja->sucursalDeVenta($idVenta);
		$this->CI->Mcaja->usarSucursalImpresion($sucursal > 0 ? $sucursal : null);
		$destinos = $this->CI->Mcaja->destinosComanda(array_column($limpias, 'id_producto'));
		$rutas = $this->CI->Mcaja->rutasComanda(array_column($limpias, 'id_producto'));
		$this->CI->Mcaja->usarSucursalImpresion(null);
		$grupos = array();
		$agregar = function ($d, $l) use (&$grupos) {
			if (!isset($grupos[$d['id']])) $grupos[$d['id']] = array('nombre' => $d['nombre'], 'destino' => $d, 'lineas' => array());
			$grupos[$d['id']]['lineas'][] = $l;
		};
		foreach ($limpias as $l) {
			$pid = $l['id_producto'];
			$principal = isset($destinos[$pid]) ? $destinos[$pid] : null;
			$segundo = isset($rutas['segundo'][$pid]) ? $rutas['segundo'][$pid] : null;
			if ($segundo && $principal && $segundo['id'] === $principal['id']) $segundo = null;
			if ($principal) $agregar($principal, $l);
			if ($segundo) $agregar($segundo, $l);
		}
		if (!$grupos) return array();
		$doc = $this->CI->Mcaja->documento($idVenta);
		$venta = $doc ? $doc['venta'] : null;
		$this->CI->load->library('Comanda_impresion');
		$this->CI->load->model('Mcola_impresion');
		$conAgente = false;
		try {
			$this->CI->Mcola_impresion->conectar(null, false);
			$conAgente = $this->CI->Mcola_impresion->hayAgenteActivo();
		} catch (Throwable $e) {
			log_message('error', 'Totem_resto: cola de impresión: ' . $e->getMessage());
		}
		$res = array();
		foreach ($grupos as $g) {
			try {
				$bytes = $this->CI->comanda_impresion->armar($g, $venta, 'Pedido del tótem' . ($numero !== '' ? ' ' . $numero : ''), '', null);
				if ($conAgente) {
					$d = $g['destino'];
					$ipOk = Comanda_impresion::ipPermitida(trim((string)$d['ip']), $d['puerto']);
					$this->CI->Mcola_impresion->encolar($g['nombre'], Mcola_impresion::nombreImpresora($d['ruta_windows']),
						$ipOk ? trim((string)$d['ip']) : '', $ipOk ? (int)$d['puerto'] : 0, $bytes, $sucursal > 0 ? $sucursal : null);
					$ok = true;
					$detalle = 'en cola para el agente';
				} else {
					list($ok, $detalle) = $this->CI->comanda_impresion->enviar($g['destino'], $bytes);
				}
			} catch (Throwable $e) {
				$ok = false;
				$detalle = $e->getMessage();
			}
			if (!$ok) log_message('error', '[TOTEM] comanda de la venta ' . (int)$idVenta . ' a ' . $g['nombre'] . ': ' . $detalle);
			$res[] = array('destino' => $g['nombre'], 'ok' => (bool)$ok, 'detalle' => (string)$detalle);
		}
		return $res;
	}

	// =====================================================================
	// Estados
	// =====================================================================

	/** Un pedido (para reintentos y reconciliación). */
	public function estado($db, $i, $uuid)
	{
		$this->exigir($db);
		$r = $this->estadosDe($db, $i, 'AND t.uuid = ?', array((string)$uuid));
		if (!$r) throw new Exception('Pedido no encontrado', 404);
		return $r[0];
	}

	/** Pedidos de los últimos 2 días; con $desde, solo los que cambiaron desde ese momento. */
	public function estados($db, $i, $desde = '')
	{
		$this->exigir($db);
		$lista = $this->estadosDe($db, $i, "AND t.creado > now() - interval '" . self::DIAS_ESTADOS . " days'", array());
		$t = $desde !== '' ? strtotime($desde) : false;
		if ($t !== false) {
			$lista = array_values(array_filter($lista, function ($p) use ($t) { return strtotime($p['actualizado']) >= $t; }));
		}
		return array('pedidos' => $lista, 'hora' => date('c'));
	}

	private function estadosDe($db, $i, $filtro, $binds)
	{
		$hayKds = $db->query("SELECT to_regclass('public.kds_comanda_web') IS NOT NULL AS hay")->row();
		$hayKds = $hayKds && ($hayKds->hay === 't' || $hayKds->hay === true);
		$hayEspera = $db->query("SELECT to_regclass('public.caja_venta_espera') IS NOT NULL AS hay")->row();
		$hayEspera = $hayEspera && ($hayEspera->hay === 't' || $hayEspera->hay === true);
		$kds = $hayKds ? "(SELECT k.kds_estado FROM kds_comanda_web k WHERE k.external_id = 'resto-v-' || t.id_venta AND k.kds_estado IS NOT NULL
				ORDER BY k.actualizado DESC LIMIT 1)" : 'NULL';
		$esp = $hayEspera ? '(SELECT e.estado FROM caja_venta_espera e WHERE e.id_venta_espera = t.id_venta_espera)' : 'NULL';
		$filas = $db->query("SELECT t.uuid, COALESCE(t.numero, '') AS numero, t.pago, t.estado, t.id_venta, t.id_venta_espera, t.folio, t.total,
				to_char(t.actualizado AT TIME ZONE '" . self::TZ . "', 'YYYY-MM-DD\"T\"HH24:MI:SS') AS actualizado,
				(v.id_venta IS NOT NULL AND upper(COALESCE(v.mensaje_pedido, '')) LIKE 'ANULADA%') AS anulada,
				$kds AS kds, $esp AS espera,
				COALESCE(t.respuesta->>'error', '') AS error
			FROM totem_pedido_web t LEFT JOIN venta v ON v.id_venta = t.id_venta
			WHERE t.id_integracion = ? $filtro ORDER BY t.creado", array_merge(array((int)$i->id_integracion), $binds))->result();
		$res = array();
		foreach ($filas as $f) {
			$estado = $this->estadoActual($f);
			if ($estado !== $f->estado) {
				$db->query('UPDATE totem_pedido_web SET estado = ?, actualizado = now() WHERE uuid = ?', array($estado, $f->uuid));
				$f->actualizado = date('Y-m-d\TH:i:s');
			}
			$res[] = array('uuid' => (string)$f->uuid, 'numero' => (string)$f->numero, 'pago' => (string)$f->pago, 'estado' => $estado,
				'id_venta' => $f->id_venta === null ? null : (int)$f->id_venta, 'folio' => $f->folio === null ? null : (int)$f->folio,
				'id_venta_espera' => $f->id_venta_espera === null ? null : (int)$f->id_venta_espera, 'total' => (int)$f->total,
				'error' => (string)$f->error, 'actualizado' => (string)$f->actualizado);
		}
		return $res;
	}

	/**
	 * registrado → en_preparacion → listo → entregado (lo que marca el monitor de cocina); anulado si se anuló la venta.
	 * Pago en caja: pago_pendiente → en_caja (el cajero la sacó de la espera para cobrarla) o anulado.
	 */
	private function estadoActual($f)
	{
		if ($f->estado === 'error') return 'error';
		if ($f->pago === 'caja') {
			if ($f->espera === 'anulada') return 'anulado';
			if ($f->espera === 'recuperada') return 'en_caja';
			return 'pago_pendiente';
		}
		if ($f->anulada === 't' || $f->anulada === true) return 'anulado';
		$k = (string)$f->kds;
		if ($k === 'delivered' || $k === 'completed') return 'entregado';
		if ($k === 'ready') return 'listo';
		if (in_array($k, array('preparing', 'in_progress', 'accepted', 'started'), true)) return 'en_preparacion';
		return 'registrado';
	}

	private function texto($v, $max)
	{
		return is_scalar($v) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string)$v)), 0, $max) : '';
	}
}
