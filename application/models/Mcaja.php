<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Caja web: apertura, ventas, movimientos, anulaciones y cierre.
 *
 * Escribe en las mismas tablas del POS (caja, venta, detalle_venta, pago_venta,
 * detalle_caja, detalle_pagocaja) para que los reportes existentes las muestren.
 * Las columnas que no existen en un cliente se omiten (ver insertar/actualizar).
 *
 * Las comandas de mesa registran su consumo al enviarse. El cobro conserva ese
 * registro para las devoluciones. Las líneas sin registro consumen al vender,
 * mediante f_addconsolidado o su equivalente en este modelo.
 */
class Mcaja extends CI_Model
{
	const COMPUTADOR = 'CAJA WEB';
	const TZ = 'America/Santiago';
	// Códigos SII de documentos electrónicos (se imprimen como pendientes de emisión)
	const COD_SII_ELECTRONICOS = array(33, 34, 39, 41, 46, 52, 56, 61);
	/** Propina máxima, en % del total de la venta. */
	const PROPINA_MAX_PCT = 15;
	/** Clave de los bloqueos (pg_advisory_lock) de emisión de documentos electrónicos, junto al id de la venta. */
	const LOCK_DTE = 77001;
	// 14-11-2026: abrir caja (candado por usuario, ver abrirCaja)
	const LOCK_ABRIR_CAJA = 77003;
	// Electrónicos que emite la caja web (boleta, boleta exenta, factura, factura exenta) y la NC
	const COD_SII_EMITIBLES = array(33, 34, 39, 41);
	const COD_SII_NC = 61;
	const COD_SII_FACTURAS = array(33, 34, 46, 52, 56, 61);

	private $cols = array();

	/**
	 * 05-12-2026 (combos y tamaños): exigir el mínimo de agregados de cada categoría del producto
	 * (producto_categoria_agregado_web.minimo). Lo encienden la Caja web y el tótem, que conocen esos mínimos; la app
	 * móvil y el POS de escritorio no los conocen y venden como antes (el máximo sí se revisa siempre).
	 */
	public $exigirMinimos = false;

	function __construct()
	{
		parent::__construct();
		date_default_timezone_set(self::TZ);
		$this->load->helper('kardex');
	}

	// ====================== Lectura ======================

	/**
	 * v1.81.3 (pedido del usuario: "que imprima desde la app cuando tenga la caja abierta, no importa si no está en la caja
	 * o está en el login"): alguna caja de la Caja web abierta en esta base (de cualquier usuario); null si no hay.
	 */
	public function cajaWebAbierta()
	{
		$db = $this->conexion();
		$this->load->helper('sucursal_empresa');
		return $this->q($db, "SELECT c.id_caja, c.id_usuario FROM caja c
			WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = ?" . caja_abierta_filtro_sql($db, 'c') . "
			ORDER BY c.id_caja DESC LIMIT 1", array(self::COMPUTADOR))->row();
	}

	/**
	 * v1.81.3: "Imprimir las comandas de la app de garzones" encendida. v1.124.2 (pedido del usuario: "eso quítalo, que
	 * por defecto siempre vaya marcado, si algún día la necesito te aviso"): ya no hay casilla: siempre encendida
	 * (la columna imprimir_comandas_app queda en la base pero no se lee).
	 */
	public function comandasAppActivas()
	{
		return true;
	}

	public function cajaAbierta($idUsuario)
	{
		$db = $this->conexion();
		// v1.72.2: con una caja por sucursal, la de la sucursal elegida en el menú (sucursal_caja_elegida)
		$this->load->helper('sucursal_empresa');
		return $this->q($db, "SELECT c.*, to_char(c.fecha_movimiento, 'DD/MM/YYYY HH24:MI') AS apertura
			FROM caja c
			WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = ? AND c.id_usuario = ?" . caja_abierta_filtro_sql($db, 'c') . "
			ORDER BY c.id_caja DESC LIMIT 1", array(self::COMPUTADOR, (int)$idUsuario))->row();
	}

	/**
	 * v1.72.2: ¿ya tiene el usuario una caja abierta que impide abrir otra en la sucursal $sucCaja? Con una caja por
	 * sucursal, solo la de esa sucursal (o una sin sucursal); si no, cualquiera (como antes).
	 */
	private function cajaQueImpideAbrir($db, $idUsuario, $sucCaja)
	{
		$this->load->helper('sucursal_empresa');
		$suc = sucursal_caja_sql($db, 'c');
		$porSucursal = (int)$sucCaja > 0 && $suc !== 'NULL' && es_multisucursal($db) && puede_elegir_sucursal($db);
		return $this->q($db, "SELECT c.id_caja FROM caja c WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = ? AND c.id_usuario = ?"
			. ($porSucursal ? " AND COALESCE($suc, 0) IN (0, " . (int)$sucCaja . ')' : '') . ' ORDER BY c.id_caja DESC LIMIT 1',
			array(self::COMPUTADOR, (int)$idUsuario))->row();
	}

	/** Como el POS: la caja nueva parte con el sencillo que dejó el último cierre. */
	public function fondoSugerido($idUsuario)
	{
		$db = $this->conexion();
		$r = $this->q($db, "SELECT fondo_fijo FROM caja
			WHERE cerrada IS TRUE AND nombre_computador = ? AND id_usuario = ?
			ORDER BY id_caja DESC LIMIT 1", array(self::COMPUTADOR, (int)$idUsuario))->row();
		return $r ? (int)$r->fondo_fijo : null;
	}

	public function catalogo($idLprecio, $idUsuario, $idRol)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$idLprecio = (int)$idLprecio ?: $config['id_lprecio_publico'];

		$tiene = $this->columnas($db, array('familia', 'producto', 'fpago', 'tdocumento', 'lprecio', 'subfamilia'));

		$q = "SELECT id_familia, nombre_familia FROM familia";
		if (isset($tiene['familia']['vigente'])) $q .= " WHERE vigente IS NOT FALSE";
		$familias = $this->q($db, $q . " ORDER BY nombre_familia")->result_array();
		// v1.30.3: subfamilias, para filtrar en Favoritos y en la ventana de Productos
		$subfamilias = array();
		$conSub = isset($tiene['subfamilia']['id_subfamilia'], $tiene['subfamilia']['nombre_subfamilia'], $tiene['producto']['id_subfamilia']);
		if ($conSub) {
			foreach ($this->q($db, "SELECT id_subfamilia, nombre_subfamilia, COALESCE(id_familia, 0) AS id_familia FROM subfamilia ORDER BY nombre_subfamilia")->result() as $s) {
				$subfamilias[] = array('id_subfamilia' => (int)$s->id_subfamilia, 'nombre' => (string)$s->nombre_subfamilia, 'id_familia' => (int)$s->id_familia);
			}
		}

		// Precio de la lista elegida; si el producto no está en la lista, su precio_bruto
		// Productos fraccionables (permite_porcion, p. ej. pan por kilo): la caja acepta cantidad con decimales.
		// pedir_cantidad_en_venta: al agregarlo, el cursor va directo a la cantidad.
		$tieneUm = $this->columnas($db, array('umedida'));
		$colFraccion = isset($tiene['producto']['permite_porcion']) ? '(p.permite_porcion IS TRUE)' : 'false';
		$colPedir = isset($tiene['producto']['pedir_cantidad_en_venta']) ? '(p.pedir_cantidad_en_venta IS TRUE)' : 'false';
		// Favoritos marcados en la Carta (migración 20261110190000); sin la columna no hay favoritos
		$colFavorito = isset($tiene['producto']['favorito']) ? '(p.favorito IS TRUE)' : 'false';
		// v1.69.0: las promos (normales y de sushi) tienen su "Favorito en la Caja". v1.72.0: va en producto.favorito, como
		// los productos (migración 20261210180000 copió promo_web.favorito_web y promo_sushi_web.favorito_web).
		// v1.30.3: máximo de agregados a elegir (migración 20261123100000). v1.43.0: -1 = sin límite, 0 = ninguno (ver sqlMaxAgregados)
		$colMaxAg = self::sqlMaxAgregados(isset($tiene['producto']['max_agregados_web']), isset($tiene['producto']['varios_agregados_web']));
		// v1.35.1: "Extras con cobro" del producto (migración 20261124150000)
		$colMaxEx = isset($tiene['producto']['extras_web']) ? '(p.extras_web IS TRUE)' : 'false';
		$usaUm = isset($tiene['producto']['id_umedida']) && isset($tieneUm['umedida']['nombre_umedida']);
		// 05-12-2026: tamaños (migración 20261205220000): grupo, etiqueta y orden; sin las columnas, ningún producto es tamaño
		$conVar = isset($tiene['producto']['id_variante_grupo_web'], $tiene['producto']['variante_web'], $tiene['producto']['orden_variante_web']);
		$colVar = $conVar ? "COALESCE(p.id_variante_grupo_web, 0) AS id_variante_grupo, COALESCE(p.variante_web, '') AS variante, COALESCE(p.orden_variante_web, 0) AS orden_variante"
			: "0 AS id_variante_grupo, '' AS variante, 0 AS orden_variante";
		$q = "SELECT p.id_producto, p.nombre_producto, COALESCE(p.cbarra, '') AS cbarra,
				COALESCE(p.id_familia, 0) AS id_familia, " . ($conSub ? 'COALESCE(p.id_subfamilia, 0)' : '0') . " AS id_subfamilia,
				COALESCE(NULLIF(dl.total, 0), p.precio_bruto, 0) AS precio, " . $this->sqlExento($db, 'p') . " AS exento, " . $this->sqlIla($db, 'p') . " AS ila,
				$colFraccion AS fraccion, $colPedir AS pedir_cantidad, $colFavorito AS favorito, $colMaxAg AS max_agregados, $colMaxEx AS extras, " . ($usaUm ? "COALESCE(um.nombre_umedida, '')" : "''") . " AS umedida,
				$colVar
			FROM producto p
			LEFT JOIN detalle_lprecio dl ON dl.id_producto = p.id_producto AND dl.id_lprecio = ?
			" . ($usaUm ? "LEFT JOIN umedida um ON um.id_umedida = p.id_umedida" : "") . "
			WHERE p.vigente IS TRUE AND p.venta_publico IS NOT FALSE";
		if (isset($tiene['producto']['permitir_venta_sin_precio'])) {
			$q .= " AND (COALESCE(NULLIF(dl.total, 0), p.precio_bruto, 0) > 0 OR p.permitir_venta_sin_precio IS TRUE)";
		} else {
			$q .= " AND COALESCE(NULLIF(dl.total, 0), p.precio_bruto, 0) > 0";
		}
		// Imágenes de la Carta (controlador ImagenProducto): uploads/<rut empresa>/productos/<id>.webp
		if (!class_exists('ImagenProducto', false)) require_once APPPATH . 'controllers/ImagenProducto.php';
		$imagenes = ImagenProducto::imagenesDe(ImagenProducto::carpetaSesion($this->session));
		$productos = array();
		foreach ($this->q($db, $q . " ORDER BY p.nombre_producto", array($idLprecio))->result() as $p) {
			$productos[] = array(
				'id_producto' => (int)$p->id_producto,
				'nombre' => $p->nombre_producto,
				'cbarra' => trim($p->cbarra),
				'id_familia' => (int)$p->id_familia,
				'id_subfamilia' => (int)$p->id_subfamilia,   // v1.30.3
				'precio' => (int)round((float)$p->precio),
				'exento' => $p->exento === 't' || $p->exento === true,
				'ila' => ($p->exento === 't' || $p->exento === true) ? 0 : (float)$p->ila,   // v1.20.0
				'fraccion' => $p->fraccion === 't' || $p->fraccion === true,
				'pedir_cantidad' => $p->pedir_cantidad === 't' || $p->pedir_cantidad === true,
				'favorito' => $p->favorito === 't' || $p->favorito === true,
				'max_agregados' => max(-1, (int)$p->max_agregados),   // v1.30.3 / v1.43.0: -1 = sin límite, 0 = ninguno, N = hasta N
				'extras' => $p->extras === 't' || $p->extras === true,   // v1.35.1: Extras con cobro
				'umedida' => $this->abreviaturaUmedida($p->umedida),
				'imagen' => isset($imagenes[(int)$p->id_producto]) ? $imagenes[(int)$p->id_producto] : null,
				// 05-12-2026: tamaño de un grupo (0 = no es tamaño de nada)
				'id_variante_grupo' => (int)$p->id_variante_grupo,
				'variante' => (string)$p->variante,
				'orden_variante' => (int)$p->orden_variante,
			);
		}
		// 05-12-2026: grupos de tamaños con al menos 2 productos en este catálogo; con uno solo, ese producto va como siempre
		$variantes = array();
		$gruposVar = $conVar ? $this->variantesGrupos($db) : array();
		$cuantos = array();
		foreach ($productos as $pv) if ($pv['id_variante_grupo'] > 0) $cuantos[$pv['id_variante_grupo']] = (isset($cuantos[$pv['id_variante_grupo']]) ? $cuantos[$pv['id_variante_grupo']] : 0) + 1;
		foreach ($productos as $k => $pv) {
			$g = $pv['id_variante_grupo'];
			if ($g <= 0) continue;
			if (!isset($gruposVar[$g]) || $cuantos[$g] < 2) { $productos[$k]['id_variante_grupo'] = 0; continue; }
			$variantes[$g] = $gruposVar[$g];
		}
		$variantes = array_values($variantes);

		$q = "SELECT id_fpago, nombre_fpago, (escortesia IS TRUE) AS cortesia FROM fpago";
		if (isset($tiene['fpago']['vigente'])) $q .= " WHERE vigente IS NOT FALSE";
		$formasPago = array();
		foreach ($this->q($db, $q . " ORDER BY id_fpago")->result() as $f) {
			$formasPago[] = array(
				'id_fpago' => (int)$f->id_fpago,
				'nombre' => $f->nombre_fpago,
				'cortesia' => $f->cortesia === 't' || $f->cortesia === true,
				'efectivo' => $this->esEfectivo($config, $f->id_fpago, $f->nombre_fpago),
				'credito' => $this->esCredito($config, $f->id_fpago, $f->nombre_fpago),
			);
		}

		$documentos = array();
		foreach ($this->tiposDocumento($db) as $d) {
			$documentos[] = $d;
		}

		$listas = $this->q($db, "SELECT id_lprecio, nombre_lprecio FROM lprecio ORDER BY nombre_lprecio")->result_array();

		$agregados = array();
		foreach ($this->agregados($db, null) as $a) {
			$agregados[] = array(
				'id_agregado' => (int)$a->id_agregado,
				'id_producto_maestro' => (int)$a->id_producto_maestro,
				'nombre' => $a->nombre_producto,
				'valor' => (int)$a->valor,
				'id_categoria' => (int)$a->id_categoria,   // v1.35.1: la del producto agregado
				'id_producto' => (int)$a->id_producto,     // 05-12-2026: el producto agregado (tamaños y stock en el tótem)
			);
		}
		$categoriasAg = array_values($this->categoriasAgregados($db));   // v1.35.0
		// 05-12-2026: topes y mínimos por producto y categoría ({id_producto: {id_categoria: {min, max}}})
		$reglasAg = array();
		foreach ($this->reglasAgregados($db) as $idP => $porCat) {
			$reglasAg[(string)$idP] = array();
			foreach ($porCat as $idC => $r) $reglasAg[(string)$idP][(string)$idC] = $r;
			$reglasAg[(string)$idP] = (object)$reglasAg[(string)$idP];
		}

		// v1.75.0 (pedido del usuario): sin mensajes predefinidos; la nota se escribe siempre a mano en la Caja
		$mensajes = array();

		// v1.24.0: menús (producto-menú => categorías con sus productos), solo de productos que están en el catálogo
		$menusCaja = array();
		$enCatalogo = array();
		foreach ($productos as $pc) $enCatalogo[$pc['id_producto']] = true;
		foreach ($this->menus($db) as $idP => $mn) {
			if (!isset($enCatalogo[$idP])) continue;
			$cats = array();
			foreach ($mn['categorias'] as $c) {
				$ops = array();
				foreach ($c['opciones'] as $o) $ops[] = array('id' => $o['id'], 'id_producto' => $o['id_producto'], 'nombre' => $o['nombre'], 'adicional' => $o['adicional']);
				$cats[] = array('id' => $c['id'], 'nombre' => $c['nombre'], 'min' => $c['min'], 'max' => $c['max'], 'estricto' => $c['estricto'], 'opciones' => $ops);
			}
			$menusCaja[] = array('id_producto' => $idP, 'id_menu' => $mn['id_menu'], 'nombre' => $mn['nombre'], 'categorias' => $cats);
		}

		// v1.25.0: promos de sushi armables (Productos > Promos Sushi), solo de productos que están en el catálogo
		$sushisCaja = array();
		foreach ($this->sushis($db) as $idP => $sp) {
			if (!isset($enCatalogo[$idP])) continue;
			$ops = array();
			foreach ($sp['opciones'] as $tipo => $lista) {
				$ops[$tipo] = array();
				foreach ($lista as $o) $ops[$tipo][] = array('id' => $o['id'], 'nombre' => $o['nombre'], 'valor' => $o['valor'], 'precio_promo' => $o['precio_promo']);
			}
			$sushisCaja[] = array('id_producto' => $idP, 'piezas' => $sp['piezas'], 'paso' => $sp['paso'], 'max_rellenos' => $sp['max_rellenos'],
				'modo' => $sp['modo'], 'piezas_rol' => $sp['piezas_rol'],   // v1.26.0
				// v1.32.0: promo fija (lo armado), precio según el envoltorio, máximos y salsas
				'fijo' => $sp['fijo'], 'precio_envoltorio' => $sp['precio_envoltorio'], 'max_envoltorios' => $sp['max_envoltorios'], 'max_bases' => $sp['max_bases'],
				'max_extras' => $sp['max_extras'], 'max_salsas' => $sp['max_salsas'],
				'bases' => $ops['base'], 'rellenos' => $ops['relleno'], 'envoltorios' => $ops['envoltorio'], 'extras' => $ops['extra'], 'salsas' => $ops['salsa']);
		}

		$config['es_admin'] = $this->esAdmin($db, $idUsuario, $idRol);
		$config['tiene_clave_admin'] = $this->claveAdminGeneral($db) !== '';
		$config['propina_max_pct'] = self::PROPINA_MAX_PCT;
		// Nunca se envía la clave; solo quién puede autorizar
		$admins = array();
		foreach ($this->q($db, 'SELECT u.id_usuario, u.nombre_usuario FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
			WHERE u.vigente IS NOT FALSE AND ' . self::SQL_ES_ADMIN . ' ORDER BY u.nombre_usuario')->result() as $u) {
			$admins[] = array('id_usuario' => (int)$u->id_usuario, 'nombre' => $u->nombre_usuario);
		}

		$comunas = array();
		if ($this->columnas($db, array('comuna'))) {
			$comunas = $this->q($db, 'SELECT id_comuna, nombre_comuna FROM comuna ORDER BY nombre_comuna')->result_array();
		}

		return array(
			'id_lprecio' => $idLprecio,
			'comunas' => $comunas,
			'familias' => $familias,
			'subfamilias' => $subfamilias,   // v1.30.3
			'productos' => $productos,
			'formas_pago' => $formasPago,
			'documentos' => $documentos,
			'listas_precio' => $listas,
			'agregados' => $agregados,
			'categorias_agregados' => $categoriasAg,   // v1.35.0
			'reglas_agregados' => (object)$reglasAg,   // 05-12-2026: topes y mínimos por producto y categoría
			'variantes' => $variantes,   // 05-12-2026: grupos de tamaños [{id, nombre, titulo}]
			'sin_stock' => array_keys($this->productosSinStock($db)),   // 05-12-2026: "venta según stock" sin insumos para 1 unidad
			'menus' => $menusCaja,   // v1.24.0
			'sushis' => $sushisCaja,   // v1.25.0
			'mensajes' => $mensajes,
			'administradores' => $admins,
			'config' => $config,
			// Emisión con la cuenta de pruebas de Cloud Apps (config/caja_local.php): la Caja lo avisa en pantalla
			'dte_prueba' => (bool)$this->dtePrueba($db),
			'modo_caja' => $this->modoCaja($db),
			// 18-11-2026: pestaña Delivery (null = apagada en Configuraciones o sin la migración 20261118100000)
			'delivery' => $this->datosDelivery($db, $config),
		);
	}

	/**
	 * v1.24.0: menús de la Carta (Productos > Menú) que se venden en la Caja: [id del producto-menú => menú].
	 * Un producto es menú si tiene id_menu (menú vigente) con al menos una categoría vigente con productos vigentes.
	 * Categoría: min / max = cuántos productos se eligen (max 0 = sin límite); estricto = hay que respetar el mínimo.
	 * Opción: el producto, su costo adicional de venta (se suma al precio del menú) y si sale en la comanda.
	 */
	private $menusCache = null;
	private function menus($db)
	{
		if ($this->menusCache !== null) return $this->menusCache;
		$this->menusCache = array();
		$t = $this->columnas($db, array('menu', 'categoria_menu', 'detalle_categoria_menu', 'producto'));
		if (!isset($t['menu'], $t['categoria_menu'], $t['detalle_categoria_menu']) || !isset($t['producto']['id_menu'])) return array();
		$cat = $t['categoria_menu'];
		$det = $t['detalle_categoria_menu'];
		$rows = $this->q($db, "SELECT p.id_producto AS id_menu_producto, m.id_menu, m.nombre_menu,
				c.id_categoria_menu, c.nombre_categoria_menu,
				" . (isset($cat['cantidad_minima']) ? 'COALESCE(c.cantidad_minima, 0)' : '0') . " AS minimo,
				" . (isset($cat['cantidad_maxima']) ? 'COALESCE(c.cantidad_maxima, 0)' : '0') . " AS maximo,
				" . (isset($cat['estricto']) ? '(c.estricto IS TRUE)' : 'false') . " AS estricto,
				d.id_detalle_categoria_menu, d.id_producto, pd.nombre_producto,
				" . (isset($det['costo_adicional_venta']) ? 'COALESCE(d.costo_adicional_venta, 0)' : '0') . " AS adicional,
				" . (isset($det['imprimir']) ? '(d.imprimir IS NOT FALSE)' : 'true') . " AS imprimir,
				COALESCE(pd.id_receta, 0) AS id_receta, COALESCE(pd.id_bodega, 0) AS id_bodega
			FROM producto p
			JOIN menu m ON m.id_menu = p.id_menu AND m.vigente IS NOT FALSE
			JOIN categoria_menu c ON c.id_menu = m.id_menu" . (isset($cat['vigente']) ? ' AND c.vigente IS NOT FALSE' : '') . "
			JOIN detalle_categoria_menu d ON d.id_categoria_menu = c.id_categoria_menu" . (isset($det['vigente']) ? ' AND d.vigente IS NOT FALSE' : '') . "
			JOIN producto pd ON pd.id_producto = d.id_producto AND pd.vigente IS TRUE
			WHERE p.vigente IS TRUE AND COALESCE(p.id_menu, 0) > 0
			  " . (isset($t['producto']['es_promo_web']) ? 'AND p.es_promo_web IS NOT TRUE' : '') . "   -- v1.72.0: una promo no es un menú
			ORDER BY p.id_producto, " . (isset($cat['orden']) ? 'COALESCE(c.orden, 0), ' : '') . "c.id_categoria_menu, pd.nombre_producto")->result();   // categorías en el orden en que se crearon
		$si = function ($v) { return $v === true || $v === 't'; };
		foreach ($rows as $r) {
			$idP = (int)$r->id_menu_producto;
			if (!isset($this->menusCache[$idP])) {
				$this->menusCache[$idP] = array('id_menu' => (int)$r->id_menu, 'nombre' => (string)$r->nombre_menu, 'categorias' => array());
			}
			$idC = (int)$r->id_categoria_menu;
			$cats =& $this->menusCache[$idP]['categorias'];
			if (!isset($cats[$idC])) {
				$cats[$idC] = array('id' => $idC, 'nombre' => (string)$r->nombre_categoria_menu, 'min' => max(0, (int)$r->minimo),
					'max' => max(0, (int)$r->maximo), 'estricto' => $si($r->estricto), 'opciones' => array());
			}
			$cats[$idC]['opciones'][(int)$r->id_detalle_categoria_menu] = array('id' => (int)$r->id_detalle_categoria_menu,
				'id_producto' => (int)$r->id_producto, 'nombre' => (string)$r->nombre_producto, 'adicional' => max(0, (int)$r->adicional),
				'imprimir' => $si($r->imprimir), 'id_receta' => (int)$r->id_receta, 'id_bodega' => (int)$r->id_bodega);
			unset($cats);
		}
		// v1.41.0: promos normales (Carta > Promos) desde sus tablas (promo_web + promo_producto_web, migración
		// 20261126120000), con la misma forma de un menú para la Caja: fija = una categoría por producto con su cantidad
		// obligatoria; "el cliente elige N" = una categoría "ELIGE N" con todos. Las opciones usan id_promo_producto_web.
		foreach ($this->promosNormales($db) as $idP => $pr) {
			unset($this->menusCache[$idP]);   // por si aún tiene un menú antiguo
			$this->menusCache[$idP] = $pr;
		}
		return $this->menusCache;
	}

	/** v1.41.0: [id del producto-promo => promo con forma de menú (+ 'promo' => true)] desde promo_producto_web. */
	private function promosNormales($db)
	{
		// v1.72.0 (pedido del usuario: promo_web está demás): la promo es el producto con es_promo_web; "elige N" en
		// producto.promo_elegir_web (migración 20261210180000)
		$t = $this->columnas($db, array('producto', 'promo_producto_web'));
		if (!isset($t['promo_producto_web'], $t['producto']['es_promo_web'], $t['producto']['promo_elegir_web'])) return array();
		$rows = $this->q($db, "SELECT p.id_producto AS id_promo, COALESCE(p.promo_elegir_web, 0) AS elegir, pp.id_promo_producto_web, pp.id_producto, pp.cantidad,
				pd.nombre_producto, COALESCE(pd.id_receta, 0) AS id_receta, COALESCE(pd.id_bodega, 0) AS id_bodega, p.nombre_producto AS nombre_promo
			FROM producto p
			JOIN promo_producto_web pp ON pp.id_producto_promo = p.id_producto AND pp.vigente IS TRUE
			JOIN producto pd ON pd.id_producto = pp.id_producto AND pd.vigente IS TRUE
			WHERE p.es_promo_web IS TRUE AND p.vigente IS TRUE
			ORDER BY p.id_producto, pp.orden, pp.id_promo_producto_web")->result();
		$res = array();
		foreach ($rows as $r) {
			$idP = (int)$r->id_promo;
			$n = (int)$r->elegir;
			if (!isset($res[$idP])) $res[$idP] = array('id_menu' => 0, 'promo' => true, 'elegir' => $n, 'nombre' => (string)$r->nombre_promo, 'categorias' => array());
			$op = array('id' => (int)$r->id_promo_producto_web, 'id_producto' => (int)$r->id_producto, 'nombre' => (string)$r->nombre_producto,
				'adicional' => 0, 'imprimir' => true, 'id_receta' => (int)$r->id_receta, 'id_bodega' => (int)$r->id_bodega);
			if ($n > 0) {
				if (!isset($res[$idP]['categorias'][0])) {
					$res[$idP]['categorias'][0] = array('id' => -$idP, 'nombre' => 'ELIGE ' . $n, 'min' => $n, 'max' => $n, 'estricto' => true, 'opciones' => array());
				}
				$res[$idP]['categorias'][0]['opciones'][$op['id']] = $op;
			} else {
				$q = max(1, (int)$r->cantidad);
				$res[$idP]['categorias'][$op['id']] = array('id' => $op['id'], 'nombre' => (string)$r->nombre_producto, 'min' => $q, 'max' => $q,
					'estricto' => true, 'opciones' => array($op['id'] => $op));
			}
		}
		return $res;
	}

	/**
	 * v1.24.0: valida lo elegido de un menú ([{id: id_detalle_categoria_menu, cantidad}], cantidad por cada menú) y
	 * devuelve [[opción, cantidad], ...] en el orden de las categorías.
	 */
	private function eleccionMenu($menu, $eleccion, $nombreMenu)
	{
		$pedidas = array();
		$notas = array();   // v1.39.7 (pedido del usuario): comentario de cada producto elegido; sale en la comanda
		foreach ((is_array($eleccion) ? $eleccion : array()) as $e) {
			$id = (int)(is_array($e) && isset($e['id']) ? $e['id'] : 0);
			$q = (int)(is_array($e) && isset($e['cantidad']) ? $e['cantidad'] : 1);
			if ($id <= 0 || $q <= 0) continue;
			if ($q > 99) throw new Exception('Cantidad demasiado alta en ' . $nombreMenu, 400);
			$pedidas[$id] = (isset($pedidas[$id]) ? $pedidas[$id] : 0) + $q;
			$n = is_array($e) && isset($e['nota']) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$e['nota'])), 0, 80) : '';
			if ($n !== '') $notas[$id] = isset($notas[$id]) && $notas[$id] !== $n ? $notas[$id] . '; ' . $n : $n;
		}
		$res = array();
		foreach ($menu['categorias'] as $c) {
			$n = 0;
			foreach ($c['opciones'] as $o) {
				if (!isset($pedidas[$o['id']])) continue;
				$n += $pedidas[$o['id']];
				$res[] = array($o, $pedidas[$o['id']], isset($notas[$o['id']]) ? $notas[$o['id']] : '');
				unset($pedidas[$o['id']]);
			}
			if ($c['max'] > 0 && $n > $c['max']) {
				throw new Exception($nombreMenu . ': en ' . $c['nombre'] . ' se pueden elegir hasta ' . $c['max'], 400);
			}
			if ($c['estricto'] && $n < $c['min']) {
				throw new Exception($nombreMenu . ': en ' . $c['nombre'] . ' hay que elegir ' . ($c['min'] === 1 ? '1 producto' : 'al menos ' . $c['min']), 400);
			}
		}
		if ($pedidas) throw new Exception('Un producto elegido de ' . $nombreMenu . ' ya no está disponible' . (empty($menu['promo']) ? ' en el menú' : ''), 400);   // v1.69.2
		return $res;
	}

	/**
	 * v1.25.0: promos de sushi (migración 20261120180000): [id del producto-promo => promo]. Sin las tablas, ninguna.
	 * Promo: piezas, paso (de a cuántas piezas va cada grupo), max_rellenos (-1 = sin límite, 0 = no se ofrece) y sus opciones por tipo
	 * (base, relleno, envoltorio, extra), cada una con su producto vigente y su valor adicional.
	 */
	private $sushisCache = null;
	private function sushis($db)
	{
		if ($this->sushisCache !== null) return $this->sushisCache;
		$this->sushisCache = array();
		$t = $this->columnas($db, array('promo_sushi_web', 'promo_sushi_opcion_web'));
		if (!isset($t['promo_sushi_web'], $t['promo_sushi_opcion_web'])) return array();
		// v1.26.0: modo pieza / rol (migración 20261121110000); sin las columnas, todas por pieza
		$conRol = isset($t['promo_sushi_web']['modo'], $t['promo_sushi_web']['piezas_rol']);
		$selRol = $conRol ? 's.modo, s.piezas_rol' : "'pieza' AS modo, 10 AS piezas_rol";
		// v1.32.0: promo fija, precio según el envoltorio, máximos y salsas (migración 20261123110000)
		$conOp = isset($t['promo_sushi_web']['fija_web'], $t['promo_sushi_web']['max_salsas_web'], $t['promo_sushi_opcion_web']['precio_promo_web']);
		$selOp = $conOp ? 's.fija_web, s.armado_fijo_web, s.precio_envoltorio_web, s.max_envoltorios_web, s.max_extras_web, s.max_salsas_web'
			: 'false AS fija_web, NULL AS armado_fijo_web, false AS precio_envoltorio_web, 1 AS max_envoltorios_web, -1 AS max_extras_web, -1 AS max_salsas_web';
		$selOp .= isset($t['promo_sushi_web']['max_bases_web']) ? ', s.max_bases_web' : ', 1 AS max_bases_web';   // v1.32.1
		$cfg = $this->opcionesSushi($db);
		$si = function ($v) { return $v === true || $v === 't'; };
		foreach ($this->q($db, "SELECT s.id_producto, s.piezas, s.paso, s.max_rellenos, $selRol, $selOp FROM promo_sushi_web s
			JOIN producto p ON p.id_producto = s.id_producto AND p.vigente IS TRUE")->result() as $r) {   // v1.72.0: activa = producto.vigente
			$rol = $r->modo === 'rol';
			$pr = max(1, (int)$r->piezas_rol);
			$fijo = $si($r->fija_web) && $r->armado_fijo_web ? json_decode((string)$r->armado_fijo_web, true) : null;
			$this->sushisCache[(int)$r->id_producto] = array('piezas' => (int)$r->piezas, 'paso' => $rol ? $pr : max(1, (int)$r->paso),
				'max_rellenos' => max(-1, (int)$r->max_rellenos),   // v1.32.5: -1 = sin límite, 0 = no se ofrece
				// v1.26.0: por roll, cada grupo va de a un roll (paso = piezas del roll) y lo elegido se cobra por roll
				'modo' => $rol ? 'rol' : 'pieza', 'piezas_rol' => $pr,
				// v1.32.1: precio según el envoltorio solo en promos por roll (cada roll se cobra con el precio de su envoltorio)
				'fijo' => is_array($fijo) ? $fijo : null, 'precio_envoltorio' => $rol && $si($r->precio_envoltorio_web), 'max_bases' => max(1, (int)$r->max_bases_web),
				'max_envoltorios' => max(1, (int)$r->max_envoltorios_web), 'max_extras' => max(-1, (int)$r->max_extras_web), 'max_salsas' => max(-1, (int)$r->max_salsas_web),
				'opciones' => array('base' => array(), 'relleno' => array(), 'envoltorio' => array(), 'extra' => array(), 'salsa' => array()));
		}
		if (!$this->sushisCache) return array();
		foreach ($this->q($db, "SELECT o.id_opcion, o.id_producto_promo, o.tipo, o.id_producto, o.valor, p.nombre_producto,
				" . ($conOp ? 'COALESCE(o.precio_promo_web, 0)' : '0') . " AS precio_promo,
				COALESCE(p.id_receta, 0) AS id_receta, COALESCE(p.id_bodega, 0) AS id_bodega
			FROM promo_sushi_opcion_web o JOIN producto p ON p.id_producto = o.id_producto AND p.vigente IS TRUE
			ORDER BY o.id_producto_promo, o.tipo, o.orden, p.nombre_producto")->result() as $r) {
			$idP = (int)$r->id_producto_promo;
			if (!isset($this->sushisCache[$idP]['opciones'][$r->tipo])) continue;
			// v1.32.0: bases y salsas se usan solo si están encendidas en Configuraciones > Promos de sushi
			if (($r->tipo === 'base' && !$cfg['bases']) || ($r->tipo === 'salsa' && !$cfg['salsas'])) continue;
			// v1.32.5 (pedido del usuario): máximo 0 = esa sección no se ofrece (0 es 0; sin límite es -1)
			$maxDe = array('relleno' => 'max_rellenos', 'extra' => 'max_extras', 'salsa' => 'max_salsas');
			if (isset($maxDe[$r->tipo]) && $this->sushisCache[$idP][$maxDe[$r->tipo]] === 0) continue;
			$this->sushisCache[$idP]['opciones'][$r->tipo][(int)$r->id_opcion] = array('id' => (int)$r->id_opcion,
				'id_producto' => (int)$r->id_producto, 'nombre' => (string)$r->nombre_producto, 'valor' => max(0, (int)$r->valor),
				'precio_promo' => max(0, (int)$r->precio_promo),
				'id_receta' => (int)$r->id_receta, 'id_bodega' => (int)$r->id_bodega);
		}
		return $this->sushisCache;
	}

	/**
	 * v1.32.0: deja una promo de sushi fija con lo armado ($sel, validado como una venta) o la deja de nuevo para armar.
	 * Se guardan solo los ids (no nombres ni valores): si después cambia la promo, la Caja vuelve a pedir que se arme.
	 */
	public function fijarPromoSushi($idUsuario, $idRol, $idPromo, $fija, $sel)
	{
		$db = $this->conexion();
		if (!$this->esAdmin($db, $idUsuario, $idRol)) throw new Exception('Solo un administrador puede dejar una promo fija', 403);
		$t = $this->columnas($db, array('promo_sushi_web'));
		if (!isset($t['promo_sushi_web']['fija_web'])) throw new Exception('Falta actualizar la base: cierra sesión y vuelve a entrar', 409);
		$sushis = $this->sushis($db);
		if (!isset($sushis[(int)$idPromo])) throw new Exception('La promo no existe o no está vigente', 404);
		if (!$fija) {
			$this->q($db, 'UPDATE promo_sushi_web SET fija_web = false WHERE id_producto = ?', array((int)$idPromo));
			return array('ok' => true, 'fija' => false);
		}
		$r = $this->eleccionSushi($sushis[(int)$idPromo], $sel, 'La promo');
		$ids = function ($o) { return $o ? (int)$o['id'] : 0; };
		$guardar = array('grupos' => array(), 'extras' => array(), 'salsas' => array());
		foreach ($r['grupos'] as $g) {
			$guardar['grupos'][] = array('piezas' => $g['piezas'], 'base' => $ids($g['base']), 'bases' => array_map($ids, $g['bases']), 'envoltorio' => $ids($g['envoltorio']),
				'envoltorios' => array_map($ids, $g['envoltorios']), 'rellenos' => array_map($ids, $g['rellenos']), 'nota' => $g['nota']);
		}
		foreach (array('extras', 'salsas') as $k) foreach ($r[$k] as $par) $guardar[$k][] = array('id' => (int)$par[0]['id'], 'cantidad' => (int)$par[1]);
		$this->q($db, 'UPDATE promo_sushi_web SET fija_web = true, armado_fijo_web = ? WHERE id_producto = ?', array(json_encode($guardar), (int)$idPromo));
		return array('ok' => true, 'fija' => true, 'armado' => $guardar);
	}

	/**
	 * v1.32.1: precio de cada roll (grupo) de una promo con precio según el envoltorio. Un grupo cuyo envoltorio tiene
	 * precio vale ese precio por roll (el más caro si lleva varios); el que no, su parte del precio de la promo (repartida
	 * por rolls con redondeo acumulado, para que la suma cuadre). Igual en la Caja (preciosRollSushi en 04_estado_catalogo).
	 */
	public static function preciosRollSushi($promo, $grupos, $precioPromo)
	{
		$totalRolls = max(1, intdiv((int)$promo['piezas'], max(1, (int)$promo['piezas_rol'])));
		$res = array();
		$acum = 0;
		$antes = 0;
		foreach ($grupos as $i => $g) {
			$rolls = isset($g['rolls']) && $g['rolls'] ? (int)$g['rolls'] : intdiv((int)$g['piezas'], max(1, (int)$promo['piezas_rol']));
			$acum += $rolls;
			$hasta = (int)round($precioPromo * $acum / $totalRolls);
			$parte = $hasta - $antes;
			$antes = $hasta;
			$p = 0;
			foreach ($g['envoltorios'] as $o) $p = max($p, (int)$o['precio_promo']);
			$res[$i] = $p > 0 ? $p * $rolls : $parte;
		}
		return $res;
	}

	/** v1.32.0: Configuraciones > Promos de sushi (sin las columnas: como antes, con bases y sin salsas aparte). */
	public function opcionesSushi($db = null)
	{
		$db = $db ?: $this->conexion();
		$c = $this->columnas($db, array('configuracion'));
		$c = isset($c['configuracion']) ? $c['configuracion'] : array();
		// v1.36.0: activas = botón Promos Sushi en la Carta (sin la columna: como antes, encendido)
		$res = array('por_pieza' => true, 'bases' => true, 'salsas' => false, 'activas' => true);
		$mapa = array('por_pieza' => 'sushi_por_pieza_web', 'bases' => 'sushi_bases_web', 'salsas' => 'sushi_salsas_web', 'activas' => 'promos_sushi_web');
		$sel = array();
		foreach ($mapa as $k => $col) if (isset($c[$col])) $sel[$k] = "($col IS TRUE) AS $k";
		if ($sel) {
			$f = $this->q($db, 'SELECT ' . implode(', ', $sel) . ' FROM configuracion LIMIT 1')->row_array();
			foreach ($sel as $k => $x) $res[$k] = isset($f[$k]) && ($f[$k] === true || $f[$k] === 't');
		}
		return $res;
	}

	/**
	 * v1.25.0: valida lo armado de una promo de sushi (por cada promo) y lo devuelve con las opciones del servidor.
	 * $sel = {grupos: [{piezas, base, envoltorio, rellenos: [id_opcion...]}], extras: [{id, cantidad}]}.
	 * Reglas: cada grupo con piezas >= 1 y múltiplo del paso; la suma = las piezas de la promo; base y envoltorio
	 * obligatorios si la promo los ofrece; al menos un relleno si los ofrece, sin repetir y hasta max_rellenos.
	 */
	private function eleccionSushi($promo, $sel, $nombre)
	{
		$sel = is_array($sel) ? $sel : array();
		$grupos = isset($sel['grupos']) && is_array($sel['grupos']) ? array_values($sel['grupos']) : array();
		$rol = isset($promo['modo']) && $promo['modo'] === 'rol';   // v1.26.0
		if (!$grupos) throw new Exception($nombre . ': arma ' . ($rol ? 'los rolls' : 'las piezas') . ' antes de agregarla', 400);
		if (count($grupos) > $promo['piezas']) throw new Exception($nombre . ': demasiados grupos', 400);
		$op = $promo['opciones'];
		$opcion = function ($tipo, $id) use ($op, $nombre) {
			$id = (int)$id;
			if (!isset($op[$tipo][$id])) throw new Exception('Una opción de ' . $nombre . ' ya no está disponible: vuelve a armarla', 400);
			return $op[$tipo][$id];
		};
		$res = array('grupos' => array(), 'extras' => array());
		$total = 0;
		foreach ($grupos as $n => $g) {
			$g = is_array($g) ? $g : array();
			$num = $n + 1;
			$piezas = (int)(isset($g['piezas']) ? $g['piezas'] : 0);
			if ($piezas < 1) throw new Exception($nombre . ', grupo ' . $num . ': la cantidad de piezas debe ser 1 o más', 400);
			if ($piezas % $promo['paso'] !== 0) {
				throw new Exception($nombre . ', grupo ' . $num . ': ' . ($rol ? 'los rolls van completos (de ' . $promo['paso'] . ' piezas)' : 'las piezas van de a ' . $promo['paso']), 400);
			}
			$total += $piezas;
			// v1.32.1: puede llevar más de una base (hasta max_bases); llega "bases" [ids] o "base" (una)
			$idsBase = isset($g['bases']) && is_array($g['bases']) ? $g['bases'] : (!empty($g['base']) ? array($g['base']) : array());
			$bases = array();
			foreach ($idsBase as $idB) {
				$o = $opcion('base', $idB);
				if (isset($bases[$o['id']])) throw new Exception($nombre . ', grupo ' . $num . ': ' . $o['nombre'] . ' está repetido', 400);
				$bases[$o['id']] = $o;
			}
			$bases = array_values($bases);
			if ($op['base'] && !$bases) throw new Exception($nombre . ', grupo ' . $num . ': elige la base', 400);
			$maxBases = isset($promo['max_bases']) ? max(1, (int)$promo['max_bases']) : 1;
			if (count($bases) > $maxBases) throw new Exception($nombre . ', grupo ' . $num . ': se pueden elegir hasta ' . $maxBases . ($maxBases === 1 ? ' base' : ' bases'), 400);
			$base = $bases ? $bases[0] : null;
			// v1.32.0: puede llevar más de un envoltorio (hasta max_envoltorios); llega "envoltorios" [ids] o "envoltorio" (uno)
			$idsEnv = isset($g['envoltorios']) && is_array($g['envoltorios']) ? $g['envoltorios'] : (!empty($g['envoltorio']) ? array($g['envoltorio']) : array());
			$envs = array();
			foreach ($idsEnv as $idE) {
				$o = $opcion('envoltorio', $idE);
				if (isset($envs[$o['id']])) throw new Exception($nombre . ', grupo ' . $num . ': ' . $o['nombre'] . ' está repetido', 400);
				$envs[$o['id']] = $o;
			}
			$envs = array_values($envs);
			if ($op['envoltorio'] && !$envs) throw new Exception($nombre . ', grupo ' . $num . ': elige el envoltorio', 400);
			$maxEnv = isset($promo['max_envoltorios']) ? max(1, (int)$promo['max_envoltorios']) : 1;
			if (count($envs) > $maxEnv) throw new Exception($nombre . ', grupo ' . $num . ': se pueden elegir hasta ' . $maxEnv . ($maxEnv === 1 ? ' envoltorio' : ' envoltorios'), 400);
			$env = $envs ? $envs[0] : null;
			$rellenos = array();
			foreach (isset($g['rellenos']) && is_array($g['rellenos']) ? $g['rellenos'] : array() as $idR) {
				$o = $opcion('relleno', $idR);
				if (isset($rellenos[$o['id']])) throw new Exception($nombre . ', grupo ' . $num . ': ' . $o['nombre'] . ' está repetido', 400);
				$rellenos[$o['id']] = $o;
			}
			if ($op['relleno'] && !$rellenos) throw new Exception($nombre . ', grupo ' . $num . ': elige al menos un relleno', 400);
			if ($promo['max_rellenos'] > 0 && count($rellenos) > $promo['max_rellenos']) {
				throw new Exception($nombre . ', grupo ' . $num . ': se pueden elegir hasta ' . $promo['max_rellenos'] . ' rellenos', 400);
			}
			if (!$base && !$env && !$rellenos) throw new Exception($nombre . ', grupo ' . $num . ': está vacío', 400);
			// v1.26.0: rolls = piezas / piezas del roll (por roll); por pieza no se usa
			// v1.26.1: nota del roll / grupo (sin caracteres de control, hasta 100)
			$notaG = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', isset($g['nota']) && is_scalar($g['nota']) ? (string)$g['nota'] : '')), 0, 100);
			$res['grupos'][] = array('piezas' => $piezas, 'rolls' => $rol ? intdiv($piezas, $promo['piezas_rol']) : 0,
				'base' => $base, 'bases' => $bases, 'envoltorio' => $env, 'envoltorios' => $envs, 'rellenos' => array_values($rellenos), 'nota' => $notaG);
		}
		if ($total !== $promo['piezas']) {
			// v1.26.0: por roll, el aviso en rolls
			$u = $rol ? $promo['piezas_rol'] : 1;
			$dif = intdiv(abs($promo['piezas'] - $total), $u);
			$cuanto = $dif . ($rol ? ($dif === 1 ? ' roll' : ' rolls') : ($dif === 1 ? ' pieza' : ' piezas'));
			throw new Exception($nombre . ': hay ' . intdiv($total, $u) . ' de ' . intdiv($promo['piezas'], $u) . ($rol ? ' rolls' : ' piezas')
				. ($total < $promo['piezas'] ? ', ' . ($dif === 1 ? 'falta ' : 'faltan ') . $cuanto : ', ' . ($dif === 1 ? 'sobra ' : 'sobran ') . $cuanto), 400);
		}
		// Extras y (v1.32.0) salsas: opcionales, cada uno con su máximo total (0 = sin límite)
		foreach (array('extra' => 'extras', 'salsa' => 'salsas') as $tipo => $clave) {
			$lista = array();
			$suma = 0;
			foreach (isset($sel[$clave]) && is_array($sel[$clave]) ? $sel[$clave] : array() as $e) {
				$id = (int)(is_array($e) && isset($e['id']) ? $e['id'] : 0);
				$q = (int)(is_array($e) && isset($e['cantidad']) ? $e['cantidad'] : 0);
				if ($id <= 0 || $q <= 0) continue;
				$o = $opcion($tipo, $id);
				$suma += $q;
				$q += isset($lista[$id]) ? $lista[$id][1] : 0;
				if ($q > 99) throw new Exception('Cantidad demasiado alta en ' . ($tipo === 'salsa' ? 'las salsas' : 'los extras') . ' de ' . $nombre, 400);
				$lista[$id] = array($o, $q);
			}
			$max = isset($promo['max_' . $clave]) ? (int)$promo['max_' . $clave] : 0;
			if ($max > 0 && $suma > $max) throw new Exception($nombre . ': se pueden elegir hasta ' . $max . ($tipo === 'salsa' ? ' salsas' : ' extras'), 400);
			$res[$clave] = array_values($lista);
		}
		return $res;
	}

	/** Agregados vigentes (todos o de un producto maestro) con su producto. */
	private function agregados($db, $idMaestro)
	{
		$t = $this->columnas($db, array('agregados'));
		if (!isset($t['agregados'])) return array();
		// v1.35.1: la categoría es la del producto agregado (migración 20261124150000)
		$tp = $this->columnas($db, array('producto'));
		$selCat = isset($tp['producto']['id_categoria_agregado_web']) ? 'COALESCE(p.id_categoria_agregado_web, 0)' : '0';
		$q = "SELECT a.id_agregado, a.id_producto_maestro, a.id_producto, p.nombre_producto, COALESCE(a.valor, 0) AS valor,
				COALESCE(p.id_receta, 0) AS id_receta, COALESCE(p.id_bodega, 0) AS id_bodega,
				$selCat AS id_categoria
			FROM agregados a JOIN producto p ON p.id_producto = a.id_producto
			WHERE p.vigente IS TRUE";
		if (isset($t['agregados']['vigente'])) $q .= " AND a.vigente IS NOT FALSE";
		if (isset($t['agregados']['eliminado'])) $q .= " AND a.eliminado IS NOT TRUE";
		$binds = array();
		if ($idMaestro !== null) {
			$q .= " AND a.id_producto_maestro = ?";
			$binds[] = (int)$idMaestro;
		}
		return $this->q($db, $q . " ORDER BY a.id_producto_maestro, p.nombre_producto", $binds)->result();
	}

	/**
	 * v1.35.0: categorías de agregados vigentes (Tablas > Categorías de agregados), en su orden. [id => {id, nombre, orden}].
	 * Sin la tabla (migración 20261124140000 sin correr) no hay categorías.
	 */
	private function categoriasAgregados($db)
	{
		$t = $this->columnas($db, array('categoria_agregado_web'));
		if (!isset($t['categoria_agregado_web'])) return array();
		$res = array();
		foreach ($this->q($db, "SELECT id_categoria_agregado, nombre, orden FROM categoria_agregado_web
				WHERE vigente IS TRUE AND eliminado IS NOT TRUE ORDER BY orden, nombre")->result() as $c) {
			$res[(int)$c->id_categoria_agregado] = array('id' => (int)$c->id_categoria_agregado, 'nombre' => (string)$c->nombre, 'orden' => (int)$c->orden);
		}
		return $res;
	}

	/**
	 * 05-12-2026 (combos y tamaños): topes y mínimos de agregados por producto y categoría (Carta > Agregados del producto).
	 * [id_producto => [id_categoria => ['min' => N, 'max' => N]]]; max 0 = el máximo general por categoría (Configuraciones),
	 * min 0 = opcional. Solo categorías vigentes. Sin la tabla o sin «minimo» (migración 20261205220000), ninguna regla.
	 */
	private $reglasAgCache = null;
	public function reglasAgregados($db)
	{
		if ($this->reglasAgCache !== null) return $this->reglasAgCache;
		$this->reglasAgCache = array();
		$t = $this->columnas($db, array('producto_categoria_agregado_web', 'categoria_agregado_web'));
		if (!isset($t['producto_categoria_agregado_web']['minimo'], $t['categoria_agregado_web'])) return array();
		foreach ($this->q($db, "SELECT r.id_producto, r.id_categoria_agregado, GREATEST(COALESCE(r.minimo, 0), 0) AS minimo, GREATEST(COALESCE(r.maximo, 0), 0) AS maximo
			FROM producto_categoria_agregado_web r
			JOIN categoria_agregado_web c ON c.id_categoria_agregado = r.id_categoria_agregado AND c.vigente IS TRUE AND c.eliminado IS NOT TRUE
			WHERE COALESCE(r.minimo, 0) > 0 OR COALESCE(r.maximo, 0) > 0")->result() as $r) {
			$this->reglasAgCache[(int)$r->id_producto][(int)$r->id_categoria_agregado] = array('min' => (int)$r->minimo, 'max' => (int)$r->maximo);
		}
		return $this->reglasAgCache;
	}

	/** 05-12-2026: grupos de tamaños vigentes [id => {id, nombre, titulo}] (Carta > Tamaños). Sin la tabla, ninguno. */
	public function variantesGrupos($db)
	{
		$t = $this->columnas($db, array('variante_grupo_web'));
		if (!isset($t['variante_grupo_web'])) return array();
		$res = array();
		foreach ($this->q($db, "SELECT id_variante_grupo, nombre, COALESCE(NULLIF(trim(titulo), ''), 'Tamaño') AS titulo FROM variante_grupo_web
			WHERE vigente IS TRUE AND eliminado IS NOT TRUE ORDER BY nombre")->result() as $g) {
			$res[(int)$g->id_variante_grupo] = array('id' => (int)$g->id_variante_grupo, 'nombre' => (string)$g->nombre, 'titulo' => (string)$g->titulo);
		}
		return $res;
	}

	/**
	 * 05-12-2026 (disponibilidad por opción): productos vigentes marcados «venta según stock» a los que no les alcanza algún
	 * insumo de su receta para 1 unidad (sumando todas las bodegas). [id_producto => true]. La venta sigue revisando el
	 * stock de verdad al cobrar (validarStock); esto solo avisa en la Caja y esconde la opción en el tótem.
	 */
	private $sinStockCache = null;
	public function productosSinStock($db)
	{
		if ($this->sinStockCache !== null) return $this->sinStockCache;
		$this->sinStockCache = array();
		$t = $this->columnas($db, array('producto', 'receta', 'detalle_receta', 'insumo', 'stock_insumo'));
		if (!isset($t['producto']['venta_segun_stock'], $t['receta'], $t['detalle_receta'], $t['insumo'], $t['stock_insumo'])) return array();
		$r = $this->q($db, "SELECT DISTINCT p.id_producto
			FROM producto p
			JOIN receta r ON r.id_receta = p.id_receta
			JOIN detalle_receta d ON d.id_receta = r.id_receta AND d.vigente = true
			JOIN insumo i ON i.id_insumo = d.id_insumo
			LEFT JOIN (SELECT id_insumo, sum(saldo) AS saldo FROM stock_insumo GROUP BY id_insumo) s ON s.id_insumo = i.id_insumo
			WHERE p.vigente IS TRUE AND p.venta_segun_stock IS TRUE AND COALESCE(p.id_receta, 0) > 0
			  AND COALESCE(s.saldo, 0) < COALESCE(((i.umedida_inventario / NULLIF(i.umedida_receta, 0)) * d.cantidad) / NULLIF(r.rendimiento, 0), 0)");
		if ($r) foreach ($r->result() as $f) $this->sinStockCache[(int)$f->id_producto] = true;
		return $this->sinStockCache;
	}

	/**
	 * v1.35.0 / v1.35.2 (pedido del usuario): revisa los agregados elegidos de un producto contra sus límites y devuelve
	 * cuáles van como extra. $elegidos son filas de agregados() (con id_categoria = la del producto agregado).
	 * - Máximo del producto ($maxTotal): cuántos sin costo en total, de todas las categorías.
	 * - Máximo por categoría ($maxCat, Configuraciones): tope fijo de cada categoría, contando también los extras; nunca
	 *   hace que uno vaya como extra. Los sin categoría solo cuentan para el total.
	 * - Extras: solo con "Extras con cobro" en el producto ($modoExtras) y con el máximo total ya lleno; hasta $maxExtras
	 *   (Configuraciones; 0 = sin tope).
	 * Lanza Exception 400 con el motivo.
	 */
	/**
	 * v1.43.0: el máximo de agregados que se pueden elegir en la Caja, con la casilla de la Carta "Permite varios agregados"
	 * (producto.varios_agregados_web; v1.43.1: NULL = no, parte apagada) y "0 es 0" (producto.max_agregados_web: NULL = sin límite, 0 = ninguno):
	 * -1 = sin límite, 0 = ninguno, N = hasta N. Sin la casilla marcada: uno solo (o ninguno si el máximo es 0).
	 * Sin la migración 20261126140000, como antes (0 = sin límite).
	 */
	public static function sqlMaxAgregados($hayMax, $hayVarios)
	{
		if (!$hayMax) return '-1';
		if (!$hayVarios) return 'CASE WHEN COALESCE(p.max_agregados_web, 0) <= 0 THEN -1 ELSE p.max_agregados_web END';
		// v1.44.0: "Con Agregado" (1 a 1, o sin marcar) = uno solo; el máximo es de "Con Varios Agregados"
		return 'CASE WHEN p.varios_agregados_web IS TRUE THEN COALESCE(p.max_agregados_web, -1) ELSE 1 END';
	}

	/**
	 * 05-12-2026 (combos y tamaños): $reglas = [id_categoria => {min, max}] de ESTE producto (reglasAgregados()): el max de
	 * una categoría manda sobre el general ($maxCat) y cuenta también los extras; el min se exige solo con $exigirMin
	 * (Caja web y tótem) y solo si el producto tiene agregados de esa categoría para elegir ($disponibles: id_categoria =>
	 * cuántos). $nombresCat: id_categoria => nombre, para el mensaje.
	 */
	public static function revisarAgregadosElegidos($nombre, $elegidos, $idsExtra, $maxTotal, $maxCat, $maxExtras, $modoExtras,
		$reglas = array(), $exigirMin = false, $disponibles = array(), $nombresCat = array())
	{
		$idsExtra = array_values(array_unique(array_map('intval', is_array($idsExtra) ? $idsExtra : array())));
		$porId = array();
		foreach ($elegidos as $a) $porId[(int)$a->id_agregado] = $a;
		foreach ($idsExtra as $id) {
			if (!isset($porId[$id])) throw new Exception('Un agregado extra de ' . $nombre . ' no está entre los elegidos', 400);
		}
		if ($idsExtra && !$modoExtras) throw new Exception($nombre . ' no tiene agregados extra con cobro', 400);
		$maxTotal = max(-1, (int)$maxTotal);   // v1.43.0: -1 = sin límite, 0 = ninguno
		$maxCat = max(0, (int)$maxCat);
		$maxExtras = max(0, (int)$maxExtras);
		$reglas = is_array($reglas) ? $reglas : array();
		$s = function ($n) { return $n === 1 ? '' : 's'; };
		$nomCat = function ($cat) use ($nombresCat) { return isset($nombresCat[$cat]) && $nombresCat[$cat] !== '' ? $nombresCat[$cat] : 'esa categoría'; };
		$porCat = array();
		foreach ($elegidos as $a) {
			$cat = (int)$a->id_categoria;
			if ($cat <= 0) continue;
			$porCat[$cat] = (isset($porCat[$cat]) ? $porCat[$cat] : 0) + 1;
			$tope = isset($reglas[$cat]) && (int)$reglas[$cat]['max'] > 0 ? (int)$reglas[$cat]['max'] : $maxCat;
			if ($tope > 0 && $porCat[$cat] > $tope) {
				throw new Exception(isset($reglas[$cat]) && (int)$reglas[$cat]['max'] > 0
					? $nombre . ': en ' . $nomCat($cat) . ' se pueden elegir hasta ' . $tope
					: $nombre . ' permite elegir hasta ' . $maxCat . ' agregado' . $s($maxCat) . ' de cada categoría', 400);
			}
		}
		if ($exigirMin) {
			foreach ($reglas as $cat => $r) {
				$min = (int)$r['min'];
				// Sin agregados de esa categoría para elegir (todos inactivos) no se puede exigir
				$hay = isset($disponibles[$cat]) ? (int)$disponibles[$cat] : 0;
				if ($min <= 0 || $hay <= 0) continue;
				$min = min($min, $hay);
				$n = isset($porCat[$cat]) ? $porCat[$cat] : 0;
				if ($n < $min) throw new Exception($nombre . ': en ' . $nomCat($cat) . ' hay que elegir ' . ($min === 1 ? '1' : 'al menos ' . $min), 400);
			}
		}
		$gratis = count($elegidos) - count($idsExtra);
		if ($maxTotal === 0 && $elegidos) throw new Exception($nombre . ' no lleva agregados', 400);   // v1.43.0: 0 es 0
		if ($maxTotal > 0 && $gratis > $maxTotal) {
			throw new Exception($nombre . ' permite elegir hasta ' . $maxTotal . ' agregado' . $s($maxTotal) . ($modoExtras ? ' (los demás van como extra)' : ''), 400);
		}
		if ($maxExtras > 0 && count($idsExtra) > $maxExtras) {
			throw new Exception($nombre . ' permite sumar hasta ' . $maxExtras . ' agregado' . $s($maxExtras) . ' extra', 400);
		}
		if ($idsExtra && !($maxTotal > 0 && $gratis >= $maxTotal)) {
			throw new Exception($porId[$idsExtra[0]]->nombre_producto . ' todavía cabe sin costo en ' . $nombre . ': no va como extra', 400);
		}
		return $idsExtra;
	}

	/** v1.35.2: ¿el producto cobra solo los extras? Con su casilla, la opción encendida y un máximo de agregados. */
	public static function modoExtras($config, $extrasProducto, $maxTotal)
	{
		return !empty($config['agregados_extra']) && $extrasProducto && (int)$maxTotal > 0;
	}

	// ====================== Permisos y autorizaciones ======================

	// Administrador del POS: marcado esadmin o con rol de administración/gerencia
	const SQL_ES_ADMIN = "(u.esadmin IS TRUE OR r.nombre_rol ILIKE '%ADMIN%' OR r.nombre_rol ILIKE '%GERENCIA%')";
	const MODULO = 'Caja';
	const SISTEMA_WEB = 'RESTO WEB';

	/**
	 * Registra el módulo en psistema (como el resto del menú web) la primera vez,
	 * habilitado para todos los roles existentes, para no quitarle el acceso a nadie.
	 * Después se administra desde Privilegios de Usuario.
	 */
	public function registrarModulo()
	{
		$db = $this->conexion();
		$t = $this->columnas($db, array('psistema', 'pusuario', 'rol'));
		if (!isset($t['psistema'], $t['pusuario'], $t['rol'])) return;
		$existe = $this->q($db, 'SELECT id_psistema FROM psistema WHERE nombre_psistema = ? AND lower(nombre_vb) = lower(?) LIMIT 1',
			array(self::SISTEMA_WEB, self::MODULO))->row();
		if ($existe) return;
		$db->trans_begin();
		try {
			$id = $this->insertar($db, $t, 'psistema', array(
				'nombre_psistema' => self::SISTEMA_WEB,
				'nombre_vb' => self::MODULO,
				'vigente' => true,
			), 'id_psistema');
			$this->q($db, 'INSERT INTO pusuario (id_rol, id_psistema, autoriza) SELECT id_rol, ?, true FROM rol', array($id));
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			log_message('error', 'Mcaja registrarModulo: ' . $e->getMessage());
		}
	}

	/** Mismo criterio que el menú: si el módulo no está registrado, se permite. */
	public function tienePermiso($idRol)
	{
		if ((int)$idRol === 1) return true;
		$db = $this->conexion();
		$r = $this->q($db, 'SELECT COALESCE(pu.autoriza, false) AS autoriza
			FROM psistema ps LEFT JOIN pusuario pu ON pu.id_psistema = ps.id_psistema AND pu.id_rol = ?
			WHERE ps.vigente = true AND ps.nombre_psistema = ? AND lower(ps.nombre_vb) = lower(?) LIMIT 1',
			array((int)$idRol, self::SISTEMA_WEB, self::MODULO))->row();
		return !$r || $r->autoriza === 't' || $r->autoriza === true;
	}

	private function esAdmin($db, $idUsuario, $idRol)
	{
		if ((int)$idRol === 1) return true;
		$r = $this->q($db, 'SELECT 1 FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
			WHERE u.id_usuario = ? AND ' . self::SQL_ES_ADMIN, array((int)$idUsuario))->row();
		return (bool)$r;
	}

	private function claveAdminGeneral($db)
	{
		$t = $this->columnas($db, array('configuracion'));
		if (!isset($t['configuracion']['pass_admin'])) return '';
		$r = $this->q($db, 'SELECT COALESCE(pass_admin, \'\') AS clave FROM configuracion LIMIT 1')->row();
		return $r ? trim($r->clave) : '';
	}

	/**
	 * Valida que la acción la autorice un administrador.
	 * $aut = {id_usuario, clave}; id_usuario 0 = clave de administración de Configuraciones.
	 * Lanza 403 con autorizacion=true para que la pantalla pida la clave.
	 */
	/**
	 * v1.25.3: clave de administrador para una anulación, según su casilla en Configuraciones > Requerir clave de
	 * administrador para anular ($tipo = admin_anular_venta, admin_devolucion, admin_anular_espera,
	 * admin_anular_producto_mesa, admin_anular_pedido_mesa). Marcada: la pide a todos, también a un administrador.
	 * Desmarcada: no la pide. Sin la columna (migración sin correr), como antes: venta, devolución y espera según la
	 * casilla general (admin_anulacion); en la mesa, solo a quien no es administrador.
	 */
	private function claveAnulacion($db, $tipo, $motivo, $idUsuario, $idRol, $aut)
	{
		$c = $this->configuracion($db);
		$v = array_key_exists($tipo, $c) ? $c[$tipo] : null;
		if ($v === null) {
			if ($tipo === 'admin_anular_producto_mesa' || $tipo === 'admin_anular_pedido_mesa') {
				$this->exigirAutorizacion($db, $motivo, $idUsuario, $idRol, $aut);
			} elseif ($c['admin_anulacion']) {
				$this->exigirAutorizacion($db, $motivo, $idUsuario, $idRol, $aut, true);
			}
			return;
		}
		if ($v) $this->exigirAutorizacion($db, $motivo, $idUsuario, $idRol, $aut, true);
	}

	private function exigirAutorizacion($db, $motivo, $idUsuario, $idRol, $aut, $siempre = false)
	{
		// v1.25.3: $siempre = true pide la clave también a un administrador (Configuraciones > Requerir clave admin para
		// anulación: el usuario la marcó y al anular una mesa con un usuario administrador no la pedía)
		if (!$siempre && $this->esAdmin($db, $idUsuario, $idRol)) return;
		$clave = is_array($aut) && isset($aut['clave']) ? (string)$aut['clave'] : '';
		if ($clave === '') throw new AutorizacionRequerida($motivo);
		// 18-11-2026: límite de intentos (5 incorrectas en 10 min → 5 min de bloqueo), por cajero y empresa
		$this->load->library('Limite_intentos');
		$conteo = 'caja_admin|' . (string)$this->session->userdata('db_server') . '|' . (string)$this->session->userdata('bd_name') . '|' . (int)$idUsuario;
		$this->limite_intentos->revisar($conteo);
		$idAdmin = (int)(isset($aut['id_usuario']) ? $aut['id_usuario'] : 0);
		if ($idAdmin === 0) {
			$general = $this->claveAdminGeneral($db);
			if ($general !== '' && hash_equals($general, $clave)) { $this->limite_intentos->exito($conteo); return; }
		} else {
			$u = $this->q($db, 'SELECT COALESCE(u.clave, \'\') AS clave FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
				WHERE u.id_usuario = ? AND u.vigente IS NOT FALSE AND ' . self::SQL_ES_ADMIN, array($idAdmin))->row();
			if ($u && $u->clave !== '' && hash_equals($u->clave, $clave)) {
				$this->limite_intentos->exito($conteo);
				log_message('info', 'Caja web: ' . $motivo . ' autorizado por usuario ' . $idAdmin . ' (cajero ' . (int)$idUsuario . ')');
				return;
			}
		}
		$quedan = $this->limite_intentos->fallo($conteo);
		log_message('error', 'Caja web: clave de administrador incorrecta para "' . $motivo . '" (cajero ' . (int)$idUsuario . ', quedan ' . $quedan . ')');
		if ($quedan <= 0) $this->limite_intentos->revisar($conteo);   // recién bloqueado: avisa cuánto esperar
		throw new AutorizacionRequerida($motivo, 'Clave de administrador incorrecta' . ($quedan <= 2 ? ' (quedan ' . $quedan . ' intento' . ($quedan === 1 ? '' : 's') . ')' : ''));
	}

	// ---------------- lista de precios ----------------
	// Usar una lista distinta de la pública pide la clave de administración. Al autorizarla queda permitida en la
	// sesión del cajero hasta que vuelva a la pública (al cambiar de nuevo se vuelve a pedir).

	const SESION_LISTA = 'caja_lista_autorizada';

	/** El cajero cambió la lista en la Caja: la pública no pide nada; otra pide la clave (403 autorizacion). */
	public function autorizarLista($idUsuario, $idRol, $idLprecio, $aut)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$idLprecio = (int)$idLprecio;
		$l = $this->q($db, 'SELECT id_lprecio, nombre_lprecio FROM lprecio WHERE id_lprecio = ?', array($idLprecio))->row();
		if (!$l) throw new Exception('La lista de precios no existe', 400);
		if ($idLprecio === (int)$config['id_lprecio_publico']) {
			$this->session->unset_userdata(self::SESION_LISTA);
			return array('ok' => true, 'autorizada' => false);
		}
		$this->exigirListaDeCaja($config);
		$this->exigirAutorizacion($db, 'usar la lista de precios ' . $l->nombre_lprecio, $idUsuario, $idRol, $aut);
		$this->session->set_userdata(self::SESION_LISTA, $idLprecio);
		return array('ok' => true, 'autorizada' => true);
	}

	/** Control de cajas: una caja sin "Cambiar lista en caja" vende solo con su lista (ni con clave de administración). */
	private function exigirListaDeCaja($config)
	{
		if (empty($config['caja_fija_lista'])) return;
		throw new Exception('La ' . $config['caja_control']['nombre'] . ' no permite cambiar la lista de precios'
			. ' (Herramientas > Control de cajas)', 409);
	}

	/** Se permite la lista pública, la asignada al cliente de la venta o la que se autorizó en la sesión. */
	private function exigirLista($db, $config, $idUsuario, $idRol, $idLprecio, $idCliente)
	{
		$idLprecio = (int)$idLprecio;
		if ($idLprecio === (int)$config['id_lprecio_publico']) return;
		$this->exigirListaDeCaja($config);
		if ((int)$this->session->userdata(self::SESION_LISTA) === $idLprecio) return;
		if ($this->esAdmin($db, $idUsuario, $idRol)) return;
		if ($idCliente) {
			$t = $this->columnas($db, array('cliente'));
			if (isset($t['cliente']['id_lprecio'])) {
				$c = $this->q($db, 'SELECT COALESCE(id_lprecio, 0) AS l FROM cliente WHERE id_cliente = ?', array((int)$idCliente))->row();
				if ($c && (int)$c->l === $idLprecio) return;
			}
		}
		throw new Exception('Para usar esta lista de precios cámbiala de nuevo en la Caja e ingresa la clave de administración', 403);
	}

	/** v1.24.16: ficha de un cliente para editarlo desde la Caja (botón lápiz junto al cliente elegido). */
	public function fichaCliente($idCliente)
	{
		$r = $this->buscarClientes('', (int)$idCliente);
		if (!$r) throw new Exception('El cliente no existe', 404);
		$r[0]['publico'] = false;
		return $r[0];
	}

	public function buscarClientes($texto, $idCliente = 0)
	{
		$db = $this->conexion();
		$this->load->helper('cliente_publico');
		$clientePublico = cliente_publico_condicion($db, 'cl');
		$texto = trim((string)$texto);
		$binds = array();
		$q = "SELECT cl.id_cliente, cl.nombre_cliente, COALESCE(cl.rut::text, '') AS rut, COALESCE(cl.dv, '') AS dv,
				COALESCE(cl.giro, '') AS giro, COALESCE(cl.direccion, '') AS direccion,
				COALESCE(cl.id_comuna, 0) AS id_comuna, COALESCE(co.nombre_comuna, '') AS comuna,
				COALESCE(cl.telefono, '') AS telefono, COALESCE(cl.mail, '') AS mail
			FROM cliente cl LEFT JOIN comuna co ON co.id_comuna = cl.id_comuna
			WHERE cl.nombre_cliente IS NOT NULL AND NOT $clientePublico";
		if ($idCliente > 0) {
			$q .= " AND cl.id_cliente = ?";
			$binds[] = (int)$idCliente;
		} elseif ($texto !== '') {
			$q .= " AND (cl.nombre_cliente ILIKE ? OR cl.rut::text || '-' || COALESCE(cl.dv, '') ILIKE ?)";
			$like = '%' . str_replace(array('.', '%', '_'), array('', '\%', '\_'), $texto) . '%';
			$binds = array('%' . $texto . '%', $like);
		}
		return $this->q($db, $q . " ORDER BY cl.nombre_cliente LIMIT 30", $binds)->result_array();
	}

	public function guardarCliente($d)
	{
		$db = $this->conexion();
		$nombre = trim(isset($d['nombre_cliente']) ? $d['nombre_cliente'] : '');
		if ($nombre === '') throw new Exception('El nombre del cliente es obligatorio', 400);
		list($rut, $dv) = $this->separarRut(isset($d['rut']) ? $d['rut'] : '');
		// cliente.rut y cliente.dv son NOT NULL
		if (!$rut) throw new Exception('El RUT del cliente es obligatorio', 400);
		// Con id_cliente se edita un cliente existente (p. ej. completar giro y comuna para facturar)
		$idCliente = (int)(isset($d['id_cliente']) ? $d['id_cliente'] : 0);
		if ($idCliente) {
			if (!$this->q($db, 'SELECT 1 FROM cliente WHERE id_cliente = ?', array($idCliente))->row()) {
				throw new Exception('El cliente no existe', 404);
			}
			$this->load->helper('cliente_publico');
			if (cliente_es_publico($db, $idCliente)) {
				throw new Exception('El cliente de venta al público no se puede editar', 403);
			}
		}
		// 14-11-2026: comuna inexistente = mensaje claro (antes 500 con el error SQL de la clave foránea)
		if (!empty($d['id_comuna']) && !$this->q($db, 'SELECT 1 FROM comuna WHERE id_comuna = ?', array((int)$d['id_comuna']))->row()) {
			throw new Exception('La comuna elegida no existe', 400);
		}
		$existe = $this->q($db, 'SELECT id_cliente FROM cliente WHERE rut = ? AND id_cliente <> ? LIMIT 1', array($rut, $idCliente))->row();
		if ($existe) throw new Exception('Ya existe un cliente con ese RUT', 409);
		$cols = $this->columnas($db, array('cliente'));
		$fila = array(
			'nombre_cliente' => mb_substr($nombre, 0, 100),
			'rut' => $rut,
			'dv' => $dv,
			'giro' => mb_substr(trim(isset($d['giro']) ? $d['giro'] : ''), 0, 100),
			'direccion' => mb_substr(trim(isset($d['direccion']) ? $d['direccion'] : ''), 0, 100),
			'telefono' => mb_substr(trim(isset($d['telefono']) ? $d['telefono'] : ''), 0, 30),
			'mail' => mb_substr(trim(isset($d['mail']) ? $d['mail'] : ''), 0, 100),
			// Sin comuna: NULL (cliente.id_comuna tiene clave foránea a comuna; 0 no existe)
			'id_comuna' => !empty($d['id_comuna']) ? (int)$d['id_comuna'] : null,
		);
		if ($idCliente) {
			$this->actualizar($db, $cols, 'cliente', $fila, 'id_cliente', $idCliente);
			$id = $idCliente;
		} else {
			// 14-11-2026: con la lista pública (con id_lprecio 0 el cliente no salía en el mantenedor de Clientes)
			$id = $this->insertar($db, $cols, 'cliente', $fila + array('id_lprecio' => (int)$this->configuracion($db)['id_lprecio_publico'], 'creditomaximo' => 0), 'id_cliente');
		}
		return array('id_cliente' => $id, 'nombre_cliente' => $nombre, 'rut' => $rut ? $rut . '-' . $dv : '',
			'giro' => trim(isset($d['giro']) ? $d['giro'] : ''), 'direccion' => trim(isset($d['direccion']) ? $d['direccion'] : ''),
			'id_comuna' => max(0, (int)(isset($d['id_comuna']) ? $d['id_comuna'] : 0)));
	}

	public function ventasCaja($idCaja)
	{
		$db = $this->conexion();
		$enNc = $this->sqlEn($this->idsNotaCredito($db));
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$ventas = $this->q($db, "SELECT v.id_venta, v.folio, v.total, v.descuento, (v.es_cortesia IS TRUE) AS cortesia,
				to_char(v.fecha_transaccion, 'HH24:MI') AS hora, td.nombre_tdocumento,
				COALESCE(c.nombre_cliente, '') AS nombre_cliente,
				(COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS anulada,
				(v.id_tdocumento $enNc) AS es_nc,
				(COALESCE(td.cod_sii, 0) $enElec) AS electronico,
				(COALESCE(td.cod_sii, 0) $enElec AND COALESCE(v.folio_dte, 0) = 0) AS pendiente_dte,
				COALESCE(tr.nombre_tdocumento || ' N° ' || v.folio_referencia, '') AS referencia,
				COALESCE(pg.pagos, '') AS pagos
			FROM venta v
			LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			-- Formas de pago agregadas una sola vez para toda la caja: la subconsulta por venta recorría pago_venta
			-- completa en cada fila (no hay índice por id_venta) y el listado tardaba ~2 s con 30 ventas
			LEFT JOIN (SELECT pv.id_venta, string_agg(f.nombre_fpago, ', ') AS pagos
				FROM pago_venta pv JOIN fpago f ON f.id_fpago = pv.id_fpago
				WHERE pv.id_venta IN (SELECT id_venta FROM venta WHERE id_caja = ?)
				GROUP BY pv.id_venta) pg ON pg.id_venta = v.id_venta
			LEFT JOIN tdocumento tr ON tr.id_tdocumento = v.id_tdocumento_referencia AND v.id_tdocumento $enNc
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente
			WHERE v.id_caja = ?
			ORDER BY v.id_venta DESC", array((int)$idCaja, (int)$idCaja))->result_array();
		foreach ($ventas as &$v) {
			foreach (array('anulada', 'cortesia', 'es_nc', 'electronico', 'pendiente_dte') as $k) {
				$v[$k] = $v[$k] === 't' || $v[$k] === true;
			}
			if ($v['anulada']) $v['pendiente_dte'] = false;
		}
		unset($v);
		// v1.61.0: por qué no tomó folio (el último intento registrado), para mostrarlo junto a "Pendiente SII"
		$ids = array();
		foreach ($ventas as $v) if ($v['pendiente_dte']) $ids[] = (int)$v['id_venta'];
		$motivos = $this->ultimoErrorDte($db, $ids);
		foreach ($ventas as &$v) $v['motivo_dte'] = $v['pendiente_dte'] && isset($motivos[(int)$v['id_venta']]) ? $motivos[(int)$v['id_venta']] : '';
		unset($v);
		return $ventas;
	}

	/** v1.61.0: {id_venta: mensaje del último intento fallido} desde dte_envio_web (sin la tabla, vacío). */
	private function ultimoErrorDte($db, $ids)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
		if (!$ids) return array();
		$c = $this->columnas($db, array('dte_envio_web'));
		if (!isset($c['dte_envio_web']['mensaje'])) return array();
		$r = array();
		foreach ($this->q($db, 'SELECT DISTINCT ON (id_venta) id_venta, mensaje FROM dte_envio_web WHERE id_venta IN ('
			. implode(',', $ids) . ') AND NOT ok ORDER BY id_venta, id_envio DESC')->result() as $f) {
			$r[(int)$f->id_venta] = (string)$f->mensaje;
		}
		return $r;
	}

	/**
	 * v1.61.0: documentos electrónicos de la caja que no tomaron folio (sin anular). Para "Reenviar pendientes" y el
	 * aviso o bloqueo del cierre. [{id_venta, documento, folio, total, hora, motivo}]
	 */
	public function dtePendientesCaja($idCaja)
	{
		$db = $this->conexion();
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$filas = $this->q($db, "SELECT v.id_venta, td.nombre_tdocumento AS documento, v.folio, v.total, to_char(v.fecha_transaccion, 'HH24:MI') AS hora
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			WHERE v.id_caja = ? AND v.nombre_computador = ? AND COALESCE(td.cod_sii, 0) $enElec AND COALESCE(v.folio_dte, 0) = 0
				AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
			ORDER BY v.id_venta", array((int)$idCaja, self::COMPUTADOR))->result_array();
		$motivos = $this->ultimoErrorDte($db, array_column($filas, 'id_venta'));
		foreach ($filas as &$f) {
			$f['id_venta'] = (int)$f['id_venta'];
			$f['total'] = (int)$f['total'];
			$f['motivo'] = isset($motivos[$f['id_venta']]) ? $motivos[$f['id_venta']] : '';
		}
		return $filas;
	}

	/**
	 * v1.61.1: cuántos documentos de la Caja web no tomaron folio: en la caja abierta y en total (cualquier caja, también
	 * las cerradas). Para los indicadores de Opciones > Ventas y Opciones > Documentos. Una sola consulta.
	 */
	public function dteResumen($idCaja)
	{
		$db = $this->conexion();
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$r = $this->q($db, "SELECT count(*) AS total, count(*) FILTER (WHERE v.id_caja = ?) AS caja
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			WHERE COALESCE(td.cod_sii, 0) $enElec AND COALESCE(v.folio_dte, 0) = 0 AND v.nombre_computador = ?
				AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'", array((int)$idCaja, self::COMPUTADOR))->row();
		return array('caja' => $r ? (int)$r->caja : 0, 'total' => $r ? (int)$r->total : 0);
	}

	/** v1.61.0: con Configuraciones > Cierre de caja > "No cerrar con documentos pendientes de envío", los que lo impiden. */
	public function dteQueImpidenCierre($idCaja)
	{
		if (empty($this->configuracion($this->conexion())['cierre_sin_dte'])) return array();
		return $this->dtePendientesCaja($idCaja);
	}

	/**
	 * v1.61.0: intentos de emisión de una venta (lo que respondió el proveedor), del más nuevo al más viejo, hasta 30.
	 * Solo ventas de la Caja web. Sin la tabla (migración sin correr), lista vacía.
	 */
	public function enviosDte($idVenta)
	{
		$db = $this->conexion();
		$v = $this->q($db, 'SELECT v.id_venta, v.folio, COALESCE(v.folio_dte, 0) AS folio_dte, td.nombre_tdocumento
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE v.id_venta = ? AND v.nombre_computador = ?',
			array((int)$idVenta, self::COMPUTADOR))->row();
		if (!$v) throw new Exception('Venta no encontrada', 404);
		$c = $this->columnas($db, array('dte_envio_web'));
		$envios = !isset($c['dte_envio_web']['respuesta']) ? array() : $this->q($db, "SELECT to_char(fecha, 'DD/MM/YYYY HH24:MI:SS') AS fecha,
				origen, (ok IS TRUE) AS ok, folio, http, ms, mensaje, COALESCE(respuesta, '') AS respuesta
			FROM dte_envio_web WHERE id_venta = ? ORDER BY id_envio DESC LIMIT 30", array((int)$idVenta))->result_array();
		foreach ($envios as &$e) {
			$e['ok'] = $e['ok'] === 't' || $e['ok'] === true;
			foreach (array('folio', 'http', 'ms') as $k) $e[$k] = (int)$e[$k];
		}
		unset($e);
		return array('documento' => $v->nombre_tdocumento, 'folio' => (int)$v->folio, 'emitido' => (int)$v->folio_dte > 0,
			'registro' => isset($c['dte_envio_web']['respuesta']), 'envios' => $envios);
	}

	/**
	 * Documentos tributarios (tdocumento.cod_sii > 10) emitidos en un día, de todas las cajas, para la ventana
	 * "Documentos emitidos" de la Caja (verlos y reimprimirlos). Solo lectura.
	 */
	public function documentosEmitidos($fecha, $soloPendientes = false)
	{
		$db = $this->conexion();
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$enNc = $this->sqlEn($this->idsNotaCredito($db));
		// v1.61.1: "Pendientes de envío"": los documentos de la Caja web sin folio de CUALQUIER día y caja (aunque esté
		// cerrada), para encontrarlos después del cierre. La hora va con el día.
		$filtro = $soloPendientes
			? "COALESCE(td.cod_sii, 0) $enElec AND COALESCE(v.folio_dte, 0) = 0 AND v.nombre_computador = '" . self::COMPUTADOR . "'
			  AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'"
			: "td.cod_sii > 10 AND v.fecha_transaccion >= ?::date AND v.fecha_transaccion < ?::date + 1";
		$docs = $this->q($db, "SELECT v.id_venta, to_char(v.fecha_transaccion, '" . ($soloPendientes ? 'DD/MM HH24:MI' : 'HH24:MI') . "') AS hora, v.id_caja,
				td.nombre_tdocumento, v.folio, v.total, COALESCE(c.nombre_cliente, '') AS nombre_cliente,
				(COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS anulada,
				(td.cod_sii $enElec AND COALESCE(v.folio_dte, 0) = 0) AS pendiente_sii,
				(v.nombre_computador = '" . self::COMPUTADOR . "') AS web, (v.id_tdocumento $enNc) AS es_nc
			FROM venta v
			JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente
			WHERE $filtro
			ORDER BY v.fecha_transaccion DESC, v.id_venta DESC
			LIMIT 500", $soloPendientes ? array() : array($fecha, $fecha))->result_array();
		foreach ($docs as &$d) {
			$d['id_venta'] = (int)$d['id_venta'];
			$d['id_caja'] = (int)$d['id_caja'];
			$d['total'] = (int)round((float)$d['total']);
			$d['anulada'] = $d['anulada'] === 't' || $d['anulada'] === true;
			$d['pendiente_sii'] = !$d['anulada'] && ($d['pendiente_sii'] === 't' || $d['pendiente_sii'] === true);
			// v1.61.0: los de la Caja web se reenvían desde aquí también (de cualquier caja, aunque ya esté cerrada)
			$d['reenviable'] = $d['pendiente_sii'] && ($d['web'] === 't' || $d['web'] === true);
			// v1.109.0: "Anular envío" (pasa a comprobante interno): boletas y facturas, no notas de crédito
			$d['es_nc'] = $d['es_nc'] === 't' || $d['es_nc'] === true;
			$d['anulable_envio'] = $d['reenviable'] && !$d['es_nc'];
			unset($d['web']);
		}
		unset($d);
		$motivos = $this->ultimoErrorDte($db, array_column(array_filter($docs, function ($d) { return $d['pendiente_sii']; }), 'id_venta'));
		foreach ($docs as &$d) {
			$d['motivo_dte'] = isset($motivos[$d['id_venta']]) ? $motivos[$d['id_venta']] : '';
			// v1.107.0: el proveedor dijo que su número interno ya lo usó otro documento: se puede renumerar y reenviar
			$d['renumerable'] = $d['reenviable'] && self::esNumeroRepetidoDte($d['motivo_dte']);
		}
		unset($d);
		return $docs;
	}

	public function movimientosCaja($idCaja)
	{
		$db = $this->conexion();
		return $this->q($db, "SELECT id_detalle_caja, ingreso, egreso, COALESCE(observacion, '') AS observacion,
				to_char(fecha_movimiento, 'DD/MM HH24:MI') AS fecha
			FROM detalle_caja WHERE id_caja = ? ORDER BY id_detalle_caja DESC", array((int)$idCaja))->result_array();
	}

	/** Lo que el sistema espera en la caja, por forma de pago. */
	/**
	 * v1.85.0: ¿las propinas con tarjeta salen del efectivo de esta caja? La caja abierta sigue Configuraciones; la cerrada,
	 * la regla con que se cerró (caja.propinas_tarjeta_desde_caja; vacía en cajas anteriores = sí, como era entonces).
	 */
	private function propinasTarjetaDesdeCaja($db, $idCaja, $config)
	{
		$cols = $this->columnas($db, array('caja'));
		if (isset($cols['caja']['propinas_tarjeta_desde_caja'])) {
			$c = $this->q($db, 'SELECT cerrada, propinas_tarjeta_desde_caja AS regla FROM caja WHERE id_caja = ?', array((int)$idCaja))->row();
			if ($c && ($c->cerrada === 't' || $c->cerrada === true)) return $c->regla === null || $c->regla === 't' || $c->regla === true;
		}
		return !empty($config['propinas_tarjeta_caja']);
	}

	/**
	 * v1.125.0 (pedido del usuario: "se toma desde las formas de pago, que se llame Es consolidado en caja"): id_fpago =>
	 * fpago.es_consolidado_caja_web (vacía = marcada). Sin la columna (migración 20261229100000), array vacío: cada forma
	 * usa lo que tenía Configuraciones > "Completar solos los pagos con tarjeta y otros" (llenar_no_efectivo).
	 */
	private function fpagosConsolidados($db, $config)
	{
		if (!isset($this->columnas($db, array('fpago'))['fpago']['es_consolidado_caja_web'])) return array();
		$res = array();
		foreach ($this->q($db, 'SELECT id_fpago, (es_consolidado_caja_web IS NOT FALSE) AS ok FROM fpago')->result() as $r) {
			$res[(int)$r->id_fpago] = $r->ok === 't' || $r->ok === true;
		}
		return $res;
	}

	/**
	 * v1.125.1 (usuario: "tengo en efectivo marcado, pero en caja no sale el dinero en el recuadro de efectivo"): el efectivo
	 * con "Es consolidado en caja" deja el cierre sin ser ciego: el recuadro "Efectivo contado" trae lo que debería haber.
	 * Sin la columna, o con el efectivo desmarcado (lo normal), sigue el cierre ciego.
	 */
	private function efectivoConsolidado($db, $config)
	{
		if (!isset($this->columnas($db, array('fpago'))['fpago']['es_consolidado_caja_web'])) return false;
		foreach ($this->q($db, 'SELECT id_fpago, nombre_fpago FROM fpago WHERE es_consolidado_caja_web IS NOT FALSE')->result() as $r) {
			if ($this->esEfectivo($config, $r->id_fpago, $r->nombre_fpago)) return true;
		}
		return false;
	}

	public function resumenCaja($caja)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$idCaja = (int)$caja->id_caja;

		// Las NC suman en negativo: "ventas" queda neto de devoluciones, como lo recaudado por forma de pago
		$enNc = $this->sqlEn($this->idsNotaCredito($db));
		$t = $this->q($db, "SELECT COALESCE(sum(CASE WHEN es_cortesia IS TRUE THEN 0 ELSE total END), 0) AS ventas,
				COALESCE(sum(CASE WHEN es_cortesia IS TRUE THEN total ELSE 0 END), 0) AS cortesias,
				COALESCE(sum(descuento) FILTER (WHERE NOT id_tdocumento $enNc), 0) AS descuentos,
				count(*) FILTER (WHERE COALESCE(mensaje_pedido, '') NOT LIKE 'ANULADA%' AND NOT id_tdocumento $enNc) AS cantidad,
				count(*) FILTER (WHERE COALESCE(mensaje_pedido, '') LIKE 'ANULADA%') AS anuladas,
				count(*) FILTER (WHERE COALESCE(mensaje_pedido, '') NOT LIKE 'ANULADA%' AND id_tdocumento $enNc) AS cantidad_devoluciones,
				COALESCE(-sum(total) FILTER (WHERE id_tdocumento $enNc), 0) AS devoluciones
			FROM venta WHERE id_caja = ?", array($idCaja))->row();

		$m = $this->q($db, "SELECT COALESCE(sum(ingreso), 0) AS ingresos, COALESCE(sum(egreso), 0) AS egresos
			FROM detalle_caja WHERE id_caja = ?", array($idCaja))->row();

		$porFpago = array();
		$efectivoVentas = 0;
		$efectivoPropinas = 0;
		$propinas = 0;
		$creditos = 0;
		$rows = $this->q($db, "SELECT f.id_fpago, f.nombre_fpago, (f.escortesia IS TRUE) AS cortesia,
				COALESCE(sum(pv.monto_pagado - COALESCE(pv.propina, 0)), 0) AS monto, COALESCE(sum(pv.propina), 0) AS propina
			FROM pago_venta pv
			JOIN venta v ON v.id_venta = pv.id_venta
			JOIN fpago f ON f.id_fpago = pv.id_fpago
			WHERE v.id_caja = ?
			GROUP BY f.id_fpago, f.nombre_fpago, f.escortesia
			ORDER BY f.id_fpago", array($idCaja))->result();
		foreach ($rows as $r) {
			$efectivo = $this->esEfectivo($config, $r->id_fpago, $r->nombre_fpago);
			$cortesia = $r->cortesia === 't' || $r->cortesia === true;
			if ($efectivo) {
				$efectivoVentas += (int)$r->monto;
				$efectivoPropinas += (int)$r->propina;
			}
			$propinas += (int)$r->propina;
			$esCredito = $this->esCredito($config, $r->id_fpago, $r->nombre_fpago);
			if ($esCredito) $creditos += (int)$r->monto;
			$porFpago[] = array(
				'id_fpago' => (int)$r->id_fpago,
				'nombre' => $r->nombre_fpago,
				'monto' => (int)$r->monto,
				'propina' => (int)$r->propina,
				'efectivo' => $efectivo,
				'cortesia' => $cortesia,
				// 19-11-2026 (auditoría): lo fiado no tiene vouchers que contar: en el cierre lo pone el sistema
				'credito' => $esCredito,
			);
		}

		// Pagos de crédito con tarjeta/transferencia: se rinden en esa forma de pago (los en efectivo ya son ingresos de caja)
		$creditoOtros = 0;
		foreach ($this->pagosCreditoNoEfectivo($db, $idCaja, $config) as $idF => $pc) {
			$creditoOtros += $pc['monto'];
			$hay = false;
			foreach ($porFpago as &$pf) {
				if ($pf['id_fpago'] === $idF) { $pf['monto'] += $pc['monto']; $pf['pagos_credito'] = $pc['monto']; $hay = true; }
			}
			unset($pf);
			if (!$hay) $porFpago[] = array('id_fpago' => $idF, 'nombre' => $pc['nombre'], 'monto' => $pc['monto'], 'propina' => 0,
				'efectivo' => false, 'cortesia' => false, 'pagos_credito' => $pc['monto']);
		}

		// v1.125.0: Formas de pago > "Es consolidado en caja": marcada, el cierre trae escrito lo que dice el sistema;
		// desmarcada, sale en 0 y el cajero escribe lo de sus comprobantes
		$consolidadas = $this->fpagosConsolidados($db, $config);
		foreach ($porFpago as &$pf) {
			$pf['consolidado'] = isset($consolidadas[$pf['id_fpago']]) ? $consolidadas[$pf['id_fpago']] : !empty($config['llenar_no_efectivo']);
		}
		unset($pf);

		$fondo = (int)$caja->fondo_fijo_anterior ?: (int)$caja->fondo_fijo;
		$tarjetaDesdeCaja = $this->propinasTarjetaDesdeCaja($db, $idCaja, $config);
		$propinasDesdeCaja = $tarjetaDesdeCaja ? $propinas : min($propinas, $efectivoPropinas);
		return array(
			'id_caja' => $idCaja,
			// Caja de Control de cajas con que se abrió (nombre, lista y bodega), o null
			'caja_control' => isset($caja->id_control_caja) ? $this->datosControlCaja($db, (int)$caja->id_control_caja) : null,
			'pagos_credito' => $this->totalPagosCredito($db, $idCaja),
			'pagos_credito_otros' => $creditoOtros,
			// 10-12-2026: anularPagoCredito lee la caja con SELECT * (sin el alias apertura): se arma con fecha_movimiento,
			// en el mismo formato que cajaAbierta (DD/MM/YYYY HH24:MI). Antes dejaba un aviso de PHP en el registro.
			'apertura' => isset($caja->apertura) ? $caja->apertura
				: (!empty($caja->fecha_movimiento) ? date('d/m/Y H:i', strtotime((string)$caja->fecha_movimiento)) : ''),
			'fondo' => $fondo,
			'ventas' => (int)$t->ventas,
			'cortesias' => (int)$t->cortesias,
			'descuentos' => (int)$t->descuentos,
			'cantidad_ventas' => (int)$t->cantidad,
			'anuladas' => (int)$t->anuladas,
			'devoluciones' => (int)$t->devoluciones,
			'cantidad_devoluciones' => (int)$t->cantidad_devoluciones,
			'ingresos' => (int)$m->ingresos,
			'egresos' => (int)$m->egresos,
			'propinas' => $propinas,
			'creditos' => $creditos,
			'propinas_efectivo' => $efectivoPropinas,
			'efectivo_ventas' => $efectivoVentas,
			// Las propinas se pagan a los garzones en efectivo desde la caja. v1.85.0: con Configuraciones > "Las propinas con
			// tarjeta se pagan en efectivo desde la caja" desmarcada, solo salen las pagadas en efectivo; las de tarjeta
			// (y otras formas) se pagan aparte y no se descuentan del efectivo
			'propinas_tarjeta_caja' => $tarjetaDesdeCaja,
			'propinas_desde_caja' => $propinasDesdeCaja,
			'propinas_aparte' => $propinas - $propinasDesdeCaja,
			'efectivo_esperado' => $fondo + $efectivoVentas + $efectivoPropinas - $propinasDesdeCaja + (int)$m->ingresos - (int)$m->egresos,
			'por_forma_pago' => $porFpago,
			'efectivo_consolidado' => $this->efectivoConsolidado($db, $config),   // v1.125.1
		);
	}

	/**
	 * v1.124.0 (pedido del usuario: "cuando haya diferencia, el sistema explique de forma sencilla por qué"): frases cortas
	 * para el cierre (ticket con diseño, ticket de texto y PDF), a partir de lo que ya trae datosCierre (formas de pago con
	 * sistema / rendido y el resumen del efectivo). Lista vacía = caja abierta, sin diferencias o la opción apagada.
	 * Compara contra los montos: no adivina, solo nombra lo que calza (ej. falta justo el fondo o justo los retiros, o en
	 * otra forma de pago sobra lo mismo que falta en efectivo) y, si nada calza, las causas habituales.
	 */
	public static function explicacionDiferencia($d)
	{
		if (empty($d['cerrada']) || empty($d['formas'])) return array();
		// v1.124.1 (pedido del usuario): viene apagada; solo con Configuraciones > "Explicar la diferencia" marcada
		if (empty($d['config']['cierre_explicacion'])) return array();
		$m = function ($n) { return '$' . number_format(abs((int)$n), 0, ',', '.'); };
		$r = $d['resumen'];
		$efectivo = null; $otras = array(); $total = 0;
		foreach ($d['formas'] as $f) {
			$dif = (int)$f['rendido'] - (int)$f['esperado'];
			$total += $dif;
			if ($f['efectivo'] && $efectivo === null) $efectivo = $f + array('dif' => $dif);
			elseif ($dif !== 0) $otras[] = $f + array('dif' => $dif);
		}
		$difEf = $efectivo ? $efectivo['dif'] : 0;
		if ($difEf === 0 && !$otras) return array();
		$frases = array();
		if ($total === 0) $frases[] = 'En total la caja cuadra: el dinero está, pero en otra forma de pago.';
		$explicadas = array();
		if ($difEf !== 0) {
			$frases[] = ($difEf > 0 ? 'Sobra ' : 'Falta ') . $m($difEf) . ' en efectivo: se contaron ' . $m($efectivo['rendido'])
				. ' y el sistema esperaba ' . $m($efectivo['esperado']) . '.';
			// De qué se compone lo esperado (solo lo que no es cero, menos el fondo, que siempre va)
			$partes = array('fondo ' . $m($r['fondo']), 'ventas en efectivo ' . $m($r['efectivo_ventas']));
			if (!empty($r['propinas_efectivo'])) $partes[] = 'propinas en efectivo ' . $m($r['propinas_efectivo']);
			$txt = 'El sistema espera: ' . implode(' + ', $partes);
			$pagadas = isset($r['propinas_desde_caja']) ? (int)$r['propinas_desde_caja'] : 0;
			if ($pagadas) $txt .= ' - propinas a garzones ' . $m($pagadas);
			if (!empty($r['ingresos'])) $txt .= ' + ingresos ' . $m($r['ingresos']);
			if (!empty($r['egresos'])) $txt .= ' - retiros ' . $m($r['egresos']);
			$frases[] = $txt . ' = ' . $m($efectivo['esperado']) . '.';
			$espejo = null;
			foreach ($otras as $k => $o) if ($o['dif'] === -$difEf) { $espejo = $k; break; }
			if ($difEf < 0 && (int)$r['fondo'] > 0 && -$difEf === (int)$r['fondo']) {
				$frases[] = 'Falta justo el fondo inicial: revisa si se contó la caja sin el fondo. El fondo se cuenta junto con todo lo demás.';
			} elseif ($difEf < 0 && !empty($r['egresos']) && -$difEf === (int)$r['egresos']) {
				$frases[] = 'Falta justo lo de los retiros: revisa si al contar se restaron los retiros. No hay que restarlos: el sistema ya los descontó.';
			} elseif ($espejo !== null) {
				$o = $otras[$espejo];
				$explicadas[$espejo] = true;
				$frases[] = 'En ' . $o['nombre'] . ($o['dif'] > 0 ? ' sobra' : ' falta') . ' lo mismo (' . $m($o['dif']) . '): lo más probable es que una venta se registró '
					. ($difEf > 0 ? 'con ' . $o['nombre'] . ' y se pagó en efectivo.' : 'en efectivo y se pagó con ' . $o['nombre'] . '.');
			} elseif ($difEf > 0 && !empty($r['egresos']) && $difEf === (int)$r['egresos']) {
				$frases[] = 'Sobra justo lo de los retiros: revisa si un retiro se registró pero el dinero no salió de la caja.';
			} elseif ($difEf > 0) {
				$frases[] = 'Causas habituales: un vuelto de menos, dinero que entró sin registrarse como Ingreso, o una venta pagada en efectivo que se registró con otra forma de pago.';
			} else {
				$frases[] = 'Causas habituales: un vuelto de más, un pago o retiro que no se registró en Retiros, o una venta registrada en efectivo que se pagó de otra forma.';
			}
		}
		foreach ($otras as $k => $o) {
			if (isset($explicadas[$k])) continue;
			$frases[] = ($o['dif'] > 0 ? 'Sobra ' : 'Falta ') . $m($o['dif']) . ' en ' . $o['nombre'] . ': el sistema registra ' . $m($o['esperado'])
				. ' y se declararon ' . $m($o['rendido']) . '. '
				. ($o['dif'] < 0 ? 'Revisa los comprobantes (vouchers o transferencias) o si una venta quedó con esta forma de pago por error.'
					: 'Revisa si un pago de otra forma se declaró aquí o si falta registrar una venta.');
		}
		return $frases;
	}

	/**
	 * Datos del ticket de cierre (caja cerrada) o informe X (caja abierta, sin rendición).
	 * Solo cajas de la caja web.
	 */
	public function datosCierre($idCaja, $cualquiera = false)
	{
		$db = $this->conexion();
		// v1.62.0: el PDF del cierre (Cierres de caja) también sirve para las cajas del POS ($cualquiera)
		$turno = isset($this->columnas($db, array('turno'))['turno']['nombre_turno']);
		$caja = $this->q($db, "SELECT c.*, to_char(c.fecha_movimiento, 'DD/MM/YYYY HH24:MI') AS apertura,
				to_char(c.fecha_rendicion, 'DD/MM/YYYY HH24:MI') AS cierre_texto,
				COALESCE(u.nombre_usuario, '') AS nombre_usuario, " . ($turno ? "COALESCE(t.nombre_turno, '')" : "''") . " AS nombre_turno
			FROM caja c LEFT JOIN usuario u ON u.id_usuario = c.id_usuario
			" . ($turno ? 'LEFT JOIN turno t ON t.id_turno = c.id_turno' : '') . "
			WHERE c.id_caja = ?" . ($cualquiera ? '' : ' AND c.nombre_computador = ?'),
			$cualquiera ? array((int)$idCaja) : array((int)$idCaja, self::COMPUTADOR))->row();
		if (!$caja) return null;
		$cerrada = $caja->cerrada === 't' || $caja->cerrada === true;
		$web = $caja->nombre_computador === self::COMPUTADOR;
		$resumen = $this->resumenCaja($caja);

		$rendido = array();
		if ($cerrada) {
			foreach ($this->q($db, 'SELECT d.id_fpago, f.nombre_fpago, sum(d.monto) AS monto
				FROM detalle_pagocaja d JOIN fpago f ON f.id_fpago = d.id_fpago
				WHERE d.id_caja = ? GROUP BY 1, 2', array((int)$idCaja))->result() as $r) {
				$rendido[(int)$r->id_fpago] = array('nombre' => $r->nombre_fpago, 'monto' => (int)$r->monto);
			}
		}
		// Esperado vs rendido por forma de pago (el efectivo se compara contra lo contado en caja)
		$formas = array();
		foreach ($resumen['por_forma_pago'] as $f) {
			if ($f['cortesia']) continue;
			$formas[$f['id_fpago']] = array(
				'nombre' => $f['nombre'],
				'efectivo' => $f['efectivo'],
				'esperado' => $f['efectivo'] ? $resumen['efectivo_esperado'] : $f['monto'] + $f['propina'],
				'rendido' => null,
			);
		}
		// El efectivo siempre se cuenta (hay fondo aunque no haya ventas en efectivo)
		$config = $this->configuracion($db);
		$tieneEfectivo = false;
		foreach ($formas as $f) $tieneEfectivo = $tieneEfectivo || $f['efectivo'];
		if (!$tieneEfectivo) {
			foreach ($this->catalogoFpago($db, $config) as $f) {
				if ($f['efectivo']) {
					$formas = array($f['id_fpago'] => array('nombre' => $f['nombre'], 'efectivo' => true,
						'esperado' => $resumen['efectivo_esperado'], 'rendido' => null)) + $formas;
					break;
				}
			}
		}
		foreach ($rendido as $id => $r) {
			if (!isset($formas[$id])) {
				$formas[$id] = array('nombre' => $r['nombre'], 'efectivo' => $this->esEfectivo($config, $id, $r['nombre']), 'esperado' => 0, 'rendido' => null);
			}
			$formas[$id]['rendido'] = $formas[$id]['efectivo'] && $web ? $r['monto'] + (int)$caja->fondo_fijo : $r['monto'];
		}
		if ($cerrada && !$web) {
			// v1.62.0: caja del POS de escritorio (PDF de Cierres de caja): lo rendido tal como lo grabó el POS, como Auditoría
			foreach ($formas as &$f) if ($f['rendido'] === null) $f['rendido'] = 0;
			unset($f);
		} elseif ($cerrada) {
			// Contado en efectivo = lo entregado + lo que quedó de fondo (aunque no haya fila rendida)
			foreach ($formas as &$f) {
				if ($f['efectivo'] && $f['rendido'] === null) $f['rendido'] = (int)$caja->efectivo_entregado + (int)$caja->fondo_fijo;
				if (!$f['efectivo'] && $f['rendido'] === null) $f['rendido'] = 0;
			}
			unset($f);
		}

		$res = array(
			'caja' => $caja,
			'cerrada' => $cerrada,
			'resumen' => $resumen,
			'formas' => $formas,
			'inventario' => $cerrada ? $this->inventarioCierreDeCaja($db, (int)$idCaja) : array(),
			'empresa' => $this->q($db, 'SELECT * FROM empresa ORDER BY id_empresa LIMIT 1')->row(),
			'config' => $config,
			'detalle' => $this->detalleCierre($db, array((int)$idCaja), $config),   // v1.62.0
		);
		$res['explicacion'] = self::explicacionDiferencia($res);   // v1.124.0: "¿Por qué la diferencia?" (vacía si cuadra)
		return $res;
	}

	/**
	 * v1.62.0 (pedido del usuario: "que salga detallado y correcto todo"): el cierre de VARIAS cajas juntas (Cierres de
	 * caja > PDF consolidado). Suma el cierre de cada una (Mcaja::datosCierre) y su detalle; null si no hay ninguna.
	 */
	public function datosCierreVarias($ids)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array)$ids))));
		$res = null;
		$cajas = array();
		$abiertas = array();
		foreach ($ids as $id) {
			$d = $this->datosCierre($id, true);
			if (!$d) continue;
			// Una caja abierta todavía no tiene rendición: no se suma (sus ventas salen en su informe X)
			if (!$d['cerrada']) { $abiertas[] = $id; continue; }
			$cajas[] = $d['caja'];
			if ($res === null) { $res = $d; $res['inventario'] = array(); continue; }
			foreach ($d['resumen'] as $k => $v) if (is_int($v) && isset($res['resumen'][$k]) && is_int($res['resumen'][$k])) $res['resumen'][$k] += $v;
			foreach ($d['formas'] as $f) {
				$k = mb_strtoupper(trim($f['nombre']), 'UTF-8');
				$hay = null;
				foreach ($res['formas'] as $i => $g) if (mb_strtoupper(trim($g['nombre']), 'UTF-8') === $k) $hay = $i;
				if ($hay === null) { $res['formas']['x' . count($res['formas']) . '_' . $k] = $f; continue; }
				$res['formas'][$hay]['esperado'] += (int)$f['esperado'];
				$res['formas'][$hay]['rendido'] = (int)$res['formas'][$hay]['rendido'] + (int)$f['rendido'];
			}
			$res['cerrada'] = $res['cerrada'] && $d['cerrada'];
		}
		if ($res === null) return null;
		$db = $this->conexion();
		$idsOk = array_map(function ($c) { return (int)$c->id_caja; }, $cajas);
		$res['cajas'] = $cajas;
		$res['abiertas'] = $abiertas;
		$res['detalle'] = $this->detalleCierre($db, $idsOk, $res['config']);
		$res['diferencia'] = array_sum(array_map(function ($c) { return (int)$c->diferencia; }, $cajas));
		$res['efectivo_entregado'] = array_sum(array_map(function ($c) { return (int)$c->efectivo_entregado; }, $cajas));
		$res['fondo_fijo'] = array_sum(array_map(function ($c) { return (int)$c->fondo_fijo; }, $cajas));
		$res['explicacion'] = self::explicacionDiferencia($res);   // v1.124.0: con los montos sumados (no la de la primera caja)
		return $res;
	}

	/**
	 * v1.62.0: detalle del cierre de una o varias cajas, para el PDF y el ticket:
	 *  - documentos: ventas por tipo de documento (sin anuladas; las NC restan);
	 *  - familias: productos vendidos por familia, con su costo (receta o precio ponderado de compra) para la ganancia
	 *    estimada (venta sin IVA - costo); sin ventas anuladas ni NC;
	 *  - movimientos: ingresos y retiros de dinero; anuladas: ventas anuladas; lineas_anuladas: productos anulados o
	 *    eliminados de mesas; propinas: por garzón; atencion: mesas, ventas y tiempo promedio por garzón.
	 * Cada parte revisa sus columnas: en una base sin alguna, esa parte sale vacía.
	 */
	private function detalleCierre($db, $ids, $config)
	{
		$ids = array_values(array_filter(array_map('intval', (array)$ids)));
		$det = array('documentos' => array(), 'familias' => array(), 'movimientos' => array(), 'anuladas' => array(),
			'lineas_anuladas' => array(), 'propinas' => array(), 'atencion' => array(), 'ganancia' => null);
		if (!$ids) return $det;
		$en = $this->sqlEn($ids);
		$enNc = $this->sqlEn($this->idsNotaCredito($db));
		$cols = $this->columnas($db, array('venta', 'detalle_venta', 'producto', 'receta', 'detalle_caja', 'detalle_cotizacion', 'cotizacion', 'tdocumento', 'familia'));
		$noAnulada = "COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'";

		if (isset($cols['tdocumento']['nombre_tdocumento'])) {
			foreach ($this->q($db, "SELECT COALESCE(td.nombre_tdocumento, 'SIN DOCUMENTO') AS nombre, count(*) AS cantidad, COALESCE(sum(v.total), 0) AS total
				FROM venta v LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
				WHERE v.id_caja $en AND $noAnulada AND v.es_cortesia IS NOT TRUE
				GROUP BY 1 ORDER BY 3 DESC, 1")->result() as $r) {
				$det['documentos'][] = array('nombre' => $r->nombre, 'cantidad' => (int)$r->cantidad, 'total' => (int)$r->total);
			}
		}

		if (isset($cols['detalle_venta']['total_bruto'], $cols['producto']['id_familia'])) {
			$dv = $cols['detalle_venta'];
			$p = $cols['producto'];
			$neto = isset($dv['subtotal_neto_con_descuento'])
				? 'COALESCE(dv.subtotal_neto_con_descuento, 0) + ' . (isset($dv['monto_exento_con_descuento']) ? 'COALESCE(dv.monto_exento_con_descuento, 0)' : '0')
				: 'dv.total_bruto / ' . (1 + $config['por_iva'] / 100);
			$conReceta = isset($p['id_receta'], $cols['receta']['costo_porcion']);
			$costo = 'CASE WHEN ' . ($conReceta ? 'COALESCE(p.id_receta, 0) > 0 AND COALESCE(r.costo_porcion, 0) > 0 THEN r.costo_porcion' : 'false THEN 0')
				// pponderado = 1 es el valor de relleno al crear el producto (Productos), no un costo
				. (isset($p['pponderado']) ? ' WHEN COALESCE(p.pponderado, 0) > 1 THEN p.pponderado' : '')
				. (isset($p['precio_ucompra']) ? ' WHEN COALESCE(p.precio_ucompra, 0) > 0 THEN p.precio_ucompra' : '') . ' ELSE NULL END';
			$fam = isset($cols['familia']['nombre_familia']) ? "COALESCE(f.nombre_familia, 'SIN FAMILIA')" : "'SIN FAMILIA'";
			$rows = $this->q($db, "SELECT $fam AS familia, p.id_producto, p.nombre_producto, sum(dv.cantidad) AS cantidad,
					COALESCE(sum(dv.total_bruto), 0) AS total, COALESCE(sum($neto), 0) AS neto, max($costo) AS costo_un
				FROM detalle_venta dv
				JOIN venta v ON v.id_venta = dv.id_venta
				JOIN producto p ON p.id_producto = dv.id_producto
				" . ($conReceta ? 'LEFT JOIN receta r ON r.id_receta = p.id_receta' : '') . "
				" . (isset($cols['familia']) ? 'LEFT JOIN familia f ON f.id_familia = p.id_familia' : '') . "
				WHERE v.id_caja $en AND $noAnulada AND NOT v.id_tdocumento $enNc
				GROUP BY 1, p.id_producto, p.nombre_producto
				ORDER BY 1, 5 DESC, 3")->result();
			$familias = array();
			$gVenta = 0; $gCosto = 0; $gNeto = 0; $sinCosto = 0;
			foreach ($rows as $r) {
				$cant = (float)$r->cantidad;
				$costoTot = $r->costo_un !== null ? round((float)$r->costo_un * $cant) : null;
				$neto = (int)round((float)$r->neto);
				if ($costoTot !== null) { $gNeto += $neto; $gCosto += $costoTot; } elseif ((int)$r->total !== 0) $sinCosto++;
				if (!isset($familias[$r->familia])) $familias[$r->familia] = array('nombre' => $r->familia, 'cantidad' => 0, 'total' => 0, 'productos' => array());
				$familias[$r->familia]['cantidad'] += $cant;
				$familias[$r->familia]['total'] += (int)$r->total;
				$familias[$r->familia]['productos'][] = array('nombre' => $r->nombre_producto, 'cantidad' => $cant, 'total' => (int)$r->total,
					'neto' => $neto, 'costo' => $costoTot, 'ganancia' => $costoTot !== null ? $neto - $costoTot : null);
				$gVenta += (int)$r->total;
			}
			usort($familias, function ($a, $b) { return $b['total'] <=> $a['total'] ?: strcmp($a['nombre'], $b['nombre']); });
			$det['familias'] = $familias;
			$det['ganancia'] = array('venta_productos' => $gVenta, 'neto_con_costo' => $gNeto, 'costo' => $gCosto,
				'ganancia' => $gNeto - $gCosto, 'productos_sin_costo' => $sinCosto);
		}

		if (isset($cols['detalle_caja']['ingreso'])) {
			$hora = isset($cols['detalle_caja']['fecha_movimiento']) ? "to_char(fecha_movimiento, 'DD/MM HH24:MI')" : "''";
			$texto = isset($cols['detalle_caja']['descripcion_corta']) ? "COALESCE(NULLIF(trim(observacion), ''), NULLIF(trim(descripcion_corta), ''), '(sin detalle)')" : "COALESCE(NULLIF(trim(observacion), ''), '(sin detalle)')";
			foreach ($this->q($db, "SELECT $hora AS hora, $texto AS texto, COALESCE(ingreso, 0) AS ingreso, COALESCE(egreso, 0) AS egreso
				FROM detalle_caja WHERE id_caja $en AND (COALESCE(ingreso, 0) <> 0 OR COALESCE(egreso, 0) <> 0)
				ORDER BY id_detalle_caja")->result() as $r) {
				$det['movimientos'][] = array('hora' => $r->hora, 'texto' => $r->texto, 'ingreso' => (int)$r->ingreso, 'egreso' => (int)$r->egreso);
			}
		}

		$td = isset($cols['tdocumento']['nombre_tdocumento']) ? "COALESCE(td.nombre_tdocumento, '')" : "''";
		foreach ($this->q($db, "SELECT $td AS documento, COALESCE(v.folio, 0) AS folio, to_char(v.fecha_transaccion, 'DD/MM HH24:MI') AS hora,
				v.mensaje_pedido AS texto, v.total
			FROM venta v " . (isset($cols['tdocumento']) ? 'LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento' : '') . "
			WHERE v.id_caja $en AND COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%' ORDER BY v.id_venta")->result() as $r) {
			// "ANULADA ($12000): motivo": el monto y el motivo salen del texto (la venta anulada queda en $0)
			$monto = preg_match('/^ANULADA \(\$(-?\d+)\)/', (string)$r->texto, $mm) ? (int)$mm[1] : (int)$r->total;
			$motivo = trim((string)preg_replace('/^ANULADA( \(\$-?\d+\))?:?\s*/', '', (string)$r->texto));
			$det['anuladas'][] = array('documento' => $r->documento, 'folio' => (int)$r->folio, 'hora' => (string)$r->hora, 'total' => $monto, 'motivo' => $motivo);
		}

		$dc = isset($cols['detalle_cotizacion']) ? $cols['detalle_cotizacion'] : array();
		if (isset($dc['id_caja'], $dc['esanulado'], $dc['eseliminado'])) {
			$cuando = isset($dc['hora_anulacion']) ? "COALESCE(dc.hora_anulacion, dc.fecha_movimiento)" : 'dc.fecha_movimiento';
			foreach ($this->q($db, "SELECT p.nombre_producto, dc.cantidad, COALESCE(dc.total_bruto, 0) AS total, (dc.esanulado IS TRUE) AS anulado,
					COALESCE(co.id_mesa, 0) AS mesa, to_char($cuando, 'DD/MM HH24:MI') AS hora,
					" . (isset($dc['motivo_anulacion']) ? "COALESCE(dc.motivo_anulacion, '')" : "''") . " AS motivo
				FROM detalle_cotizacion dc
				JOIN producto p ON p.id_producto = dc.id_producto
				LEFT JOIN cotizacion co ON co.id_cotizacion = dc.id_cotizacion
				WHERE dc.id_caja $en AND (dc.esanulado IS TRUE OR dc.eseliminado IS TRUE)
				ORDER BY $cuando, dc.id_detalle_cotizacion")->result() as $r) {
				$det['lineas_anuladas'][] = array('producto' => $r->nombre_producto, 'cantidad' => (float)$r->cantidad, 'total' => (int)$r->total,
					'tipo' => ($r->anulado === 't' || $r->anulado === true) ? 'Anulado' : 'Eliminado', 'mesa' => (int)$r->mesa,
					'hora' => (string)$r->hora, 'motivo' => (string)$r->motivo);
			}
		}

		// Propinas por garzón: mismas filas que el total de propinas del cierre (Mcaja::resumenCaja)
		$garzon = isset($cols['venta']['id_usuario_garzon']) ? 'NULLIF(v.id_usuario_garzon, 0)' : 'NULL';
		foreach ($this->q($db, "SELECT COALESCE(u.nombre_usuario, '(sin garzón)') AS nombre, sum(COALESCE(pv.propina, 0)) AS propina
			FROM pago_venta pv JOIN venta v ON v.id_venta = pv.id_venta
			LEFT JOIN usuario u ON u.id_usuario = $garzon
			WHERE v.id_caja $en GROUP BY 1 HAVING sum(COALESCE(pv.propina, 0)) <> 0 ORDER BY 2 DESC, 1")->result() as $r) {
			$det['propinas'][] = array('nombre' => $r->nombre, 'propina' => (int)$r->propina);
		}

		$co = isset($cols['cotizacion']) ? $cols['cotizacion'] : array();
		if (isset($co['id_venta'], $co['id_usuario'], $co['fecha_transaccion'], $co['id_mesa'])) {
			$directa = isset($co['venta_directa']) ? 'AND co.venta_directa IS NOT TRUE' : '';
			foreach ($this->q($db, "SELECT COALESCE(u.nombre_usuario, '(sin garzón)') AS nombre, count(DISTINCT co.id_cotizacion) AS mesas,
					COALESCE(sum(v.total), 0) AS ventas,
					avg(EXTRACT(EPOCH FROM (v.fecha_transaccion - co.fecha_transaccion))) FILTER (WHERE v.fecha_transaccion >= co.fecha_transaccion) AS segundos
				FROM venta v
				JOIN cotizacion co ON co.id_venta = v.id_venta
				LEFT JOIN usuario u ON u.id_usuario = co.id_usuario
				WHERE v.id_caja $en AND $noAnulada AND COALESCE(co.id_mesa, 0) > 0 $directa
				GROUP BY 1 ORDER BY 3 DESC, 1")->result() as $r) {
				$det['atencion'][] = array('nombre' => $r->nombre, 'mesas' => (int)$r->mesas, 'ventas' => (int)$r->ventas,
					'minutos' => $r->segundos !== null ? (int)round((float)$r->segundos / 60) : null);
			}
		}
		return $det;
	}

	/**
	 * Destino de impresión (cocina, barra...) de cada producto para la comanda web: el del producto y,
	 * si no tiene, el de su familia. Se omiten los destinos marcados sin impresión (o llamados "SIN IMPRESION").
	 * Incluye los datos de la impresora del destino (ip, puerto, ruta_windows).
	 * Devuelve [id_producto => ['id' => id_dimpresion, 'nombre' => nombre_dimpresion]].
	 */
	/**
	 * v1.30.0 (pedido del usuario): lo que sale en OTRA impresora además del destino normal del producto.
	 * - segundo:   id_producto => destino. El producto tiene "Imprimir también en otro destino" (producto.id_dimpresion2_web).
	 * - agregados: id_producto del maestro => [NOMBRE DEL AGREGADO EN MAYÚSCULAS => ['id_producto', 'destino']]. El agregado
	 *              tiene marcado "Imprimir en su propio destino" (agregados.usar_destino_impresion): sale en el destino
	 *              de su producto (ej. SALSA en BARRA) en vez de ir solo en la comanda del producto.
	 * Una sola pasada por la base para toda la comanda; sin las columnas (migración pendiente) no cambia nada.
	 */
	public function rutasComanda($idsProducto)
	{
		$res = array('segundo' => array(), 'agregados' => array());
		$ids = array_values(array_unique(array_filter(array_map('intval', (array)$idsProducto))));
		if (!$ids) return $res;
		$db = $this->conexion();
		$cols = $this->columnas($db, array('producto', 'familia', 'dimpresion', 'agregados'));
		if (!isset($cols['dimpresion'])) return $res;
		// 05-12-2026 (multisucursal): con la impresora y "Sale en" de la sucursal
		list($joinSuc, $ruta, $ip, $puerto, $sinImp) = $this->destinoSql($db, 'd');
		$destino = function ($r) {
			return array('id' => (int)$r->id_dimpresion, 'nombre' => (string)$r->nombre_dimpresion,
				'ip' => (string)$r->ip, 'puerto' => (string)$r->puerto, 'ruta_windows' => (string)$r->ruta_windows);
		};
		if (isset($cols['producto']['id_dimpresion2_web'])) {
			foreach ($this->q($db, "SELECT p.id_producto, d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows
				FROM producto p JOIN dimpresion d ON d.id_dimpresion = p.id_dimpresion2_web $joinSuc
				WHERE p.id_producto IN ? AND COALESCE(p.id_dimpresion2_web, 0) > 0 AND NOT $sinImp", array($ids))->result() as $r) {
				$res['segundo'][(int)$r->id_producto] = $destino($r);
			}
		}
		if (isset($cols['agregados']['usar_destino_impresion'], $cols['producto']['id_dimpresion'])) {
			$famDest = isset($cols['familia']['id_dimpresion']) ? 'NULLIF(f.id_dimpresion, 0)' : 'NULL';
			foreach ($this->q($db, "SELECT a.id_producto_maestro, pa.id_producto, pa.nombre_producto,
					d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows
				FROM agregados a
				JOIN producto pa ON pa.id_producto = a.id_producto
				LEFT JOIN familia f ON f.id_familia = pa.id_familia
				JOIN dimpresion d ON d.id_dimpresion = COALESCE(NULLIF(pa.id_dimpresion, 0), $famDest)
				$joinSuc
				WHERE a.id_producto_maestro IN ? AND a.usar_destino_impresion IS TRUE AND a.eliminado IS NOT TRUE AND NOT $sinImp",
				array($ids))->result() as $r) {
				$res['agregados'][(int)$r->id_producto_maestro][self::nombreAgregadoComanda($r->nombre_producto)] =
					array('id_producto' => (int)$r->id_producto, 'destino' => $destino($r));
			}
		}
		return $res;
	}

	/**
	 * Nombre del agregado tal como viene en la comanda, sin su mensaje ("PALTA » sin sal", "PALTA: sin sal" o
	 * "PALTA (sin sal)" => "PALTA"), en mayúsculas, para reconocerlo.
	 */
	public static function nombreAgregadoComanda($texto)
	{
		$t = preg_split('/\s*»\s*|:\s|\s\(/u', trim((string)$texto), 2);
		return mb_strtoupper(trim(ltrim($t[0], '+')), 'UTF-8');
	}

	/**
	 * v1.60.0: Configuraciones > "Comandas con letra dibujada" (migración 20261202120000). Solo cuenta con "Imprimir en
	 * modo texto": la comanda de imagen no cambia. Consulta corta (va en el camino de la impresión de la comanda).
	 */
	public function comandaDibujada()
	{
		$db = $this->conexion();
		$cols = $this->columnas($db, array('configuracion'));
		if (!isset($cols['configuracion']['comanda_dibujada_web'])) return false;
		$r = $this->q($db, 'SELECT (comanda_dibujada_web IS TRUE) AS ok FROM configuracion LIMIT 1')->row();
		return $r && ($r->ok === 't' || $r->ok === true);
	}

	public function destinosComanda($idsProducto)
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array)$idsProducto))));
		if (!$ids) return array();
		$db = $this->conexion();
		$cols = $this->columnas($db, array('producto', 'familia', 'dimpresion'));
		if (!isset($cols['dimpresion']) || !isset($cols['producto']['id_dimpresion'])) return array();
		$famDest = isset($cols['familia']['id_dimpresion']) ? 'NULLIF(f.id_dimpresion, 0)' : 'NULL';
		// v1.23.2: también la ruta de Windows "SIN IMPRESION". 05-12-2026: con la impresora y "Sale en" de la sucursal
		list($joinSuc, $ruta, $ip, $puerto, $sinImp) = $this->destinoSql($db, 'd');
		$rows = $this->q($db, "SELECT p.id_producto, d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows
			FROM producto p
			LEFT JOIN familia f ON f.id_familia = p.id_familia
			JOIN dimpresion d ON d.id_dimpresion = COALESCE(NULLIF(p.id_dimpresion, 0), $famDest)
			$joinSuc
			WHERE p.id_producto IN ?
				AND NOT $sinImp", array($ids))->result();
		$res = array();
		foreach ($rows as $r) {
			$res[(int)$r->id_producto] = array('id' => (int)$r->id_dimpresion, 'nombre' => (string)$r->nombre_dimpresion,
				'ip' => (string)$r->ip, 'puerto' => (string)$r->puerto, 'ruta_windows' => (string)$r->ruta_windows);
		}
		return $res;
	}

	/**
	 * v1.23.2: SQL que dice si un destino de impresión NO imprime: la casilla "sin impresión", o el nombre o la ruta de
	 * Windows que empiezan con "SIN IMPRES" (ej. un destino "SIN IMPRESION" para lo que no debe salir en papel).
	 */
	private function sqlSinImpresion($db, $d = 'd')
	{
		$cols = $this->columnas($db, array('dimpresion'));
		$flag = isset($cols['dimpresion']['sin_impresion']) ? "COALESCE($d.sin_impresion, false)" : 'false';
		return "($flag OR upper(trim(COALESCE($d.nombre_dimpresion, ''))) LIKE 'SIN IMPRES%'"
			. " OR upper(trim(COALESCE($d.ruta_windows, ''))) LIKE 'SIN IMPRES%')";
	}

	/**
	 * 04-12-2026: "sin impresión" de la IMPRESORA DE LA CAJA (boleta, comprobante, precuenta, gaveta, cierre, anulación).
	 * "Sale en: Monitor" (Configuraciones > Comandas a cocina) marca el destino con sin_impresion + kds_activo_web para que
	 * sus comandas vayan al monitor y no al papel; eso no debe apagar los documentos de la caja. Aquí cuenta solo
	 * "Ninguno" (sin_impresion sin monitor) y el nombre o la ruta "SIN IMPRESION", como antes. Las comandas siguen con
	 * sqlSinImpresion.
	 */
	private function sqlSinImpresionCaja($db, $d = 'd')
	{
		$cols = $this->columnas($db, array('dimpresion'));
		if (!isset($cols['dimpresion']['sin_impresion'])) return $this->sqlSinImpresion($db, $d);
		$monitor = isset($cols['dimpresion']['kds_activo_web']) ? " AND $d.kds_activo_web IS NOT TRUE" : '';
		return "((COALESCE($d.sin_impresion, false)$monitor) OR upper(trim(COALESCE($d.nombre_dimpresion, ''))) LIKE 'SIN IMPRES%'"
			. " OR upper(trim(COALESCE($d.ruta_windows, ''))) LIKE 'SIN IMPRES%')";
	}

	/**
	 * 05-12-2026 (multisucursal): sucursal cuyas impresoras se usan. La de trabajo (caja abierta; en la app, la del garzón)
	 * o la que fija quien imprime para otra caja (el tótem: la de su caja, usarSucursalImpresion).
	 */
	private $sucursalImpresion = null;
	public function usarSucursalImpresion($idSucursal)
	{
		$this->sucursalImpresion = $idSucursal === null ? null : (int)$idSucursal;
	}

	/** 05-12-2026 (multisucursal): sucursal de la caja con que se hizo una venta (Control de cajas); 0 si no se sabe. */
	public function sucursalDeVenta($idVenta)
	{
		$db = $this->conexion();
		$this->load->helper('sucursal_empresa');
		$r = $this->q($db, 'SELECT COALESCE(' . sucursal_de_id_caja_sql($db, 'v.id_caja') . ', 0) AS s FROM venta v WHERE v.id_venta = ?', array((int)$idVenta))->row();
		return $r ? (int)$r->s : 0;
	}

	public function sucursalImpresion($db = null)
	{
		if ($this->sucursalImpresion !== null) return $this->sucursalImpresion;
		$db = $db ?: $this->conexion();
		$this->load->helper('sucursal_empresa');
		return sucursal_trabajo($db);
	}

	/**
	 * 05-12-2026 (multisucursal): un destino de impresión ($d = alias de dimpresion) con lo propio de la sucursal
	 * (dimpresion_sucursal_web: ruta, IP, puerto y "Sale en"). Devuelve [join, ruta, ip, puerto, no imprime papel].
	 * Con una sola sucursal, sin la tabla o sin sucursal conocida: el destino como está (como antes).
	 */
	private function destinoSql($db, $d = 'd')
	{
		$this->load->helper('sucursal_empresa');
		$base = array('', "$d.ruta_windows", "$d.ip", "$d.puerto", $this->sqlSinImpresion($db, $d));
		if (!suc_columna($db, 'dimpresion_sucursal_web', 'sale_en') || !es_multisucursal($db)) return $base;
		$s = $this->sucursalImpresion($db);
		if ($s <= 0) return $base;
		return array(
			"LEFT JOIN dimpresion_sucursal_web dsw ON dsw.id_dimpresion = $d.id_dimpresion AND dsw.id_sucursal_intranet = " . (int)$s,
			"COALESCE(NULLIF(trim(dsw.ruta_windows), ''), $d.ruta_windows)",
			"COALESCE(NULLIF(trim(dsw.ip), ''), $d.ip)",
			"COALESCE(NULLIF(dsw.puerto, 0)::text, $d.puerto::text)",   // dimpresion.puerto puede ser texto en algunas bases
			"(CASE WHEN dsw.sale_en IN ('papel', 'ambos') THEN false WHEN dsw.sale_en IN ('monitor', 'ninguno') THEN true ELSE " . $base[4] . ' END)',
		);
	}

	/** v1.23.2: el destino como lo usan la Caja y el agente, con la marca sin_impresion. */
	private function filaDestino($r)
	{
		return array('id' => (int)$r->id_dimpresion, 'nombre' => (string)$r->nombre_dimpresion,
			'ip' => (string)$r->ip, 'puerto' => (string)$r->puerto, 'ruta_windows' => (string)$r->ruta_windows,
			'sin_impresion' => $r->sin_impresion === true || $r->sin_impresion === 't');
	}

	/** v1.30.3: aviso del tope de descuento (0 = no se permite). */
	public static function textoTopeDescuento($por)
	{
		return $por <= 0 ? 'No se permiten descuentos (Configuraciones > Descuento máximo está en 0)' : 'El descuento máximo permitido es ' . $por . '%';
	}

	/** Opciones de Configuraciones que usa la Caja (ver configuracion()). */
	public function opciones()
	{
		return $this->configuracion($this->conexion());
	}

	/**
	 * Impresora del cierre de caja: la elegida en Configuraciones > Impresora para cierre de caja (nombre del destino de
	 * impresión); si no hay o no existe, la de la caja.
	 */
	public function destinoCierre()
	{
		return $this->destinoCaja();   // v1.25.2: es la misma impresora de la caja
	}

	/** v1.21.0: destino de impresión por su nombre (sin distinguir mayúsculas); null si no hay o no existe. */
	public function destinoPorNombre($nombre)
	{
		$nombre = trim((string)$nombre);
		if ($nombre === '') return null;
		$db = $this->conexion();
		// 04-12-2026: es la impresora de la caja (impresora_cierre / Probar gaveta): "Monitor" no la apaga
		list($joinSuc, $ruta, $ip, $puerto) = $this->destinoSql($db, 'd');   // 05-12-2026: la impresora de la sucursal
		$r = $this->q($db, "SELECT d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows, " . $this->sqlSinImpresionCaja($db, 'd') . " AS sin_impresion
			FROM dimpresion d $joinSuc WHERE upper(trim(d.nombre_dimpresion)) = upper(?) ORDER BY d.id_dimpresion LIMIT 1", array($nombre))->row();
		return $r ? $this->filaDestino($r) : null;
	}

	/**
	 * Impresora de boletas/facturas: la de la caja; si en Configuraciones > Impresión de documentos hay una
	 * "Ruta impresora" (ej. //127.0.0.1/pos80), se imprime en esa impresora compartida de Windows.
	 */
	public function destinoDocumentos()
	{
		$d = $this->destinoCaja();
		$ruta = $this->opciones()['ruta_documentos'];
		// Solo si algún agente de impresión tiene esa impresora: si no (ej. //127.0.0.1/caja cuando la impresora se llama
		// pos80), el trabajo quedaba pendiente para siempre y la boleta no salía. Entonces va a la impresora de la caja.
		if ($ruta !== '' && (strpos($ruta, '//') === 0 || strpos($ruta, '\\') === 0) && $this->agenteTieneImpresora($ruta)) {
			return array('id' => $d ? $d['id'] : 0, 'nombre' => $d ? $d['nombre'] : 'DOCUMENTOS', 'ip' => '', 'puerto' => '', 'ruta_windows' => $ruta,
				'sin_impresion' => stripos(trim($ruta), 'SIN IMPRES') === 0);
		}
		return $d;
	}

	/** ¿Algún agente de impresión activo informó una impresora con el nombre de esa ruta (//equipo/nombre)? */
	private function agenteTieneImpresora($ruta)
	{
		$partes = preg_split('#[\\\\/]+#', rtrim(trim((string)$ruta), '\\/'));
		$nombre = mb_strtolower(trim((string)end($partes)));
		if ($nombre === '') return false;
		$db = $this->conexion();
		$c = $this->columnas($db, array('agente_impresion'));
		if (!isset($c['agente_impresion']['impresoras'])) return false;
		foreach ($this->q($db, 'SELECT impresoras FROM agente_impresion WHERE activo')->result() as $a) {
			$lista = json_decode((string)$a->impresoras, true);
			if (!is_array($lista)) continue;
			foreach ($lista as $imp) {
				if (mb_strtolower(trim((string)$imp)) === $nombre) return true;
			}
		}
		return false;
	}

	/** Abrir la gaveta: con "Requerir administrador para: Apertura de gaveta" pide la clave de un administrador. */
	public function autorizarGaveta($idUsuario, $idRol, $aut)
	{
		$db = $this->conexion();
		if ($this->configuracion($db)['admin_gaveta']) $this->exigirAutorizacion($db, 'abrir la gaveta', $idUsuario, $idRol, $aut);
	}

	/** Anular una venta en espera: pide la clave de administrador si Configuraciones lo exige para anular (igual que anular una venta). */
	public function autorizarAnulacionEspera($idUsuario, $idRol, $aut)
	{
		$db = $this->conexion();
		$this->claveAnulacion($db, 'admin_anular_espera', 'anular una venta en espera', $idUsuario, $idRol, $aut);
	}

	/**
	 * Impresora de la caja (boletas, comprobantes, cierre y gaveta). v1.25.2: la elegida en Configuraciones > Impresora de
	 * la caja (nombre del destino de impresión). Solo si no hay ninguna elegida (o ya no existe), la que dejó el POS de
	 * escritorio (configuracion.id_dimpresion_caja). Antes la gaveta y los comprobantes iban siempre a esta última, que la
	 * web no deja elegir (en la base local es 0: no salían).
	 */
	public function destinoCaja()
	{
		// 05-12-2026 (multisucursal): la impresora de la caja elegida para la sucursal (Configuraciones > Sucursales)
		$porSucursal = $this->destinoCajaSucursal();
		if ($porSucursal) return $porSucursal;
		$d = $this->destinoPorNombre($this->opciones()['impresora_cierre']);
		return $d ?: $this->destinoCajaPos();
	}

	/** 05-12-2026 (multisucursal): impresora de la caja de la sucursal de trabajo (sucursal_config_web); null = la general. */
	private function destinoCajaSucursal()
	{
		$db = $this->conexion();
		$this->load->helper('sucursal_empresa');
		if (!es_multisucursal($db)) return null;
		$cfg = sucursal_config($db, $this->sucursalImpresion($db));
		if ($cfg['id_dimpresion_caja'] <= 0) return null;
		list($join, $ruta, $ip, $puerto) = $this->destinoSql($db, 'd');
		$r = $this->q($db, "SELECT d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows, "
			. $this->sqlSinImpresionCaja($db, 'd') . " AS sin_impresion FROM dimpresion d $join WHERE d.id_dimpresion = ?", array($cfg['id_dimpresion_caja']))->row();
		return $r ? $this->filaDestino($r) : null;
	}

	/** Impresora de la caja que deja el POS de escritorio (configuracion.id_dimpresion_caja); null si no hay. */
	private function destinoCajaPos()
	{
		$db = $this->conexion();
		$c = $this->columnas($db, array('configuracion', 'dimpresion'));
		if (!isset($c['configuracion']['id_dimpresion_caja']) || !isset($c['dimpresion'])) return null;
		list($joinSuc, $ruta, $ip, $puerto) = $this->destinoSql($db, 'd');   // 05-12-2026: la impresora de la sucursal
		$r = $this->q($db, "SELECT d.id_dimpresion, d.nombre_dimpresion, $ip AS ip, $puerto AS puerto, $ruta AS ruta_windows, " . $this->sqlSinImpresionCaja($db, 'd') . " AS sin_impresion
			FROM configuracion c JOIN dimpresion d ON d.id_dimpresion = c.id_dimpresion_caja $joinSuc LIMIT 1")->row();
		return $r ? $this->filaDestino($r) : null;
	}

	/** Cabecera, detalle y pagos para imprimir un documento. */
	public function documento($idVenta)
	{
		$db = $this->conexion();
		$v = $this->q($db, "SELECT v.*, to_char(v.fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS fecha_texto,
				td.nombre_tdocumento, COALESCE(td.cod_sii, 0) AS cod_sii,
				c.nombre_cliente, c.rut, c.dv, c.giro, c.direccion, cc.nombre_comuna AS comuna, u.nombre_usuario
			FROM venta v
			LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente
			LEFT JOIN comuna cc ON cc.id_comuna = c.id_comuna
			LEFT JOIN usuario u ON u.id_usuario = v.id_usuario
			WHERE v.id_venta = ?", array((int)$idVenta))->row();
		if (!$v) return null;

		$detalle = $this->q($db, "SELECT COALESCE(p.nombre_producto, 'Producto ' || dv.id_producto)
					|| COALESCE(' + ' || pa.nombre_producto, '') AS nombre,
				dv.cantidad, dv.bruto_un, dv.subtotal, (COALESCE(dv.poriva, 1) = 0) AS exento, COALESCE(dv.porila, 0) AS porila,
				" . (isset($this->columnas($db, array('detalle_venta'))['detalle_venta']['es_detalle_menu']) ? '(dv.es_detalle_menu IS TRUE)' : 'false')
					// v1.42.0: los agregados de un producto con varios salen igual: "+ PALTA" debajo del producto
					. (isset($this->columnas($db, array('detalle_venta'))['detalle_venta']['es_agregado_web']) ? ' OR (dv.es_agregado_web IS TRUE)' : '')
					// v1.45.0: los productos de una promo (normal o de sushi), con sus propias marcas
					. (isset($this->columnas($db, array('detalle_venta'))['detalle_venta']['es_detalle_promo_web'])
						? ' OR (dv.es_detalle_promo_web IS TRUE) OR (dv.es_detalle_promo_sushi_web IS TRUE)' : '') . " AS del_menu
			FROM detalle_venta dv
			LEFT JOIN producto p ON p.id_producto = dv.id_producto
			LEFT JOIN producto pa ON pa.id_producto = dv.id_agregado AND dv.id_agregado > 0
			WHERE dv.id_venta = ? ORDER BY dv.id_detalle_venta", array((int)$idVenta))->result();
		// v1.24.0: producto elegido de un menú (sale debajo del menú, con "+"; sin precio si no tiene costo adicional)
		foreach ($detalle as $dd) $dd->del_menu = $dd->del_menu === true || $dd->del_menu === 't';
		$pagos = $this->q($db, "SELECT pv.id_fpago, f.nombre_fpago, pv.monto_pagado, pv.vuelto, pv.paga_con
			FROM pago_venta pv JOIN fpago f ON f.id_fpago = pv.id_fpago
			WHERE pv.id_venta = ? ORDER BY pv.id_pventa", array((int)$idVenta))->result();
		$empresa = $this->q($db, "SELECT * FROM empresa ORDER BY id_empresa LIMIT 1")->row();

		// Venta sin cliente elegido (cliente público / 66.666.666-6): no se imprimen sus datos
		$config = $this->configuracion($db);
		$v->imprimir_numero_atencion_web = !empty($config['imprimir_numero_atencion']);
		// Copia cedible: factura electrónica emitida y vendida con crédito de confianza
		$conCredito = false;
		foreach ($pagos as $pg) {
			if ($this->esCredito($config, $pg->id_fpago, $pg->nombre_fpago)) $conCredito = true;
		}
		if ((int)$v->id_cliente === (int)$config['id_cliente_publico'] || (int)$v->rut === 66666666) {
			$v->nombre_cliente = $v->rut = $v->dv = $v->giro = $v->direccion = $v->comuna = '';
		}
		// Factura con giro / dirección elegidos al cobrar: se imprime con esos datos y quién la solicitó
		$v->solicitante = '';
		$v->motivo_factura = '';
		$rec = $this->hayReceptor($db) ? $this->q($db, 'SELECT * FROM venta_receptor WHERE id_venta = ?', array((int)$idVenta))->row() : null;
		if ($rec && $v->rut) {
			if (trim((string)$rec->razon_social) !== '') $v->nombre_cliente = $rec->razon_social;
			$v->giro = $rec->giro;
			$v->direccion = $rec->direccion;
			$v->comuna = $rec->comuna;
			if ((int)$rec->rut_solicita) {
				$v->solicitante = trim(number_format((float)$rec->rut_solicita, 0, ',', '.') . '-' . $rec->dv_solicita . ' ' . (string)$rec->nombre_solicita);
			}
			if (isset($rec->motivo)) $v->motivo_factura = trim((string)$rec->motivo);
		}
		if ($empresa) {
			$r = $this->q($db, 'SELECT nombre_comuna FROM comuna WHERE id_comuna = ?', array((int)$empresa->id_comuna))->row();
			$empresa->comuna = $r ? $r->nombre_comuna : '';
			// Configuraciones > Datos de la Empresa: la dirección, comuna y teléfono de la sucursal de la caja que vendió
			$this->load->helper('sucursal_empresa');
			$empresa = empresa_con_sucursal($empresa, sucursal_de_caja($db, isset($v->id_caja) ? (int)$v->id_caja : 0));
		}

		// La NC se guarda en negativo; impresa se muestra en positivo con su documento de referencia
		$esNc = in_array((int)$v->id_tdocumento, $this->idsNotaCredito($db), true);
		$referencia = '';
		if ($esNc) {
			foreach (array('subtotal', 'descuento', 'neto', 'iva', 'total', 'monto_exento') as $c) $v->$c = abs((float)$v->$c);
			foreach ($detalle as $d) {
				$d->cantidad = abs((float)$d->cantidad);
				$d->subtotal = abs((float)$d->subtotal);
			}
			foreach ($pagos as $pg) {
				foreach (array('monto_pagado', 'paga_con', 'vuelto') as $c) $pg->$c = abs((float)$pg->$c);
			}
			$r = $this->q($db, 'SELECT nombre_tdocumento, COALESCE(cod_sii, 0) AS cod_sii FROM tdocumento WHERE id_tdocumento = ?', array((int)$v->id_tdocumento_referencia))->row();
			$referencia = ($r ? $r->nombre_tdocumento : 'Documento') . ' N° ' . (int)$v->folio_referencia
				. ($v->fecha_referencia ? ' del ' . date('d/m/Y', strtotime($v->fecha_referencia)) : '');
		}

		// Montos a imprimir: la factura (y su NC) va en neto por línea, como se calculó (montos()); boletas e
		// internos con los precios brutos que vio el cliente. Lo exento va aparte, antes del total.
		$docBase = $esNc ? $r : $v;
		$enNeto = $docBase && (in_array((int)$docBase->cod_sii, array(33, 34, 46, 52, 56)) || stripos((string)$docBase->nombre_tdocumento, 'FACTURA') !== false);
		$factor = 1 + (isset($v->por_iva) && (float)$v->por_iva > 0 ? (float)$v->por_iva : $config['por_iva']) / 100;
		$v->monto_exento = abs((float)(isset($v->monto_exento) ? $v->monto_exento : 0));
		$sumaLineas = 0;
		foreach ($detalle as $d) {
			$d->exento = $d->exento === 't' || $d->exento === true;
			$neto = $enNeto && !$d->exento;
			$d->precio_mostrar = $neto ? $d->bruto_un / ($factor + max(0, (float)$d->porila) / 100) : (float)$d->bruto_un;
			$d->monto_mostrar = $neto ? (int)round($d->subtotal / ($factor + max(0, (float)$d->porila) / 100)) : (int)round($d->subtotal);
			$sumaLineas += $d->monto_mostrar;
		}
		$v->en_neto = $enNeto;
		$v->subtotal_mostrar = $enNeto ? $sumaLineas : (float)$v->subtotal;
		$v->descuento_mostrar = $enNeto ? max(0, $sumaLineas - ((float)$v->neto + $v->monto_exento)) : (float)$v->descuento;

		return array(
			'venta' => $v,
			'detalle' => $detalle,
			'pagos' => $pagos,
			'empresa' => $empresa,
			'nc' => $esNc,
			'referencia' => $referencia,
			'anulada' => strpos((string)$v->mensaje_pedido, 'ANULADA') === 0,
			'electronico' => in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS),
			// Emitido ante el SII (folio de Cloud Apps); si no, el documento está pendiente de envío
			'emitido' => (int)$v->folio_dte > 0,
			'ted' => isset($v->ted_dte) ? (string)$v->ted_dte : '',
			'sii' => in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS) ? $this->leyendaSii($db, (int)$v->cod_sii) : null,
			// Copia cedible: solo FACTURAS electrónicas (33 afecta, 34 exenta) vendidas con crédito de confianza; boletas no
			'cedible' => $config['copia_cedible'] && $conCredito && !$esNc && (int)$v->folio_dte > 0
				&& in_array((int)$v->cod_sii, array(33, 34), true),
		);
	}

	/**
	 * Datos que el SII exige en la representación impresa de un DTE: oficina del SII bajo el
	 * recuadro, resolución de autorización bajo el timbre y dónde verificar el documento
	 * (las boletas se verifican en el sitio del emisor; facturas y notas en www.sii.cl).
	 */
	private function leyendaSii($db, $codSii)
	{
		$c = $this->q($db, 'SELECT c.resolucion_sii, c.anio_resolucion_sii, co.nombre_comuna
			FROM configuracion c LEFT JOIN comuna co ON co.id_comuna = c.id_comuna_sii LIMIT 1')->row();
		$this->config->load('caja', true);
		$esBoleta = in_array($codSii, array(39, 41), true);
		return array(
			'oficina' => $c && $c->nombre_comuna ? 'S.I.I. - ' . mb_strtoupper($c->nombre_comuna) : '',
			'resolucion' => $c && (int)$c->resolucion_sii > 0
				? 'Resolución ' . (int)$c->resolucion_sii . ' de ' . (int)$c->anio_resolucion_sii : '',
			'verificacion' => $esBoleta ? (string)$this->config->item('caja_url_verificacion_boleta', 'caja') : 'www.sii.cl',
			'publicidad' => (array)$this->config->item('caja_ticket_publicidad', 'caja'),
		);
	}

	// ====================== Escritura ======================

	/**
	 * $idControlCaja: la caja de Herramientas > Control de cajas que eligió el cajero: obligatoria, vigente y no abierta por
	 * otro usuario. 04-12-2026 (pedido de Carlos): se exige siempre que la base tenga Control de cajas (antes, sin ninguna
	 * caja vigente se abría "como antes", sin caja ni sucursal, y la empresa y sucursal elegidas se perdían). Así toda caja
	 * queda con su sucursal (la de la caja de control): número de atención, monitor de cocina. Sin la migración, como antes.
	 */
	/**
	 * v1.65.1 (pedido del usuario): en desarrollo o en modo local (CI_ENV=development o RESTO_CONEXION=2, el computador de
	 * pruebas) se puede abrir la Caja sin elegir una caja de Control de cajas. En el servidor (production) se sigue exigiendo.
	 */
	public static function abrirSinCajaLocal()
	{
		return ENVIRONMENT === 'development' || (defined('RESTO_MODO_LOCAL') && RESTO_MODO_LOCAL);
	}

	public function abrirCaja($idUsuario, $fondo, $idControlCaja = 0)
	{
		$db = $this->conexion();
		$idControlCaja = (int)$idControlCaja;
		$this->load->helper('sucursal_empresa');
		$sucAbrir = $idControlCaja > 0 ? sucursal_control_caja($db, $idControlCaja) : 0;   // v1.72.2: una caja por sucursal
		$msgYaAbierta = $sucAbrir > 0 && es_multisucursal($db) && puede_elegir_sucursal($db)
			? 'Ya tienes una caja abierta en ' . nombre_sucursal_base($db, $sucAbrir) . '. Cámbiate a esa sucursal en el menú para usarla.'
			: 'Ya tienes una caja abierta';
		if ($this->cajaQueImpideAbrir($db, $idUsuario, $sucAbrir)) throw new Exception($msgYaAbierta, 409);
		$this->load->model('Mcontrolcaja');
		// 12-11-2026: la caja se elige después de la empresa y la sucursal (de cualquier sucursal). Si hay cajas vigentes
		// de la intranet, hay que elegir una; sin cajas se abre como antes.
		$elegible = null;
		if ($this->Mcontrolcaja->disponible() && !($idControlCaja <= 0 && self::abrirSinCajaLocal())) {
			if ($idControlCaja <= 0) {
				throw new Exception($this->Mcontrolcaja->hayCajasVigentes()
					? 'Elige la empresa, la sucursal y la caja que vas a abrir'
					: 'No hay cajas de DataRestoWeb autorizadas en la intranet. Créalas en la intranet y luego, en Herramientas > Control de cajas, usa "Actualizar desde la intranet".', 400);
			}
			$elegible = current($this->Mcontrolcaja->paraAbrir($idUsuario, null, $idControlCaja)) ?: null;
			if (!$elegible) throw new Exception('La caja elegida ya no está vigente. Actualiza la página y elige otra.', 400);
			// 05-12-2026 (multisucursal, decisión 4): con sucursales asignadas en DataRestoWeb, solo cajas de esas sucursales
			$this->load->helper('sucursal_empresa');
			$sucCaja = sucursal_control_caja($db, $idControlCaja);
			if ($sucCaja > 0 && !usuario_en_sucursal($db, $sucCaja)) {
				throw new Exception('Esa caja es de una sucursal que no tienes asignada (Configuraciones > Sucursales > Usuarios)', 403);
			}
		}
		if ($elegible === null) $idControlCaja = 0;
		$cols = $this->columnas($db, array('caja'));
		$ahora = date('Y-m-d H:i:s');
		$r = $this->q($db, 'SELECT min(id_turno) AS id FROM turno')->row();
		$db->trans_begin();
		try {
			// 14-11-2026 (QA): un doble clic abría dos cajas del mismo usuario (la revisión de arriba iba fuera de la
			// transacción). Candado por usuario hasta terminar: el segundo envío espera al primero y aquí ya la ve abierta.
			$this->q($db, 'SELECT pg_advisory_xact_lock(?, ?)', array(self::LOCK_ABRIR_CAJA, (int)$idUsuario));
			if ($this->cajaQueImpideAbrir($db, $idUsuario, $sucAbrir)) throw new Exception($msgYaAbierta, 409);
			if (!$idControlCaja) {
				$id = $this->insertarCaja($db, $cols, $idUsuario, $fondo, $ahora, $r, 0);
				$db->trans_commit();
				return $id;
			}
			// La caja elegida se bloquea mientras se abre: dos cajeros no abren la misma a la vez
			$this->q($db, 'SELECT 1 FROM control_caja WHERE id_control_caja = ? FOR UPDATE', array($idControlCaja));
			// v1.72.2: también si la tiene abierta el mismo usuario (ahora puede tener una caja por sucursal)
			$otro = $this->q($db, "SELECT CASE WHEN c.id_usuario = ? THEN 'ti (caja N° ' || c.id_caja || ')' ELSE COALESCE(u.nombre_usuario, 'otro usuario') END AS usuario
				FROM caja c LEFT JOIN usuario u ON u.id_usuario = c.id_usuario
				WHERE c.id_control_caja = ? AND c.cerrada IS NOT TRUE LIMIT 1", array((int)$idUsuario, $idControlCaja))->row();
			if ($otro) throw new Exception('La ' . $elegible['nombre'] . ' ya está abierta por ' . $otro->usuario . '. Elige otra caja.', 409);
			$id = $this->insertarCaja($db, $cols, $idUsuario, $fondo, $ahora, $r, $idControlCaja);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		$this->cajaControl = false;
		return $id;
	}

	private function insertarCaja($db, $cols, $idUsuario, $fondo, $ahora, $r, $idControlCaja)
	{
		return $this->insertar($db, $cols, 'caja', ($idControlCaja > 0 ? array('id_control_caja' => (int)$idControlCaja) : array()) + array(
			'fecha' => date('Y-m-d') . ' 00:00:00',
			'id_usuario' => (int)$idUsuario,
			'ingresos' => 0,
			'egresos' => 0,
			'cerrada' => false,
			'fondo_fijo' => (int)$fondo,
			'fondo_fijo_anterior' => (int)$fondo,
			'fecha_movimiento' => $ahora,
			'id_turno' => $r && $r->id ? (int)$r->id : 0,
			'nombre_computador' => self::COMPUTADOR,
		), 'id_caja');
	}

	/** Dueño y estado de una caja (para que un cajero solo vea sus cajas). null si no existe. */
	public function duenoCaja($idCaja)
	{
		$db = $this->conexion();
		$this->load->helper('sucursal_empresa');
		$r = $this->q($db, 'SELECT c.id_usuario, (c.cerrada IS TRUE) AS cerrada, COALESCE(' . sucursal_caja_sql($db, 'c') . ', 0) AS id_sucursal FROM caja c WHERE c.id_caja = ?', array((int)$idCaja))->row();
		if (!$r) return null;
		$r->cerrada = $r->cerrada === 't' || $r->cerrada === true;
		return $r;
	}

	/** Caja en que se hizo una venta, o null si la venta no existe. */
	/**
	 * v1.24.18: ¿se abre la gaveta con esta venta? (pedido del usuario: no se abría al pagar en efectivo).
	 * Con "Abrir gaveta solo por pago en efectivo" (configuracion.abrir_gaveta_solo_por_pago_efectivo, la del POS de
	 * escritorio; sin la columna o vacía = activa) solo si la venta tiene un pago en efectivo; apagada, con cualquier cobro.
	 * Solo para una venta de ESTA caja y recién hecha (3 minutos): no sirve para abrir la gaveta sin venta y sin la clave
	 * de administrador (para eso está el botón "Abrir gaveta").
	 */
	public function gavetaConVenta($idCaja, $idVenta)
	{
		$db = $this->conexion();
		$v = $this->q($db, 'SELECT COALESCE(id_caja, 0) AS id_caja, fecha_transaccion FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
		if (!$v || (int)$v->id_caja !== (int)$idCaja) throw new Exception('La venta no es de esta caja', 403);
		$t = strtotime((string)$v->fecha_transaccion);
		if ($t === false || abs(time() - $t) > 180) return false;
		$soloEfectivo = true;
		if (isset($this->columnas($db, array('configuracion'))['configuracion']['abrir_gaveta_solo_por_pago_efectivo'])) {
			$f = $this->q($db, 'SELECT (abrir_gaveta_solo_por_pago_efectivo IS NOT FALSE) AS s FROM configuracion LIMIT 1')->row();
			$soloEfectivo = !$f || $f->s === 't' || $f->s === true;
		}
		if (!$soloEfectivo) return true;
		$config = $this->configuracion($db);
		foreach ($this->q($db, 'SELECT pv.id_fpago, COALESCE(f.nombre_fpago, \'\') AS nombre_fpago FROM pago_venta pv
				LEFT JOIN fpago f ON f.id_fpago = pv.id_fpago WHERE pv.id_venta = ?', array((int)$idVenta))->result() as $p) {
			if ($this->esEfectivo($config, $p->id_fpago, $p->nombre_fpago)) return true;
		}
		return false;
	}

	public function cajaDeVenta($idVenta)
	{
		$r = $this->q($this->conexion(), 'SELECT COALESCE(id_caja, 0) AS id_caja FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
		return $r ? (int)$r->id_caja : null;
	}

	public function registrarMovimiento($caja, $tipo, $monto, $observacion, $ocultarDisponible = false)
	{
		$db = $this->conexion();
		$monto = (int)$monto;
		// v1.109.3: el motivo viene de un cuadro de varias líneas: los saltos de línea quedan como espacios
		$observacion = trim(preg_replace('/\s+/u', ' ', (string)$observacion));
		if ($monto <= 0) throw new Exception('El monto debe ser mayor a cero', 400);
		if ($observacion === '') throw new Exception('Indica el motivo del movimiento', 400);
		$esIngreso = $tipo === 'ingreso';

		$cols = $this->columnas($db, array('detalle_caja', 'caja'));
		$db->trans_begin();
		try {
			// v1.64.0: ingresos y retiros bloquean la caja y revisan que siga abierta (como la venta): uno que llegaba justo
			// después del cierre quedaba en una caja ya rendida, fuera del cuadre
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c || $c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada', 409);
			if (!$esIngreso) {
				// Un retiro no puede sacar más efectivo del que hay en la caja (fondo + ventas en efectivo + ingresos
				// - retiros - propinas pagadas). La caja ya quedó bloqueada arriba para que dos retiros a la vez no lo pasen.
				$res = $this->resumenCaja($caja);
				$disponible = (int)$res['efectivo_esperado'];
				// Configuraciones > Permitir retiro fondo fijo: si está desmarcado, el fondo inicial no se puede retirar
				$sinFondo = !$this->configuracion($db)['retiro_fondo'];
				if ($sinFondo) $disponible -= (int)$res['fondo'];
				if ($monto > $disponible && $ocultarDisponible) {
					// Cierre ciego: sin gerencia no se dice cuánto hay (con eso se sabía el efectivo esperado)
					throw new Exception('El retiro es mayor que el efectivo disponible en la caja', 400);
				}
				if ($monto > $disponible) {
					$f = '$' . number_format(max(0, $disponible), 0, ',', '.');
					throw new Exception($disponible > 0
						? 'Solo hay ' . $f . ' en efectivo ' . ($sinFondo ? 'para retirar (el fondo fijo no se puede retirar)' : 'en la caja') . ': el retiro no puede ser mayor'
						: ($sinFondo ? 'Solo queda el fondo fijo en la caja y no se puede retirar (Configuraciones > Permitir retiro fondo fijo)' : 'No hay efectivo en la caja para hacer un retiro'), 400);
				}
			}
			$this->insertar($db, $cols, 'detalle_caja', array(
				'id_caja' => (int)$caja->id_caja,
				'ingreso' => $esIngreso ? $monto : 0,
				'egreso' => $esIngreso ? 0 : $monto,
				'observacion' => mb_substr($observacion, 0, 100),
				'descripcion_corta' => mb_substr($observacion, 0, 50),
				'id_ccosto' => 0,
				'fecha_movimiento' => date('Y-m-d H:i:s'),
				'vigente' => true,
			), null);
			$this->q($db, 'UPDATE caja SET ingresos = (SELECT COALESCE(sum(ingreso), 0) FROM detalle_caja WHERE id_caja = ?),
				egresos = (SELECT COALESCE(sum(egreso), 0) FROM detalle_caja WHERE id_caja = ?) WHERE id_caja = ?',
				array((int)$caja->id_caja, (int)$caja->id_caja, (int)$caja->id_caja));
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
	}

	/**
	 * Registra una venta. Los precios se recalculan desde la lista de precios
	 * (no se confía en los del navegador).
	 *
	 * $p = {id_tdocumento, id_cliente, id_lprecio, descuento, propina, observacion,
	 *       detalle: [{id_producto, cantidad, agregados: [id_agregado], nota}],
	 *       pagos: [{id_fpago, monto}], autorizacion: {id_usuario, clave}}
	 *
	 * Agregados como el POS: el primero va en la misma línea (detalle_venta.id_agregado
	 * = producto agregado, precio = producto + valor del agregado) y el trigger descuenta
	 * su receta; los siguientes van como línea propia del producto agregado a su valor.
	 */
	/**
	 * Cupo de crédito del cliente (cliente.creditomaximo): lo que debe (ctacte_cliente: monto - pagado) más este crédito no
	 * puede pasarse del cupo. Cupo 0 o vacío = sin límite, como estaba antes. La fila del cliente queda bloqueada hasta el
	 * final de la venta, así dos cajas no pueden usar el mismo cupo a la vez.
	 */
	private function validarCupoCredito($db, $idCliente, $monto)
	{
		$c = $this->q($db, 'SELECT COALESCE(creditomaximo, 0) AS cupo FROM cliente WHERE id_cliente = ? FOR UPDATE', array((int)$idCliente))->row();
		$cupo = $c ? (int)$c->cupo : 0;
		// Plazo máximo (cliente.plazo_credito, días): con una venta a crédito vencida sin pagar no se le da más crédito
		$vencido = $this->deudaVencida($db, $idCliente);
		if ($vencido['monto'] > 0) {
			throw new Exception('El cliente tiene $' . number_format($vencido['monto'], 0, ',', '.') . ' en créditos vencidos (plazo de '
				. $vencido['plazo'] . ' días). Debe pagarlos en la pestaña Créditos antes de comprar a crédito otra vez.', 409);
		}
		if ($cupo <= 0) return;
		$deuda = 0;
		$hay = $this->q($db, "SELECT to_regclass('public.ctacte_cliente') IS NOT NULL AS hay")->row();
		if ($hay && ($hay->hay === 't' || $hay->hay === true)) {
			// v1.66.17: igual que la pestaña Créditos y el pago (clientesConDeuda, creditosCliente): una venta ANULADA no es deuda.
			// La web borra su línea al anular, pero el POS de escritorio puede dejarla: el cliente veía "no debe nada" y el
			// tope lo rechazaba igual.
			$deuda = (int)$this->q($db, "SELECT COALESCE(sum(COALESCE(cc.monto, 0) - COALESCE(cc.pagado, 0)), 0) AS deuda
				FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
				WHERE cc.id_cliente = ? AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'",
				array((int)$idCliente))->row()->deuda;
		}
		$disponible = max(0, $cupo - $deuda);
		if ($monto > $disponible && $cupo > 0) {
			$f = function ($n) { return '$' . number_format($n, 0, ',', '.'); };
			throw new Exception('El cliente no tiene cupo de crédito suficiente. Cupo ' . $f($cupo) . ', debe ' . $f($deuda)
				. ', disponible ' . $f($disponible) . '. Paga la diferencia con otra forma de pago o pide que le suban el cupo.', 409);
		}
	}

	// ====================== Créditos de clientes (pagos en la caja) ======================

	/** ¿Están las tablas de pagos de crédito (migración 20261118110000)? */
	private function hayPagosCredito($db)
	{
		$c = $this->columnas($db, array('pago_credito_cliente', 'detalle_pago_credito', 'ctacte_cliente'));
		return isset($c['pago_credito_cliente'], $c['detalle_pago_credito'], $c['ctacte_cliente']);
	}

	/**
	 * v1.67.0: condición SQL "el pago de crédito no está anulado" para el alias dado ('' si la base aún no tiene la
	 * columna pago_credito_cliente.anulado: ahí ningún pago está anulado).
	 */
	private function pagoVigente($db, $alias = 'pc')
	{
		$c = $this->columnas($db, array('pago_credito_cliente'));
		return isset($c['pago_credito_cliente']['anulado']) ? ' AND ' . ($alias !== '' ? $alias . '.' : '') . 'anulado IS NOT TRUE' : '';
	}

	/** Condición SQL: la venta no tiene pagos de crédito vigentes (los anulados no cuentan). */
	private function sinPagosCreditoVigentes($db)
	{
		return 'NOT EXISTS (SELECT 1 FROM detalle_pago_credito d JOIN pago_credito_cliente pc ON pc.id_pago_credito = d.id_pago_credito
			WHERE d.id_venta = ?' . $this->pagoVigente($db) . ')';
	}

	private function exigirPagosCredito($db)
	{
		if (!$this->hayPagosCredito($db)) {
			throw new Exception('Falta preparar la base para los pagos de crédito: cierra sesión y vuelve a entrar para que se actualice', 409);
		}
	}

	/** Plazo del crédito del cliente en días (0 = sin plazo); 30 si la base aún no tiene la columna. */
	private function plazoCredito($db, $idCliente)
	{
		if (!isset($this->columnas($db, array('cliente'))['cliente']['plazo_credito'])) return 30;
		$r = $this->q($db, 'SELECT COALESCE(plazo_credito, 30) AS p FROM cliente WHERE id_cliente = ?', array((int)$idCliente))->row();
		return $r ? max(0, (int)$r->p) : 30;
	}

	/** Lo que el cliente debe con el plazo ya cumplido: {monto, plazo}. */
	private function deudaVencida($db, $idCliente)
	{
		$plazo = $this->plazoCredito($db, $idCliente);
		if ($plazo <= 0 || !isset($this->columnas($db, array('ctacte_cliente'))['ctacte_cliente'])) return array('monto' => 0, 'plazo' => $plazo);
		$r = $this->q($db, "SELECT COALESCE(sum(cc.monto - COALESCE(cc.pagado, 0)), 0) AS m
			FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
			WHERE cc.id_cliente = ? AND cc.monto > COALESCE(cc.pagado, 0)
				AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
				AND v.fecha_transaccion::date + ? < current_date", array((int)$idCliente, $plazo))->row();
		return array('monto' => $r ? (int)$r->m : 0, 'plazo' => $plazo);
	}

	/** Clientes que deben algo: id, nombre, rut, deuda, vencido, ventas pendientes. */
	public function clientesConDeuda()
	{
		$db = $this->conexion();
		if (!isset($this->columnas($db, array('ctacte_cliente'))['ctacte_cliente'])) return array();
		$conPlazo = isset($this->columnas($db, array('cliente'))['cliente']['plazo_credito']);
		$plazo = $conPlazo ? 'COALESCE(c.plazo_credito, 30)' : '30';
		// Con la columna se agrupa también por el plazo (un número suelto en GROUP BY sería una posición de columna)
		$grupoPlazo = $conPlazo ? ', ' . $plazo : '';
		$filas = $this->q($db, "SELECT c.id_cliente, c.nombre_cliente, c.rut, c.dv, $plazo AS plazo,
				sum(cc.monto - COALESCE(cc.pagado, 0)) AS deuda, count(*) AS ventas,
				COALESCE(sum(cc.monto - COALESCE(cc.pagado, 0)) FILTER (WHERE $plazo > 0 AND v.fecha_transaccion::date + $plazo < current_date), 0) AS vencido
			FROM ctacte_cliente cc
			JOIN cliente c ON c.id_cliente = cc.id_cliente
			JOIN venta v ON v.id_venta = cc.id_venta
			WHERE cc.monto > COALESCE(cc.pagado, 0) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
			GROUP BY c.id_cliente, c.nombre_cliente, c.rut, c.dv$grupoPlazo
			ORDER BY vencido DESC, deuda DESC, c.nombre_cliente")->result();
		$res = array();
		foreach ($filas as $f) {
			$res[] = array('id_cliente' => (int)$f->id_cliente, 'nombre' => $f->nombre_cliente,
				'rut' => $f->rut ? number_format((float)$f->rut, 0, ',', '.') . '-' . $f->dv : '',
				'plazo' => (int)$f->plazo, 'deuda' => (int)$f->deuda, 'vencido' => (int)$f->vencido, 'ventas' => (int)$f->ventas);
		}
		return $res;
	}

	/** Ventas a crédito pendientes del cliente (con su detalle) y sus últimos pagos. */
	public function creditosCliente($idCliente)
	{
		$db = $this->conexion();
		$idCliente = (int)$idCliente;
		$cli = $this->q($db, 'SELECT id_cliente, nombre_cliente, rut, dv, COALESCE(creditomaximo, 0) AS cupo FROM cliente WHERE id_cliente = ?', array($idCliente))->row();
		if (!$cli) throw new Exception('El cliente no existe', 404);
		$plazo = $this->plazoCredito($db, $idCliente);
		$pendientes = array();
		if (isset($this->columnas($db, array('ctacte_cliente'))['ctacte_cliente'])) {
			$filas = $this->q($db, "SELECT cc.id_ctacte_cliente, cc.id_venta, cc.monto, COALESCE(cc.pagado, 0) AS pagado,
					to_char(v.fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS fecha, v.fecha_transaccion::date AS dia,
					COALESCE(td.nombre_tdocumento, 'Venta') AS documento, v.folio, v.total,
					CASE WHEN ? > 0 THEN to_char(v.fecha_transaccion::date + ?, 'DD/MM/YYYY') ELSE '' END AS vence,
					CASE WHEN ? > 0 THEN current_date - (v.fecha_transaccion::date + ?) ELSE -1 END AS dias_vencido
				FROM ctacte_cliente cc
				JOIN venta v ON v.id_venta = cc.id_venta
				LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
				WHERE cc.id_cliente = ? AND cc.monto > COALESCE(cc.pagado, 0) AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
				ORDER BY v.fecha_transaccion, cc.id_ctacte_cliente", array($plazo, $plazo, $plazo, $plazo, $idCliente))->result();
			$ids = array();
			foreach ($filas as $f) $ids[] = (int)$f->id_venta;
			$lineas = array();
			if ($ids) {
				foreach ($this->q($db, "SELECT dv.id_venta, COALESCE(p.nombre_producto, 'Producto ' || dv.id_producto)
						|| COALESCE(' + ' || pa.nombre_producto, '') AS nombre, dv.cantidad, dv.subtotal
					FROM detalle_venta dv
					LEFT JOIN producto p ON p.id_producto = dv.id_producto
					LEFT JOIN producto pa ON pa.id_producto = dv.id_agregado AND dv.id_agregado > 0
					WHERE dv.id_venta " . $this->sqlEn($ids) . " AND dv.cantidad > 0 ORDER BY dv.id_detalle_venta")->result() as $l) {
					$lineas[(int)$l->id_venta][] = array('nombre' => $l->nombre, 'cantidad' => (float)$l->cantidad, 'subtotal' => (int)round((float)$l->subtotal));
				}
			}
			foreach ($filas as $f) {
				$pendientes[] = array(
					'id_ctacte' => (int)$f->id_ctacte_cliente, 'id_venta' => (int)$f->id_venta, 'fecha' => $f->fecha,
					'documento' => $f->documento, 'folio' => (int)$f->folio, 'total' => (int)$f->total,
					'monto' => (int)$f->monto, 'pagado' => (int)$f->pagado, 'saldo' => (int)$f->monto - (int)$f->pagado,
					'vence' => $f->vence, 'dias_vencido' => (int)$f->dias_vencido,
					'lineas' => isset($lineas[(int)$f->id_venta]) ? $lineas[(int)$f->id_venta] : array(),
				);
			}
		}
		$pagos = array();
		if ($this->hayPagosCredito($db)) {
			$cfgPagos = $this->configuracion($db);
			$conAnulado = $this->pagoVigente($db) !== '';
			$selAnulado = $conAnulado
				? "(pc.anulado IS TRUE) AS anulado, COALESCE(pc.motivo_anulacion, '') AS motivo_anulacion,
					COALESCE(to_char(pc.fecha_anulacion, 'DD/MM/YYYY HH24:MI'), '') AS fecha_anulacion, COALESCE(ua.nombre_usuario, '') AS usuario_anula,"
				: "false AS anulado, '' AS motivo_anulacion, '' AS fecha_anulacion, '' AS usuario_anula,";
			$joinAnula = $conAnulado ? ' LEFT JOIN usuario ua ON ua.id_usuario = pc.id_usuario_anula' : '';
			foreach ($this->q($db, "SELECT pc.id_pago_credito, to_char(pc.fecha, 'DD/MM/YYYY HH24:MI') AS fecha, pc.monto, $selAnulado
					pc.id_caja, pc.id_fpago, (ca.cerrada IS TRUE) AS caja_cerrada,
					COALESCE(f.nombre_fpago, '') AS fpago, COALESCE(u.nombre_usuario, '') AS usuario,
					(SELECT string_agg(COALESCE(td.nombre_tdocumento, 'Venta') || ' N° ' || v.folio, ', ' ORDER BY v.id_venta)
						FROM detalle_pago_credito d JOIN venta v ON v.id_venta = d.id_venta
						LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE d.id_pago_credito = pc.id_pago_credito) AS ventas
				FROM pago_credito_cliente pc
				LEFT JOIN fpago f ON f.id_fpago = pc.id_fpago
				LEFT JOIN usuario u ON u.id_usuario = pc.id_usuario
				LEFT JOIN caja ca ON ca.id_caja = pc.id_caja$joinAnula
				WHERE pc.id_cliente = ? ORDER BY pc.id_pago_credito DESC LIMIT 20", array($idCliente))->result() as $pg) {
				$anulado = $pg->anulado === 't' || $pg->anulado === true;
				$cerrada = $pg->caja_cerrada === 't' || $pg->caja_cerrada === true;
				$pagos[] = array('id' => (int)$pg->id_pago_credito, 'fecha' => $pg->fecha, 'monto' => (int)$pg->monto,
					'fpago' => $pg->fpago, 'usuario' => $pg->usuario, 'ventas' => (string)$pg->ventas,
					'id_caja' => (int)$pg->id_caja, 'anulado' => $anulado, 'efectivo' => $this->esEfectivo($cfgPagos, $pg->id_fpago, $pg->fpago),
					// v1.67.0: solo se anula un pago vigente de una caja que sigue abierta (el cierre ya cuadró ese dinero)
					'anulable' => $conAnulado && !$anulado && !$cerrada,
					'motivo_anulacion' => (string)$pg->motivo_anulacion, 'fecha_anulacion' => (string)$pg->fecha_anulacion,
					'usuario_anula' => (string)$pg->usuario_anula);
			}
		}
		$deuda = 0;
		$vencido = 0;
		foreach ($pendientes as $x) { $deuda += $x['saldo']; if ($x['dias_vencido'] > 0) $vencido += $x['saldo']; }
		return array(
			'cliente' => array('id_cliente' => (int)$cli->id_cliente, 'nombre' => $cli->nombre_cliente,
				'rut' => $cli->rut ? number_format((float)$cli->rut, 0, ',', '.') . '-' . $cli->dv : '',
				'cupo' => (int)$cli->cupo, 'plazo' => $plazo, 'deuda' => $deuda, 'vencido' => $vencido),
			'pendientes' => $pendientes,
			'pagos' => $pagos,
			'listo' => $this->hayPagosCredito($db),
		);
	}

	/**
	 * Pago de créditos del cliente en la caja abierta. $p = {id_cliente, id_fpago, ids: [id_ctacte...], paga_con, observacion}.
	 * Paga el saldo completo de cada venta elegida. En efectivo entra a la caja como ingreso (centro de costo de
	 * Configuraciones > Centro costo pago crédito); con otra forma de pago se rinde en esa forma de pago al cerrar.
	 */
	public function registrarPagoCredito($caja, $idUsuario, $p)
	{
		$db = $this->conexion();
		$this->exigirPagosCredito($db);
		$config = $this->configuracion($db);
		$idCliente = (int)(isset($p['id_cliente']) ? $p['id_cliente'] : 0);
		$idFpago = (int)(isset($p['id_fpago']) ? $p['id_fpago'] : 0);
		$ids = array_values(array_unique(array_filter(array_map('intval', isset($p['ids']) ? (array)$p['ids'] : array()))));
		if ($idCliente <= 0) throw new Exception('Elige el cliente', 400);
		if (!$ids) throw new Exception('Elige al menos una venta para pagar', 400);
		$fp = null;
		foreach ($this->catalogoFpago($db, $config) as $f) if ($f['id_fpago'] === $idFpago) $fp = $f;
		if (!$fp) throw new Exception('Elige la forma de pago', 400);
		if ($fp['credito'] || $fp['cortesia']) throw new Exception('Un crédito no se paga con ' . $fp['nombre'], 400);
		$observacion = mb_substr(trim(isset($p['observacion']) ? (string)$p['observacion'] : ''), 0, 200);
		$cols = $this->columnas($db, array('pago_credito_cliente', 'detalle_pago_credito', 'detalle_caja', 'caja'));

		$db->trans_begin();
		try {
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c || $c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada', 409);
			// Las deudas quedan bloqueadas: dos cajas no pueden cobrar la misma venta a la vez
			$filas = $this->q($db, 'SELECT cc.id_ctacte_cliente, cc.id_venta, cc.monto, COALESCE(cc.pagado, 0) AS pagado, v.folio,
					COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido
				FROM ctacte_cliente cc JOIN venta v ON v.id_venta = cc.id_venta
				WHERE cc.id_cliente = ? AND cc.id_ctacte_cliente ' . $this->sqlEn($ids) . ' ORDER BY cc.id_ctacte_cliente FOR UPDATE OF cc',
				array($idCliente))->result();
			if (count($filas) !== count($ids)) throw new Exception('Alguna venta elegida no es un crédito de este cliente', 409);
			$total = 0;
			foreach ($filas as $f) {
				// 14-11-2026: una venta anulada no tiene deuda (el listado y el cupo ya la excluían, pero se podía pagar)
				if (strpos((string)$f->mensaje_pedido, 'ANULADA') === 0) {
					throw new Exception('La venta folio ' . (int)$f->folio . ' está anulada: no tiene deuda que pagar. Vuelve a cargar los créditos.', 409);
				}
				$saldo = (int)$f->monto - (int)$f->pagado;
				if ($saldo <= 0) throw new Exception('La venta folio ' . (int)$f->folio . ' ya estaba pagada. Vuelve a cargar los créditos.', 409);
				$total += $saldo;
			}
			$pagaCon = $fp['efectivo'] ? max($total, (int)(isset($p['paga_con']) ? $p['paga_con'] : 0)) : $total;
			$vuelto = $pagaCon - $total;
			$cli = $this->q($db, 'SELECT nombre_cliente FROM cliente WHERE id_cliente = ?', array($idCliente))->row();
			$ahora = date('Y-m-d H:i:s');

			// En efectivo: ingreso de caja (suma al efectivo esperado del cierre)
			$idDetalleCaja = 0;
			if ($fp['efectivo']) {
				$texto = 'PAGO CREDITO ' . ($cli ? $cli->nombre_cliente : '');
				$idDetalleCaja = $this->insertar($db, $cols, 'detalle_caja', array(
					'id_caja' => (int)$caja->id_caja, 'ingreso' => $total, 'egreso' => 0,
					'observacion' => mb_substr($texto, 0, 100), 'descripcion_corta' => mb_substr($texto, 0, 50),
					'id_ccosto' => (int)$this->opcionNumero($db, 'id_pagocreditodirecto'),
					'fecha_movimiento' => $ahora, 'vigente' => true,
				), 'id_detalle_caja');
				$this->q($db, 'UPDATE caja SET ingresos = (SELECT COALESCE(sum(ingreso), 0) FROM detalle_caja WHERE id_caja = ?) WHERE id_caja = ?',
					array((int)$caja->id_caja, (int)$caja->id_caja));
			}
			$idPago = $this->insertar($db, $cols, 'pago_credito_cliente', array(
				'id_cliente' => $idCliente, 'id_caja' => (int)$caja->id_caja, 'id_usuario' => (int)$idUsuario,
				'id_fpago' => $idFpago, 'monto' => $total, 'paga_con' => $pagaCon, 'vuelto' => $vuelto,
				'fecha' => $ahora, 'observacion' => $observacion, 'id_detalle_caja' => $idDetalleCaja ?: null,
			), 'id_pago_credito');
			foreach ($filas as $f) {
				$saldo = (int)$f->monto - (int)$f->pagado;
				$this->insertar($db, $cols, 'detalle_pago_credito', array('id_pago_credito' => $idPago,
					'id_ctacte_cliente' => (int)$f->id_ctacte_cliente, 'id_venta' => (int)$f->id_venta, 'monto' => $saldo), null);
				$this->q($db, 'UPDATE ctacte_cliente SET pagado = monto WHERE id_ctacte_cliente = ?', array((int)$f->id_ctacte_cliente));
			}
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return $this->comprobantePagoCredito($idPago);
	}

	/** Datos del comprobante de un pago de crédito (para imprimirlo). */
	public function comprobantePagoCredito($idPago)
	{
		$db = $this->conexion();
		$this->exigirPagosCredito($db);
		$pg = $this->q($db, "SELECT pc.*, to_char(pc.fecha, 'DD/MM/YYYY HH24:MI') AS fecha_texto, c.nombre_cliente, c.rut, c.dv,
				COALESCE(f.nombre_fpago, '') AS fpago, COALESCE(u.nombre_usuario, '') AS usuario
			FROM pago_credito_cliente pc
			JOIN cliente c ON c.id_cliente = pc.id_cliente
			LEFT JOIN fpago f ON f.id_fpago = pc.id_fpago
			LEFT JOIN usuario u ON u.id_usuario = pc.id_usuario
			WHERE pc.id_pago_credito = ?", array((int)$idPago))->row();
		if (!$pg) throw new Exception('El pago no existe', 404);
		$det = $this->q($db, "SELECT d.monto, v.folio, to_char(v.fecha_transaccion, 'DD/MM/YYYY') AS fecha, COALESCE(td.nombre_tdocumento, 'Venta') AS documento
			FROM detalle_pago_credito d JOIN venta v ON v.id_venta = d.id_venta
			LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			WHERE d.id_pago_credito = ? ORDER BY d.id_detalle_pago_credito", array((int)$idPago))->result_array();
		$deuda = (int)$this->q($db, "SELECT COALESCE(sum(cc.monto - COALESCE(cc.pagado, 0)), 0) AS d FROM ctacte_cliente cc
			JOIN venta v ON v.id_venta = cc.id_venta WHERE cc.id_cliente = ? AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'",
			array((int)$pg->id_cliente))->row()->d;
		return array(
			'id_pago' => (int)$pg->id_pago_credito, 'fecha' => $pg->fecha_texto, 'cliente' => $pg->nombre_cliente,
			'rut' => $pg->rut ? number_format((float)$pg->rut, 0, ',', '.') . '-' . $pg->dv : '',
			'fpago' => $pg->fpago, 'usuario' => $pg->usuario, 'monto' => (int)$pg->monto, 'paga_con' => (int)$pg->paga_con,
			'vuelto' => (int)$pg->vuelto, 'id_caja' => (int)$pg->id_caja, 'observacion' => (string)$pg->observacion,
			'detalle' => $det, 'deuda_restante' => $deuda,
			'anulado' => isset($pg->anulado) && ($pg->anulado === 't' || $pg->anulado === true),
			'motivo_anulacion' => isset($pg->motivo_anulacion) ? (string)$pg->motivo_anulacion : '',
			'empresa' => $this->q($db, 'SELECT * FROM empresa ORDER BY id_empresa LIMIT 1')->row(),
		);
	}

	/**
	 * v1.67.0: anula un pago de crédito (pestaña Créditos > Últimos pagos). No se borra: queda marcado como anulado con quién,
	 * cuándo y el motivo. Cada venta del pago vuelve a deber exactamente lo que ese pago le había pagado (ni más ni menos:
	 * así, con ventas, anulaciones, devoluciones y pagos en el mes, pagar después todo lo pendiente cuadra al peso).
	 * En efectivo, el ingreso del pago sale de la caja (queda en $0 con "ANULADO"), como si no hubiera entrado; con otra
	 * forma de pago deja de sumar en el cierre. Solo mientras la caja del pago esté abierta: el cierre ya cuadró ese dinero.
	 * Pide la misma clave que anular una venta (Configuraciones).
	 */
	public function anularPagoCredito($idUsuario, $idRol, $idPago, $motivo, $autorizacion)
	{
		$db = $this->conexion();
		$this->exigirPagosCredito($db);
		if ($this->pagoVigente($db) === '') {
			throw new Exception('Falta actualizar la base para anular pagos de crédito: sal y vuelve a entrar al sistema para que se aplique.', 409);
		}
		$motivo = mb_substr(trim((string)$motivo), 0, 200);
		if ($motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
		$this->claveAnulacion($db, 'admin_anular_venta', 'anular pago de crédito', $idUsuario, $idRol, $autorizacion);
		$cols = $this->columnas($db, array('detalle_caja'));

		$db->trans_begin();
		try {
			$pg = $this->q($db, 'SELECT id_pago_credito, id_caja, monto, anulado, COALESCE(id_detalle_caja, 0) AS id_detalle_caja
				FROM pago_credito_cliente WHERE id_pago_credito = ? FOR UPDATE', array((int)$idPago))->row();
			if (!$pg) throw new Exception('El pago no existe', 404);
			if ($pg->anulado === 't' || $pg->anulado === true) throw new Exception('El pago ya estaba anulado. Vuelve a cargar los créditos.', 409);
			$caja = $this->q($db, 'SELECT * FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$pg->id_caja))->row();
			if (!$caja || $caja->cerrada === 't' || $caja->cerrada === true) {
				throw new Exception('El pago es de la caja N° ' . (int)$pg->id_caja . ', que ya está cerrada: no se puede anular (su cierre ya cuadró ese dinero).', 409);
			}
			// Las deudas del pago quedan bloqueadas mientras se devuelven
			$det = $this->q($db, 'SELECT d.id_ctacte_cliente, d.monto, COALESCE(cc.pagado, 0) AS pagado
				FROM detalle_pago_credito d JOIN ctacte_cliente cc ON cc.id_ctacte_cliente = d.id_ctacte_cliente
				WHERE d.id_pago_credito = ? ORDER BY d.id_ctacte_cliente FOR UPDATE OF cc', array((int)$idPago))->result();
			$nDet = (int)$this->q($db, 'SELECT count(*) AS n FROM detalle_pago_credito WHERE id_pago_credito = ?', array((int)$idPago))->row()->n;
			if (count($det) !== $nDet) {
				throw new Exception('Una venta de este pago ya no tiene su deuda registrada (¿se anuló en el POS?): no se puede anular el pago.', 409);
			}

			// En efectivo: el dinero del pago sale de la caja. No se saca más efectivo del que hay.
			$idDc = (int)$pg->id_detalle_caja;
			if ($idDc > 0) {
				$dc = $this->q($db, 'SELECT COALESCE(ingreso, 0) AS ingreso FROM detalle_caja WHERE id_detalle_caja = ? AND id_caja = ? FOR UPDATE',
					array($idDc, (int)$pg->id_caja))->row();
				$ingreso = $dc ? (int)$dc->ingreso : 0;
				if ($ingreso > 0) {
					$disponible = (int)$this->resumenCaja($caja)['efectivo_esperado'];
					if ($disponible < $ingreso) {
						throw new Exception('En la caja quedan ' . '$' . number_format(max(0, $disponible), 0, ',', '.') . ' en efectivo: no alcanza para devolver los '
							. '$' . number_format($ingreso, 0, ',', '.') . ' de este pago. Ingresa el efectivo en Movimientos y vuelve a intentar.', 409);
					}
					$set = "ingreso = 0, observacion = left('ANULADO ' || COALESCE(observacion, ''), 100), descripcion_corta = left('ANULADO ' || COALESCE(descripcion_corta, ''), 50)";
					if (isset($cols['detalle_caja']['vigente'])) $set .= ', vigente = false';
					$this->q($db, "UPDATE detalle_caja SET $set WHERE id_detalle_caja = ?", array($idDc));
					$this->q($db, 'UPDATE caja SET ingresos = (SELECT COALESCE(sum(ingreso), 0) FROM detalle_caja WHERE id_caja = ?) WHERE id_caja = ?',
						array((int)$pg->id_caja, (int)$pg->id_caja));
				}
			}

			// Cada venta vuelve a deber lo que este pago le pagó (no queda en negativo si el POS la tocó)
			foreach ($det as $d) {
				$this->q($db, 'UPDATE ctacte_cliente SET pagado = GREATEST(0, COALESCE(pagado, 0) - ?) WHERE id_ctacte_cliente = ?',
					array((int)$d->monto, (int)$d->id_ctacte_cliente));
			}
			$this->q($db, 'UPDATE pago_credito_cliente SET anulado = true, fecha_anulacion = ?, id_usuario_anula = ?, motivo_anulacion = ?
				WHERE id_pago_credito = ?', array(date('Y-m-d H:i:s'), (int)$idUsuario, $motivo, (int)$idPago));
			$db->trans_commit();
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		}
		return $this->comprobantePagoCredito($idPago) + array('config' => $this->configuracion($db));
	}

	/** Una opción numérica de configuracion (0 si la columna no existe). */
	private function opcionNumero($db, $columna)
	{
		if (!isset($this->columnas($db, array('configuracion'))['configuracion'][$columna])) return 0;
		$r = $this->q($db, 'SELECT COALESCE(' . $columna . ', 0) AS v FROM configuracion LIMIT 1')->row();
		return $r ? (int)$r->v : 0;
	}

	/** Pagos de crédito recibidos en la caja con formas de pago que no son efectivo: id_fpago => monto. */
	private function pagosCreditoNoEfectivo($db, $idCaja, $config)
	{
		$res = array();
		if (!$this->hayPagosCredito($db)) return $res;
		foreach ($this->q($db, 'SELECT pc.id_fpago, f.nombre_fpago, sum(pc.monto) AS monto FROM pago_credito_cliente pc
			JOIN fpago f ON f.id_fpago = pc.id_fpago WHERE pc.id_caja = ?' . $this->pagoVigente($db) . ' GROUP BY 1, 2', array((int)$idCaja))->result() as $r) {
			if ($this->esEfectivo($config, $r->id_fpago, $r->nombre_fpago)) continue;
			$res[(int)$r->id_fpago] = array('nombre' => $r->nombre_fpago, 'monto' => (int)$r->monto);
		}
		return $res;
	}

	/** Total de pagos de crédito recibidos en la caja (todas las formas de pago). */
	private function totalPagosCredito($db, $idCaja)
	{
		if (!$this->hayPagosCredito($db)) return 0;
		return (int)$this->q($db, 'SELECT COALESCE(sum(monto), 0) AS m FROM pago_credito_cliente WHERE id_caja = ?' . $this->pagoVigente($db, ''),
			array((int)$idCaja))->row()->m;
	}

	public function registrarVenta($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$cols = $this->columnas($db, array('venta', 'detalle_venta', 'pago_venta', 'consolidado_ventas', 'tdocumento', 'producto', 'ctacte_cliente',
			'cotizacion', 'detalle_cotizacion'));   // v1.59.0: pedido de la venta directa
		$factor = 1 + $config['por_iva'] / 100;
		$idLprecio = !empty($p['id_lprecio']) ? (int)$p['id_lprecio'] : $config['id_lprecio_publico'];

		// --- Documento y cliente
		$idTdoc = (int)(isset($p['id_tdocumento']) ? $p['id_tdocumento'] : 0);
		$doc = null;
		foreach ($this->tiposDocumento($db) as $d) {
			if ($d['id_tdocumento'] === $idTdoc) $doc = $d;
		}
		if (!$doc) throw new Exception('Ese documento no se puede usar en la caja: revisa que la facturación electrónica esté habilitada y el documento asignado en Configuraciones', 400);
		// Electrónicos: el folio lo asigna Cloud Apps al emitir (tdocumento.folio no los refleja)
		if (!$doc['habilitado']) {
			throw new Exception($doc['nombre'] . ' no se puede emitir: ' . $doc['motivo'] . ' (Configuraciones > Facturación electrónica). Usa el comprobante interno.', 409);
		}

		$idCliente = (int)(isset($p['id_cliente']) ? $p['id_cliente'] : 0);
		$cliente = $idCliente ? $this->q($db, 'SELECT id_cliente, nombre_cliente, rut, dv, giro, direccion, COALESCE(id_comuna, 0) AS id_comuna
			FROM cliente WHERE id_cliente = ?', array($idCliente))->row() : null;
		if ($idCliente && !$cliente) throw new Exception('El cliente no existe', 400);
		$esPublico = !$cliente || (int)$cliente->id_cliente === $config['id_cliente_publico'];
		// Factura: giro, dirección, comuna y solicitante elegidos al cobrar (venta_receptor). Sin ellos, los de la ficha, como antes
		$fac = null;
		if ($doc['es_factura'] && !$esPublico && !empty($p['factura']) && is_array($p['factura']) && $this->hayReceptor($db)) {
			$fac = $this->datosFactura($db, $cliente, $p['factura']);
			$cliente->giro = $fac['giro'];
			$cliente->direccion = $fac['direccion'];
			$cliente->id_comuna = $fac['id_comuna'];
		}
		if ($doc['electronico'] && $doc['es_factura']) {
			$faltan = array();
			if ($esPublico || !(int)$cliente->rut) $faltan[] = 'RUT';
			if (!$esPublico && trim((string)$cliente->giro) === '') $faltan[] = 'giro';
			if (!$esPublico && trim((string)$cliente->direccion) === '') $faltan[] = 'dirección';
			if (!$esPublico && !(int)$cliente->id_comuna) $faltan[] = 'comuna';
			if ($faltan) throw new Exception('Para ' . $doc['nombre'] . ' el cliente necesita: ' . implode(', ', $faltan), 400);
		}
		if ($doc['requiere_cliente'] && $esPublico) {
			throw new Exception('El documento ' . $doc['nombre'] . ' requiere seleccionar un cliente', 400);
		}
		if ($doc['es_factura'] && (!$cliente || !(int)$cliente->rut || trim((string)$cliente->giro) === '' || trim((string)$cliente->direccion) === '')) {
			throw new Exception('Para emitir ' . $doc['nombre'] . ' el cliente debe tener RUT, giro y dirección', 400);
		}
		if (!$cliente) $idCliente = $config['id_cliente_publico'];

		// --- Delivery (18-11-2026): cobrar uno pendiente ($p['id_delivery']: se cobra lo guardado, no lo que mande la
		// pantalla) o uno nuevo cobrado al tomarlo ($p['delivery']: los datos de entrega)
		$idMesa = (int)(isset($p['id_mesa']) ? $p['id_mesa'] : 0);
		$pedidoDelivery = null;
		$entregaDelivery = null;
		if (!empty($p['id_delivery'])) {
			$pedidoDelivery = $this->deliveryParaCobrar((int)$p['id_delivery']);
			$p['detalle'] = $pedidoDelivery['detalle'];
			if ($pedidoDelivery['id_lprecio']) $idLprecio = $pedidoDelivery['id_lprecio'];
		} elseif (!empty($p['delivery']) && is_array($p['delivery'])) {
			if (empty($config['delivery']) || !$this->hayDelivery($db)) throw new Exception('El delivery no está habilitado (Configuraciones > Delivery)', 409);
			$entregaDelivery = $this->datosEntrega($db, $p['delivery']);
			$p['detalle'] = $this->detalleDelivery(isset($p['detalle']) ? $p['detalle'] : null);
		}
		$esDelivery = $pedidoDelivery || $entregaDelivery;
		if ($esDelivery && $idMesa) throw new Exception('Un delivery no va en una mesa', 400);

		// --- Detalle: precios del servidor; en una mesa, lo ya pedido (con el precio al que se pidió)
		// 04-12-2026: el pedido del tótem es venta directa aunque el local venda solo por mesas (lo pone solo ApiTotem)
		$esTotem = isset($p['origen_web']) && $p['origen_web'] === 'totem';
		if (!$idMesa && !$esDelivery && !$esTotem && $this->modoCaja($db) === 'mesas') {
			throw new Exception('Este local vende solo por mesas: abre una mesa para cobrar (deja una libre para la venta rápida)', 409);
		}
		// v1.81.5 (pedido del usuario): la venta directa de la Caja deja su pedido en la mesa de venta directa
		// (registrarPedidoDirecto); sin una mesa válida en Configuraciones no se vende
		if (!$idMesa && !$esDelivery && !$esTotem) {
			$falta = $this->faltaMesaVentaDirecta($db);
			if ($falta !== null) throw new Exception($falta, 409);
		}
		$cotMesa = null;
		$cotCobro = null;
		$parcial = null;
		if ($idMesa) {
			$cotMesa = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cotMesa) throw new Exception('La mesa ya no tiene un pedido abierto', 409);
			if ((int)$cotMesa->id_lprecio) $idLprecio = (int)$cotMesa->id_lprecio;
			$lineas = $this->lineasDeCotizacion($db, (int)$cotMesa->id_cotizacion, true);
			if (!$lineas) throw new Exception('La mesa no tiene productos', 400);
			$huellaMesa = $this->huellaLineas($lineas);
			// Cobro de una parte de la mesa: [{id_detalle, cantidad}]; lo demás sigue en la mesa
			$parcial = isset($p['parcial']) && is_array($p['parcial']) && $p['parcial'] ? $this->seleccionDeLineas($lineas, $p['parcial']) : null;
			if ($parcial) $lineas = $parcial;
			$subtotal = (int)array_sum(array_column($lineas, 'bruto'));
			$notas = array();
		} else {
			list($lineas, $subtotal, $notas, $comandaVenta) = $this->armarLineas($db, $config, $cols, isset($p['detalle']) ? $p['detalle'] : null, $idLprecio);
		}
		// 18-11-2026: el envío del delivery es una línea más de la boleta (el guardado en el pedido, o el de Configuraciones)
		$subtotalProductos = $subtotal;
		$costoEnvio = 0;
		if ($esDelivery) {
			$envio = $this->lineaEnvio($db, $config, $pedidoDelivery ? $pedidoDelivery['costo_envio'] : null);
			if ($envio) {
				$lineas[] = $envio;
				$subtotal += $envio['bruto'];
				$costoEnvio = (int)$envio['bruto'];
			}
			// Pendiente: la comanda ya salió al tomar el pedido
			if ($pedidoDelivery) $comandaVenta = array();
		}

		$descuento = max(0, (int)(isset($p['descuento']) ? $p['descuento'] : 0));
		if ($descuento > $subtotal) throw new Exception('El descuento no puede superar el subtotal', 400);
		$porDescuento = $subtotal > 0 ? round($descuento * 100 / $subtotal, 2) : 0;
		// v1.24.1: tope en pesos = el máximo % del subtotal redondeado como la Caja (antes un 10% exacto de $1.005 = $101
		// daba 10,05% y se rechazaba)
		if ($config['por_maximo_descuento'] < 100 && $descuento > (int)round($subtotal * $config['por_maximo_descuento'] / 100)) {
			throw new Exception(self::textoTopeDescuento($config['por_maximo_descuento']), 400);
		}
		// El trigger f_adddescuentoproducto divide por el subtotal de la venta
		if ($subtotal <= 0) throw new Exception('La venta debe tener un monto mayor a cero', 400);
		// Boleta exenta (41) y factura exenta (34): todo el documento es exento, aunque los productos sean afectos
		if (in_array($doc['cod_sii'], array(34, 41))) {
			foreach ($lineas as $i => $l) $lineas[$i]['exento'] = true;
		}
		$lineas = $this->conIla($db, $lineas);   // v1.20.0: ILA de cada producto
		$m = $this->montos($lineas, $descuento, $doc['es_factura'], $config['por_iva']);
		$total = $m['total'];
		$neto = $m['neto'];
		$iva = $m['iva'];
		$ila = $m['ila'];
		$exento = $m['exento'];
		// Boleta (39) y factura (33) afectas necesitan monto neto: solo exentos va en boleta / factura exenta
		if ($doc['electronico'] && in_array($doc['cod_sii'], array(33, 39)) && $exento > 0 && $neto < 5) {
			throw new Exception('Una ' . mb_strtolower($doc['nombre']) . ' debe incluir al menos un producto afecto a IVA. '
				. 'Para vender solo productos exentos usa ' . ($doc['es_factura'] ? 'factura exenta' : 'boleta exenta') . ' o comprobante interno.', 400);
		}

		// --- Pagos
		$fpagos = array();
		foreach ($this->catalogoFpago($db, $config) as $f) $fpagos[$f['id_fpago']] = $f;
		$pagos = array();
		$suma = 0;
		$cortesias = 0;
		$conCredito = false;
		$montoCredito = 0;
		$idxEfectivo = -1;
		foreach ((isset($p['pagos']) && is_array($p['pagos']) ? $p['pagos'] : array()) as $pg) {
			$idF = (int)$pg['id_fpago'];
			$monto = (int)$pg['monto'];
			if ($monto <= 0) continue;
			if (!isset($fpagos[$idF])) throw new Exception('Forma de pago no válida', 400);
			if ($fpagos[$idF]['cortesia']) $cortesias++;
			if ($fpagos[$idF]['credito']) {
				if ($esPublico) throw new Exception('El pago con ' . $fpagos[$idF]['nombre'] . ' requiere seleccionar un cliente', 400);
				$conCredito = true;
				$montoCredito += $monto;
			}
			if ($fpagos[$idF]['efectivo']) $idxEfectivo = count($pagos);
			$pagos[] = array('id_fpago' => $idF, 'monto' => $monto, 'vuelto' => 0, 'propina' => 0);
			$suma += $monto;
		}
		if (!$pagos) throw new Exception('Ingresa al menos un pago', 400);
		if ($cortesias && $cortesias !== count($pagos)) throw new Exception('Una cortesía no se puede mezclar con otras formas de pago', 400);
		$esCortesia = $cortesias > 0;

		$propina = max(0, (int)(isset($p['propina']) ? $p['propina'] : 0));
		if ($propina > 0 && !$config['propina'] && !$idMesa) throw new Exception('La propina en venta directa no está habilitada en Configuraciones', 400);
		if ($propina > 0 && !$config['propina_mesas'] && $idMesa) throw new Exception('La propina en mesas no está habilitada en Configuraciones', 400);   // v1.23.0
		if ($propina > 0 && $esCortesia) throw new Exception('Una cortesía no lleva propina', 400);
		// 05-12-2026 (pedido de Carlos): la propina puede superar el máximo configurado (PROPINA_MAX_PCT solo limita la sugerida
		// en la Caja). Antes: "La propina no puede superar el 15% del total".

		$requerido = $total + $propina;
		if ($suma < $requerido) throw new Exception('Falta pagar $' . number_format($requerido - $suma, 0, ',', '.'), 400);
		$vuelto = $suma - $requerido;
		if ($vuelto > 0) {
			if ($idxEfectivo < 0 || $pagos[$idxEfectivo]['monto'] <= $vuelto) {
				throw new Exception('Solo se puede dar vuelto sobre un pago en efectivo', 400);
			}
			$pagos[$idxEfectivo]['vuelto'] = $vuelto;
		}
		// La propina se registra en el pago en efectivo; si no hay, en el último pago
		$idxPropina = -1;
		if ($propina > 0) {
			$idxPropina = $idxEfectivo >= 0 ? $idxEfectivo : count($pagos) - 1;
			if ($pagos[$idxPropina]['monto'] - $pagos[$idxPropina]['vuelto'] < $propina) {
				throw new Exception('La propina debe quedar dentro de un solo pago (' . $fpagos[$pagos[$idxPropina]['id_fpago']]['nombre'] . ')', 400);
			}
			$pagos[$idxPropina]['propina'] = $propina;
		}

		// Lista de precios distinta de la pública: autorizada con la clave al cambiarla (en una mesa vale la del pedido)
		if (!$idMesa) $this->exigirLista($db, $config, $idUsuario, $idRol, $idLprecio, $idCliente);

		// Configuraciones > Descuentos > Requerir cliente: un descuento solo a un cliente identificado
		if ($descuento > 0 && $config['descuento_cliente'] && $esPublico) {
			throw new Exception('Para hacer un descuento debes elegir el cliente de la venta (Configuraciones > Descuentos > Requerir cliente)', 400);
		}

		// --- Autorizaciones de administrador (Configuraciones)
		$requiere = array();
		// 18-11-2026: el descuento guardado (y autorizado) al tomar un delivery que se cobra al entregar no se vuelve a pedir
		$descuentoYaAutorizado = $pedidoDelivery && $descuento === (int)$pedidoDelivery['descuento'];
		if ($descuento > 0 && $config['admin_descuento'] && !$descuentoYaAutorizado) $requiere[] = 'descuento';
		if ($esCortesia && $config['admin_cortesia']) $requiere[] = 'cortesía';
		if ($conCredito && $config['admin_credito']) $requiere[] = 'venta a crédito';
		if ($requiere) {
			$this->exigirAutorizacion($db, implode(', ', $requiere), $idUsuario, $idRol,
				isset($p['autorizacion']) ? $p['autorizacion'] : null);
		}

		$observacion = trim(isset($p['observacion']) ? (string)$p['observacion'] : '');
		if ($notas) $observacion = trim($observacion . ($observacion !== '' ? ' | ' : '') . implode(' | ', $notas));
		// "ANULADA..." al inicio de mensaje_pedido es la marca de venta anulada
		if (stripos($observacion, 'ANULADA') === 0) $observacion = 'Obs: ' . $observacion;
		// Venta directa: nombre de quien retira el pedido (opcional, 12-11-2026); va en la comanda y en el documento
		$retira = $idMesa ? '' : mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string)(isset($p['retira']) ? $p['retira'] : ''))), 0, 60);
		$ahora = date('Y-m-d H:i:s');
		$dia = date('Y-m-d');

		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			// La caja pudo cerrarse en otra pestaña
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c || $c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada', 409);
			$tokenVenta = $this->reservarTokenVenta($db, $p, (int)$caja->id_caja, (int)$idUsuario);
			if ($montoCredito > 0) $this->validarCupoCredito($db, $idCliente, $montoCredito);
			// 14-11-2026: vencimiento de una venta a crédito = día de la venta + plazo del cliente (cliente.plazo_credito,
			// 15 a 90 días; 0 = sin plazo). Antes se grababa el mismo día de la venta y quedaba "vencida" desde el primer día
			// para quien leyera venta.fecha_vencimiento (el POS de escritorio, informes). Sin crédito, el día de la venta.
			$plazoVenta = $montoCredito > 0 ? $this->plazoCredito($db, $idCliente) : 0;
			$diaVence = $plazoVenta > 0 ? date('Y-m-d', strtotime($dia . ' +' . $plazoVenta . ' days')) : $dia;

			if ($idMesa) {
				// El pedido puede tener líneas con consumo registrado y líneas anteriores a la migración.
				// Bloqueada por un garzón en el POS, o el pedido cambió de mesa mientras se cobraba: no se cobra
				$this->validarMesaUsable($this->bloquearMesa($db, $idMesa), $db);
				$actual = $this->cotizacionDeMesa($db, $idMesa);
				if (!$actual || (int)$actual->id_cotizacion !== (int)$cotMesa->id_cotizacion) throw new Exception('El pedido de la mesa cambió. Vuelve a abrir la mesa antes de cobrar.', 409);
				$co = $this->q($db, 'SELECT pagado FROM cotizacion WHERE id_cotizacion = ? FOR UPDATE', array((int)$cotMesa->id_cotizacion))->row();
				if (!$co || $co->pagado === 't' || $co->pagado === true) throw new Exception('Esta mesa ya fue pagada', 409);
				// Se compara línea por línea: cambiar un producto por otro del mismo precio también es un cambio
				if ($this->huellaLineas($this->lineasDeCotizacion($db, (int)$cotMesa->id_cotizacion)) !== $huellaMesa) {
					throw new Exception('El pedido de la mesa cambió. Vuelve a abrir la mesa antes de cobrar.', 409);
				}
				// Lo que se cobra pasa a un pedido hijo (id_divpedido = pedido de la mesa), como la cuenta dividida del POS
				$cotCobro = $parcial ? $this->dividirPedido($db, $cotMesa, $idMesa, $parcial) : $cotMesa;
			} else {
				$this->validarStock($db, $lineas);
			}

			$folio = $doc['electronico'] ? 0 : $this->siguienteFolio($db, $idTdoc, $doc['nombre']);

			// 04-12-2026: número de atención diario de la venta directa (y el del tótem): la cocina y el cliente lo ven junto al folio
			$numeroAtencion = !$idMesa && isset($cols['venta']['numero_atencion_web'])
				? $this->numeroAtencion($db, $caja, $dia, isset($p['numero_atencion_externo']) ? $p['numero_atencion_externo'] : '') : null;
			$idVenta = $this->insertar($db, $cols, 'venta', array(
				'id_tdocumento' => $idTdoc,
				'id_cliente' => $idCliente,
				'id_lprecio' => $idLprecio,
				'id_usuario' => (int)$idUsuario,
				'fecha' => $dia . ' 00:00:00', // como el POS: los reportes filtran por día
				'fecha_transaccion' => $ahora,
				'esconsignacion' => false,
				'subtotal' => $subtotal,
				'descuento' => $descuento,
				'neto' => $neto,
				'iva' => $iva,
				'ila' => $ila,
				'total' => $total,
				'id_caja' => (int)$caja->id_caja,
				'folio' => $folio,
				'id_usuario_garzon' => $cotMesa ? (int)$cotMesa->id_usuario : (int)$idUsuario,
				'id_mesa' => $idMesa,
				'folio_cotizacion' => $cotMesa ? (int)$cotCobro->id_cotizacion : 0,
				'id_fpagopropina' => $idxPropina >= 0 ? $pagos[$idxPropina]['id_fpago'] : 0,
				'valor_propina' => $propina,
				'propina_final' => $propina,
				'por_comision_propina' => 0,
				'monto_comision_propina' => 0,
				'por_descuento' => $porDescuento,
				'monto_descuento' => $descuento,
				'subtotal_condescuento' => $total,
				'nombre_computador' => self::COMPUTADOR,
				'version_pdv' => self::COMPUTADOR,
				'mensaje_pedido' => $observacion === '' ? null : mb_substr($observacion, 0, 200),
				'observacion' => $observacion === '' ? null : $observacion,
				'nombre_retira' => $retira === '' ? null : $retira,   // migración 20261112120000 (sin la columna no se graba)
				'numero_atencion_web' => $numeroAtencion,   // migración 20261204110400 (sin la columna no se graba)
				'origen_web' => isset($p['origen_web']) && $p['origen_web'] === 'totem' ? 'totem' : null,   // migración del tótem (fase 4)
				'es_cortesia' => $esCortesia,
				'venta_directa' => !$idMesa,
				'fecha_vencimiento' => $diaVence,
				'id_canal_venta' => $this->primerId($db, 'canal_venta', 'id_canal_venta', 1),
				'monto_exento' => $exento,
				'monto_afecto' => $esCortesia ? 0 : $total - $exento,
				'monto_cortesia' => $esCortesia ? $total : 0,
				'vigente' => true,
				'esventa' => true,
				'subtotal_bruto' => $subtotal,
				'subtotal_neto' => $neto,
				'subtotal_neto_sin_descuento' => array_sum(array_column($m['lineas'], 'neto')),
				'monto_descuento_global' => $descuento,
				'porcentaje_descuento_global' => $porDescuento,
				'descuento_global_prorrateado_bruto' => $descuento,
				'descuento_global_prorrateado_neto' => $descuento / $factor,
				'subtotal_neto_con_descuento' => $neto,
				'monto_iva' => $iva,
				'total_bruto_con_descuento' => $total,
				'folio_dte' => 0,
			), 'id_venta');
			if ($tokenVenta !== '') $this->q($db, 'UPDATE caja_venta_token SET id_venta = ? WHERE token = ?', array((int)$idVenta, $tokenVenta));

			kardex_contexto($db, 'venta', $idUsuario, $idVenta);

			// El descuento global se reparte entre las líneas según su monto (montos())
			$idsVenta = array();   // v1.41.0: índice de la línea => id_detalle_venta (para detalle_agregado_web / id_detalle_promo_padre_web)
			$bodegaWeb = $this->bodegasWebLineas($db, $config, $cols, $lineas);   // 05-12-2026 (multisucursal)
			foreach ($lineas as $i => $l) {
				$ml = $m['lineas'][$i];
				$descLinea = $ml['descuento'];
				$conDesc = $ml['con_descuento'];
				$netoLinea = $ml['neto'];
				$netoConDesc = $ml['neto_con_descuento'];
				$idsVenta[$i] = $this->insertar($db, $cols, 'detalle_venta', self::marcasFila($l, $cols['detalle_venta']) + array(
					'id_venta' => $idVenta,
					'id_producto' => $l['id_producto'],
					'stock_comanda_web' => $l['stock_comanda_web'] ?? null,
					'nombre_producto' => mb_substr($l['nombre'], 0, 200),
					'descripcion_general' => $l['nota'] !== '' ? $l['nota'] : null,
					'cantidad' => $l['cantidad'],
					'bruto_un' => $l['unitario'],
					'bruto_un_lista' => $l['unitario'],
					'precio_unitario_bruto' => $l['unitario'],
					// v1.20.0: factor de la línea = 1 + (IVA + ILA del producto) / 100
					'precio_unitario_neto' => $l['unitario'] / $ml['factor'],
					'neto_un' => $l['unitario'] / $ml['factor'],
					'neto_unitario' => $l['unitario'] / $ml['factor'],
					'subtotal' => $l['bruto'],
					'descuento' => 0,
					'descuento_porcentual' => 0,
					'total_bruto' => $l['bruto'],
					'neto' => $netoLinea,
					'iva' => (int)round($l['bruto'] - $netoLinea - $ml['ila']),
					'ila' => (int)round($ml['ila']),
					'poriva' => $ml['exento'] ? 0 : $config['por_iva'],
					'porila' => $ml['porila'],
					'espack' => false,
					'es_merma' => false,
					'esmerma' => false,
					'id_agregado' => $l['id_agregado'],
					// v1.24.0: menú y productos elegidos del menú: van en marcasFila() (v1.45.0: las promos con sus propias marcas)
					// v1.42.0: producto con VARIOS agregados y cada uno de sus agregados
					'es_con_agregados_web' => !empty($l['con_agregados']) ? true : null, 'es_agregado_web' => isset($l['agregado_de']) ? true : null,
					'id_menu' => isset($l['id_menu']) ? (int)$l['id_menu'] : 0,
					'id_lprecio' => $idLprecio,
					'nombre_computador' => self::COMPUTADOR,
					'fecha_transaccion' => $ahora,
					'fecha_pedido' => $ahora,
					'fecha_venta' => $dia,
					'subtotal_neto' => $netoLinea,
					'subtotal_neto_sin_descuento' => $netoLinea,
					'monto_descuento_global' => $descLinea,
					'porcentaje_descuento_global' => $porDescuento,
					'descuento_global_prorrateado_bruto' => $descLinea,
					'descuento_global_prorrateado_neto' => $descLinea / $ml['factor'],
					'subtotal_neto_con_descuento' => $netoConDesc,
					'monto_iva' => $conDesc - $netoConDesc - $ml['ila_con_descuento'],
					'monto_ila' => $ml['ila_con_descuento'],
					'total_bruto_con_descuento' => $conDesc,
					'monto_exento' => $ml['exento'] ? $conDesc : 0,
				// Bodega de la caja (Control de cajas), si detalle_venta tiene la columna; sin bodega en la caja no se informa (como antes)
				) + ((int)$config['id_bodega_caja'] > 0 ? array('id_bodega' => (int)$config['id_bodega_caja']) : array())
				// 05-12-2026 (multisucursal): la bodega resuelta (caja, producto o sucursal): la usan f_addconsolidado y registrarStockVenta
				+ (!empty($bodegaWeb[$i]) ? array('id_bodega_web' => $bodegaWeb[$i]) : array()), 'id_detalle_venta');
			}
			$this->anotarUniones($db, $lineas, $idsVenta, (int)$idVenta);   // v1.41.0

			$this->registrarStockVenta($db, $cols, $idVenta, (int)$config['id_bodega_caja']);

			foreach ($pagos as $pg) {
				$this->insertar($db, $cols, 'pago_venta', array(
					'id_cliente' => $idCliente,
					'id_venta' => $idVenta,
					'id_fpago' => $pg['id_fpago'],
					// Solo el pago a crédito vence con el plazo del cliente; los demás quedan pagados ese día
					'fecha_vencimiento' => $fpagos[$pg['id_fpago']]['credito'] ? $diaVence : $dia,
					'numero_documento' => '',
					'valor_compra' => $total,
					// paga_con es lo que entregó el cliente; el trigger de crédito directo lo usa como deuda
					'paga_con' => $pg['monto'],
					'pagado' => 0,
					// Como el POS de escritorio: monto_pagado incluye la propina, que además va en su columna
					'propina' => $pg['propina'],
					'subtotal' => $pg['monto'] - $pg['vuelto'],
					'monto_pagado' => $pg['monto'] - $pg['vuelto'],
					'vuelto' => $pg['vuelto'],
					'fecha_movimiento' => $ahora,
					'fecha_pago' => $dia,
				), null);
				// La deuda del fiado la anota el trigger f_creditodirecto, pero solo para la forma de pago configurada.
				// Sin configurar (crédito reconocido por su nombre) se anota aquí, para que el cupo del cliente funcione.
				if ($fpagos[$pg['id_fpago']]['credito'] && !$config['id_fpago_credito'] && isset($cols['ctacte_cliente'])) {
					$this->q($db, 'INSERT INTO ctacte_cliente (id_cliente, id_venta, monto, pagado) VALUES (?, ?, ?, 0)',
						array($idCliente, $idVenta, $pg['monto']));
				}
			}

			if ($idMesa) {
				// total queda antes del descuento: los informes de garzones calculan total - descuento
				$this->q($db, 'UPDATE cotizacion SET pagado = true, id_venta = ?, id_caja = ?, subtotal = ?, total = ?, descuento = ?,
						neto = ?, iva = ?, por_descuento = ?, monto_descuento = ?, propina_sugerida = ? WHERE id_cotizacion = ?',
					array($idVenta, (int)$caja->id_caja, $subtotal, $subtotal, $descuento, $neto, $iva, $porDescuento, $descuento, $propina, (int)$cotCobro->id_cotizacion));
				$mesaLiberada = true;
				if ($parcial) {
					// Quedan productos: la mesa sigue abierta; si no, el pedido original se cierra vacío
					$mesaLiberada = !$this->recalcularCotizacion($db, (int)$cotMesa->id_cotizacion) && !$this->lineasDeCotizacion($db, (int)$cotMesa->id_cotizacion);
					if ($mesaLiberada) $this->q($db, 'UPDATE cotizacion SET pagado = true, id_venta = ?, id_caja = ? WHERE id_cotizacion = ?', array($idVenta, (int)$caja->id_caja, (int)$cotMesa->id_cotizacion));
				}
				if ($mesaLiberada) $this->desocuparMesa($db, $idMesa);
			} elseif (!$esDelivery) {
				// v1.59.0: la venta directa deja también su pedido, como una mesa ya cobrada (el delivery tiene su propio registro)
				$this->registrarPedidoDirecto($db, $cols, $config, $lineas, $ahora, array(
					'id_venta' => (int)$idVenta, 'id_caja' => (int)$caja->id_caja, 'id_usuario' => (int)$idUsuario, 'id_cliente' => $idCliente,
					'id_lprecio' => $idLprecio, 'id_tdocumento' => $idTdoc, 'subtotal' => $subtotal, 'descuento' => $descuento, 'neto' => $neto,
					'iva' => $iva, 'ila' => $ila, 'por_descuento' => $porDescuento, 'propina' => $propina, 'observacion' => $observacion));
			}
			if ($fac) $this->guardarReceptor($db, $idVenta, (int)$cliente->id_cliente, $fac, $ahora);

			// 18-11-2026: delivery. Pendiente: queda cobrado con esta venta (si otra pantalla lo cobró o anuló, no se vende
			// dos veces). Nuevo: se registra ya cobrado.
			$idDelivery = null;
			if ($pedidoDelivery) {
				$this->q($db, "UPDATE delivery_pedido SET id_venta = ?, total = ?, fecha_estado = now()
					WHERE id_delivery = ? AND id_venta IS NULL AND estado <> 'anulado'",
					array($idVenta, $subtotal - $descuento, $pedidoDelivery['id_delivery']));
				if ($db->affected_rows() !== 1) throw new Exception('Ese delivery ya se cobró o se anuló en otra pantalla', 409);
				$this->guardarDescuentoDelivery($db, $pedidoDelivery['id_delivery'], $descuento);
				$idDelivery = $pedidoDelivery['id_delivery'];
			} elseif ($entregaDelivery) {
				$idDelivery = $this->insertarDelivery($db, $entregaDelivery, array('id_caja' => (int)$caja->id_caja, 'id_usuario' => (int)$idUsuario,
					'id_cliente' => $esPublico ? 0 : $idCliente, 'id_lprecio' => $idLprecio, 'detalle' => $p['detalle'],
					'subtotal' => $subtotalProductos, 'costo_envio' => $costoEnvio, 'total' => $subtotal - $descuento,
					'cobrar_al_entregar' => false, 'id_venta' => $idVenta));
				$this->guardarDescuentoDelivery($db, $idDelivery, $descuento);
			}

			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}

		// Lo nuevo de la factura (dirección, giro, solicitante) queda en la ficha del cliente. Fuera de la transacción:
		// si falla, la venta ya está hecha y solo se registra en el log
		if ($fac && $fac['guardar_ficha']) {
			try {
				$this->load->model('Mclientefactura');
				$this->Mclientefactura->recordar((int)$cliente->id_cliente, $fac);
			} catch (Throwable $e) {
				log_message('error', 'Mcaja: no se guardaron en la ficha los datos de la factura de la venta ' . (int)$idVenta . ': ' . $e->getMessage());
			}
		}

		// La emisión va fuera de la transacción: si Cloud Apps falla, la venta queda pendiente de envío
		$dte = null;
		if ($doc['electronico']) {
			$dte = $this->emitirDte($db, $idVenta);
			if ($dte['ok']) $folio = $dte['folio'];
		}
		return array('id_venta' => $idVenta, 'folio' => $folio, 'total' => $total, 'propina' => $propina,
			'vuelto' => $vuelto, 'documento' => $doc['nombre'], 'dte' => $dte,
			'mesa_liberada' => $idMesa ? !empty($mesaLiberada) : null,
			'comanda' => $idMesa ? array() : (isset($comandaVenta) ? $comandaVenta : array()),
			'observacion' => mb_substr(trim(isset($p['observacion']) ? (string)$p['observacion'] : ''), 0, 200),
			'retira' => $retira,
			'id_delivery' => $idDelivery,
			'delivery_nombre' => $entregaDelivery ? $entregaDelivery['nombre'] : ($pedidoDelivery ? $pedidoDelivery['nombre'] : ''),
			// 18-11-2026: dirección, referencia y teléfono para la comanda del delivery (para el repartidor)
			'delivery_entrega' => $entregaDelivery ? $this->entregaComanda($entregaDelivery) : null);
	}

	/** Valida los productos pedidos y arma las líneas con los precios del servidor. Devuelve [lineas, subtotal, notas]. */
	private function armarLineas($db, $config, $cols, $items, $idLprecio)
	{
		$items = is_array($items) ? $items : array();
		if (!$items) throw new Exception('La venta no tiene productos', 400);
		$ids = array();
		foreach ($items as $it) $ids[] = (int)$it['id_producto'];
		$selVss = isset($cols['producto']['venta_segun_stock']) ? '(p.venta_segun_stock IS TRUE)' : 'false';
		$selFraccion = isset($cols['producto']['permite_porcion']) ? '(p.permite_porcion IS TRUE)' : 'false';
		// 14-11-2026: sin la columna, como el catálogo: un producto sin precio no se vende
		$selSinPrecio = isset($cols['producto']['permitir_venta_sin_precio']) ? '(p.permitir_venta_sin_precio IS TRUE)' : 'false';
		$selMaxAg = self::sqlMaxAgregados(isset($cols['producto']['max_agregados_web']), isset($cols['producto']['varios_agregados_web']));   // v1.30.3 / v1.43.0
		$selMaxEx = isset($cols['producto']['extras_web']) ? '(p.extras_web IS TRUE)' : 'false';   // v1.35.1
		$productos = array();
		$q = "SELECT p.id_producto, p.nombre_producto, COALESCE(p.id_receta, 0) AS id_receta, COALESCE(p.id_bodega, 0) AS id_bodega,
				COALESCE(NULLIF(dl.total, 0), p.precio_bruto, 0) AS precio, $selVss AS segun_stock, $selFraccion AS fraccion,
				$selSinPrecio AS sin_precio_ok, $selMaxAg AS max_agregados, $selMaxEx AS extras,
				" . $this->sqlExento($db, 'p') . " AS exento
			FROM producto p
			LEFT JOIN detalle_lprecio dl ON dl.id_producto = p.id_producto AND dl.id_lprecio = ?
			WHERE p.vigente IS TRUE AND p.id_producto IN (" . implode(',', array_map('intval', $ids)) . ")";
		foreach ($this->q($db, $q, array($idLprecio))->result() as $r) {
			$productos[(int)$r->id_producto] = $r;
		}
		$agregadosPorMaestro = array();
		foreach ($this->agregados($db, null) as $a) {
			$agregadosPorMaestro[(int)$a->id_producto_maestro][(int)$a->id_agregado] = $a;
		}
		// v1.35.1: extras con cobro (por producto) y máximo por categoría, cada uno con su casilla en Configuraciones
		$maxCat = !empty($config['agregados_categorias']) ? (int)$config['max_categoria_agregados'] : 0;
		// 05-12-2026: topes y mínimos por producto y categoría (producto_categoria_agregado_web)
		$reglasAg = $this->reglasAgregados($db);
		$nombresCatAg = array();
		foreach ($this->categoriasAgregados($db) as $kc => $vc) $nombresCatAg[$kc] = $vc['nombre'];

		$lineas = array();
		$notas = array();
		$comanda = array();   // lo que sale en cocina/barra: armado aquí con los nombres de la base, no los del navegador
		$subtotal = 0;
		$menus = $this->menus($db);   // v1.24.0
		$sushis = $this->sushis($db);   // v1.25.0
		foreach ($items as $it) {
			$id = (int)$it['id_producto'];
			$cantidad = round((float)$it['cantidad'], 3);
			if (!isset($productos[$id])) throw new Exception('El producto ' . $id . ' no existe o no está vigente', 400);
			$prod = $productos[$id];
			if ($cantidad <= 0) throw new Exception('Cantidad inválida para ' . $prod->nombre_producto, 400);
			// 14-11-2026 (QA): el catálogo de la Caja ya escondía los productos sin precio, pero el servidor los vendía a $0
			// si llegaban igual (venta armada a mano, o el precio se borró con la pantalla abierta). Solo pasan los marcados
			// "permitir venta sin precio" en el producto.
			if ((float)$prod->precio <= 0 && !($prod->sin_precio_ok === 't' || $prod->sin_precio_ok === true)) {
				throw new Exception($prod->nombre_producto . ' no tiene precio en esta lista de precios: asígnale uno en Lista de Precios antes de venderlo', 400);
			}
			// Solo los productos fraccionables (por kilo, porción) aceptan decimales: si no, una cantidad como 0,001
			// dejaría el producto en $0 sin pasar por el descuento ni su autorización
			$fraccion = $prod->fraccion === 't' || $prod->fraccion === true;
			if (!$fraccion && abs($cantidad - round($cantidad)) > 0.0001) {
				throw new Exception($prod->nombre_producto . ' se vende por unidad: la cantidad debe ser un número entero', 400);
			}
			if ($cantidad > 9999) throw new Exception('Cantidad demasiado alta para ' . $prod->nombre_producto, 400);
			$segunStock = $prod->segun_stock === 't' || $prod->segun_stock === true;
			// Los agregados siguen al producto: si el producto es exento, su línea completa lo es
			$exento = $prod->exento === 't' || $prod->exento === true;

			// v1.24.0: MENÚ. La línea del menú (su precio) y una línea por cada producto elegido: en $0 o con su costo
			// adicional de venta. Cada producto elegido sale en la comanda de su destino (cocina, barra…) con el nombre
			// del menú; la línea del menú no sale en la comanda.
			// v1.24.1: un pedido que no trae "menu" (la app móvil actual no conoce los menús) vende el menú como un producto,
			// igual que antes; la Caja web siempre lo manda (lo elegido) y ahí se valida
			// v1.25.0: PROMO DE SUSHI. Igual que el menú: la línea de la promo (su precio, no sale en la comanda) y por cada
			// grupo una línea por producto (envoltorio, base y rellenos) con cantidad = piezas y su valor adicional por pieza;
			// los extras, una línea cada uno. Todas apuntan a la promo (es_detalle_menu), así mesas, cobros por partes y
			// anulaciones las mueven juntas. A cocina va una línea por grupo ("10 x PANKO: Pollo, Palta..."), en la impresora
			// de la promo. Un pedido sin "sushi" (app móvil, POS de escritorio) vende la promo como un producto, igual que antes.
			if (isset($sushis[$id]) && array_key_exists('sushi', $it)) {
				if (!empty($it['agregados'])) throw new Exception($prod->nombre_producto . ' es una promo de sushi: los extras se eligen dentro de la promo', 400);
				$sel = $this->eleccionSushi($sushis[$id], $it['sushi'], $prod->nombre_producto);
				$nota = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', isset($it['nota']) ? (string)$it['nota'] : '')), 0, 150);
				$bodegaCaja = !empty($config['id_bodega_caja']) ? (int)$config['id_bodega_caja'] : 0;   // 05-12-2026: ver bodegaLinea()
				$unitario = (int)round((float)$prod->precio);
				// v1.32.1 (pedido del usuario): precio según el envoltorio (solo por roll). Cada roll va en su línea con el precio
				// de su envoltorio (el más caro si lleva varios), sin sumar lo adicional de rellenos ni bases; un roll cuyo
				// envoltorio no tiene precio lleva su parte del precio de la promo. La línea de la promo queda en $0.
				$porEnv = !empty($sushis[$id]['precio_envoltorio']);
				$preciosGrupo = $porEnv ? self::preciosRollSushi($sushis[$id], $sel['grupos'], $unitario) : array();
				if ($porEnv) $unitario = 0;
				$bruto = (int)round($unitario * $cantidad);
				$subtotal += $bruto;
				$idxPromo = count($lineas);
				$lineas[] = array(
					'id_producto' => $id, 'nombre' => $prod->nombre_producto, 'cantidad' => $cantidad,
					'unitario' => $unitario, 'bruto' => $bruto, 'id_agregado' => 0, 'nota' => $nota, 'segun_stock' => $segunStock,
					'recetas' => array(array((int)$prod->id_receta, $this->bodegaLinea($config, (int)$prod->id_bodega))), 'exento' => $exento,
					'es_menu' => true, 'id_menu' => 0,
					'promo_sushi' => true, 'id_producto_promo' => $id,   // v1.45.0: se graba con sus marcas y unida a su promo (id_detalle_promo_padre_web)
				);
				$hijo = function ($o, $cant, $notaLinea, $imprimir) use (&$lineas, &$subtotal, $exento, $id, $idxPromo, $bodegaCaja, $config) {
					$b = (int)round($o['valor'] * $cant);
					$o['valor'] = is_float($o['valor']) ? (int)round($o['valor']) : $o['valor'];   // v1.32.1: unitario entero (el total ya va exacto)
					$subtotal += $b;
					$lineas[] = array(
						'id_producto' => $o['id_producto'], 'nombre' => $o['nombre'], 'cantidad' => $cant,
						'unitario' => $o['valor'], 'bruto' => $b, 'id_agregado' => 0, 'nota' => mb_substr($notaLinea, 0, 250),
						'segun_stock' => false, 'recetas' => array(array($o['id_receta'], $this->bodegaLinea($config, (int)$o['id_bodega']))),
						'exento' => $exento, 'ila_de' => $id,
						'es_detalle_menu' => true, 'id_menu' => 0, 'del_menu' => $idxPromo, 'imprimir' => $imprimir,
						'promo_sushi' => true, 'id_producto_promo' => $id,   // v1.45.0
					);
				};
				$resumen = array();
				// v1.26.0: promo por roll: cada línea del grupo va con la cantidad de rolls (no de piezas) y su valor por roll;
				// en cocina sale "2 x ROLL PANKO" y el mensaje empieza con "Roll:" (también en anulaciones y reenvíos)
				$porRol = $sushis[$id]['modo'] === 'rol';
				// v1.26.1: cada roll (grupo) puede llevar su nota; la nota de la promo completa va UNA sola vez, en el primero
				foreach ($sel['grupos'] as $ng => $g) {
					$cantGrupo = round($cantidad * ($porRol ? $g['rolls'] : $g['piezas']), 3);
					$nombresRellenos = array_map(function ($o) { return $o['nombre']; }, $g['rellenos']);
					$titulo = $g['envoltorios'] ? implode(' + ', array_map(function ($o) { return $o['nombre']; }, $g['envoltorios']))
						: ($g['base'] ? $g['base']['nombre'] : $nombresRellenos[0]);
					$nombresBases = implode(' + ', array_map(function ($o) { return $o['nombre']; }, $g['bases']));   // v1.32.1: varias bases
					$desc = ($porRol ? 'Roll: ' : '') . ($nombresRellenos ? implode(', ', $nombresRellenos) : 'Sin relleno') . ($g['bases'] ? ' · Base ' . $nombresBases : '');
					// La primera línea del grupo lleva la descripción completa y es la que sale en comandas, reenvíos y anulaciones
					$partes = array();
					foreach ($g['envoltorios'] as $o) $partes[] = $o;   // v1.32.0: varios envoltorios
					foreach ($g['bases'] as $o) $partes[] = $o;
					foreach ($g['rellenos'] as $o) $partes[] = $o;
					// v1.32.1: precio según el envoltorio: el primer producto del roll lleva el precio del roll; los demás, $0
					if ($porEnv) {
						foreach ($partes as $k => $o) $partes[$k]['valor'] = 0;
						$partes[0]['valor'] = $g['rolls'] > 0 ? $preciosGrupo[$ng] / $g['rolls'] : $preciosGrupo[$ng];
					}
					$notaG = $g['nota'] !== '' ? ' · Nota: ' . $g['nota'] : '';
					$notaPromo = $ng === 0 && $nota !== '' ? ' · Nota promo: ' . $nota : '';
					// Lo guardado en la línea (sale así en reenvíos y anulaciones)
					foreach ($partes as $k => $o) $hijo($o, $cantGrupo, $k === 0 ? $desc . $notaG . ' (' . $prod->nombre_producto . $notaPromo . ')' : '', $k === 0);
					$comanda[] = array('id_producto' => $id, 'nombre' => ($porRol ? 'Roll ' : '') . $titulo, 'cantidad' => $cantGrupo,
						// el nombre ya dice "Roll": la nota sin el "Roll:" del principio
						'nota' => ($porRol ? mb_substr($desc, 6) : $desc) . $notaG . ' (' . $prod->nombre_producto . $notaPromo . ')', 'agregados' => array());
					$resumen[] = ($porRol ? $g['rolls'] . ($g['rolls'] === 1 ? ' roll ' : ' rolls ') : $g['piezas'] . ' ') . $titulo
						. ' (' . ($porRol ? mb_substr($desc, 6) : $desc) . $notaG . ')';
				}
				// v1.32.0: las salsas, igual que los extras (cada una es una línea y sale en la comanda de la promo)
				foreach (array('extras' => 'Extra de ', 'salsas' => 'Salsa de ') as $clave => $pref) {
					foreach ($sel[$clave] as $par) {
						list($o, $q) = $par;
						$cantExtra = round($cantidad * $q, 3);
						$hijo($o, $cantExtra, $pref . $prod->nombre_producto, true);
						$comanda[] = array('id_producto' => $id, 'nombre' => $o['nombre'], 'cantidad' => $cantExtra,
							'nota' => $pref . $prod->nombre_producto, 'agregados' => array());
						$resumen[] = ($q > 1 ? $q . ' ' : '') . $o['nombre'];
					}
				}
				$notas[] = $prod->nombre_producto . ': ' . implode('; ', $resumen) . ($nota !== '' ? ' (' . $nota . ')' : '');
				continue;
			}

			if (isset($menus[$id]) && array_key_exists('menu', $it)) {
				if (!empty($it['agregados'])) throw new Exception($prod->nombre_producto . (empty($menus[$id]['promo']) ? ' es un menú' : ' es una promo') . ': no lleva agregados', 400);
				$elegidosMenu = $this->eleccionMenu($menus[$id], isset($it['menu']) ? $it['menu'] : array(), $prod->nombre_producto);
				$nota = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', isset($it['nota']) ? (string)$it['nota'] : '')), 0, 150);
				$bodega = $this->bodegaLinea($config, (int)$prod->id_bodega);   // 05-12-2026: caja, producto o sucursal
				$unitario = (int)round((float)$prod->precio);
				$bruto = (int)round($unitario * $cantidad);
				$subtotal += $bruto;
				$idxMenu = count($lineas);
				$lineas[] = array(
					'id_producto' => $id, 'nombre' => $prod->nombre_producto, 'cantidad' => $cantidad,
					'unitario' => $unitario, 'bruto' => $bruto, 'id_agregado' => 0, 'nota' => $nota, 'segun_stock' => $segunStock,
					'recetas' => array(array((int)$prod->id_receta, $bodega)), 'exento' => $exento,
					'es_menu' => true, 'id_menu' => (int)$menus[$id]['id_menu'],
					'promo' => !empty($menus[$id]['promo']),   // v1.41.0: promo normal: la unión va en id_detalle_promo_padre_web
				);
				$etiqueta = 'Menú: ' . $prod->nombre_producto . ($nota !== '' ? ' · ' . $nota : '');
				$nombresMenu = array();
				foreach ($elegidosMenu as $par) {
					list($o, $q) = $par;
					$notaComp = isset($par[2]) ? $par[2] : '';   // v1.39.7
					$cantComp = round($cantidad * $q, 3);
					$brutoComp = (int)round($o['adicional'] * $cantComp);
					$subtotal += $brutoComp;
					$lineas[] = array(
						'id_producto' => $o['id_producto'], 'nombre' => $o['nombre'], 'cantidad' => $cantComp,
						'unitario' => $o['adicional'], 'bruto' => $brutoComp, 'id_agregado' => 0, 'nota' => $notaComp,
						'segun_stock' => false,
						'recetas' => array(array($o['id_receta'], $this->bodegaLinea($config, (int)$o['id_bodega']))),
						'exento' => $exento, 'ila_de' => $id,
						'es_detalle_menu' => true, 'id_menu' => (int)$menus[$id]['id_menu'], 'del_menu' => $idxMenu,
						'imprimir' => $o['imprimir'],   // "Imprimir" del producto en el menú (no sale en comandas ni anulaciones)
						'promo' => !empty($menus[$id]['promo']), 'id_producto_promo' => $id,   // v1.41.0
					);
					$nombresMenu[] = ($q > 1 ? $q . ' ' : '') . $o['nombre'] . ($notaComp !== '' ? ' (' . $notaComp . ')' : '');
					if ($o['imprimir'] && !empty($menus[$id]['promo'])) {
						// v1.69.2 (pedido del usuario: "no debe decir eso de menú"): el producto de una promo normal va con su
						// promo; en cada impresora sale "2 x PROMO" y sus productos debajo, como agregados (Caja::datosComanda)
						$comanda[] = array('id_producto' => $o['id_producto'], 'nombre' => $o['nombre'], 'cantidad' => $cantComp,
							'nota' => $notaComp, 'agregados' => array(),
							'promo' => $prod->nombre_producto, 'promo_grupo' => 'v' . $idxMenu, 'promo_cantidad' => $cantidad, 'promo_nota' => $nota);
					} elseif ($o['imprimir']) {
						$comanda[] = array('id_producto' => $o['id_producto'], 'nombre' => $o['nombre'], 'cantidad' => $cantComp,
							'nota' => ($notaComp !== '' ? $notaComp . ' · ' : '') . $etiqueta, 'agregados' => array());
					}
				}
				$notas[] = $prod->nombre_producto . ($nombresMenu ? ': ' . implode(', ', $nombresMenu) : '') . ($nota !== '' ? ' (' . $nota . ')' : '');
				continue;
			}

			$elegidos = array();
			foreach ((isset($it['agregados']) && is_array($it['agregados']) ? $it['agregados'] : array()) as $idAg) {
				if (!isset($agregadosPorMaestro[$id][(int)$idAg])) {
					throw new Exception('Un agregado de ' . $prod->nombre_producto . ' ya no está disponible', 400);
				}
				$elegidos[(int)$idAg] = $agregadosPorMaestro[$id][(int)$idAg];
			}
			$elegidos = array_values($elegidos);
			// v1.24.3: sin límite de agregados por producto (pedido del usuario; antes Configuraciones > Máximo de agregados).
			// Solo un tope técnico alto para que una venta armada a mano no traiga cientos.
			if (count($elegidos) > 100) throw new Exception('Demasiados agregados en ' . $prod->nombre_producto, 400);
			// v1.30.3 (pedido del usuario): máximo de agregados de ese producto (Carta > Agregados); 0 = sin límite
			// v1.35.1 (pedido del usuario): con "Extras con cobro" en el producto, los que caben en el máximo (total o de su
			// categoría) van sin costo y los que pasan van como extra cobrando el valor de su agregado
			$modoEx = self::modoExtras($config, $prod->extras === 't' || $prod->extras === true, (int)$prod->max_agregados);
			// 05-12-2026: cuántos agregados de cada categoría ofrece este producto (para no exigir un mínimo imposible)
			$dispCat = array();
			foreach ((isset($agregadosPorMaestro[$id]) ? $agregadosPorMaestro[$id] : array()) as $aDisp) {
				$cD = (int)$aDisp->id_categoria;
				if ($cD > 0) $dispCat[$cD] = (isset($dispCat[$cD]) ? $dispCat[$cD] : 0) + 1;
			}
			$idsExtra = self::revisarAgregadosElegidos($prod->nombre_producto, $elegidos, isset($it['extras']) ? $it['extras'] : array(),
				(int)$prod->max_agregados, $maxCat, (int)$config['max_extras_agregados'], $modoEx,
				isset($reglasAg[$id]) ? $reglasAg[$id] : array(), $this->exigirMinimos && (int)$prod->max_agregados !== 0, $dispCat, $nombresCatAg);
			$valorDe = function ($a) use ($idsExtra, $modoEx) {
				if (!$modoEx) return (int)$a->valor;
				return in_array((int)$a->id_agregado, $idsExtra, true) ? (int)$a->valor : 0;
			};

			// 19-11-2026: la nota del producto llega hasta 150 caracteres, para que en la misma fila quepa el mensaje de su
			// primer agregado (detalle_cotizacion.mensaje es de 250; antes se cortaba a 200 y en el reenvío se perdía)
			$nota = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', isset($it['nota']) ? (string)$it['nota'] : '')), 0, 150);
			// 19-11-2026: mensaje de cada agregado (ej. Palta: sin sal), sale en la comanda junto al agregado
			$notasAg = array();
			foreach ((isset($it['notas_agregados']) && is_array($it['notas_agregados']) ? $it['notas_agregados'] : array()) as $idAg => $t) {
				$t = is_scalar($t) ? mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$t)), 0, 60) : '';
				if ($t !== '') $notasAg[(int)$idAg] = $t;
			}
			$notaDe = function ($a) use ($notasAg) {
				return isset($notasAg[(int)$a->id_agregado]) ? $notasAg[(int)$a->id_agregado] : '';
			};
			$nombres = array();
			foreach ($elegidos as $a) $nombres[] = '+' . $a->nombre_producto . ($notaDe($a) !== '' ? ' (' . $notaDe($a) . ')' : '');
			if ($nota !== '' || $nombres) {
				$notas[] = $prod->nombre_producto . ($nombres ? ' ' . implode(' ', $nombres) : '') . ($nota !== '' ? ': ' . $nota : '');
			}

			$comanda[] = array('id_producto' => $id, 'nombre' => $prod->nombre_producto, 'cantidad' => $cantidad, 'nota' => $nota,
				'agregados' => array_map(function ($a) use ($notaDe) { return $a->nombre_producto . ($notaDe($a) !== '' ? ' » ' . $notaDe($a) : ''); }, $elegidos));
			// Bodega de la caja (Control de cajas); sin bodega en la caja, la de cada producto (como antes).
			// 05-12-2026 (multisucursal): si la del producto es de otra sucursal, la bodega de venta de la sucursal
			$bodega = $this->bodegaLinea($config, (int)$prod->id_bodega);
			// v1.42.0 (pedido del usuario: "como el menú, pero con sus propias tablas"):
			//  - 1 agregado: como siempre, en id_agregado de la fila del producto (su valor y su receta van en esa fila);
			//  - VARIOS: la fila del producto queda SIN id_agregado y marcada es_con_agregados_web; CADA agregado (también el
			//    1.º) va en su fila marcada es_agregado_web, unido al producto en detalle_agregado_web (orden, mensaje, valor).
			if (count($elegidos) <= 1) {
				$primero = $elegidos ? $elegidos[0] : null;
				// El agregado va en la misma fila del producto: su mensaje se guarda junto al del producto
				$notaFila = $nota;
				if ($primero && $notaDe($primero) !== '') {
					// El mensaje del agregado siempre cabe entero: si no alcanza, se acorta la nota del producto (250 = la columna)
					$sufijo = $primero->nombre_producto . ': ' . $notaDe($primero);
					$cabe = max(0, 250 - mb_strlen($sufijo) - 3);
					$notaFila = $nota !== '' ? mb_substr($nota, 0, $cabe) . ' | ' . $sufijo : mb_substr($sufijo, 0, 250);
				}
				$unitario = (int)round((float)$prod->precio) + ($primero ? $valorDe($primero) : 0);
				$bruto = (int)round($unitario * $cantidad);
				$subtotal += $bruto;
				$recetas = array(array((int)$prod->id_receta, $bodega));
				if ($primero) $recetas[] = array((int)$primero->id_receta, $bodega);
				$lineas[] = array(
					'id_producto' => $id, 'nombre' => $prod->nombre_producto, 'cantidad' => $cantidad,
					'unitario' => $unitario, 'bruto' => $bruto, 'id_agregado' => $primero ? (int)$primero->id_producto : 0,
					'nota' => $notaFila, 'segun_stock' => $segunStock, 'recetas' => $recetas, 'exento' => $exento,
				);
				continue;
			}
			$unitario = (int)round((float)$prod->precio);
			$bruto = (int)round($unitario * $cantidad);
			$subtotal += $bruto;
			$idxProd = count($lineas);
			$lineas[] = array(
				'id_producto' => $id, 'nombre' => $prod->nombre_producto, 'cantidad' => $cantidad,
				'unitario' => $unitario, 'bruto' => $bruto, 'id_agregado' => 0,
				'nota' => $nota, 'segun_stock' => $segunStock, 'recetas' => array(array((int)$prod->id_receta, $bodega)), 'exento' => $exento,
				'con_hijos' => true,        // en la mesa, sus agregados apuntan a esta fila
				'con_agregados' => true,    // v1.42.0: es_con_agregados_web
			);
			foreach (array_values($elegidos) as $kAg => $a) {
				$bruto = (int)round($valorDe($a) * $cantidad);
				$subtotal += $bruto;
				$lineas[] = array(
					'id_producto' => (int)$a->id_producto, 'nombre' => $a->nombre_producto, 'cantidad' => $cantidad,
					'unitario' => $valorDe($a), 'bruto' => $bruto, 'id_agregado' => 0, 'nota' => $notaDe($a),
					'segun_stock' => $segunStock, 'recetas' => array(array((int)$a->id_receta, $this->bodegaLinea($config, (int)$a->id_bodega))),
					'exento' => $exento,
					'ila_de' => $id,   // v1.20.0: el agregado lleva el ILA de su producto, igual que el exento
					'del_menu' => $idxProd,   // índice de su producto (para unirlo al grabar)
					'agregado_de' => array('orden' => $kAg + 1, 'mensaje' => $notaDe($a), 'valor' => $valorDe($a)),   // es_agregado_web + detalle_agregado_web
				);
			}
		}
		return array($lineas, $subtotal, $notas, $comanda);
	}

	/**
	 * Reintenta la emisión de un documento electrónico pendiente.
	 * 10-12-2026: $db y $origen opcionales para el reintento automático de la consola (DteCli, sin sesión: pasa la base y
	 * 'automatico'). Desde la Caja se llama como antes (base de la sesión, origen 'reenvio').
	 */
	public function reenviarDte($idVenta, $db = null, $origen = 'reenvio', $buscarLibre = false)
	{
		$db = $db ?: $this->conexion();
		$origen = $origen === 'automatico' ? 'automatico' : 'reenvio';
		$v = $this->q($db, 'SELECT v.id_venta, COALESCE(v.folio_dte, 0) AS folio_dte, COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido,
				COALESCE(td.cod_sii, 0) AS cod_sii, v.nombre_computador
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE v.id_venta = ?', array((int)$idVenta))->row();
		if (!$v || $v->nombre_computador !== self::COMPUTADOR) throw new Exception('Venta no encontrada', 404);
		if (!in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS)) throw new Exception('No es un documento electrónico', 400);
		if ((int)$v->folio_dte > 0) throw new Exception('El documento ya fue emitido', 409);
		if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('La venta está anulada', 409);
		// Dos reenvíos a la vez (dos pestañas o cajas) emitirían dos documentos: solo uno puede estar enviando
		$lock = $this->q($db, 'SELECT pg_try_advisory_lock(?, ?) AS ok', array(self::LOCK_DTE, (int)$idVenta))->row();
		if (!$lock || ($lock->ok !== 't' && $lock->ok !== true)) throw new Exception('Este documento ya se está enviando, espera unos segundos', 409);
		try {
			// Pudo emitirse mientras se esperaba
			$f = $this->q($db, 'SELECT COALESCE(folio_dte, 0) AS f FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
			if ($f && (int)$f->f > 0) throw new Exception('El documento ya fue emitido', 409);
			// v1.108.2: si el número interno de ahora nunca se emitió (solo rechazos por "repetido", o recién puesto en Folio 0),
			// se busca el siguiente libre. Si alguna vez quedó sin respuesta, no: "repetido" podría ser él mismo ya emitido.
			if (!$buscarLibre) $buscarLibre = $this->numeroInternoSinEmitir($db, (int)$idVenta);
			if ($buscarLibre) $this->prepararBaseRecienSubida($db, (int)$idVenta);   // v1.114.0
			$r = $buscarLibre ? $this->emitirBuscandoNumeroLibre($db, (int)$idVenta, $origen)
				: $this->dte()->emitir($db, (int)$idVenta, null, $origen);   // v1.61.0: queda en el registro como reenvío (o automático)
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
		if (!$r['ok']) throw new Exception('No se pudo emitir: ' . $r['mensaje'], 502);
		return $r;
	}

	/** v1.107.0: ¿el último error es "ese número interno ya se envió antes en este terminal" (Mdte, duplicado sin timbre)? */
	public static function esNumeroRepetidoDte($motivo)
	{
		return stripos((string)$motivo, 'ya se envió antes en este terminal') !== false;
	}

	/**
	 * v1.107.0 (pedido del usuario: "no quiero anularlas ... ponerle folio 0 y reenviarlas para que tome el nuevo folio y
	 * idseq"): una boleta pendiente cuyo número interno (el id de la venta) ya lo usó otro sistema en el mismo terminal
	 * (el POS del local, con la base copiada) recibe un número interno nuevo del contador de ventas y se reenvía con él.
	 * La venta, su folio 0, sus productos, pagos y stock no cambian: solo el número que va al proveedor
	 * (venta.folio_interno_web, que Mdte usa también en los reintentos). Solo si el último rechazo fue ese: si quedó
	 * pendiente por otra causa (ej. sin respuesta) pudo emitirse con el número de antes, y renumerarla la duplicaría.
	 */
	public function renumerarYReenviarDte($idVenta)
	{
		$db = $this->conexion();
		$cv = $this->columnas($db, array('venta'));
		if (empty($cv['venta']['folio_interno_web'])) {
			throw new Exception('Falta actualizar la base (migración 20261222100000_venta_folio_interno_web): entra de nuevo o aplícala en Configuraciones > Migraciones.', 409);
		}
		$v = $this->q($db, 'SELECT v.id_venta, COALESCE(v.folio_dte, 0) AS folio_dte, COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido,
				COALESCE(td.cod_sii, 0) AS cod_sii, v.nombre_computador, COALESCE(v.folio_interno_web, 0) AS antes
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE v.id_venta = ?', array((int)$idVenta))->row();
		if (!$v || $v->nombre_computador !== self::COMPUTADOR) throw new Exception('Venta no encontrada', 404);
		if (!in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS)) throw new Exception('No es un documento electrónico', 400);
		if ((int)$v->folio_dte > 0) throw new Exception('El documento ya fue emitido', 409);
		if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('La venta está anulada', 409);
		$motivo = $this->ultimoErrorDte($db, array((int)$idVenta));
		if (!self::esNumeroRepetidoDte($motivo[(int)$idVenta] ?? '')) {
			throw new Exception('Solo se renumera un documento que el proveedor rechazó por número interno repetido. Usa Reenviar.', 409);
		}
		$lock = $this->q($db, 'SELECT pg_try_advisory_lock(?, ?) AS ok', array(self::LOCK_DTE, (int)$idVenta))->row();
		if (!$lock || ($lock->ok !== 't' && $lock->ok !== true)) throw new Exception('Este documento ya se está enviando, espera unos segundos', 409);
		try {
			$f = $this->q($db, 'SELECT COALESCE(folio_dte, 0) AS f FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
			if ($f && (int)$f->f > 0) throw new Exception('El documento ya fue emitido', 409);
			// Del mismo contador de las ventas: ninguna venta nueva usará este número (queda un hueco en los N° de venta)
			$seq = $this->q($db, "SELECT pg_get_serial_sequence('public.venta', 'id_venta') AS s")->row();
			$nuevo = $this->q($db, $seq && $seq->s ? 'SELECT nextval(?::regclass) AS n' : "SELECT nextval('venta_id_venta_seq') AS n",
				$seq && $seq->s ? array($seq->s) : array())->row();
			$nuevo = $nuevo ? (int)$nuevo->n : 0;
			if ($nuevo <= (int)$idVenta) throw new Exception('El contador de ventas está más atrás que esta venta: súbelo antes de renumerar.', 409);
			$this->q($db, 'UPDATE venta SET folio_interno_web = ? WHERE id_venta = ?', array($nuevo, (int)$idVenta));
			log_message('info', sprintf('Caja web DTE venta %d: renumerada para el proveedor %d -> %d', (int)$idVenta, (int)$v->antes ?: (int)$idVenta, $nuevo));
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
		$r = $this->reenviarDte((int)$idVenta, null, 'reenvio', true);   // v1.108.2: si el número nuevo también estaba usado, sigue con el próximo libre
		$r['numero_interno'] = $nuevo;
		return $r;
	}

	// ====================== v1.108.0: Consultas > Facturación ======================

	/** Tipos de documento tributario (cod_sii > 10) para el filtro de Consultas > Facturación. */
	public function tiposDocumentoFacturacion()
	{
		$db = $this->conexion();
		return $this->q($db, 'SELECT id_tdocumento, nombre_tdocumento, COALESCE(cod_sii, 0) AS cod_sii FROM tdocumento
			WHERE COALESCE(cod_sii, 0) > 10 ORDER BY nombre_tdocumento')->result_array();
	}

	/**
	 * v1.108.0 (pedido del usuario): documentos tributarios de un rango de fechas, de todas las cajas, con lo que se puede
	 * hacer con cada uno en Consultas > Facturación (Folio 0, Reenviar, Anular). Solo el listado: sin detalle de productos.
	 * $idTdocumento 0 = todos los tipos. Hasta 2.000 filas.
	 */
	public function documentosFacturacion($desde, $hasta, $idTdocumento)
	{
		$db = $this->conexion();
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$docs = $this->q($db, "SELECT v.id_venta, v.id_caja, td.nombre_tdocumento, COALESCE(td.cod_sii, 0) AS cod_sii,
				COALESCE(v.folio, 0) AS folio, COALESCE(v.folio_dte, 0) AS folio_dte, v.total,
				to_char(v.fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS fecha,
				(COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS anulada,
				(COALESCE(td.cod_sii, 0) $enElec) AS electronico,
				(v.nombre_computador = ?) AS web,
				COALESCE((SELECT c.cerrada IS TRUE FROM caja c WHERE c.id_caja = v.id_caja), true) AS caja_cerrada
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			WHERE COALESCE(td.cod_sii, 0) > 10 AND v.fecha_transaccion >= ?::date AND v.fecha_transaccion < ?::date + 1
				AND (? = 0 OR v.id_tdocumento = ?)
			ORDER BY v.fecha_transaccion DESC, v.id_venta DESC
			LIMIT 2000", array(self::COMPUTADOR, $desde, $hasta, (int)$idTdocumento, (int)$idTdocumento))->result_array();
		$b = function ($x) { return $x === 't' || $x === true; };
		$pend = array();
		foreach ($docs as &$d) {
			foreach (array('id_venta', 'id_caja', 'cod_sii', 'folio', 'folio_dte') as $k) $d[$k] = (int)$d[$k];
			$d['total'] = (int)round((float)$d['total']);
			foreach (array('anulada', 'electronico', 'web', 'caja_cerrada') as $k) $d[$k] = $b($d[$k]);
			$pendiente = $d['electronico'] && !$d['anulada'] && $d['folio_dte'] === 0;
			if ($pendiente) $pend[] = $d['id_venta'];
			$d['estado'] = $d['anulada'] ? 'Anulado' : ($pendiente ? 'Pendiente de envío' : 'Emitido');
			// El folio que se ve: el del SII (o el de la venta, en los no electrónicos)
			$d['folio_ver'] = $d['folio_dte'] > 0 ? $d['folio_dte'] : $d['folio'];
			// Qué se puede hacer (y por qué no, para el aviso de la pantalla)
			$d['no_folio0'] = $d['anulada'] ? 'Está anulado' : (!$d['electronico'] ? 'No es un documento electrónico'
				: (!$d['web'] ? 'Lo emitió el POS: se corrige allá' : ''));
			$d['no_reenviar'] = $d['no_folio0'] !== '' ? $d['no_folio0'] : ($pendiente ? '' : 'Ya tiene folio del SII: usa Folio 0 primero');
			$d['no_anular'] = $d['anulada'] ? 'Ya está anulado' : ($d['caja_cerrada'] ? 'Su caja ya está cerrada' : (!$d['web'] ? 'Lo emitió el POS: se anula allá'
				: ($d['electronico'] && $d['folio_dte'] > 0 ? 'Ya está emitido en el SII: usa Devolver en la Caja (nota de crédito)' : '')));
		}
		unset($d);
		$motivos = $this->ultimoErrorDte($db, $pend);
		foreach ($docs as &$d) $d['motivo_dte'] = isset($motivos[$d['id_venta']]) ? $motivos[$d['id_venta']] : '';
		unset($d);
		return $docs;
	}

	/**
	 * v1.108.0 (pedido del usuario: "hay veces que falla por parte del SII, el documento toma folio pero queda pendiente
	 * de envío, y al reenviarlo da error que el folio ya fue emitido ... poder seleccionar el documento, ponerle folio 0 y
	 * reenviarlo"): deja el documento sin folio (folio, folio_dte, timbre y track ID en 0) y le da un número interno nuevo
	 * del contador de ventas (venta.folio_interno_web), para que el proveedor lo reciba como documento nuevo y le entregue
	 * otro folio al reenviarlo. La venta (productos, pagos, stock, caja) no cambia. El folio anterior queda en el registro
	 * de envíos (dte_envio_web, origen 'folio0') y en el log. Si ese folio sí quedó en el SII, quedarán dos documentos:
	 * la pantalla lo advierte antes de confirmar.
	 */
	public function folioCeroDte($idVenta, $idUsuario)
	{
		$db = $this->conexion();
		$cv = $this->columnas($db, array('venta', 'dte_envio_web', 'documento_electronico'));
		if (empty($cv['venta']['folio_interno_web'])) {
			throw new Exception('Falta actualizar la base (migración 20261222100000_venta_folio_interno_web): entra de nuevo o aplícala en Configuraciones > Migraciones.', 409);
		}
		$v = $this->q($db, 'SELECT v.id_venta, COALESCE(v.folio, 0) AS folio, COALESCE(v.folio_dte, 0) AS folio_dte, COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido,
				COALESCE(td.cod_sii, 0) AS cod_sii, v.nombre_computador, COALESCE(v.folio_interno_web, 0) AS interno
			FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE v.id_venta = ?', array((int)$idVenta))->row();
		if (!$v) throw new Exception('Documento no encontrado', 404);
		if ($v->nombre_computador !== self::COMPUTADOR) throw new Exception('Este documento lo emitió el POS: se corrige allá', 409);
		if (!in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS)) throw new Exception('No es un documento electrónico', 400);
		if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('El documento está anulado', 409);
		// Mismo bloqueo que el envío: si se está enviando en este momento, no se toca
		$lock = $this->q($db, 'SELECT pg_try_advisory_lock(?, ?) AS ok', array(self::LOCK_DTE, (int)$idVenta))->row();
		if (!$lock || ($lock->ok !== 't' && $lock->ok !== true)) throw new Exception('Este documento se está enviando en este momento, espera unos segundos', 409);
		try {
			$seq = $this->q($db, "SELECT pg_get_serial_sequence('public.venta', 'id_venta') AS s")->row();
			$n = $this->q($db, $seq && $seq->s ? 'SELECT nextval(?::regclass) AS n' : "SELECT nextval('venta_id_venta_seq') AS n",
				$seq && $seq->s ? array($seq->s) : array())->row();
			$nuevo = $n ? (int)$n->n : 0;
			if ($nuevo <= (int)$idVenta) throw new Exception('El contador de ventas está más atrás que este documento: súbelo antes de dejarlo en folio 0.', 409);
			$antes = max((int)$v->folio_dte, (int)$v->folio);
			$db->trans_begin();
			try {
				$this->q($db, 'UPDATE venta SET folio = 0, folio_dte = 0, trackid_dte = 0, ted_dte = NULL, folio_interno_web = ? WHERE id_venta = ?',
					array($nuevo, (int)$idVenta));
				if (isset($cv['documento_electronico']['id_venta'])) {
					$this->q($db, 'UPDATE documento_electronico SET folio = 0, enviado = false WHERE id_venta = ?', array((int)$idVenta));
				}
				if (isset($cv['dte_envio_web']['respuesta'])) {
					$u = $this->q($db, 'SELECT nombre_usuario FROM usuario WHERE id_usuario = ?', array((int)$idUsuario))->row();
					// http 200 y respuesta con texto: no es un envío "sin respuesta" (no bloquea Anular)
					$this->q($db, 'INSERT INTO dte_envio_web (id_venta, origen, ok, folio, http, ms, mensaje, respuesta) VALUES (?, ?, false, ?, 200, 0, ?, ?)',
						array((int)$idVenta, 'folio0', $antes, mb_substr('Folio ' . $antes . ' puesto en 0 por ' . ($u ? $u->nombre_usuario : 'usuario ' . (int)$idUsuario)
							. ' (Consultas > Facturación). Número interno nuevo ' . $nuevo . '. Reenvíalo para que tome un folio nuevo.', 0, 500), 'folio0'));
				}
				$db->trans_commit();
			} catch (Throwable $e) {
				$db->trans_rollback();
				throw $e;
			}
			log_message('error', sprintf('Caja web DTE venta %d: folio %d puesto en 0 por usuario %d; número interno %d -> %d',
				(int)$idVenta, $antes, (int)$idUsuario, (int)$v->interno ?: (int)$idVenta, $nuevo));
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
		return array('ok' => true, 'folio_anterior' => $antes, 'numero_interno' => $nuevo);
	}

	/**
	 * v1.64.0 (sacado de anularVenta en v1.109.0): ¿el último envío al proveedor quedó sin respuesta clara (se cortó o falló su
	 * servidor)? Entonces el documento pudo quedar emitido en el SII aunque aquí no tenga folio. Sin la tabla de envíos, no.
	 */
	private function ultimoEnvioDudoso($db, $idVenta)
	{
		if ($this->q($db, "SELECT to_regclass('public.dte_envio_web') IS NOT NULL AS hay")->row()->hay === 'f') return false;
		$u = $this->q($db, 'SELECT ok, COALESCE(http, 0) AS http, COALESCE(respuesta, \'\') AS respuesta FROM dte_envio_web
			WHERE id_venta = ? ORDER BY id_envio DESC LIMIT 1', array((int)$idVenta))->row();
		return $u && $u->ok !== 't' && $u->ok !== true
			&& ((int)$u->http === 0 || (int)$u->http >= 500 || $u->respuesta === '' || strpos($u->respuesta, 'cURL') === 0);
	}

	/** v1.109.0: el comprobante interno de la Caja (Configuraciones; si no está elegido, el primero que se llame así). 0 si no hay. */
	private function idComprobanteInterno($db)
	{
		$config = $this->configuracion($db);
		if (!empty($config['id_comprobante'])) return (int)$config['id_comprobante'];
		$r = $this->q($db, "SELECT id_tdocumento FROM tdocumento WHERE nombre_tdocumento ILIKE '%COMPROBANTE%' AND nombre_tdocumento NOT ILIKE '%NOTA%'
			AND COALESCE(cod_sii, 0) = 0 ORDER BY id_tdocumento LIMIT 1")->row();
		return $r ? (int)$r->id_tdocumento : 0;
	}

	/**
	 * v1.109.0 (pedido del usuario: "anular envío ... la boleta o factura que esté pendiente de envío al SII la vuelve comprobante,
	 * así no queda pendiente de envío y se graba la venta como comprobante"): una boleta o factura de la Caja web que no tomó
	 * folio pasa a ser comprobante interno, con el folio siguiente del comprobante. La venta no cambia (productos, pagos, stock,
	 * caja): solo su documento. No va al SII y deja de estar pendiente (el reintento automático ya no la toma).
	 * No se puede: si ya tiene folio, si es nota de crédito (anula un documento que el SII ya conoce: debe enviarse), si la
	 * venta está anulada o si el último envío quedó sin respuesta (pudo quedar emitida: primero hay que reenviarla).
	 * Pide la misma autorización que anular una venta. Queda en el registro de envíos.
	 */
	public function anularEnvioDte($idUsuario, $idRol, $idVenta, $motivo, $autorizacion)
	{
		$db = $this->conexion();
		$motivo = trim((string)$motivo);
		if ($motivo === '') throw new Exception('Indica el motivo', 400);
		$this->claveAnulacion($db, 'admin_anular_venta', 'anular el envío al SII', $idUsuario, $idRol, $autorizacion);
		$cols = $this->columnas($db, array('documento_electronico', 'dte_envio_web'));
		$lock = $this->q($db, 'SELECT pg_try_advisory_lock(?, ?) AS ok', array(self::LOCK_DTE, (int)$idVenta))->row();
		if (!$lock || ($lock->ok !== 't' && $lock->ok !== true)) throw new Exception('Este documento se está enviando al SII en este momento. Espera unos segundos y vuelve a intentar.', 409);
		try {
			$db->trans_begin();
			try {
				$v = $this->q($db, 'SELECT v.id_venta, v.id_tdocumento, COALESCE(v.folio_dte, 0) AS folio_dte, COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido,
						COALESCE(td.cod_sii, 0) AS cod_sii, td.nombre_tdocumento, v.nombre_computador
					FROM venta v JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento WHERE v.id_venta = ? FOR UPDATE OF v', array((int)$idVenta))->row();
				if (!$v) throw new Exception('Documento no encontrado', 404);
				if ($v->nombre_computador !== self::COMPUTADOR) throw new Exception('Este documento lo emitió el POS: se corrige allá', 409);
				if (!in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS)) throw new Exception('No es un documento electrónico: no va al SII', 409);
				if ((int)$v->folio_dte > 0) throw new Exception('El documento ya fue emitido (folio N° ' . (int)$v->folio_dte . '): ya no se puede dejar como comprobante. Para anularlo usa Anular (nota de crédito).', 409);
				if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('La venta está anulada', 409);
				if (in_array((int)$v->id_tdocumento, $this->idsNotaCredito($db), true)) {
					throw new Exception('Una nota de crédito electrónica anula un documento que el SII ya conoce: debe enviarse. Reenvíala.', 409);
				}
				if ($this->ultimoEnvioDudoso($db, (int)$idVenta)) {
					throw new Exception('El último envío de este documento quedó sin respuesta: pudo quedar emitido en el SII. Reenvíalo primero: '
						. 'si ya estaba emitido toma su folio; si lo rechazan, ahí puedes anular el envío.', 409);
				}
				$idComp = $this->idComprobanteInterno($db);
				$comp = $idComp ? $this->q($db, 'SELECT nombre_tdocumento FROM tdocumento WHERE id_tdocumento = ?', array($idComp))->row() : null;
				if (!$comp) throw new Exception('No hay comprobante interno configurado (Configuraciones > Documentos)', 409);
				$folio = $this->siguienteFolio($db, $idComp, $comp->nombre_tdocumento);
				$this->q($db, 'UPDATE venta SET id_tdocumento = ?, folio = ?, folio_dte = 0, trackid_dte = 0, ted_dte = NULL WHERE id_venta = ?',
					array($idComp, $folio, (int)$idVenta));
				// El registro "como el POS" del documento electrónico ya no corresponde (no quedan pendientes de envío)
				if (isset($cols['documento_electronico']['id_venta'])) $this->q($db, 'DELETE FROM documento_electronico WHERE id_venta = ?', array((int)$idVenta));
				if (isset($cols['dte_envio_web']['respuesta'])) {
					$u = $this->q($db, 'SELECT nombre_usuario FROM usuario WHERE id_usuario = ?', array((int)$idUsuario))->row();
					// http 200 con respuesta: no cuenta como envío "sin respuesta"
					$this->q($db, 'INSERT INTO dte_envio_web (id_venta, origen, ok, folio, http, ms, mensaje, respuesta) VALUES (?, ?, false, 0, 200, 0, ?, ?)',
						array((int)$idVenta, 'anulado', mb_substr('Envío al SII anulado por ' . ($u ? $u->nombre_usuario : 'usuario ' . (int)$idUsuario)
							. ': ' . $v->nombre_tdocumento . ' pasó a ' . $comp->nombre_tdocumento . ' N° ' . $folio . '. Motivo: ' . $motivo, 0, 500), 'anulado'));
				}
				$db->trans_commit();
			} catch (Throwable $e) {
				$db->trans_rollback();
				throw $e;
			}
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
		log_message('error', sprintf('Caja web venta %d: envío al SII anulado por usuario %d, %s pasó a %s N° %d', (int)$idVenta, (int)$idUsuario,
			$v->nombre_tdocumento, $comp->nombre_tdocumento, $folio));
		return array('ok' => true, 'id_venta' => (int)$idVenta, 'documento_anterior' => $v->nombre_tdocumento, 'documento' => $comp->nombre_tdocumento, 'folio' => $folio);
	}

	/**
	 * v1.109.0: Opciones > Anular: documentos de la caja abierta (o, con $anteriores, también de cajas anteriores: los 300 más
	 * nuevos, o los que coinciden con $buscar: folio, documento o cliente) para anularlos con nota de crédito (la electrónica
	 * si el documento es electrónico, la interna si es comprobante). Sin notas de crédito ni guías. Dice por qué no se puede
	 * cuando no se puede (sin folio del SII, anulada, ya devuelta, sin monto).
	 */
	public function documentosParaAnular($idCaja, $anteriores, $buscar)
	{
		$db = $this->conexion();
		$idsNc = $this->idsNotaCredito($db);
		$enNc = $this->sqlEn($idsNc);
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$w = array('NOT v.id_tdocumento ' . $enNc, 'COALESCE(td.cod_sii, 0) NOT IN (50, 52)');
		$b = array();
		if (!$anteriores) { $w[] = 'v.id_caja = ?'; $b[] = (int)$idCaja; }
		$buscar = trim((string)$buscar);
		if ($buscar !== '') {
			if (ctype_digit($buscar)) { $w[] = '(v.folio = ? OR COALESCE(v.folio_dte, 0) = ?)'; $b[] = (int)$buscar; $b[] = (int)$buscar; }
			else { $w[] = '(td.nombre_tdocumento ILIKE ? OR c.nombre_cliente ILIKE ?)'; $b[] = '%' . $buscar . '%'; $b[] = '%' . $buscar . '%'; }
		}
		$filas = $this->q($db, "SELECT v.id_venta, v.id_caja, to_char(v.fecha_transaccion, '" . ($anteriores ? 'DD/MM/YY HH24:MI' : 'HH24:MI') . "') AS fecha,
				td.nombre_tdocumento, v.folio, v.total, COALESCE(c.nombre_cliente, '') AS nombre_cliente,
				(COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS anulada, (v.es_cortesia IS TRUE) AS cortesia,
				(COALESCE(td.cod_sii, 0) $enElec) AS electronico, COALESCE(v.folio_dte, 0) AS folio_dte,
				(v.nombre_computador = '" . self::COMPUTADOR . "') AS web, COALESCE(nc.devuelto, 0) AS devuelto
			FROM venta v
			JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente
			LEFT JOIN (SELECT id_tdocumento_referencia, folio_referencia, fecha_referencia, sum(-total) AS devuelto
				FROM venta WHERE id_tdocumento $enNc AND COALESCE(mensaje_pedido, '') NOT LIKE 'ANULADA%'
				GROUP BY 1, 2, 3) nc ON nc.id_tdocumento_referencia = v.id_tdocumento AND nc.folio_referencia = v.folio
				AND nc.fecha_referencia = v.fecha_transaccion::date
			WHERE " . implode(' AND ', $w) . "
			ORDER BY v.id_venta DESC LIMIT 300", $b)->result_array();
		foreach ($filas as &$f) {
			foreach (array('anulada', 'cortesia', 'electronico', 'web') as $k) $f[$k] = $f[$k] === 't' || $f[$k] === true;
			foreach (array('id_venta', 'id_caja', 'folio', 'folio_dte') as $k) $f[$k] = (int)$f[$k];
			$f['total'] = (int)round((float)$f['total']);
			$f['devuelto'] = (int)round((float)$f['devuelto']);
			$f['pendiente_sii'] = $f['electronico'] && $f['folio_dte'] <= 0 && !$f['anulada'];
			$f['otra_caja'] = $f['id_caja'] !== (int)$idCaja;
			$f['nc'] = $f['electronico'] ? 'Nota de crédito electrónica' : 'Nota de crédito interna';
			$f['no_anular'] = $f['anulada'] ? 'Venta anulada'
				: ($f['pendiente_sii'] ? ($f['web'] ? 'Sin folio del SII: reenvíalo primero en Pendientes SII' : 'Sin folio del SII: está pendiente en el POS')
				: ($f['cortesia'] || $f['total'] <= 0 ? 'Sin monto que anular'
				: ($f['devuelto'] >= $f['total'] ? 'Ya anulada con nota de crédito' : '')));
			unset($f['web']);
		}
		unset($f);
		return $filas;
	}

	/**
	 * v1.109.1 (pedido del usuario: "al abrir el módulo deben salir los de la caja, y si se marca un check muestre todos los
	 * documentos realizados hacia atrás"): Opciones > Reimprimir. Sin $anteriores, los documentos de la caja abierta; con él,
	 * los de todas las cajas: los 300 más nuevos, o los que coinciden con $buscar (folio, documento o cliente). Todos los tipos.
	 * Un pendiente de envío al SII o una venta anulada vienen marcados (no se reimprimen).
	 */
	public function documentosParaReimprimir($idCaja, $anteriores, $buscar)
	{
		$db = $this->conexion();
		$enNc = $this->sqlEn($this->idsNotaCredito($db));
		$enElec = $this->sqlEn(self::COD_SII_ELECTRONICOS);
		$w = array('true');
		$b = array();
		if (!$anteriores) { $w[] = 'v.id_caja = ?'; $b[] = (int)$idCaja; }
		$buscar = trim((string)$buscar);
		if ($buscar !== '') {
			if (ctype_digit($buscar)) { $w[] = '(v.folio = ? OR COALESCE(v.folio_dte, 0) = ?)'; $b[] = (int)$buscar; $b[] = (int)$buscar; }
			else { $w[] = '(td.nombre_tdocumento ILIKE ? OR c.nombre_cliente ILIKE ?)'; $b[] = '%' . $buscar . '%'; $b[] = '%' . $buscar . '%'; }
		}
		$filas = $this->q($db, "SELECT v.id_venta, v.id_caja, to_char(v.fecha_transaccion, '" . ($anteriores ? 'DD/MM/YY HH24:MI' : 'HH24:MI') . "') AS fecha,
				td.nombre_tdocumento, v.folio, v.total, COALESCE(c.nombre_cliente, '') AS nombre_cliente,
				(COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS anulada, (v.es_cortesia IS TRUE) AS cortesia,
				(v.id_tdocumento $enNc) AS es_nc,
				(COALESCE(td.cod_sii, 0) $enElec AND COALESCE(v.folio_dte, 0) = 0) AS pendiente_dte,
				COALESCE(tr.nombre_tdocumento || ' N° ' || v.folio_referencia, '') AS referencia
			FROM venta v
			JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN tdocumento tr ON tr.id_tdocumento = v.id_tdocumento_referencia AND v.id_tdocumento $enNc
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente
			WHERE " . implode(' AND ', $w) . "
			ORDER BY v.id_venta DESC LIMIT 300", $b)->result_array();
		foreach ($filas as &$f) {
			foreach (array('anulada', 'cortesia', 'es_nc', 'pendiente_dte') as $k) $f[$k] = $f[$k] === 't' || $f[$k] === true;
			foreach (array('id_venta', 'id_caja', 'folio') as $k) $f[$k] = (int)$f[$k];
			$f['total'] = (int)round((float)$f['total']);
			if ($f['anulada']) $f['pendiente_dte'] = false;
			$f['otra_caja'] = $f['id_caja'] !== (int)$idCaja;
		}
		unset($f);
		return $filas;
	}

	/** v1.108.0: quién puede autorizar una anulación (igual que la Caja): administradores y si hay clave de administración. */
	public function autorizadoresAnulacion()
	{
		$db = $this->conexion();
		$admins = array();
		foreach ($this->q($db, 'SELECT u.id_usuario, u.nombre_usuario FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol
			WHERE u.vigente IS NOT FALSE AND ' . self::SQL_ES_ADMIN . ' ORDER BY u.nombre_usuario')->result() as $u) {
			$admins[] = array('id_usuario' => (int)$u->id_usuario, 'nombre' => $u->nombre_usuario);
		}
		return array('administradores' => $admins, 'tiene_clave_admin' => $this->claveAdminGeneral($db) !== '');
	}

	/** v1.108.0: la caja de un documento (para anularlo desde Consultas > Facturación). null si no existe. */
	public function cajaParaAnular($idVenta)
	{
		$db = $this->conexion();
		$r = $this->q($db, 'SELECT c.id_caja, (c.cerrada IS TRUE) AS cerrada FROM venta v JOIN caja c ON c.id_caja = v.id_caja WHERE v.id_venta = ?',
			array((int)$idVenta))->row();
		if (!$r) return null;
		$r->cerrada = $r->cerrada === 't' || $r->cerrada === true;
		return $r;
	}

	/**
	 * Primera emisión de una venta o NC con el mismo bloqueo que el reenvío: si alguien aprieta "Reenviar" mientras
	 * Cloud Apps todavía responde, espera y no se emite el documento dos veces.
	 */
	private function emitirDte($db, $idVenta)
	{
		$this->q($db, 'SELECT pg_advisory_lock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		try {
			$f = $this->q($db, 'SELECT COALESCE(folio_dte, 0) AS f FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
			if ($f && (int)$f->f > 0) return array('ok' => true, 'folio' => (int)$f->f, 'mensaje' => 'Ya emitido');
			// v1.108.2: primer envío de esta venta: si el proveedor dice que su número ya lo usó otro documento del terminal
			// (ej. el POS antes de subir la base), no puede ser ella misma: se sigue con el próximo número libre
			if ($this->numeroInternoSinEmitir($db, (int)$idVenta)) {
				$this->prepararBaseRecienSubida($db, (int)$idVenta);   // v1.114.0
				return $this->emitirBuscandoNumeroLibre($db, (int)$idVenta, 'emision');
			}
			return $this->dte()->emitir($db, (int)$idVenta);
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
	}

	/**
	 * v1.108.2: ¿el número interno que tiene ahora la venta nunca llegó a emitirse? Sí, si todos sus envíos (desde el último
	 * Folio 0, o desde el principio) fueron rechazos por "número repetido en el terminal" (duplicado sin timbre: el proveedor
	 * no emitió nada), o si nunca se envió. Un envío sin respuesta u otro error no cuenta: pudo quedar emitido.
	 */
	private function numeroInternoSinEmitir($db, $idVenta)
	{
		$c = $this->columnas($db, array('dte_envio_web'));
		if (!isset($c['dte_envio_web']['origen'])) return false;
		$filas = $this->q($db, "SELECT COALESCE(mensaje, '') AS mensaje FROM dte_envio_web WHERE id_venta = ? AND origen <> 'folio0'
			AND id_envio > COALESCE((SELECT max(id_envio) FROM dte_envio_web WHERE id_venta = ? AND origen = 'folio0'), 0)",
			array((int)$idVenta, (int)$idVenta))->result();
		foreach ($filas as $f) if (!self::esNumeroRepetidoDte($f->mensaje)) return false;
		return true;
	}

	/**
	 * v1.108.2 (pedido del usuario: Folio 0 y reenviar seguía diciendo "ya se envió antes en este terminal"): emite y, mientras
	 * el proveedor responda que el número interno ya lo usó otro documento del terminal (duplicado sin timbre: no emitió
	 * nada), le da el siguiente número del contador de ventas (venta.folio_interno_web) y vuelve a probar, hasta 50 veces.
	 * Solo se llama cuando el número que se envía es nuevo (primer envío de la venta, recién puesto en Folio 0 o renumerado):
	 * ahí "repetido" no puede ser este mismo documento ya emitido. Los números probados salen del contador, así que las
	 * ventas siguientes ya no los usan. El llamador tiene el bloqueo del documento.
	 */
	private function emitirBuscandoNumeroLibre($db, $idVenta, $origen)
	{
		$r = $this->dte()->emitir($db, (int)$idVenta, null, $origen);
		if (!empty($r['ok']) || !self::esNumeroRepetidoDte($r['mensaje'] ?? '')) return $r;
		$cv = $this->columnas($db, array('venta'));
		if (empty($cv['venta']['folio_interno_web'])) return $r;
		// v1.114.0: base recién subida: consulta los folios y adelanta el contador antes de buscar (casi siempre basta)
		$this->dte()->ajusteAutomaticoContador($db);
		$seq = $this->q($db, "SELECT pg_get_serial_sequence('public.venta', 'id_venta') AS s")->row();
		$seq = $seq && $seq->s ? $seq->s : 'venta_id_venta_seq';
		// v1.114.0 (pedido del usuario: sin "las 50 vueltas"): en vez de probar de uno en uno, cada intento salta el doble
		// (1, 2, 4, 8 ... hasta 1.000 números): 20 intentos cubren unos 11.000 números. Los números se toman con nextval
		// (todos quedan reservados para esta venta, aunque otra caja venda al mismo tiempo) y se usa el mayor.
		$salto = 1;
		for ($i = 1; $i <= 20; $i++) {
			$n = $this->q($db, 'SELECT max(nextval(?::regclass)) AS n FROM generate_series(1, ?)', array($seq, $salto))->row();
			$nuevo = $n ? (int)$n->n : 0;
			if ($nuevo <= (int)$idVenta) return $r;
			$this->q($db, 'UPDATE venta SET folio_interno_web = ? WHERE id_venta = ?', array($nuevo, (int)$idVenta));
			log_message('error', sprintf('Caja web DTE venta %d: número interno repetido en el terminal, se prueba con %d (intento %d)', (int)$idVenta, $nuevo, $i));
			$r = $this->dte()->emitir($db, (int)$idVenta, null, $origen);
			if (!empty($r['ok']) || !self::esNumeroRepetidoDte($r['mensaje'] ?? '')) return $r;
			$salto = min($salto * 2, 1000);
		}
		$r['mensaje'] = 'Se probaron 20 números internos, saltando hasta unos 11.000 hacia adelante, y el terminal ya los tenía todos.'
			. ' Revisa que el POS del local no siga emitiendo con este terminal, o usa otro terminal. Último rechazo: ' . ($r['mensaje'] ?? '');
		return $r;
	}

	/**
	 * v1.114.0 (pedido del usuario: "que apenas se suba, los documentos se envíen con folio al SII sin problemas"): primer envío
	 * de un documento en una base recién subida desde el POS. Consulta los folios y adelanta el contador de ventas (ver
	 * Mdte::ajusteAutomaticoContador); si el número de esta venta quedó atrás del contador nuevo, el POS pudo usarlo después
	 * de la copia: se le da uno nuevo del contador antes de enviarla, así sale al primer envío. Solo para un número que nunca
	 * se emitió (lo revisa quien llama) y con el bloqueo del documento tomado.
	 */
	private function prepararBaseRecienSubida($db, $idVenta)
	{
		$aj = $this->dte()->ajusteAutomaticoContador($db);
		if (!$aj || (int)$aj['ahora'] <= (int)$idVenta) return;
		$cv = $this->columnas($db, array('venta'));
		if (empty($cv['venta']['folio_interno_web'])) return;
		$v = $this->q($db, 'SELECT COALESCE(folio_interno_web, 0) AS f FROM venta WHERE id_venta = ?', array((int)$idVenta))->row();
		if (!$v || (int)$v->f > (int)$aj['antes']) return;   // ya tiene un número posterior al contador de antes
		$seq = $this->q($db, "SELECT pg_get_serial_sequence('public.venta', 'id_venta') AS s")->row();
		$n = $this->q($db, 'SELECT nextval(?::regclass) AS n', array($seq && $seq->s ? $seq->s : 'venta_id_venta_seq'))->row();
		if (!$n || (int)$n->n <= (int)$idVenta) return;
		$this->q($db, 'UPDATE venta SET folio_interno_web = ? WHERE id_venta = ?', array((int)$n->n, (int)$idVenta));
		log_message('error', sprintf('Caja web DTE venta %d: base recién subida, contador %d -> %d; se envía con el número interno %d',
			(int)$idVenta, (int)$aj['antes'], (int)$aj['ahora'], (int)$n->n));
	}

	private function dte()
	{
		$this->load->model('Mdte');
		return $this->Mdte;
	}

	/**
	 * Anula una venta de la caja abierta: revierte el stock de insumos, borra
	 * líneas y pagos (los reportes no filtran por vigente) y deja la cabecera en 0.
	 * El folio queda usado, como en el POS.
	 */
	public function anularVenta($caja, $idUsuario, $idRol, $idVenta, $motivo, $autorizacion)
	{
		$db = $this->conexion();
		$motivo = trim((string)$motivo);
		if ($motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
		$config = $this->configuracion($db);
		$this->claveAnulacion($db, 'admin_anular_venta', 'anular venta', $idUsuario, $idRol, $autorizacion);
		$cols = $this->columnas($db, array('venta', 'ctacte_cliente', 'consolidado_ventas', 'anulacion_ticket'));

		// Si el documento electrónico se está enviando al SII (venta recién hecha o reenvío), no se anula: podría
		// quedar emitido en el SII y borrado aquí. El bloqueo se mantiene hasta terminar la anulación.
		$lock = $this->q($db, 'SELECT pg_try_advisory_lock(?, ?) AS ok', array(self::LOCK_DTE, (int)$idVenta))->row();
		if (!$lock || ($lock->ok !== 't' && $lock->ok !== true)) {
			throw new Exception('El documento se está enviando al SII en este momento. Espera unos segundos y vuelve a intentar.', 409);
		}
		try {
			return $this->anularVentaBloqueada($db, $config, $cols, $caja, $idUsuario, $idVenta, $motivo) + array('config' => $config);
		} finally {
			$this->q($db, 'SELECT pg_advisory_unlock(?, ?)', array(self::LOCK_DTE, (int)$idVenta));
		}
	}

	private function anularVentaBloqueada($db, $config, $cols, $caja, $idUsuario, $idVenta, $motivo)
	{
		$db->trans_begin();
		try {
			// v1.64.0: la caja se bloquea y debe seguir abierta: una anulación que llegaba justo después del cierre
			// cambiaba los totales de una caja ya rendida
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c || $c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada: la venta no se puede anular', 409);
			$v = $this->q($db, 'SELECT v.id_venta, v.id_caja, v.id_tdocumento, v.folio, v.total, COALESCE(v.mensaje_pedido, \'\') AS mensaje_pedido,
					v.fecha_transaccion::date AS dia, COALESCE(v.folio_dte, 0) AS folio_dte,
					COALESCE((SELECT td.cod_sii FROM tdocumento td WHERE td.id_tdocumento = v.id_tdocumento), 0) AS cod_sii
				FROM venta v WHERE v.id_venta = ? FOR UPDATE', array((int)$idVenta))->row();
			if (!$v || (int)$v->id_caja !== (int)$caja->id_caja) throw new Exception('La venta no pertenece a tu caja abierta', 404);
			if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('La venta ya estaba anulada', 409);
			// Un documento ya informado al SII no se borra: se compensa con nota de crédito
			if (in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS) && (int)$v->folio_dte > 0) {
				throw new Exception('Un documento electrónico emitido no se puede anular. Usa Devolver para emitir la nota de crédito.', 409);
			}
			// v1.64.0: sin folio, pero el último envío al proveedor quedó sin respuesta clara (se cortó o falló su servidor):
			// la boleta pudo quedar emitida en el SII. Antes se anulaba igual. Primero hay que reenviarla: si ya estaba emitida,
			// el proveedor devuelve su folio (mismo número interno) y se usa Devolver; si no, queda emitida o rechazada con claridad.
			if (in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS) && (int)$v->folio_dte <= 0 && $this->ultimoEnvioDudoso($db, (int)$v->id_venta)) {
				throw new Exception('El último envío de este documento al SII quedó sin respuesta: pudo quedar emitido. '
					. 'Reenvíalo primero (Opciones > Pendientes SII). Si sale emitido, usa Anular (nota de crédito); si lo rechazan, ahí se puede anular.', 409);
			}
			// Anular una NC interna sí se puede (revierte su devolución); una venta con NC vigentes, no
			$idsNc = $this->idsNotaCredito($db);
			if (!in_array((int)$v->id_tdocumento, $idsNc, true)) {
				$nc = $this->q($db, 'SELECT string_agg(folio::text, \', \') AS folios FROM venta
					WHERE id_tdocumento ' . $this->sqlEn($idsNc) . ' AND id_tdocumento_referencia = ? AND folio_referencia = ? AND fecha_referencia = ?
					AND COALESCE(mensaje_pedido, \'\') NOT LIKE \'ANULADA%\'',
					array((int)$v->id_tdocumento, (int)$v->folio, $v->dia))->row();
				if ($nc && $nc->folios) throw new Exception('La venta tiene devoluciones (NC N° ' . $nc->folios . '). Anula primero la nota de crédito.', 409);
			}

			// Un crédito que el cliente ya pagó (total o en parte) no se anula: el pago quedaría sin su deuda
			if ($this->hayPagosCredito($db)) {
				$pc = $this->q($db, 'SELECT ' . $this->sinPagosCreditoVigentes($db) . ' AS libre', array((int)$idVenta))->row();
				if ($pc && $pc->libre !== 't' && $pc->libre !== true) throw new Exception('Esta venta a crédito ya tiene pagos registrados del cliente: no se puede anular. Usa Devolver.', 409);
			}

			kardex_contexto($db, 'anulacion_venta', $idUsuario, $idVenta);
			$this->revertirStock($db, (int)$idVenta);

			$this->q($db, 'DELETE FROM pago_venta WHERE id_venta = ?', array((int)$idVenta));
			if (isset($cols['ctacte_cliente']['id_venta'])) {
				$this->q($db, 'DELETE FROM ctacte_cliente WHERE id_venta = ?', array((int)$idVenta));
			}
			if (isset($cols['consolidado_ventas']['id_venta'])) {
				$this->q($db, 'DELETE FROM consolidado_ventas WHERE id_venta = ?', array((int)$idVenta));
			}
			$this->q($db, 'DELETE FROM detalle_venta WHERE id_venta = ?', array((int)$idVenta));

			$cero = array();
			foreach (array('subtotal', 'descuento', 'neto', 'iva', 'total', 'monto_descuento', 'subtotal_condescuento',
				'monto_afecto', 'monto_cortesia', 'subtotal_bruto', 'subtotal_neto', 'subtotal_neto_sin_descuento',
				'monto_descuento_global', 'subtotal_neto_con_descuento', 'monto_iva', 'total_bruto_con_descuento',
				'monto_exento_con_descuento', 'monto_afecto_con_descuento',
				// 14-11-2026: la propina también se anula (antes quedaba y la sumaban propinas por garzón y el cierre)
				'valor_propina', 'propina_final', 'monto_comision_propina') as $c) {
				$cero[$c] = 0;
			}
			$texto = 'ANULADA ($' . (int)$v->total . '): ' . $motivo;
			$this->actualizar($db, $cols, 'venta', $cero + array(
				'vigente' => false,
				'mensaje_pedido' => mb_substr($texto, 0, 200),
				'observacion' => $texto,
				'motivo_anulacion' => mb_substr($motivo, 0, 200),
				'fecha_anulacion' => date('Y-m-d H:i:s'),
				'id_usuario_anulacion' => (int)$idUsuario,
			), 'id_venta', (int)$idVenta);

			if (isset($cols['anulacion_ticket'])) {
				$this->insertar($db, $cols, 'anulacion_ticket', array(
					'folio_ticket' => (int)$v->folio,
					'motivo' => mb_substr($motivo, 0, 200),
					'fecha_movimiento' => date('Y-m-d H:i:s'),
					'id_usuario' => (int)$idUsuario,
				), null);
			}
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		// Datos para el comprobante de anulación (impreso y/o por correo, según Configuraciones)
		$td = $this->q($db, 'SELECT nombre_tdocumento FROM tdocumento WHERE id_tdocumento = ?', array((int)$v->id_tdocumento))->row();
		$u = $this->q($db, 'SELECT nombre_usuario FROM usuario WHERE id_usuario = ?', array((int)$idUsuario))->row();
		return array(
			'id_venta' => (int)$idVenta,
			'documento' => $td ? (string)$td->nombre_tdocumento : 'Documento',
			'folio' => (int)$v->folio,
			'total' => (int)$v->total,
			'motivo' => $motivo,
			'usuario' => $u ? (string)$u->nombre_usuario : '',
			'fecha' => date('d/m/Y H:i'),
			'id_caja' => (int)$caja->id_caja,
		);
	}

	/**
	 * Cierre con el mismo criterio del POS de escritorio:
	 * - $efectivoContado es todo el efectivo en caja (fondo incluido, ya pagadas las propinas).
	 * - $fondoSiguiente queda en caja como sencillo del próximo turno (caja.fondo_fijo);
	 *   el resto se entrega (efectivo_entregado) y es lo que se rinde en efectivo.
	 * - $declarado = {id_fpago: monto} para formas no efectivo, tal cual los vouchers (con propina).
	 * - diferencia = rendido + (fondo siguiente - fondo inicial) - (ventas + ingresos - egresos).
	 */
	public function cerrarCaja($caja, $idUsuario, $efectivoContado, $fondoSiguiente, $declarado, $inventario = array())
	{
		$db = $this->conexion();
		// v1.86.0 (pedido del usuario): la caja se cierra aunque queden mesas abiertas. La mesa queda unida a la caja recién
		// al cobrarla (cotizacion.id_caja): si se paga en el turno siguiente, cuenta en ese turno.
		$cols = $this->columnas($db, array('caja', 'detalle_pagocaja'));
		// Inventario de insumos al cierre: se exige todo lo marcado en el insumo y se valida antes de tocar nada
		$filasInventario = $this->insumosInventarioCierre();
		$contados = $this->validarInventarioCierre($filasInventario, is_array($inventario) ? $inventario : array());
		$res = $this->resumenCaja($caja);
		$fondo = $res['fondo'];
		$efectivoContado = (int)$efectivoContado;
		$fondoSiguiente = $fondoSiguiente === null ? min($fondo, $efectivoContado) : (int)$fondoSiguiente;
		if ($fondoSiguiente < 0) throw new Exception('El fondo para el próximo turno no puede ser negativo', 400);
		if ($fondoSiguiente > $efectivoContado) throw new Exception('El fondo para el próximo turno no puede superar el efectivo contado', 400);
		$entregado = $efectivoContado - $fondoSiguiente;

		$rendido = array();
		$efectivoAsignado = false;
		foreach ($res['por_forma_pago'] as $f) {
			if ($f['cortesia']) continue;
			if ($f['efectivo']) {
				$rendido[$f['id_fpago']] = $efectivoAsignado ? 0 : $entregado;
				$efectivoAsignado = true;
			} elseif (!empty($f['credito'])) {
				// 19-11-2026 (auditoría): lo fiado no se declara (no hay comprobantes): se rinde lo del sistema, sin faltante falso
				$rendido[$f['id_fpago']] = $f['monto'] + $f['propina'];
			} else {
				$rendido[$f['id_fpago']] = isset($declarado[$f['id_fpago']]) ? (int)$declarado[$f['id_fpago']] : $f['monto'] + $f['propina'];
			}
		}
		if (!$efectivoAsignado && $entregado !== 0) {
			// Sin ventas en efectivo pero se entrega efectivo: se rinde en la forma de pago efectivo
			$config = $this->configuracion($db);
			foreach ($this->catalogoFpago($db, $config) as $f) {
				if ($f['efectivo']) { $rendido[$f['id_fpago']] = $entregado; break; }
			}
		}
		// v1.85.0: las propinas que no salen de la caja (tarjeta, con la opción desmarcada) siguen en los comprobantes rendidos
		$suma = $res['ventas'] + $res['ingresos'] - $res['egresos'] + $res['pagos_credito_otros'] + $res['propinas_aparte'];
		$diferencia = array_sum($rendido) + ($fondoSiguiente - $fondo) - $suma;
		// Efectivo cobrado (con propina) y lo que queda tras pagar todas las propinas, como el POS
		$efectivoVenta = $res['efectivo_ventas'] + $res['propinas_efectivo'];
		$ahora = date('Y-m-d H:i:s');

		$db->trans_begin();
		try {
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c) throw new Exception('La caja no existe', 404);
			if ($c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada', 409);
			// 19-11-2026 (auditoría): los totales se calcularon antes de bloquear la caja. Si justo entró una venta, un pago o
			// un movimiento (otra pestaña o equipo), no se cierra con números viejos: se pide revisar y volver a cerrar.
			$ahoraRes = $this->resumenCaja($caja);
			foreach (array('ventas', 'cantidad_ventas', 'devoluciones', 'ingresos', 'egresos', 'propinas', 'pagos_credito') as $k) {
				if ((isset($ahoraRes[$k]) ? $ahoraRes[$k] : null) != (isset($res[$k]) ? $res[$k] : null)) {
					throw new Exception('Mientras cerrabas se registró otra venta o movimiento en esta caja. Revisa el cierre y vuelve a cerrar.', 409);
				}
			}
			$this->actualizar($db, $cols, 'caja', array(
				'cerrada' => true,
				'fecha_rendicion' => $ahora,
				'id_usuario_rendicion' => (int)$idUsuario,
				'fondo_fijo_anterior' => $fondo,
				'fondo_fijo' => $fondoSiguiente,
				'monto_entregado' => $entregado,
				'efectivo_entregado' => $entregado,
				'propinas_tarjeta_desde_caja' => (bool)$res['propinas_tarjeta_caja'],   // v1.85.0: la regla con que se cerró
				'ventas' => $res['ventas'],
				'ventas_local' => $res['ventas'],
				'total_sistema' => $res['ventas'],
				'diferencia' => $diferencia,
				'descuento' => $res['descuentos'],
				'cortesia' => $res['cortesias'],
				'efectivo_fpago' => $efectivoVenta - $res['propinas'],
				'efectivo_venta' => $efectivoVenta,
				'suma_detalle_caja' => $suma,
				'ingresos' => $res['ingresos'],
				'egresos' => $res['egresos'],
				'propina' => $res['propinas'],
			), 'id_caja', (int)$caja->id_caja);

			if (isset($cols['detalle_pagocaja'])) {
				$this->q($db, 'DELETE FROM detalle_pagocaja WHERE id_caja = ?', array((int)$caja->id_caja));
				foreach ($rendido as $idFpago => $monto) {
					$this->insertar($db, $cols, 'detalle_pagocaja', array(
						'id_caja' => (int)$caja->id_caja,
						'id_fpago' => $idFpago,
						'monto' => $monto,
						'numero_documento' => '0',
						'fecha_vencimiento' => date('Y-m-d') . ' 00:00:00',
						'fecha_movimiento' => $ahora,
					), null);
				}
			}
			// El inventario contado reemplaza al stock del sistema; va en la misma transacción que el cierre
			if ($filasInventario) kardex_contexto($db, 'cierre', $idUsuario, $caja->id_caja);
			$resInventario = $this->aplicarInventarioCierre($db, (int)$caja->id_caja, $filasInventario, $contados);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('id_caja' => (int)$caja->id_caja, 'diferencia' => $diferencia, 'rendido' => array_sum($rendido),
			'esperado' => $suma, 'entregado' => $entregado, 'fondo_siguiente' => $fondoSiguiente, 'inventario' => $resInventario);
	}

	// ====================== Inventario de insumos al cierre ======================

	/**
	 * Insumos marcados con "Inventario en cierre de turno" y su stock por bodega (stock_insumo).
	 * Cada fila: {clave "idInsumo:idBodega", id_insumo, nombre, id_bodega, bodega, umedida, stock, existe}.
	 * Por insumo se listan las bodegas donde hay (o hubo) movimiento; si no tiene ninguna, va en la bodega
	 * principal con stock 0 para que igual se cuente. Devuelve [] si el cliente no tiene las tablas.
	 */
	public function insumosInventarioCierre()
	{
		$db = $this->conexion();
		// Configuraciones > Inventario insumos cierre de caja: desmarcado, no se pide inventario al cerrar
		if (!$this->configuracion($db)['inventario_cierre']) return array();
		$c = $this->columnas($db, array('insumo', 'stock_insumo', 'bodega', 'inventario_turno', 'detalle_inventario_turno'));
		if (!isset($c['insumo']['inventario_cierre_turno'], $c['stock_insumo'], $c['bodega'], $c['inventario_turno'], $c['detalle_inventario_turno'])) return array();

		// 05-12-2026 (multisucursal): solo las bodegas de la sucursal de la caja (las propias; si no tiene, también las
		// centrales). Nunca las de otra sucursal. Con una sola sucursal, todas (como antes).
		$bodegasSuc = '';
		$this->load->helper('sucursal_empresa');
		$sucCierre = sucursal_trabajo($db);
		if ($sucCierre > 0 && es_multisucursal($db) && suc_columna($db, 'bodega', 'id_sucursal_intranet_web')) {
			$propias = (bool)$this->q($db, 'SELECT 1 FROM bodega WHERE id_sucursal_intranet_web = ? LIMIT 1', array($sucCierre))->row();
			$bodegasSuc = ' AND s.id_bodega IN (SELECT bs.id_bodega FROM bodega bs WHERE 1 = 1' . sucursal_filtro_sql($db, 'bs.id_sucursal_intranet_web', $sucCierre, $propias) . ')';
		}
		// v1.56.2: una sola fila por insumo y bodega con la suma de sus filas de stock (como Inventario y la Caja al vender).
		// Antes, si un insumo tenía dos filas en la misma bodega, salía dos veces con la misma clave y al cerrar solo se
		// corregía la primera: el stock total no quedaba igual a lo contado.
		$filas = $this->q($db, "SELECT i.id_insumo, i.nombre_insumo, COALESCE(um.nombre_umedida, '') AS umedida,
				s.id_bodega, b.nombre_bodega, COALESCE(sum(s.saldo), 0) AS saldo,
				COALESCE(bool_or(COALESCE(s.cantidad_entrada, 0) <> 0 OR COALESCE(s.cantidad_salida, 0) <> 0 OR COALESCE(s.saldo, 0) <> 0), false) AS con_mov
			FROM insumo i
			LEFT JOIN umedida um ON um.id_umedida = i.id_umedida_inventario
			LEFT JOIN stock_insumo s ON s.id_insumo = i.id_insumo" . $bodegasSuc . "
			LEFT JOIN bodega b ON b.id_bodega = s.id_bodega
			WHERE i.vigente IS NOT FALSE AND i.inventario_cierre_turno IS TRUE
			GROUP BY i.id_insumo, i.nombre_insumo, um.nombre_umedida, s.id_bodega, b.nombre_bodega
			ORDER BY b.nombre_bodega, i.nombre_insumo, i.id_insumo")->result();

		$porInsumo = array();
		foreach ($filas as $f) $porInsumo[(int)$f->id_insumo][] = $f;
		$principal = $this->q($db, 'SELECT b.id_bodega, b.nombre_bodega FROM bodega b WHERE 1 = 1'
			. ($bodegasSuc !== '' ? sucursal_filtro_sql($db, 'b.id_sucursal_intranet_web', $sucCierre, $propias) : '') . ' ORDER BY b.id_bodega LIMIT 1')->row();

		$res = array();
		foreach ($porInsumo as $idInsumo => $lista) {
			$usar = array_values(array_filter($lista, function ($f) { return $f->id_bodega !== null && ($f->con_mov === 't' || $f->con_mov === true); }));
			if (!$usar) {
				// Sin movimientos en ninguna bodega: se cuenta en la primera fila existente o en la bodega principal
				$f0 = $lista[0];
				if ($f0->id_bodega === null && $principal) {
					$f0 = (object)array('id_insumo' => $idInsumo, 'nombre_insumo' => $f0->nombre_insumo, 'umedida' => $f0->umedida,
						'id_bodega' => $principal->id_bodega, 'nombre_bodega' => $principal->nombre_bodega, 'saldo' => 0, 'sin_fila' => true);
				}
				if ($f0->id_bodega === null) continue;
				$usar = array($f0);
			}
			foreach ($usar as $f) {
				$res[] = array(
					'clave' => $idInsumo . ':' . (int)$f->id_bodega,
					'id_insumo' => $idInsumo,
					'nombre' => $f->nombre_insumo,
					'id_bodega' => (int)$f->id_bodega,
					'bodega' => (string)$f->nombre_bodega,
					'umedida' => $this->abreviaturaUmedida($f->umedida),
					'stock' => round((float)$f->saldo, 3),
				);
			}
		}
		usort($res, function ($a, $b) {
			return strcmp($a['bodega'] . '|' . $a['nombre'], $b['bodega'] . '|' . $b['nombre']);
		});
		return $res;
	}

	/** Exige un número >= 0 por cada insumo marcado. Devuelve [clave => cantidad contada]. */
	private function validarInventarioCierre($filas, $inventario)
	{
		$contados = array();
		$faltan = array();
		foreach ($filas as $f) {
			$v = isset($inventario[$f['clave']]) ? str_replace(',', '.', trim((string)$inventario[$f['clave']])) : '';
			if ($v === '' || !is_numeric($v) || (float)$v < 0) { $faltan[] = $f['nombre']; continue; }
			$contados[$f['clave']] = round((float)$v, 3);
		}
		if ($faltan) {
			throw new Exception('Falta el inventario de: ' . implode(', ', array_slice($faltan, 0, 5)) . (count($faltan) > 5 ? ' y ' . (count($faltan) - 5) . ' más' : ''), 400);
		}
		return $contados;
	}

	/**
	 * El stock contado reemplaza al del sistema. Se conserva saldo = entrada - salida: una diferencia positiva
	 * se suma a la entrada y una negativa a la salida. Queda registrado en inventario_turno (una por bodega)
	 * y detalle_inventario_turno (stock del sistema antes, cantidad contada).
	 * Devuelve {insumos, con_diferencia}. Debe llamarse dentro de la transacción del cierre.
	 */
	private function aplicarInventarioCierre($db, $idCaja, $filas, $contados)
	{
		if (!$filas) return array('insumos' => 0, 'con_diferencia' => 0);
		$cols = $this->columnas($db, array('stock_insumo', 'inventario_turno', 'detalle_inventario_turno'));
		$ahora = date('Y-m-d H:i:s');
		$turnos = array();
		$conDiferencia = 0;
		// Mismo orden de candados que moverStockComanda (clave "insumo:bodega" como texto): una venta que se cobra justo
		// al cerrar no se cruza con el cierre esperando cada uno al otro
		usort($filas, function ($a, $b) { return strcmp($a['clave'], $b['clave']); });
		foreach ($filas as $f) {
			$idBodega = $f['id_bodega'];
			if (!isset($turnos[$idBodega])) {
				$turnos[$idBodega] = $this->insertar($db, $cols, 'inventario_turno',
					array('id_bodega' => $idBodega, 'id_caja' => $idCaja, 'fecha_hora' => $ahora), 'id_inventario_turno');
			}
			$contado = $contados[$f['clave']];
			// Mismo candado que usa la Caja al descontar una venta (moverStockComanda), y se bloquean las filas:
			// el stock puede haber cambiado por ventas desde que se abrió el cuadro de inventario
			$this->q($db, 'SELECT pg_advisory_xact_lock(hashtext(?), ?)', array('resto_stock_comanda:' . (int)$f['id_insumo'], (int)$idBodega));
			$filasStock = $this->q($db, 'SELECT id_stock_insumo, COALESCE(cantidad_entrada, 0) AS entrada, COALESCE(cantidad_salida, 0) AS salida,
					COALESCE(saldo, 0) AS saldo
				FROM stock_insumo WHERE id_insumo = ? AND id_bodega = ? ORDER BY id_stock_insumo FOR UPDATE',
				array($f['id_insumo'], $idBodega))->result();
			// v1.56.2: el stock del sistema es la suma de los saldos (lo que vio el cajero y lo que usa el resto del sistema).
			// La primera fila absorbe la diferencia para que la suma quede igual a lo contado; las demás no se tocan.
			$actual = 0.0;
			foreach ($filasStock as $x) $actual += (float)$x->saldo;
			$actual = round($actual, 6);
			if (abs(round($contado - $actual, 6)) > 0.0005) $conDiferencia++;
			$s = $filasStock ? $filasStock[0] : null;
			if ($s) {
				$meta = round($contado - ($actual - (float)$s->saldo), 6);    // saldo que debe quedar en la primera fila
				$dif = round($meta - ((float)$s->entrada - (float)$s->salida), 6);   // se conserva saldo = entrada - salida
				$this->q($db, 'UPDATE stock_insumo SET cantidad_entrada = ?, cantidad_salida = ?, saldo = ? WHERE id_stock_insumo = ?',
					array(round((float)$s->entrada + max($dif, 0), 6), round((float)$s->salida + max(-$dif, 0), 6), $meta, (int)$s->id_stock_insumo));
			} else {
				$dif = $contado;
				$this->insertar($db, $cols, 'stock_insumo', array('id_insumo' => $f['id_insumo'], 'id_bodega' => $idBodega,
					'cantidad_entrada' => max($dif, 0), 'cantidad_salida' => max(-$dif, 0), 'saldo' => $contado), null);
			}
			$this->insertar($db, $cols, 'detalle_inventario_turno', array('id_inventario_turno' => $turnos[$idBodega],
				'id_insumo' => $f['id_insumo'], 'stock' => $actual, 'cantidad' => $contado, 'fecha_hora' => $ahora), null);
		}
		return array('insumos' => count($filas), 'con_diferencia' => $conDiferencia);
	}

	/** Comparación guardada al cerrar una caja: [{nombre, bodega, umedida, stock, contado, diferencia}]. */
	private function inventarioCierreDeCaja($db, $idCaja)
	{
		$c = $this->columnas($db, array('inventario_turno', 'detalle_inventario_turno', 'insumo', 'bodega'));
		if (!isset($c['inventario_turno'], $c['detalle_inventario_turno'], $c['insumo'], $c['bodega'])) return array();
		$res = array();
		foreach ($this->q($db, "SELECT i.nombre_insumo, COALESCE(um.nombre_umedida, '') AS umedida, b.nombre_bodega,
				COALESCE(d.stock, 0) AS stock, COALESCE(d.cantidad, 0) AS contado
			FROM inventario_turno t
			JOIN detalle_inventario_turno d ON d.id_inventario_turno = t.id_inventario_turno
			JOIN insumo i ON i.id_insumo = d.id_insumo
			LEFT JOIN umedida um ON um.id_umedida = i.id_umedida_inventario
			LEFT JOIN bodega b ON b.id_bodega = t.id_bodega
			WHERE t.id_caja = ? ORDER BY b.nombre_bodega, i.nombre_insumo", array((int)$idCaja))->result() as $r) {
			$res[] = array('nombre' => $r->nombre_insumo, 'bodega' => (string)$r->nombre_bodega, 'umedida' => $this->abreviaturaUmedida($r->umedida),
				'stock' => round((float)$r->stock, 3), 'contado' => round((float)$r->contado, 3), 'diferencia' => round((float)$r->contado - (float)$r->stock, 3));
		}
		return $res;
	}

	// ====================== Devoluciones (nota de crédito interna) ======================

	const NC_NOMBRE = 'NOTA DE CREDITO INTERNA';

	/**
	 * Venta a devolver con lo que queda disponible por línea.
	 * Se busca por id_venta o por documento + folio (puede ser de otra caja o del POS de escritorio).
	 */
	public function ventaParaDevolucion($idVenta, $idTdoc = 0, $folio = 0)
	{
		$db = $this->conexion();
		return $this->datosDevolucion($db, (int)$idVenta, (int)$idTdoc, (int)$folio, false);
	}

	private function datosDevolucion($db, $idVenta, $idTdoc, $folio, $bloquear)
	{
		$idsNc = $this->idsNotaCredito($db);
		$sel = "SELECT v.id_venta, v.id_tdocumento, v.folio, v.id_cliente, v.id_lprecio, v.subtotal, v.total,
				COALESCE(td.cod_sii, 0) AS cod_sii, COALESCE(v.folio_dte, 0) AS folio_dte,
				COALESCE(v.por_descuento, 0) AS por_descuento, (v.es_cortesia IS TRUE) AS cortesia,
				COALESCE(v.mensaje_pedido, '') AS mensaje_pedido, v.fecha_transaccion::date AS dia,
				to_char(v.fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS fecha_texto,
				td.nombre_tdocumento, COALESCE(c.nombre_cliente, '') AS nombre_cliente
			FROM venta v
			LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN cliente c ON c.id_cliente = v.id_cliente";
		if ($idVenta > 0) {
			$v = $this->q($db, $sel . ' WHERE v.id_venta = ?', array($idVenta))->row();
		} else {
			if ($idTdoc <= 0 || $folio <= 0) throw new Exception('Indica el documento y el folio', 400);
			// Si un folio se repite (contadores reiniciados), se toma el más reciente
			$v = $this->q($db, $sel . ' WHERE v.id_tdocumento = ? AND v.folio = ? ORDER BY v.id_venta DESC LIMIT 1',
				array($idTdoc, $folio))->row();
		}
		if (!$v) throw new Exception('No se encontró la venta', 404);
		if ($bloquear) $this->q($db, 'SELECT 1 FROM venta WHERE id_venta = ? FOR UPDATE', array((int)$v->id_venta));
		if (in_array((int)$v->id_tdocumento, $idsNc, true)) throw new Exception('Una nota de crédito no se puede devolver', 409);
		$electronico = in_array((int)$v->cod_sii, self::COD_SII_ELECTRONICOS);
		// Solo se emitió ante el SII si tiene folio DTE (las del POS de escritorio también lo tienen)
		if ($electronico && (int)$v->folio_dte <= 0) {
			throw new Exception('El documento aún no se emite ante el SII. Reenvíalo o anúlalo en vez de devolver.', 409);
		}
		if (strpos($v->mensaje_pedido, 'ANULADA') === 0) throw new Exception('La venta está anulada', 409);
		if ($v->cortesia === 't' || $v->cortesia === true) throw new Exception('Una cortesía no tiene monto que devolver', 409);
		if ((int)$v->total <= 0 || (int)$v->subtotal <= 0) throw new Exception('La venta no tiene monto que devolver', 409);
		// Venta a crédito que el cliente ya pagó (total o en parte) en la pestaña Créditos: no se devuelve ni se anula
		if ($this->hayPagosCredito($db)) {
			$pc = $this->q($db, 'SELECT ' . $this->sinPagosCreditoVigentes($db) . ' AS libre', array((int)$v->id_venta))->row();
			if ($pc && $pc->libre !== 't' && $pc->libre !== true) {
				throw new Exception('Esta venta a crédito ya fue pagada por el cliente (pestaña Créditos): no se puede anular ni devolver.', 409);
			}
		}

		$colsDetalle = $this->columnas($db, array('detalle_venta'));
		$colOrigenStock = isset($colsDetalle['detalle_venta']['id_detalle_venta_origen_stock_web']);
		$stockComanda = $this->columnaStockComanda($db, 'detalle_venta', 'dv');
		// 05-12-2026 (multisucursal): la NC devuelve a la bodega de donde salió cada línea (detalle_venta.id_bodega_web)
		$bodegaWebSel = isset($colsDetalle['detalle_venta']['id_bodega_web']) ? 'COALESCE(dv.id_bodega_web, 0)' : '0';
		$lineas =$this->q($db, "SELECT dv.id_detalle_venta, dv.id_producto, COALESCE(dv.id_agregado, 0) AS id_agregado,
				$stockComanda AS stock_comanda_web, $bodegaWebSel AS id_bodega_web,
				COALESCE(p.nombre_producto, 'Producto ' || dv.id_producto) || COALESCE(' + ' || pa.nombre_producto, '') AS nombre,
				dv.cantidad, dv.bruto_un, dv.subtotal, (COALESCE(dv.poriva, 1) = 0) AS exento, COALESCE(dv.porila, 0) AS porila
			FROM detalle_venta dv
			LEFT JOIN producto p ON p.id_producto = dv.id_producto
			LEFT JOIN producto pa ON pa.id_producto = dv.id_agregado AND dv.id_agregado > 0
			WHERE dv.id_venta = ? AND dv.cantidad > 0 ORDER BY dv.id_detalle_venta", array((int)$v->id_venta))->result();

		// Lo ya devuelto en notas de crédito vigentes que referencian esta venta
		$devuelto = array();
		$devueltoPorLinea = array();
		$montoDevuelto = 0;
		if ($idsNc) {
			$ref = 'nc.id_tdocumento ' . $this->sqlEn($idsNc) . ' AND nc.id_tdocumento_referencia = ? AND nc.folio_referencia = ? AND nc.fecha_referencia = ?
				AND COALESCE(nc.mensaje_pedido, \'\') NOT LIKE \'ANULADA%\'';
			$binds = array((int)$v->id_tdocumento, (int)$v->folio, $v->dia);
			$r = $this->q($db, "SELECT COALESCE(sum(-nc.total), 0) AS monto FROM venta nc WHERE $ref", $binds)->row();
			$montoDevuelto = (int)$r->monto;
			$origen = $colOrigenStock ? 'd.id_detalle_venta_origen_stock_web' : 'NULL::integer';
			foreach ($this->q($db, "SELECT d.id_producto, COALESCE(d.id_agregado, 0) AS id_agregado, d.bruto_un,
					$origen AS origen, sum(-d.cantidad) AS cantidad
				FROM venta nc JOIN detalle_venta d ON d.id_venta = nc.id_venta
				WHERE $ref GROUP BY 1, 2, 3, 4", $binds)->result() as $d) {
				if ($d->origen !== null) {
					$devueltoPorLinea[(int)$d->origen] = (float)$d->cantidad;
				} else {
					$devuelto[$d->id_producto . ':' . $d->id_agregado . ':' . (int)$d->bruto_un] = (float)$d->cantidad;
				}
			}
		}

		$res = array();
		foreach ($lineas as $l) {
			// Las devoluciones antiguas se repartían entre las líneas iguales por orden.
			$k = $l->id_producto . ':' . $l->id_agregado . ':' . (int)$l->bruto_un;
			$ya = $devueltoPorLinea[(int)$l->id_detalle_venta] ?? 0;
			if ($l->stock_comanda_web === null && isset($devuelto[$k])) {
				$ya = min((float)$l->cantidad, $devuelto[$k]);
				$devuelto[$k] -= $ya;
			}
			$res[] = ($bloquear ? array('stock_comanda_web' => $l->stock_comanda_web, 'id_bodega_web' => (int)$l->id_bodega_web) : array()) + array(
				'id_detalle_venta' => (int)$l->id_detalle_venta,
				'id_producto' => (int)$l->id_producto,
				'id_agregado' => (int)$l->id_agregado,
				'nombre' => $l->nombre,
				'cantidad' => (float)$l->cantidad,
				'devuelto' => $ya,
				'disponible' => round((float)$l->cantidad - $ya, 3),
				'bruto_un' => (int)$l->bruto_un,
				'exento' => $l->exento === 't' || $l->exento === true,
				'ila' => max(0.0, (float)$l->porila),   // v1.20.0: el ILA con que se vendió (la NC devuelve el mismo)
			);
		}

		$pagos = array();
		foreach ($this->q($db, 'SELECT pv.id_fpago, f.nombre_fpago, sum(pv.monto_pagado - COALESCE(pv.propina, 0)) AS monto
			FROM pago_venta pv JOIN fpago f ON f.id_fpago = pv.id_fpago
			WHERE pv.id_venta = ? GROUP BY 1, 2 ORDER BY 1', array((int)$v->id_venta))->result() as $pg) {
			$pagos[] = array('id_fpago' => (int)$pg->id_fpago, 'nombre_fpago' => $pg->nombre_fpago, 'monto' => (int)$pg->monto);
		}

		return array(
			'id_venta' => (int)$v->id_venta,
			'id_tdocumento' => (int)$v->id_tdocumento,
			'documento' => $v->nombre_tdocumento,
			'cod_sii' => (int)$v->cod_sii,
			// Devolución de un documento electrónico: NC electrónica (61), si la empresa emite por Cloud Apps
			'nc_electronica' => $electronico && $this->idNotaCreditoElectronica($db) > 0 && $this->dteDisponible($db),
			'folio' => (int)$v->folio,
			'fecha' => $v->fecha_texto,
			'dia' => $v->dia,
			'id_cliente' => (int)$v->id_cliente,
			'id_lprecio' => (int)$v->id_lprecio,
			'cliente' => $v->nombre_cliente,
			'subtotal' => (int)$v->subtotal,
			'total' => (int)$v->total,
			'por_descuento' => (float)$v->por_descuento,
			// Proporción pagada sobre el precio de lista (descuento global)
			'factor' => (int)$v->total / (int)$v->subtotal,
			// La NC de una factura informa el IVA como factura: IVA = round(Neto x 19%)
			'es_factura' => in_array((int)$v->cod_sii, self::COD_SII_FACTURAS) || stripos((string)$v->nombre_tdocumento, 'FACTURA') !== false,
			'monto_devuelto' => $montoDevuelto,
			'disponible' => max(0, (int)$v->total - $montoDevuelto),
			'lineas' => $res,
			'pagos' => $pagos,
		);
	}

	/**
	 * Devuelve productos de una venta: nota de crédito interna en la caja abierta.
	 * Se registra como venta en negativo, así el trigger devuelve el stock (cantidad negativa),
	 * el pago negativo baja lo recaudado por esa forma de pago y, si es crédito, la deuda del cliente.
	 *
	 * $p = {id_venta, lineas: [{id_detalle_venta, cantidad}], id_fpago, motivo, autorizacion}
	 * v1.111.1 (pedido del usuario): sin id_fpago (o 0) el dinero sale solo de las formas de pago con que se cobró la
	 * venta (repartoDevolucion). Con id_fpago se mantiene la regla anterior (una sola forma de pago elegida).
	 */
	public function registrarDevolucion($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$cols = $this->columnas($db, array('venta', 'detalle_venta', 'pago_venta', 'consolidado_ventas', 'tdocumento'));
		$factorIva = 1 + $config['por_iva'] / 100;

		$motivo = trim(isset($p['motivo']) ? (string)$p['motivo'] : '');
		if ($motivo === '') throw new Exception('Indica el motivo de la devolución', 400);
		$idFpago = (int)(isset($p['id_fpago']) ? $p['id_fpago'] : 0);
		$fpagos = array();
		foreach ($this->catalogoFpago($db, $config) as $f) $fpagos[$f['id_fpago']] = $f;
		if ($idFpago > 0 && (!isset($fpagos[$idFpago]) || $fpagos[$idFpago]['cortesia'])) throw new Exception('Elige cómo se devuelve el dinero', 400);
		$pedidas = array();
		foreach ((isset($p['lineas']) && is_array($p['lineas']) ? $p['lineas'] : array()) as $l) {
			$cant = round((float)(isset($l['cantidad']) ? $l['cantidad'] : 0), 3);
			if ($cant > 0) $pedidas[(int)$l['id_detalle_venta']] = $cant;
		}
		if (!$pedidas) throw new Exception('Indica qué productos se devuelven', 400);

		$this->claveAnulacion($db, 'admin_devolucion', 'devolución', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);

		$ahora = date('Y-m-d H:i:s');
		$dia = date('Y-m-d');
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			$c = $this->q($db, 'SELECT cerrada FROM caja WHERE id_caja = ? FOR UPDATE', array((int)$caja->id_caja))->row();
			if (!$c || $c->cerrada === 't' || $c->cerrada === true) throw new Exception('La caja ya está cerrada', 409);

			// Con la venta bloqueada, dos devoluciones simultáneas no superan lo vendido
			$v = $this->datosDevolucion($db, (int)(isset($p['id_venta']) ? $p['id_venta'] : 0), 0, 0, true);
			$ncElectronica = $v['nc_electronica'];
			// Un documento electrónico solo se devuelve con nota de crédito electrónica (si no, el SII no se entera)
			if (in_array((int)$v['cod_sii'], self::COD_SII_ELECTRONICOS) && !$ncElectronica) {
				throw new Exception('Para devolver ' . $v['documento'] . ' se necesita la facturación electrónica habilitada, la nota de crédito electrónica asignada y el terminal de Cloud Apps (Configuraciones > Facturación electrónica)', 409);
			}
			$idNc = $ncElectronica ? $this->idNotaCreditoElectronica($db) : $this->tipoNotaCredito($db, true);
			$nombreNc = $ncElectronica ? $this->q($db, 'SELECT nombre_tdocumento FROM tdocumento WHERE id_tdocumento = ?', array($idNc))->row()->nombre_tdocumento : self::NC_NOMBRE;
			if ($idFpago > 0 && $fpagos[$idFpago]['credito'] && (int)$v['id_cliente'] === (int)$config['id_cliente_publico']) {
				throw new Exception('Devolver a ' . $fpagos[$idFpago]['nombre'] . ' requiere que la venta tenga cliente', 400);
			}
			// Su cuenta corriente: devolver "a crédito" solo baja la deuda de una venta que se hizo a crédito
			$ctacte = isset($this->columnas($db, array('ctacte_cliente'))['ctacte_cliente'])
				? $this->q($db, 'SELECT id_ctacte_cliente, monto, COALESCE(pagado, 0) AS pagado FROM ctacte_cliente
					WHERE id_venta = ? AND monto > 0 ORDER BY id_ctacte_cliente LIMIT 1 FOR UPDATE', array((int)$v['id_venta']))->row()
				: null;
			if ($idFpago > 0 && $fpagos[$idFpago]['credito'] && !$ctacte) {
				throw new Exception('La venta no se hizo a crédito: elige otra forma de devolver el dinero', 400);
			}
			// 19-11-2026 (auditoría): una venta fiada que el cliente aún debe no se devuelve en efectivo/tarjeta (salía plata de
			// la caja y la deuda quedaba igual): se devuelve "a crédito", que baja la deuda. Ya pagada, se devuelve como cualquier otra.
			if ($idFpago > 0 && $ctacte && !$fpagos[$idFpago]['credito'] && (int)$ctacte->monto - (int)$ctacte->pagado > 0) {
				$nombresCredito = array();
				foreach ($fpagos as $fp) if (!empty($fp['credito'])) $nombresCredito[] = $fp['nombre'];
				throw new Exception('Esta venta se hizo a crédito y el cliente aún debe $' . number_format((int)$ctacte->monto - (int)$ctacte->pagado, 0, ',', '.')
					. ': devuélvela con ' . ($nombresCredito ? implode(' o ', array_unique($nombresCredito)) : 'la forma de pago de crédito') . ' (así baja su deuda)', 409);
			}

			$lineas = array();
			$subtotal = 0;
			$completa = true;
			foreach ($v['lineas'] as $l) {
				$cant = isset($pedidas[$l['id_detalle_venta']]) ? $pedidas[$l['id_detalle_venta']] : 0;
				unset($pedidas[$l['id_detalle_venta']]);
				if ($cant > $l['disponible'] + 0.0001) {
					throw new Exception('De ' . $l['nombre'] . ' solo quedan ' . $l['disponible'] . ' por devolver', 409);
				}
				if ($cant + 0.0001 < $l['disponible']) $completa = false;
				if ($cant <= 0) continue;
				$bruto = (int)round($l['bruto_un'] * $cant);
				$subtotal += $bruto;
				$lineas[] = $l + array('devolver' => $cant, 'bruto' => $bruto);
			}
			if ($pedidas) throw new Exception('Hay productos que no pertenecen a la venta', 400);
			if (!$lineas || $subtotal <= 0) throw new Exception('Indica qué productos se devuelven', 400);

			// Se devuelve lo pagado: con el mismo descuento global de la venta. Si se devuelve
			// todo lo que queda, el total cuadra exacto con lo pagado (sin residuos de redondeo).
			$total = $completa ? $v['disponible'] : min($v['disponible'], (int)round($subtotal * $v['factor']));
			if ($total <= 0) throw new Exception('La venta ya fue devuelta por completo', 409);
			$descuento = $subtotal - $total;
			// v1.111.1: de dónde sale el dinero {id_fpago => monto}
			$partes = $idFpago > 0 ? array($idFpago => $total) : $this->repartoDevolucion($db, $v, $fpagos, $total, $ctacte);
			// Se devuelve lo pagado: la parte exenta en proporción a las líneas exentas devueltas
			$subExento = 0;
			foreach ($lineas as $l) if ($l['exento']) $subExento += $l['bruto'];
			$exento = $subExento >= $subtotal ? $total : (int)round($total * $subExento / $subtotal);
			// La devolución de un documento exento es exenta completa
			if (in_array((int)$v['cod_sii'], array(34, 41))) {
				$exento = $total;
				foreach ($lineas as $i => $l) $lineas[$i]['exento'] = true;
			}
			// v1.20.0: con ILA el afecto se reparte entre IVA e ILA según las líneas devueltas (sin ILA, como siempre)
			$des = $this->desgloseAfecto($lineas, $total - $exento, $config['por_iva'], $v['es_factura']);
			$neto = $des['neto'];
			$iva = $des['iva'];
			$ila = $des['ila'];
			$m = $this->montos($lineas, $descuento, false, $config['por_iva']);

			// La NC electrónica toma su folio de Cloud Apps al emitirse
			$folio = $ncElectronica ? 0 : $this->siguienteFolio($db, $idNc, self::NC_NOMBRE);
			$texto = 'DEVOLUCION ' . $v['documento'] . ' N° ' . $v['folio'] . ': ' . $motivo;

			$idVenta = $this->insertar($db, $cols, 'venta', array(
				'id_tdocumento' => $idNc,
				// La nota de crédito siempre lleva cliente: el de la venta o, si no tiene, el CLIENTE HABITUAL
				'id_cliente' => $v['id_cliente'] > 0 ? $v['id_cliente'] : (int)$config['id_cliente_publico'],
				'id_lprecio' => $v['id_lprecio'],
				'id_usuario' => (int)$idUsuario,
				'fecha' => $dia . ' 00:00:00',
				'fecha_transaccion' => $ahora,
				'esconsignacion' => false,
				'subtotal' => -$subtotal,
				'descuento' => -$descuento,
				'neto' => -$neto,
				'iva' => -$iva,
				'ila' => -$ila,
				'total' => -$total,
				'id_caja' => (int)$caja->id_caja,
				'folio' => $folio,
				'id_usuario_garzon' => (int)$idUsuario,
				'id_mesa' => 0,
				'id_fpagopropina' => 0,
				'valor_propina' => 0,
				'propina_final' => 0,
				'por_comision_propina' => 0,
				'monto_comision_propina' => 0,
				// Mismo % de la venta: f_adddescuentoproducto lo reparte en las líneas
				'por_descuento' => $v['por_descuento'],
				'monto_descuento' => -$descuento,
				'subtotal_condescuento' => -$total,
				'nombre_computador' => self::COMPUTADOR,
				'version_pdv' => self::COMPUTADOR,
				'mensaje_pedido' => mb_substr($texto, 0, 200),
				'observacion' => $texto,
				'es_cortesia' => false,
				'venta_directa' => true,
				'fecha_vencimiento' => $dia,
				'id_tdocumento_referencia' => $v['id_tdocumento'],
				'folio_referencia' => $v['folio'],
				'fecha_referencia' => $v['dia'],
				'id_canal_venta' => $this->primerId($db, 'canal_venta', 'id_canal_venta', 1),
				'monto_exento' => -$exento,
				'monto_afecto' => -($total - $exento),
				'monto_cortesia' => 0,
				'vigente' => true,
				'esventa' => true,
				'subtotal_bruto' => -$subtotal,
				'subtotal_neto' => -$neto,
				'subtotal_neto_sin_descuento' => -array_sum(array_column($m['lineas'], 'neto')),
				'monto_descuento_global' => -$descuento,
				'porcentaje_descuento_global' => $v['por_descuento'],
				'descuento_global_prorrateado_bruto' => -$descuento,
				'descuento_global_prorrateado_neto' => -$descuento / $factorIva,
				'subtotal_neto_con_descuento' => -$neto,
				'monto_iva' => -$iva,
				'total_bruto_con_descuento' => -$total,
				'folio_dte' => 0,
			), 'id_venta');
			kardex_contexto($db, 'devolucion', $idUsuario, $idVenta);
			$bodegaNc = $this->bodegaDeVenta($db, (int)$v['id_venta']);
			// La nota de crédito va al mismo receptor de la factura (giro, dirección y solicitante elegidos al venderla)
			if ($this->hayReceptor($db)) {
				$this->q($db, 'INSERT INTO venta_receptor (id_venta, id_cliente, razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto,
						rut_solicita, dv_solicita, nombre_solicita, fecha)
					SELECT ?, id_cliente, razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto, rut_solicita, dv_solicita, nombre_solicita, ?
					FROM venta_receptor WHERE id_venta = ? ON CONFLICT (id_venta) DO NOTHING', array((int)$idVenta, $ahora, (int)$v['id_venta']));
			}

			foreach ($lineas as $i => $l) {
				$ml = $m['lineas'][$i];
				$descLinea = $ml['descuento'];
				$conDesc = $ml['con_descuento'];
				$netoLinea = $ml['neto'];
				$netoConDesc = $ml['neto_con_descuento'];
				$this->insertar($db, $cols, 'detalle_venta', array(
					'id_venta' => $idVenta,
					'id_producto' => $l['id_producto'],
					'stock_comanda_web' => $l['stock_comanda_web'],
					'id_detalle_venta_origen_stock_web' => $l['stock_comanda_web'] !== null ? $l['id_detalle_venta'] : null,
					'nombre_producto' => mb_substr($l['nombre'], 0, 200),
					'cantidad' => -$l['devolver'],
					'bruto_un' => $l['bruto_un'],
					'bruto_un_lista' => $l['bruto_un'],
					'precio_unitario_bruto' => $l['bruto_un'],
					'precio_unitario_neto' => $l['bruto_un'] / $ml['factor'],
					'neto_un' => $l['bruto_un'] / $ml['factor'],
					'neto_unitario' => $l['bruto_un'] / $ml['factor'],
					'subtotal' => -$l['bruto'],
					'descuento' => 0,
					'descuento_porcentual' => 0,
					'total_bruto' => -$l['bruto'],
					'neto' => -$netoLinea,
					'iva' => -(int)round($l['bruto'] - $netoLinea - $ml['ila']),
					'ila' => -(int)round($ml['ila']),
					'poriva' => $ml['exento'] ? 0 : $config['por_iva'],
					'porila' => $ml['porila'],
					'espack' => false,
					'es_merma' => false,
					'esmerma' => false,
					'id_agregado' => $l['id_agregado'],
					'id_lprecio' => $v['id_lprecio'],
					'nombre_computador' => self::COMPUTADOR,
					'fecha_transaccion' => $ahora,
					'fecha_pedido' => $ahora,
					'fecha_venta' => $dia,
					'subtotal_neto' => -$netoLinea,
					'subtotal_neto_sin_descuento' => -$netoLinea,
					'monto_descuento_global' => -$descLinea,
					'porcentaje_descuento_global' => $v['por_descuento'],
					'descuento_global_prorrateado_bruto' => -$descLinea,
					'descuento_global_prorrateado_neto' => -($descLinea / $ml['factor']),
					'subtotal_neto_con_descuento' => -$netoConDesc,
					'monto_iva' => -($conDesc - $netoConDesc - $ml['ila_con_descuento']),
					'monto_ila' => -$ml['ila_con_descuento'],
					'total_bruto_con_descuento' => -$conDesc,
					'monto_exento' => $ml['exento'] ? -$conDesc : 0,
				) + ($bodegaNc > 0 ? array('id_bodega' => $bodegaNc) : array())
				// 05-12-2026 (multisucursal): la misma bodega de la línea vendida
				+ (!empty($l['id_bodega_web']) ? array('id_bodega_web' => (int)$l['id_bodega_web']) : array()), null);
			}

			$this->registrarStockVenta($db, $cols, $idVenta, $bodegaNc, true);

			// Pago negativo: sale de la forma de pago (y si es crédito, baja la deuda vía trigger).
			// v1.111.1: una línea por cada forma de pago del reparto
			$aCredito = 0;
			foreach ($partes as $idFp => $monto) {
				if ($monto <= 0) continue;
				if (!empty($fpagos[$idFp]['credito'])) $aCredito += $monto;
				$this->insertar($db, $cols, 'pago_venta', array(
					'id_cliente' => $v['id_cliente'],
					'id_venta' => $idVenta,
					'id_fpago' => (int)$idFp,
					'fecha_vencimiento' => $dia,
					'numero_documento' => '',
					'valor_compra' => -$monto,
					'paga_con' => -$monto,
					'pagado' => 0,
					'propina' => 0,
					'subtotal' => -$monto,
					'monto_pagado' => -$monto,
					'vuelto' => 0,
					'fecha_movimiento' => $ahora,
					'fecha_pago' => $dia,
				), null);
			}

			// Devolución a crédito: baja la deuda de la venta original (la pestaña Créditos y el plazo miran esa línea).
			// La línea negativa que deja el trigger queda saldada para que la deuda no se descuente dos veces.
			if ($aCredito > 0 && $ctacte) {
				$this->q($db, 'UPDATE ctacte_cliente SET pagado = LEAST(monto, COALESCE(pagado, 0) + ?) WHERE id_ctacte_cliente = ?',
					array($aCredito, (int)$ctacte->id_ctacte_cliente));
				$this->q($db, 'UPDATE ctacte_cliente SET pagado = monto WHERE id_venta = ? AND monto < 0', array((int)$idVenta));
			}

			$db->trans_commit();
			log_message('info', 'Caja web: devolución ' . $v['documento'] . ' ' . $v['folio'] . ' por $' . $total . ' (usuario ' . (int)$idUsuario . ')');
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}

		$dte = null;
		if ($ncElectronica) {
			$dte = $this->emitirDte($db, $idVenta);
			if ($dte['ok']) $folio = $dte['folio'];
		}
		$nombres = array();
		$entregar = 0;
		foreach ($partes as $idFp => $monto) {
			if ($monto <= 0) continue;
			$nombres[] = $fpagos[$idFp]['nombre'] . (count($partes) > 1 ? ' $' . number_format($monto, 0, ',', '.') : '');
			if (!empty($fpagos[$idFp]['efectivo'])) $entregar += $monto;
		}
		return array('id_venta' => $idVenta, 'folio' => $folio, 'total' => $total, 'documento' => $nombreNc,
			'forma_pago' => implode(', ', $nombres), 'entregar' => $entregar, 'dte' => $dte);
	}

	/**
	 * v1.111.1: reparte lo que se devuelve entre las formas de pago con que se cobró la venta, sin pasar lo que queda de
	 * cada una (lo cobrado menos lo devuelto antes en otras NC). Débito, crédito, transferencia o efectivo bajan cada uno
	 * lo suyo en la caja. Con varias formas de pago, en proporción. La parte a crédito (fiado) solo baja lo que el
	 * cliente aún debe: si ya pagó la deuda, ese dinero se devuelve en efectivo. Devuelve {id_fpago => monto}.
	 */
	private function repartoDevolucion($db, $v, $fpagos, $total, $ctacte)
	{
		$efectivo = 0;
		foreach ($fpagos as $id => $f) if ($f['efectivo'] && !$f['cortesia']) { $efectivo = (int)$id; break; }
		if (!$efectivo) foreach ($fpagos as $id => $f) if (!$f['cortesia']) { $efectivo = (int)$id; break; }

		$disp = array();
		foreach ($v['pagos'] as $pg) {
			$id = (int)$pg['id_fpago'];
			if (!isset($fpagos[$id]) || $fpagos[$id]['cortesia']) continue;
			$disp[$id] = (isset($disp[$id]) ? $disp[$id] : 0) + (int)$pg['monto'];
		}
		$idsNc = $this->idsNotaCredito($db);
		if ($disp && $idsNc) {
			foreach ($this->q($db, 'SELECT pv.id_fpago, COALESCE(sum(-pv.monto_pagado), 0) AS monto
				FROM venta nc JOIN pago_venta pv ON pv.id_venta = nc.id_venta
				WHERE nc.id_tdocumento ' . $this->sqlEn($idsNc) . ' AND nc.id_tdocumento_referencia = ? AND nc.folio_referencia = ?
					AND nc.fecha_referencia = ? AND COALESCE(nc.mensaje_pedido, \'\') NOT LIKE \'ANULADA%\'
				GROUP BY 1', array((int)$v['id_tdocumento'], (int)$v['folio'], $v['dia']))->result() as $r) {
				if (isset($disp[(int)$r->id_fpago])) $disp[(int)$r->id_fpago] -= (int)$r->monto;
			}
		}
		// Crédito: hasta lo que el cliente aún debe de esta venta; lo demás (deuda ya pagada) va en efectivo
		$debe = $ctacte ? max(0, (int)$ctacte->monto - (int)$ctacte->pagado) : 0;
		foreach ($disp as $id => $m) {
			if (empty($fpagos[$id]['credito']) || $m <= 0) continue;
			$queda = min($m, $debe);
			$debe -= $queda;
			if ($m > $queda && $efectivo && $efectivo !== $id) $disp[$efectivo] = (isset($disp[$efectivo]) ? $disp[$efectivo] : 0) + ($m - $queda);
			$disp[$id] = $queda;
		}
		$disp = array_filter($disp, function ($m) { return $m > 0; });
		if (!$disp) return array($efectivo => $total);

		$suma = array_sum($disp);
		if ($suma <= $total) {
			// No debería pasar (lo devuelto nunca supera lo pagado); si falta, lo que falta va en efectivo
			$partes = $disp;
			if ($total > $suma) $partes[$efectivo] = (isset($partes[$efectivo]) ? $partes[$efectivo] : 0) + ($total - $suma);
			return $partes;
		}
		$partes = array();
		foreach ($disp as $id => $m) $partes[$id] = min($m, (int)floor($total * $m / $suma));
		$resto = $total - array_sum($partes);
		arsort($disp);
		foreach ($disp as $id => $m) {
			if ($resto <= 0) break;
			$extra = min($resto, $m - $partes[$id]);
			$partes[$id] += $extra;
			$resto -= $extra;
		}
		return array_filter($partes, function ($m) { return $m > 0; });
	}

	/** Tipos de NC: la interna y las electrónicas (cod_sii 61). */
	private function idsNotaCredito($db)
	{
		$ids = array();
		$interna = $this->tipoNotaCredito($db, false);
		if ($interna) $ids[] = $interna;
		foreach ($this->q($db, 'SELECT id_tdocumento FROM tdocumento WHERE cod_sii = ?', array(self::COD_SII_NC))->result() as $r) {
			$ids[] = (int)$r->id_tdocumento;
		}
		return array_values(array_unique($ids));
	}

	/** NC electrónica: la asignada en Configuraciones > Facturación electrónica, y solo con la facturación habilitada. */
	private function idNotaCreditoElectronica($db)
	{
		$config = $this->configuracion($db);
		if (!$config['facturacion_electronica'] || $config['id_nc'] <= 0) return 0;
		// Tiene que ser una nota de crédito electrónica (código SII 61): si en Configuraciones quedó la NC INTERNA,
		// se mandaba al SII un documento interno y Cloud Apps lo rechazaba ("La factura requiere un cliente con RUT")
		$r = $this->q($db, 'SELECT 1 FROM tdocumento WHERE id_tdocumento = ? AND COALESCE(cod_sii, 0) = 61', array((int)$config['id_nc']))->row();
		return $r ? (int)$config['id_nc'] : 0;
	}

	/** La empresa emite por Cloud Apps (credenciales y terminal configurados). */
	private function dtePrueba($db)
	{
		try {
			$c = $this->dte()->configuracion($db);
			return $c && !empty($c['prueba']);
		} catch (Throwable $e) {
			log_message('error', 'Mcaja::dtePrueba: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
			return false;
		}
	}

	private $dteMotivoCache = null;
	private function dteMotivo($db)
	{
		if ($this->dteMotivoCache === null) {
			try { $this->dteMotivoCache = (string)$this->dte()->motivoSinEmision($db); } catch (Throwable $e) { $this->dteMotivoCache = ''; }
			if ($this->dteMotivoCache === '') $this->dteMotivoCache = 'requiere emisión SII';
		}
		return $this->dteMotivoCache;
	}

	private function dteDisponible($db)
	{
		if ($this->dteConfig === null) $this->dteConfig = $this->dte()->configuracion($db) ? 1 : 0;
		return $this->dteConfig === 1;
	}
	private $dteConfig = null;

	/** "IN (1, 2)" para listas de enteros (nunca vacía). */
	private function sqlEn($ids)
	{
		$ids = array_map('intval', (array)$ids);
		return 'IN (' . ($ids ? implode(', ', $ids) : '-1') . ')';
	}

	/** Tipo de documento de la NC interna; se crea la primera vez que se usa (no es para venta ni electrónico). */
	private function tipoNotaCredito($db, $crear)
	{
		$r = $this->q($db, 'SELECT id_tdocumento FROM tdocumento WHERE upper(trim(nombre_tdocumento)) = ? ORDER BY id_tdocumento LIMIT 1',
			array(self::NC_NOMBRE))->row();
		if ($r) return (int)$r->id_tdocumento;
		if (!$crear) return 0;
		$cols = $this->columnas($db, array('tdocumento'));
		return (int)$this->insertar($db, $cols, 'tdocumento', array(
			'nombre_tdocumento' => self::NC_NOMBRE,
			'cod_sii' => 0,
			'folio' => 0,
			'folio_final' => 0,
			'para_venta' => false,
			'para_compra' => false,
			'boleta_fiscal' => false,
			'categoria_boleta' => false,
			'categoria_factura' => false,
			'requiere_cliente' => false,
		), 'id_tdocumento');
	}

	/**
	 * Correlativo tras el mayor folio emitido: si el contador quedó atrás (se reinició o lo movió
	 * otro sistema) no se repiten folios. El UPDATE bloquea la fila, así dos cajas no toman el mismo.
	 */
	private function siguienteFolio($db, $idTdoc, $nombre)
	{
		$r = $this->q($db, 'UPDATE tdocumento SET folio = GREATEST(COALESCE(folio, 0),
				COALESCE((SELECT max(v.folio) FROM venta v WHERE v.id_tdocumento = ?), 0)) + 1
			WHERE id_tdocumento = ?
			RETURNING folio, COALESCE(folio_final, 0) AS folio_final', array($idTdoc, $idTdoc))->row();
		if (!$r) throw new Exception('Tipo de documento no encontrado', 400);
		$folio = (int)$r->folio;
		if ($r->folio_final > 0 && $folio > $r->folio_final) {
			throw new Exception('No quedan folios disponibles para ' . $nombre, 409);
		}
		return $folio;
	}

	// ====================== Stock ======================

	/** Insumos a descontar por cada línea, con la fórmula de f_addconsolidado. */
	private function consumoInsumos($db, $idReceta, $cantidad)
	{
		if ($idReceta <= 0) return array();
		return $this->q($db, "SELECT i.id_insumo, i.nombre_insumo,
				(((i.umedida_inventario / NULLIF(i.umedida_receta, 0)) * d.cantidad) / NULLIF(r.rendimiento, 0)) * ? AS cantidad
			FROM detalle_receta d
			JOIN receta r ON d.id_receta = r.id_receta
			JOIN insumo i ON d.id_insumo = i.id_insumo
			WHERE r.id_receta = ? AND d.vigente = true", array($cantidad, $idReceta))->result();
	}

	/** Productos marcados "venta según stock": no se venden si algún insumo no alcanza. */
	private function validarStock($db, $lineas)
	{
		$necesario = array();
		foreach ($lineas as $l) {
			if (!$l['segun_stock']) continue;
			foreach ($l['recetas'] as $rc) {
				list($idReceta, $idBodega) = $rc;
				foreach ($this->consumoInsumos($db, $idReceta, $l['cantidad']) as $ins) {
					$k = $idBodega . ':' . (int)$ins->id_insumo;
					if (!isset($necesario[$k])) $necesario[$k] = array('nombre' => $ins->nombre_insumo, 'producto' => $l['nombre'], 'cantidad' => 0);
					$necesario[$k]['cantidad'] += (float)$ins->cantidad;
				}
			}
		}
		foreach ($necesario as $k => $n) {
			list($idBodega, $idInsumo) = explode(':', $k);
			$s = $this->q($db, 'SELECT COALESCE(sum(saldo), 0) AS saldo FROM stock_insumo WHERE id_bodega = ? AND id_insumo = ?',
				array((int)$idBodega, (int)$idInsumo))->row();
			if ((float)$s->saldo < $n['cantidad']) {
				throw new Exception('Stock insuficiente de ' . $n['nombre'] . ' para ' . $n['producto']
					. ' (disponible ' . round((float)$s->saldo, 2) . ')', 409);
			}
		}
	}

	/**
	 * v1.27.0: insumos vigentes con stock mínimo (insumo.stock_minimo_web > 0) cuyo stock total (todas las bodegas) llegó
	 * a ese número o bajó de él. Los más cerca de acabarse primero. Sin la migración 20261121120000: lista vacía.
	 */
	public function stockBajo()
	{
		$db = $this->conexion();
		$c = $this->columnas($db, array('insumo', 'stock_insumo'));
		if (!isset($c['insumo']['stock_minimo_web'], $c['stock_insumo'])) return array();
		$filas = $this->q($db, "SELECT i.id_insumo, i.nombre_insumo AS nombre, i.stock_minimo_web AS minimo, COALESCE(s.saldo, 0) AS saldo,
				COALESCE(um.nombre_umedida, '') AS unidad
			FROM insumo i
			LEFT JOIN (SELECT id_insumo, sum(saldo) AS saldo FROM stock_insumo GROUP BY id_insumo) s ON s.id_insumo = i.id_insumo
			LEFT JOIN umedida um ON um.id_umedida = i.id_umedida_inventario
			WHERE COALESCE(i.stock_minimo_web, 0) > 0 AND i.vigente IS NOT FALSE AND COALESCE(s.saldo, 0) <= i.stock_minimo_web
			ORDER BY COALESCE(s.saldo, 0) / i.stock_minimo_web, i.nombre_insumo
			LIMIT 30")->result();
		return array_map(function ($f) {
			return array('id_insumo' => (int)$f->id_insumo, 'nombre' => $f->nombre, 'minimo' => cortar_decimales($f->minimo),   // v1.98.0: aviso de stock bajo, sin redondear
				'saldo' => cortar_decimales($f->saldo), 'unidad' => $f->unidad);
		}, $filas);
	}

	private function tieneTriggerStock($db)
	{
		$r = $this->q($db, "SELECT 1 FROM pg_trigger t JOIN pg_proc p ON p.oid = t.tgfoid
			WHERE t.tgrelid = 'public.detalle_venta'::regclass AND p.proname = 'f_addconsolidado'
				AND NOT t.tgisinternal AND t.tgenabled IN ('O', 'A') LIMIT 1")->row();
		return (bool)$r;
	}

	private function columnaStockComanda($db, $tabla, $alias)
	{
		$cols = $this->columnas($db, array($tabla));
		return isset($cols[$tabla]['stock_comanda_web']) ? "$alias.stock_comanda_web" : 'NULL';
	}

	/** Completa el consolidado de las líneas omitidas por el trigger y mueve su stock cuando corresponde. */
	private function registrarStockVenta($db, $cols, $idVenta, $idBodega, $esDevolucion = false)
	{
		$conTrigger = $this->tieneTriggerStock($db);
		$movimientos = array();
		foreach ($this->lineasStock($db, $idVenta, $idBodega, false, $conTrigger) as $l) {
			$registrado = $l->stock_comanda_web !== null;
			$consumo = $registrado ? json_decode($l->stock_comanda_web, true, 512, JSON_THROW_ON_ERROR) : array();
			if (isset($cols['consolidado_ventas'])) {
				$this->insertar($db, $cols, 'consolidado_ventas', array(
					'id_venta' => $idVenta,
					'id_dventa' => (int)$l->id_detalle_venta,
					'cantidad' => (float)$l->cantidad,
					'id_producto' => (int)$l->id_producto,
					'id_bodega' => (int)($consumo[0]['bodega'] ?? $l->id_bodega),
				), null);
			}
			if ($registrado) {
				if ($esDevolucion) $movimientos[] = array('stock_comanda_web' => $l->stock_comanda_web, 'cantidad' => (float)$l->cantidad);
				continue;
			}
			$this->moverStock($db, (int)$l->id_receta, (int)$l->id_bodega, (float)$l->cantidad, 1);
			$this->moverStock($db, (int)$l->id_receta_agregado, (int)$l->id_bodega, (float)$l->cantidad, 1);
		}
		$this->moverStockComanda($db, $movimientos);
	}

	/** Invierte el consumo de la comanda o de la venta, según el origen de cada línea. */
	private function revertirStock($db, $idVenta)
	{
		$movimientos = array();
		foreach ($this->lineasStock($db, $idVenta, 0, true) as $l) {
			if ($l->stock_comanda_web !== null) {
				$movimientos[] = array('stock_comanda_web' => $l->stock_comanda_web, 'cantidad' => -(float)$l->cantidad);
				continue;
			}
			$this->moverStock($db, (int)$l->id_receta, (int)$l->id_bodega, (float)$l->cantidad, -1);
			$this->moverStock($db, (int)$l->id_receta_agregado, (int)$l->id_bodega, (float)$l->cantidad, -1);
		}
		$this->moverStockComanda($db, $movimientos);
	}

	private function lineasStock($db, $idVenta, $idBodega = 0, $segunConsolidado = false, $soloComandas = false)
	{
		// 05-12-2026 (multisucursal): la bodega que resolvió la web al vender (id_bodega_web); sin ella, la del producto (como antes)
		$cdv = $this->columnas($db, array('detalle_venta'));
		$bodega = isset($cdv['detalle_venta']['id_bodega_web']) ? 'COALESCE(NULLIF(d.id_bodega_web, 0), p.id_bodega, 0)' : 'COALESCE(p.id_bodega, 0)';
		if ($idBodega > 0) {
			$bodega = (int)$idBodega;
		} elseif ($segunConsolidado) {
			$c = $this->columnas($db, array('consolidado_ventas'));
			if (isset($c['consolidado_ventas']['id_dventa'], $c['consolidado_ventas']['id_bodega'])) {
				$bodega = 'COALESCE((SELECT cv.id_bodega FROM consolidado_ventas cv WHERE cv.id_dventa = d.id_detalle_venta AND cv.id_bodega > 0
					ORDER BY cv.id_bodega LIMIT 1), p.id_bodega, 0)';
			}
		}
		$consumo = $this->columnaStockComanda($db, 'detalle_venta', 'd');
		return $this->q($db, 'SELECT d.id_detalle_venta, d.id_producto, d.cantidad, ' . $consumo . ' AS stock_comanda_web,
				COALESCE(p.id_receta, 0) AS id_receta,
				' . $bodega . ' AS id_bodega, COALESCE(pa.id_receta, 0) AS id_receta_agregado
			FROM detalle_venta d
			JOIN producto p ON p.id_producto = d.id_producto
			LEFT JOIN producto pa ON pa.id_producto = d.id_agregado AND d.id_agregado > 0
			WHERE d.id_venta = ?' . ($soloComandas ? " AND $consumo IS NOT NULL" : ''), array((int)$idVenta))->result();
	}

	/**
	 * Bodega de donde salió el stock de una venta, para devolverlo ahí con la nota de crédito: la única bodega de su
	 * consolidado_ventas; si salió de varias (bodega de cada producto) o no hay registro, 0 = la de cada producto (como antes).
	 * Sin consolidado, la bodega de la caja con que se vendió (Control de cajas).
	 */
	private function bodegaDeVenta($db, $idVenta)
	{
		$c = $this->columnas($db, array('consolidado_ventas', 'venta', 'caja', 'control_caja'));
		if (isset($c['consolidado_ventas']['id_venta'], $c['consolidado_ventas']['id_bodega'])) {
			$r = $this->q($db, 'SELECT min(id_bodega) AS b, count(DISTINCT id_bodega) AS n FROM consolidado_ventas
				WHERE id_venta = ? AND id_bodega > 0', array((int)$idVenta))->row();
			if ($r && (int)$r->n > 0) return (int)$r->n === 1 ? (int)$r->b : 0;
		}
		if (isset($c['venta']['id_caja'], $c['caja']['id_control_caja'], $c['control_caja']['id_bodega'])) {
			$r = $this->q($db, 'SELECT COALESCE(cc.id_bodega, 0) AS b FROM venta v JOIN caja c ON c.id_caja = v.id_caja
				JOIN control_caja cc ON cc.id_control_caja = c.id_control_caja WHERE v.id_venta = ?', array((int)$idVenta))->row();
			if ($r && (int)$r->b > 0 && $this->q($db, 'SELECT 1 FROM bodega WHERE id_bodega = ?', array((int)$r->b))->row()) return (int)$r->b;
		}
		return 0;
	}

	/** $signo 1 = salida (venta), -1 = devuelve la salida (anulación). */
	private function moverStock($db, $idReceta, $idBodega, $cantidad, $signo)
	{
		foreach ($this->consumoInsumos($db, $idReceta, $cantidad) as $ins) {
			$c = $signo * (float)$ins->cantidad;
			$this->q($db, 'UPDATE stock_insumo SET cantidad_salida = COALESCE(cantidad_salida, 0) + ?,
					saldo = COALESCE(cantidad_entrada, 0) - (COALESCE(cantidad_salida, 0) + ?)
				WHERE id_bodega = ? AND id_insumo = ?', array($c, $c, $idBodega, (int)$ins->id_insumo));
		}
	}

	/** Registra el consumo por unidad de cada línea para conservarlo al dividir, mover o devolver el pedido. */
	private function guardarStockComanda($db, $lineas, $idBodegaVenta)
	{
		$recetas = array();
		foreach ($lineas as &$linea) {
			$consumo = array();
			foreach ($linea['recetas'] as list($idReceta, $idBodega)) {
				if ($idReceta <= 0) continue;
				$idBodega = (int)$idBodega ?: $idBodegaVenta;
				if (!isset($recetas[$idReceta])) $recetas[$idReceta] = $this->consumoInsumos($db, $idReceta, 1);
				foreach ($recetas[$idReceta] as $insumo) {
					// v1.94.0: ahora es siempre así, y la comanda no se puede trabar por una receta incompleta. Al cobrar, una receta
					// sin unidades o sin bodega tampoco descontaba nada: se omite igual que allí y queda en el registro.
					if ($insumo->cantidad === null || $idBodega <= 0) {
						log_message('error', 'Stock al enviar la comanda: no se descuenta ' . $insumo->nombre_insumo . ' de ' . $linea['nombre']
							. ($insumo->cantidad === null ? ' (revisa las unidades y el rendimiento de la receta)' : ' (sin bodega asignada)'));
						continue;
					}
					if ((float)$insumo->cantidad === 0.0) continue;
					$consumo[] = array('bodega' => $idBodega, 'insumo' => (int)$insumo->id_insumo,
						'por_unidad' => (float)$insumo->cantidad, 'nombre' => $insumo->nombre_insumo);
				}
			}
			$linea['stock_comanda_web'] = json_encode($consumo, JSON_THROW_ON_ERROR);
		}
		unset($linea);
		$this->moverStockComanda($db, $lineas);
		return array_column($lineas, 'stock_comanda_web');
	}

	/** $signo negativo devuelve lo que salió. Las notas de crédito ya traen su cantidad en negativo. */
	private function moverStockComanda($db, $lineas, $signo = 1)
	{
		$movimientos = array();
		foreach ($lineas as $linea) {
			if (!isset($linea['stock_comanda_web'])) continue;
			foreach (json_decode($linea['stock_comanda_web'], true, 512, JSON_THROW_ON_ERROR) as $consumo) {
				$clave = $consumo['insumo'] . ':' . $consumo['bodega'];
				if (!isset($movimientos[$clave])) $movimientos[$clave] = $consumo + array('salida' => 0.0, 'producto' => null);
				$movimientos[$clave]['salida'] += $signo * $linea['cantidad'] * $consumo['por_unidad'];
				if ($signo > 0 && !empty($linea['segun_stock'])) $movimientos[$clave]['producto'] = $linea['nombre'];
			}
		}
		ksort($movimientos, SORT_STRING);
		foreach ($movimientos as $m) {
			$bodega = (int)$m['bodega'];
			$insumo = (int)$m['insumo'];
			$salida = $m['salida'];
			// El candado también cubre el caso en que todavía no hay una fila de stock para esta bodega.
			$this->q($db, 'SELECT pg_advisory_xact_lock(hashtext(?), ?)', array('resto_stock_comanda:' . $insumo, $bodega));
			$filas = $this->q($db, 'SELECT id_stock_insumo, saldo FROM stock_insumo
				WHERE id_bodega = ? AND id_insumo = ? ORDER BY id_stock_insumo FOR UPDATE', array($bodega, $insumo))->result_array();
			if ($m['producto'] !== null) {
				$saldo = (float)array_sum(array_column($filas, 'saldo'));
				if ($saldo + 0.000000001 < $salida) {
					throw new Exception('Stock insuficiente de ' . $m['nombre'] . ' para ' . $m['producto']
						. ' (disponible ' . decimales_max3($saldo) . ')', 409);
				}
			}
			if ($filas) {
				$this->q($db, 'UPDATE stock_insumo SET cantidad_salida = COALESCE(cantidad_salida, 0) + ?,
					saldo = COALESCE(cantidad_entrada, 0) - (COALESCE(cantidad_salida, 0) + ?) WHERE id_stock_insumo = ?',
					array($salida, $salida, (int)$filas[0]['id_stock_insumo']));
			} elseif ($salida != 0.0) {
				$r = $this->q($db, 'INSERT INTO stock_insumo (id_bodega, id_insumo, cantidad_entrada, cantidad_salida, saldo)
					SELECT id_bodega, ?, 0, ?, ? FROM bodega WHERE id_bodega = ? RETURNING id_stock_insumo',
					array($insumo, $salida, -$salida, $bodega))->row();
				if (!$r) throw new Exception('La bodega de ' . $m['nombre'] . ' ya no existe', 409);
			}
		}
	}

	// ====================== Delivery (18-11-2026) ======================
	// Módulo aparte de venta directa y mesas, sin mesa (pedido del usuario). Tabla propia de la web, delivery_pedido
	// (migración 20261118100000); el POS de escritorio no lo usa. En cada pedido se elige:
	// - cobrar ahora: es una venta directa con los datos de entrega (registrarVenta con $p['delivery']);
	// - cobrar al entregar: se guarda el pedido y sale la comanda (guardarDeliveryPendiente); al cobrarlo es una venta
	//   directa con lo guardado (registrarVenta con $p['id_delivery']) y no vuelve a salir la comanda.
	// El costo de envío es una línea de la boleta: el producto y el valor de Configuraciones > Delivery.

	const DELIVERY_ESTADOS = array('preparando', 'en_camino', 'entregado', 'anulado');

	private function hayDelivery($db)
	{
		return isset($this->columnas($db, array('delivery_pedido'))['delivery_pedido']);
	}

	/** Lo que la pestaña Delivery necesita (sectores, repartidores y el envío); null si el delivery está apagado. */
	private function datosDelivery($db, $config)
	{
		if (empty($config['delivery']) || !$this->hayDelivery($db)) return null;
		$sectores = array();
		if (isset($this->columnas($db, array('sector'))['sector'])) {
			foreach ($this->q($db, "SELECT id_sector, nombre_sector FROM sector WHERE trim(COALESCE(nombre_sector, '')) <> '' ORDER BY nombre_sector")->result() as $s) {
				$sectores[] = array('id' => (int)$s->id_sector, 'nombre' => (string)$s->nombre_sector);
			}
		}
		$repartidores = array();
		foreach ($this->q($db, "SELECT id_usuario, nombre_usuario FROM usuario WHERE vigente IS NOT FALSE AND trim(COALESCE(nombre_usuario, '')) <> ''
			ORDER BY nombre_usuario")->result() as $u) {
			$repartidores[] = array('id' => (int)$u->id_usuario, 'nombre' => (string)$u->nombre_usuario);
		}
		$envio = null;
		try {
			$l = $this->lineaEnvio($db, $config);
			if ($l) {
				$l = $this->conIla($db, array($l))[0];   // v1.20.0: la pantalla calcula el envío con su ILA, como el servidor
				$envio = array('id_producto' => $l['id_producto'], 'nombre' => $l['nombre'], 'monto' => $l['bruto'], 'exento' => $l['exento'], 'ila' => $l['ila']);
			}
		} catch (Exception $e) {
			$envio = null;   // producto del envío borrado: sin envío (al cobrar se avisa)
		}
		return array('sectores' => $sectores, 'repartidores' => $repartidores, 'envio' => $envio);
	}

	/**
	 * Línea de la boleta con el costo de envío (Configuraciones > Delivery: producto y valor). $monto = el guardado en un
	 * pedido pendiente (null = el de Configuraciones). null si no hay envío.
	 */
	private function lineaEnvio($db, $config, $monto = null)
	{
		$monto = $monto === null ? (int)$config['delivery_costo_envio'] : (int)$monto;
		$id = (int)$config['delivery_producto_envio'];
		if ($monto <= 0 || $id <= 0) return null;
		$p = $this->q($db, 'SELECT p.id_producto, p.nombre_producto, ' . $this->sqlExento($db, 'p') . ' AS exento FROM producto p WHERE p.id_producto = ?',
			array($id))->row();
		if (!$p) throw new Exception('El producto del costo de envío (Configuraciones > Delivery) ya no existe: elige otro', 409);
		return array(
			'id_producto' => $id, 'nombre' => (string)$p->nombre_producto, 'cantidad' => 1, 'unitario' => $monto, 'bruto' => $monto,
			'id_agregado' => 0, 'nota' => '', 'segun_stock' => false, 'recetas' => array(), 'exento' => $p->exento === 't' || $p->exento === true,
			'es_envio' => true,
		);
	}

	/** Datos de entrega revisados (nombre, teléfono, dirección obligatorios; sector y repartidor deben existir). */
	private function datosEntrega($db, $d)
	{
		$d = is_array($d) ? $d : array();
		$texto = function ($k, $max) use ($d) {
			return mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)(isset($d[$k]) && is_scalar($d[$k]) ? $d[$k] : ''))), 0, $max);
		};
		$e = array(
			'nombre' => $texto('nombre', 120), 'telefono' => $texto('telefono', 30), 'direccion' => $texto('direccion', 250),
			'referencia' => $texto('referencia', 250), 'observacion' => $texto('observacion', 250),
			'id_sector' => (int)(isset($d['id_sector']) ? $d['id_sector'] : 0), 'id_repartidor' => (int)(isset($d['id_repartidor']) ? $d['id_repartidor'] : 0),
		);
		if ($e['nombre'] === '') throw new Exception('Falta el nombre de quien recibe el delivery', 400);
		if (!preg_match('/^\+?[0-9][0-9 ()-]{5,}$/', $e['telefono'])) throw new Exception('Falta el teléfono del delivery (solo números)', 400);
		if ($e['direccion'] === '') throw new Exception('Falta la dirección del delivery', 400);
		if ($e['id_sector'] && !$this->q($db, 'SELECT 1 FROM sector WHERE id_sector = ?', array($e['id_sector']))->row()) {
			throw new Exception('El sector elegido ya no existe', 400);
		}
		if ($e['id_repartidor'] && !$this->q($db, 'SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array($e['id_repartidor']))->row()) {
			throw new Exception('El repartidor elegido ya no existe o no está vigente', 400);
		}
		return $e;
	}

	/** Lo pedido tal como llega de la pantalla, solo lo necesario para volver a armarlo al cobrar. */
	private function detalleDelivery($items)
	{
		$res = array();
		foreach (is_array($items) ? $items : array() as $it) {
			if (!is_array($it) || empty($it['id_producto'])) continue;
			$res[] = array(
				'id_producto' => (int)$it['id_producto'], 'cantidad' => round((float)(isset($it['cantidad']) ? $it['cantidad'] : 0), 3),
				'agregados' => array_values(array_map('intval', isset($it['agregados']) && is_array($it['agregados']) ? $it['agregados'] : array())),
				'nota' => mb_substr(trim((string)(isset($it['nota']) && is_scalar($it['nota']) ? $it['nota'] : '')), 0, 200),
			);
			// 19-11-2026: mensaje de cada agregado {id_agregado: texto}
			$na = array();
			foreach (isset($it['notas_agregados']) && is_array($it['notas_agregados']) ? $it['notas_agregados'] : array() as $k => $t) {
				if (is_scalar($t) && trim((string)$t) !== '' && count($na) < 20) $na[(string)(int)$k] = mb_substr(trim((string)$t), 0, 60);
			}
			if ($na) $res[count($res) - 1]['notas_agregados'] = $na;
			// v1.35.0: los agregados que van como extra (con costo)
			if (!empty($it['extras']) && is_array($it['extras'])) {
				$res[count($res) - 1]['extras'] = array_values(array_intersect(array_map('intval', $it['extras']), $res[count($res) - 1]['agregados']));
			}
			// v1.25.0: lo armado de una promo de sushi (armarLineas lo valida)
			if (isset($it['sushi']) && is_array($it['sushi'])) $res[count($res) - 1]['sushi'] = $it['sushi'];
			if (count($res) >= 200) break;
		}
		return $res;
	}

	/** Graba el pedido (dentro de la transacción de quien llama). Devuelve id_delivery. */
	private function insertarDelivery($db, $e, $extra)
	{
		$r = $this->q($db, 'INSERT INTO delivery_pedido (id_caja, id_usuario, id_cliente, nombre, telefono, direccion, referencia, id_sector,
				observacion, id_lprecio, detalle, subtotal, costo_envio, total, cobrar_al_entregar, id_venta, estado, id_repartidor, fecha_estado)
			VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, 0), ?, ?, ?::jsonb, ?, ?, ?, ?, ?, \'preparando\', NULLIF(?, 0), now()) RETURNING id_delivery',
			array((int)$extra['id_caja'], (int)$extra['id_usuario'], $extra['id_cliente'] ? (int)$extra['id_cliente'] : null,
				$e['nombre'], $e['telefono'], $e['direccion'], $e['referencia'], $e['id_sector'], $e['observacion'], (int)$extra['id_lprecio'],
				json_encode($extra['detalle']), (int)$extra['subtotal'], (int)$extra['costo_envio'], (int)$extra['total'],
				!empty($extra['cobrar_al_entregar']) ? 't' : 'f', $extra['id_venta'] ? (int)$extra['id_venta'] : null, $e['id_repartidor']))->row();
		return (int)$r->id_delivery;
	}

	/**
	 * Delivery a cobrar al entregar: se guarda el pedido (con los precios del servidor) y se devuelve la comanda para
	 * imprimirla. El descuento se aplica al cobrarlo. Devuelve {id_delivery, total, comanda, observacion}.
	 */
	public function guardarDeliveryPendiente($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		if (empty($config['delivery']) || !$this->hayDelivery($db)) throw new Exception('El delivery no está habilitado (Configuraciones > Delivery)', 409);
		$cols = $this->columnas($db, array('producto'));
		$entrega = $this->datosEntrega($db, isset($p['delivery']) ? $p['delivery'] : null);
		$idLprecio = !empty($p['id_lprecio']) ? (int)$p['id_lprecio'] : $config['id_lprecio_publico'];
		$idCliente = (int)(isset($p['id_cliente']) ? $p['id_cliente'] : 0);
		if ($idCliente && !$this->q($db, 'SELECT 1 FROM cliente WHERE id_cliente = ?', array($idCliente))->row()) throw new Exception('El cliente no existe', 400);
		$detalle = $this->detalleDelivery(isset($p['detalle']) ? $p['detalle'] : null);
		list($lineas, $subtotal, $notas, $comanda) = $this->armarLineas($db, $config, $cols, $detalle, $idLprecio);
		$this->validarStock($db, $lineas);
		$envio = $this->lineaEnvio($db, $config);
		$costoEnvio = $envio ? (int)$envio['bruto'] : 0;
		// 18-11-2026: el descuento puesto al tomar el pedido queda guardado (antes se perdía y había que ponerlo de nuevo al
		// cobrar). Mismas reglas que al vender; la autorización se pide ahora y al cobrarlo no se vuelve a pedir.
		$descuento = max(0, (int)(isset($p['descuento']) ? $p['descuento'] : 0));
		if ($descuento > 0) {
			if (!$this->hayDescuentoDelivery($db)) {
				throw new Exception('Para guardar un delivery con descuento falta aplicar las migraciones (php index.php despliegue esquema)', 409);
			}
			$bruto = $subtotal + $costoEnvio;
			if ($descuento > $bruto) throw new Exception('El descuento no puede superar el subtotal', 400);
			if ($config['por_maximo_descuento'] < 100 && $descuento > (int)round($bruto * $config['por_maximo_descuento'] / 100)) {   // v1.24.1
				throw new Exception(self::textoTopeDescuento($config['por_maximo_descuento']), 400);
			}
			if ($config['descuento_cliente'] && (!$idCliente || $idCliente === $config['id_cliente_publico'])) {
				throw new Exception('Para hacer un descuento debes elegir el cliente de la venta (Configuraciones > Descuentos > Requerir cliente)', 400);
			}
			if ($config['admin_descuento']) {
				$this->exigirAutorizacion($db, 'descuento', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);
			}
		}
		$total = $subtotal + $costoEnvio - $descuento;
		$db->trans_begin();
		try {
			$id = $this->insertarDelivery($db, $entrega, array('id_caja' => (int)$caja->id_caja, 'id_usuario' => (int)$idUsuario,
				'id_cliente' => $idCliente, 'id_lprecio' => $idLprecio, 'detalle' => $detalle, 'subtotal' => $subtotal,
				'costo_envio' => $costoEnvio, 'total' => $total, 'cobrar_al_entregar' => true, 'id_venta' => null));
			$this->guardarDescuentoDelivery($db, $id, $descuento);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('id_delivery' => $id, 'total' => $total, 'comanda' => $comanda, 'observacion' => $entrega['observacion'],
			'entrega' => $this->entregaComanda($entrega));
	}

	/** delivery_pedido.descuento (migración 20261118120000). */
	private function hayDescuentoDelivery($db)
	{
		$c = $this->columnas($db, array('delivery_pedido'));
		return isset($c['delivery_pedido']['descuento']);
	}

	/** Graba el descuento del pedido (NULL = sin descuento). Sin la columna no hace nada (el delivery funciona igual). */
	private function guardarDescuentoDelivery($db, $idDelivery, $descuento)
	{
		if (!$this->hayDescuentoDelivery($db)) return;
		$this->q($db, 'UPDATE delivery_pedido SET descuento = NULLIF(?, 0) WHERE id_delivery = ?', array(max(0, (int)$descuento), (int)$idDelivery));
	}

	/** 18-11-2026: lo de la entrega que va impreso en la comanda del delivery. */
	private function entregaComanda($e)
	{
		return array('direccion' => $e['direccion'], 'referencia' => $e['referencia'], 'telefono' => $e['telefono']);
	}

	/**
	 * Pedidos para la pestaña Delivery: los de hoy y los que siguen abiertos (no entregados ni anulados) de otros días.
	 * $todos = true: también los entregados y anulados de hoy (si no, solo los abiertos).
	 */
	public function listarDelivery($todos = false)
	{
		$db = $this->conexion();
		if (!$this->hayDelivery($db)) return array();
		$tieneSector = isset($this->columnas($db, array('sector'))['sector']);
		$q = "SELECT d.id_delivery, to_char(d.fecha AT TIME ZONE ?, 'DD/MM HH24:MI') AS hora, d.nombre, d.telefono, d.direccion, d.referencia,
				d.id_sector, " . ($tieneSector ? 's.nombre_sector' : "''") . " AS sector, d.observacion, d.detalle, d.subtotal, d.costo_envio, d.total,
				d.cobrar_al_entregar, d.id_venta, d.estado, d.id_repartidor, r.nombre_usuario AS repartidor, u.nombre_usuario AS atendio,
				to_char(d.fecha_entrega AT TIME ZONE ?, 'HH24:MI') AS hora_entrega, d.motivo_anulacion,
				v.folio_dte, td.nombre_tdocumento AS documento, (COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS venta_anulada,
				(SELECT string_agg(f.nombre_fpago, ', ' ORDER BY f.nombre_fpago) FROM pago_venta pv JOIN fpago f ON f.id_fpago = pv.id_fpago
					WHERE pv.id_venta = d.id_venta) AS formas_pago
			FROM delivery_pedido d
			" . ($tieneSector ? 'LEFT JOIN sector s ON s.id_sector = d.id_sector' : '') . "
			LEFT JOIN usuario r ON r.id_usuario = d.id_repartidor
			LEFT JOIN usuario u ON u.id_usuario = d.id_usuario
			LEFT JOIN venta v ON v.id_venta = d.id_venta
			LEFT JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			WHERE ((d.estado NOT IN ('entregado', 'anulado') AND d.fecha > now() - interval '7 days')"
			. ($todos ? " OR (d.fecha AT TIME ZONE ?)::date = (now() AT TIME ZONE ?)::date" : '') . ")"
			// 05-12-2026 (multisucursal): los delivery de cajas de la sucursal de trabajo (y los de cajas sin sucursal)
			. $this->filtroCajaSucursal($db, 'd.id_caja') . "
			ORDER BY d.id_delivery DESC LIMIT 300";
		$binds = array(self::TZ, self::TZ);
		if ($todos) { $binds[] = self::TZ; $binds[] = self::TZ; }
		// Nombres de los productos para mostrar lo pedido y armar el mensaje de WhatsApp
		$filas = $this->q($db, $q, $binds)->result_array();
		$ids = array();
		foreach ($filas as $f) foreach ((array)json_decode((string)$f['detalle'], true) as $it) $ids[(int)$it['id_producto']] = true;
		$nombres = array();
		if ($ids) {
			foreach ($this->q($db, 'SELECT id_producto, nombre_producto FROM producto WHERE id_producto IN (' . implode(',', array_map('intval', array_keys($ids))) . ')')->result() as $pr) {
				$nombres[(int)$pr->id_producto] = (string)$pr->nombre_producto;
			}
		}
		foreach ($filas as &$f) {
			$items = array();
			foreach ((array)json_decode((string)$f['detalle'], true) as $it) {
				$items[] = array('nombre' => isset($nombres[(int)$it['id_producto']]) ? $nombres[(int)$it['id_producto']] : ('Producto ' . (int)$it['id_producto']),
					'cantidad' => (float)$it['cantidad'], 'nota' => (string)(isset($it['nota']) ? $it['nota'] : ''));
			}
			$f['items'] = $items;
			unset($f['detalle']);
			foreach (array('id_delivery', 'id_sector', 'subtotal', 'costo_envio', 'total', 'id_venta', 'id_repartidor', 'folio_dte') as $k) $f[$k] = (int)$f[$k];
			$f['cobrar_al_entregar'] = $f['cobrar_al_entregar'] === 't' || $f['cobrar_al_entregar'] === true;
			$f['venta_anulada'] = $f['venta_anulada'] === 't' || $f['venta_anulada'] === true;
			$f['cobrado'] = $f['id_venta'] > 0 && !$f['venta_anulada'];
		}
		unset($f);
		return $filas;
	}

	/** Lo guardado de un pedido pendiente, para cargarlo en la venta y cobrarlo. */
	public function deliveryParaCobrar($idDelivery)
	{
		$db = $this->conexion();
		if (!$this->hayDelivery($db)) throw new Exception('El delivery no está habilitado', 409);
		$d = $this->q($db, 'SELECT * FROM delivery_pedido WHERE id_delivery = ?', array((int)$idDelivery))->row_array();
		if (!$d) throw new Exception('El delivery no existe', 404);
		if ($d['estado'] === 'anulado') throw new Exception('El delivery está anulado', 409);
		if ((int)$d['id_venta']) throw new Exception('El delivery ya está cobrado', 409);
		return array('id_delivery' => (int)$d['id_delivery'], 'id_lprecio' => (int)$d['id_lprecio'], 'id_cliente' => (int)$d['id_cliente'],
			'detalle' => (array)json_decode((string)$d['detalle'], true), 'costo_envio' => (int)$d['costo_envio'], 'nombre' => $d['nombre'],
			'observacion' => (string)$d['observacion'],
			// 18-11-2026: el descuento puesto al tomarlo, y el cliente (para mostrarlo en la venta al cobrar)
			'descuento' => isset($d['descuento']) ? (int)$d['descuento'] : 0,
			'cliente' => (int)$d['id_cliente'] ? $this->q($db, "SELECT cl.id_cliente, cl.nombre_cliente, COALESCE(cl.rut::text, '') AS rut, COALESCE(cl.dv, '') AS dv,
					COALESCE(cl.giro, '') AS giro, COALESCE(cl.direccion, '') AS direccion, COALESCE(cl.id_comuna, 0) AS id_comuna,
					COALESCE(cl.telefono, '') AS telefono, COALESCE(cl.mail, '') AS mail
				FROM cliente cl WHERE cl.id_cliente = ?", array((int)$d['id_cliente']))->row_array() : null);
	}

	/**
	 * Cambia el estado: preparando → en_camino → entregado (entregado solo cobrado), o anulado (solo sin cobrar, o con la
	 * boleta ya anulada en Ventas). $idRepartidor > 0 lo cambia (null = como estaba).
	 */
	public function cambiarEstadoDelivery($idDelivery, $estado, $idRepartidor, $motivo)
	{
		$db = $this->conexion();
		if (!$this->hayDelivery($db)) throw new Exception('El delivery no está habilitado', 409);
		if (!in_array($estado, self::DELIVERY_ESTADOS, true)) throw new Exception('Estado inválido', 400);
		$db->trans_begin();
		try {
			$d = $this->q($db, "SELECT d.id_delivery, d.estado, d.id_venta, (COALESCE(v.mensaje_pedido, '') LIKE 'ANULADA%') AS venta_anulada
				FROM delivery_pedido d LEFT JOIN venta v ON v.id_venta = d.id_venta WHERE d.id_delivery = ? FOR UPDATE OF d", array((int)$idDelivery))->row();
			if (!$d) throw new Exception('El delivery no existe', 404);
			if ($d->estado === 'anulado') throw new Exception('El delivery ya está anulado', 409);
			$cobrado = (int)$d->id_venta > 0 && !($d->venta_anulada === 't' || $d->venta_anulada === true);
			if ($estado === 'entregado' && !$cobrado) throw new Exception('Cobra el delivery antes de marcarlo entregado', 409);
			if ($estado === 'anulado' && $cobrado) {
				throw new Exception('Este delivery ya está cobrado: anula primero su boleta en Opciones > Anular, y después el delivery', 409);
			}
			if ($idRepartidor !== null && $idRepartidor > 0 && !$this->q($db, 'SELECT 1 FROM usuario WHERE id_usuario = ? AND vigente IS NOT FALSE', array((int)$idRepartidor))->row()) {
				throw new Exception('El repartidor elegido ya no existe o no está vigente', 400);
			}
			$motivo = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$motivo)), 0, 200);
			if ($estado === 'anulado' && $motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
			$this->q($db, 'UPDATE delivery_pedido SET estado = ?, fecha_estado = now(),
					fecha_entrega = CASE WHEN ? = \'entregado\' THEN now() ELSE fecha_entrega END,
					id_repartidor = CASE WHEN ? THEN NULLIF(?, 0) ELSE id_repartidor END,
					motivo_anulacion = CASE WHEN ? = \'anulado\' THEN ? ELSE motivo_anulacion END
				WHERE id_delivery = ?',
				array($estado, $estado, $idRepartidor !== null ? 't' : 'f', (int)$idRepartidor, $estado, $motivo, (int)$idDelivery));
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('ok' => true);
	}

	// ====================== Mesas ======================

	/**
	 * Modo de la Caja web del cliente (Configuraciones): 'directa' (sin mesas), 'mesas' (solo se vende por mesa) o 'ambos'.
	 * Sin configurar se comporta como antes: 'ambos'. Un cliente sin tablas de mesas siempre es 'directa'.
	 */
	public function modoCaja($db = null)
	{
		$db = $db ?: $this->conexion();
		if (!$this->tieneMesas($db)) return 'directa';
		$c = $this->columnas($db, array('configuracion'));
		$modo = '';
		if (isset($c['configuracion']['modo_caja_web'])) {
			$r = $this->q($db, "SELECT trim(COALESCE(modo_caja_web, '')) AS m FROM configuracion LIMIT 1")->row();
			$modo = $r ? $r->m : '';
		}
		return in_array($modo, array('directa', 'mesas', 'ambos'), true) ? $modo : 'ambos';
	}

	/** Las tablas de mesas existen en este cliente. */
	private function tieneMesas($db)
	{
		return count($this->columnas($db, array('mesa', 'cotizacion', 'detalle_cotizacion'))) === 3;
	}

	/**
	 * Pedido abierto de una mesa o null.
	 * 14-11-2026 (API2 de la app de garzones): la app puede dejar mesa.id_cotizacion = 0 con el pedido abierto
	 * (desbloqueomesa.php) y lo vuelve a encontrar por cotizacion.id_mesa (verificarMesaNuevo.php). La web hace lo
	 * mismo: si la mesa no apunta a un pedido, busca el último pedido abierto CON productos de esa mesa (no las partes de
	 * dividir cuenta) y vuelve a amarrar la mesa, para no abrir un segundo pedido encima del de la app.
	 */
	private function cotizacionDeMesa($db, $idMesa)
	{
		$c = $this->q($db, "SELECT c.* FROM mesa m JOIN cotizacion c ON c.id_cotizacion = m.id_cotizacion
			WHERE m.id_mesa = ? AND m.id_cotizacion > 0 AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE
				AND c.eseliminado IS NOT TRUE AND c.esanulado IS NOT TRUE", array((int)$idMesa))->row();
		if ($c) return $c;
		$c = $this->q($db, "SELECT c.* FROM mesa m JOIN cotizacion c ON c.id_mesa = m.id_mesa
			WHERE m.id_mesa = ? AND COALESCE(m.id_cotizacion, 0) = 0 AND COALESCE(c.id_divpedido, 0) = 0
				AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE AND c.eseliminado IS NOT TRUE AND c.esanulado IS NOT TRUE
				AND EXISTS (SELECT 1 FROM detalle_cotizacion d WHERE d.id_cotizacion = c.id_cotizacion
					AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE)
			ORDER BY c.id_cotizacion DESC LIMIT 1", array((int)$idMesa))->row();
		if ($c) {
			$this->q($db, 'UPDATE mesa SET id_cotizacion = ?, disponible = false WHERE id_mesa = ? AND COALESCE(id_cotizacion, 0) = 0',
				array((int)$c->id_cotizacion, (int)$idMesa));
		}
		return $c;
	}

	/**
	 * 14-11-2026 (API2): pedidos "fantasma" de una mesa. La app manda primero la cabecera y después las líneas, sin
	 * transacción: si falla una línea queda un pedido abierto sin productos (con el total que mandó el teléfono), la
	 * mesa aparece ocupada y no se puede ni cobrar ni liberar; y aunque se libere, verificarMesaNuevo.php lo vuelve a
	 * amarrar a la mesa. Se cierran los pedidos de la mesa sin productos vigentes que tengan más de 2 minutos (las
	 * líneas de un envío en curso llegan en milisegundos). No toca las partes de dividir cuenta.
	 */
	private function cerrarPedidosVacios($db, $idMesa, $sinEspera = false)
	{
		$cols = $this->columnas($db, array('cotizacion'));
		$motivo = isset($cols['cotizacion']['motivo_anulacion'])
			? ", motivo_anulacion = 'Pedido sin productos (envío incompleto de la app), cerrado por la Caja web'" : '';
		$this->q($db, "UPDATE cotizacion c SET vigente = false, eseliminado = true$motivo
			WHERE c.id_mesa = ? AND COALESCE(c.id_divpedido, 0) = 0
				AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE AND c.eseliminado IS NOT TRUE AND c.esanulado IS NOT TRUE
				AND (? OR c.fecha_transaccion < now() - interval '2 minutes')
				AND NOT EXISTS (SELECT 1 FROM detalle_cotizacion d WHERE d.id_cotizacion = c.id_cotizacion
					AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE)", array((int)$idMesa, (bool)$sinEspera));
	}

	private function bloquearMesa($db, $idMesa)
	{
		$m = $this->q($db, 'SELECT * FROM mesa WHERE id_mesa = ? AND vigente IS NOT FALSE FOR UPDATE', array((int)$idMesa))->row();
		if (!$m) throw new Exception('La mesa no existe o no está vigente', 404);
		return $m;
	}

	private function desocuparMesa($db, $idMesa)
	{
		$this->cerrarPedidosVacios($db, $idMesa);
		$this->q($db, 'UPDATE mesa SET disponible = true, id_cotizacion = 0, id_garzon = 0, bloqueo_caja = false, bloqueo_pedido = false
			WHERE id_mesa = ?', array((int)$idMesa));
	}

	/**
	 * v1.30.3: separa el mensaje guardado en la fila de un producto con agregado. armarLineas() guarda en la misma fila el
	 * mensaje del producto y el de su primer agregado: "sin cebolla | PALTA: sin sal" (o solo "PALTA: sin sal").
	 * Devuelve [mensaje del producto, mensaje del agregado]. Sin agregado, o si no calza, todo es del producto.
	 */
	public static function partirNotaFila($nota, $agregado)
	{
		$nota = (string)$nota;
		$agregado = trim((string)$agregado);
		if ($agregado === '' || $nota === '') return array($nota, '');
		$pref = $agregado . ': ';
		$i = mb_strrpos($nota, ' | ' . $pref);
		if ($i !== false) return array(mb_substr($nota, 0, $i), mb_substr($nota, $i + 3 + mb_strlen($pref)));
		if (mb_strpos($nota, $pref) === 0) return array('', mb_substr($nota, mb_strlen($pref)));
		return array($nota, '');
	}

	/**
	 * v1.41.0 (pedido del usuario: "una tabla intermedia para llevar todo ordenado", migración 20261126120000): después de
	 * grabar las filas, anota qué va con qué en detalle_agregado_web (VARIOS agregados de un producto; con uno solo no se
	 * anota nada, queda como antes en id_agregado) y, v1.76.0, en la columna id_detalle_promo_padre_web de cada producto de una promo.
	 * $ids = [índice de la línea => id de su fila]; $idVenta > 0 = filas de detalle_venta (venta cobrada), si no, del pedido.
	 * El padre de una línea: su 'del_menu' (índice, venta nueva) o su 'menu_de' (id del pedido, al cobrar una mesa).
	 */
	/**
	 * v1.45.0 (pedido del usuario: "el menú déjalo como estaba; las promos en tablas aparte", migración 20261127120000):
	 * marcas de la fila al grabar. El menú usa es_menu / es_detalle_menu como siempre; la promo normal, es_promo_web /
	 * es_detalle_promo_web, y la de sushi, es_promo_sushi_web / es_detalle_promo_sushi_web. Si la tabla aún no tiene las
	 * columnas (migración pendiente), todo va como antes. Por dentro la Caja las sigue tratando como un menú.
	 * $c = columnas de la tabla (detalle_cotizacion o detalle_venta).
	 */
	private static function marcasFila($l, $c)
	{
		$tipo = '';
		if (!empty($l['promo']) && isset($c['es_promo_web'])) $tipo = 'promo';
		elseif (!empty($l['promo_sushi']) && isset($c['es_promo_sushi_web'])) $tipo = 'promo_sushi';
		$padre = !empty($l['es_menu']);
		$hijo = !empty($l['es_detalle_menu']);
		$m = array('es_menu' => $padre && $tipo === '', 'es_detalle_menu' => $hijo && $tipo === '');
		if ($tipo === 'promo') $m += array('es_promo_web' => $padre ? true : null, 'es_detalle_promo_web' => $hijo ? true : null);
		if ($tipo === 'promo_sushi') $m += array('es_promo_sushi_web' => $padre ? true : null, 'es_detalle_promo_sushi_web' => $hijo ? true : null);
		return $m;
	}

	/**
	 * v1.76.0 (pedido del usuario: "detalle_promo_web repite datos de detalle_cotizacion, sería bueno sacarla", migración
	 * 20261213100000): el producto de una promo (normal o de sushi) apunta a la fila de su promo con la columna
	 * id_detalle_promo_padre_web de su misma tabla. v1.76.1 (segunda parte, migración 20261214100000): las tablas
	 * detalle_promo_web y detalle_promo_sushi_web se borraron; sin la columna (migración pendiente) no se anota la unión
	 * y la mesa une cada producto a la promo anterior (por sus marcas, como en la v1.45.0).
	 */
	private function conPromoPadre($db, $tabla)
	{
		$c = $this->columnas($db, array($tabla));
		return isset($c[$tabla]['id_detalle_promo_padre_web']);
	}

	private function anotarUniones($db, $lineas, $ids, $idVenta = 0)
	{
		$venta = $idVenta > 0;
		$tablaFila = $venta ? 'detalle_venta' : 'detalle_cotizacion';
		$porColumna = $this->conPromoPadre($db, $tablaFila);   // v1.76.0
		$t = $this->columnas($db, array('detalle_agregado_web'));
		if (!$t && !$porColumna) return;
		// v1.45.0: la fila del hijo quedó con las marcas propias de la promo de sushi solo si la tabla del pedido/venta las tiene
		$colsFila = $this->columnas($db, array($tablaFila));
		$sushiPorColumna = $porColumna && isset($colsFila[$tablaFila]['es_promo_sushi_web']);
		$pos = array();
		foreach ($lineas as $i => $l) if (!empty($l['id_detalle'])) $pos[(int)$l['id_detalle']] = $i;
		$padreDe = function ($l) use ($pos) {
			if (isset($l['del_menu'])) return $l['del_menu'];
			if (!empty($l['menu_de']) && isset($pos[(int)$l['menu_de']])) return $pos[(int)$l['menu_de']];
			return null;
		};
		$agregado = function ($padre, $hijo, $idProducto, $a) use ($db, $venta, $idVenta) {
			$this->q($db, 'INSERT INTO detalle_agregado_web (' . ($venta ? 'id_venta, id_detalle_venta, id_detalle_venta_agregado' : 'id_detalle_cotizacion, id_detalle_cotizacion_agregado')
				. ', id_producto, orden, mensaje, valor) VALUES (' . ($venta ? '?, ' : '') . '?, ?, ?, ?, ?, ?)',
				array_merge($venta ? array((int)$idVenta) : array(), array((int)$padre, $hijo ? (int)$hijo : null, (int)$idProducto,
					(int)$a['orden'], mb_substr((string)$a['mensaje'], 0, 250) ?: null, (int)$a['valor'])));
		};
		foreach ($lineas as $i => $l) {
			if (!isset($ids[$i]) || !$ids[$i]) continue;
			if (isset($t['detalle_agregado_web'])) {
				foreach (isset($l['agregados_tabla']) ? $l['agregados_tabla'] : array() as $a) $agregado($ids[$i], null, $a['id_producto'], $a);
				if (isset($l['agregado_de'])) {
					$pi = $padreDe($l);
					if ($pi !== null && !empty($ids[$pi])) $agregado($ids[$pi], $ids[$i], $l['id_producto'], $l['agregado_de']);
				}
			}
			// v1.76.0: el producto de una promo (normal o de sushi) apunta a la fila de su promo, en su misma fila
			$deUnaPromo = ($porColumna && !empty($l['promo'])) || ($sushiPorColumna && !empty($l['promo_sushi']));
			if ($deUnaPromo && !empty($l['es_detalle_menu'])) {
				$pi = $padreDe($l);
				if ($pi === null || empty($ids[$pi])) continue;
				$this->q($db, 'UPDATE ' . $tablaFila . ' SET id_detalle_promo_padre_web = ? WHERE ' . ($venta ? 'id_detalle_venta' : 'id_detalle_cotizacion') . ' = ?',
					array((int)$ids[$pi], (int)$ids[$i]));
			}
		}
	}

	/**
	 * v1.41.0: al pasar parte de una mesa a otro pedido (cobrar una parte, mover, anular parte) se crean copias de las filas:
	 * sus uniones de detalle_agregado_web se copian para las filas nuevas y el producto de una promo apunta a la copia de su
	 * promo (v1.76.0: columna id_detalle_promo_padre_web). $nuevos = [id viejo => id nuevo].
	 */
	private function copiarUniones($db, $sel, $nuevos)
	{
		$porColumna = $this->conPromoPadre($db, 'detalle_cotizacion');   // v1.76.0
		$t = $this->columnas($db, array('detalle_agregado_web'));
		if (!$t && !$porColumna) return;
		foreach ($sel as $l) {
			$viejo = (int)$l['id_detalle'];
			$nuevo = isset($nuevos[$viejo]) ? (int)$nuevos[$viejo] : $viejo;
			$padreViejo = (int)(isset($l['menu_de']) ? $l['menu_de'] : 0);
			$padreNuevo = $padreViejo && isset($nuevos[$padreViejo]) ? (int)$nuevos[$padreViejo] : $padreViejo;
			if (isset($t['detalle_agregado_web'])) {
				if ($nuevo !== $viejo && !empty($l['agregados_tabla'])) {
					$this->q($db, 'INSERT INTO detalle_agregado_web (id_detalle_cotizacion, id_detalle_cotizacion_agregado, id_producto, orden, mensaje, valor)
						SELECT ?, NULL, id_producto, orden, mensaje, valor FROM detalle_agregado_web
						WHERE id_detalle_cotizacion = ? AND id_detalle_cotizacion_agregado IS NULL', array($nuevo, $viejo));
				}
				if (isset($l['agregado_de']) && $padreViejo && ($nuevo !== $viejo || $padreNuevo !== $padreViejo)) {
					$this->q($db, 'INSERT INTO detalle_agregado_web (id_detalle_cotizacion, id_detalle_cotizacion_agregado, id_producto, orden, mensaje, valor)
						SELECT ?, ?, id_producto, orden, mensaje, valor FROM detalle_agregado_web WHERE id_detalle_cotizacion_agregado = ? LIMIT 1',
						array($padreNuevo, $nuevo, $viejo));
				}
			}
			// v1.76.0: la copia (o la fila movida) del producto de una promo apunta a la copia de su promo
			// (la de sushi: solo las filas que ya estaban unidas a su promo, 'sushi_tabla')
			$deUnaPromo = $porColumna && (!empty($l['promo']) || !empty($l['sushi_tabla']));
			if ($deUnaPromo && !empty($l['es_detalle_menu']) && $padreViejo && ($nuevo !== $viejo || $padreNuevo !== $padreViejo)) {
				$this->q($db, 'UPDATE detalle_cotizacion SET id_detalle_promo_padre_web = ? WHERE id_detalle_cotizacion = ?', array($padreNuevo, $nuevo));
			}
		}
	}

	/** Líneas vigentes de un pedido, con la misma forma que armarLineas(). */
	private function lineasDeCotizacion($db, $idCotizacion, $conStock = false)
	{
		// v1.24.0: menús (es_menu / es_detalle_menu) y de qué menú es cada producto elegido
		$cd = $this->columnas($db, array('detalle_cotizacion'));
		$cd = isset($cd['detalle_cotizacion']) ? $cd['detalle_cotizacion'] : array();
		$selMenu = (isset($cd['es_menu']) ? '(d.es_menu IS TRUE)' : 'false') . ' AS es_menu, '
			. (isset($cd['es_detalle_menu']) ? '(d.es_detalle_menu IS TRUE)' : 'false') . ' AS es_detalle_menu, '
			. (isset($cd['id_menu']) ? 'COALESCE(d.id_menu, 0)' : '0') . ' AS id_menu, '
			. (isset($cd['id_detalle_menu_web']) ? 'COALESCE(d.id_detalle_menu_web, 0)' : '0') . ' AS menu_de, '
			. (isset($cd['imprimir']) ? '(d.imprimir IS NOT FALSE)' : 'true') . ' AS imprimir, '
			. (isset($cd['es_con_agregados_web']) ? '(d.es_con_agregados_web IS TRUE)' : 'false') . ' AS con_agregados, '   // v1.42.0
			// v1.45.0: promos con sus propias marcas (por dentro se tratan como un menú)
			. (isset($cd['es_promo_web']) ? '(d.es_promo_web IS TRUE)' : 'false') . ' AS promo_padre, '
			. (isset($cd['es_detalle_promo_web']) ? '(d.es_detalle_promo_web IS TRUE)' : 'false') . ' AS promo_hijo, '
			. (isset($cd['es_promo_sushi_web']) ? '(d.es_promo_sushi_web IS TRUE)' : 'false') . ' AS sushi_padre, '
			. (isset($cd['es_detalle_promo_sushi_web']) ? '(d.es_detalle_promo_sushi_web IS TRUE)' : 'false') . ' AS sushi_hijo, '
			// v1.76.0: la fila de la promo a la que pertenece el producto (antes en detalle_promo_web / detalle_promo_sushi_web)
			. (isset($cd['id_detalle_promo_padre_web']) ? 'COALESCE(d.id_detalle_promo_padre_web, 0)' : '0') . ' AS promo_de, ';
		$stockComanda = $conStock && isset($cd['stock_comanda_web']) ? 'd.stock_comanda_web' : 'NULL';
		$rows = $this->q($db, "SELECT $selMenu $stockComanda AS stock_comanda_web,
				d.id_detalle_cotizacion, d.id_producto, COALESCE(p.nombre_producto, 'Producto ' || d.id_producto) AS nombre,
				pa.nombre_producto AS agregado, d.cantidad, COALESCE(d.bruto_un, 0) AS bruto_un, COALESCE(d.total_bruto, 0) AS total_bruto,
				COALESCE(d.id_agregado, 0) AS id_agregado, COALESCE(d.mensaje, '') AS nota, " . $this->sqlExento($db, 'p') . " AS exento, " . $this->sqlIla($db, 'p') . " AS ila,
				to_char(d.fecha_movimiento, 'HH24:MI') AS hora
			FROM detalle_cotizacion d
			LEFT JOIN producto p ON p.id_producto = d.id_producto
			LEFT JOIN producto pa ON pa.id_producto = d.id_agregado AND d.id_agregado > 0
			WHERE d.id_cotizacion = ? AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE
			ORDER BY d.id_detalle_cotizacion", array((int)$idCotizacion))->result();
		$lineas = array();
		$si = function ($v) { return $v === true || $v === 't'; };
		$ultimoMenu = 0;
		$vigentes = array();
		$filasMenu = array();   // v1.61.8: líneas principales de menú (un plato del menú apunta a una de ellas con id_menu)
		foreach ($rows as $r) {
			$vigentes[(int)$r->id_detalle_cotizacion] = true;
			if ($r->es_menu === true || $r->es_menu === 't') $filasMenu[(int)$r->id_detalle_cotizacion] = true;
		}
		// v1.41.0: uniones de la tabla detalle_agregado_web; v1.76.0: las de la promo, en la columna id_detalle_promo_padre_web
		$agHijo = array(); $agPrimeros = array(); $prHijo = array(); $prPadre = array(); $suHijo = array();
		$tu = $this->columnas($db, array('detalle_agregado_web'));
		$idsPedido = array_keys($vigentes);
		if (isset($cd['id_detalle_promo_padre_web'])) {
			// v1.76.0: la unión está en la misma fila; normal o de sushi según su marca (o la de su promo)
			$productoDe = array(); $sushiPadres = array();
			foreach ($rows as $r) {
				$productoDe[(int)$r->id_detalle_cotizacion] = (int)$r->id_producto;
				if ($si($r->sushi_padre)) $sushiPadres[(int)$r->id_detalle_cotizacion] = true;
			}
			foreach ($rows as $r) {
				$padre = (int)$r->promo_de;
				if ($padre <= 0) continue;
				$u = array('padre' => $padre, 'id_producto_promo' => isset($productoDe[$padre]) ? $productoDe[$padre] : 0);
				if ($si($r->sushi_hijo) || isset($sushiPadres[$padre])) $suHijo[(int)$r->id_detalle_cotizacion] = $u;
				else { $prHijo[(int)$r->id_detalle_cotizacion] = $u; $prPadre[$padre] = true; }
			}
		}
		if ($idsPedido && isset($tu['detalle_agregado_web'])) {
			foreach ($this->q($db, 'SELECT id_detalle_cotizacion AS padre, id_detalle_cotizacion_agregado AS hijo, id_producto, orden, COALESCE(mensaje, \'\') AS mensaje, valor
					FROM detalle_agregado_web WHERE id_detalle_cotizacion_agregado IN ? OR (id_detalle_cotizacion IN ? AND id_detalle_cotizacion_agregado IS NULL)
					ORDER BY orden, id_detalle_agregado_web', array($idsPedido, $idsPedido))->result() as $u) {
				$a = array('id_producto' => (int)$u->id_producto, 'orden' => (int)$u->orden, 'mensaje' => (string)$u->mensaje, 'valor' => (int)$u->valor);
				if ($u->hijo) $agHijo[(int)$u->hijo] = array('padre' => (int)$u->padre) + $a;
				else $agPrimeros[(int)$u->padre][] = $a;
			}
		}
		foreach ($rows as $r) {
			$cantidad = (float)$r->cantidad;
			$bruto = (float)$r->total_bruto > 0 ? (int)round((float)$r->total_bruto) : (int)round((float)$r->bruto_un * $cantidad);
			// v1.24.0: el menú de un producto elegido; sin la columna (o de otro sistema), el último menú anterior
			$esMenu = $si($r->es_menu);
			$esDetMenu = $si($r->es_detalle_menu);
			$idFila = (int)$r->id_detalle_cotizacion;
			$extra = array();   // v1.41.0: datos de las tablas de unión (para cobrar y mover)
			if (isset($prPadre[$idFila]) || $si($r->promo_padre)) { $esMenu = true; $extra['promo'] = true; }
			if ($si($r->sushi_padre)) { $esMenu = true; $extra['promo_sushi'] = true; $extra['id_producto_promo'] = (int)$r->id_producto; }   // v1.45.0
			if ($esMenu) $ultimoMenu = (int)$r->id_detalle_cotizacion;
			$menuDe = 0;
			if (isset($prHijo[$idFila])) {
				// v1.41.0: producto de una promo normal (v1.76.0: id_detalle_promo_padre_web)
				$esDetMenu = true;
				$menuDe = isset($vigentes[$prHijo[$idFila]['padre']]) ? $prHijo[$idFila]['padre'] : 0;
				$extra['promo'] = true;
				$extra['id_producto_promo'] = $prHijo[$idFila]['id_producto_promo'];
			} elseif (isset($suHijo[$idFila]) || $si($r->sushi_hijo)) {
				// v1.45.0: producto de una promo de sushi (v1.76.0: id_detalle_promo_padre_web)
				$esDetMenu = true;
				$padreSu = isset($suHijo[$idFila]) ? $suHijo[$idFila]['padre'] : $ultimoMenu;
				$menuDe = isset($vigentes[$padreSu]) ? $padreSu : 0;
				$extra['promo_sushi'] = true;
				$extra['sushi_tabla'] = isset($suHijo[$idFila]);
				if (isset($suHijo[$idFila])) $extra['id_producto_promo'] = $suHijo[$idFila]['id_producto_promo'];
			} elseif ($si($r->promo_hijo)) {
				// v1.45.0: producto de promo normal sin su promo anotada (no debería pasar): el último padre
				$esDetMenu = true;
				$menuDe = isset($vigentes[$ultimoMenu]) ? $ultimoMenu : 0;
				$extra['promo'] = true;
			} elseif (isset($agHijo[$idFila])) {
				// v1.41.0: agregado (2.º en adelante) de un producto (detalle_agregado_web)
				$esDetMenu = false;
				$ultimoMenu = 0;
				$menuDe = isset($vigentes[$agHijo[$idFila]['padre']]) ? $agHijo[$idFila]['padre'] : 0;
				$extra['agregado_de'] = array('orden' => $agHijo[$idFila]['orden'], 'mensaje' => $agHijo[$idFila]['mensaje'], 'valor' => $agHijo[$idFila]['valor']);
			} elseif ($esDetMenu) {
				// v1.61.8: id_menu = la línea principal del menú (como el POS); id_detalle_menu_web solo en pedidos antiguos
				$menuDe = (int)$r->menu_de > 0 ? (int)$r->menu_de
					: ((int)$r->id_menu > 0 && isset($filasMenu[(int)$r->id_menu]) ? (int)$r->id_menu : $ultimoMenu);
				if (!isset($vigentes[$menuDe])) $menuDe = 0;   // su menú ya no está (anulado): queda suelto
			} elseif (!$esMenu) {
				$ultimoMenu = 0;
				// v1.30.3: agregado unido a su producto (segundo agregado en adelante; ver armarLineas)
				if ((int)$r->menu_de > 0 && isset($vigentes[(int)$r->menu_de])) $menuDe = (int)$r->menu_de;
			}
			if (isset($agPrimeros[$idFila])) $extra['agregados_tabla'] = $agPrimeros[$idFila];
			if ($si($r->con_agregados)) $extra['con_agregados'] = true;   // v1.42.0: producto con varios agregados
			if ($conStock) $extra['stock_comanda_web'] = $r->stock_comanda_web;
			$notaPartida = self::partirNotaFila((string)$r->nota, (string)$r->agregado);
			$lineas[] = $extra + array(
				'es_menu' => $esMenu, 'es_detalle_menu' => $esDetMenu, 'id_menu' => (int)$r->id_menu, 'menu_de' => $menuDe,
				'menu_web' => (int)$r->menu_de,   // v1.61.8: lo que trae id_detalle_menu_web (pedidos antiguos)
				'imprimir' => $si($r->imprimir),
				'id_detalle' => (int)$r->id_detalle_cotizacion, 'id_producto' => (int)$r->id_producto, 'nombre' => $r->nombre,
				'agregado' => (string)$r->agregado, 'cantidad' => $cantidad, 'unitario' => (int)round((float)$r->bruto_un), 'bruto' => $bruto,
				// Monto sin redondear (el POS guarda decimales): las partes se calculan sobre él, igual en todos lados
				'bruto_exacto' => (float)$r->total_bruto > 0 ? (float)$r->total_bruto : (float)$r->bruto_un * $cantidad,
				'id_agregado' => (int)$r->id_agregado, 'nota' => $r->nota, 'hora' => $r->hora, 'segun_stock' => false, 'recetas' => array(),
				// v1.30.3: la fila guarda "mensaje del producto | AGREGADO: mensaje del agregado"; separados, cada uno se muestra en su lugar
				'nota_producto' => $notaPartida[0], 'nota_agregado' => $notaPartida[1],
				'exento' => $r->exento === 't' || $r->exento === true,
				'ila' => ($r->exento === 't' || $r->exento === true) ? 0 : (float)$r->ila,   // v1.20.0
			);
		}
		return $lineas;
	}

	// ---------------- v1.78.0: mesa "En uso" (migración 20261216100000) ----------------
	// Mientras una pantalla (Caja o equipo de garzones) tiene una mesa abierta, la anota con una clave al azar de esa página;
	// las demás la ven "En uso" con el nombre de quien la atiende, aunque todavía no se envíe nada. Vence sola.
	const EN_USO_SEGUNDOS = 60;

	private function hayEnUso($db)
	{
		// v1.79.2: solo con Configuraciones > Usar el módulo de garzones (una consulta corta: las mesas se piden cada 5 s)
		$c = $this->columnas($db, array('mesa_en_uso_web', 'configuracion'));
		if (!isset($c['mesa_en_uso_web']['hasta'], $c['configuracion']['usar_garzones_web'])) return false;
		$f = $this->q($db, 'SELECT (usar_garzones_web IS TRUE) AS ok FROM configuracion LIMIT 1')->row();
		return $f && ($f->ok === 't' || $f->ok === true);
	}

	/** id_mesa => nombre de quien la tiene abierta en OTRA pantalla (la de $clave no cuenta). */
	public function mesasEnUso($clave)
	{
		$db = $this->conexion();
		if (!$this->hayEnUso($db)) return array();
		$res = array();
		foreach ($this->q($db, 'SELECT id_mesa, nombre FROM mesa_en_uso_web WHERE hasta > now() AND clave <> ?', array((string)$clave))->result() as $f) {
			$res[(int)$f->id_mesa] = trim((string)$f->nombre);
		}
		return $res;
	}

	/**
	 * Anota (o renueva) la mesa como abierta en esta pantalla. Si otra pantalla ya la tiene y no venció, se respeta la
	 * anotación de esa y se devuelve su nombre en 'en_uso' (las dos pueden agregar productos: es un aviso, no un bloqueo).
	 * $soltar: quita la anotación de esta pantalla (cerró la mesa o salió).
	 */
	public function marcarMesaEnUso($idMesa, $clave, $idUsuario, $nombre, $soltar)
	{
		$db = $this->conexion();
		if (!$this->hayEnUso($db)) return array('ok' => true, 'disponible' => false);
		$idMesa = (int)$idMesa;
		if ($soltar) {
			$this->q($db, 'DELETE FROM mesa_en_uso_web WHERE clave = ?' . ($idMesa > 0 ? ' AND id_mesa = ' . $idMesa : ''), array($clave));
			return array('ok' => true);
		}
		if ($idMesa <= 0 || !$this->q($db, 'SELECT 1 FROM mesa WHERE id_mesa = ? AND vigente IS NOT FALSE', array($idMesa))->row()) {
			throw new Exception('La mesa ya no existe. Recarga la página.', 404);
		}
		// Una pantalla atiende una mesa a la vez: se suelta la anterior
		$this->q($db, 'DELETE FROM mesa_en_uso_web WHERE clave = ? AND id_mesa <> ?', array($clave, $idMesa));
		$this->q($db, "INSERT INTO mesa_en_uso_web (id_mesa, id_usuario, nombre, clave, hasta)
				VALUES (?, ?, ?, ?, now() + interval '" . self::EN_USO_SEGUNDOS . " seconds')
			ON CONFLICT (id_mesa) DO UPDATE SET id_usuario = EXCLUDED.id_usuario, nombre = EXCLUDED.nombre, clave = EXCLUDED.clave, hasta = EXCLUDED.hasta
				WHERE mesa_en_uso_web.clave = EXCLUDED.clave OR mesa_en_uso_web.hasta <= now()",
			array($idMesa, (int)$idUsuario, mb_substr(trim((string)$nombre), 0, 60), $clave));
		$f = $this->q($db, 'SELECT nombre, clave FROM mesa_en_uso_web WHERE id_mesa = ?', array($idMesa))->row();
		return array('ok' => true, 'en_uso' => $f && $f->clave !== $clave ? trim((string)$f->nombre) : '');
	}

	/** Mesas vigentes con su estado (libre, ocupada o bloqueada), agrupables por recinto. */
	public function mesas()
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) return array('habilitado' => false, 'mesas' => array());
		// Modo venta directa: sin pestaña Mesas, salvo que queden mesas abiertas de antes (para cobrarlas o anularlas)
		$modo = $this->modoCaja($db);
		if ($modo === 'directa' && !$this->mesasAbiertas($db)) return array('habilitado' => false, 'mesas' => array(), 'modo' => $modo);
		// La mesa técnica de venta directa no es una mesa real
		$cfg = $this->columnas($db, array('configuracion'));
		$directa = 0;
		if (isset($cfg['configuracion']['id_mesa_venta_directa'])) {
			$c = $this->q($db, 'SELECT id_mesa_venta_directa AS id FROM configuracion LIMIT 1')->row();
			$directa = $c ? (int)$c->id : 0;
		}
		// La posición en el plano es opcional: la tabla se crea al guardar el primer plano
		$plano = $this->columnas($db, array('mesa_plano'));
		$conPlano = isset($plano['mesa_plano']);
		$selPlano = $conPlano ? 'pl.x, pl.y, ' . (isset($plano['mesa_plano']['nombre']) ? 'pl.nombre' : 'NULL AS nombre') : 'NULL AS x, NULL AS y, NULL AS nombre';
		$joinPlano = $conPlano ? 'LEFT JOIN mesa_plano pl ON pl.id_mesa = m.id_mesa' : '';
		// 19-11-2026: nombre según el tipo de mesa (Mantención > Recintos > Tipos de mesa, ej. "Mesa D1")
		$this->load->model('Mtipomesa');
		$joinPlano .= ' ' . $this->Mtipomesa->joinSql('m', 'tmw');
		$selPlano .= ', ' . $this->Mtipomesa->nombreSql('m', 'tmw') . ' AS nombre_tipo, '
			. $this->Mtipomesa->idSql('m') . ' AS id_tipo_mesa';   // v1.22.0: sin tipo = el por defecto
		// 05-12-2026 (multisucursal): solo los recintos de la sucursal de trabajo (la de la caja; en la app, la del garzón) y los
		// sin sucursal. Con una sola sucursal, sin filtro (como antes).
		$filtroSuc = $this->filtroMesaSucursal($db, 'm', 'r');
		$rows = $this->q($db, "SELECT $selPlano, m.id_mesa, m.disponible, m.bloqueo_caja, m.bloqueo_pedido, COALESCE(m.id_cotizacion, 0) AS ref_cotizacion,
				COALESCE(r.id_recinto, 0) AS id_recinto, COALESCE(r.nombre_recinto, 'Sin recinto') AS recinto,
				c.id_cotizacion, c.total, u.nombre_usuario AS atiende,
				EXTRACT(EPOCH FROM (now() - c.fecha_transaccion))::bigint AS segundos
			FROM mesa m
			LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
			-- 14-11-2026: si la mesa no apunta a un pedido (la app de garzones la dejó en 0), el último pedido abierto con
			-- productos de esa mesa, igual que cotizacionDeMesa() y verificarMesaNuevo.php de la app
			-- 19-11-2026: en dos partes (antes un OR): con el OR la base recorría todas las cotizaciones por cada mesa (~3 s al
			-- entrar a Mesas). Así la primera va por la clave y la segunda por ix_cotizacion_abierta_mesa (migración 20261119120000).
			LEFT JOIN LATERAL (
				(SELECT cc.* FROM cotizacion cc
					WHERE m.id_cotizacion > 0 AND cc.id_cotizacion = m.id_cotizacion
						AND cc.pagado IS NOT TRUE AND cc.vigente IS NOT FALSE AND cc.eseliminado IS NOT TRUE AND cc.esanulado IS NOT TRUE)
				UNION ALL
				(SELECT cc.* FROM cotizacion cc
					WHERE COALESCE(m.id_cotizacion, 0) = 0 AND cc.id_mesa = m.id_mesa AND COALESCE(cc.id_divpedido, 0) = 0
						AND cc.pagado IS NOT TRUE AND cc.vigente IS NOT FALSE AND cc.eseliminado IS NOT TRUE AND cc.esanulado IS NOT TRUE
						AND EXISTS (SELECT 1 FROM detalle_cotizacion d WHERE d.id_cotizacion = cc.id_cotizacion
							AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE)
					ORDER BY cc.id_cotizacion DESC LIMIT 1)
				LIMIT 1) c ON true
			LEFT JOIN usuario u ON u.id_usuario = c.id_usuario
			$joinPlano
			WHERE m.vigente IS NOT FALSE AND r.vigente IS NOT FALSE AND m.id_mesa <> ?
				-- v1.61.2: una mesa sin recinto (o con un recinto que ya no existe) no sale en la Caja, salvo que tenga un
				-- pedido abierto: así se puede cobrar o anular (queda en el grupo Sin recinto hasta que se libere)
				AND (r.id_recinto IS NOT NULL OR c.id_cotizacion IS NOT NULL)$filtroSuc
			ORDER BY COALESCE(r.id_recinto, 999999), m.id_mesa", array($directa))->result();
		$res = array();
		foreach ($rows as $m) {
			$bloqueada = $m->bloqueo_caja === 't' || $m->bloqueo_pedido === 't' || $m->bloqueo_caja === true || $m->bloqueo_pedido === true;
			$libre = ($m->disponible === 't' || $m->disponible === true) && !(int)$m->ref_cotizacion;
			$estado = $bloqueada ? 'bloqueada' : ($m->id_cotizacion ? 'ocupada' : ($libre ? 'libre' : 'bloqueada'));
			$res[] = array(
				'id_mesa' => (int)$m->id_mesa, 'id_recinto' => (int)$m->id_recinto, 'recinto' => $m->recinto, 'estado' => $estado,
				'total' => (int)$m->total, 'segundos' => (int)$m->segundos, 'atiende' => (string)$m->atiende,
				'con_pedido' => (bool)$m->id_cotizacion,
				'x' => $m->x === null ? null : (int)$m->x, 'y' => $m->y === null ? null : (int)$m->y,
				'nombre' => trim((string)$m->nombre),
				'nombre_tipo' => (string)$m->nombre_tipo,   // sin nombre propio en el plano, el del tipo de mesa
				'id_tipo_mesa' => (int)$m->id_tipo_mesa,
			);
		}
		// v1.29.0: mesas libres bloqueadas por una reserva
		$reservas = $this->bloqueosReserva($db);
		if ($reservas) {
			foreach ($res as $i => $mm) {
				if ($mm['estado'] === 'libre' && isset($reservas[$mm['id_mesa']])) $res[$i]['reserva'] = $reservas[$mm['id_mesa']];
			}
		}
		// v1.54.0: reserva más tarde hoy (aún sin bloquear): etiqueta en la mesa para verla desde temprano
		$hoy = $this->reservasDeHoy($db);
		if ($hoy) {
			foreach ($res as $i => $mm) {
				if (isset($hoy[$mm['id_mesa']])) $res[$i]['prox_reserva'] = $hoy[$mm['id_mesa']];
			}
		}
		// 19-11-2026: filtro "Tipo de mesa" arriba de las mesas: los tipos vigentes y los que tenga alguna mesa
		$usados = array();
		foreach ($res as $m) $usados[$m['id_tipo_mesa']] = true;
		$tiposMesa = array();
		foreach ($this->Mtipomesa->opciones() as $t) {
			if ($t['vigente'] || isset($usados[$t['id']])) $tiposMesa[] = array('id' => $t['id'], 'nombre' => $t['nombre']);
		}
		// Modo venta directa con pedidos de antes: solo esas mesas (para cobrarlas o anularlas), sin mesas libres
		// ni recintos vacíos. Abrir pedidos nuevos ya lo impide enviarMesa.
		if ($modo === 'directa') {
			$res = array_values(array_filter($res, function ($m) { return $m['con_pedido']; }));
			$conMesas = array();
			foreach ($res as $m) $conMesas[$m['id_recinto']] = true;
		}
		// También los recintos que aún no tienen mesas
		$sectores = array();
		foreach ($this->q($db, 'SELECT r.id_recinto, r.nombre_recinto FROM recinto r WHERE r.vigente IS NOT FALSE' . $this->filtroRecintoSucursal($db, 'r') . ' ORDER BY r.id_recinto')->result() as $r) {
			if ($modo === 'directa' && !isset($conMesas[(int)$r->id_recinto])) continue;
			$sectores[] = array('id' => (int)$r->id_recinto, 'nombre' => $r->nombre_recinto);
		}
		$this->load->model('MaparienciaMesas');
		$apariencia = $this->MaparienciaMesas->obtener($db, isset($cfg['configuracion']['apariencia_mesas_web']));
		$apariencia['textos'] = $this->MaparienciaMesas->coloresTexto($apariencia['colores']);
		$apariencia['colores_iniciales'] = array_map(function ($estado) { return $estado['color']; }, MaparienciaMesas::ESTADOS);
		return array('habilitado' => true, 'mesas' => $res, 'sectores' => $sectores, 'modo' => $modo, 'solo_pendientes' => $modo === 'directa',
			'tipos_mesa' => $tiposMesa, 'apariencia' => $apariencia);
	}

	/** Nombre visible de una mesa (ej: "Terraza 2"); sin nombre propio, el de su tipo ("Mesa D1") o "Mesa N". */
	public function etiquetaMesa($idMesa)
	{
		$db = $this->conexion();
		$c = $this->columnas($db, array('mesa_plano'));
		$r = isset($c['mesa_plano']['nombre']) ? $this->q($db, 'SELECT nombre FROM mesa_plano WHERE id_mesa = ?', array((int)$idMesa))->row() : null;
		if ($r && trim((string)$r->nombre) !== '') return trim($r->nombre);
		// 19-11-2026: sin nombre propio, según el tipo de mesa (ej. "Mesa D1")
		$this->load->model('Mtipomesa');
		$t = $this->q($db, 'SELECT ' . $this->Mtipomesa->nombreSql('m', 'tmw') . ' AS nombre FROM mesa m ' . $this->Mtipomesa->joinSql('m', 'tmw')
			. ' WHERE m.id_mesa = ?', array((int)$idMesa))->row();
		return $t && $t->nombre !== '' ? $t->nombre : 'Mesa ' . (int)$idMesa;
	}

	/** Guarda dónde va cada mesa en el plano de su sector y su nombre visible: [{id_mesa, x, y, nombre}] (x, y en píxeles). */
	public function guardarPlanoMesas($p)
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) throw new Exception('Este cliente no tiene mesas', 400);
		$posiciones = isset($p['posiciones']) && is_array($p['posiciones']) ? $p['posiciones'] : array();
		// 16-11-2026: la tabla la crea la migración 20261116100000 (antes CREATE/ALTER en cada guardado: bloqueaba la tabla)
		$plano = $this->columnas($db, array('mesa_plano'));
		if (!isset($plano['mesa_plano']['nombre'])) {
			throw new Exception('Falta la tabla del plano de mesas en esta base: hay que correr las migraciones (php index.php despliegue esquema)', 409);
		}
		$db->trans_begin();
		try {
			foreach ($posiciones as $pos) {
				$id = (int)($pos['id_mesa'] ?? 0);
				$this->q($db, 'DELETE FROM mesa_plano WHERE id_mesa = ?', array($id));
				$nombre = mb_substr(trim((string)(isset($pos['nombre']) ? $pos['nombre'] : '')), 0, 40);
				$this->q($db, 'INSERT INTO mesa_plano (id_mesa, x, y, nombre) VALUES (?, ?, ?, ?)',
					array($id, max(0, min(5000, (int)($pos['x'] ?? 0))), max(0, min(5000, (int)($pos['y'] ?? 0))), $nombre === '' ? null : $nombre));
			}
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('ok' => true);
	}

	/**
	 * Pedido de una mesa para cargarlo en la Caja. $validar = false después de guardar algo: la operación ya quedó hecha
	 * y un bloqueo que aparezca justo ahí no debe mostrarse como error (el usuario reintentaría y la duplicaría).
	 */
	public function detalleMesa($idMesa, $validar = true)
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) throw new Exception('Este cliente no tiene mesas', 400);
		if ($validar) $this->validarMesaUsable($this->q($db, 'SELECT * FROM mesa WHERE id_mesa = ? AND vigente IS NOT FALSE', array((int)$idMesa))->row(), $db);
		$c = $this->cotizacionDeMesa($db, $idMesa);
		if (!$c) return array('id_mesa' => (int)$idMesa, 'id_cotizacion' => 0, 'id_lprecio' => 0, 'segundos' => 0, 'lineas' => array());
		$t = $this->q($db, 'SELECT EXTRACT(EPOCH FROM (now() - fecha_transaccion))::bigint AS s FROM cotizacion WHERE id_cotizacion = ?', array((int)$c->id_cotizacion))->row();
		return array('id_mesa' => (int)$idMesa, 'id_cotizacion' => (int)$c->id_cotizacion, 'id_lprecio' => (int)$c->id_lprecio,
			'id_garzon' => (int)$c->id_usuario, 'mensaje' => $this->mensajeDeCotizacion($db, (int)$c->id_cotizacion),
			'segundos' => (int)$t->s, 'lineas' => $this->lineasDeCotizacion($db, (int)$c->id_cotizacion));
	}

	/**
	 * 19-11-2026: mensaje general de la mesa (cotizacion.observaciones_generales, la misma columna del POS de escritorio).
	 * Sale impreso en cada comanda de la mesa (envíos y reenvíos). '' si no hay o la base no tiene la columna.
	 */
	private function mensajeDeCotizacion($db, $idCot)
	{
		$c = $this->columnas($db, array('cotizacion'));
		if ($idCot <= 0) return '';
		// v1.20.0: la app de garzones (DataRestoAPI, recibirNuevaCotizacion) deja el mensaje general en cotizacion.mensaje; la
		// web, en observaciones_generales. Se muestra el de la web y, si no hay, el que mandó el celular.
		$cols = array();
		if (isset($c['cotizacion']['observaciones_generales'])) $cols[] = "NULLIF(trim(observaciones_generales), '')";
		if (isset($c['cotizacion']['mensaje'])) $cols[] = "NULLIF(trim(mensaje), '')";
		if (!$cols) return '';
		$r = $this->q($db, 'SELECT COALESCE(' . implode(', ', $cols) . ', \'\') AS m FROM cotizacion WHERE id_cotizacion = ?', array((int)$idCot))->row();
		return $r ? trim((string)$r->m) : '';
	}

	/**
	 * v1.22.1: el mensaje general de la mesa sale en la comanda UNA vez. Si ya salió impreso (cotizacion.mensaje_impreso_web
	 * es igual al de ahora), los productos que se agregan después van solo con su nota o su agregado. Si el mensaje cambió,
	 * sale el nuevo en el próximo envío. Sin la migración 20261120130000 sale en cada envío, como antes.
	 */
	private function mensajeParaComanda($db, $cols, $idCot)
	{
		$mensaje = $this->mensajeDeCotizacion($db, $idCot);
		if (!isset($cols['cotizacion']['mensaje_impreso_web'])) return $mensaje;
		$ya = $this->q($db, "SELECT COALESCE(mensaje_impreso_web, '') AS m FROM cotizacion WHERE id_cotizacion = ?", array((int)$idCot))->row();
		if ($ya && trim((string)$ya->m) === $mensaje) return '';
		$this->q($db, 'UPDATE cotizacion SET mensaje_impreso_web = ? WHERE id_cotizacion = ?', array($mensaje === '' ? null : $mensaje, (int)$idCot));
		return $mensaje;
	}

	/** 19-11-2026: datos de la mesa para la comanda: recinto y N° del pedido abierto (0 si ya no hay). */
	public function infoComandaMesa($idMesa)
	{
		$db = $this->conexion();
		$r = $this->q($db, "SELECT COALESCE(r.nombre_recinto, '') AS recinto FROM mesa m LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
			WHERE m.id_mesa = ?", array((int)$idMesa))->row();
		$c = $this->cotizacionDeMesa($db, (int)$idMesa);
		return array('recinto' => $r ? trim((string)$r->recinto) : '', 'pedido' => $c ? (int)$c->id_cotizacion : 0);
	}

	/** El mensaje general del pedido abierto de la mesa (para la comanda). */
	public function mensajeMesa($idMesa)
	{
		$db = $this->conexion();
		$c = $this->cotizacionDeMesa($db, (int)$idMesa);
		return $c ? $this->mensajeDeCotizacion($db, (int)$c->id_cotizacion) : '';
	}

	/** Guarda (o borra, con '') el mensaje general del pedido abierto de la mesa. */
	public function guardarMensajeMesa($idMesa, $texto)
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) throw new Exception('Este cliente no tiene mesas', 400);
		$c = $this->columnas($db, array('cotizacion'));
		if (!isset($c['cotizacion']['observaciones_generales'])) throw new Exception('Esta base no tiene dónde guardar el mensaje de la mesa', 409);
		$cot = $this->cotizacionDeMesa($db, (int)$idMesa);
		if (!$cot) throw new Exception('La mesa no tiene un pedido abierto: el mensaje se guarda al enviar los productos', 400);
		$texto = self::textoMensajeMesa($texto);
		$this->q($db, 'UPDATE cotizacion SET observaciones_generales = ? WHERE id_cotizacion = ?', array($texto === '' ? null : $texto, (int)$cot->id_cotizacion));
		return array('mensaje' => $texto);
	}

	public static function textoMensajeMesa($t)
	{
		return mb_substr(trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_scalar($t) ? (string)$t : ''))), 0, 200);
	}

	/** Opciones de la mesa > Cambiar garzón: usuarios vigentes, los marcados como garzón primero. */
	public function garzones()
	{
		$db = $this->conexion();
		$c = $this->columnas($db, array('usuario'));
		$u = isset($c['usuario']) ? $c['usuario'] : array();
		// v1.20.0: garzón = marcado en el POS (esgarzon) o con rol GARZON. Los usuarios creados en la web solo tienen el rol
		// (la pantalla de Usuarios no marca esgarzon) y salían mezclados con los cajeros.
		$porRol = isset($u['id_rol']) ? "EXISTS (SELECT 1 FROM rol r WHERE r.id_rol = usuario.id_rol AND r.nombre_rol ILIKE 'GARZ%')" : 'false';
		$esGarzon = isset($u['esgarzon']) ? "(esgarzon IS TRUE OR $porRol)" : $porRol;
		$vigente = isset($u['vigente']) ? 'WHERE vigente IS NOT FALSE' : '';
		$res = array();
		foreach ($this->q($db, "SELECT id_usuario, COALESCE(nombre_usuario, '') AS nombre, $esGarzon AS garzon FROM usuario $vigente
			ORDER BY 3 DESC, 2")->result() as $f) {
			$res[] = array('id_usuario' => (int)$f->id_usuario, 'nombre' => (string)$f->nombre, 'garzon' => $f->garzon === 't' || $f->garzon === true);
		}
		return $res;
	}

	/**
	 * Cambia quién atiende la mesa: el garzón del pedido (cotizacion.id_usuario, el que queda en la venta al cobrar y en
	 * Propinas por garzón) y el de la mesa (mesa.id_garzon). Lo ya enviado conserva quién lo pidió (detalle_cotizacion).
	 */
	public function cambiarGarzonMesa($p)
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) throw new Exception('Este cliente no tiene mesas', 400);
		$idMesa = (int)(isset($p['id_mesa']) ? $p['id_mesa'] : 0);
		$idGarzon = (int)(isset($p['id_garzon']) ? $p['id_garzon'] : 0);
		$c = $this->columnas($db, array('usuario'));
		$vigente = isset($c['usuario']['vigente']) ? ' AND vigente IS NOT FALSE' : '';
		$g = $this->q($db, 'SELECT id_usuario, COALESCE(nombre_usuario, \'\') AS nombre FROM usuario WHERE id_usuario = ?' . $vigente, array($idGarzon))->row();
		if (!$g) throw new Exception('El garzón elegido no existe o no está vigente', 400);
		$db->trans_begin();
		try {
			$this->validarMesaUsable($this->bloquearMesa($db, $idMesa), $db);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cot) throw new Exception('La mesa ya no tiene un pedido abierto', 409);
			$anterior = (int)$cot->id_usuario;
			$this->q($db, 'UPDATE cotizacion SET id_usuario = ? WHERE id_cotizacion = ?', array($idGarzon, (int)$cot->id_cotizacion));
			$this->q($db, 'UPDATE mesa SET id_garzon = ? WHERE id_mesa = ?', array($idGarzon, $idMesa));
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		$a = $this->q($db, 'SELECT COALESCE(nombre_usuario, \'\') AS nombre FROM usuario WHERE id_usuario = ?', array($anterior))->row();
		return array('id_mesa' => $idMesa, 'mesa' => $this->etiquetaMesa($idMesa), 'id_garzon' => $idGarzon, 'nombre' => (string)$g->nombre,
			'anterior' => $a ? (string)$a->nombre : '');
	}

	/** Rechaza mesas bloqueadas o que quedaron marcadas ocupadas sin un pedido abierto. */
	/**
	 * v1.29.0: mesas libres bloqueadas por una reserva (Reservas). Una reserva "por llegar" bloquea su mesa desde
	 * Configuraciones > minutos antes de la hora hasta 1 hora después, o hasta que se marque Llegó / No vino / Cancelada.
	 * Con reservas apagadas, sin la tabla o con 0 minutos: nada. Devuelve id_mesa => [id, nombre, hora, personas].
	 */
	private function bloqueosReserva($db, $idMesa = 0)
	{
		$c = $this->columnas($db, array('reserva_web'));
		if (!isset($c['reserva_web'])) return array();
		$filtro = $idMesa > 0 ? ' AND r.id_mesa = ' . (int)$idMesa : ' AND r.id_mesa > 0';
		$res = array();
		foreach ($this->q($db, "SELECT DISTINCT ON (r.id_mesa) r.id_mesa, r.id_reserva, r.nombre, to_char(r.hora, 'HH24:MI') AS hora, r.personas
				FROM reserva_web r,
					(SELECT COALESCE((to_jsonb(c) ->> 'usar_reservas_web')::boolean, false) AS activa,
						COALESCE((to_jsonb(c) ->> 'minutos_bloqueo_reserva_web')::int, 60) AS minutos FROM configuracion c LIMIT 1) k
				WHERE k.activa AND k.minutos > 0 AND r.estado = 'pendiente' $filtro
					AND (now() AT TIME ZONE ?) BETWEEN (r.fecha + r.hora) - k.minutos * interval '1 minute' AND (r.fecha + r.hora) + interval '60 minutes'
				ORDER BY r.id_mesa, r.fecha, r.hora", array(self::TZ))->result() as $r) {
			$res[(int)$r->id_mesa] = array('id' => (int)$r->id_reserva, 'nombre' => $r->nombre, 'hora' => $r->hora, 'personas' => (int)$r->personas);
		}
		return $res;
	}

	/**
	 * v1.54.0: la próxima reserva "por llegar" de hoy de cada mesa, aunque todavía no la bloquee (Configuraciones > minutos
	 * antes). Se muestra hasta 1 hora después de su hora, como el bloqueo. Con reservas apagadas o sin la tabla: nada.
	 * Devuelve id_mesa => [id, nombre, hora, personas, bloquea_min].
	 */
	private function reservasDeHoy($db)
	{
		$c = $this->columnas($db, array('reserva_web'));
		if (!isset($c['reserva_web'])) return array();
		$res = array();
		foreach ($this->q($db, "SELECT DISTINCT ON (r.id_mesa) r.id_mesa, r.id_reserva, r.nombre, to_char(r.hora, 'HH24:MI') AS hora, r.personas, k.minutos
				FROM reserva_web r,
					(SELECT COALESCE((to_jsonb(c) ->> 'usar_reservas_web')::boolean, false) AS activa,
						COALESCE((to_jsonb(c) ->> 'minutos_bloqueo_reserva_web')::int, 60) AS minutos, (now() AT TIME ZONE ?) AS ahora
					FROM configuracion c LIMIT 1) k
				WHERE k.activa AND r.estado = 'pendiente' AND r.id_mesa > 0 AND r.fecha = k.ahora::date
					AND (r.fecha + r.hora) + interval '60 minutes' >= k.ahora
				ORDER BY r.id_mesa, r.hora", array(self::TZ))->result() as $r) {
			$res[(int)$r->id_mesa] = array('id' => (int)$r->id_reserva, 'nombre' => $r->nombre, 'hora' => $r->hora,
				'personas' => (int)$r->personas, 'bloquea_min' => (int)$r->minutos);
		}
		return $res;
	}

	/** Lanza 409 si la mesa libre está bloqueada por una reserva (enviar pedidos, mover productos a ella). */
	private function exigirSinReserva($db, $idMesa)
	{
		$b = $this->bloqueosReserva($db, $idMesa);
		if (!isset($b[$idMesa])) return;
		$r = $b[$idMesa];
		throw new Exception('Mesa bloqueada por reserva: ' . $r['nombre'] . ' a las ' . $r['hora'] . ' (' . $r['personas']
			. ($r['personas'] === 1 ? ' persona' : ' personas') . '). Si el cliente llegó, márcalo tocando la mesa.', 409);
	}

	/** v1.29.0: el cliente de la reserva llegó (desde la mesa en la Caja): la mesa se desbloquea. */
	public function reservaLlego($idMesa, $idReserva)
	{
		$db = $this->conexion();
		$c = $this->columnas($db, array('reserva_web'));
		if (!isset($c['reserva_web'])) throw new Exception('Este local no usa reservas', 400);
		$this->q($db, "UPDATE reserva_web SET estado = 'llego' WHERE id_reserva = ? AND id_mesa = ? AND estado = 'pendiente'", array((int)$idReserva, (int)$idMesa));
		if ($db->affected_rows() < 1) throw new Exception('La reserva ya no está pendiente en esa mesa', 409);
		return array('ok' => true);
	}

	/**
	 * Graba las líneas de un pedido (detalle_cotizacion) con sus menús, agregados y promos (v1.24.0 / v1.41.0 / v1.45.0).
	 * impreso = true: con false, f_manejo_stock_menu descontaría `stock` por su cuenta y el POS de escritorio volvería a
	 * imprimir la comanda. $consumos: lo descontado de insumos al enviar (stock_comanda_web) o null por línea.
	 * v1.59.0: la usan el envío a la mesa (enviarMesa) y el pedido de la venta directa (registrarPedidoDirecto).
	 */
	private function insertarLineasPedido($db, $cols, $idCot, $lineas, $consumos, $idUsuario, $ahora, $destinos, $desdeApp)
	{
		$idsMenu = array();   // v1.24.0: índice de la línea del menú => su id_detalle_cotizacion
		$conTablasUnion = (bool)$this->columnas($db, array('detalle_agregado_web'))   // v1.41.0
			|| $this->conPromoPadre($db, 'detalle_cotizacion');   // v1.76.0: la promo, en la columna de la fila
		foreach ($lineas as $iLin => $l) {
			$sushiPorTabla = !empty($l['promo_sushi']) && isset($cols['detalle_cotizacion']['es_promo_sushi_web']);   // v1.45.0
			// v1.61.8 (pedido del usuario, como el POS de escritorio): en un MENÚ, id_menu es el id_detalle_cotizacion de la
			// línea principal del menú, en ella misma y en cada plato elegido. Ya no se usa id_detalle_menu_web para el menú
			// (queda solo para pedidos antiguos). Las promos siguen con sus tablas propias.
			$menuReal = !empty($l['es_menu']) && !empty($l['id_menu']) && empty($l['promo']);
			$platoMenu = !empty($l['es_detalle_menu']) && !empty($l['id_menu']) && empty($l['promo']) && isset($l['del_menu'], $idsMenu[$l['del_menu']]);
			$idsMenu[$iLin] = $this->insertar($db, $cols, 'detalle_cotizacion', self::marcasFila($l, $cols['detalle_cotizacion']) + array(
				// v1.24.0: menú y productos elegidos del menú (cada uno apunta a la línea de su menú); marcas en marcasFila()
				'id_menu' => $platoMenu ? (int)$idsMenu[$l['del_menu']] : ($menuReal ? 0 : (isset($l['id_menu']) ? (int)$l['id_menu'] : 0)),
				// v1.41.0: los agregados (varios) y los productos de una promo normal se unen en sus tablas (anotarUniones)
				'id_detalle_menu_web' => !$platoMenu && isset($l['del_menu'], $idsMenu[$l['del_menu']]) && !$sushiPorTabla
					&& !(($conTablasUnion) && (isset($l['agregado_de']) || !empty($l['promo'])))
					? $idsMenu[$l['del_menu']] : null,
				// v1.42.0: producto con VARIOS agregados y cada uno de sus agregados (como es_menu / es_detalle_menu)
				'es_con_agregados_web' => !empty($l['con_agregados']) ? true : null, 'es_agregado_web' => isset($l['agregado_de']) ? true : null,
				'id_cotizacion' => $idCot, 'id_producto' => $l['id_producto'], 'cantidad' => $l['cantidad'],
				'stock_comanda_web' => $consumos[$iLin],
				'bruto_un' => $l['unitario'], 'subtotal' => 0, 'descuento' => 0, 'descuento_porcentual' => 0, 'total_bruto' => $l['bruto'],
				'poriva' => 0, 'id_agregado' => $l['id_agregado'], 'mensaje' => mb_substr($l['nota'], 0, 250),
				'vigente' => true, 'impreso' => true, 'imprimir' => !isset($l['imprimir']) || $l['imprimir'], 'fecha_hora_impresion' => $ahora,
				// 14-11-2026: los pedidos que llegan de la app móvil (ApiMovil/pedidoMesa) quedan marcados
				'desde_android' => $desdeApp,
				'id_garzon' => (int)$idUsuario, 'nombre_computador' => $desdeApp ? 'APP MOVIL' : self::COMPUTADOR,
				'id_dimpresion' => isset($destinos[$l['id_producto']]) ? $destinos[$l['id_producto']]['id'] : 0,
			), !empty($l['es_menu']) || !empty($l['con_hijos']) || isset($l['del_menu']) ? 'id_detalle_cotizacion' : null);
			// v1.61.8: la línea principal del menú apunta a sí misma (su id recién creado)
			if ($menuReal && $idsMenu[$iLin]) $this->q($db, 'UPDATE detalle_cotizacion SET id_menu = ? WHERE id_detalle_cotizacion = ?', array((int)$idsMenu[$iLin], (int)$idsMenu[$iLin]));
		}
		if ($conTablasUnion) $this->anotarUniones($db, $lineas, $idsMenu);   // v1.41.0
		return $idsMenu;
	}

	/**
	 * 04-12-2026 (tótem): total de un pedido con los precios del servidor, sin grabar nada. Son los mismos pasos de
	 * registrarVenta (armarLineas, ILA, montos sin descuento) y la misma revisión de stock: lo que se cobra en el tótem
	 * es lo que después da la venta. Para ApiTotem/validar.
	 *
	 * @return array lineas [{id_producto, nombre, cantidad, unitario, total}], total, notas
	 */
	public function cotizarDetalle($idLprecio, $detalle, $idTdocumento = 0)
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		$cols = $this->columnas($db, array('venta', 'detalle_venta', 'pago_venta', 'consolidado_ventas', 'tdocumento', 'producto', 'ctacte_cliente',
			'cotizacion', 'detalle_cotizacion'));
		$idLprecio = (int)$idLprecio ?: $config['id_lprecio_publico'];
		list($lineas, $subtotal, $notas) = $this->armarLineas($db, $config, $cols, $detalle, $idLprecio);
		if ($subtotal <= 0) throw new Exception('El pedido debe tener un monto mayor a cero', 400);
		foreach ($this->tiposDocumento($db) as $d) {
			// Boleta y factura exentas: todo el documento es exento (igual que registrarVenta)
			if ($d['id_tdocumento'] === (int)$idTdocumento && in_array($d['cod_sii'], array(34, 41))) {
				foreach ($lineas as $i => $l) $lineas[$i]['exento'] = true;
			}
		}
		$lineas = $this->conIla($db, $lineas);
		$m = $this->montos($lineas, 0, false, $config['por_iva']);
		$this->validarStock($db, $lineas);
		$res = array();
		foreach ($lineas as $l) {
			$res[] = array('id_producto' => (int)$l['id_producto'], 'nombre' => (string)$l['nombre'], 'cantidad' => (float)$l['cantidad'],
				'unitario' => (int)round((float)$l['unitario']), 'total' => (int)$l['bruto']);
		}
		return array('lineas' => $res, 'total' => (int)$m['total'], 'notas' => $notas);
	}

	/**
	 * 04-12-2026: número de atención del día por sucursal (la de la caja en Control de cajas; 0 sin ella). Va dentro de la
	 * transacción de la venta (UPDATE ... RETURNING: dos cajas a la vez no repiten número) y en un SAVEPOINT: si fallara,
	 * la venta se graba igual, sin número. $externo: el número que ya trae el pedido (tótem, "A-117").
	 */
	private function numeroAtencion($db, $caja, $dia, $externo = '')
	{
		$externo = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_scalar($externo) ? (string)$externo : '')), 0, 20);
		if ($externo !== '') return $externo;
		if (!$this->columnas($db, array('numero_atencion_web'))) return null;
		$this->q($db, 'SAVEPOINT numero_atencion');
		try {
			$suc = 0;
			if (!empty($caja->id_control_caja) && $this->columnas($db, array('control_caja'))) {
				$this->load->helper('sucursal_empresa');
				$r = $this->q($db, 'SELECT ' . control_caja_sucursal_sql($db, 'cc') . ' AS s FROM control_caja cc WHERE cc.id_control_caja = ?',
					array((int)$caja->id_control_caja))->row();
				$suc = $r ? (int)$r->s : 0;
			}
			$r = $this->q($db, 'INSERT INTO numero_atencion_web (fecha, id_sucursal_intranet, ultimo) VALUES (?, ?, 1)
				ON CONFLICT (fecha, id_sucursal_intranet) DO UPDATE SET ultimo = numero_atencion_web.ultimo + 1 RETURNING ultimo',
				array(substr((string)$dia, 0, 10), $suc))->row();
			$this->q($db, 'RELEASE SAVEPOINT numero_atencion');
			return $r ? (string)(int)$r->ultimo : null;
		} catch (Throwable $e) {
			$this->q($db, 'ROLLBACK TO SAVEPOINT numero_atencion');
			log_message('error', 'Mcaja: no se asignó el número de atención: ' . $e->getMessage());
			return null;
		}
	}

	/**
	 * v1.59.0: la venta directa deja también su pedido (cotizacion + detalle_cotizacion), como una mesa ya cobrada, en la
	 * mesa de Configuraciones > "Mesa venta directa" (configuracion.id_mesa_venta_directa), como el POS de escritorio.
	 * Así los informes que leen pedidos (atención por garzón, productos pedidos) incluyen la venta directa.
	 * - La venta no cambia (venta_directa = true, sin mesa): solo apunta a su pedido en folio_cotizacion.
	 * - El pedido nace pagado: no ocupa la mesa ni aparece en la Cocina como mesa (la venta ya sale ahí una vez).
	 * - Las líneas van impresas: el trigger f_manejo_stock_menu no descuenta (el stock ya salió con la venta).
	 * - Va en un SAVEPOINT: si este registro fallara, la venta se cobra igual y el error queda en el log.
	 */
	/**
	 * v1.81.5: null si Configuraciones > Mesa de venta directa apunta a una mesa que existe; si no, el aviso para la Caja.
	 * Sin la columna (base antigua) no se exige, como antes.
	 */
	public function faltaMesaVentaDirecta($db = null)
	{
		$db = $db ?: $this->conexion();
		$cfg = $this->columnas($db, array('configuracion'));
		if (!isset($cfg['configuracion']['id_mesa_venta_directa'])) return null;
		$r = $this->q($db, 'SELECT COALESCE(c.id_mesa_venta_directa, 0) AS id, (m.id_mesa IS NOT NULL) AS existe
			FROM configuracion c LEFT JOIN mesa m ON m.id_mesa = c.id_mesa_venta_directa LIMIT 1')->row();
		$id = $r ? (int)$r->id : 0;
		if ($id <= 0) return 'Falta la mesa de venta directa: elígela en Configuraciones > Otros del restaurante > Mesa de venta directa y vuelve a cobrar.';
		if (!($r->existe === 't' || $r->existe === true)) return 'La mesa de venta directa (' . $id . ') no existe: corrígela en Configuraciones > Otros del restaurante > Mesa de venta directa y vuelve a cobrar.';
		return null;
	}

	private function registrarPedidoDirecto($db, $cols, $config, $lineas, $ahora, $v)
	{
		if (!isset($cols['cotizacion'], $cols['detalle_cotizacion']) || !$lineas) return 0;
		$this->q($db, 'SAVEPOINT pedido_venta_directa');
		try {
			$cfg = $this->columnas($db, array('configuracion'));
			$mesa = 0;
			if (isset($cfg['configuracion']['id_mesa_venta_directa'])) {
				$m = $this->q($db, 'SELECT COALESCE(id_mesa_venta_directa, 0) AS id FROM configuracion LIMIT 1')->row();
				$mesa = $m ? (int)$m->id : 0;
			}
			$obs = trim((string)$v['observacion']);
			// total queda antes del descuento, como el pedido de una mesa cobrada: los informes calculan total - descuento
			$idCot = $this->insertar($db, $cols, 'cotizacion', array(
				'id_tdocumento' => (int)$v['id_tdocumento'],
				'id_cliente' => (int)$v['id_cliente'],
				'id_lprecio' => (int)$v['id_lprecio'],
				'id_usuario' => (int)$v['id_usuario'],
				'esconsignacion' => false,
				'fecha_transaccion' => $ahora,
				'vencimiento' => $ahora,
				'fecha' => substr($ahora, 0, 10),
				'subtotal' => $v['subtotal'], 'descuento' => $v['descuento'], 'neto' => $v['neto'], 'iva' => $v['iva'], 'ila' => $v['ila'],
				'total' => $v['subtotal'],
				'id_caja' => (int)$v['id_caja'], 'folio' => 0, 'id_venta' => (int)$v['id_venta'], 'id_mesa' => $mesa, 'id_divpedido' => 0,
				'pagado' => true, 'vigente' => true, 'eseliminado' => false, 'esanulado' => false, 'esdelivery' => false,
				'propina_sugerida' => $v['propina'], 'por_descuento' => $v['por_descuento'], 'monto_descuento' => $v['descuento'],
				'precuenta_impresa' => false, 'venta_directa' => true, 'index_comensal' => 0,
				'observaciones_generales' => $obs === '' ? null : self::textoMensajeMesa($obs),
				'id_canal_venta' => $this->primerId($db, 'canal_venta', 'id_canal_venta', 1),
				'nombre_computador' => self::COMPUTADOR,
			), 'id_cotizacion');
			$destinos = $this->destinosComanda(array_column($lineas, 'id_producto'));
			$this->insertarLineasPedido($db, $cols, (int)$idCot, $lineas, array_fill(0, count($lineas), null), (int)$v['id_usuario'], $ahora, $destinos, false);
			if (isset($cols['venta']['folio_cotizacion'])) {
				$this->q($db, 'UPDATE venta SET folio_cotizacion = ? WHERE id_venta = ?', array((int)$idCot, (int)$v['id_venta']));
			}
			$this->q($db, 'RELEASE SAVEPOINT pedido_venta_directa');
			return (int)$idCot;
		} catch (Throwable $e) {
			$this->q($db, 'ROLLBACK TO SAVEPOINT pedido_venta_directa');
			log_message('error', 'Mcaja: no se registró el pedido de la venta directa ' . (int)$v['id_venta'] . ': ' . $e->getMessage());
			return 0;
		}
	}

	private function validarMesaUsable($m, $db)
	{
		if (!$m) throw new Exception('La mesa no existe o no está vigente', 404);
		$this->exigirMesaDeSucursal($db, $m);   // 05-12-2026 (multisucursal)
		if ($m->bloqueo_caja === 't' || $m->bloqueo_pedido === 't' || $m->bloqueo_caja === true || $m->bloqueo_pedido === true) {
			throw new Exception('La mesa ' . (int)$m->id_mesa . ' está bloqueada', 409);
		}
		$libre = ($m->disponible === 't' || $m->disponible === true) && !(int)$m->id_cotizacion;
		if (!$libre && !$this->cotizacionDeMesa($db, (int)$m->id_mesa)) {
			throw new Exception('La mesa ' . (int)$m->id_mesa . ' figura ocupada pero no tiene un pedido abierto. Libérala primero.', 409);
		}
	}

	/**
	 * 05-12-2026 (multisucursal): condición SQL para ver solo los recintos (alias $r) de la sucursal de trabajo y los sin
	 * sucursal. '' con una sola sucursal, sin la columna o sin sucursal conocida (como antes).
	 */
	private function filtroRecintoSucursal($db, $r = 'r')
	{
		$this->load->helper('sucursal_empresa');
		if (!suc_columna($db, 'recinto', 'id_sucursal_intranet_web')) return '';
		return sucursal_filtro_sql($db, "$r.id_sucursal_intranet_web");
	}

	/** v1.74.0: lo mismo para mesas (alias $m, recinto $r en LEFT JOIN): la de su recinto; sin recinto, la sucursal donde se creó. */
	private function filtroMesaSucursal($db, $m = 'm', $r = 'r')
	{
		$this->load->helper('sucursal_empresa');
		return sucursal_filtro_sql($db, sucursal_mesa_sql($db, $m, $r));
	}

	/** 05-12-2026 (multisucursal): condición SQL para lo grabado por cajas (id de caja en $exprIdCaja) de la sucursal de trabajo. */
	private function filtroCajaSucursal($db, $exprIdCaja)
	{
		$this->load->helper('sucursal_empresa');
		return sucursal_filtro_sql($db, sucursal_de_id_caja_sql($db, $exprIdCaja));
	}

	/** 05-12-2026 (multisucursal): una mesa de un recinto de otra sucursal no se usa en esta caja ni desde la app de otra sucursal. */
	private function exigirMesaDeSucursal($db, $m)
	{
		$this->load->helper('sucursal_empresa');
		if (empty($m->id_mesa) || !es_multisucursal($db)) return;
		$s = sucursal_trabajo($db);
		if ($s <= 0) return;
		// v1.74.0: también las mesas sin recinto creadas en otra sucursal
		$r = $this->q($db, 'SELECT COALESCE(' . sucursal_mesa_sql($db, 'm', 'r') . ', 0) AS s FROM mesa m LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
			WHERE m.id_mesa = ?', array((int)$m->id_mesa))->row();
		if ($r && (int)$r->s > 0 && (int)$r->s !== $s) {
			throw new Exception('Esa mesa es de otra sucursal (' . (nombre_sucursal_base($db, (int)$r->s) ?: (int)$r->s) . ')', 409);
		}
	}

	/**
	 * Agrega productos a la mesa; el primer envío la ocupa y hace correr su tiempo.
	 * impreso = true: la comanda la imprime la Caja web. Con false, f_manejo_stock_menu descontaría `stock` por su
	 * cuenta y el POS de escritorio volvería a imprimirla. El pedido y su consumo se graban en la misma transacción.
	 */
	public function enviarMesa($caja, $idUsuario, $p, $idRol = 0)
	{
		$db = $this->conexion();
		if (!$this->tieneMesas($db)) throw new Exception('Este cliente no tiene mesas', 400);
		$idMesa = (int)(isset($p['id_mesa']) ? $p['id_mesa'] : 0);
		if ($this->modoCaja($db) === 'directa') throw new Exception('Este local usa la Caja en modo venta directa: las mesas están desactivadas (Configuraciones)', 409);
		$config = $this->configuracion($db);
		$cols = $this->columnas($db, array('cotizacion', 'detalle_cotizacion', 'detalle_venta', 'producto'));
		// v1.94.0 (pedido del usuario: "que no sea una opción, que sea así"): en las mesas los insumos salen SIEMPRE al
		// enviar la comanda (antes, Configuraciones > Inventario, v1.52.0). La venta directa sigue descontando al pagar.
		// Sin la migración 20261130100000 (columnas stock_comanda_web), salen al cobrar, como antes.
		$stockAlEnviar = isset($cols['detalle_cotizacion']['stock_comanda_web'], $cols['detalle_venta']['stock_comanda_web']);
		// 05-12-2026 (multisucursal, decisión 2): lo que se descuenta AL PEDIR sale de la sucursal de quien pide (su sucursal
		// de trabajo), no de la bodega de una caja; lo que se descuenta AL PAGAR sigue la configuración de la caja que cobra.
		// Con una sola sucursal, como antes.
		if ($stockAlEnviar && !empty($config['multisucursal'])) {
			$sucPide = sucursal_trabajo($db);
			if ($sucPide > 0) {
				$config['id_bodega_caja'] = 0;
				$config['id_sucursal_venta'] = $sucPide;
				$config['id_bodega_venta_sucursal'] = sucursal_config($db, $sucPide)['id_bodega_venta'];
			}
		}
		$idLprecio = !empty($p['id_lprecio']) ? (int)$p['id_lprecio'] : $config['id_lprecio_publico'];
		$actual = $this->cotizacionDeMesa($db, $idMesa);
		if ($actual && (int)$actual->id_lprecio) $idLprecio = (int)$actual->id_lprecio;
		// La lista se fija al abrir el pedido: en ese momento se exige la autorización si no es la pública
		else $this->exigirLista($db, $config, $idUsuario, $idRol, $idLprecio, 0);
		list($lineas, $subtotal, , $comandaMesa) = $this->armarLineas($db, $config, $cols, isset($p['detalle']) ? $p['detalle'] : null, $idLprecio);
		$destinos = $this->destinosComanda(array_column($lineas, 'id_producto'));
		$ahora = date('Y-m-d H:i:s');

		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			$this->validarMesaUsable($this->bloquearMesa($db, $idMesa), $db);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cot) $this->exigirSinReserva($db, $idMesa);   // v1.29.0: mesa libre bloqueada por reserva
			if ($cot) {
				$idCot = (int)$cot->id_cotizacion;
			} else {
				$td = $this->q($db, 'SELECT id_tdocumento FROM cotizacion ORDER BY id_cotizacion DESC LIMIT 1')->row();
				$idCot = $this->insertar($db, $cols, 'cotizacion', array(
					'id_tdocumento' => $td ? (int)$td->id_tdocumento : (int)$this->primerId($db, 'tdocumento', 'id_tdocumento', 1),
					'id_cliente' => $config['id_cliente_publico'],
					'id_lprecio' => $idLprecio,
					'id_usuario' => (int)$idUsuario,
					'esconsignacion' => false,
					'fecha_transaccion' => $ahora,
					'vencimiento' => $ahora,
					'fecha' => date('Y-m-d'),
					'subtotal' => 0, 'descuento' => 0, 'neto' => 0, 'iva' => 0, 'ila' => 0, 'total' => 0,
					'id_caja' => 0, 'folio' => 0, 'id_venta' => 0, 'id_mesa' => $idMesa, 'id_divpedido' => 0,
					'pagado' => false, 'vigente' => true, 'eseliminado' => false, 'esanulado' => false, 'esdelivery' => false,
					'propina_sugerida' => 0, 'por_descuento' => 0, 'monto_descuento' => 0, 'precuenta_impresa' => false,
					'venta_directa' => false, 'index_comensal' => 0,
					'id_canal_venta' => $this->primerId($db, 'canal_venta', 'id_canal_venta', 1),
					'nombre_computador' => self::COMPUTADOR,
					// 04-12-2026: sucursal donde se tomó el pedido (monitor de cocina); insertar() la omite sin la migración
					'id_sucursal_intranet_web' => $this->sucursalPedido($db, $caja) ?: null,
				), 'id_cotizacion');
				$this->q($db, 'UPDATE mesa SET disponible = false, id_cotizacion = ?, id_garzon = ? WHERE id_mesa = ?', array($idCot, (int)$idUsuario, $idMesa));
			}
			// 04-12-2026: pedido abierto sin sucursal (lo abrió el POS de escritorio o antes de la migración): la de este envío
			if ($cot && isset($cols['cotizacion']['id_sucursal_intranet_web']) && ($suc = $this->sucursalPedido($db, $caja)) > 0) {
				$this->q($db, 'UPDATE cotizacion SET id_sucursal_intranet_web = ? WHERE id_cotizacion = ? AND COALESCE(id_sucursal_intranet_web, 0) = 0',
					array($suc, $idCot));
			}
			kardex_contexto($db, 'comanda', $idUsuario, $idCot);
			if ($stockAlEnviar) {
				$consumos = $this->guardarStockComanda($db, $lineas, $this->bodegaVentaDefecto($config));   // 05-12-2026: la de la sucursal
			} else {
				$this->validarStock($db, $lineas);
				$consumos = array_fill(0, count($lineas), null);
			}
			$this->insertarLineasPedido($db, $cols, $idCot, $lineas, $consumos, (int)$idUsuario, $ahora, $destinos, !empty($p['desde_app']));
			// 19-11-2026: mensaje general de la mesa escrito ANTES del primer envío (mesa sin pedido). Con el pedido ya abierto el
			// mensaje se cambia solo con guardarMensajeMesa: aquí no se pisa (auditoría: otra caja o el POS de escritorio pudo
			// escribir una alergia mientras esta pantalla tenía la mesa abierta, y el envío la borraba).
			$obs = isset($p['observacion']) ? self::textoMensajeMesa($p['observacion']) : '';
			if ($obs !== '' && isset($cols['cotizacion']['observaciones_generales'])) {
				$this->q($db, "UPDATE cotizacion SET observaciones_generales = ? WHERE id_cotizacion = ? AND COALESCE(trim(observaciones_generales), '') = ''",
					array($obs, $idCot));
			}
			$this->recalcularCotizacion($db, $idCot);
			$mensajeComanda = $this->mensajeParaComanda($db, $cols, $idCot);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('id_cotizacion' => $idCot, 'detalle' => $this->detalleMesa($idMesa, false), 'comanda' => $comandaMesa,
			'mensaje_mesa' => $mensajeComanda);
	}

	/**
	 * 14-11-2026: comandas de la app de garzones (API2) que nadie ha impreso.
	 * La app graba las líneas con desde_android = true e impreso = false y hasta ahora solo el POS de escritorio las
	 * imprimía. Con Configuraciones > "Imprimir las comandas de la app" la Caja web las toma: las marca impresas en la
	 * misma transacción (FOR UPDATE SKIP LOCKED: con dos cajas abiertas cada línea la toma una sola) y devuelve por mesa
	 * las líneas para armar la comanda; la Caja las imprime como las suyas, cada producto en su destino de impresión.
	 * Solo líneas de las últimas 3 horas de pedidos abiertos (al encender la opción no salen pedidos viejos).
	 * f_manejo_stock_menu solo actúa al insertar: marcar impreso no vuelve a descontar stock.
	 */
	public function tomarComandasApp()
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		if (!$this->tieneMesas($db) || !$config['comandas_app']) return array();
		$cols = $this->columnas($db, array('detalle_cotizacion'));
		if (!isset($cols['detalle_cotizacion']['desde_android'], $cols['detalle_cotizacion']['impreso'])) return array();
		// 16-11-2026: con "imprimir también los que el celular marca como no imprimir", se toman además las líneas que la
		// API2 grabó con impreso = true por "imprimir": 0. Se reconocen porque no tienen fecha_hora_impresion (nadie las
		// imprimió); la web, la API móvil y el POS sí la ponen al imprimir. Sin esa columna no se puede: se ignora.
		$forzar = $config['comandas_app_forzar'] && isset($cols['detalle_cotizacion']['fecha_hora_impresion']);
		$pendiente = $forzar ? '(d.impreso IS NOT TRUE OR d.fecha_hora_impresion IS NULL)' : 'd.impreso IS NOT TRUE';
		// 05-12-2026 (multisucursal): cada caja toma solo las comandas de los pedidos de su sucursal (y los sin sucursal)
		$this->load->helper('sucursal_empresa');
		$sucPedido = sucursal_filtro_sql($db, sucursal_pedido_sql($db, 'c', 'rs'));
		$joinSuc = $sucPedido !== '' ? 'LEFT JOIN mesa ms ON ms.id_mesa = c.id_mesa LEFT JOIN recinto rs ON rs.id_recinto = ms.id_recinto' : '';
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			// v1.81.2: la app 3.0 (API2) graba promos y agregados como la web (es_promo_web / es_detalle_promo_web con
			// id_detalle_promo_padre_web, es_con_agregados_web / es_agregado_web): se leen para armar la comanda igual que la Caja
			$cd = $cols['detalle_cotizacion'];
			$promo = isset($cd['es_promo_web'], $cd['es_detalle_promo_web'], $cd['id_detalle_promo_padre_web']);
			$agWeb = isset($cd['es_agregado_web'], $cd['es_con_agregados_web']);
			$extra = ($promo ? ", (d.es_promo_web IS TRUE) AS promo_padre, (d.es_detalle_promo_web IS TRUE) AS promo_hijo, d.id_detalle_promo_padre_web AS id_padre,
					COALESCE(pp.nombre_producto, '') AS promo_nombre, COALESCE(dp.cantidad, 1) AS promo_cantidad, COALESCE(dp.mensaje, '') AS promo_nota"
					: ", false AS promo_padre, false AS promo_hijo, NULL AS id_padre, '' AS promo_nombre, 1 AS promo_cantidad, '' AS promo_nota")
				. ($agWeb ? ', (d.es_agregado_web IS TRUE) AS ag_web, (d.es_con_agregados_web IS TRUE) AS con_ag' : ', false AS ag_web, false AS con_ag');
			$joinPromo = $promo ? 'LEFT JOIN detalle_cotizacion dp ON dp.id_detalle_cotizacion = d.id_detalle_promo_padre_web LEFT JOIN producto pp ON pp.id_producto = dp.id_producto' : '';
			$rows = $this->q($db, "SELECT d.id_detalle_cotizacion, d.id_producto, d.cantidad, COALESCE(d.mensaje, '') AS nota,
					COALESCE(p.nombre_producto, 'Producto ' || d.id_producto) AS nombre, pa.nombre_producto AS agregado,
					c.id_mesa, c.id_cotizacion, COALESCE(u.nombre_usuario, '') AS garzon$extra
				FROM detalle_cotizacion d
				JOIN cotizacion c ON c.id_cotizacion = d.id_cotizacion
				LEFT JOIN producto p ON p.id_producto = d.id_producto
				LEFT JOIN producto pa ON pa.id_producto = d.id_agregado AND d.id_agregado > 0
				LEFT JOIN usuario u ON u.id_usuario = c.id_usuario
				$joinPromo
				$joinSuc
				WHERE d.desde_android IS TRUE AND $pendiente
					AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE
					AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE AND c.esanulado IS NOT TRUE AND c.eseliminado IS NOT TRUE
					AND COALESCE(d.fecha_movimiento, c.fecha_transaccion) > now() - interval '3 hours'$sucPedido
				ORDER BY d.id_detalle_cotizacion
				LIMIT 300
				FOR UPDATE OF d SKIP LOCKED")->result();
			if (!$rows) {
				$db->trans_rollback();
				return array();
			}
			$ids = array_map(function ($r) { return (int)$r->id_detalle_cotizacion; }, $rows);
			$set = 'impreso = true' . (isset($cols['detalle_cotizacion']['fecha_hora_impresion']) ? ', fecha_hora_impresion = now()' : '');
			$this->q($db, 'UPDATE detalle_cotizacion SET ' . $set . ' WHERE id_detalle_cotizacion ' . $this->sqlEn($ids));
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		$si = function ($v) { return $v === true || $v === 't'; };
		// Promos con al menos un producto en esta tanda: su cabecera no sale sola (sale como título de sus productos)
		$conHijos = array();
		foreach ($rows as $r) if ($si($r->promo_hijo) && (int)$r->id_padre > 0) $conHijos[(int)$r->id_padre] = true;
		$porMesa = array();
		$ultimoConAg = array();   // por pedido: índice de la última línea "con agregados" (sus agregados web van debajo)
		foreach ($rows as $r) {
			$k = (int)$r->id_cotizacion;
			if (!isset($porMesa[$k])) $porMesa[$k] = array('id_mesa' => (int)$r->id_mesa, 'garzon' => trim((string)$r->garzon), 'lineas' => array());
			if ($si($r->promo_padre) && isset($conHijos[(int)$r->id_detalle_cotizacion])) continue;
			$nombreAg = function () use ($r) { return $r->nombre . (trim((string)$r->nota) !== '' ? ' » ' . trim((string)$r->nota) : ''); };
			if ($si($r->ag_web) && isset($ultimoConAg[$k])) {
				$porMesa[$k]['lineas'][$ultimoConAg[$k]]['agregados'][] = $nombreAg();
				continue;
			}
			$l = array(
				'id_producto' => (int)$r->id_producto, 'nombre' => $si($r->ag_web) ? '+ ' . $r->nombre : $r->nombre, 'cantidad' => (float)$r->cantidad,
				'agregados' => $r->agregado !== null && $r->agregado !== '' ? array($r->agregado) : array(), 'nota' => $r->nota,
			);
			// Producto de una promo: en cada impresora sale "1 x PROMO" y sus productos debajo (Caja::datosComanda)
			if ($si($r->promo_hijo) && trim((string)$r->promo_nombre) !== '') {
				$l += array('promo' => $r->promo_nombre, 'promo_grupo' => 'app' . (int)$r->id_padre, 'promo_cantidad' => (float)$r->promo_cantidad, 'promo_nota' => (string)$r->promo_nota);
			}
			$porMesa[$k]['lineas'][] = $l;
			if ($si($r->con_ag)) $ultimoConAg[$k] = count($porMesa[$k]['lineas']) - 1;
			elseif (!$si($r->ag_web)) unset($ultimoConAg[$k]);
		}
		return array_values($porMesa);
	}

	/**
	 * v1.81.1 (pedido del usuario: "desde la API antigua no funciona el imprimir precuenta"): la API2 (generarPrecuenta.php
	 * -> add_precuenta_api) solo anota la precuenta en la tabla precuenta (impreso = false) y la imprimía el POS de
	 * escritorio. En un local que trabaja solo con la web no salía. Con la misma opción de las comandas de la app
	 * (Configuraciones > "Imprimir las comandas de la app de garzones", solo locales sin POS) la Caja web las toma: las marca
	 * impresas en la misma transacción (con dos cajas abiertas cada una la toma una sola) y devuelve las mesas; la pantalla
	 * imprime la precuenta igual que su botón Precuenta (misma impresora y diseño). Solo las de las últimas 3 horas de
	 * pedidos abiertos; varias de la misma mesa en la misma pasada salen una vez.
	 */
	public function tomarPrecuentasApp()
	{
		$db = $this->conexion();
		$config = $this->configuracion($db);
		if (!$this->tieneMesas($db) || !$config['comandas_app']) return array();
		$cols = $this->columnas($db, array('precuenta', 'cotizacion'));
		if (!isset($cols['precuenta']['id_cotizacion'], $cols['precuenta']['impreso'])) return array();
		$fecha = isset($cols['precuenta']['fecha_movimiento']) ? "AND pr.fecha_movimiento > now() - interval '3 hours'" : '';
		$this->load->helper('sucursal_empresa');
		$sucPedido = sucursal_filtro_sql($db, sucursal_pedido_sql($db, 'c', 'rs'));
		$joinSuc = $sucPedido !== '' ? 'LEFT JOIN mesa ms ON ms.id_mesa = c.id_mesa LEFT JOIN recinto rs ON rs.id_recinto = ms.id_recinto' : '';
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			$rows = $this->q($db, "SELECT pr.id_precuenta, c.id_cotizacion, c.id_mesa
				FROM precuenta pr
				JOIN cotizacion c ON c.id_cotizacion = pr.id_cotizacion
				$joinSuc
				WHERE pr.impreso IS NOT TRUE AND c.id_mesa > 0
					AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE AND c.esanulado IS NOT TRUE AND c.eseliminado IS NOT TRUE
					$fecha$sucPedido
				ORDER BY pr.id_precuenta
				LIMIT 50
				FOR UPDATE OF pr SKIP LOCKED")->result();
			if (!$rows) {
				$db->trans_rollback();
				return array();
			}
			$this->q($db, 'UPDATE precuenta SET impreso = true WHERE id_precuenta ' . $this->sqlEn(array_map(function ($r) { return (int)$r->id_precuenta; }, $rows)));
			$cots = array_values(array_unique(array_map(function ($r) { return (int)$r->id_cotizacion; }, $rows)));
			if (isset($cols['cotizacion']['precuenta_impresa'])) {
				$this->q($db, 'UPDATE cotizacion SET precuenta_impresa = true WHERE id_cotizacion ' . $this->sqlEn($cots));
			}
			$db->trans_commit();
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		}
		$mesas = array();
		foreach ($rows as $r) $mesas[(int)$r->id_mesa] = true;
		return array_keys($mesas);
	}

	private function recalcularCotizacion($db, $idCot)
	{
		$suma = (int)array_sum(array_column($this->lineasDeCotizacion($db, $idCot), 'bruto'));
		$this->q($db, 'UPDATE cotizacion SET subtotal = ?, total = ? WHERE id_cotizacion = ?', array($suma, $suma, $idCot));
		return $suma;
	}

	/**
	 * Valida una selección [{id_detalle, cantidad}] sobre las líneas vigentes y devuelve esas líneas con la cantidad
	 * elegida (cantidad null = la línea completa). El monto de una parte es proporcional: round(bruto x parte / cantidad).
	 */
	private function seleccionDeLineas($lineas, $seleccion)
	{
		$porId = array();
		foreach ($lineas as $l) $porId[$l['id_detalle']] = $l;
		$res = array();
		foreach ($seleccion as $s) {
			$id = (int)(isset($s['id_detalle']) ? $s['id_detalle'] : 0);
			if (!isset($porId[$id])) throw new Exception('Un producto elegido ya no está en la mesa. Vuelve a abrirla.', 409);
			$l = $porId[$id];
			$q = isset($s['cantidad']) && $s['cantidad'] !== null && $s['cantidad'] !== '' ? round((float)$s['cantidad'], 3) : $l['cantidad'];
			if ($q <= 0) continue;
			if ($q > $l['cantidad'] + 0.0005) throw new Exception('La cantidad elegida de ' . $l['nombre'] . ' supera la del pedido', 400);
			if ($q < $l['cantidad'] - 0.0005) {
				// Misma cuenta que partirLinea(): la parte cobrada y la que se separa del pedido coinciden
				$l['bruto'] = (int)round($l['bruto_exacto'] * $q / $l['cantidad']);
				$l['bruto_exacto'] = (float)$l['bruto'];
				$l['cantidad'] = $q;
			}
			$res[] = $l;
			unset($porId[$id]);
		}
		if (!$res) throw new Exception('Elige al menos un producto', 400);
		return $this->conProductosDelMenu($lineas, $res);
	}

	/**
	 * v1.24.0: un menú y lo elegido en él no se separan. Por cada menú elegido se agregan sus productos (los que no
	 * vinieron ya en la selección) en la misma proporción, justo después del menú; un producto de menú elegido sin su
	 * menú se rechaza.
	 */
	private function conProductosDelMenu($lineas, $sel)
	{
		$hijos = array();
		$cantMenu = array();
		foreach ($lineas as $l) {
			if (!empty($l['menu_de'])) $hijos[$l['menu_de']][] = $l;
			$cantMenu[$l['id_detalle']] = $l['cantidad'];   // v1.30.3: también un producto con sus agregados unidos
		}
		if (!$hijos) return $sel;
		$elegidos = array();
		foreach ($sel as $l) $elegidos[$l['id_detalle']] = $l;
		$res = array();
		foreach ($sel as $l) {
			if (!empty($l['menu_de'])) {
				if (!isset($elegidos[$l['menu_de']])) {
					throw new Exception($l['nombre'] . (empty($l['es_detalle_menu']) ? ' es un agregado: elige el producto al que va' : (!empty($l['promo']) ? ' es parte de una promo: elige la promo completa' : ' es parte de un menú: elige el menú completo')), 400);   // v1.69.2
				}
				continue;   // va junto a su menú, más abajo
			}
			$res[] = $l;
			if (empty($hijos[$l['id_detalle']])) continue;
			$total = isset($cantMenu[$l['id_detalle']]) ? $cantMenu[$l['id_detalle']] : $l['cantidad'];
			$f = $total > 0 ? $l['cantidad'] / $total : 1;
			foreach ($hijos[$l['id_detalle']] as $h) {
				if (isset($elegidos[$h['id_detalle']])) { $res[] = $elegidos[$h['id_detalle']]; continue; }
				if ($f < 0.9995) {
					$q = round($h['cantidad'] * $f, 3);
					if ($q <= 0) continue;
					$h['bruto'] = (int)round($h['bruto_exacto'] * $q / $h['cantidad']);
					$h['bruto_exacto'] = (float)$h['bruto'];
					$h['cantidad'] = $q;
				}
				$res[] = $h;
			}
		}
		return $res;
	}

	/**
	 * v1.24.0: partirLinea() de toda una selección. La copia de un producto de menú apunta a la copia de su menú, para
	 * que en el pedido de destino sigan juntos.
	 */
	private function partirSeleccion($db, $sel, $idCotDestino, $cambios = array())
	{
		$nuevos = array();
		foreach ($sel as $l) {
			$c = $cambios;
			// v1.41.0: los unidos por tabla (agregados varios, promo normal) no usan la columna: se copian con copiarUniones
			$porTabla = isset($l['agregado_de']) || (!empty($l['promo']) && !empty($l['es_detalle_menu'])) || !empty($l['sushi_tabla']);   // v1.45.0
			if (!$porTabla && !empty($l['menu_de']) && isset($nuevos[$l['menu_de']])) {
				// v1.61.8: el plato copiado apunta a la copia de su menú (id_menu como el POS; id_detalle_menu_web si es antiguo)
				if (!empty($l['menu_web'])) $c['id_detalle_menu_web'] = $nuevos[$l['menu_de']];
				elseif ((int)$l['id_menu'] === (int)$l['menu_de']) $c['id_menu'] = $nuevos[$l['menu_de']];
			}
			$nuevos[$l['id_detalle']] = $this->partirLinea($db, $l['id_detalle'], $l['cantidad'], $idCotDestino, $c);
			// v1.61.8: la copia de la línea principal de un menú apunta a sí misma
			if (!empty($l['es_menu']) && (int)$l['id_menu'] === (int)$l['id_detalle'] && (int)$nuevos[$l['id_detalle']] !== (int)$l['id_detalle']) {
				$this->q($db, 'UPDATE detalle_cotizacion SET id_menu = ? WHERE id_detalle_cotizacion = ?', array((int)$nuevos[$l['id_detalle']], (int)$nuevos[$l['id_detalle']]));
			}
		}
		$this->copiarUniones($db, $sel, $nuevos);
		return $nuevos;
	}

	/**
	 * Pasa $cantidad de una línea al pedido $idCotDestino (puede ser el mismo pedido, para anular solo una parte).
	 * Línea completa: se mueve tal cual. Parte: la original queda con el resto y se inserta una copia con lo elegido.
	 * $cambios se aplica a lo que se mueve (ej: marcarlo anulado).
	 */
	private function partirLinea($db, $idDetalle, $cantidad, $idCotDestino, $cambios = array())
	{
		$cols = $this->columnas($db, array('detalle_cotizacion'));
		$d = $this->q($db, 'SELECT * FROM detalle_cotizacion WHERE id_detalle_cotizacion = ? FOR UPDATE', array((int)$idDetalle))->row_array();
		if (!$d) throw new Exception('Un producto elegido ya no está en la mesa. Vuelve a abrirla.', 409);
		$total = (float)$d['cantidad'];
		if ($cantidad >= $total - 0.0005) {
			$this->actualizar($db, $cols, 'detalle_cotizacion', array_merge(array('id_cotizacion' => (int)$idCotDestino), $cambios), 'id_detalle_cotizacion', (int)$idDetalle);
			return (int)$idDetalle;
		}
		$bruto = (float)$d['total_bruto'] > 0 ? (float)$d['total_bruto'] : (float)$d['bruto_un'] * $total;
		$parte = (int)round($bruto * $cantidad / $total);
		$this->actualizar($db, $cols, 'detalle_cotizacion', array('cantidad' => round($total - $cantidad, 3), 'total_bruto' => $bruto - $parte),
			'id_detalle_cotizacion', (int)$idDetalle);
		unset($d['id_detalle_cotizacion']);
		// impreso = true: la copia no debe volver a imprimirse ni descontar stock por el trigger de detalle_cotizacion
		$d = array_merge($d, array('id_cotizacion' => (int)$idCotDestino, 'cantidad' => $cantidad, 'total_bruto' => $parte, 'impreso' => true), $cambios);
		return $this->insertar($db, $cols, 'detalle_cotizacion', $d, 'id_detalle_cotizacion');
	}

	/**
	 * 04-12-2026: sucursal (de la intranet) donde se toma un pedido de mesa: la de la caja abierta (Control de cajas) o, sin
	 * caja (app de garzones, que no exige caja abierta), la sucursal con que inició sesión el usuario o el garzón. 0 si no se
	 * sabe. La usa el monitor de cocina cuando el recinto de la mesa no tiene sucursal (libraries/Kds_resto.php).
	 */
	/** 05-12-2026: sucursal de la caja abierta (Control de cajas) o, sin caja de control, la del usuario. Monitor de cocina en la Caja. */
	public function sucursalCaja($caja)
	{
		return $this->sucursalPedido($this->conexion(), $caja);
	}

	private function sucursalPedido($db, $caja)
	{
		if ($caja && !empty($caja->id_control_caja) && $this->columnas($db, array('control_caja'))) {
			$this->load->helper('sucursal_empresa');
			$r = $this->q($db, 'SELECT ' . control_caja_sucursal_sql($db, 'cc') . ' AS s FROM control_caja cc WHERE cc.id_control_caja = ?',
				array((int)$caja->id_control_caja))->row();
			if ($r && (int)$r->s > 0) return (int)$r->s;
		}
		return max(0, (int)$this->session->userdata('id_sucursal'));
	}

	/** Pedido nuevo con los datos de $cot (lista de precios, quien atiende, hora de llegada) para $idMesa. */
	private function copiarPedido($db, $cot, $idMesa, $idDivpedido)
	{
		$cols = $this->columnas($db, array('cotizacion'));
		$c = (array)$cot;
		unset($c['id_cotizacion']);
		$c = array_merge($c, array('id_mesa' => (int)$idMesa, 'id_divpedido' => (int)$idDivpedido, 'subtotal' => 0, 'total' => 0,
			'descuento' => 0, 'neto' => 0, 'iva' => 0, 'pagado' => false, 'id_venta' => 0, 'vigente' => true, 'esanulado' => false,
			'eseliminado' => false, 'precuenta_impresa' => false, 'nombre_computador' => self::COMPUTADOR));
		// 19-11-2026 (auditoría): el mensaje general es de la mesa de origen: pasar productos a OTRA mesa no se lo lleva
		// (en el cobro de una parte, misma mesa, sí se conserva)
		if (array_key_exists('observaciones_generales', $c) && (int)$idMesa !== (int)$cot->id_mesa) $c['observaciones_generales'] = null;
		return $this->insertar($db, $cols, 'cotizacion', $c, 'id_cotizacion');
	}

	/** Separa lo que se va a cobrar en un pedido hijo de la mesa. Devuelve ese pedido. */
	private function dividirPedido($db, $cotMesa, $idMesa, $seleccion)
	{
		$idHijo = $this->copiarPedido($db, $cotMesa, $idMesa, (int)$cotMesa->id_cotizacion);
		$this->partirSeleccion($db, $seleccion, $idHijo);   // v1.24.0: el menú y lo elegido van juntos
		$this->recalcularCotizacion($db, $idHijo);
		return $this->q($db, 'SELECT * FROM cotizacion WHERE id_cotizacion = ?', array($idHijo))->row();
	}

	/**
	 * Cambiar o dividir mesa: pasa productos (o todo) a otra mesa. Si se pasa todo a una mesa libre, el pedido
	 * completo cambia de mesa y conserva su hora. Si la mesa destino está ocupada, se agregan a su pedido.
	 */
	public function moverMesa($caja, $idUsuario, $p)
	{
		$db = $this->conexion();
		$idMesa = (int)($p['id_mesa'] ?? 0);
		$idDestino = (int)($p['id_mesa_destino'] ?? 0);
		if (!$idDestino || $idDestino === $idMesa) throw new Exception('Elige la mesa a la que pasan los productos', 400);
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			// Siempre en el mismo orden, para que dos cajas no se bloqueen entre sí
			$ids = array($idMesa, $idDestino);
			sort($ids);
			foreach ($ids as $id) $this->validarMesaUsable($this->bloquearMesa($db, $id), $db);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cot) throw new Exception('La mesa ya no tiene un pedido abierto', 409);
			$lineas = $this->lineasDeCotizacion($db, (int)$cot->id_cotizacion);
			$sel = isset($p['lineas']) && is_array($p['lineas']) && $p['lineas'] ? $p['lineas'] : array_map(function ($l) { return array('id_detalle' => $l['id_detalle']); }, $lineas);
			$sel = $this->seleccionDeLineas($lineas, $sel);
			$todo = count($sel) === count($lineas) && !array_filter($sel, function ($l) use ($lineas) {
				foreach ($lineas as $o) if ($o['id_detalle'] === $l['id_detalle']) return $l['cantidad'] < $o['cantidad'] - 0.0005;
				return true;
			});
			$destino = $this->cotizacionDeMesa($db, $idDestino);
			if (!$destino) $this->exigirSinReserva($db, $idDestino);   // v1.29.0: no se pasan productos a una mesa reservada
			if ($todo && !$destino) {
				$this->q($db, 'UPDATE cotizacion SET id_mesa = ? WHERE id_cotizacion = ?', array($idDestino, (int)$cot->id_cotizacion));
				$this->q($db, 'UPDATE mesa SET disponible = false, id_cotizacion = ?, id_garzon = ? WHERE id_mesa = ?', array((int)$cot->id_cotizacion, (int)$idUsuario, $idDestino));
				$this->desocuparMesa($db, $idMesa);
			} else {
				if ($destino) {
					$idCotDestino = (int)$destino->id_cotizacion;
				} else {
					$idCotDestino = $this->copiarPedido($db, $cot, $idDestino, 0);
					$this->q($db, 'UPDATE mesa SET disponible = false, id_cotizacion = ?, id_garzon = ? WHERE id_mesa = ?', array($idCotDestino, (int)$idUsuario, $idDestino));
				}
				$this->partirSeleccion($db, $sel, $idCotDestino);   // v1.24.0: el menú y lo elegido van juntos
				$this->recalcularCotizacion($db, $idCotDestino);
				$this->recalcularCotizacion($db, (int)$cot->id_cotizacion);
				if (!$this->lineasDeCotizacion($db, (int)$cot->id_cotizacion)) {
					$this->q($db, "UPDATE cotizacion SET vigente = false, eseliminado = true, motivo_anulacion = ? WHERE id_cotizacion = ?",
						array('Pasado a la mesa ' . $idDestino, (int)$cot->id_cotizacion));
					$this->desocuparMesa($db, $idMesa);
				}
			}
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		$libre = !$this->cotizacionDeMesa($db, $idMesa);
		return array('liberada' => $libre, 'detalle' => $libre ? null : $this->detalleMesa($idMesa, false), 'movidas' => $this->lineasAnulacion($sel));
	}

	/** Identifica el contenido exacto de un pedido (líneas, productos, cantidades y montos). */
	private function huellaLineas($lineas)
	{
		return md5(json_encode(array_map(function ($l) {
			return array($l['id_detalle'], $l['id_producto'], round($l['cantidad'], 3), round($l['bruto_exacto'], 2), $l['id_agregado']);
		}, $lineas)));
	}

	/** Mesas con pedido abierto (para no cerrar la caja con mesas sin cobrar). */
	private function mesasAbiertas($db)
	{
		if (!$this->tieneMesas($db)) return array();
		// 05-12-2026 (multisucursal): las de la sucursal de trabajo (y las sin sucursal)
		$filtroSuc = $this->filtroMesaSucursal($db, 'm', 'r');
		return array_map('intval', array_column($this->q($db, "SELECT m.id_mesa FROM mesa m JOIN cotizacion c ON c.id_cotizacion = m.id_cotizacion
			LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
			WHERE m.id_cotizacion > 0 AND m.vigente IS NOT FALSE AND c.pagado IS NOT TRUE AND c.vigente IS NOT FALSE
				AND c.eseliminado IS NOT TRUE AND c.esanulado IS NOT TRUE$filtroSuc ORDER BY m.id_mesa")->result_array(), 'id_mesa'));
	}

	/** Datos para imprimir la precuenta de una mesa (en la impresora de la caja, antes de pagar). */
	/**
	 * Precuenta de la mesa. $seleccion (Dividir cuenta): solo esa parte [{id_detalle, cantidad}], con la misma cuenta del cobro.
	 * $partes >= 2: además, cuánto paga cada una de esas partes iguales (partesIguales).
	 */
	public function precuentaMesa($idMesa, $seleccion = null, $partes = 0)
	{
		$db = $this->conexion();
		$cot = $this->cotizacionDeMesa($db, $idMesa);
		if (!$cot) return null;
		$c = $this->columnas($db, array('cotizacion'));
		$marca = array();
		if (isset($c['cotizacion']['precuenta_impresa'])) $marca[] = 'precuenta_impresa = true';
		if (isset($c['cotizacion']['fecha_hora_precuenta'])) $marca[] = 'fecha_hora_precuenta = now()';
		if ($marca) $this->q($db, 'UPDATE cotizacion SET ' . implode(', ', $marca) . ' WHERE id_cotizacion = ?', array((int)$cot->id_cotizacion));
		$t = $this->q($db, "SELECT to_char(fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS desde FROM cotizacion WHERE id_cotizacion = ?", array((int)$cot->id_cotizacion))->row();
		$config = $this->configuracion($db);
		$lineas = $this->lineasDeCotizacion($db, (int)$cot->id_cotizacion);
		if ($seleccion) $lineas = $this->seleccionDeLineas($lineas, $seleccion);
		return array(
			'id_mesa' => (int)$idMesa, 'nombre_mesa' => $this->etiquetaMesa($idMesa), 'desde' => $t ? $t->desde : '', 'lineas' => $lineas,
			'partes' => !$seleccion && (int)$partes >= 2 ? $this->partesIguales($lineas, (int)$partes) : array(),
			// v1.23.0: la propina sugerida sale en la precuenta solo con "Propina en mesas" y "Mostrar propina en la
			// precuenta" (Configuraciones > Propinas; antes esa casilla no se respetaba y la propina salía siempre)
			'por_propina' => $config['propina_mesas'] && $config['calcular_propina'] ? (float)$config['por_propina'] : 0,
			'con_propina' => $config['propina_mesas'] && $config['calcular_propina'],
			// v1.23.0: el mensaje general de la mesa también sale en la precuenta
			'mensaje' => $this->mensajeDeCotizacion($db, (int)$cot->id_cotizacion),
			'empresa' => $this->empresaPrecuenta($db),
		);
	}

	/** Empresa de la precuenta, con la dirección de la sucursal de la caja abierta del usuario (como los documentos). */
	private function empresaPrecuenta($db)
	{
		$e = $this->q($db, 'SELECT * FROM empresa ORDER BY id_empresa LIMIT 1')->row();
		$caja = $e ? $this->cajaAbierta((int)$this->session->userdata('id_usuario')) : null;
		if (!$caja) return $e;
		$this->load->helper('sucursal_empresa');
		return empresa_con_sucursal($e, sucursal_de_caja($db, (int)$caja->id_caja));
	}

	/**
	 * Dividir cuenta > Partes iguales: cuánto paga cada parte si se cobran una tras otra, igual que lo cobra la Caja (js.php,
	 * dcSimularPartes, misma cuenta paso a paso). Cada parte, menos la última, lleva de cada producto cantidad / partes que
	 * faltan, en milésimas (hacia abajo, o una milésima más si así queda más cerca de lo que le toca: se revisan los productos
	 * en orden) y paga su proporción (seleccionDeLineas / partirLinea); la última paga lo que queda. Devuelve los montos.
	 */
	private function partesIguales($lineas, $n)
	{
		$n = max(1, min(50, (int)$n));
		// Redondeo como Math.round de la Caja (floor(x + 0,5)): así la precuenta muestra lo mismo que la pantalla
		$r = function ($x) { return (int)floor($x + 0.5); };
		$r3 = function ($x) { return floor($x * 1000 + 0.5) / 1000; };
		$sim = array();
		foreach ($lineas as $l) $sim[] = array('c' => $r3((float)$l['cantidad']), 'b' => (float)$l['bruto_exacto']);
		$monto1 = function ($s, $qm) use ($r) {
			$q = $qm / 1000;
			return $q >= $s['c'] - 0.0005 ? $r($s['b']) : $r($s['b'] * $q / $s['c']);
		};
		$montos = array();
		for ($k = $n; $k >= 1; $k--) {
			$resto = 0;
			foreach ($sim as $s) if ($s['c'] > 0) $resto += $r($s['b']);
			$meta = $resto / $k;
			$qs = array();
			$suma = 0;
			foreach ($sim as $i => $s) {
				$cm = $r($s['c'] * 1000);
				$qs[$i] = $s['c'] <= 0 ? 0 : ($k === 1 ? $cm : (int)floor($cm / $k));
				if ($qs[$i] > 0) $suma += $monto1($s, $qs[$i]);
			}
			if ($k > 1) {
				foreach ($sim as $i => $s) {
					if ($s['c'] <= 0 || $r($s['c'] * 1000) % $k === 0) continue;
					$d = $monto1($s, $qs[$i] + 1) - ($qs[$i] > 0 ? $monto1($s, $qs[$i]) : 0);
					if (abs($suma + $d - $meta) < abs($suma - $meta)) { $qs[$i]++; $suma += $d; }
				}
			}
			$monto = 0;
			foreach ($sim as $i => $s) {
				if ($s['c'] <= 0 || $qs[$i] <= 0) continue;
				$q = $qs[$i] / 1000;
				if ($q >= $s['c'] - 0.0005) {
					$monto += $r($s['b']);
					$sim[$i] = array('c' => 0, 'b' => 0);
					continue;
				}
				$parte = $r($s['b'] * $q / $s['c']);
				$monto += $parte;
				$sim[$i] = array('c' => $r3($s['c'] - $q), 'b' => $s['b'] - $parte);
			}
			$montos[] = $monto;
		}
		return $montos;
	}

	/** Anula un producto ya enviado. Si era el último, el pedido se anula y la mesa queda libre. */
	public function anularLineaMesa($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$idMesa = (int)($p['id_mesa'] ?? 0);
		$idDetalle = (int)($p['id_detalle'] ?? 0);
		$motivo = trim((string)(isset($p['motivo']) ? $p['motivo'] : ''));
		if ($motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
		$this->claveAnulacion($db, 'admin_anular_producto_mesa', 'anular un producto de la mesa', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			$this->validarMesaUsable($this->bloquearMesa($db, $idMesa), $db);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cot) throw new Exception('La mesa ya no tiene un pedido abierto', 409);
			// Con cantidad menor a la de la línea se anula solo esa parte (ej: 1 de 3 bebidas).
			// 16-11-2026 (QA): una cantidad negativa o que no es número se rechaza (antes -1 anulaba la línea completa);
			// sin cantidad (o vacía) se anula la línea completa, como siempre.
			$cantTxt = isset($p['cantidad']) ? trim((string)$p['cantidad']) : '';
			if ($cantTxt !== '' && (!is_numeric($cantTxt) || (float)$cantTxt <= 0)) {
				throw new Exception('La cantidad a anular debe ser mayor que 0', 400);
			}
			$cantidad = $cantTxt === '' ? 0 : (float)$cantTxt;
			$anuladas = $this->seleccionDeLineas($this->lineasDeCotizacion($db, (int)$cot->id_cotizacion, true),
				array(array('id_detalle' => $idDetalle, 'cantidad' => $cantidad > 0 ? $cantidad : null)));
			// v1.24.0: anular un menú anula también lo elegido en él (en la misma proporción)
			$this->partirSeleccion($db, $anuladas, (int)$cot->id_cotizacion, array(
				'vigente' => false, 'esanulado' => true, 'motivo_anulacion' => mb_substr($motivo, 0, 100), 'hora_anulacion' => date('Y-m-d H:i:s'),
				// v1.77.0: el garzón anula sin caja abierta (caja 0, como los pedidos de la app de garzones)
				'id_caja' => $caja ? (int)$caja->id_caja : 0, 'id_cajero' => (int)$idUsuario,
			));
			kardex_contexto($db, 'anulacion_comanda', $idUsuario, $cot->id_cotizacion);
			$this->moverStockComanda($db, $anuladas, -1);
			$quedan = count($this->lineasDeCotizacion($db, (int)$cot->id_cotizacion));
			$this->recalcularCotizacion($db, (int)$cot->id_cotizacion);
			if (!$quedan) {
				$this->q($db, 'UPDATE cotizacion SET vigente = false, esanulado = true, motivo_anulacion = ? WHERE id_cotizacion = ?',
					array(mb_substr($motivo, 0, 100), (int)$cot->id_cotizacion));
				$this->desocuparMesa($db, $idMesa);
			}
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('liberada' => !$quedan, 'detalle' => $this->detalleMesa($idMesa, false), 'anuladas' => $this->lineasAnulacion($anuladas));
	}

	/** Anula el pedido completo de una mesa, devuelve sus insumos y la deja libre. */
	public function anularPedidoMesa($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$idMesa = (int)($p['id_mesa'] ?? 0);
		$motivo = mb_substr(trim((string)(isset($p['motivo']) ? $p['motivo'] : '')), 0, 100);
		if ($motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
		$this->claveAnulacion($db, 'admin_anular_pedido_mesa', 'anular el pedido de la mesa', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);
		return array('ok' => true, 'anuladas' => $this->anularPedidoDeUnaMesa($db, $caja, $idUsuario, $idMesa, $motivo));
	}

	/**
	 * v1.33.0 (pedido del usuario): anula el pedido de varias mesas con un solo motivo y una sola clave (si Configuraciones
	 * la pide para anular el pedido de la mesa). Solo con Configuraciones > Anular varias mesas a la vez. Cada mesa va en
	 * su propia transacción: si una ya no tiene pedido (otra caja la cobró) o está en uso, se informa y las demás se anulan.
	 * Devuelve {mesas: [{id_mesa, anuladas}], fallidas: [{id_mesa, error}]}.
	 */
	public function anularVariasMesas($caja, $idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		if (empty($this->configuracion($db)['anular_varias_mesas'])) {
			throw new Exception('Anular varias mesas a la vez no está habilitado en Configuraciones.', 403);
		}
		$ids = array_values(array_unique(array_filter(array_map('intval', isset($p['ids']) && is_array($p['ids']) ? $p['ids'] : array()),
			function ($i) { return $i > 0; })));
		if (!$ids) throw new Exception('Elige las mesas que quieres anular', 400);
		if (count($ids) > 100) throw new Exception('Son demasiadas mesas para anularlas de una vez (máximo 100)', 400);
		$motivo = mb_substr(trim((string)(isset($p['motivo']) ? $p['motivo'] : '')), 0, 100);
		if ($motivo === '') throw new Exception('Indica el motivo de la anulación', 400);
		$this->claveAnulacion($db, 'admin_anular_pedido_mesa', 'anular el pedido de las mesas', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);
		$res = array('mesas' => array(), 'fallidas' => array());
		foreach ($ids as $idMesa) {
			try {
				$res['mesas'][] = array('id_mesa' => $idMesa, 'anuladas' => $this->anularPedidoDeUnaMesa($db, $caja, $idUsuario, $idMesa, $motivo));
			} catch (Throwable $e) {
				$res['fallidas'][] = array('id_mesa' => $idMesa, 'error' => $e->getMessage());
			}
		}
		if (!$res['mesas']) {
			throw new Exception('No se anuló ninguna mesa: ' . $res['fallidas'][0]['error'], 409);
		}
		return $res;
	}

	/** Anula el pedido abierto de una mesa y la deja libre (una transacción). Devuelve las líneas para la comanda. */
	private function anularPedidoDeUnaMesa($db, $caja, $idUsuario, $idMesa, $motivo)
	{
		$db->trans_begin();
		try {
			$this->q($db, 'SET LOCAL TIME ZONE ' . $db->escape(self::TZ));
			$this->validarMesaUsable($this->bloquearMesa($db, $idMesa), $db);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if (!$cot) throw new Exception('La mesa ya no tiene un pedido abierto', 409);
			kardex_contexto($db, 'anulacion_comanda', $idUsuario, $cot->id_cotizacion);
			$anuladas = $this->lineasDeCotizacion($db, (int)$cot->id_cotizacion, true);
			$this->moverStockComanda($db, $anuladas, -1);
			$this->q($db, "UPDATE detalle_cotizacion SET vigente = false, esanulado = true, motivo_anulacion = ?, hora_anulacion = now(), id_caja = ?, id_cajero = ?
				WHERE id_cotizacion = ? AND vigente IS NOT FALSE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE",
				array($motivo, (int)$caja->id_caja, (int)$idUsuario, (int)$cot->id_cotizacion));
			$this->q($db, 'UPDATE cotizacion SET vigente = false, esanulado = true, motivo_anulacion = ? WHERE id_cotizacion = ?', array($motivo, (int)$cot->id_cotizacion));
			$this->desocuparMesa($db, $idMesa);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return $this->lineasAnulacion($anuladas);
	}

	/** Líneas anuladas con la forma que espera la comanda. */
	/** Reenvío a cocina: lo ya guardado en el pedido de la mesa (todo, o solo las líneas pedidas). */
	public function comandaReenvio($idMesa, $idsDetalle)
	{
		$db = $this->conexion();
		$cot = $this->cotizacionDeMesa($db, (int)$idMesa);
		if (!$cot) throw new Exception('La mesa no tiene un pedido abierto', 409);
		$lineas = $this->lineasDeCotizacion($db, (int)$cot->id_cotizacion);
		if ($idsDetalle) {
			$ids = array_map('intval', (array)$idsDetalle);
			// v1.24.0: volver a enviar un menú manda lo elegido en él
			$lineas = array_values(array_filter($lineas, function ($l) use ($ids) {
				return in_array((int)$l['id_detalle'], $ids, true) || (!empty($l['menu_de']) && in_array((int)$l['menu_de'], $ids, true));
			}));
		}
		return $this->lineasAnulacion($lineas);
	}

	/**
	 * Líneas para la comanda (reenvío o anulación). v1.24.0: un menú con productos elegidos no sale (salen sus productos,
	 * cada uno a su destino, con el nombre del menú).
	 */
	private function lineasAnulacion($lineas)
	{
		$nombres = array();
		$conHijos = array();
		$sushi = array();   // v1.25.1: promo de sushi (menú sin id_menu) => su producto
		$promos = array();  // v1.69.2: promo normal => su línea (nombre, cantidad y nota)
		foreach ($lineas as $l) {
			if (!empty($l['es_menu'])) $nombres[$l['id_detalle']] = $l['nombre'];
			if (!empty($l['es_menu']) && !empty($l['promo'])) $promos[$l['id_detalle']] = $l;
			if (!empty($l['es_menu']) && empty($l['id_menu']) && empty($l['promo'])) $sushi[$l['id_detalle']] = (int)$l['id_producto'];   // v1.41.0: una promo normal no es de sushi
			if (!empty($l['menu_de'])) $conHijos[$l['menu_de']] = true;
		}
		$res = array();
		$pos = array();   // v1.30.3: id_detalle => posición en $res (para sumarle sus agregados unidos)
		$agTexto = function ($nombre, $nota) { return $nombre . ($nota !== '' ? ' » ' . $nota : ''); };
		foreach ($lineas as $l) {
			// v1.30.3: un agregado unido a su producto sale como agregado del producto (antes, como un producto más)
			if (!empty($l['menu_de']) && empty($l['es_detalle_menu']) && isset($pos[$l['menu_de']])) {
				$res[$pos[$l['menu_de']]]['agregados'][] = $agTexto($l['nombre'], (string)$l['nota']);
				continue;
			}
			if (!empty($l['es_menu']) && isset($conHijos[$l['id_detalle']])) continue;
			if (!empty($l['menu_de']) && isset($l['imprimir']) && !$l['imprimir']) continue;   // producto del menú que no se imprime
			$nota = $l['nota'];
			$idProd = $l['id_producto'];
			if (!empty($l['menu_de']) && isset($promos[$l['menu_de']])) {
				// v1.69.2: producto de una promo normal: sale bajo el nombre de la promo, como agregado (Caja::datosComanda)
				$pr = $promos[$l['menu_de']];
				$res[] = array('id_producto' => $l['id_producto'], 'nombre' => $l['nombre'], 'cantidad' => $l['cantidad'], 'nota' => (string)$l['nota'],
					'agregados' => $l['agregado'] !== '' ? array($agTexto($l['agregado'], isset($l['nota_agregado']) ? $l['nota_agregado'] : '')) : array(),
					'promo' => $pr['nombre'], 'promo_grupo' => 'd' . $l['menu_de'], 'promo_cantidad' => $pr['cantidad'], 'promo_nota' => (string)$pr['nota']);
				$pos[$l['id_detalle']] = count($res) - 1;
				continue;
			}
			if (!empty($l['menu_de']) && isset($sushi[$l['menu_de']])) {
				// v1.25.1: un grupo de una promo de sushi sale igual que en la comanda al enviarla: su nota ya dice la promo
				// ("Relleno - Base X (PROMO)") y va a la impresora de la promo
				$idProd = $sushi[$l['menu_de']];
			} elseif (!empty($l['menu_de']) && isset($nombres[$l['menu_de']])) {
				$nota = 'Menú: ' . $nombres[$l['menu_de']] . ($nota !== '' ? ' · ' . $nota : '');
			}
			// v1.30.3: el mensaje del agregado va junto al agregado y el del producto, junto al producto
			if ($l['agregado'] !== '' && isset($l['nota_producto']) && empty($l['menu_de'])) $nota = $l['nota_producto'];
			$pos[$l['id_detalle']] = count($res);
			$res[] = array('id_producto' => $idProd, 'nombre' => $l['nombre'], 'cantidad' => $l['cantidad'],
				'nota' => $nota, 'agregados' => $l['agregado'] !== '' ? array($agTexto($l['agregado'], isset($l['nota_agregado']) ? $l['nota_agregado'] : '')) : array());
		}
		return $res;
	}

	/** Libera una mesa bloqueada o marcada ocupada sin pedido abierto. Nunca toca una mesa con pedido abierto. */
	public function liberarMesa($idUsuario, $idRol, $p)
	{
		$db = $this->conexion();
		$idMesa = (int)($p['id_mesa'] ?? 0);
		$this->exigirAutorizacion($db, 'liberar una mesa', $idUsuario, $idRol, isset($p['autorizacion']) ? $p['autorizacion'] : null);
		$db->trans_begin();
		try {
			$m = $this->bloquearMesa($db, $idMesa);
			// Un pedido sin productos (envío incompleto de la app) no impide liberar la mesa; liberarla a mano lo cierra ya
			$this->cerrarPedidosVacios($db, $idMesa, true);
			$cot = $this->cotizacionDeMesa($db, $idMesa);
			if ($cot && $this->lineasDeCotizacion($db, (int)$cot->id_cotizacion)) {
				// v1.71.1 (pedido del usuario: "hay una mesa así y no puedo liberarla"): la app de garzones o el POS marcan
				// bloqueo_caja / bloqueo_pedido mientras usan la mesa; si se cerraron de golpe, la mesa queda bloqueada con su
				// pedido y no se podía abrir (bloqueada), liberar (tiene pedido) ni anular. Ahora se quita solo el bloqueo: el
				// pedido se conserva y la mesa queda ocupada, para cobrarlo o anularlo.
				$bloq = function ($v) { return $v === 't' || $v === true; };
				if (!$bloq($m->bloqueo_caja) && !$bloq($m->bloqueo_pedido)) {
					throw new Exception('La mesa tiene un pedido abierto: cóbralo o anula sus productos', 409);
				}
				$this->q($db, 'UPDATE mesa SET bloqueo_caja = false, bloqueo_pedido = false WHERE id_mesa = ?', array((int)$idMesa));
				log_message('info', 'Mcaja: bloqueo quitado a la mesa ' . (int)$idMesa . ' (pedido ' . (int)$cot->id_cotizacion . ') por el usuario ' . (int)$idUsuario);
				$db->trans_commit();
				return array('ok' => true, 'desbloqueada' => true);
			}
			$this->desocuparMesa($db, $idMesa);
			$db->trans_commit();
		} catch (Throwable $e) {   // 19-11-2026: también errores de PHP deshacen la transacción
			$db->trans_rollback();
			throw $e;
		}
		return array('ok' => true);
	}

	// ====================== Configuración ======================

	private function configuracion($db)
	{
		$cols = $this->columnas($db, array('configuracion'));
		$mapa = array(
			'id_lpreciopublico' => 'id_lprecio_publico',
			'id_bodega_venta' => 'id_bodega_venta',
			'por_iva' => 'por_iva',
			'id_fpago_defecto' => 'id_fpago_defecto',
			'id_docventa_defecto' => 'id_tdocumento_defecto',
			'id_cliente_publico' => 'id_cliente_publico',
			'por_maximodescuento' => 'por_maximo_descuento',
			'id_fpago_creditodirecto' => 'id_fpago_credito',
			'vueltofpago' => 'id_fpago_vuelto',
			'por_propina' => 'por_propina',
			'cant_agregados' => 'max_agregados',
			'id_tdocumento_ticket' => 'id_comprobante',
			// Documentos electrónicos asignados en Configuraciones > Facturación electrónica
			'id_tdocumento_boleta_electronica' => 'id_boleta',
			'id_tdocumento_factura' => 'id_factura',
			'id_tdocumento_nota_credito' => 'id_nc',
			'id_impuesto_iva' => 'id_impuesto_iva',
			'copias_dte' => 'copias_documento',
			// 18-11-2026: delivery (migración 20261118100000)
			'delivery_id_producto_envio' => 'delivery_producto_envio',
			'delivery_costo_envio' => 'delivery_costo_envio',
			// v1.35.1: cuántos extras con cobro y máximo por categoría de agregados (migración 20261124150000)
			'agregados_max_extras_web' => 'max_extras_agregados',
			'agregados_max_categoria_web' => 'max_categoria_agregados',
		);
		// Opciones on/off de Configuraciones
		$flags = array(
			'propina_en_venta_directa' => 'propina',
			'calcular_valor_propina' => 'calcular_propina',
			// v1.23.0: usar propina (si no, no sale en nada) y propina en mesas (migración 20261120140000)
			'usar_propina_web' => 'usar_propina',
			'propina_mesas_web' => 'propina_mesas',
			'agrupar_productos_web' => 'agrupar_productos',   // v1.24.8 (migración 20261120170000)
			'requerir_usuario_admin_descuento' => 'admin_descuento',
			'requerir_admin_descuento' => 'admin_descuento_clave',
			'requerir_usuario_admin_cortesia' => 'admin_cortesia',
			'requerir_usuario_admin_credito' => 'admin_credito',
			'admin_anulacion_eliminacion' => 'admin_anulacion',
			// v1.25.3: clave de administrador por tipo de anulación (migración 20261121100000)
			'admin_anular_venta_web' => 'admin_anular_venta',
			'admin_devolucion_web' => 'admin_devolucion',
			'admin_anular_espera_web' => 'admin_anular_espera',
			'admin_anular_producto_mesa_web' => 'admin_anular_producto_mesa',
			'admin_anular_pedido_mesa_web' => 'admin_anular_pedido_mesa',
			'imprimir_cierre_caja_impresora_termica' => 'imprimir_cierre_termica',
			'habilitar_facturacion_electronica' => 'facturacion_electronica',
			'imprimir_copia_cedible' => 'copia_cedible',
			'requiere_cliente_descuento' => 'descuento_cliente',
			'inventario_cierre_caja' => 'inventario_cierre',
			'mostrar_recaudacion_cierre_no_efectivo' => 'llenar_no_efectivo',
			'cierre_caja_manual' => 'cierre_detallado',
			'ver_ingresos_egresos_cierre_caja' => 'cierre_ingresos',
			'ver_creditos_a_clientes_cierre_caja' => 'cierre_creditos',
			'ver_cortesias_cierre_caja' => 'cierre_cortesias',
			'ver_anulaciones_eliminaciones_cierre_caja' => 'cierre_anulaciones',
			// v1.124.0: secciones opcionales del cierre (migración 20261228100000; sin la columna = salen, como antes)
			'ver_ventas_documento_cierre_web' => 'cierre_documentos',
			'ver_ventas_familia_cierre_web' => 'cierre_familias',
			'ver_explicacion_diferencia_cierre_web' => 'cierre_explicacion',
			'imprimir_comprobante_anulacion' => 'imprimir_anulacion',
			'permitir_retiro_fondo_fijo' => 'retiro_fondo',
			'boton_apertura_caja_solo_admin' => 'admin_gaveta',
			'imprimir_pdf_dte' => 'imprimir_documento',
			'usar_correo_electronico' => 'correo_cierre',
			'informar_anulaciones_mail' => 'correo_anulaciones',
			'delivery_habilitado' => 'delivery',   // 18-11-2026: pestaña Delivery en la Caja
			// v1.33.0: anular varias cosas de una vez (migración 20261124120000; sin la columna = apagada)
			'esperas_anular_todas_web' => 'anular_todas_esperas',
			'mesas_anular_varias_web' => 'anular_varias_mesas',
			// v1.35.0: agregados extra con costo y categorías de agregados (migración 20261124140000; sin la columna = apagada)
			'agregados_extra_web' => 'agregados_extra',
			'agregados_categorias_web' => 'agregados_categorias',
			// v1.94.0: stock_al_enviar_comanda_web ya no se lee: en las mesas los insumos salen siempre al enviar la comanda
			// v1.60.0: comandas en texto con letra dibujada (migración 20261202120000; sin la columna = la comanda de texto de siempre)
			'comanda_dibujada_web' => 'comanda_dibujada',
			'imprimir_numero_atencion_web' => 'imprimir_numero_atencion',
			// v1.61.0: no cerrar la caja con documentos pendientes de envío al SII (migración 20261202150000; sin la columna = se cierra igual)
			'cierre_sin_dte_pendiente_web' => 'cierre_sin_dte',
			// v1.79.2 (pedido del usuario: "deja lo de garzones apagado todo"): la mesa "En uso" va con el módulo de garzones
			// (migración 20261215100000; sin la columna = apagada)
			'usar_garzones_web' => 'mesas_en_uso',
			// v1.85.0: propinas con tarjeta pagadas en efectivo desde la caja (migración 20261218100000; sin la columna = sí, como antes)
			'propinas_tarjeta_desde_caja' => 'propinas_tarjeta_caja',
			// v1.122.0: cuadro Mercadería en Caja > Opciones (migración 20261227100000; sin la columna = a la vista)
			'caja_ingreso_mercaderia_web' => 'ingreso_mercaderia',
		);
		// Opciones de texto (impresora del cierre, impresora de documentos, papel 58/80)
		$textos = array(
			'nombre_impresora_cierre' => 'impresora_cierre',
			'ruta_dte_pdf' => 'ruta_documentos',
			'formato_dte' => 'formato_papel',
		);
		// Si la base no tiene la columna, se mantiene lo que la caja hacía antes de existir la opción
		$siFalta = array('inventario_cierre', 'llenar_no_efectivo', 'cierre_detallado', 'cierre_ingresos', 'cierre_creditos',
			'cierre_cortesias', 'cierre_anulaciones', 'retiro_fondo', 'imprimir_documento', 'usar_propina', 'propina_mesas', 'agrupar_productos',
			'propinas_tarjeta_caja', 'ingreso_mercaderia', 'cierre_documentos', 'cierre_familias');   // v1.124.1: cierre_explicacion sin la columna = apagada
		$config = array_fill_keys(array_values($mapa), 0) + array_fill_keys(array_values($flags), false)
			+ array_fill_keys(array_values($textos), '');
		// Compatibilidad con pestañas de Caja anteriores. v1.86.0 (pedido del usuario): ya no hay bloqueo por mesas abiertas.
		$config['cierre_sin_mesas'] = false;
		$config['por_iva'] = 19;
		$existentes = array_keys(isset($cols['configuracion']) ? $cols['configuracion'] : array());
		$sel = array_values(array_intersect(array_keys($mapa), $existentes));
		$selFlags = array_values(array_intersect(array_keys($flags), $existentes));
		$selTextos = array_values(array_intersect(array_keys($textos), $existentes));
		foreach ($siFalta as $k) {
			if (!in_array(array_search($k, $flags), $existentes, true)) $config[$k] = true;
		}
		if ($sel || $selFlags || $selTextos) {
			$campos = array_merge($sel, $selTextos);
			foreach ($selFlags as $c) $campos[] = "($c IS TRUE) AS $c";
			$fila = $this->q($db, 'SELECT ' . implode(', ', $campos) . ' FROM configuracion LIMIT 1')->row_array();
			foreach ($sel as $c) {
				if (isset($fila[$c]) && $fila[$c] !== null) $config[$mapa[$c]] = $c === 'por_iva' ? (float)$fila[$c] : (int)$fila[$c];
			}
			foreach ($selFlags as $c) {
				$config[$flags[$c]] = isset($fila[$c]) && ($fila[$c] === 't' || $fila[$c] === true);
			}
			foreach ($selTextos as $c) {
				$config[$textos[$c]] = trim((string)(isset($fila[$c]) ? $fila[$c] : ''));
			}
		}
		// v1.30.3 (pedido del usuario): Descuento máximo 0 = no se permite descuento (antes 0 era "sin límite"). Sin valor
		// guardado (o sin la columna) = sin límite, que se maneja como 100%.
		if (!isset($fila) || !isset($fila['por_maximodescuento']) || $fila['por_maximodescuento'] === null || $config['por_maximo_descuento'] > 100) {
			$config['por_maximo_descuento'] = 100;
		}
		$config['por_maximo_descuento'] = max(0, $config['por_maximo_descuento']);
		// IVA: el porcentaje del impuesto elegido en Configuraciones (Impuestos IVA); si no hay, el de configuracion.por_iva
		if ($config['id_impuesto_iva'] > 0 && isset($this->columnas($db, array('impuesto'))['impuesto']['valor'])) {
			$iva = $this->q($db, 'SELECT valor FROM impuesto WHERE id_impuesto = ?', array($config['id_impuesto_iva']))->row();
			if ($iva && (float)$iva->valor > 0) $config['por_iva'] = (float)$iva->valor;
		}
		// v1.25.3: sin la migración 20261121100000, null = como antes (ver claveAnulacion)
		foreach (array('admin_anular_venta', 'admin_devolucion', 'admin_anular_espera', 'admin_anular_producto_mesa', 'admin_anular_pedido_mesa') as $k) {
			if (!in_array(array_search($k, $flags), $existentes, true)) $config[$k] = null;
		}
		$config['copias_documento'] = max(1, min(5, (int)$config['copias_documento']));
		// v1.23.0: sin "Usar propina" no hay propina en ninguna parte (venta directa, mesas, precuenta)
		$config['propina'] = $config['usar_propina'] && $config['propina'];
		$config['propina_mesas'] = $config['usar_propina'] && $config['propina_mesas'];
		// Documentos de la caja directo al agente de impresión del equipo (impresionWeb.exe, localhost:5050), como mipdv_web.
		// 18-11-2026 (usuario: "todos usan el .exe"): siempre encendida. Se quitó la casilla de Configuraciones; la columna
		// impresion_local_caja queda en la base pero ya no se lee.
		$config['impresion_local'] = true;
		// 14-11-2026: imprimir las comandas de la app de garzones (migración 20261114130000; NULL o sin la columna = apagada)
		// v1.124.2 (pedido del usuario: "eso quítalo, que siempre vaya marcado"): imprimir las comandas y precuentas de la
		// app de garzones y también los pedidos que el celular marca "sin imprimir", siempre (se quitaron las dos casillas
		// de Configuraciones; imprimir_comandas_app e imprimir_comandas_app_forzar quedan en la base pero ya no se leen).
		// Ojo: un local que además use el POS de escritorio las tendría dos veces (el POS también las imprime).
		$config['comandas_app'] = true;

		// Boletas, precuentas y comandas con el diseño de la página, como imagen por el agente. 18-11-2026: siempre encendida
		// (se quitó la casilla; documentos_en_navegador ya no se lee). Si la imagen falla, sale con el formato del agente.
		$config['documentos_navegador'] = true;
		// v1.40.0: Configuraciones > "Imprimir en modo texto (más rápido)" (migración 20261126110000): en texto por el agente
		if (in_array('impresion_texto_web', $existentes, true)) {
			$it = $this->q($db, 'SELECT (impresion_texto_web IS TRUE) AS ok FROM configuracion LIMIT 1')->row();
			if ($it && ($it->ok === 't' || $it->ok === true)) $config['documentos_navegador'] = false;
		}
		// 16-11-2026: también los pedidos que el celular manda con "imprimir": 0 (migración 20261116110000; NULL = apagada)
		$config['comandas_app_forzar'] = true;   // v1.124.2: siempre (ver comandas_app)

		// Bases sin la opción: se mantiene la facturación electrónica disponible
		if (!in_array('habilitar_facturacion_electronica', $existentes)) $config['facturacion_electronica'] = true;
		$config['admin_descuento'] = $config['admin_descuento'] || $config['admin_descuento_clave'];
		unset($config['admin_descuento_clave']);
		if (!$config['id_cliente_publico']) {
			$r = $this->q($db, 'SELECT min(id_cliente) AS id FROM cliente')->row();
			$config['id_cliente_publico'] = $r ? (int)$r->id : 0;
		}
		// Herramientas > Control de cajas: la caja elegida al abrir el turno trae su lista de precios (reemplaza a la pública
		// de Configuraciones), su bodega para el stock y si el cajero puede cambiar la lista
		$config['caja_control'] = null;
		$config['id_bodega_caja'] = 0;
		$config['caja_fija_lista'] = false;
		$cc = $this->cajaControl($db);
		if ($cc) {
			if ($cc['id_lprecio'] > 0) $config['id_lprecio_publico'] = $cc['id_lprecio'];
			$config['id_bodega_caja'] = $cc['id_bodega'];
			$config['caja_fija_lista'] = !$cc['permitir_cambio_lista'];
			$config['caja_control'] = $cc;
		}
		// 05-12-2026 (multisucursal): sucursal con que se vende (la de la caja; sin caja, la del usuario o garzón) y su
		// configuración (Configuraciones > Sucursales): lista de precios si la caja no tiene una propia, y bodega de venta
		// para lo que viene de bodegas de otra sucursal. Con una sola sucursal, nada de esto se usa (como antes).
		$this->load->helper('sucursal_empresa');
		$config['multisucursal'] = es_multisucursal($db);
		$config['id_sucursal_venta'] = 0;
		$config['id_bodega_venta_sucursal'] = 0;
		if ($config['multisucursal']) {
			$suc = $cc ? sucursal_control_caja($db, $cc['id']) : 0;
			if ($suc <= 0 || !isset(sucursales_base($db)[$suc])) $suc = sucursal_trabajo($db);
			$config['id_sucursal_venta'] = $suc;
			$cfgSuc = sucursal_config($db, $suc);
			$config['id_bodega_venta_sucursal'] = $cfgSuc['id_bodega_venta'];
			if ((!$cc || $cc['id_lprecio'] <= 0) && $cfgSuc['id_lprecio'] > 0) $config['id_lprecio_publico'] = $cfgSuc['id_lprecio'];
		}
		if (!$config['id_lprecio_publico']) {
			$r = $this->q($db, 'SELECT min(id_lprecio) AS id FROM lprecio')->row();
			$config['id_lprecio_publico'] = $r ? (int)$r->id : 0;
		}
		return $config;
	}

	/**
	 * 05-12-2026 (multisucursal): bodega que descuenta una línea. La de la caja (Control de cajas) manda; si no, la del
	 * producto o receta, salvo que sea de OTRA sucursal: entonces la bodega de venta de la sucursal
	 * (helpers/sucursal_empresa_helper.php, bodega_para_sucursal). Con una sola sucursal, la del producto (como antes).
	 */
	private function bodegaLinea($config, $idBodegaProducto)
	{
		if (!empty($config['id_bodega_caja'])) return (int)$config['id_bodega_caja'];
		if (empty($config['multisucursal'])) return (int)$idBodegaProducto;
		return bodega_para_sucursal($this->conexion(), (int)$idBodegaProducto, (int)$config['id_sucursal_venta']);
	}

	/**
	 * 05-12-2026 (multisucursal): bodega de cada línea de una venta (índice => id_bodega) para detalle_venta.id_bodega_web.
	 * Las de la Caja traen su bodega en 'recetas'; las de una mesa, la de su producto resuelta para la sucursal. Vacío con
	 * una sola sucursal o sin la columna: no se informa nada y todo descuenta como antes.
	 */
	private function bodegasWebLineas($db, $config, $cols, $lineas)
	{
		if (empty($config['multisucursal']) || !isset($cols['detalle_venta']['id_bodega_web'])) return array();
		$res = array();
		$faltan = array();
		foreach ($lineas as $i => $l) {
			if (!empty($l['recetas'])) $res[$i] = (int)$l['recetas'][0][1];
			else $faltan[$i] = (int)$l['id_producto'];
		}
		if ($faltan) {
			$bp = array();
			foreach ($this->q($db, 'SELECT id_producto, COALESCE(id_bodega, 0) AS b FROM producto WHERE id_producto IN ?',
					array(array_values(array_unique($faltan))))->result() as $r) $bp[(int)$r->id_producto] = (int)$r->b;
			foreach ($faltan as $i => $idp) $res[$i] = $this->bodegaLinea($config, isset($bp[$idp]) ? $bp[$idp] : 0);
		}
		return $res;
	}

	/** 05-12-2026 (multisucursal): bodega para lo que no tiene bodega propia: la de venta de la sucursal o la de Configuraciones. */
	private function bodegaVentaDefecto($config)
	{
		if (!empty($config['multisucursal']) && !empty($config['id_bodega_venta_sucursal'])) return (int)$config['id_bodega_venta_sucursal'];
		return (int)$config['id_bodega_venta'];
	}

	/**
	 * Caja de Herramientas > Control de cajas con que se abrió el turno abierto del usuario de la sesión
	 * (caja.id_control_caja, migración 20261111190000). null: sin la migración o turno abierto sin caja elegida (como antes).
	 * Una lista o bodega que ya no existe no se usa (queda la pública / la de cada producto).
	 */
	private $cajaControl = false;   // false = aún no se lee en esta petición
	private function cajaControl($db)
	{
		if ($this->cajaControl !== false) return $this->cajaControl;
		$this->cajaControl = null;
		$c = $this->columnas($db, array('caja', 'control_caja'));
		if (!isset($c['caja']['id_control_caja'], $c['control_caja']['id_lprecio'], $c['control_caja']['id_bodega'],
			$c['control_caja']['permitir_cambio_lprecio_caja'], $c['control_caja']['nombre_caja'])) return null;
		$idUsuario = (int)$this->session->userdata('id_usuario');
		if ($idUsuario <= 0) return null;
		$this->load->helper('sucursal_empresa');
		$c = $this->q($db, "SELECT COALESCE(c.id_control_caja, 0) AS id FROM caja c WHERE c.cerrada IS NOT TRUE AND c.nombre_computador = ? AND c.id_usuario = ?"
			. caja_abierta_filtro_sql($db, 'c') . ' ORDER BY c.id_caja DESC LIMIT 1', array(self::COMPUTADOR, $idUsuario))->row();   // v1.72.2
		return $this->cajaControl = $c ? $this->datosControlCaja($db, (int)$c->id) : null;
	}

	/** Nombre, lista, bodega y cambio de lista de una caja de Control de cajas (null si no existe o falta la migración). */
	private function datosControlCaja($db, $idControlCaja)
	{
		if ($idControlCaja <= 0) return null;
		$c = $this->columnas($db, array('control_caja'));
		if (!isset($c['control_caja']['id_lprecio'], $c['control_caja']['id_bodega'], $c['control_caja']['permitir_cambio_lprecio_caja'],
			$c['control_caja']['nombre_caja'])) return null;
		$r = $this->q($db, "SELECT cc.id_control_caja, COALESCE(cc.caja_n, 0) AS caja_n, COALESCE(cc.nombre_caja, '') AS nombre_caja,
				COALESCE(l.id_lprecio, 0) AS id_lprecio, COALESCE(l.nombre_lprecio, '') AS lista,
				COALESCE(b.id_bodega, 0) AS id_bodega, COALESCE(b.nombre_bodega, '') AS bodega,
				(cc.permitir_cambio_lprecio_caja IS TRUE) AS permitir
			FROM control_caja cc
			LEFT JOIN lprecio l ON l.id_lprecio = cc.id_lprecio AND cc.id_lprecio > 0
			LEFT JOIN bodega b ON b.id_bodega = cc.id_bodega AND cc.id_bodega > 0
			WHERE cc.id_control_caja = ?", array((int)$idControlCaja))->row();
		if (!$r) return null;
		return array(
			'id' => (int)$r->id_control_caja,
			'caja_n' => (int)$r->caja_n,
			'nombre' => $r->nombre_caja !== '' ? $r->nombre_caja : 'Caja ' . (int)$r->caja_n,
			'id_lprecio' => (int)$r->id_lprecio,
			'lista' => (string)$r->lista,
			'id_bodega' => (int)$r->id_bodega,
			'bodega' => (string)$r->bodega,
			'permitir_cambio_lista' => $r->permitir === 't' || $r->permitir === true,
		);
	}

	private function catalogoFpago($db, $config)
	{
		$res = array();
		foreach ($this->q($db, 'SELECT id_fpago, nombre_fpago, (escortesia IS TRUE) AS cortesia FROM fpago')->result() as $f) {
			$res[] = array(
				'id_fpago' => (int)$f->id_fpago,
				'nombre' => $f->nombre_fpago,
				'cortesia' => $f->cortesia === 't' || $f->cortesia === true,
				'efectivo' => $this->esEfectivo($config, $f->id_fpago, $f->nombre_fpago),
				'credito' => $this->esCredito($config, $f->id_fpago, $f->nombre_fpago),
			);
		}
		return $res;
	}

	/**
	 * Forma de pago de crédito a clientes (fiado): la de Configuraciones. Si no está configurada (0), la que se llama
	 * "CREDITO..." sin ser tarjeta (ej. CREDITO DE CONFIANZA), igual que el efectivo se reconoce por su nombre.
	 */
	private function esCredito($config, $idFpago, $nombre)
	{
		if ($config['id_fpago_credito'] > 0) return (int)$idFpago === $config['id_fpago_credito'];
		$n = strtoupper(strtr((string)$nombre, array('É' => 'E', 'é' => 'E')));
		return strpos($n, 'CREDITO') !== false && strpos($n, 'TARJETA') === false;
	}

	private function esEfectivo($config, $idFpago, $nombre)
	{
		if ($config['id_fpago_vuelto'] > 0) return (int)$idFpago === $config['id_fpago_vuelto'];
		return stripos((string)$nombre, 'EFECTIVO') !== false;
	}

	/** Documentos de venta (tdocumento.para_venta). */
	private function tiposDocumento($db)
	{
		$cols = $this->columnas($db, array('tdocumento'));
		$t = isset($cols['tdocumento']) ? $cols['tdocumento'] : array();
		$selReq = isset($t['requiere_cliente']) ? '(requiere_cliente IS TRUE)' : 'false';
		$selFac = isset($t['categoria_factura']) ? '(categoria_factura IS TRUE)' : 'false';
		$q = "SELECT id_tdocumento, nombre_tdocumento, COALESCE(cod_sii, 0) AS cod_sii, $selReq AS requiere, $selFac AS factura
			FROM tdocumento";
		if (isset($t['para_venta'])) $q .= ' WHERE para_venta IS TRUE';
		$tipos = $this->q($db, $q . ' ORDER BY id_tdocumento')->result();
		// En la caja se vende solo con: el comprobante interno (siempre) y, con la facturación electrónica habilitada, la
		// boleta y la factura ASIGNADAS en Configuraciones > Facturación electrónica. Sin facturación electrónica, o sin
		// asignar, esos documentos no se pueden usar.
		$config = $this->configuracion($db);
		$asignados = $config['facturacion_electronica'] ? array_filter(array($config['id_boleta'], $config['id_factura'])) : array();
		$tipos = array_values(array_filter($tipos, function ($d) use ($config, $asignados) {
			$id = (int)$d->id_tdocumento;
			if (in_array($id, $asignados, true)) return true;
			return $config['id_comprobante']
				? $id === $config['id_comprobante']
				: stripos($d->nombre_tdocumento, 'COMPROBANTE') !== false && stripos($d->nombre_tdocumento, 'NOTA') === false;
		}));
		$res = array();
		foreach ($tipos as $d) {
			$cod = (int)$d->cod_sii;
			$esFactura = $d->factura === 't' || $d->factura === true || in_array($cod, self::COD_SII_FACTURAS)
				|| stripos($d->nombre_tdocumento, 'FACTURA') !== false;
			$res[] = array(
				'id_tdocumento' => (int)$d->id_tdocumento,
				'nombre' => $d->nombre_tdocumento,
				'cod_sii' => $cod,
				'es_factura' => $esFactura,
				'requiere_cliente' => $esFactura || $d->requiere === 't' || $d->requiere === true,
				'electronico' => in_array($cod, self::COD_SII_ELECTRONICOS),
				// Los electrónicos (ya filtrados: habilitados y asignados) solo si la empresa emite por Cloud Apps
				'habilitado' => !in_array($cod, self::COD_SII_ELECTRONICOS)
					|| (in_array($cod, self::COD_SII_EMITIBLES) && $this->dteDisponible($db)),
			);
			$i = count($res) - 1;
			// Por qué no se puede usar (ej. "Falta el terminal en Acceso facturación"), para mostrarlo en la Caja
			$res[$i]['motivo'] = $res[$i]['habilitado'] ? '' : (in_array($cod, self::COD_SII_EMITIBLES) ? $this->dteMotivo($db) : 'no se emite desde la caja web');
		}
		return $res;
	}

	// ====================== Helpers ======================

	/** Abreviatura para mostrar junto a la cantidad (kg, g, lt...); vacía para "unidad". */
	private function abreviaturaUmedida($nombre)
	{
		$n = strtoupper(trim((string)$nombre));
		if ($n === '' || strpos($n, 'UNID') === 0) return '';
		$mapa = array('KILO' => 'kg', 'GRAMO' => 'g', 'LITRO' => 'lt', 'MILILITRO' => 'ml', 'METRO' => 'm', 'CENTIMETRO' => 'cm');
		foreach ($mapa as $k => $abr) {
			if (strpos($n, $k) === 0) return $abr;
		}
		return strtolower(mb_substr($n, 0, 6));
	}

	private function conexion()
	{
		$this->load->helper('tenant');
		$db = get_tenant_db($this);
		// Los errores se manejan con excepciones para poder hacer rollback y responder JSON
		$db->db_debug = FALSE;
		return $db;
	}

	private function q($db, $sql, $binds = array())
	{
		$r = $db->query($sql, $binds);
		if ($r === FALSE) {
			$e = $db->error();
			log_message('error', 'Mcaja: ' . $e['message'] . ' | ' . $sql);
			throw new Exception($e['message'] ? trim(preg_replace('/^ERROR:\s*/', '', $e['message'])) : 'Error de base de datos', 500);
		}
		return $r;
	}

	private function primerId($db, $tabla, $pk, $defecto)
	{
		$cols = $this->columnas($db, array($tabla));
		if (!isset($cols[$tabla])) return $defecto;
		$r = $this->q($db, "SELECT min($pk) AS id FROM $tabla")->row();
		return $r && $r->id ? (int)$r->id : $defecto;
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

	/**
	 * Expresión SQL "el producto es exento de IVA": producto.impto_iva apunta a impuesto y el exento
	 * es el de valor 0. Sin esas columnas (otras versiones de la base) todo es afecto.
	 */
	private function sqlExento($db, $alias)
	{
		$c = $this->columnas($db, array('producto', 'impuesto'));
		if (!isset($c['producto']['impto_iva']) || !isset($c['impuesto']['valor'])) return 'false';
		return "COALESCE((SELECT i.valor = 0 FROM impuesto i WHERE i.id_impuesto = $alias.impto_iva), false)";
	}

	/**
	 * Montos del documento a partir de las líneas brutas (precio de lista, IVA incluido si es afecto).
	 * $lineas: [['bruto' => int, 'exento' => bool], ...]; $descuento: descuento global en pesos (bruto).
	 *
	 * - Exentos: su monto queda fuera del IVA y se informa como Monto Exento.
	 * - Facturas (precio neto): cada línea afecta pasa a neto (round(bruto / 1,19)); Neto = suma de líneas
	 *   - descuento neto; IVA = round(Neto x 19%); Total = Neto + IVA + Exento.
	 * - Boletas y documentos internos (precio bruto): Neto = round(Afecto / 1,19); IVA = Afecto - Neto;
	 *   Total = Afecto + Exento (la suma de los precios que ve el cliente).
	 * El descuento global se reparte entre lo afecto y lo exento según su peso. La pantalla de venta
	 * (totales() en views/caja/js.php) repite este cálculo: si se cambia aquí, se cambia allá.
	 */
	private function montos($lineas, $descuento, $esFactura, $porIva)
	{
		$subtotal = 0;
		$subAfecto = 0;
		// v1.20.0: lo afecto se agrupa por tasa de ILA (impuesto adicional del producto, 0 = sin ILA). La base del ILA es
		// la misma del IVA (el neto): bruto = neto x (1 + (IVA + ILA) / 100). Sin productos con ILA hay un solo grupo
		// (tasa 0) y los montos son exactamente los de antes.
		$grupos = array();
		foreach ($lineas as $l) {
			$subtotal += $l['bruto'];
			if (empty($l['exento'])) {
				$subAfecto += $l['bruto'];
				$k = $this->claveIla($l);
				if (!isset($grupos[$k])) $grupos[$k] = array('tasa' => $this->tasaIlaLinea($l), 'bruto' => 0, 'neto_lineas' => 0);
				$grupos[$k]['bruto'] += $l['bruto'];
				$grupos[$k]['neto_lineas'] += (int)round($l['bruto'] / (1 + ($porIva + $grupos[$k]['tasa']) / 100));
			}
		}
		$subExento = $subtotal - $subAfecto;
		$descuento = min(max(0, (int)$descuento), $subtotal);
		$descAfecto = $subtotal > 0 ? (int)round($descuento * $subAfecto / $subtotal) : 0;
		$descExento = $descuento - $descAfecto;
		$exento = $subExento - $descExento;

		// Descuento de lo afecto repartido entre los grupos según su monto (el último lleva el resto)
		$resto = $descAfecto;
		$claves = array_keys($grupos);
		$ultimaClave = end($claves);
		foreach ($grupos as $k => $g) {
			$d = $k === $ultimaClave ? $resto : ($subAfecto > 0 ? (int)round($descAfecto * $g['bruto'] / $subAfecto) : 0);
			$resto -= $d;
			$grupos[$k]['descuento'] = $d;
		}

		$neto = 0;
		$ila = 0;
		foreach ($grupos as $k => $g) {
			$f = 1 + ($porIva + $g['tasa']) / 100;
			if ($esFactura) {
				$ng = $g['neto_lineas'] - (int)round($g['descuento'] / $f);
			} else {
				$ng = (int)round(($g['bruto'] - $g['descuento']) / $f);
			}
			$grupos[$k]['neto'] = $ng;
			$grupos[$k]['ila'] = (int)round($ng * $g['tasa'] / 100);
			$neto += $ng;
			$ila += $grupos[$k]['ila'];
		}
		if ($esFactura) {
			$iva = (int)round($neto * $porIva / 100);
		} else {
			$iva = ($subAfecto - $descAfecto) - $neto - $ila;
		}

		// Descuento por línea (dentro de su grupo, afecto o exento) y montos de cada línea para detalle_venta
		$detalle = array();
		$resto = array('a' => $descAfecto, 'e' => $descExento);
		$base = array('a' => $subAfecto, 'e' => $subExento);
		$ultimo = array();
		foreach ($lineas as $i => $l) $ultimo[empty($l['exento']) ? 'a' : 'e'] = $i;
		foreach ($lineas as $i => $l) {
			$g = empty($l['exento']) ? 'a' : 'e';
			$total = $g === 'a' ? $descAfecto : $descExento;
			$desc = $i === $ultimo[$g] ? $resto[$g] : ($base[$g] > 0 ? (int)round($total * $l['bruto'] / $base[$g]) : 0);
			$resto[$g] -= $desc;
			$conDesc = $l['bruto'] - $desc;
			$tasaIla = $g === 'e' ? 0.0 : $this->tasaIlaLinea($l);
			$factorLinea = 1 + ($porIva + $tasaIla) / 100;
			$netoLinea = $g === 'e' ? $l['bruto'] : $l['bruto'] / $factorLinea;
			$netoConDesc = $g === 'e' ? $conDesc : $conDesc / $factorLinea;
			$detalle[] = array(
				'descuento' => $desc,
				'con_descuento' => $conDesc,
				'exento' => $g === 'e',
				'neto' => $netoLinea,
				'neto_con_descuento' => $netoConDesc,
				// v1.20.0: ILA de la línea (tasa y montos, sin y con descuento) y su factor bruto/neto
				'porila' => $tasaIla,
				'factor' => $g === 'e' ? 1 : $factorLinea,
				'ila' => $netoLinea * $tasaIla / 100,
				'ila_con_descuento' => $netoConDesc * $tasaIla / 100,
			);
		}

		return array(
			'subtotal' => $subtotal,
			'descuento' => $descuento,
			'exento' => $exento,
			'neto' => $neto,
			'iva' => $iva,
			'ila' => $ila,
			'total' => $neto + $iva + $ila + $exento,
			'lineas' => $detalle,
		);
	}

	/** v1.20.0: tasa de ILA de una línea (0 si no tiene o es exenta). */
	private function tasaIlaLinea($l)
	{
		return !empty($l['exento']) ? 0.0 : max(0.0, (float)(isset($l['ila']) ? $l['ila'] : 0));
	}

	/** v1.20.0: clave del grupo de ILA de una línea ('r0' = sin ILA). Texto, para que PHP no la convierta en índice. */
	private function claveIla($l)
	{
		return 'r' . number_format($this->tasaIlaLinea($l), 2, '.', '');
	}

	/**
	 * v1.20.0: agrega a cada línea la tasa de ILA de su producto ('ila', en %): producto.impto_ila -> impuesto.valor.
	 * Lo exento no lleva ILA. Sin la columna impto_ila (otras versiones de la base) todo queda sin ILA, como antes.
	 */
	private function conIla($db, $lineas)
	{
		$c = $this->columnas($db, array('producto', 'impuesto'));
		$ids = array();
		$de = function ($l) { return (int)(isset($l['ila_de']) ? $l['ila_de'] : $l['id_producto']); };
		foreach ($lineas as $l) if (empty($l['exento']) && $de($l) > 0) $ids[$de($l)] = true;
		$tasas = array();
		if ($ids && isset($c['producto']['impto_ila']) && isset($c['impuesto']['valor'])) {
			foreach ($this->q($db, 'SELECT p.id_producto, COALESCE(i.valor, 0) AS tasa FROM producto p
					LEFT JOIN impuesto i ON i.id_impuesto = p.impto_ila
					WHERE p.id_producto IN (' . implode(',', array_keys($ids)) . ')')->result() as $r) {
				$tasas[(int)$r->id_producto] = max(0.0, (float)$r->tasa);
			}
		}
		foreach ($lineas as $i => $l) {
			$lineas[$i]['ila'] = empty($l['exento']) && isset($tasas[$de($l)]) ? $tasas[$de($l)] : 0.0;
		}
		return $lineas;
	}

	/** v1.20.0: expresión SQL con la tasa de ILA del producto (0 si no tiene). Para el catálogo y las mesas de la Caja. */
	private function sqlIla($db, $alias)
	{
		$c = $this->columnas($db, array('producto', 'impuesto'));
		if (!isset($c['producto']['impto_ila']) || !isset($c['impuesto']['valor'])) return '0';
		return "COALESCE((SELECT i.valor FROM impuesto i WHERE i.id_impuesto = $alias.impto_ila), 0)";
	}

	/**
	 * v1.20.0: neto, IVA e ILA de un monto afecto ya fijado (una nota de crédito que devuelve lo pagado), repartido entre
	 * las tasas de ILA de las líneas según su monto. Sin ILA es netoDesdeAfecto() de siempre.
	 */
	private function desgloseAfecto($lineas, $afecto, $porIva, $comoFactura)
	{
		$grupos = array();
		$base = 0;
		foreach ($lineas as $l) {
			if (!empty($l['exento'])) continue;
			$k = $this->claveIla($l);
			if (!isset($grupos[$k])) $grupos[$k] = array('tasa' => $this->tasaIlaLinea($l), 'bruto' => 0);
			$grupos[$k]['bruto'] += $l['bruto'];
			$base += $l['bruto'];
		}
		if (!$grupos || $afecto <= 0) return array('neto' => 0, 'iva' => 0, 'ila' => 0);
		$resto = $afecto;
		$claves = array_keys($grupos);
		$ultimaClave = end($claves);
		$neto = 0;
		$ila = 0;
		foreach ($grupos as $k => $g) {
			$af = $k === $ultimaClave ? $resto : ($base > 0 ? (int)round($afecto * $g['bruto'] / $base) : 0);
			$resto -= $af;
			if ($g['tasa'] <= 0) {
				$ng = $this->netoDesdeAfecto($af, $porIva, $comoFactura && count($grupos) === 1);
				$ig = 0;
			} else {
				$ng = (int)round($af / (1 + ($porIva + $g['tasa']) / 100));
				$ig = (int)round($ng * $g['tasa'] / 100);
			}
			$neto += $ng;
			$ila += $ig;
		}
		return array('neto' => $neto, 'iva' => $afecto - $neto - $ila, 'ila' => $ila);
	}

	/**
	 * Neto de un monto afecto (IVA incluido) ya fijado, como el de una nota de crédito que devuelve lo pagado.
	 * Si debe cuadrar como factura, se busca el neto con Neto + round(Neto x 19%) = Afecto; algunos montos no
	 * tienen ese neto exacto y quedan con IVA = Afecto - Neto.
	 */
	private function netoDesdeAfecto($afecto, $porIva, $comoFactura)
	{
		$neto = (int)round($afecto / (1 + $porIva / 100));
		if ($comoFactura) {
			foreach (array(0, -1, 1, -2, 2) as $d) {
				if (($neto + $d) + (int)round(($neto + $d) * $porIva / 100) === $afecto) return $neto + $d;
			}
		}
		return $neto;
	}

	/**
	 * 14-11-2026: evita registrar dos veces el mismo cobro (doble clic, reintento por red lenta, dos pestañas).
	 * La pantalla manda un token por cobro y lo repite al reintentar. Se inserta en la transacción de la venta:
	 * un segundo envío espera a que termine el primero y, si ya quedó grabado, se rechaza con 409.
	 * Sin la tabla (migración 20261114100000 no aplicada) o sin token, todo sigue como antes. Devuelve el token usado o ''.
	 */
	private function reservarTokenVenta($db, $p, $idCaja, $idUsuario)
	{
		$token = isset($p['token']) ? preg_replace('/[^A-Za-z0-9_-]/', '', (string)$p['token']) : '';
		if (strlen($token) < 16 || strlen($token) > 64) return '';
		$t = $this->columnas($db, array('caja_venta_token'));
		if (!isset($t['caja_venta_token']['token'])) return '';
		$ok = $this->q($db, 'INSERT INTO caja_venta_token (token, id_caja, id_usuario) VALUES (?, ?, ?)
			ON CONFLICT (token) DO NOTHING RETURNING token', array($token, (int)$idCaja, (int)$idUsuario))->row();
		if ($ok) return $token;
		$prev = $this->q($db, 'SELECT v.id_venta, v.folio FROM caja_venta_token t LEFT JOIN venta v ON v.id_venta = t.id_venta
			WHERE t.token = ?', array($token))->row();
		$cual = ($prev && $prev->id_venta) ? ' (venta ' . (int)$prev->id_venta . ($prev->folio ? ', folio ' . (int)$prev->folio : '') . ')' : '';
		throw new Exception('Este cobro ya se registró' . $cual . '. No se volvió a cobrar: revisa Documentos antes de intentarlo de nuevo.', 409);
	}

	private function columnas($db, $tablas)
	{
		$faltan = array_values(array_diff($tablas, array_keys($this->cols)));
		if ($faltan) {
			foreach ($faltan as $t) $this->cols[$t] = null;
			$rows = $this->q($db, "SELECT table_name, column_name FROM information_schema.columns
				WHERE table_schema = 'public' AND table_name IN ?", array($faltan))->result();
			foreach ($rows as $c) $this->cols[$c->table_name][$c->column_name] = true;
		}
		$res = array();
		foreach ($tablas as $t) {
			if ($this->cols[$t] !== null) $res[$t] = $this->cols[$t];
		}
		return $res;
	}

	/** "12.345.678-9" -> [12345678, '9'] */
	// ---------------- Datos de la factura (venta_receptor, migración 20261111180000) ----------------

	/** ¿Existe la tabla venta_receptor? Si falta, la factura usa la ficha del cliente, como antes. */
	private $hayReceptor = null;
	private $hayMotivoReceptor = null;
	/** venta_receptor.motivo (migración 20261112100000): glosa libre de la factura */
	private function hayMotivoReceptor($db)
	{
		if ($this->hayMotivoReceptor === null) {
			$r = $this->q($db, "SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public' AND table_name = 'venta_receptor' AND column_name = 'motivo'")->row();
			$this->hayMotivoReceptor = $r && (int)$r->n > 0;
		}
		return $this->hayMotivoReceptor;
	}
	private function hayReceptor($db)
	{
		if ($this->hayReceptor === null) {
			$r = $this->q($db, "SELECT to_regclass('public.venta_receptor') IS NOT NULL AS ok")->row();
			$this->hayReceptor = $r && ($r->ok === 't' || $r->ok === true);
		}
		return $this->hayReceptor;
	}

	/**
	 * Para la ventana "Datos de la factura": la ficha del cliente y lo usado antes en sus facturas
	 * (combinaciones de giro / dirección / comuna y quiénes las solicitaron), lo más reciente primero.
	 */
	public function receptorCliente($idCliente)
	{
		$db = $this->conexion();
		$c = $this->q($db, "SELECT c.id_cliente, COALESCE(c.nombre_cliente, '') AS nombre_cliente, COALESCE(c.rut, 0) AS rut, COALESCE(c.dv, '') AS dv,
				COALESCE(c.giro, '') AS giro, COALESCE(c.direccion, '') AS direccion, COALESCE(c.id_comuna, 0) AS id_comuna,
				COALESCE(co.nombre_comuna, '') AS comuna
			FROM cliente c LEFT JOIN comuna co ON co.id_comuna = c.id_comuna WHERE c.id_cliente = ?", array((int)$idCliente))->row();
		if (!$c) throw new Exception('El cliente no existe', 404);
		$res = array(
			'disponible' => $this->hayReceptor($db),
			'cliente' => array('id_cliente' => (int)$c->id_cliente, 'rut' => (int)$c->rut, 'dv' => strtoupper(trim((string)$c->dv)),
				'razon_social' => trim((string)$c->nombre_cliente), 'giro' => trim((string)$c->giro), 'direccion' => trim((string)$c->direccion),
				'id_comuna' => (int)$c->id_comuna, 'comuna' => trim((string)$c->comuna)),
			'anteriores' => array(),
			'solicitantes' => array(),
		);
		if (!$res['disponible']) return $res;
		foreach ($this->q($db, "SELECT razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto, to_char(max(fecha), 'DD/MM/YYYY') AS fecha
				FROM venta_receptor WHERE id_cliente = ?
				GROUP BY razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto
				ORDER BY max(fecha) DESC LIMIT 10", array((int)$idCliente))->result() as $r) {
			$res['anteriores'][] = array('razon_social' => $r->razon_social, 'giro' => $r->giro, 'direccion' => $r->direccion,
				'id_comuna' => (int)$r->id_comuna, 'comuna' => $r->comuna, 'ciudad' => $r->ciudad, 'contacto' => $r->contacto, 'fecha' => $r->fecha);
		}
		$historial = array();
		foreach ($this->q($db, "SELECT rut_solicita, dv_solicita, (array_agg(nombre_solicita ORDER BY fecha DESC))[1] AS nombre
				FROM venta_receptor WHERE id_cliente = ? AND COALESCE(rut_solicita, 0) > 0
				GROUP BY rut_solicita, dv_solicita ORDER BY max(fecha) DESC LIMIT 15", array((int)$idCliente))->result() as $r) {
			$historial[] = array('rut' => (int)$r->rut_solicita, 'dv' => (string)$r->dv_solicita, 'nombre' => (string)$r->nombre);
		}
		// Listas para elegir (12-11-2026): la ficha del cliente, sus direcciones / giros / solicitantes (Clientes) y lo usado
		// en sus facturas anteriores, sin repetir
		$this->load->model('Mclientefactura');
		$ficha = $this->Mclientefactura->listas((int)$idCliente);
		$res['guardar_ficha'] = $ficha['disponible'];
		$vistos = array();
		$res['giros'] = array();
		$giros = array(array('giro' => $res['cliente']['giro'], 'origen' => 'ficha'));
		foreach ($ficha['giros'] as $g) $giros[] = array('giro' => $g['giro'], 'origen' => 'lista');
		foreach ($res['anteriores'] as $a) $giros[] = array('giro' => $a['giro'], 'origen' => 'anterior');
		foreach ($giros as $g) {
			$g['giro'] = trim((string)$g['giro']);
			$k = mb_strtoupper($g['giro']);
			if ($g['giro'] === '' || isset($vistos[$k])) continue;
			$vistos[$k] = 1;
			$res['giros'][] = $g;
		}
		$vistos = array();
		$res['direcciones'] = array();
		$c = $res['cliente'];
		$dirs = array(array('direccion' => $c['direccion'], 'id_comuna' => $c['id_comuna'], 'comuna' => $c['comuna'], 'ciudad' => '', 'origen' => 'ficha'));
		foreach ($ficha['direcciones'] as $d) $dirs[] = array('direccion' => $d['direccion'], 'id_comuna' => $d['id_comuna'], 'comuna' => $d['comuna'], 'ciudad' => $d['ciudad'], 'origen' => 'lista');
		foreach ($res['anteriores'] as $a) $dirs[] = array('direccion' => $a['direccion'], 'id_comuna' => $a['id_comuna'], 'comuna' => $a['comuna'], 'ciudad' => (string)$a['ciudad'], 'origen' => 'anterior');
		foreach ($dirs as $d) {
			$d['direccion'] = trim((string)$d['direccion']);
			$k = mb_strtoupper($d['direccion']) . '|' . (int)$d['id_comuna'];
			if ($d['direccion'] === '' || isset($vistos[$k])) continue;
			$vistos[$k] = 1;
			$res['direcciones'][] = $d;
		}
		$vistos = array();
		foreach (array_merge($ficha['solicitantes'], $historial) as $s) {
			if (isset($vistos[$s['rut']])) continue;
			$vistos[$s['rut']] = 1;
			$res['solicitantes'][] = array('rut' => (int)$s['rut'], 'dv' => strtoupper((string)$s['dv']), 'nombre' => (string)$s['nombre']);
		}
		return $res;
	}

	/** Valida y limpia los datos de la factura que manda la Caja (todos obligatorios, salvo ciudad y contacto). */
	private function datosFactura($db, $cliente, $f)
	{
		$t = function ($k, $max) use ($f) {
			return mb_substr(trim(preg_replace('/\s+/u', ' ', (string)(isset($f[$k]) ? $f[$k] : ''))), 0, $max);
		};
		$r = array('razon_social' => $t('razon_social', 100), 'giro' => $t('giro', 80), 'direccion' => $t('direccion', 100),
			'id_comuna' => (int)(isset($f['id_comuna']) ? $f['id_comuna'] : 0), 'comuna' => '', 'ciudad' => $t('ciudad', 40),
			'contacto' => $t('contacto', 80), 'rut_solicita' => 0, 'dv_solicita' => '', 'nombre_solicita' => $t('nombre_solicita', 80),
			// Motivo de la solicitud: glosa libre que se imprime en la factura (opcional)
			'motivo' => $t('motivo', 200),
			// Lo nuevo (dirección, giro, solicitante) se agrega a la ficha del cliente, salvo que se desmarque
			'guardar_ficha' => !isset($f['guardar_ficha']) || !in_array($f['guardar_ficha'], array(false, 0, '0', 'false'), true));
		if ($r['razon_social'] === '') $r['razon_social'] = mb_substr(trim((string)$cliente->nombre_cliente), 0, 100);
		if ($r['giro'] === '') throw new Exception('Indica el giro del cliente para la factura', 400);
		if ($r['direccion'] === '') throw new Exception('Indica la dirección del cliente para la factura', 400);
		$co = $r['id_comuna'] ? $this->q($db, 'SELECT nombre_comuna FROM comuna WHERE id_comuna = ?', array($r['id_comuna']))->row() : null;
		if (!$co) throw new Exception('Indica la comuna del cliente para la factura', 400);
		$r['comuna'] = mb_substr(trim((string)$co->nombre_comuna), 0, 40);
		$rutSol = trim((string)(isset($f['rut_solicita']) ? $f['rut_solicita'] : ''));
		if ($rutSol === '') throw new Exception('Indica el RUT de quien solicita la factura', 400);
		try {
			list($r['rut_solicita'], $r['dv_solicita']) = $this->separarRut($rutSol);
		} catch (Exception $e) {
			throw new Exception('El RUT de quien solicita la factura no es válido', 400);
		}
		if ($r['nombre_solicita'] === '') throw new Exception('Indica el nombre de quien solicita la factura', 400);
		return $r;
	}

	private function guardarReceptor($db, $idVenta, $idCliente, $fac, $fecha)
	{
		if ($this->hayMotivoReceptor($db)) {
			$this->q($db, 'INSERT INTO venta_receptor (id_venta, id_cliente, razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto,
					rut_solicita, dv_solicita, nombre_solicita, fecha, motivo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
				ON CONFLICT (id_venta) DO NOTHING',
				array((int)$idVenta, (int)$idCliente, $fac['razon_social'], $fac['giro'], $fac['direccion'], (int)$fac['id_comuna'], $fac['comuna'],
					$fac['ciudad'], $fac['contacto'], (int)$fac['rut_solicita'], $fac['dv_solicita'], $fac['nombre_solicita'], $fecha, $fac['motivo']));
			return;
		}
		$this->q($db, 'INSERT INTO venta_receptor (id_venta, id_cliente, razon_social, giro, direccion, id_comuna, comuna, ciudad, contacto,
				rut_solicita, dv_solicita, nombre_solicita, fecha) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
			ON CONFLICT (id_venta) DO NOTHING',
			array((int)$idVenta, (int)$idCliente, $fac['razon_social'], $fac['giro'], $fac['direccion'], (int)$fac['id_comuna'], $fac['comuna'],
				$fac['ciudad'], $fac['contacto'], (int)$fac['rut_solicita'], $fac['dv_solicita'], $fac['nombre_solicita'], $fecha));
	}

	private function separarRut($texto)
	{
		$limpio = strtoupper(preg_replace('/[^0-9kK]/', '', (string)$texto));
		if (strlen($limpio) < 2) return array(0, '');
		$cuerpo = substr($limpio, 0, -1);
		$dv = substr($limpio, -1);
		$suma = 0;
		$mult = 2;
		for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {
			$suma += (int)$cuerpo[$i] * $mult;
			$mult = $mult === 7 ? 2 : $mult + 1;
		}
		$esperado = 11 - ($suma % 11);
		$esperado = $esperado === 11 ? '0' : ($esperado === 10 ? 'K' : (string)$esperado);
		if ($esperado !== $dv) throw new Exception('El RUT ingresado no es válido', 400);
		return array((int)$cuerpo, $dv);
	}
}

/** Acción que necesita clave de administrador (la pantalla la pide y reintenta). */
class AutorizacionRequerida extends Exception
{
	public $motivo;

	public function __construct($motivo, $mensaje = null)
	{
		$this->motivo = $motivo;
		parent::__construct($mensaje ?: 'Se requiere autorización de un administrador para: ' . $motivo, 403);
	}
}
