<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Datos para la app móvil: lectura del catálogo y registro de cajas/ventas.
 *
 * El esquema no es igual en todos los clientes (ej: fpago.escortesia vs
 * fpago.es_cortesia), por eso cada columna opcional se revisa contra
 * information_schema antes de usarla.
 */
class MapiMovil extends CI_Model
{
	function __construct()
	{
		parent::__construct();
	}

	/**
	 * 10-11-2026: el usuario se valida con la API de la intranet (AppWebLogin, igual que el login
	 * web) y la base de la empresa sale de validarCliente. Nada de database.php.
	 * Devuelve null si la clave no es válida, o array('error' => ...) si la intranet no responde
	 * o no entrega la base de la empresa.
	 */
	public function validarUsuario($correo, $clave, $idSoftware)
	{
		$this->load->model('Mlogin');
		$fila = $this->Mlogin->login_user($correo, $clave, $idSoftware, false);
		if (!$fila) {
			$f = is_array($this->Mlogin->ultimo_fallo) ? $this->Mlogin->ultimo_fallo : array();
			if (!empty($f['transitorio']) || ($f['motivo'] ?? '') === 'sin_apikey') {
				return array('error' => $this->Mlogin->mensajeUltimoFallo(), 'status' => 503);
			}
			return null;
		}
		if (empty($fila->nombre_conexion)) {
			return null;
		}

		$rut = number_format((int)$fila->rut, 0, ',', '.');
		if ((int)$fila->rut < 10000000) {
			$rut = '0' . $rut;
		}
		$this->load->library('ConexionesTenant');
		$con = $this->conexionestenant->resolverDesdeIntranet($rut . '-' . $fila->dv, (int)$fila->id_sucursal, $idSoftware, $fila->abreviatura);
		if (!$con['ok']) {
			log_message('error', 'ApiMovil: sin base para ' . $fila->nombre_conexion . ' (' . $con['motivo'] . ')');
			return array('error' => 'No se pudo obtener la base de datos de la empresa', 'status' => 503);
		}
		// Diccionario local: así los tokens ya emitidos (que solo traen nombre_conexion) siguen sirviendo.
		// v1.96.0: un usuario de una sucursal con base propia (mismo RUT, otra base) queda como "<nombre>_s<id>" y no pisa a la principal
		$fila->nombre_conexion = ConexionesTenant::nombreConexion($fila->nombre_conexion, $con['id_sucursal_base']);
		$this->conexionestenant->guardar($fila->nombre_conexion, $con['db_server'], $con['bd_name']);
		if (ConexionesTenant::esClienteVariasBases($con)) {
			ConexionesTenant::bitacoraSucursal('ingreso_app', array('correo' => (string)$correo, 'id_sucursal_usuario' => (int)$fila->id_sucursal,
				'nombre_conexion' => $fila->nombre_conexion) + ConexionesTenant::resumenBases($con));
		}

		// Nombre del usuario en la base de la empresa (si no, el de la intranet o el correo)
		$nombre = isset($fila->nombre_usuario) && $fila->nombre_usuario !== '' ? $fila->nombre_usuario : $correo;
		$db = $this->conexionestenant->conectar($con['db_server'], $con['bd_name'], array('db_debug' => FALSE));
		if ($db && $db->conn_id) {
			$q = $db->query('SELECT nombre_usuario FROM usuario WHERE id_usuario = ?', array((int)$fila->id_usuario_cliente));
			$u = $q ? $q->row() : null;
			if ($u && trim((string)$u->nombre_usuario) !== '') {
				$nombre = $u->nombre_usuario;
			}
		}

		return array(
			'id_usuario' => (int)$fila->id_usuario_cliente,
			'id_cliente' => (int)$fila->id_cliente,
			'nombre_usuario' => $nombre,
			'nombre_cliente' => isset($fila->nombre_cliente) ? $fila->nombre_cliente : '',
			'nombre_fantasia' => isset($fila->nombre_fantasia) ? $fila->nombre_fantasia : '',
			'nombre_conexion' => $fila->nombre_conexion,
			'db_server' => $con['db_server'],
			'bd_name' => $con['bd_name'],
			// 04-12-2026: sucursal de la intranet del usuario (va en el token: pedidos sin caja abierta → monitor de cocina)
			'id_sucursal' => isset($fila->id_sucursal) ? (int)$fila->id_sucursal : 0,
			// 10-12-2026 (app DataResto): RUT de la empresa con puntos y guion y abreviatura del software, como en la sesión
			// del ingreso web (rut_cliente_intranet, abreviatura_software); ApiMovil/sesion los pone en la sesión de la app
			'rut_cliente' => $rut . '-' . $fila->dv,
			'abreviatura' => isset($fila->abreviatura) ? (string)$fila->abreviatura : '',
		);
	}

	public function catalogo($nombreConexion, $soloMoviles)
	{
		$db = $this->conectarTenant($nombreConexion);
		if (!$db) {
			return array('error' => 'No se pudo conectar a la base de datos del cliente');
		}

		$cols = $this->columnas($db, array('producto', 'familia', 'fpago', 'configuracion', 'usuario', 'cliente', 'agregados', 'mensaje_producto'));
		$tiene = function ($tabla, $columna) use ($cols) {
			return isset($cols[$tabla][$columna]);
		};

		// Familias
		$orden = $tiene('familia', 'orden_familia') ? 'COALESCE(orden_familia, 0)' : '0';
		$q = "SELECT id_familia, nombre_familia, $orden AS orden FROM familia";
		if ($tiene('familia', 'vigente')) $q .= " WHERE vigente IS NOT FALSE";
		$familias = array();
		foreach ($db->query($q . " ORDER BY 3, 2")->result() as $f) {
			$familias[] = array(
				'id_familia' => (int)$f->id_familia,
				'nombre' => $f->nombre_familia,
				'orden' => (int)$f->orden,
			);
		}

		$subfamilias = array();
		foreach ($db->query("SELECT id_subfamilia, nombre_subfamilia, COALESCE(id_familia, 0) AS id_familia FROM subfamilia ORDER BY 2")->result() as $s) {
			$subfamilias[] = array(
				'id_subfamilia' => (int)$s->id_subfamilia,
				'nombre' => $s->nombre_subfamilia,
				'id_familia' => (int)$s->id_familia,
			);
		}

		// Productos vendibles. La columna "visible en móviles" cambia de nombre según la versión del POS.
		$colMovil = null;
		foreach (array('ver_en_dispositivos_moviles', 'permitir_dispositivo_movil') as $c) {
			if ($tiene('producto', $c)) { $colMovil = $c; break; }
		}
		$selMovil = $colMovil ? "(p.$colMovil IS TRUE)::int" : '1';
		$selPesable = $tiene('producto', 'es_pesable') ? '(p.es_pesable IS TRUE)::int' : '0';
		$q = "SELECT p.id_producto, p.nombre_producto, p.cbarra, COALESCE(p.id_familia, 0) AS id_familia,
				COALESCE(p.id_subfamilia, 0) AS id_subfamilia, $selMovil AS movil, $selPesable AS pesable
			FROM producto p
			WHERE p.vigente IS TRUE AND p.venta_publico IS NOT FALSE";
		if ($soloMoviles && $colMovil) $q .= " AND p.$colMovil IS TRUE";
		$productos = array();
		$idsProductos = array();
		foreach ($db->query($q . " ORDER BY p.nombre_producto")->result() as $p) {
			$idsProductos[(int)$p->id_producto] = true;
			$productos[] = array(
				'id_producto' => (int)$p->id_producto,
				'nombre' => $p->nombre_producto,
				'cbarra' => $p->cbarra,
				'id_familia' => (int)$p->id_familia,
				'id_subfamilia' => (int)$p->id_subfamilia,
				'movil' => (int)$p->movil === 1,
				'pesable' => (int)$p->pesable === 1,
			);
		}

		$listas = array();
		foreach ($db->query("SELECT id_lprecio, nombre_lprecio FROM lprecio ORDER BY nombre_lprecio")->result() as $l) {
			$listas[] = array('id_lprecio' => (int)$l->id_lprecio, 'nombre' => $l->nombre_lprecio);
		}

		$precios = array();
		foreach ($db->query("SELECT id_producto, id_lprecio, total FROM detalle_lprecio WHERE total > 0 AND id_producto IS NOT NULL AND id_lprecio IS NOT NULL")->result() as $d) {
			if (!isset($idsProductos[(int)$d->id_producto])) continue;
			$precios[] = array(
				'id_producto' => (int)$d->id_producto,
				'id_lprecio' => (int)$d->id_lprecio,
				'total' => round((float)$d->total),
			);
		}

		// Formas de pago
		$colCortesia = $tiene('fpago', 'escortesia') ? 'escortesia' : ($tiene('fpago', 'es_cortesia') ? 'es_cortesia' : null);
		$selCortesia = $colCortesia ? "($colCortesia IS TRUE)::int" : '0';
		$q = "SELECT id_fpago, nombre_fpago, $selCortesia AS cortesia FROM fpago";
		if ($tiene('fpago', 'vigente')) $q .= " WHERE vigente IS NOT FALSE";
		$formasPago = array();
		foreach ($db->query($q . " ORDER BY id_fpago")->result() as $fp) {
			$formasPago[] = array(
				'id_fpago' => (int)$fp->id_fpago,
				'nombre' => $fp->nombre_fpago,
				'cortesia' => (int)$fp->cortesia === 1,
			);
		}

		// Configuración general (columnas opcionales)
		$config = array('id_lprecio_publico' => 0, 'por_iva' => 19, 'id_fpago_defecto' => 0);
		$mapa = array('id_lpreciopublico' => 'id_lprecio_publico', 'por_iva' => 'por_iva', 'id_fpago_defecto' => 'id_fpago_defecto');
		$selConfig = array();
		foreach ($mapa as $columna => $clave) {
			if ($tiene('configuracion', $columna)) $selConfig[] = $columna;
		}
		if ($selConfig) {
			$fila = $db->query("SELECT " . implode(', ', $selConfig) . " FROM configuracion LIMIT 1")->row_array();
			foreach ($selConfig as $columna) {
				if (isset($fila[$columna])) $config[$mapa[$columna]] = (float)$fila[$columna];
			}
		}

		// Cajeros. Nunca se envía la clave: solo un hash para validar offline en el teléfono.
		$usuarios = array();
		$q = "SELECT id_usuario, nombre_usuario, COALESCE(clave, '') AS clave"
			. ($tiene('usuario', 'esadmin') ? ", (esadmin IS TRUE)::int AS esadmin" : ", 0 AS esadmin")
			. " FROM usuario";
		if ($tiene('usuario', 'vigente')) $q .= " WHERE vigente IS NOT FALSE";
		foreach ($db->query($q . " ORDER BY nombre_usuario")->result() as $u) {
			$usuarios[] = array(
				'id_usuario' => (int)$u->id_usuario,
				'nombre' => $u->nombre_usuario,
				'esadmin' => (int)$u->esadmin === 1,
				'clave_hash' => $u->clave === '' ? null : $this->hashClave($nombreConexion, (int)$u->id_usuario, $u->clave),
			);
		}

		$clientes = array();
		if (isset($cols['cliente'])) {
			$selRut = $tiene('cliente', 'rut') && $tiene('cliente', 'dv') ? "COALESCE(rut::text || '-' || dv, '')" : "''";
			$selTel = $tiene('cliente', 'telefono') ? "COALESCE(telefono, '')" : "''";
			$q = "SELECT id_cliente, nombre_cliente, $selRut AS rut, $selTel AS telefono FROM cliente WHERE nombre_cliente IS NOT NULL";
			if ($tiene('cliente', 'vigente')) $q .= " AND vigente IS NOT FALSE";
			foreach ($db->query($q . " ORDER BY nombre_cliente")->result() as $c) {
				$clientes[] = array(
					'id_cliente' => (int)$c->id_cliente,
					'nombre' => $c->nombre_cliente,
					'rut' => $c->rut,
					'telefono' => $c->telefono,
				);
			}
		}

		// Agregados (extras con valor adicional) y mensajes por producto: solo existen en clientes restaurante
		$agregados = array();
		if (isset($cols['agregados'])) {
			$q = "SELECT a.id_agregado, a.id_producto_maestro, a.id_producto, p.nombre_producto,
					COALESCE(a.cantidad, 1) AS cantidad, COALESCE(a.valor, 0) AS valor
				FROM agregados a JOIN producto p ON p.id_producto = a.id_producto
				WHERE 1 = 1";
			if ($tiene('agregados', 'vigente')) $q .= " AND a.vigente IS NOT FALSE";
			if ($tiene('agregados', 'eliminado')) $q .= " AND a.eliminado IS NOT TRUE";
			foreach ($db->query($q . " ORDER BY a.id_producto_maestro, p.nombre_producto")->result() as $a) {
				if (!isset($idsProductos[(int)$a->id_producto_maestro])) continue;
				$agregados[] = array(
					'id_agregado' => (int)$a->id_agregado,
					'id_producto_maestro' => (int)$a->id_producto_maestro,
					'id_producto' => (int)$a->id_producto,
					'nombre' => $a->nombre_producto,
					'cantidad' => (float)$a->cantidad,
					'valor' => round((float)$a->valor),
				);
			}
		}

		// v1.75.0 (pedido del usuario): sin mensajes predefinidos; la nota se escribe a mano (la lista va vacía para la app)
		$mensajes = array();

		// v1.24.1: menús (Productos > Menú) para que la app pueda armarlos: por producto-menú sus categorías (min, max,
		// estricto) y los productos de cada una con su costo adicional. En pedidoMesa van como detalle[].menu =
		// [{id: id de la opción, cantidad}]. Una app que no los mande sigue vendiendo el menú como un producto (como antes).
		$menus = array();
		$cm = $this->columnas($db, array('menu', 'categoria_menu', 'detalle_categoria_menu'));
		if (isset($cm['menu'], $cm['categoria_menu'], $cm['detalle_categoria_menu']) && $tiene('producto', 'id_menu')) {
			$rows = $db->query("SELECT p.id_producto AS id_menu_producto, m.id_menu, m.nombre_menu, c.id_categoria_menu, c.nombre_categoria_menu,
					COALESCE(c.cantidad_minima, 0) AS minimo, COALESCE(c.cantidad_maxima, 0) AS maximo, (c.estricto IS TRUE) AS estricto,
					d.id_detalle_categoria_menu, d.id_producto, pd.nombre_producto, COALESCE(d.costo_adicional_venta, 0) AS adicional
				FROM producto p
				JOIN menu m ON m.id_menu = p.id_menu AND m.vigente IS NOT FALSE
				JOIN categoria_menu c ON c.id_menu = m.id_menu AND c.vigente IS NOT FALSE
				JOIN detalle_categoria_menu d ON d.id_categoria_menu = c.id_categoria_menu AND d.vigente IS NOT FALSE
				JOIN producto pd ON pd.id_producto = d.id_producto AND pd.vigente IS TRUE
				WHERE p.vigente IS TRUE AND COALESCE(p.id_menu, 0) > 0
				ORDER BY p.id_producto, COALESCE(c.orden, 0), c.id_categoria_menu, pd.nombre_producto");
			$porMenu = array();
			foreach (($rows ? $rows->result() : array()) as $r) {
				$idP = (int)$r->id_menu_producto;
				if (!isset($idsProductos[$idP])) continue;
				if (!isset($porMenu[$idP])) $porMenu[$idP] = array('id_producto' => $idP, 'id_menu' => (int)$r->id_menu, 'nombre' => $r->nombre_menu, 'categorias' => array());
				$idC = (int)$r->id_categoria_menu;
				if (!isset($porMenu[$idP]['categorias'][$idC])) {
					$porMenu[$idP]['categorias'][$idC] = array('id' => $idC, 'nombre' => $r->nombre_categoria_menu, 'min' => max(0, (int)$r->minimo),
						'max' => max(0, (int)$r->maximo), 'estricto' => $r->estricto === 't' || $r->estricto === true, 'opciones' => array());
				}
				$porMenu[$idP]['categorias'][$idC]['opciones'][] = array('id' => (int)$r->id_detalle_categoria_menu, 'id_producto' => (int)$r->id_producto,
					'nombre' => $r->nombre_producto, 'adicional' => max(0, (int)$r->adicional));
			}
			// v1.41.0: las promos normales ya no son menús (su producto tiene id_menu = 0): no salen aquí, van abajo
			foreach ($porMenu as $mn) { $mn['categorias'] = array_values($mn['categorias']); $menus[] = $mn; }
		}
		// v1.41.0: promos normales (promo_web + promo_producto_web, migración 20261126120000) con la misma forma de menú que
		// arma la Caja (Mcaja::promosNormales): fija = una categoría por producto con su cantidad obligatoria; "elige N" = una
		// categoría con todos. La opción es id_promo_producto_web, que es lo que valida la Caja al recibir el pedido.
		// v1.72.0: la promo es el producto con es_promo_web y "elige N" en producto.promo_elegir_web (migración
		// 20261210180000); promo_web ya no se lee
		$cp = $this->columnas($db, array('producto', 'promo_producto_web'));
		if (isset($cp['promo_producto_web'], $cp['producto']['es_promo_web'], $cp['producto']['promo_elegir_web'])) {
			$rows = $db->query("SELECT p.id_producto AS id_promo, COALESCE(p.promo_elegir_web, 0) AS elegir, p.nombre_producto AS nombre_promo, pp.id_promo_producto_web,
					pp.id_producto, pp.cantidad, pd.nombre_producto
				FROM producto p
				JOIN promo_producto_web pp ON pp.id_producto_promo = p.id_producto AND pp.vigente IS TRUE
				JOIN producto pd ON pd.id_producto = pp.id_producto AND pd.vigente IS TRUE
				WHERE p.es_promo_web IS TRUE AND p.vigente IS TRUE
				ORDER BY p.id_producto, pp.orden, pp.id_promo_producto_web");
			$porPromo = array();
			foreach (($rows ? $rows->result() : array()) as $r) {
				$idP = (int)$r->id_promo;
				if (!isset($idsProductos[$idP])) continue;
				$n = (int)$r->elegir;
				if (!isset($porPromo[$idP])) $porPromo[$idP] = array('id_producto' => $idP, 'id_menu' => 0, 'nombre' => $r->nombre_promo, 'categorias' => array());
				$op = array('id' => (int)$r->id_promo_producto_web, 'id_producto' => (int)$r->id_producto, 'nombre' => $r->nombre_producto, 'adicional' => 0);
				if ($n > 0) {
					if (!isset($porPromo[$idP]['categorias'][0])) $porPromo[$idP]['categorias'][0] = array('id' => -$idP, 'nombre' => 'ELIGE ' . $n, 'min' => $n, 'max' => $n, 'estricto' => true, 'opciones' => array());
					$porPromo[$idP]['categorias'][0]['opciones'][] = $op;
				} else {
					$q = max(1, (int)$r->cantidad);
					$porPromo[$idP]['categorias'][] = array('id' => $op['id'], 'nombre' => $r->nombre_producto, 'min' => $q, 'max' => $q, 'estricto' => true, 'opciones' => array($op));
				}
			}
			foreach ($porPromo as $mn) { $mn['categorias'] = array_values($mn['categorias']); $menus[] = $mn; }
		}

		$db->close();
		return array(
			'familias' => $familias,
			'subfamilias' => $subfamilias,
			'productos' => $productos,
			'listas_precio' => $listas,
			'precios' => $precios,
			'formas_pago' => $formasPago,
			'config' => $config,
			'usuarios' => $usuarios,
			'clientes' => $clientes,
			'agregados' => $agregados,
			'mensajes' => $mensajes,
			'menus' => $menus,   // v1.24.1
		);
	}

	/**
	 * Hash con el que la app valida la clave del cajero sin conexión.
	 * Debe calcularse igual en la app: sha256("<conexion>:<id_usuario>:<clave>").
	 */
	// ====================== Subida de cajas y ventas ======================
	//
	// Se escribe en las mismas tablas del POS (caja, venta, detalle_venta, pago_venta,
	// detalle_caja, detalle_pagocaja) para que los reportes web las muestren igual.
	// La tabla movil_sync guarda qué uuid del teléfono ya se registró (no se duplica
	// aunque el teléfono reenvíe). Las columnas que no existen en un cliente se omiten.

	const COMPUTADOR = 'APP MOVIL';

	public function subir($nombreConexion, $body, $opciones)
	{
		$db = $this->conectarTenant($nombreConexion);
		if (!$db) {
			return array('error' => 'No se pudo conectar a la base de datos del cliente');
		}
		try {
			$zona = new DateTimeZone(!empty($opciones['zona']) ? $opciones['zona'] : 'America/Santiago');
		} catch (Exception $e) {
			return array('error' => 'api_movil_zona inválida');
		}

		$cols = $this->columnas($db, array(
			'venta', 'detalle_venta', 'pago_venta', 'caja', 'detalle_pagocaja', 'detalle_caja', 'consolidado_ventas',
			'ctacte_cliente', 'movil_sync', 'tdocumento', 'configuracion', 'usuario', 'cliente', 'turno', 'canal_venta', 'fpago',
		));
		foreach (array('venta', 'detalle_venta', 'pago_venta', 'caja', 'tdocumento') as $t) {
			if (!isset($cols[$t])) return array('error' => 'La base del cliente no tiene la tabla ' . $t);
		}
		// 16-11-2026: la tabla la crea la migración 20261114120000 (antes se creaba aquí, dentro de la petición)
		if (!isset($cols['movil_sync'])) {
			return array('error' => 'Falta la tabla movil_sync en la base del cliente: hay que correr las migraciones (php index.php despliegue esquema)', 'status' => 409);
		}

		$caja = $body['caja'];
		$movimientos = isset($body['movimientos']) && is_array($body['movimientos']) ? $body['movimientos'] : array();
		$ventas = isset($body['ventas']) && is_array($body['ventas']) ? $body['ventas'] : array();
		$porIva = isset($body['por_iva']) ? (float)$body['por_iva'] : 19;

		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape($zona->getName()));
			$ctx = $this->contexto($db, $cols, $opciones);
			$ctx['zona'] = $zona;
			$ctx['por_iva'] = $ctx['por_iva_base'] !== null ? $ctx['por_iva_base'] : $porIva;

			$idCaja = $this->subirCaja($db, $cols, $ctx, $caja);
			$this->subirMovimientos($db, $cols, $ctx, $idCaja, $caja['uuid'], $movimientos);

			$resultado = array();
			foreach ($ventas as $v) {
				$resultado[] = $this->subirVenta($db, $cols, $ctx, $idCaja, $v);
			}

			$cerrada = false;
			if (!empty($body['cierre']) && is_array($body['cierre'])) {
				$cerrada = $this->cerrarCajaWeb($db, $cols, $ctx, $idCaja, $caja, $body['cierre']);
			}

			$db->trans_commit();
			return array('id_caja' => $idCaja, 'ventas' => $resultado, 'caja_cerrada' => $cerrada);
		} catch (Exception $e) {
			$db->trans_rollback();
			log_message('error', 'ApiMovil subir (' . $nombreConexion . '): ' . $e->getMessage());
			return array('error' => $e->getMessage(), 'status' => $e->getCode() >= 400 ? $e->getCode() : 500);
		}
	}

	/** Datos de la empresa que se repiten en cada venta. */
	private function contexto($db, $cols, $opciones)
	{
		$ctx = array();

		$idTdoc = isset($opciones['id_tdocumento']) ? (int)$opciones['id_tdocumento'] : 0;
		if (!$idTdoc) {
			$r = $this->q($db, "SELECT id_tdocumento FROM tdocumento
				WHERE upper(nombre_tdocumento) LIKE '%COMPROBANTE INTERNO%' ORDER BY id_tdocumento LIMIT 1")->row();
			if (!$r) {
				throw new Exception('No existe el tipo de documento COMPROBANTE INTERNO (tabla tdocumento). '
					. 'Créalo o configura api_movil_id_tdocumento.', 409);
			}
			$idTdoc = (int)$r->id_tdocumento;
		}
		$ctx['id_tdocumento'] = $idTdoc;

		$pub = 0;
		if (isset($cols['configuracion']['id_cliente_publico'])) {
			$r = $this->q($db, 'SELECT id_cliente_publico FROM configuracion LIMIT 1')->row();
			$pub = $r ? (int)$r->id_cliente_publico : 0;
		}
		if (!$pub && isset($cols['cliente'])) {
			$r = $this->q($db, 'SELECT min(id_cliente) AS id FROM cliente')->row();
			$pub = $r ? (int)$r->id : 0;
		}
		$ctx['id_cliente_publico'] = $pub;

		$ctx['usuarios'] = array();
		if (isset($cols['usuario'])) {
			foreach ($this->q($db, 'SELECT id_usuario FROM usuario ORDER BY id_usuario')->result() as $u) {
				$ctx['usuarios'][(int)$u->id_usuario] = true;
			}
		}

		$ctx['fpagos'] = array();
		if (isset($cols['fpago'])) {
			foreach ($this->q($db, 'SELECT id_fpago FROM fpago')->result() as $f) {
				$ctx['fpagos'][(int)$f->id_fpago] = true;
			}
		}

		$ctx['id_turno'] = 0;
		if (isset($cols['turno'])) {
			$r = $this->q($db, 'SELECT min(id_turno) AS id FROM turno')->row();
			$ctx['id_turno'] = $r && $r->id ? (int)$r->id : 0;
		}
		// 14-11-2026: listas de precio válidas y la pública (configuracion.id_lpreciopublico)
		$ctx['lprecios'] = array();
		foreach ($this->q($db, 'SELECT id_lprecio FROM lprecio')->result() as $l) $ctx['lprecios'][(int)$l->id_lprecio] = true;
		$ctx['id_lprecio_publico'] = $ctx['lprecios'] ? (int)min(array_keys($ctx['lprecios'])) : 0;
		if (isset($cols['configuracion']['id_lpreciopublico'])) {
			$r = $this->q($db, 'SELECT COALESCE(id_lpreciopublico, 0) AS id FROM configuracion LIMIT 1')->row();
			if ($r && isset($ctx['lprecios'][(int)$r->id])) $ctx['id_lprecio_publico'] = (int)$r->id;
		}
		// El IVA es el de la empresa, no el que manda el teléfono
		$ctx['por_iva_base'] = null;
		if (isset($cols['configuracion']['por_iva'])) {
			$r = $this->q($db, 'SELECT por_iva FROM configuracion LIMIT 1')->row();
			if ($r && is_numeric($r->por_iva) && (float)$r->por_iva > 0) $ctx['por_iva_base'] = (float)$r->por_iva;
		}
		$ctx['id_canal_venta'] = 1;
		if (isset($cols['canal_venta'])) {
			$r = $this->q($db, 'SELECT min(id_canal_venta) AS id FROM canal_venta')->row();
			if ($r && $r->id) $ctx['id_canal_venta'] = (int)$r->id;
		}
		return $ctx;
	}

	private function subirCaja($db, $cols, $ctx, $caja)
	{
		$clave = 'caja:' . $caja['uuid'];
		$m = $this->mapa($db, $clave);
		if ($m) return (int)$m->id_web;

		$apertura = $this->fechaLocal($ctx, isset($caja['fecha_apertura']) ? $caja['fecha_apertura'] : null);
		$fondo = (int)(isset($caja['fondo_inicial']) ? $caja['fondo_inicial'] : 0);
		$id = $this->insertar($db, $cols, 'caja', array(
			'fecha' => substr($apertura, 0, 10) . ' 00:00:00',
			'id_usuario' => $this->usuarioValido($ctx, isset($caja['id_usuario']) ? $caja['id_usuario'] : 0),
			'ingresos' => 0,
			'egresos' => 0,
			'cerrada' => false,
			'fondo_fijo' => $fondo,
			'fondo_fijo_anterior' => $fondo,
			'fecha_movimiento' => $apertura,
			'id_turno' => $ctx['id_turno'],
			'nombre_computador' => self::COMPUTADOR,
		), 'id_caja');
		$this->q($db, "INSERT INTO movil_sync (clave, tipo, id_web) VALUES (?, 'caja', ?)", array($clave, $id));
		return $id;
	}

	/** Ingresos y retiros de dinero (detalle_caja). */
	private function subirMovimientos($db, $cols, $ctx, $idCaja, $uuidCaja, $movimientos)
	{
		$ingresos = 0;
		$egresos = 0;
		foreach ($movimientos as $mv) {
			$monto = (int)(isset($mv['monto']) ? $mv['monto'] : 0);
			$esIngreso = isset($mv['tipo']) && $mv['tipo'] === 'ingreso';
			if ($esIngreso) $ingresos += $monto; else $egresos += $monto;

			// Sin id (o id 0) la clave era ':0' para todos y se descartaban; se usa el contenido como respaldo
			$idMov = isset($mv['id']) ? (int)$mv['id'] : 0;
			$clave = 'mov:' . $uuidCaja . ':' . ($idMov > 0 ? $idMov : 'h' . substr(sha1(json_encode($mv)), 0, 20));
			if ($monto <= 0) continue;
			if (!isset($cols['detalle_caja']) || $this->mapa($db, $clave)) continue;
			$obs = trim(isset($mv['observacion']) ? (string)$mv['observacion'] : '');
			$id = $this->insertar($db, $cols, 'detalle_caja', array(
				'id_caja' => $idCaja,
				'ingreso' => $esIngreso ? $monto : 0,
				'egreso' => $esIngreso ? 0 : $monto,
				'observacion' => mb_substr($obs, 0, 100),
				'descripcion_corta' => mb_substr($obs, 0, 50),
				'id_ccosto' => 0,
				'fecha_movimiento' => $this->fechaLocal($ctx, isset($mv['fecha']) ? $mv['fecha'] : null),
				'vigente' => true,
			), 'id_detalle_caja');
			$this->q($db, "INSERT INTO movil_sync (clave, tipo, id_web) VALUES (?, 'movimiento', ?)", array($clave, $id));
		}
		// 14-11-2026: los totales salen de lo registrado en detalle_caja (antes un envío sin movimientos los dejaba en 0)
		if (isset($cols['detalle_caja'])) {
			$t = $this->q($db, 'SELECT COALESCE(sum(ingreso), 0) AS i, COALESCE(sum(egreso), 0) AS e FROM detalle_caja WHERE id_caja = ?', array($idCaja))->row();
			$ingresos = (int)$t->i;
			$egresos = (int)$t->e;
		}
		$this->actualizar($db, $cols, 'caja', array('ingresos' => $ingresos, 'egresos' => $egresos), 'id_caja', $idCaja);
	}

	private function subirVenta($db, $cols, $ctx, $idCaja, $v)
	{
		$uuid = isset($v['uuid']) ? (string)$v['uuid'] : '';
		if ($uuid === '' || strlen($uuid) > 80) {
			return array('uuid' => $uuid, 'error' => 'Venta sin uuid');
		}
		$clave = 'venta:' . $uuid;
		$anulada = !empty($v['anulada']);
		$m = $this->mapa($db, $clave);

		if ($m) {
			$idVenta = (int)$m->id_web;
			if ($anulada && $m->estado === 'ok' && $idVenta) {
				$this->anularVentaWeb($db, $cols, $ctx, $idVenta, $v);
				$this->q($db, "UPDATE movil_sync SET estado = 'anulada' WHERE clave = ?", array($clave));
			}
			$r = $idVenta ? $this->q($db, 'SELECT folio FROM venta WHERE id_venta = ?', array($idVenta))->row() : null;
			return array('uuid' => $uuid, 'id_venta' => $idVenta, 'folio' => $r ? (int)$r->folio : 0);
		}

		if ($anulada) {
			// Se anuló antes de llegar a la web: no se registra la venta
			$this->q($db, "INSERT INTO movil_sync (clave, tipo, id_web, estado) VALUES (?, 'venta', 0, 'anulada')", array($clave));
			return array('uuid' => $uuid, 'id_venta' => 0, 'folio' => 0);
		}

		// Si una venta falla (ej: producto borrado en la web) no bloquea al resto del lote
		$this->q($db, 'SAVEPOINT venta_movil');
		try {
			$r = $this->insertarVenta($db, $cols, $ctx, $idCaja, $v);
			$this->q($db, "INSERT INTO movil_sync (clave, tipo, id_web) VALUES (?, 'venta', ?)", array($clave, $r['id_venta']));
			$this->q($db, 'RELEASE SAVEPOINT venta_movil');
			return array('uuid' => $uuid) + $r;
		} catch (Exception $e) {
			$this->q($db, 'ROLLBACK TO SAVEPOINT venta_movil');
			$msg = trim(preg_replace('/\s+/', ' ', preg_replace('/^ERROR:\s*/', '', $e->getMessage())));
			if (strpos($msg, 'producto') !== false && strpos($msg, 'foreign key') !== false) {
				$msg = 'Un producto de la venta ya no existe en la web (' . $msg . ')';
			}
			return array('uuid' => $uuid, 'error' => $msg);
		}
	}

	private function insertarVenta($db, $cols, $ctx, $idCaja, $v)
	{
		$fecha = $this->fechaLocal($ctx, isset($v['fecha']) ? $v['fecha'] : null);
		$dia = substr($fecha, 0, 10);
		$factor = 1 + $ctx['por_iva'] / 100;
		$cortesia = !empty($v['cortesia']);
		$idUsuario = $this->usuarioValido($ctx, isset($v['id_cajero']) ? $v['id_cajero'] : 0);
		$idCliente = !empty($v['id_cliente']) ? (int)$v['id_cliente'] : $ctx['id_cliente_publico'];
		$detalle = isset($v['detalle']) && is_array($v['detalle']) ? array_values($v['detalle']) : array();
		$pagos = isset($v['pagos']) && is_array($v['pagos']) ? $v['pagos'] : array();
		if (!$detalle) throw new Exception('Venta sin productos');
		// Lista de precios: la del teléfono si existe en la web; si no, la pública (antes fallaba la FK fk_venta_lprecio)
		$idLprecio = (int)(isset($v['id_lprecio']) ? $v['id_lprecio'] : 0);
		if (!isset($ctx['lprecios'][$idLprecio])) $idLprecio = $ctx['id_lprecio_publico'];

		// 14-11-2026 (QA): no se confía en los montos del teléfono. Antes se grababa tal cual lo que llegaba
		// (se aceptó una venta con total 100, productos por 56.000 y un pago de 1). Ahora:
		//  - cada línea: producto, cantidad > 0, precio >= 0 y total = cantidad x precio;
		//  - subtotal = suma de las líneas, total = subtotal - descuento, neto e IVA se calculan aquí;
		//  - los pagos tienen que sumar el total.
		// Si algo no cuadra la venta NO se registra y el teléfono recibe el error de esa venta (las demás siguen).
		$subtotal = 0;
		foreach ($detalle as $i => $d) {
			$n = $i + 1;
			$cantidad = round((float)(isset($d['cantidad']) ? $d['cantidad'] : 0), 3);
			$unitario = (int)(isset($d['precio_unitario']) ? $d['precio_unitario'] : 0);
			$bruto = (int)(isset($d['total']) ? $d['total'] : 0);
			if ((int)(isset($d['id_producto']) ? $d['id_producto'] : 0) <= 0) throw new Exception("Línea $n: producto inválido", 422);
			if ($cantidad <= 0) throw new Exception("Línea $n: la cantidad debe ser mayor que 0", 422);
			if ($unitario < 0 || $bruto < 0) throw new Exception("Línea $n: montos negativos", 422);
			if (abs($bruto - (int)round($unitario * $cantidad)) > 1) {
				throw new Exception("Línea $n: el total ($bruto) no es cantidad x precio (" . (int)round($unitario * $cantidad) . ')', 422);
			}
			$subtotal += $bruto;
		}
		$descuento = (int)(isset($v['descuento']) ? $v['descuento'] : 0);
		if ($descuento < 0 || $descuento > $subtotal) throw new Exception('El descuento no puede ser negativo ni mayor que el subtotal', 422);
		$total = $subtotal - $descuento;
		if (isset($v['total']) && abs((int)$v['total'] - $total) > 1) {
			throw new Exception('El total de la venta (' . (int)$v['total'] . ') no cuadra con sus productos menos el descuento (' . $total . ')', 422);
		}
		$sumaPagos = 0;
		foreach ($pagos as $p) {
			$monto = (int)(isset($p['monto']) ? $p['monto'] : 0);
			$vuelto = (int)(isset($p['vuelto']) ? $p['vuelto'] : 0);
			if ($monto < 0 || $vuelto < 0) throw new Exception('Un pago tiene monto o vuelto negativo', 422);
			$sumaPagos += $monto;
		}
		if ((!$cortesia || $pagos) && abs($sumaPagos - $total) > 1) {
			throw new Exception('Los pagos (' . $sumaPagos . ') no cuadran con el total de la venta (' . $total . ')', 422);
		}
		$neto = (int)round($total / $factor);
		$iva = $total - $neto;
		$porDescuento = $subtotal > 0 ? round($descuento * 100 / $subtotal, 2) : 0;

		$notas = array();
		foreach ($detalle as $d) {
			if (!empty($d['nota'])) $notas[] = (isset($d['nombre']) ? $d['nombre'] : '') . ': ' . $d['nota'];
		}
		if (!empty($v['nombre_cliente'])) array_unshift($notas, 'Cliente: ' . $v['nombre_cliente']);
		$observacion = implode(' | ', $notas);

		$r = $this->q($db, 'UPDATE tdocumento SET folio = coalesce(folio, 0) + 1 WHERE id_tdocumento = ? RETURNING folio',
			array($ctx['id_tdocumento']))->row();
		if (!$r) throw new Exception('No existe el tipo de documento ' . $ctx['id_tdocumento']);
		$folio = (int)$r->folio;

		$idVenta = $this->insertar($db, $cols, 'venta', array(
			'id_tdocumento' => $ctx['id_tdocumento'],
			'id_cliente' => $idCliente,
			'id_lprecio' => $idLprecio,
			'id_usuario' => $idUsuario,
			'fecha' => $dia . ' 00:00:00', // como el POS: los reportes filtran por día
			'fecha_transaccion' => $fecha,
			'esconsignacion' => false,
			'subtotal' => $subtotal,
			'descuento' => $descuento,
			'neto' => $neto,
			'iva' => $iva,
			'ila' => 0,
			'total' => $total,
			'id_caja' => $idCaja,
			'folio' => $folio,
			'id_usuario_garzon' => $idUsuario,
			'id_mesa' => 0,
			'por_descuento' => $porDescuento,
			'monto_descuento' => $descuento,
			'subtotal_condescuento' => $total,
			'nombre_computador' => self::COMPUTADOR,
			'version_pdv' => self::COMPUTADOR,
			'mensaje_pedido' => $observacion === '' ? null : mb_substr($observacion, 0, 200),
			'observacion' => $observacion === '' ? null : $observacion,
			'es_cortesia' => $cortesia,
			'venta_directa' => true,
			'fecha_vencimiento' => $dia,
			'id_canal_venta' => $ctx['id_canal_venta'],
			'monto_exento' => 0,
			'monto_afecto' => $cortesia ? 0 : $total,
			'monto_cortesia' => $cortesia ? $total : 0,
			'vigente' => true,
			'esventa' => true,
			'subtotal_bruto' => $subtotal,
			'subtotal_neto' => $neto,
			'subtotal_neto_sin_descuento' => $subtotal / $factor,
			'monto_descuento_global' => $descuento,
			'porcentaje_descuento_global' => $porDescuento,
			'descuento_global_prorrateado_bruto' => $descuento,
			'descuento_global_prorrateado_neto' => $descuento / $factor,
			'subtotal_neto_con_descuento' => $neto,
			'monto_iva' => $iva,
			'total_bruto_con_descuento' => $total,
		), 'id_venta');

		// El descuento global se reparte entre las líneas según su monto
		$repartido = 0;
		$n = count($detalle);
		foreach (array_values($detalle) as $i => $d) {
			$cantidad = round((float)$d['cantidad'], 3);
			$unitario = (int)$d['precio_unitario'];
			$bruto = (int)$d['total'];
			$descLinea = $i === $n - 1 ? $descuento - $repartido
				: ($subtotal > 0 ? (int)round($descuento * $bruto / $subtotal) : 0);
			$repartido += $descLinea;
			$conDesc = $bruto - $descLinea;
			$netoLinea = $bruto / $factor;
			$netoConDesc = $conDesc / $factor;
			$this->insertar($db, $cols, 'detalle_venta', array(
				'id_venta' => $idVenta,
				'id_producto' => (int)$d['id_producto'],
				'nombre_producto' => isset($d['nombre']) ? mb_substr($d['nombre'], 0, 200) : null,
				'descripcion_general' => !empty($d['nota']) ? $d['nota'] : null,
				'cantidad' => $cantidad,
				'bruto_un' => $unitario,
				'bruto_un_lista' => $unitario,
				'precio_unitario_bruto' => $unitario,
				'precio_unitario_neto' => $unitario / $factor,
				'neto_un' => $unitario / $factor,
				'neto_unitario' => $unitario / $factor,
				'subtotal' => $bruto,
				'descuento' => 0,
				'descuento_porcentual' => 0,
				'total_bruto' => $bruto,
				'neto' => $netoLinea,
				'iva' => (int)round($bruto - $netoLinea),
				'ila' => 0,
				'poriva' => $ctx['por_iva'],
				'porila' => 0,
				// Los agregados van como línea propia del producto agregado (descuenta su stock/receta)
				'id_agregado' => 0,
				'id_lprecio' => $idLprecio,
				'nombre_computador' => self::COMPUTADOR,
				'fecha_transaccion' => $fecha,
				'fecha_pedido' => $fecha,
				'fecha_venta' => $dia,
				'subtotal_neto' => $netoLinea,
				'subtotal_neto_sin_descuento' => $netoLinea,
				'monto_descuento_global' => $descLinea,
				'porcentaje_descuento_global' => $porDescuento,
				'descuento_global_prorrateado_bruto' => $descLinea,
				'descuento_global_prorrateado_neto' => $descLinea / $factor,
				'subtotal_neto_con_descuento' => $netoConDesc,
				'monto_iva' => $conDesc - $netoConDesc,
				'monto_ila' => 0,
				'total_bruto_con_descuento' => $conDesc,
				'monto_exento' => 0,
			), null);
		}

		foreach ($pagos as $p) {
			$idFpago = (int)(isset($p['id_fpago']) ? $p['id_fpago'] : 0);
			if ($ctx['fpagos'] && !isset($ctx['fpagos'][$idFpago])) {
				throw new Exception('La forma de pago ' . $idFpago . ' no existe en la web');
			}
			$monto = (int)(isset($p['monto']) ? $p['monto'] : 0);
			$vuelto = (int)(isset($p['vuelto']) ? $p['vuelto'] : 0);
			$this->insertar($db, $cols, 'pago_venta', array(
				'id_cliente' => $idCliente,
				'id_venta' => $idVenta,
				'id_fpago' => $idFpago,
				'fecha_vencimiento' => $dia,
				'numero_documento' => '',
				'valor_compra' => $total,
				'paga_con' => $monto + $vuelto,
				'pagado' => 0,
				'propina' => 0,
				'subtotal' => $monto,
				'monto_pagado' => $monto,
				'vuelto' => $vuelto,
				'fecha_movimiento' => $fecha,
				'fecha_pago' => $dia,
			), null);
		}

		return array('id_venta' => $idVenta, 'folio' => $folio);
	}

	/**
	 * Venta anulada en el teléfono después de subirla: se borran sus líneas y pagos
	 * (los reportes no filtran por vigente) y la cabecera queda en 0 con el motivo.
	 * Nota: no revierte descuentos de stock que hayan hecho los triggers del POS.
	 */
	private function anularVentaWeb($db, $cols, $ctx, $idVenta, $v)
	{
		$r = $this->q($db, 'SELECT total FROM venta WHERE id_venta = ?', array($idVenta))->row();
		if (!$r) return;
		$motivo = trim(isset($v['motivo_anulacion']) ? (string)$v['motivo_anulacion'] : '');

		$this->q($db, 'DELETE FROM pago_venta WHERE id_venta = ?', array($idVenta));
		if (isset($cols['ctacte_cliente']['id_venta'])) {
			$this->q($db, 'DELETE FROM ctacte_cliente WHERE id_venta = ?', array($idVenta));
		}
		if (isset($cols['consolidado_ventas']['id_venta'])) {
			$this->q($db, 'DELETE FROM consolidado_ventas WHERE id_venta = ?', array($idVenta));
		}
		$this->q($db, 'DELETE FROM detalle_venta WHERE id_venta = ?', array($idVenta));

		$cero = array();
		foreach (array('subtotal', 'descuento', 'neto', 'iva', 'total', 'monto_descuento', 'subtotal_condescuento',
			'monto_afecto', 'monto_cortesia', 'subtotal_bruto', 'subtotal_neto', 'subtotal_neto_sin_descuento',
			'monto_descuento_global', 'subtotal_neto_con_descuento', 'monto_iva', 'total_bruto_con_descuento',
			// 14-11-2026: también la propina (seguía sumando en propinas por garzón y en el cierre)
			'valor_propina', 'propina_final', 'monto_comision_propina') as $c) {
			$cero[$c] = 0;
		}
		// 14-11-2026: la web (Caja, reportes, analítica) reconoce una venta anulada por mensaje_pedido = 'ANULADA (...'.
		// Antes la app solo dejaba la observación y la venta aparecía como "venta de $0" sin anular.
		$texto = 'ANULADA ($' . (int)$r->total . '): ' . ($motivo !== '' ? $motivo : 'ANULADA EN APP MOVIL');
		$this->actualizar($db, $cols, 'venta', $cero + array(
			'vigente' => false,
			'mensaje_pedido' => mb_substr($texto, 0, 200),
			'motivo_anulacion' => mb_substr($motivo, 0, 200),
			'fecha_anulacion' => $this->fechaLocal($ctx, isset($v['fecha_anulacion']) ? $v['fecha_anulacion'] : null),
			'id_usuario_anulacion' => $this->usuarioValido($ctx, isset($v['id_cajero']) ? $v['id_cajero'] : 0),
			'observacion' => 'ANULADA EN APP MOVIL. Total original $' . (int)$r->total . ($motivo !== '' ? '. Motivo: ' . $motivo : ''),
		), 'id_venta', $idVenta);
	}

	/**
	 * Cierre de caja con el mismo criterio del POS:
	 * detalle_pagocaja = lo rendido por forma de pago (efectivo = contado - fondo),
	 * diferencia = rendido - (ventas + ingresos - egresos).
	 */
	private function cerrarCajaWeb($db, $cols, $ctx, $idCaja, $caja, $c)
	{
		$clave = 'caja:' . $caja['uuid'];
		$m = $this->mapa($db, $clave);
		if ($m && $m->estado === 'cerrada') return true;

		$fondo = (int)(isset($caja['fondo_inicial']) ? $caja['fondo_inicial'] : 0);
		$ventas = (int)$c['ventas'];
		$ingresos = (int)$c['ingresos'];
		$egresos = (int)$c['egresos'];
		$efectivoRendido = (int)$c['efectivo_contado'] - $fondo;
		$suma = $ventas + $ingresos - $egresos;
		$cierre = $this->fechaLocal($ctx, isset($c['fecha_cierre']) ? $c['fecha_cierre'] : null);

		$rendido = array();
		$efectivoAsignado = false;
		foreach ((isset($c['por_forma_pago']) && is_array($c['por_forma_pago']) ? $c['por_forma_pago'] : array()) as $f) {
			if (!empty($f['cortesia'])) continue;
			$id = (int)$f['id_fpago'];
			if ($ctx['fpagos'] && !isset($ctx['fpagos'][$id])) continue;
			if (!empty($f['efectivo'])) {
				$monto = $efectivoAsignado ? 0 : $efectivoRendido;
				$efectivoAsignado = true;
			} else {
				$monto = (int)$f['monto'];
			}
			$rendido[$id] = (isset($rendido[$id]) ? $rendido[$id] : 0) + $monto;
		}
		$diferencia = array_sum($rendido) - $suma;

		$this->actualizar($db, $cols, 'caja', array(
			'cerrada' => true,
			'fecha_rendicion' => $cierre,
			'id_usuario_rendicion' => $this->usuarioValido($ctx, isset($caja['id_usuario']) ? $caja['id_usuario'] : 0),
			'monto_entregado' => $efectivoRendido,
			'efectivo_entregado' => $efectivoRendido,
			'ventas' => $ventas,
			'ventas_local' => $ventas,
			'total_sistema' => $ventas,
			'diferencia' => $diferencia,
			'descuento' => (int)$c['descuentos'],
			'descuentos' => (int)$c['descuentos'],
			'cortesia' => (int)$c['cortesias'],
			'efectivo_fpago' => (int)$c['efectivo_ventas'],
			'efectivo_venta' => (int)$c['efectivo_ventas'],
			'suma_detalle_caja' => $suma,
			'ingresos' => $ingresos,
			'egresos' => $egresos,
			'propina' => 0,
		), 'id_caja', $idCaja);

		if (isset($cols['detalle_pagocaja'])) {
			$this->q($db, 'DELETE FROM detalle_pagocaja WHERE id_caja = ?', array($idCaja));
			foreach ($rendido as $idFpago => $monto) {
				$this->insertar($db, $cols, 'detalle_pagocaja', array(
					'id_caja' => $idCaja,
					'id_fpago' => $idFpago,
					'monto' => $monto,
					'numero_documento' => '0',
					'fecha_vencimiento' => substr($cierre, 0, 10) . ' 00:00:00',
					'fecha_movimiento' => $cierre,
				), null);
			}
		}
		$this->q($db, "UPDATE movil_sync SET estado = 'cerrada' WHERE clave = ?", array($clave));
		return true;
	}

	// ---------- helpers de escritura ----------

	private function q($db, $sql, $binds = array())
	{
		$r = $db->query($sql, $binds);
		if ($r === FALSE) {
			$e = $db->error();
			throw new Exception($e['message'] ? $e['message'] : 'Error de base de datos');
		}
		return $r;
	}

	/** INSERT solo con las columnas que existen en este cliente. */
	private function insertar($db, $cols, $tabla, $fila, $pk)
	{
		$fila = array_intersect_key($fila, $cols[$tabla]);
		$sql = 'INSERT INTO ' . $tabla . ' (' . implode(', ', array_keys($fila)) . ') VALUES ('
			. implode(', ', array_fill(0, count($fila), '?')) . ')' . ($pk ? ' RETURNING ' . $pk : '');
		$r = $this->q($db, $sql, array_values($fila));
		return $pk ? (int)$r->row()->$pk : 0;
	}

	private function actualizar($db, $cols, $tabla, $fila, $pk, $id)
	{
		$fila = array_intersect_key($fila, $cols[$tabla]);
		if (!$fila) return;
		$sets = array();
		foreach (array_keys($fila) as $c) $sets[] = $c . ' = ?';
		$valores = array_values($fila);
		$valores[] = $id;
		$this->q($db, 'UPDATE ' . $tabla . ' SET ' . implode(', ', $sets) . ' WHERE ' . $pk . ' = ?', $valores);
	}

	private function mapa($db, $clave)
	{
		return $this->q($db, 'SELECT id_web, estado FROM movil_sync WHERE clave = ? FOR UPDATE', array($clave))->row();
	}

	/** Usuario POS que existe en la web; si no (ej: se vendió con el usuario web), el primero. */
	private function usuarioValido($ctx, $id)
	{
		$id = (int)$id;
		if (!$ctx['usuarios'] || isset($ctx['usuarios'][$id])) return $id;
		reset($ctx['usuarios']);
		return key($ctx['usuarios']);
	}

	/** ISO 8601 del teléfono (UTC) -> hora local del negocio, como guarda el POS. */
	private function fechaLocal($ctx, $iso)
	{
		try {
			$d = new DateTime($iso ? (string)$iso : 'now');
		} catch (Exception $e) {
			$d = new DateTime('now');
		}
		$d->setTimezone($ctx['zona']);
		return $d->format('Y-m-d H:i:s');
	}

	private function hashClave($nombreConexion, $idUsuario, $clave)
	{
		return hash('sha256', $nombreConexion . ':' . $idUsuario . ':' . $clave);
	}

	private function conectarTenant($nombreConexion)
	{
		// 10-11-2026: sin database.php. Servidor y base desde el token (ApiMovil::requerirToken los
		// recuerda) o desde el diccionario local; credenciales del servidor desde DbManager.
		$this->load->library('ConexionesTenant');
		// db_debug FALSE: que un error de BD no devuelva HTML a la app
		$conn = $this->conexionestenant->conectarPorNombre($nombreConexion, array('db_debug' => FALSE));
		return ($conn && $conn->conn_id) ? $conn : null;
	}

	private function columnas($db, $tablas)
	{
		$db->select('table_name, column_name');
		$db->from('information_schema.columns');
		$db->where('table_schema', 'public');
		$db->where_in('table_name', $tablas);
		$res = array();
		foreach ($db->get()->result() as $c) {
			$res[$c->table_name][$c->column_name] = true;
		}
		return $res;
	}
}
