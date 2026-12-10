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
 * Formas de pago (05-12-2026): débito, crédito y QR (cada uno con su forma de pago; sin ella no se ofrece) y pago en caja;
 * cada tótem puede cobrar con una máquina de Pago electrónico de DataRestoWeb (cobroIniciar / cobroEstado, más abajo) y
 * los pedidos pagados pueden pasar directo a «En preparación».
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
	const GRACIA_REGISTRO = 86400;     // 05-12-2026: un pedido ya cobrado se registra hasta 24 h después (reintentos de TotemOne)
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
		// 05-12-2026: pagados directo a «En preparación» (migración 20261205200000; sin ella, no)
		$prep = $this->conPagos($db) ? '(totem_pagados_preparacion_web IS TRUE)' : 'false';
		$r = $db->query('SELECT (usar_totem_web IS TRUE) AS activo, COALESCE(id_lprecio_totem_web, 0) AS id_lprecio,
			COALESCE(id_tdocumento_totem_web, 0) AS id_tdocumento, COALESCE(totem_formas_pago_web::text, \'\') AS formas, ' . $prep . ' AS preparacion
			FROM configuracion ORDER BY 1 LIMIT 1')->row();
		$formas = $r ? json_decode((string)$r->formas, true) : null;
		$pagos = $this->pagosDeConfig(is_array($formas) ? $formas : array());
		return array(
			'activo' => $r && ($r->activo === 't' || $r->activo === true),
			'id_lprecio' => $r ? (int)$r->id_lprecio : 0,
			'id_tdocumento' => $r ? (int)$r->id_tdocumento : 0,
			// Como antes del 05-12-2026: con qué forma de pago queda lo pagado con tarjeta y con QR
			'formas_pago' => array('tarjeta' => $pagos['debito'] ?: $pagos['credito'], 'qr' => $pagos['qr']),
			'pagos' => $pagos,
			'preparacion' => $r && ($r->preparacion === 't' || $r->preparacion === true),
		);
	}

	/** Pantalla: configuración, listas, documentos, formas de pago, familias y productos con su visibilidad. */
	public function datosPantalla($db, $idUsuario, $idRol)
	{
		$cfg = $this->config($db);
		$this->CI->load->model('Mcaja');
		$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], $idUsuario, $idRol);
		$vis = $this->visibilidad($db);
		// 05-12-2026 (combos y tamaños): TotemOne vende menús y promos (con lo que se elige); los que no se pueden armar en el
		// tótem siguen en la caja. Un TotemOne anterior no los recibe (ver catalogo()).
		$excluidos = $this->excluidos($cat, true);
		$sinStock = !empty($cat['sin_stock']) ? array_flip($cat['sin_stock']) : array();
		foreach ($cat['menus'] as $m) {
			$idM = (int)$m['id_producto'];
			if (!isset($excluidos[$idM]) && $this->gruposMenu($m, $sinStock) === null) $excluidos[$idM] = 'menú que hay que armar en la caja (repite productos o no tiene stock)';
		}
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
			// 05-12-2026: máquinas de Pago electrónico para cobrar desde el tótem
			'con_pagos' => $this->conPagos($db),
			'maquinas' => $this->conPagos($db) ? $this->maquinasPantalla($db) : array(),
		);
	}

	/** Tótems vinculados con su usuario, su caja y la caja abierta (o el aviso de la que no se pudo cerrar). */
	private function integracionesTotem($db)
	{
		$res = array();
		$maq = $this->conPagos($db) ? 'COALESCE(i.id_pago_electronico_web, 0)' : '0';
		foreach ($db->query("SELECT i.id_integracion, i.nombre, COALESCE(i.id_control_caja, 0) AS id_control_caja, COALESCE(i.id_usuario_web, 0) AS id_usuario, $maq AS id_maquina,
				(SELECT to_char(c.fecha_movimiento, 'DD-MM-YYYY HH24:MI') FROM caja c WHERE c.cerrada IS NOT TRUE AND c.id_usuario = i.id_usuario_web
					AND c.nombre_computador = 'CAJA WEB' ORDER BY c.id_caja DESC LIMIT 1) AS caja_abierta,
				(SELECT count(*) FROM totem_pedido_web t WHERE t.id_integracion = i.id_integracion AND t.creado > now() - interval '1 day') AS pedidos_dia
			FROM integracion_web i WHERE i.tipo = 'totem' AND i.activo IS TRUE AND i.revocado IS NULL ORDER BY i.id_integracion")->result() as $r) {
			$res[] = array('id' => (int)$r->id_integracion, 'nombre' => (string)$r->nombre, 'id_control_caja' => (int)$r->id_control_caja,
				'id_usuario' => (int)$r->id_usuario, 'caja_abierta' => (string)$r->caja_abierta, 'pedidos_dia' => (int)$r->pedidos_dia,
				'id_maquina' => (int)$r->id_maquina);
		}
		return $res;
	}

	public function guardarConfig($db, $p)
	{
		$this->exigir($db);
		$si = function ($v) { return !empty($v) && $v !== 'false' && $v !== '0'; };
		$activo = $si(isset($p['activo']) ? $p['activo'] : null);
		if (isset($p['fpago_debito']) || isset($p['fpago_credito'])) {
			// 05-12-2026: débito, crédito y QR con su forma de pago (0 = no se ofrece) y pago en caja
			$formas = array('debito' => max(0, (int)$p['fpago_debito']), 'credito' => max(0, (int)(isset($p['fpago_credito']) ? $p['fpago_credito'] : 0)),
				'qr' => max(0, (int)(isset($p['fpago_qr']) ? $p['fpago_qr'] : 0)), 'caja' => $si(isset($p['pago_caja']) ? $p['pago_caja'] : null));
		} else {
			// Pantalla anterior (tarjeta y QR): se guarda como se leía entonces
			$t = max(0, (int)(isset($p['fpago_tarjeta']) ? $p['fpago_tarjeta'] : 0));
			$formas = array('debito' => $t, 'credito' => $t, 'qr' => max(0, (int)(isset($p['fpago_qr']) ? $p['fpago_qr'] : 0)) ?: $t, 'caja' => true);
		}
		$formas['tarjeta'] = $formas['debito'] ?: $formas['credito'];
		if ($activo && !$formas['debito'] && !$formas['credito'] && !$formas['qr'] && !$formas['caja']) {
			throw new Exception('Elige al menos una forma de pago para el tótem: débito, crédito, QR o pago en caja', 400);
		}
		foreach (array('debito', 'credito', 'qr') as $k) {
			if ($formas[$k] > 0 && !$db->query('SELECT 1 FROM fpago WHERE id_fpago = ?', array($formas[$k]))->row()) {
				throw new Exception('La forma de pago elegida para ' . self::MEDIOS_TEXTO[$k] . ' no existe', 400);
			}
		}
		$db->query('UPDATE configuracion SET usar_totem_web = ?, id_lprecio_totem_web = ?, id_tdocumento_totem_web = ?, totem_formas_pago_web = ?::jsonb',
			array($activo, (int)$p['id_lprecio'] ?: null, (int)$p['id_tdocumento'] ?: null, json_encode($formas)));
		if (array_key_exists('preparacion', $p) && $this->conPagos($db)) {
			$db->query('UPDATE configuracion SET totem_pagados_preparacion_web = ?', array($si($p['preparacion'])));
		}
		return $this->config($db);
	}

	/** Usuario y caja con que vende un tótem vinculado. */
	public function guardarCajaTotem($db, $idIntegracion, $idUsuario, $idControlCaja, $idMaquina = null)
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
		// 05-12-2026: la máquina de Pago electrónico con que cobra el tótem (0 = la de TotemOne)
		if ($idMaquina !== null && $this->conPagos($db)) {
			$idMaquina = max(0, (int)$idMaquina);
			if ($idMaquina > 0) {
				$f = $this->conMaquinas($db) ? $this->filasMaquina($db, 'WHERE id_pago_electronico_web = ?', array($idMaquina)) : array();
				if (!$f) throw new Exception('La máquina de pago no existe', 404);
				$m = $this->filaMaquina($f[0]);
				if (!$m['ok']) throw new Exception('La máquina ' . $m['nombre'] . ': ' . $m['motivo'], 409);
			}
			$db->query("UPDATE integracion_web SET id_pago_electronico_web = ? WHERE id_integracion = ? AND tipo = 'totem'", array($idMaquina ?: null, (int)$idIntegracion));
		}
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

	/**
	 * id_producto => motivo, de lo que no se vende en el tótem (se vende en la caja).
	 * 05-12-2026: con un TotemOne que entiende opciones ($conOpciones) los menús y promos sí van (se arman en el tótem, ver
	 * gruposMenu) y lo marcado «venta según stock» sin stock para 1 unidad no se ofrece.
	 */
	private function excluidos($cat, $conOpciones = false)
	{
		$res = array();
		if (!$conOpciones) foreach ($cat['menus'] as $m) $res[(int)$m['id_producto']] = 'menú (se elige en la caja)';
		foreach ($cat['sushis'] as $s) $res[(int)$s['id_producto']] = 'promo armable (se arma en la caja)';
		$sinStock = $conOpciones && !empty($cat['sin_stock']) ? array_flip($cat['sin_stock']) : array();
		foreach ($cat['productos'] as $p) {
			$id = (int)$p['id_producto'];
			if (isset($res[$id])) continue;
			if (!empty($p['fraccion']) || !empty($p['pedir_cantidad'])) $res[$id] = 'se vende por cantidad libre (kilo, porción)';
			elseif ((float)$p['precio'] <= 0) $res[$id] = 'sin precio en la lista del tótem';
			elseif (isset($sinStock[$id])) $res[$id] = 'sin stock';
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
	 * 05-12-2026: todas las imágenes del producto (URL absolutas, la favorita primero; la favorita es la de "imagen").
	 * Solo se busca la galería si el producto tiene favorita: sin favorita no hay imágenes (ImagenProducto lo asegura).
	 */
	private function imagenesProducto($idProducto, $favorita)
	{
		if (!$favorita) return array();
		if (!class_exists('ImagenProducto', false)) require_once APPPATH . 'controllers/ImagenProducto.php';
		if (!method_exists('ImagenProducto', 'galeria')) return array($favorita);
		$res = array($favorita);
		foreach (ImagenProducto::galeria(ImagenProducto::carpetaSesion($this->CI->session), $idProducto) as $g) $res[] = $g['url'];
		return $res;
	}

	/**
	 * Lo que ve el tótem. version: huella del contenido (si el tótem ya la tiene, responde sin_cambios).
	 * Los agregados de cada producto son un grupo de opciones sin costo (hasta el máximo del producto).
	 * 05-12-2026 (combos y tamaños; $capacidades = las que declara TotemOne, ver ApiTotem::catalogo): con «opciones»
	 *  - los agregados van en un grupo por categoría, con el mínimo y el máximo del producto (Carta > Agregados);
	 *  - los menús y promos van con un grupo por cada categoría a elegir (opciones «m<id>», con su costo adicional); lo fijo
	 *    no se pregunta (se completa al registrar, resolverOpciones);
	 *  - los grupos de tamaños (Carta > Tamaños) van como UN producto con «Tamaño» para elegir (opciones «v<id_producto>»,
	 *    con la diferencia de precio). Si los tamaños tienen distintos agregados, van separados, como siempre;
	 *  - lo que no tiene stock para 1 unidad (venta según stock) no se ofrece.
	 * Sin «opciones» (TotemOne anterior), exactamente lo de antes.
	 */
	public function catalogo($db, $idUsuario, $idRol, $version = '', $capacidades = array())
	{
		$conOpciones = in_array('opciones', is_array($capacidades) ? $capacidades : array(), true);
		$cfg = $this->config($db);
		$this->CI->load->model('Mcaja');
		$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], $idUsuario, $idRol);
		$vis = $this->visibilidad($db);
		$excluidos = $this->excluidos($cat, $conOpciones);
		$agregados = array();
		foreach ($cat['agregados'] as $a) $agregados[(int)$a['id_producto_maestro']][] = $a;
		$menus = array();
		if ($conOpciones) foreach ($cat['menus'] as $m) $menus[(int)$m['id_producto']] = $m;
		$sinStock = $conOpciones && !empty($cat['sin_stock']) ? array_flip($cat['sin_stock']) : array();
		$familias = array();
		foreach ($cat['familias'] as $f) {
			$id = (int)$f['id_familia'];
			$v = isset($vis['familias'][$id]) ? $vis['familias'][$id] : array('visible' => true, 'orden' => null);
			if (!$v['visible']) continue;
			$familias[$id] = array('id' => $id, 'nombre' => (string)$f['nombre_familia'], 'orden' => $v['orden']);
		}
		$productos = array();
		$conProductos = array();
		$porVariante = array();   // 05-12-2026: id del grupo de tamaños => [índices en $productos]
		$firmas = array();        // 05-12-2026: índice => lo que tiene que ser igual entre tamaños para juntarlos
		foreach ($cat['productos'] as $p) {
			$id = (int)$p['id_producto'];
			$fam = (int)$p['id_familia'];
			if (isset($excluidos[$id])) continue;
			$visible = array_key_exists($id, $vis['productos']) ? $vis['productos'][$id] : isset($familias[$fam]);
			if (!$visible || !isset($familias[$fam])) continue;
			$grupos = array();
			if (isset($menus[$id])) {
				// 05-12-2026: menú o promo: un grupo por cada categoría a elegir; si no se puede armar en el tótem, no va
				$gm = $this->gruposMenu($menus[$id], $sinStock);
				if ($gm === null) continue;
				$grupos = $gm;
			} elseif ($conOpciones) {
				$grupos = $this->gruposAgregadosTotem($p, isset($agregados[$id]) ? $agregados[$id] : array(), $cat, $sinStock);
				if ($grupos === null) continue;   // una categoría obligatoria sin nada disponible
			} else {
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
			}
			$productos[] = array('id' => $id, 'id_familia' => $fam, 'nombre' => (string)$p['nombre'], 'precio' => (int)round((float)$p['precio']),
				'exento' => !empty($p['exento']), 'imagen' => $p['imagen'] ?: null, 'imagenes' => $this->imagenesProducto($id, $p['imagen']),
				'codigo' => (string)$p['cbarra'], 'grupos' => $grupos);
			if ($conOpciones && !empty($p['id_variante_grupo']) && !isset($menus[$id])) {
				$k = count($productos) - 1;
				$porVariante[(int)$p['id_variante_grupo']][] = $k;
				$firmas[$k] = $this->firmaVariante($p, isset($agregados[$id]) ? $agregados[$id] : array(), $cat);
			}
			$conProductos[$fam] = true;
		}
		// 05-12-2026: tamaños: los productos de un mismo grupo (2 o más en el tótem, con los mismos agregados) van juntos
		if ($porVariante) {
			$productos = $this->juntarVariantes($productos, $porVariante, $firmas, $cat);
			$conProductos = array();
			foreach ($productos as $pj) $conProductos[$pj['id_familia']] = true;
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

	/**
	 * 05-12-2026: agregados de un producto para el tótem que entiende opciones. Sin categorías en uso (Configuraciones >
	 * «Categorías de agregados» apagada y sin reglas propias del producto) es el mismo grupo «Agregados» de siempre. Con
	 * categorías: un grupo por categoría (en su orden; los sin categoría al final) con su mínimo y máximo. null = una
	 * categoría obligatoria no tiene nada disponible (el producto no se ofrece).
	 */
	private function gruposAgregadosTotem($p, $ags, $cat, $sinStock)
	{
		$id = (int)$p['id_producto'];
		$max = (int)$p['max_agregados'];
		if ($max === 0 || !$ags) return array();
		$conExtras = !empty($p['extras']);
		$reglas = array();
		$todas = isset($cat['reglas_agregados']) ? (array)$cat['reglas_agregados'] : array();
		if (isset($todas[(string)$id])) foreach ((array)$todas[(string)$id] as $c => $r) $reglas[(int)$c] = (array)$r;
		$usaCat = !empty($cat['config']['agregados_categorias']) || $reglas;
		$maxCat = !empty($cat['config']['agregados_categorias']) ? (int)$cat['config']['max_categoria_agregados'] : 0;
		$opcion = function ($a) use ($conExtras) { return array('id' => (int)$a['id_agregado'], 'nombre' => (string)$a['nombre'], 'precio' => $conExtras ? 0 : (int)$a['valor']); };
		if (!$usaCat) {
			$opciones = array();
			foreach ($ags as $a) if (!isset($sinStock[(int)$a['id_producto']])) $opciones[] = $opcion($a);
			if (!$opciones) return array();
			return array(array('id' => 'ag-' . $id, 'nombre' => 'Agregados', 'min' => 0, 'max' => $max < 0 ? count($opciones) : min($max, count($opciones)),
				'opciones' => $opciones));
		}
		$porCat = array();
		foreach ($ags as $a) $porCat[(int)$a['id_categoria']][] = $a;
		$orden = array();
		foreach ($cat['categorias_agregados'] as $c) if (isset($porCat[(int)$c['id']])) $orden[(int)$c['id']] = (string)$c['nombre'];
		foreach ($porCat as $c => $x) if (!isset($orden[$c])) $orden[$c] = '';   // sin categoría o categoría inactiva: al final
		$grupos = array();
		foreach ($orden as $c => $nombre) {
			$opciones = array();
			foreach ($porCat[$c] as $a) if (!isset($sinStock[(int)$a['id_producto']])) $opciones[] = $opcion($a);
			$r = isset($reglas[$c]) ? $reglas[$c] : array('min' => 0, 'max' => 0);
			$min = min((int)$r['min'], count($porCat[$c]));
			if (!$opciones) {
				if ($min > 0) return null;
				continue;
			}
			$tope = (int)$r['max'] > 0 ? (int)$r['max'] : ($c > 0 ? $maxCat : 0);
			if ($max > 0) $tope = $tope > 0 ? min($tope, $max) : $max;
			$tope = $tope > 0 ? min($tope, count($opciones)) : count($opciones);
			$min = min($min, $tope);
			$grupos[] = array('id' => 'ag-' . $id . '-c' . $c, 'nombre' => $nombre !== '' ? $nombre : 'Agregados', 'min' => $min, 'max' => $tope, 'opciones' => $opciones);
		}
		return $grupos;
	}

	/**
	 * 05-12-2026: un menú o promo en el tótem: un grupo por cada categoría a elegir (opción «m<id>» con su costo adicional).
	 * Lo fijo (una sola opción con cantidad obligatoria) no se pregunta. null = no se puede armar en el tótem (el tótem elige
	 * cada opción una vez: una categoría que obliga a repetir, o una opción fija o una categoría obligatoria sin stock).
	 */
	private function gruposMenu($m, $sinStock)
	{
		$grupos = array();
		foreach ($m['categorias'] as $c) {
			$ops = $c['opciones'];
			$min = (int)$c['min'];
			$max = (int)$c['max'];
			if (count($ops) === 1 && $min > 0 && $min === $max) {
				if (isset($sinStock[(int)$ops[0]['id_producto']])) return null;
				continue;   // fijo
			}
			$opciones = array();
			foreach ($ops as $o) {
				if (isset($sinStock[(int)$o['id_producto']])) continue;
				$opciones[] = array('id' => 'm' . (int)$o['id'], 'nombre' => (string)$o['nombre'], 'precio' => max(0, (int)$o['adicional']));
			}
			$min = !empty($c['estricto']) ? $min : 0;
			if ($min > count($opciones)) return null;
			if (!$opciones) continue;
			$tope = $max > 0 ? min($max, count($opciones)) : count($opciones);
			$nombre = (string)$c['nombre'];
			if (preg_match('/^ELIGE (\d+)$/', $nombre, $x)) $nombre = 'Elige ' . $x[1];
			$grupos[] = array('id' => 'mn-' . (int)$m['id_producto'] . '-' . (int)$c['id'], 'nombre' => $nombre, 'min' => $min, 'max' => max($tope, $min), 'opciones' => $opciones);
		}
		return $grupos;
	}

	/** 05-12-2026: lo que tiene que ser igual entre los tamaños de un grupo para ofrecerlos juntos en el tótem. */
	private function firmaVariante($p, $ags, $cat)
	{
		$f = array();
		foreach ($ags as $a) $f[] = (int)$a['id_producto'] . ':' . (int)$a['valor'] . ':' . (int)$a['id_categoria'];
		sort($f);
		$todas = isset($cat['reglas_agregados']) ? (array)$cat['reglas_agregados'] : array();
		$r = isset($todas[(string)(int)$p['id_producto']]) ? json_encode($todas[(string)(int)$p['id_producto']]) : '';
		return sha1(implode('|', $f) . '#' . (int)$p['max_agregados'] . '#' . (!empty($p['extras']) ? 1 : 0) . '#' . $r . '#' . (!empty($p['exento']) ? 1 : 0));
	}

	/**
	 * 05-12-2026: junta los tamaños de cada grupo en un solo producto del tótem: el más chico (orden, luego precio) es el
	 * producto, con el nombre del grupo, su precio y el grupo «Tamaño» (cada tamaño «v<id_producto>» con la diferencia de
	 * precio). Los agregados son los del más chico (al registrar se cambian por los del tamaño elegido).
	 */
	private function juntarVariantes($productos, $porVariante, $firmas, $cat)
	{
		$infoCat = array();
		foreach ($cat['productos'] as $p) $infoCat[(int)$p['id_producto']] = $p;
		$grupos = array();
		foreach ($cat['variantes'] as $g) $grupos[(int)$g['id']] = $g;
		$quitar = array();
		foreach ($porVariante as $idG => $indices) {
			if (count($indices) < 2 || !isset($grupos[$idG])) continue;
			$firma = null;
			foreach ($indices as $k) {
				if ($firma === null) $firma = $firmas[$k];
				elseif ($firmas[$k] !== $firma) continue 2;   // distintos agregados: van separados, como siempre
			}
			usort($indices, function ($a, $b) use ($productos, $infoCat) {
				$pa = $infoCat[$productos[$a]['id']]; $pb = $infoCat[$productos[$b]['id']];
				return ((int)$pa['orden_variante'] - (int)$pb['orden_variante']) ?: ($productos[$a]['precio'] - $productos[$b]['precio']);
			});
			$base = $indices[0];
			$desde = null;
			foreach ($indices as $k) if ($desde === null || $productos[$k]['precio'] < $desde) $desde = $productos[$k]['precio'];
			$opciones = array();
			foreach ($indices as $k) {
				$p = $productos[$k];
				$etq = trim((string)$infoCat[$p['id']]['variante']);
				$opciones[] = array('id' => 'v' . $p['id'], 'nombre' => $etq !== '' ? $etq : $p['nombre'], 'precio' => $p['precio'] - $desde);
				if ($k !== $base) $quitar[$k] = true;
				if (!$productos[$base]['imagen'] && $p['imagen']) { $productos[$base]['imagen'] = $p['imagen']; $productos[$base]['imagenes'] = $p['imagenes']; }
			}
			$tam = array('id' => 'var-' . $idG, 'nombre' => (string)$grupos[$idG]['titulo'], 'min' => 1, 'max' => 1, 'opciones' => $opciones);
			$productos[$base]['nombre'] = (string)$grupos[$idG]['nombre'];
			$productos[$base]['precio'] = $desde;
			$productos[$base]['grupos'] = array_merge(array($tam), $productos[$base]['grupos']);
		}
		$res = array();
		foreach ($productos as $k => $p) if (!isset($quitar[$k])) $res[] = $p;
		return $res;
	}

	// =====================================================================
	// Validar (antes de cobrar)
	// =====================================================================

	/**
	 * detalle del tótem => el de la Caja: [{id_producto, cantidad, agregados: [id_agregado], nota}]
	 * 05-12-2026 (combos y tamaños): una línea puede traer «opciones» (lo elegido en el tótem que no es un agregado: «v<id>»
	 * = el tamaño, «m<id>» = una opción de un menú o promo). Con $db se resuelven (resolverOpciones): la línea queda con el
	 * producto del tamaño elegido, sus agregados, «menu» [{id, cantidad}] (lo que la Caja valida y vende) y «textos» (para
	 * mostrar el pedido). Una línea ya resuelta (el cuerpo guardado) queda igual. Las líneas de siempre quedan igual que
	 * antes (misma huella de la cotización).
	 */
	public function normalizarDetalle($detalle, $db = null)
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
			$fila = array('id_producto' => $id, 'cantidad' => (int)round((float)$cant), 'agregados' => array_slice($ag, 0, 20), 'nota' => $nota);
			// 05-12-2026: opciones del tótem (tamaño, menú) y lo ya resuelto
			$op = array();
			foreach ((isset($l['opciones']) && is_array($l['opciones'])) ? $l['opciones'] : array() as $o) {
				if (is_scalar($o) && preg_match('/^[a-z]\d{1,9}$/', (string)$o)) $op[] = (string)$o;
			}
			if ($op) $fila['opciones'] = array_slice($op, 0, 40);
			if (isset($l['menu']) && is_array($l['menu'])) {
				$mn = array();
				foreach ($l['menu'] as $e) {
					if (!is_array($e) || (int)($e['id'] ?? 0) === 0) continue;
					$mn[] = array('id' => (int)$e['id'], 'cantidad' => max(1, min(99, (int)($e['cantidad'] ?? 1))));
				}
				if ($mn) $fila['menu'] = array_slice($mn, 0, 60);
			}
			if (isset($l['textos']) && is_array($l['textos'])) {
				$tx = array();
				foreach ($l['textos'] as $t) if (is_scalar($t) && trim((string)$t) !== '') $tx[] = mb_substr(trim((string)$t), 0, 120);
				if ($tx) $fila['textos'] = array_slice($tx, 0, 40);
			}
			$res[] = $fila;
		}
		return $db ? $this->resolverOpciones($db, $res) : $res;
	}

	/** 05-12-2026: el catálogo de la Caja del tótem (para resolver opciones), una vez por petición. */
	private $catOpciones = null;
	private function catalogoOpciones($db)
	{
		if ($this->catOpciones === null) {
			$cfg = $this->config($db);
			$this->CI->load->model('Mcaja');
			$cat = $this->CI->Mcaja->catalogo($cfg['id_lprecio'], 0, 0);
			$productos = array();
			foreach ($cat['productos'] as $p) $productos[(int)$p['id_producto']] = $p;
			$menus = array();
			foreach ($cat['menus'] as $m) $menus[(int)$m['id_producto']] = $m;
			$agregados = array();
			$porMaestro = array();
			foreach ($cat['agregados'] as $a) {
				$agregados[(int)$a['id_agregado']] = $a;
				$porMaestro[(int)$a['id_producto_maestro']][(int)$a['id_producto']] = (int)$a['id_agregado'];
			}
			$this->catOpciones = array('productos' => $productos, 'menus' => $menus, 'agregados' => $agregados, 'por_maestro' => $porMaestro);
		}
		return $this->catOpciones;
	}

	/**
	 * 05-12-2026 (combos y tamaños): convierte las «opciones» de cada línea en lo que la Caja entiende:
	 *  - «v<id>»: el tamaño elegido (del mismo grupo de tamaños que el producto de la línea): la línea pasa a ese producto y
	 *    sus agregados pasan a los del tamaño (el mismo producto agregado);
	 *  - «m<id>»: lo elegido de un menú o promo; lo fijo (una opción con cantidad obligatoria) se completa solo. Un menú sin
	 *    nada elegido (todo fijo) también se completa.
	 * La Caja valida después todo de nuevo (Mcaja::armarLineas: mínimos y máximos de cada categoría, agregados, precios).
	 */
	private function resolverOpciones($db, $detalle)
	{
		$necesita = false;
		foreach ($detalle as $l) if (isset($l['opciones'])) { $necesita = true; break; }
		if (!$necesita) {
			// Solo hace falta el catálogo si alguna línea es un menú o promo sin lo elegido (todo fijo, desde un tótem con opciones)
			$ids = array();
			foreach ($detalle as $l) if (!isset($l['menu'])) $ids[] = (int)$l['id_producto'];
			if (!$ids) return $detalle;
			$lista = implode(',', array_map('intval', $ids));
			// v1.72.0: la promo se reconoce por producto.es_promo_web (promo_web ya no se lee)
			$conPromo = $db->query("SELECT 1 AS hay FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'producto' AND column_name = 'es_promo_web'")->row();
			$esMenu = $db->query('SELECT 1 FROM producto WHERE (COALESCE(id_menu, 0) > 0' . ($conPromo ? ' OR es_promo_web IS TRUE' : '') . ') AND id_producto IN (' . $lista . ')'
				. ' LIMIT 1')->row();
			if (!$esMenu) return $detalle;
		}
		$c = $this->catalogoOpciones($db);
		$res = array();
		foreach ($detalle as $l) {
			$op = isset($l['opciones']) ? $l['opciones'] : array();
			$textos = isset($l['textos']) ? $l['textos'] : array();
			unset($l['opciones'], $l['textos']);
			$id = (int)$l['id_producto'];
			$tam = array();
			$deMenu = array();
			foreach ($op as $o) {
				if ($o[0] === 'v') $tam[] = (int)substr($o, 1);
				elseif ($o[0] === 'm') $deMenu[] = (int)substr($o, 1);
				else throw new Exception('Una opción del pedido ya no está en la carta: sincroniza la carta del tótem', 409);
			}
			// Tamaño
			if (count($tam) > 1) throw new Exception('Elige un solo tamaño', 400);
			if ($tam) {
				$nuevo = $tam[0];
				$pa = isset($c['productos'][$id]) ? $c['productos'][$id] : null;
				$pn = isset($c['productos'][$nuevo]) ? $c['productos'][$nuevo] : null;
				if (!$pa || !$pn || (int)$pa['id_variante_grupo'] <= 0 || (int)$pa['id_variante_grupo'] !== (int)$pn['id_variante_grupo']) {
					throw new Exception('El tamaño elegido ya no está disponible: sincroniza la carta del tótem', 409);
				}
				if ($nuevo !== $id) {
					$ag = array();
					foreach ($l['agregados'] as $idAg) {
						$a = isset($c['agregados'][$idAg]) ? $c['agregados'][$idAg] : null;
						$otro = $a && isset($c['por_maestro'][$nuevo][(int)$a['id_producto']]) ? $c['por_maestro'][$nuevo][(int)$a['id_producto']] : 0;
						if (!$otro) throw new Exception(($a ? $a['nombre'] : 'Un agregado') . ' no está disponible en ' . $pn['nombre'], 409);
						$ag[] = $otro;
					}
					$l['agregados'] = $ag;
					$l['id_producto'] = $id = $nuevo;
				}
			}
			// Menú o promo
			if (isset($c['menus'][$id]) && !isset($l['menu'])) {
				$m = $c['menus'][$id];
				$sel = array();
				$porOpcion = array();
				foreach ($m['categorias'] as $cm) foreach ($cm['opciones'] as $o) $porOpcion[(int)$o['id']] = array($cm, $o);
				foreach ($deMenu as $idOp) {
					if (!isset($porOpcion[$idOp])) throw new Exception('Una opción de ' . $m['nombre'] . ' ya no está disponible: sincroniza la carta del tótem', 409);
					$sel[$idOp] = (isset($sel[$idOp]) ? $sel[$idOp] : 0) + 1;
					$textos[] = $porOpcion[$idOp][1]['nombre'];
				}
				foreach ($m['categorias'] as $cm) {
					// Lo fijo se completa solo (una opción con cantidad obligatoria)
					if (count($cm['opciones']) === 1 && (int)$cm['min'] > 0 && (int)$cm['min'] === (int)$cm['max'] && !isset($sel[(int)$cm['opciones'][0]['id']])) {
						$sel[(int)$cm['opciones'][0]['id']] = (int)$cm['min'];
					}
				}
				$l['menu'] = array();
				foreach ($sel as $idOp => $q) $l['menu'][] = array('id' => (int)$idOp, 'cantidad' => (int)$q);
				if (!$l['menu']) throw new Exception('Elige los productos de ' . $m['nombre'], 400);
			} elseif ($deMenu) {
				throw new Exception('Una opción del pedido ya no está en la carta: sincroniza la carta del tótem', 409);
			}
			if ($textos) $l['textos'] = array_values($textos);
			$res[] = $l;
		}
		return $res;
	}

	private function huellaDetalle($detalle)
	{
		return substr(sha1(json_encode($detalle)), 0, 24);
	}

	public function cotizar($db, $integracion, $detalle, $pago = '')
	{
		$cfg = $this->config($db);
		if (!$cfg['activo']) throw new Exception('El tótem está desactivado en la empresa (Herramientas > Integraciones > Tótem)', 403);
		// 05-12-2026: sin usuario el pedido no se puede registrar después (cajaTotem): se avisa antes de cobrar, no después
		$idUsuario = (int)$integracion->id_usuario_web;
		if ($idUsuario <= 0) throw new Exception('Falta elegir el usuario del tótem "' . $integracion->nombre . '" (Herramientas > Integraciones > Tótem)', 409);
		if (!$db->query('SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array($idUsuario))->row()) {
			throw new Exception('El usuario del tótem ya no está vigente (Herramientas > Integraciones > Tótem)', 409);
		}
		// 05-12-2026: pago en caja: no usa la caja del tótem, queda en espera para cualquier caja abierta de la sucursal
		// (pestaña «Tótem» de la Caja): sin ninguna abierta se avisa antes de confirmar el pedido.
		if ($pago === 'caja') $this->cajaParaEspera($db, $integracion);
		// 05-12-2026: pagado en el tótem: la caja del tótem abierta por otro usuario impide registrar la venta
		// (Mcaja::abrirCaja): se avisa antes de cobrar. Solo lectura: la caja se abre al registrar el primer pedido (cajaTotem).
		// Sin «pago» (TotemOne anterior al 05-12-2026) no se revisa la caja: no se sabe si el pedido la usa.
		$idControl = $pago === 'pagado' ? (int)$integracion->id_control_caja : 0;
		if ($idControl > 0) {
			$this->CI->load->model('Mcaja');
			$propia = $this->CI->Mcaja->cajaAbierta($idUsuario);
			$otro = $propia ? null : $db->query("SELECT COALESCE(cc.nombre_caja, 'caja') AS caja, COALESCE(u.nombre_usuario, 'otro usuario') AS usuario
				FROM caja c LEFT JOIN usuario u ON u.id_usuario = c.id_usuario LEFT JOIN control_caja cc ON cc.id_control_caja = c.id_control_caja
				WHERE c.id_control_caja = ? AND c.cerrada IS NOT TRUE AND c.id_usuario <> ? LIMIT 1", array($idControl, $idUsuario))->row();
			if ($otro) throw new Exception('La ' . $otro->caja . ' del tótem "' . $integracion->nombre . '" está abierta por ' . $otro->usuario
				. ': ciérrala o elige otra caja para el tótem (Herramientas > Integraciones > Tótem)', 409);
		}
		$detalle = $this->normalizarDetalle($detalle, $db);   // 05-12-2026: con las opciones (tamaño, menú) resueltas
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
	private function revisarToken($token, $idIntegracion, $detalle, $total, $estricto = false)
	{
		$this->CI->load->helper('integracion');
		$p = explode('.', (string)$token);
		if (count($p) !== 5) return 'cotización no válida';
		$datos = implode('.', array_slice($p, 0, 4));
		if (!hash_equals(substr(hash_hmac('sha256', 'cotizacion|' . $datos, (string)integracion_secreto()), 0, 32), $p[4])) return 'cotización no válida';
		if ((int)$p[0] !== (int)$idIntegracion) return 'la cotización es de otro tótem';
		if ($p[1] !== $this->huellaDetalle($detalle)) return 'el pedido cambió después de validarlo';
		if ((int)$p[2] !== (int)$total) return 'el monto cobrado no es el validado';
		// 05-12-2026: el cobro ya se hizo dentro de los 10 minutos de la cotización (el tótem cobra justo después de validar);
		// si el registro llega tarde (DataRestoWeb caído o mal configurado y TotemOne reintentando), igual se registra la venta
		// durante 24 horas (lo mismo que reintenta TotemOne). Firma, detalle y monto siguen siendo obligatorios.
		// 05-12-2026: para cobrar en la máquina de DataRestoWeb, la cotización debe estar vigente (10 minutos)
		if ($estricto && (int)$p[3] < time()) return 'la cotización venció (pasaron más de 10 minutos)';
		if ((int)$p[3] < time() - self::GRACIA_REGISTRO) return 'la cotización venció (el pedido se cobró hace más de 24 horas)';
		return null;
	}

	// =====================================================================
	// Formas de pago y cobro en la máquina de DataRestoWeb (05-12-2026, pedido de Carlos)
	// =====================================================================
	//
	// Herramientas > Integraciones > Tótem: el tótem ofrece débito, crédito y QR (cada uno queda en su forma de pago; sin
	// forma de pago no se ofrece) y pago en caja. Cada tótem puede tener una máquina de Mantención > Pago electrónico con
	// envío directo (Mercado Pago o TUU): entonces TotemOne no cobra con la suya, pide el cobro aquí (ApiTotem/cobro) y
	// pregunta cómo va. El cobro queda en pago_electronico_web_tx (en la caja del tótem, como los de la Caja) y
	// Mpagodirecto lo manda al proveedor. Al aprobarse se registra la venta (pedidoPagado, con la forma de pago del medio).
	// - Idempotente por el uuid del pedido: repetir el inicio no cobra dos veces, solo responde cómo va.
	// - Un cobro aprobado no se pierde: lo registra la consulta de TotemOne (su worker sigue preguntando aunque el tótem se
	//   corte) o ApiTotem/pedido (la cola de TotemOne) cuando llega. Mientras tanto el pedido queda «cobrando».

	const MEDIOS = array('debito' => 'Tarjeta de débito', 'credito' => 'Tarjeta de crédito', 'qr' => 'QR', 'caja' => 'Pago en caja');
	const MEDIOS_TEXTO = array('debito' => 'débito', 'credito' => 'crédito', 'qr' => 'QR', 'caja' => 'pago en caja');

	private $hayPagos = null;
	private $hayMaquinas = null;

	/** ¿Corrió la migración 20261205200000 (máquina por tótem, pagados a preparación, cobro del pedido)? */
	public function conPagos($db)
	{
		if ($this->hayPagos === null) {
			$r = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND (
				(table_name = 'integracion_web' AND column_name = 'id_pago_electronico_web')
				OR (table_name = 'configuracion' AND column_name = 'totem_pagados_preparacion_web')
				OR (table_name = 'totem_pedido_web' AND column_name = 'tx_pago_web'))");
			$r = $r ? $r->row() : null;
			$this->hayPagos = $r && (int)$r->n === 3;
		}
		return $this->hayPagos;
	}

	/** ¿Están las máquinas de Pago electrónico con el envío directo (migraciones 20261119100000 y 20261130120000)? */
	private function conMaquinas($db)
	{
		if ($this->hayMaquinas === null) {
			$r = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND (
				(table_name = 'pago_electronico_web' AND column_name IN ('envio_directo', 'api_key', 'modelo'))
				OR (table_name = 'pago_electronico_web_tx' AND column_name IN ('directo', 'id_externo')))");
			$r = $r ? $r->row() : null;
			$this->hayMaquinas = $r && (int)$r->n === 5;
		}
		return $this->hayMaquinas;
	}

	/**
	 * Qué ofrece el tótem. debito / credito / qr: id_fpago con que queda la venta (0 = no se ofrece); caja: «Pago en caja»
	 * (efectivo u otro medio; queda en Ventas en espera). Lo guardado antes del 05-12-2026 ({"tarjeta", "qr"}) se lee como
	 * entonces: débito y crédito con la forma de tarjeta, QR con la suya (o la de tarjeta) y pago en caja disponible.
	 */
	private function pagosDeConfig($f)
	{
		$tarjeta = max(0, (int)($f['tarjeta'] ?? 0));
		if (!array_key_exists('debito', $f) && !array_key_exists('credito', $f)) {
			return array('debito' => $tarjeta, 'credito' => $tarjeta, 'qr' => max(0, (int)($f['qr'] ?? 0)) ?: $tarjeta, 'caja' => true);
		}
		return array('debito' => max(0, (int)($f['debito'] ?? 0)), 'credito' => max(0, (int)($f['credito'] ?? 0)),
			'qr' => max(0, (int)($f['qr'] ?? 0)), 'caja' => !empty($f['caja']));
	}

	/** La forma de pago con que queda lo cobrado con un medio (lo ya cobrado siempre se registra: si no tiene, la más cercana). */
	private function fpagoDeMedio($cfg, $medio)
	{
		$p = $cfg['pagos'];
		if ($medio === 'credito') return $p['credito'] ?: $p['debito'] ?: $p['qr'];
		if ($medio === 'qr') return $p['qr'] ?: $p['debito'] ?: $p['credito'];
		return $p['debito'] ?: $p['credito'] ?: $p['qr'];   // debito y «tarjeta» (TotemOne anterior al 05-12-2026)
	}

	/** Las máquinas de Pago electrónico, con lo que les falta para cobrar desde un tótem (pantalla). */
	private function maquinasPantalla($db)
	{
		if (!$this->conMaquinas($db)) return array();
		$res = array();
		foreach ($this->filasMaquina($db, '') as $f) $res[] = $this->filaMaquina($f);
		return $res;
	}

	private function filasMaquina($db, $donde, $binds = array())
	{
		return $db->query("SELECT id_pago_electronico_web AS id, COALESCE(modelo, '') AS modelo, COALESCE(nombre, '') AS nombre, tipo,
				COALESCE(terminal_id, '') AS terminal_id, COALESCE(nombre_caja_pos, '') AS caja, (vigente IS TRUE) AS vigente,
				(envio_directo IS TRUE) AS directo, (COALESCE(api_key, '') <> '') AS con_clave, COALESCE(timeout_seg, 120) AS timeout_seg
			FROM pago_electronico_web $donde ORDER BY (vigente IS TRUE) DESC, nombre, id_pago_electronico_web", $binds)->result();
	}

	/** ok: puede cobrar desde el servidor (vigente, Mercado Pago o TUU, con «Enviar directo a la máquina» y API key). */
	private function filaMaquina($f)
	{
		$bool = function ($v) { return $v === 't' || $v === true; };
		$prov = array('MERCADOPAGO' => 'Mercado Pago', 'HAULMER' => 'TUU');
		$motivo = '';
		if (!$bool($f->vigente)) $motivo = 'no está vigente';
		elseif (!isset($prov[$f->tipo])) $motivo = 'solo las máquinas Mercado Pago o TUU cobran desde el servidor';
		elseif (!$bool($f->directo)) $motivo = 'le falta «Enviar directo a la máquina» (Mantención > Pago electrónico)';
		elseif (!$bool($f->con_clave)) $motivo = 'le falta la API key (Mantención > Pago electrónico)';
		$nombre = (isset($prov[$f->tipo]) ? $prov[$f->tipo] : (string)$f->tipo) . ((string)$f->caja !== '' ? ' · ' . $f->caja : ((string)$f->nombre !== '' ? ' · ' . $f->nombre : ''))
			. ((string)$f->terminal_id !== '' ? ' · ' . $f->terminal_id : '');
		return array('id' => (int)$f->id, 'nombre' => $nombre, 'tipo' => (string)$f->tipo, 'ok' => $motivo === '', 'motivo' => $motivo,
			'timeout_seg' => max(30, min(300, (int)$f->timeout_seg)));
	}

	/** La máquina con que cobra el tótem. null: no tiene (cobra con la de TotemOne); ok = false: tiene una que no sirve (error). */
	private function maquinaTotem($db, $i)
	{
		if (!$this->conPagos($db) || !$this->conMaquinas($db)) return null;
		$id = (int)($i->id_pago_electronico_web ?? 0);
		if ($id <= 0) return null;
		$f = $this->filasMaquina($db, 'WHERE id_pago_electronico_web = ?', array($id));
		if (!$f) return array('ok' => false, 'id' => $id, 'tipo' => '', 'error' => 'La máquina de pago del tótem "' . $i->nombre . '" ya no existe (Herramientas > Integraciones > Tótem)');
		$m = $this->filaMaquina($f[0]);
		if (!$m['ok']) $m['error'] = 'La máquina de pago del tótem "' . $i->nombre . '" (' . $m['nombre'] . '): ' . $m['motivo'];
		return $m;
	}

	/**
	 * Cómo paga el cliente en este tótem (ApiTotem/contexto y catalogo, para TotemOne). medios: debito, credito, qr y caja,
	 * los que se ofrecen. maquina: la de DataRestoWeb con que cobra el tótem (ApiTotem/cobro); null = cobra con la máquina de
	 * TotemOne, como antes. en_preparacion: los pedidos pagados pasan directo a «En preparación».
	 */
	public function pagosTotem($db, $i)
	{
		$cfg = $this->config($db);
		$p = $cfg['pagos'];
		$m = $this->maquinaTotem($db, $i);
		$medios = array();
		foreach (array('debito', 'credito', 'qr') as $k) {
			if ($p[$k] <= 0) continue;
			if ($k === 'qr' && $m && $m['ok'] && $m['tipo'] === 'HAULMER') continue;   // TUU no cobra con QR desde el sistema
			$medios[] = $k;
		}
		if ($p['caja']) $medios[] = 'caja';
		return array(
			'medios' => $medios,
			'maquina' => $m && $m['ok'] ? array('proveedor' => $m['tipo'] === 'MERCADOPAGO' ? 'mercadopago' : 'tuu', 'nombre' => $m['nombre'], 'tiempo' => $m['timeout_seg']) : null,
			'maquina_error' => $m && !$m['ok'] ? $m['error'] : '',
			'en_preparacion' => $cfg['preparacion'],
		);
	}

	/** POST ApiTotem/cobro: manda el cobro del pedido a la máquina del tótem. Repetirlo responde cómo va (no cobra dos veces). */
	public function cobroIniciar($ctx, $b)
	{
		$db = $ctx['db'];
		$i = $ctx['integracion'];
		$this->exigir($db);
		if (!$this->conPagos($db)) throw new Exception('La base de la empresa no está actualizada para cobrar desde el tótem: intenta de nuevo en unos minutos.', 409);
		$uuid = isset($b['uuid']) && is_scalar($b['uuid']) ? trim((string)$b['uuid']) : '';
		if (!preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $uuid)) throw new Exception('Falta el uuid del pedido (8 a 80 caracteres: letras, números, . _ : -)', 400);
		$medio = isset($b['medio']) && is_string($b['medio']) && in_array($b['medio'], array('debito', 'credito', 'qr'), true) ? $b['medio'] : '';
		if ($medio === '') throw new Exception('Falta el medio de pago (debito, credito o qr)', 400);
		$clave = 'totem:' . $uuid;
		$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
		try {
			$prev = $this->pedidoPrevio($db, $i, $uuid);
			if ($prev && $prev->estado !== 'error') return $this->cobroInterno($db, $i, $uuid, false);
			$cfg = $this->config($db);
			if (!$cfg['activo']) throw new Exception('El tótem está desactivado en la empresa (Herramientas > Integraciones > Tótem)', 403);
			if ($cfg['pagos'][$medio] <= 0) throw new Exception('El tótem no ofrece ' . self::MEDIOS_TEXTO[$medio] . ' (Herramientas > Integraciones > Tótem)', 409);
			$m = $this->maquinaTotem($db, $i);
			if (!$m) throw new Exception('El tótem "' . $i->nombre . '" no tiene máquina de pago en DataRestoWeb (Herramientas > Integraciones > Tótem)', 409);
			if (!$m['ok']) throw new Exception($m['error'], 409);
			if ($medio === 'qr' && $m['tipo'] === 'HAULMER') throw new Exception('TUU no cobra con QR desde el sistema: elige débito o crédito', 409);
			$numero = $this->texto(isset($b['numero']) ? $b['numero'] : '', 20);
			$nombre = $this->texto(isset($b['nombre']) ? $b['nombre'] : '', 60);
			$obs = $this->texto(isset($b['observacion']) ? $b['observacion'] : '', 150);
			$detalle = $this->normalizarDetalle(isset($b['detalle']) ? $b['detalle'] : null, $db);
			$monto = isset($b['monto']) && is_numeric($b['monto']) ? (int)$b['monto'] : 0;
			if ($monto <= 0) throw new Exception('Falta el monto a cobrar', 400);
			// Antes de cobrar: que el pedido se pueda registrar al aprobarse (cotización vigente y la caja del tótem abierta)
			$token = isset($b['cotizacion_token']) && is_scalar($b['cotizacion_token']) ? (string)$b['cotizacion_token'] : '';
			$motivo = $this->revisarToken($token, (int)$i->id_integracion, $detalle, $monto, true);
			if ($motivo !== null) throw new Exception('No se cobra: ' . $motivo . '. Vuelve a revisar el pedido.', 409);
			$caja = $this->cajaTotem($db, $i);
			$idControl = (int)$caja->id_control_caja;
			$txId = 'TOT-' . bin2hex(random_bytes(12));
			$cuerpo = array('numero' => $numero, 'pago' => 'pagado', 'medio' => $medio, 'nombre' => $nombre, 'observacion' => $obs, 'detalle' => $detalle,
				'monto' => $monto, 'cotizacion_token' => $token, 'papel' => isset($b['papel']) && (int)$b['papel'] === 58 ? 58 : 80,
				'entrega' => $this->entrega($b['entrega'] ?? ''));
			if (!$db->trans_begin()) throw new Exception('No se pudo guardar el cobro del pedido', 500);
			try {
				$tx = $db->query("INSERT INTO pago_electronico_web_tx (tx_id, id_pago_electronico_web, id_control_caja, id_caja, id_usuario, monto, estado, descripcion, venta)
					VALUES (?, ?, ?, ?, ?, ?, 'enviando', ?, ?::jsonb)", array($txId, (int)$m['id'], $idControl, (int)$caja->id_caja, (int)$i->id_usuario_web, $monto,
					mb_substr('Tótem ' . $i->nombre . ($numero !== '' ? ' · pedido ' . $numero : '') . ' · ' . self::MEDIOS[$medio], 0, 150),
					json_encode(array('totem' => $uuid, 'medio' => $medio), JSON_UNESCAPED_UNICODE)));
				$pedido = $db->query("INSERT INTO totem_pedido_web (uuid, id_integracion, numero, pago, medio, estado, total, cuerpo, tx_pago_web)
					VALUES (?, ?, ?, 'pagado', ?, 'cobrando', ?, ?::jsonb, ?)
					ON CONFLICT (uuid) DO UPDATE SET numero = EXCLUDED.numero, pago = 'pagado', medio = EXCLUDED.medio, estado = 'cobrando',
						total = EXCLUDED.total, cuerpo = EXCLUDED.cuerpo, tx_pago_web = EXCLUDED.tx_pago_web, respuesta = NULL, actualizado = now()
					WHERE totem_pedido_web.id_integracion = EXCLUDED.id_integracion AND totem_pedido_web.estado = 'error'
					RETURNING uuid", array($uuid, (int)$i->id_integracion, $numero, $medio, $monto, json_encode($cuerpo, JSON_UNESCAPED_UNICODE), $txId));
				if (!$tx || !$pedido || !$pedido->row() || !$db->trans_status() || !$db->trans_commit()) {
					throw new Exception('No se pudo guardar el cobro del pedido', 500);
				}
			} catch (Throwable $e) {
				$db->trans_rollback();
				throw $e;
			}
			$this->CI->load->model('Mpagodirecto');
			try {
				$r = $this->CI->Mpagodirecto->cobrar((object)array('id_control_caja' => $idControl), $txId, $medio === 'credito');
			} catch (Exception $e) {
				// Si ya se intentó el envío, el mismo pedido debe seguir consultando el cobro antes de un nuevo intento.
				$q = $db->query('SELECT directo FROM pago_electronico_web_tx WHERE tx_id = ?', array($txId));
				$f = $q ? $q->row() : null;
				if (!$f || $f->directo === true || $f->directo === 't') {
					return array('cobro' => $this->cobroRespuesta('pendiente', 'Consulta el estado del cobro antes de volver a cobrar', $uuid, $monto, $m),
						'pedido' => null);
				}
				$this->cerrarCobro($db, $uuid, $txId, 'error', $e->getMessage());
				$msg = strpos($e->getMessage(), 'otro cobro sin terminar') !== false
					? 'la máquina está terminando otro cobro. Intenta en un momento o paga en caja.' : $e->getMessage();
				throw new Exception('No se pudo enviar el cobro a la máquina: ' . $msg, $e->getCode() >= 400 && $e->getCode() < 500 ? 409 : 502);
			}
			$db->query("UPDATE pago_electronico_web_tx SET estado = 'pendiente', mensaje = ?, fecha_actualizacion = now() WHERE tx_id = ? AND estado = 'enviando'",
				array(mb_substr((string)($r['result']['message'] ?? ''), 0, 400), $txId));
			return array('cobro' => $this->cobroRespuesta('pendiente', (string)($r['result']['message'] ?? '') ?: 'Cobro enviado a la máquina', $uuid, $monto, $m), 'pedido' => null);
		} finally {
			$db->query('SELECT pg_advisory_unlock(hashtext(?))', array($clave));
		}
	}

	/** GET ApiTotem/cobro/<uuid>: pregunta al proveedor; aprobado → registra la venta (pedido con la boleta para imprimir). */
	public function cobroEstado($ctx, $uuid)
	{
		$db = $ctx['db'];
		$this->exigir($db);
		if (!$this->conPagos($db)) throw new Exception('Cobro no encontrado', 404);
		$uuid = (string)$uuid;
		$clave = 'totem:' . $uuid;
		$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
		try {
			return $this->cobroInterno($db, $ctx['integracion'], $uuid, true);
		} finally {
			$db->query('SELECT pg_advisory_unlock(hashtext(?))', array($clave));
		}
	}

	/** POST ApiTotem/cancelarCobro/<uuid>: Mercado Pago cancela la orden si el cliente no pagó (TUU se cancela en la máquina). */
	public function cobroCancelar($ctx, $uuid)
	{
		$db = $ctx['db'];
		$i = $ctx['integracion'];
		$this->exigir($db);
		if (!$this->conPagos($db)) throw new Exception('Cobro no encontrado', 404);
		$uuid = (string)$uuid;
		$clave = 'totem:' . $uuid;
		$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
		try {
			$f = $db->query("SELECT t.tx_pago_web, x.estado, x.id_control_caja, (x.directo IS TRUE) AS directo FROM totem_pedido_web t
				JOIN pago_electronico_web_tx x ON x.tx_id = t.tx_pago_web WHERE t.uuid = ? AND t.id_integracion = ? AND t.estado = 'cobrando'",
				array($uuid, (int)$i->id_integracion))->row();
			if ($f && in_array($f->estado, array('enviando', 'pendiente'), true)) {
				if ($f->directo === 't' || $f->directo === true) {
					$this->CI->load->model('Mpagodirecto');
					$this->CI->Mpagodirecto->cancelar((object)array('id_control_caja' => (int)$f->id_control_caja), $f->tx_pago_web);
				} else {
					$this->cerrarCobro($db, $uuid, $f->tx_pago_web, 'cancelado', 'Se canceló antes de llegar a la máquina');
				}
			}
			return $this->cobroInterno($db, $i, $uuid, true);
		} finally {
			$db->query('SELECT pg_advisory_unlock(hashtext(?))', array($clave));
		}
	}

	/** Cómo va el cobro del pedido (con el lock del uuid tomado). $consultar: preguntar al proveedor si sigue pendiente. */
	private function cobroInterno($db, $i, $uuid, $consultar)
	{
		$f = $db->query('SELECT uuid, estado, total, tx_pago_web, cuerpo::text AS cuerpo, respuesta::text AS respuesta FROM totem_pedido_web
			WHERE uuid = ? AND id_integracion = ?', array($uuid, (int)$i->id_integracion))->row();
		if (!$f) throw new Exception('Cobro no encontrado', 404);
		$m = $this->maquinaTotem($db, $i);
		$resp = json_decode((string)$f->respuesta, true);
		if ($f->estado === 'error' || (string)$f->tx_pago_web === '') throw new Exception('Este pedido no tiene un cobro en la máquina', 404);
		if (!in_array($f->estado, array('cobrando', 'no_pagado'), true)) {
			// Ya registrado (venta hecha): lo mismo que respondió entonces
			return array('cobro' => $this->cobroRespuesta('aprobado', 'Pago aprobado', $uuid, (int)$f->total, $m), 'pedido' => is_array($resp) ? $resp : null);
		}
		$tx = $db->query('SELECT tx_id, estado, monto, COALESCE(mensaje, \'\') AS mensaje, id_control_caja FROM pago_electronico_web_tx WHERE tx_id = ?',
			array($f->tx_pago_web))->row();
		if (!$tx) throw new Exception('El cobro del pedido no existe', 404);
		if ($f->estado === 'no_pagado' || in_array($tx->estado, array('rechazado', 'cancelado', 'error'), true)) {
			$msg = (string)$tx->mensaje !== '' ? (string)$tx->mensaje : (is_array($resp) && !empty($resp['error']) ? (string)$resp['error'] : 'No se cobró');
			return array('cobro' => $this->cobroRespuesta($tx->estado === 'cancelado' ? 'cancelado' : 'rechazado', $msg, $uuid, (int)$tx->monto, $m), 'pedido' => null);
		}
		if ($tx->estado === 'enviando' || $tx->estado === 'pendiente') {
			if (!$consultar) {
				return array('cobro' => $this->cobroRespuesta('pendiente', (string)$tx->mensaje ?: 'Siga las instrucciones en la máquina de pago', $uuid, (int)$tx->monto, $m), 'pedido' => null);
			}
			$this->CI->load->model('Mpagodirecto');
			try {
				$r = $this->CI->Mpagodirecto->estado((object)array('id_control_caja' => (int)$tx->id_control_caja), $tx->tx_id);
			} catch (Exception $e) {
				if ((int)$e->getCode() === 404) {
					// No se envió o el proveedor no lo conoce: no se cobró
					$this->cerrarCobro($db, $uuid, $tx->tx_id, 'error', $e->getMessage());
					return array('cobro' => $this->cobroRespuesta('rechazado', $e->getMessage(), $uuid, (int)$tx->monto, $m), 'pedido' => null);
				}
				return array('cobro' => $this->cobroRespuesta('pendiente', 'No se pudo consultar el cobro: ' . $e->getMessage(), $uuid, (int)$tx->monto, $m), 'pedido' => null);
			}
			$msg = (string)($r['result']['message'] ?? '');
			if ($r['estado'] === 'PENDIENTE') {
				$db->query("UPDATE pago_electronico_web_tx SET estado = 'pendiente', mensaje = ?, fecha_actualizacion = now() WHERE tx_id = ? AND estado IN ('enviando', 'pendiente')",
					array(mb_substr($msg, 0, 400), $tx->tx_id));
				return array('cobro' => $this->cobroRespuesta('pendiente', $msg ?: 'Siga las instrucciones en la máquina de pago', $uuid, (int)$tx->monto, $m), 'pedido' => null);
			}
			if ($r['estado'] !== 'APROBADO') {
				$cancelado = isset($r['data']['status']) && in_array($r['data']['status'], array('canceled', 'expired'), true);
				$this->cerrarCobro($db, $uuid, $tx->tx_id, $cancelado ? 'cancelado' : 'rechazado', $msg ?: 'La máquina no aprobó el pago');
				return array('cobro' => $this->cobroRespuesta($cancelado ? 'cancelado' : 'rechazado', $msg ?: 'La máquina no aprobó el pago', $uuid, (int)$tx->monto, $m), 'pedido' => null);
			}
		}
		// Aprobado (Mpagodirecto ya lo dejó «aprobado»): se registra la venta
		return $this->registrarCobro($db, $i, $f, $tx, $m);
	}

	private function registrarCobro($db, $i, $f, $tx, $m)
	{
		$c = json_decode((string)$f->cuerpo, true);
		if (!is_array($c)) $c = array();
		$uuid = (string)$f->uuid;
		$cfg = $this->config($db);
		try {
			$caja = $this->cajaTotem($db, $i);
			$res = $this->pedidoPagado($db, $i, $cfg, $caja, $uuid, (string)($c['numero'] ?? ''), (string)($c['nombre'] ?? ''), (string)($c['observacion'] ?? ''),
				(string)($c['medio'] ?? 'debito'), $this->normalizarDetalle($c['detalle'] ?? null, $db), $c);
		} catch (Exception $e) {
			// Cobrado y sin venta: se reintenta en la próxima consulta (o con ApiTotem/pedido). El pedido sigue «cobrando».
			log_message('error', '[TOTEM] cobro ' . $tx->tx_id . ' aprobado y la venta no se registró: ' . $e->getMessage());
			$db->query('UPDATE totem_pedido_web SET respuesta = ?::jsonb, actualizado = now() WHERE uuid = ?',
				array(json_encode(array('error' => 'Pago aprobado, venta sin registrar: ' . $e->getMessage(), 'cobrado' => true), JSON_UNESCAPED_UNICODE), $uuid));
			return array('cobro' => $this->cobroRespuesta('aprobado', 'Pago aprobado. La venta se registra en un momento (' . $e->getMessage() . ')', $uuid, (int)$tx->monto, $m),
				'pedido' => null);
		}
		$estado = $cfg['preparacion'] ? 'en_preparacion' : 'registrado';
		$res = array('uuid' => $uuid, 'numero' => (string)($c['numero'] ?? ''), 'pago' => 'pagado', 'estado' => $estado) + $res;
		$enlace = $db->query("WITH pedido AS (
				UPDATE totem_pedido_web SET estado = ?, id_venta = ?, folio = ?, total = ?, respuesta = ?::jsonb, actualizado = now()
				WHERE uuid = ? AND tx_pago_web = ? AND estado = 'cobrando' RETURNING id_venta, tx_pago_web
			)
			UPDATE pago_electronico_web_tx t SET estado = 'registrada', id_venta = p.id_venta, fecha_actualizacion = now()
			FROM pedido p WHERE t.tx_id = p.tx_pago_web RETURNING t.id_venta",
			array($estado, $res['id_venta'], $res['folio'], (int)$res['total'], json_encode($res, JSON_UNESCAPED_UNICODE), $uuid, $tx->tx_id));
		if (!$enlace || !$enlace->row()) {
			log_message('error', '[TOTEM] cobro aprobado pendiente de enlazar con la venta ' . (int)$res['id_venta']);
			return array('cobro' => $this->cobroRespuesta('aprobado', 'Pago aprobado. Consulta el pedido para confirmar el registro.', $uuid, (int)$tx->monto, $m),
				'pedido' => null);
		}
		return array('cobro' => $this->cobroRespuesta('aprobado', 'Pago aprobado', $uuid, (int)$tx->monto, $m), 'pedido' => $res + array('duplicado' => false),
			'registrado_ahora' => true);
	}

	/** El cobro terminó sin pagarse: el pedido queda «no_pagado» (no se registra nunca). */
	private function cerrarCobro($db, $uuid, $txId, $estadoTx, $mensaje)
	{
		$db->query("UPDATE pago_electronico_web_tx SET estado = ?, mensaje = ?, fecha_actualizacion = now() WHERE tx_id = ? AND estado IN ('enviando', 'pendiente')",
			array($estadoTx, mb_substr((string)$mensaje, 0, 400), $txId));
		$db->query("UPDATE totem_pedido_web SET estado = 'no_pagado', respuesta = ?::jsonb, actualizado = now() WHERE uuid = ? AND estado = 'cobrando'",
			array(json_encode(array('error' => (string)$mensaje), JSON_UNESCAPED_UNICODE), $uuid));
	}

	/** estado: pendiente, aprobado, rechazado o cancelado. */
	private function cobroRespuesta($estado, $mensaje, $uuid, $monto, $m)
	{
		return array('estado' => $estado, 'mensaje' => (string)$mensaje, 'referencia' => (string)$uuid, 'monto' => (int)$monto,
			'proveedor' => $m && !empty($m['ok']) ? ($m['tipo'] === 'MERCADOPAGO' ? 'mercadopago' : 'tuu') : '');
	}

	// =====================================================================
	// Auditoría de los pedidos del tótem (05-12-2026, pedido de Carlos)
	// =====================================================================
	//
	// Un pedido con pago en caja se carga en la venta directa de una caja (su venta en espera queda «recuperada»). Desde
	// ahí el cajero puede quitar o bajar productos del pedido (con justificación: evento totem_linea_quitada), anularlo
	// (con justificación: la espera queda «anulada»), volver a dejarlo en espera (se enlaza la nueva: totem_en_espera) o
	// cobrarlo (se enlaza la venta: totem_cobrado). Todo queda en caja_auditoria con detalle.totem = {uuid, numero} y se
	// revisa en Consultas > Auditoría del tótem (auditoria()).

	private $hayAuditoria = null;

	private function conAuditoria($db)
	{
		if ($this->hayAuditoria === null) {
			$r = $db->query("SELECT (to_regclass('public.caja_auditoria') IS NOT NULL AND to_regclass('public.caja_venta_espera') IS NOT NULL) AS hay");
			$r = $r ? $r->row() : null;
			$this->hayAuditoria = $r && ($r->hay === 't' || $r->hay === true);
		}
		return $this->hayAuditoria;
	}

	/** Lo que ya se quitó con justificación de cada producto del pedido: id_producto => cantidad. */
	private function quitados($db, $uuid)
	{
		$res = array();
		if (!$this->conAuditoria($db)) return $res;
		foreach ($db->query("SELECT COALESCE(detalle->>'id_producto', '0') AS id, sum(COALESCE((detalle->>'quitado')::numeric, 0)) AS q FROM caja_auditoria
				WHERE evento = 'totem_linea_quitada' AND detalle->'totem'->>'uuid' = ? GROUP BY 1", array((string)$uuid))->result() as $r) {
			$res[(int)$r->id] = (float)$r->q;
		}
		return $res;
	}

	/**
	 * El pedido del tótem (pago en caja, sin cobrar) de una venta en espera: para la Caja al cargarla. cantidades: lo
	 * pedido de cada producto menos lo que ya se quitó con justificación (bajar de ahí pide justificación). null si la
	 * espera no es de un tótem.
	 */
	public function pedidoDeEspera($db, $idEspera)
	{
		if ((int)$idEspera <= 0 || !$this->disponible($db)) return null;
		$f = $db->query("SELECT t.uuid, COALESCE(t.numero, '') AS numero, t.total, COALESCE(t.cuerpo::text, '') AS cuerpo, COALESCE(i.nombre, '') AS totem
			FROM totem_pedido_web t LEFT JOIN integracion_web i ON i.id_integracion = t.id_integracion
			WHERE t.pago = 'caja' AND t.id_venta_espera = ? AND t.id_venta IS NULL ORDER BY t.creado DESC LIMIT 1", array((int)$idEspera))->row();
		if (!$f) return null;
		$c = json_decode((string)$f->cuerpo, true);
		$cant = array();
		foreach (is_array($c) && isset($c['detalle']) && is_array($c['detalle']) ? $c['detalle'] : array() as $l) {
			$id = (int)($l['id_producto'] ?? 0);
			if ($id > 0) $cant[$id] = ($cant[$id] ?? 0) + (float)($l['cantidad'] ?? 0);
		}
		foreach ($this->quitados($db, (string)$f->uuid) as $id => $q) {
			if (isset($cant[$id])) $cant[$id] = max(0, $cant[$id] - $q);
		}
		$nombres = array();
		if ($cant) {
			foreach ($db->query('SELECT id_producto, nombre_producto FROM producto WHERE id_producto IN (' . implode(',', array_map('intval', array_keys($cant))) . ')')->result() as $p) {
				$nombres[(int)$p->id_producto] = (string)$p->nombre_producto;
			}
		}
		$lista = array();
		foreach ($cant as $id => $q) $lista[] = array('id_producto' => $id, 'nombre' => $nombres[$id] ?? ('Producto ' . $id), 'cantidad' => $q);
		return array('uuid' => (string)$f->uuid, 'numero' => (string)$f->numero, 'totem' => (string)$f->totem,
			'nombre' => is_array($c) ? (string)($c['nombre'] ?? '') : '', 'total' => (int)$f->total, 'id_venta_espera' => (int)$idEspera, 'cantidades' => $lista,
			'entrega' => $this->entregaDe($c));
	}

	/** Un pedido del tótem con pago en caja y su venta en espera: estado de la espera y la caja que la cargó. */
	public function pedidoCargado($db, $uuid)
	{
		if (!is_string($uuid) || !preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $uuid) || !$this->disponible($db) || !$this->conAuditoria($db)) return null;
		$f = $db->query("SELECT t.uuid, COALESCE(t.numero, '') AS numero, t.total, COALESCE(t.id_venta_espera, 0) AS id_venta_espera, t.id_venta,
				COALESCE(i.nombre, '') AS totem, COALESCE(e.estado, '') AS espera, COALESCE(e.id_caja_cierre, 0) AS id_caja_cierre
			FROM totem_pedido_web t LEFT JOIN integracion_web i ON i.id_integracion = t.id_integracion
			LEFT JOIN caja_venta_espera e ON e.id_venta_espera = t.id_venta_espera
			WHERE t.uuid = ? AND t.pago = 'caja'", array($uuid))->row();
		if (!$f) return null;
		return array('uuid' => (string)$f->uuid, 'numero' => (string)$f->numero, 'total' => (int)$f->total, 'id_venta_espera' => (int)$f->id_venta_espera,
			'id_venta' => $f->id_venta === null ? null : (int)$f->id_venta, 'totem' => (string)$f->totem, 'espera' => (string)$f->espera,
			'id_caja_cierre' => (int)$f->id_caja_cierre);
	}

	/** El pedido volvió a quedar en espera (otra venta en espera): sigue siendo el mismo pedido. */
	public function enlazarEspera($db, $uuid, $idEspera)
	{
		$db->query("UPDATE totem_pedido_web SET id_venta_espera = ?, actualizado = now() WHERE uuid = ? AND pago = 'caja' AND id_venta IS NULL",
			array((int)$idEspera, (string)$uuid));
	}

	/** Se cobró en la caja: queda enlazada la venta (si después se anula, el tótem lo ve anulado). */
	public function marcarCobrado($db, $uuid, $idVenta)
	{
		$db->query("UPDATE totem_pedido_web SET id_venta = ?, folio = (SELECT v.folio FROM venta v WHERE v.id_venta = ?), actualizado = now()
			WHERE uuid = ? AND pago = 'caja' AND id_venta IS NULL", array((int)$idVenta, (int)$idVenta, (string)$uuid));
	}

	/**
	 * Consultas > Auditoría del tótem: los pedidos del período (por el día en que llegaron) con lo que pasó con cada uno y sus
	 * observaciones: anulado, productos quitados, cobrado por menos de lo pedido, cargado en una caja y sin resolver, con error.
	 * Solo lee (no actualiza el estado guardado).
	 */
	public function auditoria($db, $desde, $hasta)
	{
		$this->exigir($db);
		$fecha = function ($s, $def) { $t = is_string($s) ? strtotime($s) : false; return $t ? date('Y-m-d', $t) : $def; };
		$de = $fecha($desde, date('Y-m-d', strtotime('-6 days')));
		$a = $fecha($hasta, date('Y-m-d'));
		if ($a < $de) list($de, $a) = array($a, $de);
		$this->preparacion = $this->config($db)['preparacion'];
		$aud = $this->conAuditoria($db);
		$hayKds = $db->query("SELECT to_regclass('public.kds_comanda_web') IS NOT NULL AS hay")->row();
		$hayKds = $hayKds && ($hayKds->hay === 't' || $hayKds->hay === true);
		$kds = $hayKds ? "(SELECT k.kds_estado FROM kds_comanda_web k WHERE k.external_id = 'resto-v-' || t.id_venta AND k.kds_estado IS NOT NULL
				ORDER BY k.actualizado DESC LIMIT 1)" : 'NULL';
		$conTx = $this->conPagos($db) && $this->conMaquinas($db);
		$selEsp = $aud ? "e.estado AS espera, COALESCE(e.motivo_anulacion, '') AS motivo_espera, COALESCE(ue.nombre_usuario, '') AS usuario_espera,
				COALESCE(e.id_caja_cierre, 0) AS caja_espera, COALESCE(to_char(e.fecha_cierre, 'YYYY-MM-DD HH24:MI:SS'), '') AS fecha_espera,
				GREATEST(0, EXTRACT(EPOCH FROM (now() AT TIME ZONE '" . self::TZ . "' - e.fecha_cierre)))::bigint AS segundos_espera"
			: "NULL AS espera, '' AS motivo_espera, '' AS usuario_espera, 0 AS caja_espera, '' AS fecha_espera, 0 AS segundos_espera";
		$joinEsp = $aud ? 'LEFT JOIN caja_venta_espera e ON e.id_venta_espera = t.id_venta_espera LEFT JOIN usuario ue ON ue.id_usuario = e.id_usuario_cierre' : '';
		$selTx = $conTx ? "x.estado AS tx_estado, COALESCE(x.mensaje, '') AS tx_mensaje, COALESCE(to_char(x.fecha_creacion, 'YYYY-MM-DD HH24:MI:SS'), '') AS tx_fecha"
			: "NULL AS tx_estado, '' AS tx_mensaje, '' AS tx_fecha";
		$joinTx = $conTx ? 'LEFT JOIN pago_electronico_web_tx x ON x.tx_id = t.tx_pago_web' : '';
		$filas = $db->query("SELECT t.uuid, COALESCE(i.nombre, '') AS totem, COALESCE(t.numero, '') AS numero, t.pago, COALESCE(t.medio, '') AS medio, t.estado,
				t.id_venta, t.id_venta_espera, t.total, COALESCE(t.cuerpo::text, '') AS cuerpo, COALESCE(t.respuesta->>'error', '') AS error,
				to_char(t.creado AT TIME ZONE '" . self::TZ . "', 'YYYY-MM-DD HH24:MI:SS') AS fecha,
				(v.id_venta IS NOT NULL AND upper(COALESCE(v.mensaje_pedido, '')) LIKE 'ANULADA%') AS anulada,
				COALESCE(v.total, 0) AS venta_total, COALESCE(v.folio, 0) AS venta_folio, $kds AS kds, $selEsp, $selTx
			FROM totem_pedido_web t LEFT JOIN integracion_web i ON i.id_integracion = t.id_integracion
			LEFT JOIN venta v ON v.id_venta = t.id_venta $joinEsp $joinTx
			WHERE (t.creado AT TIME ZONE '" . self::TZ . "')::date BETWEEN ? AND ?
			ORDER BY t.creado DESC LIMIT 3000", array($de, $a))->result();

		// Eventos de la Caja: los marcados con el pedido y los de sus ventas en espera (la original y las que se volvieron a dejar)
		$eventos = array();
		if ($aud && $filas) {
			$uuids = array_map(function ($f) { return (string)$f->uuid; }, $filas);
			$sel = "SELECT a.id_caja_auditoria, a.evento, COALESCE(a.id_venta_espera, 0) AS id_venta_espera, a.id_caja, a.monto, a.unidades, COALESCE(a.detalle::text, '') AS detalle,
					COALESCE(a.motivo, '') AS motivo, to_char(a.fecha, 'YYYY-MM-DD HH24:MI:SS') AS fecha, COALESCE(u.nombre_usuario, '') AS usuario
				FROM caja_auditoria a LEFT JOIN usuario u ON u.id_usuario = a.id_usuario";
			$porUuid = array();
			$esperaDe = array();
			foreach ($filas as $f) if ((int)$f->id_venta_espera > 0) $esperaDe[(int)$f->id_venta_espera] = (string)$f->uuid;
			foreach ($db->query("$sel WHERE a.detalle->'totem'->>'uuid' IN ? ORDER BY a.fecha, a.id_caja_auditoria", array($uuids))->result() as $ev) {
				$d = json_decode((string)$ev->detalle, true);
				$u = (string)($d['totem']['uuid'] ?? '');
				$porUuid[$u][] = $ev;
				if (!empty($d['anterior'])) $esperaDe[(int)$d['anterior']] = $u;
				if ((int)$ev->id_venta_espera > 0) $esperaDe[(int)$ev->id_venta_espera] = $u;
			}
			if ($esperaDe) {
				foreach ($db->query("$sel WHERE a.id_venta_espera IN ? AND a.evento IN ('espera_recuperada', 'espera_anulada')
						AND (a.detalle->'totem' IS NULL) ORDER BY a.fecha, a.id_caja_auditoria", array(array_keys($esperaDe)))->result() as $ev) {
					$porUuid[$esperaDe[(int)$ev->id_venta_espera]][] = $ev;
				}
			}
			foreach ($porUuid as $u => $lista) {
				usort($lista, function ($x, $y) { return strcmp($x->fecha, $y->fecha) ?: (int)$x->id_caja_auditoria - (int)$y->id_caja_auditoria; });
				$eventos[$u] = $lista;
			}
		}

		$medios = array('debito' => 'débito', 'credito' => 'crédito', 'qr' => 'QR', 'tarjeta' => 'tarjeta');
		$res = array();
		$k = array('pedidos' => 0, 'monto' => 0, 'anulados' => 0, 'monto_anulado' => 0, 'quitados' => 0, 'monto_quitado' => 0, 'menos' => 0,
			'monto_menos' => 0, 'sin_resolver' => 0, 'con_observaciones' => 0);
		foreach ($filas as $f) {
			$estado = $this->estadoActual($f);
			$c = json_decode((string)$f->cuerpo, true);
			$productos = $this->textoDetalle($db, is_array($c) && isset($c['detalle']) && is_array($c['detalle']) ? $c['detalle'] : array());
			$hitos = array();
			$hitos[] = array('orden' => 0, 'fecha' => $f->fecha, 'titulo' => 'Pedido recibido del tótem' . ($f->totem !== '' ? ' «' . $f->totem . '»' : ''),
				'texto' => ($f->pago === 'caja' ? 'Paga en caja' : 'Pagado en el tótem' . (isset($medios[$f->medio]) ? ' con ' . $medios[$f->medio] : ''))
					. ($productos !== '' ? ' · ' . $productos : ''), 'usuario' => '', 'monto' => (int)$f->total, 'nivel' => 'info');
			if ($f->tx_estado !== null && $f->tx_estado !== '') {
				$ok = in_array($f->tx_estado, array('aprobado', 'registrada'), true);
				$hitos[] = array('orden' => 1, 'fecha' => $f->tx_fecha, 'titulo' => 'Cobro en la máquina de DataRestoWeb: ' . ($ok ? 'aprobado' : $f->tx_estado),
					'texto' => $f->tx_mensaje, 'usuario' => '', 'monto' => (int)$f->total, 'nivel' => $ok ? 'info' : 'alerta');
			}
			$quitadas = 0; $montoQuitado = 0; $cobrado = null;
			foreach ($eventos[(string)$f->uuid] ?? array() as $ev) {
				$d = json_decode((string)$ev->detalle, true);
				if (!is_array($d)) $d = array();
				$caja = ' · Caja N° ' . (int)$ev->id_caja;
				switch ($ev->evento) {
					case 'espera_recuperada':
						$hitos[] = array('fecha' => $ev->fecha, 'titulo' => 'Cargado en la venta para cobrarlo', 'texto' => trim($caja, ' ·'),
							'usuario' => $ev->usuario, 'monto' => (int)$ev->monto, 'nivel' => 'info');
						break;
					case 'totem_linea_quitada':
						$quitadas++;
						$montoQuitado += (int)$ev->monto;
						$hitos[] = array('fecha' => $ev->fecha, 'titulo' => 'Quitó ' . $this->cantidadTexto((float)($d['quitado'] ?? 0)) . ' × ' . ($d['nombre'] ?? 'producto'),
							'texto' => 'Justificación: ' . $ev->motivo . (isset($d['quedan']) ? ' · quedan ' . $this->cantidadTexto((float)$d['quedan']) : '') . $caja,
							'usuario' => $ev->usuario, 'monto' => -(int)$ev->monto, 'nivel' => 'alerta');
						break;
					case 'totem_en_espera':
						$hitos[] = array('fecha' => $ev->fecha, 'titulo' => 'Vuelve a quedar en espera' . (!empty($d['nombre']) ? ' «' . $d['nombre'] . '»' : ''),
							'texto' => 'Sigue siendo el mismo pedido' . $caja, 'usuario' => $ev->usuario, 'monto' => 0, 'nivel' => 'info');
						break;
					case 'espera_anulada':
						$hitos[] = array('fecha' => $ev->fecha, 'titulo' => !empty($d['cargada']) ? 'Pedido anulado en la venta' : 'Pedido anulado',
							'texto' => 'Justificación: ' . $ev->motivo . $caja, 'usuario' => $ev->usuario, 'monto' => (int)$ev->monto, 'nivel' => 'critico');
						break;
					case 'totem_cobrado':
						$cobrado = (int)($d['cobrado'] ?? $ev->monto);
						$menos = (int)($d['pedido'] ?? $f->total) - $cobrado;
						$hitos[] = array('fecha' => $ev->fecha, 'titulo' => 'Cobrado en la caja' . (!empty($d['folio']) ? ' · documento N° ' . (int)$d['folio'] : ''),
							'texto' => 'Pedido ' . $this->pesos((int)($d['pedido'] ?? $f->total)) . ', cobrado ' . $this->pesos($cobrado)
								. ($menos > 0 ? ' (' . $this->pesos($menos) . ' menos)' : ($menos < 0 ? ' (' . $this->pesos(-$menos) . ' más)' : '')) . $caja,
							'usuario' => $ev->usuario, 'monto' => $cobrado, 'nivel' => $menos > 0 ? 'alerta' : 'info');
						break;
				}
			}
			if ($f->anulada === 't' || $f->anulada === true) {
				$hitos[] = array('fecha' => '', 'titulo' => 'Venta anulada' . ((int)$f->venta_folio ? ' · documento N° ' . (int)$f->venta_folio : ''),
					'texto' => 'La anulación (con su motivo) está en Consultas > Anulación de ventas', 'usuario' => '', 'monto' => (int)$f->venta_total, 'nivel' => 'critico');
			}
			// Observaciones
			$obs = array();
			if ($estado === 'anulado') $obs[] = array('tipo' => 'anulado', 'texto' => 'Anulado', 'nivel' => 'mal');
			if ($quitadas) $obs[] = array('tipo' => 'quitados', 'texto' => $quitadas === 1 ? '1 producto quitado' : $quitadas . ' productos quitados', 'nivel' => 'alerta');
			if ($cobrado === null && $f->pago === 'caja' && $f->id_venta) $cobrado = (int)$f->venta_total;
			$menos = $cobrado !== null && $f->pago === 'caja' ? max(0, (int)$f->total - $cobrado) : 0;
			if ($menos > 0) $obs[] = array('tipo' => 'menos', 'texto' => 'Cobrado ' . $this->pesos($menos) . ' menos', 'nivel' => 'alerta');
			$sinResolver = $estado === 'en_caja' && !$f->id_venta && (int)$f->segundos_espera > 1800;
			if ($sinResolver) $obs[] = array('tipo' => 'sin_resolver', 'texto' => 'Cargado y sin cobrar', 'nivel' => 'alerta');
			if ($estado === 'error') $obs[] = array('tipo' => 'error', 'texto' => 'Con error', 'nivel' => 'mal');
			foreach ($hitos as $j => &$h) if (!isset($h['orden'])) $h['orden'] = 10 + $j;   // empates en el mismo segundo: el orden de la bitácora
			unset($h);
			usort($hitos, function ($x, $y) {
				if ($x['fecha'] === '' || $y['fecha'] === '') return $x['fecha'] === $y['fecha'] ? 0 : ($x['fecha'] === '' ? 1 : -1);
				return strcmp($x['fecha'], $y['fecha']) ?: $x['orden'] - $y['orden'];
			});
			foreach ($hitos as &$h) unset($h['orden']);
			unset($h);
			$k['pedidos']++;
			$k['monto'] += (int)$f->total;
			if ($estado === 'anulado') { $k['anulados']++; $k['monto_anulado'] += (int)$f->total; }
			if ($quitadas) { $k['quitados']++; $k['monto_quitado'] += $montoQuitado; }
			if ($menos > 0) { $k['menos']++; $k['monto_menos'] += $menos; }
			if ($sinResolver) $k['sin_resolver']++;
			if ($obs) $k['con_observaciones']++;
			$res[] = array('uuid' => (string)$f->uuid, 'fecha' => $f->fecha, 'totem' => (string)$f->totem, 'numero' => (string)$f->numero,
				'nombre' => is_array($c) ? (string)($c['nombre'] ?? '') : '', 'pago' => (string)$f->pago, 'medio' => (string)$f->medio, 'estado' => $estado,
				'total' => (int)$f->total, 'cobrado' => $cobrado !== null ? $cobrado : ($f->pago !== 'caja' && $f->id_venta ? (int)$f->venta_total : null),
				'folio' => (int)$f->venta_folio ?: null, 'productos' => $productos, 'error' => (string)$f->error,
				'motivo' => (string)$f->motivo_espera, 'observaciones' => $obs, 'hitos' => $hitos);
		}
		return array('desde' => $de, 'hasta' => $a, 'bitacora' => $aud, 'totales' => $k, 'pedidos' => $res);
	}

	/** «2 × PIZZA (+ QUESO), 1 × BEBIDA» del detalle de un pedido. */
	private function textoDetalle($db, $detalle)
	{
		static $nombres = array();
		$faltan = array();
		$idsAg = array();
		foreach ($detalle as $l) {
			$id = (int)($l['id_producto'] ?? 0);
			if ($id > 0 && !isset($nombres[$id])) $faltan[$id] = true;
			foreach ((array)($l['agregados'] ?? array()) as $a) if ((int)$a > 0) $idsAg[(int)$a] = true;
		}
		if ($faltan) {
			foreach ($db->query('SELECT id_producto, nombre_producto FROM producto WHERE id_producto IN (' . implode(',', array_keys($faltan)) . ')')->result() as $p) {
				$nombres[(int)$p->id_producto] = (string)$p->nombre_producto;
			}
		}
		// 05-12-2026: los agregados del tótem son id de agregados (no de productos): su nombre es el del producto agregado
		$nomAg = $this->nombresAgregados($db, array_keys($idsAg));
		$partes = array();
		foreach ($detalle as $l) {
			$id = (int)($l['id_producto'] ?? 0);
			$ag = array();
			foreach ((array)($l['agregados'] ?? array()) as $x) if (isset($nomAg[(int)$x])) $ag[] = $nomAg[(int)$x];
			foreach ((array)($l['textos'] ?? array()) as $t) $ag[] = (string)$t;   // 05-12-2026: lo elegido de un menú o promo
			$partes[] = $this->cantidadTexto((float)($l['cantidad'] ?? 0)) . ' × ' . ($nombres[$id] ?? 'Producto ' . $id) . ($ag ? ' (+ ' . implode(', ', $ag) . ')' : '');
		}
		return implode(', ', $partes);
	}

	/** 05-12-2026: id_agregado => nombre del producto agregado (lo que manda el tótem en «agregados»). */
	private function nombresAgregados($db, $ids)
	{
		$ids = array_values(array_filter(array_map('intval', (array)$ids)));
		if (!$ids) return array();
		$res = array();
		foreach ($db->query('SELECT a.id_agregado, p.nombre_producto FROM agregados a JOIN producto p ON p.id_producto = a.id_producto
			WHERE a.id_agregado IN (' . implode(',', $ids) . ')')->result() as $r) {
			$res[(int)$r->id_agregado] = (string)$r->nombre_producto;
		}
		return $res;
	}

	private function cantidadTexto($n)
	{
		return rtrim(rtrim(number_format((float)$n, 3, '.', ''), '0'), '.');
	}

	private function pesos($n)
	{
		return ($n < 0 ? '-$' : '$') . number_format(abs((int)$n), 0, '.', ',');
	}

	/** Los UUID son únicos en la base y están ligados al tótem que creó el pedido. */
	private function pedidoPrevio($db, $i, $uuid)
	{
		$q = $db->query('SELECT id_integracion, estado, respuesta::text AS respuesta FROM totem_pedido_web WHERE uuid = ?', array($uuid));
		if (!$q) throw new Exception('No se pudo consultar el pedido', 500);
		$prev = $q->row();
		if ($prev && (int)$prev->id_integracion !== (int)$i->id_integracion) {
			throw new Exception('El identificador del pedido ya está en uso', 409);
		}
		return $prev;
	}

	// =====================================================================
	// Pedido
	// =====================================================================

	/**
	 * @param array $ctx db, srv, bd, integracion (de IntegracionClaves::autenticar)
	 * @param array $b   uuid, numero, pago (pagado|caja), medio (tarjeta|qr), monto, cotizacion_token, nombre, observacion,
	 *                   detalle, papel (58|80), entrega (servir|llevar; 05-12-2026)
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
		// 05-12-2026: debito, credito o qr (TotemOne anterior: tarjeta o qr)
		$medio = isset($b['medio']) && is_string($b['medio']) && in_array($b['medio'], array('debito', 'credito', 'qr'), true) ? $b['medio'] : 'tarjeta';
		$detalle = $this->normalizarDetalle(isset($b['detalle']) ? $b['detalle'] : null, $db);

		$clave = 'totem:' . $uuid;
		$db->query('SELECT pg_advisory_lock(hashtext(?))', array($clave));
		try {
			$prev = $this->pedidoPrevio($db, $i, $uuid);
			if ($prev && ($prev->estado === 'cobrando' || $prev->estado === 'no_pagado')) {
				// 05-12-2026: se cobró en la máquina de DataRestoWeb (ApiTotem/cobro): la venta la registra el cobro aprobado
				$r = $this->cobroInterno($db, $i, $uuid, true);
				if (!empty($r['pedido'])) return $r['pedido'] + array('duplicado' => true);
				if ($r['cobro']['estado'] === 'pendiente') throw new Exception('El cobro en la máquina aún no termina: el pedido se registra al aprobarse', 409);
				if ($r['cobro']['estado'] === 'aprobado') throw new Exception($r['cobro']['mensaje'], 409);
				throw new Exception('No se registra el pedido: el pago en la máquina no se aprobó (' . $r['cobro']['mensaje'] . ')', 409);
			}
			if ($prev && $prev->estado !== 'error') {
				$r = json_decode((string)$prev->respuesta, true);
				return (is_array($r) ? $r : array()) + array('duplicado' => true);
			}
			$cfg = $this->config($db);
			if (!$cfg['activo']) throw new Exception('El tótem está desactivado en la empresa (Herramientas > Integraciones > Tótem)', 403);
			// 05-12-2026: pagado → venta en la caja del tótem (su usuario y su caja); paga en caja → venta en espera en una caja
			// abierta de la sucursal (la cobra cualquier caja desde la pestaña «Tótem» o «Ventas en espera"), sin abrir la del tótem
			$caja = $pago === 'caja' ? $this->cajaParaEspera($db, $i) : $this->cajaTotem($db, $i);
			$cuerpo = array('numero' => $numero, 'pago' => $pago, 'medio' => $medio, 'nombre' => $nombre, 'observacion' => $obs, 'detalle' => $detalle,
				'monto' => isset($b['monto']) ? (int)$b['monto'] : null, 'entrega' => $this->entrega($b['entrega'] ?? ''));
			if ($pago === 'caja') {
				$res = $this->pedidoEnCaja($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $detalle);
				$fila = array('estado' => 'pago_pendiente', 'id_venta' => null, 'id_venta_espera' => $res['id_venta_espera'], 'folio' => null, 'total' => $res['total']);
			} else {
				$res = $this->pedidoPagado($db, $i, $cfg, $caja, $uuid, $numero, $nombre, $obs, $medio, $detalle, $b);
				$fila = array('estado' => $cfg['preparacion'] ? 'en_preparacion' : 'registrado', 'id_venta' => $res['id_venta'], 'id_venta_espera' => null, 'folio' => $res['folio'], 'total' => $res['total']);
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
					WHERE totem_pedido_web.id_integracion = EXCLUDED.id_integracion AND totem_pedido_web.estado = 'error'",
					array($uuid, (int)$i->id_integracion, $numero, $pago, isset($b['monto']) ? (int)$b['monto'] : 0,
						json_encode(array('detalle' => $detalle, 'entrega' => $this->entrega($b['entrega'] ?? '')), JSON_UNESCAPED_UNICODE),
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
		$idFpago = (int)$this->fpagoDeMedio($cfg, $medio);   // 05-12-2026: débito, crédito o QR con su forma de pago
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
				'agregados' => $l['agregados'], 'extras' => array(), 'nota' => $l['nota'],
				'menu' => isset($l['menu']) ? $l['menu'] : array());   // 05-12-2026: lo elegido de un menú o promo en el tótem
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
	/**
	 * 05-12-2026: caja abierta de la sucursal del tótem donde queda la venta en espera de un pedido «paga en caja».
	 * Prefiere las cajas de personas (no la del usuario del tótem) y la más reciente. Las ventas en espera se ven y se cobran
	 * desde cualquier caja de la sucursal (Mventasespera::filtroSucursal), así que esta caja solo las ancla a la sucursal.
	 */
	public function cajaParaEspera($db, $i)
	{
		$this->CI->load->model('Mcaja');
		$this->CI->load->helper('sucursal_empresa');
		$suc = (int)$i->id_sucursal_intranet;
		$filtro = $suc > 0 && es_multisucursal($db) ? ' AND COALESCE(' . sucursal_de_id_caja_sql($db, 'c.id_caja') . ', 0) IN (0, ' . $suc . ')' : '';
		$caja = $db->query("SELECT c.* FROM caja c WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = ?$filtro
			ORDER BY (c.id_usuario = ?) ASC, c.id_caja DESC LIMIT 1", array(Mcaja::COMPUTADOR, (int)$i->id_usuario_web))->row();
		if (!$caja) throw new Exception('No hay ninguna caja abierta en la sucursal para recibir el pedido con pago en caja: abre una caja en DataRestoWeb o paga en el tótem.', 409);
		return $caja;
	}

	public function cajaTotem($db, $i)
	{
		$idUsuario = (int)$i->id_usuario_web;
		$idControl = (int)$i->id_control_caja;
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
				$this->CI->Mcaja->abrirCaja($idUsuario, 0, $idControl);
			} catch (Exception $e) {
				throw new Exception('No se pudo abrir la caja del tótem: ' . $e->getMessage() . ' (Herramientas > Integraciones > Tótem)', 409);
			}
			$caja = $this->CI->Mcaja->cajaAbierta($idUsuario);
			if (!$caja) throw new Exception('No se pudo abrir la caja del tótem', 409);
		}
		if ($idControl > 0 && (int)$caja->id_control_caja !== $idControl) {
			throw new Exception('El usuario del tótem tiene abierta otra caja. Cierra esa caja o cambia la asignación del tótem.', 409);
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
		$this->preparacion = $this->config($db)['preparacion'];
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

	// =====================================================================
	// Pestaña «Tótem» de la Caja (05-12-2026, pedido de Carlos)
	// =====================================================================

	/**
	 * Pedidos del tótem para la Caja. Solo lee (no cambia el estado guardado). activo = el tótem está en uso (Herramientas >
	 * Integraciones > Tótem) y hay algún tótem vinculado; si no, la Caja no muestra la pestaña.
	 * Pendientes: los de las últimas 24 h por cobrar en caja, registrados, en preparación o listos. Con $todos, todos los de hoy.
	 * pendientes / por_cobrar: cuántos pendientes hay (y cuántos de ellos se pagan en caja), con cualquiera de los dos filtros.
	 * Sucursal: con $idSucursal > 0, solo los tótems cuya caja es de esa sucursal (o no tiene sucursal).
	 */
	public function pedidosCaja($db, $todos = false, $idSucursal = 0)
	{
		$vacio = array('activo' => false, 'pedidos' => array(), 'pendientes' => 0, 'por_cobrar' => 0);
		if (!$this->disponible($db)) return $vacio;
		$cfg = $this->config($db);
		if (!$cfg['activo']) return $vacio;
		$this->preparacion = $cfg['preparacion'];
		$this->CI->load->helper('sucursal_empresa');
		$sucSql = 'COALESCE(' . control_caja_sucursal_sql($db, 'cc') . ', 0)';
		$filtroSuc = (int)$idSucursal > 0 ? " AND $sucSql IN (0, " . (int)$idSucursal . ')' : '';
		$integraciones = $db->query("SELECT i.id_integracion, i.nombre FROM integracion_web i
			LEFT JOIN control_caja cc ON cc.id_control_caja = i.id_control_caja
			WHERE i.tipo = 'totem' AND i.activo IS TRUE AND i.revocado IS NULL$filtroSuc ORDER BY i.id_integracion")->result();
		if (!$integraciones) return $vacio;
		$nombres = array();
		foreach ($integraciones as $r) $nombres[(int)$r->id_integracion] = (string)$r->nombre;

		$hayKds = $db->query("SELECT to_regclass('public.kds_comanda_web') IS NOT NULL AS hay")->row();
		$hayKds = $hayKds && ($hayKds->hay === 't' || $hayKds->hay === true);
		$hayEspera = $db->query("SELECT to_regclass('public.caja_venta_espera') IS NOT NULL AS hay")->row();
		$hayEspera = $hayEspera && ($hayEspera->hay === 't' || $hayEspera->hay === true);
		$kds = $hayKds ? "(SELECT k.kds_estado FROM kds_comanda_web k WHERE k.external_id = 'resto-v-' || t.id_venta AND k.kds_estado IS NOT NULL
				ORDER BY k.actualizado DESC LIMIT 1)" : 'NULL';
		$esp = $hayEspera ? '(SELECT e.estado FROM caja_venta_espera e WHERE e.id_venta_espera = t.id_venta_espera)' : 'NULL';
		// 05-12-2026 (auditoría): quién lo cargó en la venta (o lo anuló) y la justificación de la anulación
		$espUsuario = $hayEspera ? "(SELECT COALESCE(u.nombre_usuario, '') FROM caja_venta_espera e LEFT JOIN usuario u ON u.id_usuario = e.id_usuario_cierre
				WHERE e.id_venta_espera = t.id_venta_espera)" : "''";
		$espMotivo = $hayEspera ? "(SELECT COALESCE(e.motivo_anulacion, '') FROM caja_venta_espera e WHERE e.id_venta_espera = t.id_venta_espera)" : "''";
		// Siempre las últimas 24 h (incluyen todo lo de hoy): así el contador de pendientes es el mismo con los dos filtros
		$hoy = "t.creado >= (date_trunc('day', now() AT TIME ZONE '" . self::TZ . "') AT TIME ZONE '" . self::TZ . "')";
		$filas = $db->query("SELECT t.uuid, t.id_integracion, COALESCE(t.numero, '') AS numero, t.pago, COALESCE(t.medio, '') AS medio, t.estado,
				t.id_venta, t.id_venta_espera, t.folio, t.total, COALESCE(t.cuerpo::text, '') AS cuerpo,
				to_char(t.creado AT TIME ZONE '" . self::TZ . "', 'HH24:MI') AS hora,
				GREATEST(0, EXTRACT(EPOCH FROM (now() - t.creado)))::bigint AS segundos, ($hoy) AS hoy,
				(v.id_venta IS NOT NULL AND upper(COALESCE(v.mensaje_pedido, '')) LIKE 'ANULADA%') AS anulada,
				$kds AS kds, $esp AS espera, COALESCE(t.respuesta->>'error', '') AS error, COALESCE($espUsuario, '') AS usuario_espera,
				COALESCE($espMotivo, '') AS motivo_espera
			FROM totem_pedido_web t LEFT JOIN venta v ON v.id_venta = t.id_venta
			WHERE t.id_integracion IN (" . implode(',', array_keys($nombres)) . ") AND t.creado > now() - interval '1 day'
			ORDER BY t.creado DESC LIMIT 500")->result();

		// Nombres de los productos y agregados del detalle (el pedido guarda solo los id)
		$detalles = array();
		$ids = array();
		$idsAg = array();   // 05-12-2026: id de agregados (no de productos)
		foreach ($filas as $f) {
			$c = json_decode((string)$f->cuerpo, true);
			$d = is_array($c) && isset($c['detalle']) && is_array($c['detalle']) ? $c['detalle'] : array();
			$detalles[$f->uuid] = array('detalle' => $d, 'nombre' => is_array($c) ? (string)($c['nombre'] ?? '') : '',
				'observacion' => is_array($c) ? (string)($c['observacion'] ?? '') : '', 'entrega' => $this->entregaDe($c));
			foreach ($d as $l) {
				$ids[(int)($l['id_producto'] ?? 0)] = true;
				foreach ((array)($l['agregados'] ?? array()) as $a) $idsAg[(int)$a] = true;
			}
		}
		unset($ids[0]);
		$productos = array();
		if ($ids) {
			foreach ($db->query('SELECT id_producto, nombre_producto FROM producto WHERE id_producto IN (' . implode(',', array_keys($ids)) . ')')->result() as $p) {
				$productos[(int)$p->id_producto] = (string)$p->nombre_producto;
			}
		}
		$nomAg = $this->nombresAgregados($db, array_keys($idsAg));

		$pendientes = array('pago_pendiente', 'registrado', 'en_preparacion', 'listo');
		$res = array();
		$nPend = 0;
		$nCobrar = 0;
		foreach ($filas as $f) {
			$estado = $this->estadoActual($f);
			$pend = in_array($estado, $pendientes, true);
			if ($pend) $nPend++;
			if ($estado === 'pago_pendiente') $nCobrar++;
			if ($todos ? !($f->hoy === 't' || $f->hoy === true) : !$pend) continue;
			$items = array();
			foreach ($detalles[$f->uuid]['detalle'] as $l) {
				$id = (int)($l['id_producto'] ?? 0);
				$ag = array();
				foreach ((array)($l['agregados'] ?? array()) as $a) if (isset($nomAg[(int)$a])) $ag[] = $nomAg[(int)$a];
				foreach ((array)($l['textos'] ?? array()) as $t) $ag[] = (string)$t;   // 05-12-2026: lo elegido de un menú o promo
				$items[] = array('nombre' => $productos[$id] ?? ('Producto ' . $id), 'cantidad' => (float)($l['cantidad'] ?? 0),
					'agregados' => implode(', ', $ag), 'nota' => (string)($l['nota'] ?? ''));
			}
			$res[] = array('uuid' => (string)$f->uuid, 'totem' => $nombres[(int)$f->id_integracion] ?? '', 'numero' => (string)$f->numero,
				'nombre' => $detalles[$f->uuid]['nombre'], 'observacion' => $detalles[$f->uuid]['observacion'],
				'pago' => (string)$f->pago, 'medio' => (string)$f->medio, 'estado' => $estado,
				'id_venta' => $f->id_venta === null ? null : (int)$f->id_venta, 'folio' => $f->folio === null ? null : (int)$f->folio,
				'id_venta_espera' => $f->id_venta_espera === null ? null : (int)$f->id_venta_espera, 'total' => (int)$f->total,
				'hora' => (string)$f->hora, 'hoy' => ($f->hoy === 't' || $f->hoy === true), 'segundos' => (int)$f->segundos,
				'error' => (string)$f->error, 'items' => $items,
				// 05-12-2026: quién lo cargó en la venta (en_caja) o lo anuló (anulado), y la justificación
				'usuario_caja' => (string)$f->usuario_espera, 'motivo' => (string)$f->motivo_espera,
				// 05-12-2026: servir | llevar ('' en pedidos de un TotemOne que aún no lo envía)
				'entrega' => $detalles[$f->uuid]['entrega']);
		}
		return array('activo' => true, 'pedidos' => $res, 'pendientes' => $nPend, 'por_cobrar' => $nCobrar);
	}

	/**
	 * registrado → en_preparacion → listo → entregado (lo que marca el monitor de cocina); anulado si se anuló la venta.
	 * Pago en caja: pago_pendiente → en_caja (el cajero la sacó de la espera para cobrarla) o anulado.
	 */
	private $preparacion = false;

	private function estadoActual($f)
	{
		if ($f->estado === 'error') return 'error';
		// 05-12-2026: cobrándose en la máquina de DataRestoWeb, o el cobro no se aprobó
		if ($f->estado === 'cobrando' || $f->estado === 'no_pagado') return $f->estado;
		if ($f->pago === 'caja') {
			if ($f->espera === 'anulada') return 'anulado';
			// 05-12-2026: cobrado en la caja (venta enlazada) y anulado después
			if (!empty($f->id_venta) && ($f->anulada === 't' || $f->anulada === true)) return 'anulado';
			if ($f->espera === 'recuperada') return 'en_caja';
			return 'pago_pendiente';
		}
		if ($f->anulada === 't' || $f->anulada === true) return 'anulado';
		$k = (string)$f->kds;
		if ($k === 'delivered' || $k === 'completed') return 'entregado';
		if ($k === 'ready') return 'listo';
		if (in_array($k, array('preparing', 'in_progress', 'accepted', 'started'), true)) return 'en_preparacion';
		// 05-12-2026: «Pedidos pagados pasan directo a En preparación» (Herramientas > Integraciones > Tótem)
		return $this->preparacion ? 'en_preparacion' : 'registrado';
	}

	private function texto($v, $max)
	{
		return is_scalar($v) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string)$v)), 0, $max) : '';
	}

	/** 05-12-2026: para servir aquí o para llevar (lo elige el cliente en el tótem): servir | llevar | '' (TotemOne anterior: no lo envía). */
	private function entrega($v)
	{
		return is_string($v) && in_array($v, array('servir', 'llevar'), true) ? $v : '';
	}

	/** Entrega guardada en el cuerpo de un pedido (servir | llevar | ''). */
	private function entregaDe($c)
	{
		return is_array($c) ? $this->entrega($c['entrega'] ?? '') : '';
	}
}
