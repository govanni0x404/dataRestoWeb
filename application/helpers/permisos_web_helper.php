<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Permisos de la web por rol (tabla permiso_web, ver sql/permiso_web.sql).
 *
 *  - Gerencia (id_rol 1) entra a todo y es la única que ve "Privilegios" para habilitar o quitar módulos a los demás roles.
 *  - Los demás roles entran solo a los módulos que gerencia les dejó habilitados.
 *  - Si la tabla permiso_web todavía no existe se usa la regla antigua (psistema 'RESTO WEB' + pusuario), para no dejar a
 *    nadie sin acceso antes de correr el script.
 *
 * Lo usan el menú (menu_visible en menuTop) y el control del servidor (hooks/Permisos.php): la misma regla en los dos lados.
 */

/**
 * Módulos de la web agrupados como en el menú: nombre del controlador => nombre visible.
 * 11-11-2026: mismo orden y grupos que la barra lateral (menuTop). Mantención muestra primero sus submenús
 * ("Mantención › ...") y después sus opciones. Compras está en la raíz y también dentro de Bodega: es un solo permiso.
 * El orden de este arreglo es el orden de la pantalla Privilegios; las claves (módulos) no cambian.
 */
function permisos_web_catalogo()
{
	return array(
		'Menú principal' => array(
			'Dashboard' => 'Dashboard',
			'Caja' => 'Caja',
			'Garzon' => 'Garzones (tomar pedidos con PIN desde el menú)',   // v1.79.0 (oculto en v1.79.2, vuelve en v1.83.0)
			'Productos' => 'Carta',
			'Insumos' => 'Insumos',
			'Recetas' => 'Recetas',
			'Cliente' => 'Clientes',
			'Proveedor' => 'Proveedor',
			'Compras' => 'Compras (también en Bodega)',
			'ListaDePrecios' => 'Lista de precios',
			'Cocina' => 'Pantalla de cocina',
			'Reservas' => 'Reservas de mesas',
		),
		'Mantención › Grupos/Familias' => array(
			'Familias' => 'Familias de productos',
			'FamiliasInsumos' => 'Familias de insumos',
			'FamiliasReceta' => 'Familias de recetas',
		),
		'Mesas' => array(   // v1.74.1: el grupo Mesas del menú
			'Recintos' => 'Recintos',
			'MesasPorRecinto' => 'Mesas por recinto',
			'TipoMesa' => 'Tipos de mesa',
			'Garzones' => 'Garzones (PIN del equipo de garzones)',   // v1.77.1 (oculto en v1.79.2, vuelve en v1.83.0)
		),
		'Mantención' => array(
			'Agregados' => 'Agregados',
			'CategoriasAgregados' => 'Categorías de agregados',   // v1.35.0
			'Bodegas' => 'Bodegas',
			// 'CanalDeVenta' => 'Canal de venta',   // v1.75.0: acceso oculto por ahora (ver menuTop)
			'CentroCosto' => 'Centro de costo',
			'Comuna' => 'Comunas',
			'DestinoDeImpresion' => 'Destinos de impresión',
			'FormasDePago' => 'Formas de pago',
			'PagoElectronico' => 'Pago electrónico (máquinas POS)',
			'DocumentosTributarios' => 'Documentos tributarios',
			'Impuestos' => 'Impuestos',
			'Provincias' => 'Provincias',
			'SubFamilias' => 'Subfamilias',
			'Turnos' => 'Turnos',
			'Umedida' => 'Unidades de medida',
			// 'Usuario' => 'Usuarios',   // v1.75.0: oculto por ahora (ver menuTop)
		),
		'Bodega' => array(
			'EntradaBodega' => 'Entrada a bodega',
			'SalidaBodega' => 'Salida de bodega',
			'Inventario' => 'Inventario',
			'TraspasoBodega' => 'Traspasos entre bodegas',   // 05-12-2026 (multisucursal)
		),
		'Consultas' => array(
			'InsumosPorBodega' => 'Stock de insumos',
			'DetalleOperaciones' => 'Detalle de ventas',
			'CierresDeCaja' => 'Cierres de caja',
			'ResumenDeCompras' => 'Resumen de compras',
			'ConsolidadoVentas' => 'Consolidado de ventas',
			'VentasPorProducto' => 'Ventas por producto',
			'PropinasPorGarzon' => 'Propinas por garzón',
			'ResumenAnulaciones' => 'Resumen de anulaciones',
			'AnulacionVentas' => 'Anulación de ventas',
			'FacturacionDocumentos' => 'Facturación (folio 0, reenviar y anular documentos)',   // v1.108.0
			'AuditoriaCaja' => 'Auditoría de caja',
			'AuditoriaTotem' => 'Auditoría del tótem',   // 05-12-2026
			'ListadoDeClientes' => 'Listado de clientes',
			'VentasMensualesTotalizadas' => 'Resumen de ventas mensuales',
			'ResumenVentasProductosMes' => 'Venta de productos mensual',
			'ResumenEntradaBodega' => 'Movimientos: entradas de stock',
			'ResumenSalidaBodega' => 'Movimientos: salidas de stock',
		),
		'Herramientas' => array(
			'Mesas' => 'Mesas',
			'ControlCaja' => 'Control de cajas',
			'AparienciaMesas' => 'Apariencia de mesas',
			'Integraciones' => 'Integraciones (tótem)',   // 04-12-2026
			'MonitorCocina' => 'Monitor de cocina (KDS)',   // 04-12-2026

		),
		'Configuración' => array(
			'Configuraciones' => 'Configuraciones',
		),
	);
}

/** Módulos que con la regla antigua exigían permiso explícito. */
/**
 * v1.80.0: superusuario = rol 1 en la INTRANET (session id_rol_intranet, lo da la API al entrar). Ve Cambiar empresa y
 * Configuraciones > Registros. El id_rol de la sesión es el de la base de la empresa: ahí la gerencia de cada cliente
 * también es 1, por eso no sirve para esto. Una sesión anterior a v1.80.0 no lo tiene: no es superusuario hasta volver a entrar.
 */
function es_superusuario($CI)
{
	return (int)$CI->session->userdata('id_rol_intranet') === 1;
}

/**
 * v1.115.0 (pedido del usuario: "en cuanto a los permisos, ¿no debería tomar siempre el mismo orden que el que viene de la
 * bd?"): el rol con que trabaja la sesión. Con Configuraciones > "Permisos según el rol de la intranet"
 * (configuracion.rol_intranet_web, migración 20261225100000) se usa el rol que manda la intranet, si existe en la tabla rol
 * de esta base (mismos números: 1 GERENCIA, 2 ADMINISTRACION, 3 CAJERO, 4 GARZON). Si está apagada, la intranet no manda
 * rol o manda uno que no está en la tabla rol, se usa el del usuario local, como siempre (usuario.id_rol). Nunca lanza.
 */
function rol_efectivo_web($db, $rolLocal, $rolIntranet)
{
	$rolLocal = (int)$rolLocal;
	$rolIntranet = (int)$rolIntranet;
	if ($rolIntranet <= 0 || $rolIntranet === $rolLocal) return $rolLocal;
	try {
		$c = $db->query("SELECT count(*) AS n FROM information_schema.columns WHERE table_schema = 'public'
			AND table_name = 'configuracion' AND column_name = 'rol_intranet_web'")->row();
		if (!$c || (int)$c->n === 0) return $rolLocal;
		$r = $db->query('SELECT (rol_intranet_web IS TRUE) AS si FROM configuracion LIMIT 1')->row();
		if (!$r || ($r->si !== 't' && $r->si !== true)) return $rolLocal;
		$existe = $db->query('SELECT 1 FROM rol WHERE id_rol = ?', array($rolIntranet))->row();
		return $existe ? $rolIntranet : $rolLocal;
	} catch (Throwable $e) {
		log_message('error', 'rol_efectivo_web: se usa el rol local: ' . $e->getMessage());
		return $rolLocal;
	}
}

function permisos_web_sensibles()
{
	// v1.75.0: canaldeventa (oculto del menú y de Privilegios): fuera del catálogo, solo gerencia entra escribiendo la dirección
	return array('usuario', 'privilegiosusuario', 'configuraciones', 'controlcaja', 'pagoelectronico', 'aparienciamesas', 'integraciones', 'monitorcocina', 'canaldeventa', 'garzones', 'garzon');   // v1.79.2: garzones y garzon ocultos: solo gerencia
}

/** nombre en minúsculas => true, de todos los módulos del catálogo. */
function permisos_web_modulos()
{
	static $mods = null;
	if ($mods === null) {
		$mods = array();
		foreach (permisos_web_catalogo() as $grupo) foreach ($grupo as $m => $nombre) $mods[strtolower($m)] = true;
	}
	return $mods;
}

/** ¿Existe la tabla permiso_web en la base del cliente? */
function permisos_web_tabla($db)
{
	static $hay = array();
	$k = spl_object_hash($db);
	if (!isset($hay[$k])) {
		$r = $db->query("SELECT to_regclass('public.permiso_web') IS NOT NULL AS hay");
		$f = $r ? $r->row() : null;
		$hay[$k] = $f && ($f->hay === 't' || $f->hay === true);
	}
	return $hay[$k];
}

/**
 * Accesos del rol: array('modo' => 'web'|'antiguo', 'accesos' => array(modulo en minúsculas => bool)).
 * Se lee una vez por petición.
 */
function permisos_web_accesos($CI, $idRol)
{
	static $cache = array();
	$idRol = (int)$idRol;
	if (isset($cache[$idRol])) return $cache[$idRol];
	$res = array('modo' => 'antiguo', 'accesos' => array());
	try {
		$CI->load->helper('tenant');
		$db = get_tenant_db($CI);
		if (permisos_web_tabla($db)) {
			$res['modo'] = 'web';
			$r = $db->query('SELECT modulo, autoriza FROM permiso_web WHERE id_rol = ?', array($idRol));
			if ($r) foreach ($r->result() as $f) {
				$res['accesos'][strtolower(trim($f->modulo))] = ($f->autoriza === 't' || $f->autoriza === true);
			}
		} else {
			$r = $db->query("SELECT ps.nombre_vb, COALESCE(pu.autoriza, false) AS autoriza
				FROM psistema ps LEFT JOIN pusuario pu ON pu.id_psistema = ps.id_psistema AND pu.id_rol = ?
				WHERE ps.vigente = true AND ps.nombre_psistema = 'RESTO WEB'", array($idRol));
			if ($r) foreach ($r->result() as $f) {
				$k = strtolower(trim($f->nombre_vb));
				$res['accesos'][$k] = !empty($res['accesos'][$k]) || $f->autoriza === 't' || $f->autoriza === true;
			}
		}
	} catch (Throwable $e) {
		log_message('error', 'permisos_web: no se pudieron leer los privilegios: ' . $e->getMessage());
	}
	return $cache[$idRol] = $res;
}

/** ¿Puede el rol entrar al módulo (nombre del controlador)? */
function permiso_web($CI, $modulo, $idRol = null)
{
	if ($idRol === null) $idRol = (int)$CI->session->userdata('id_rol');
	$idRol = (int)$idRol;
	if ($idRol === 1) return true;
	$k = strtolower(trim((string)$modulo));
	if ($k === 'privilegiosusuario') return false;   // solo gerencia administra los permisos
	$a = permisos_web_accesos($CI, $idRol);
	if ($a['modo'] === 'web') {
		$mods = permisos_web_modulos();
		// Fuera del catálogo (pantallas de apoyo sin menú): se permite, salvo las sensibles
		if (!isset($mods[$k])) return !in_array($k, permisos_web_sensibles(), true);
		return !empty($a['accesos'][$k]);
	}
	if (!array_key_exists($k, $a['accesos'])) return !in_array($k, permisos_web_sensibles(), true);
	return $a['accesos'][$k];
}

/**
 * Nombre del rol del usuario (tabla rol de la base de la empresa), para mostrarlo al pie de la barra lateral.
 * Se lee una vez y queda en la sesión; si cambia la empresa/conexión o el rol se vuelve a leer.
 */
function nombre_rol_web($CI)
{
	$idRol = (int)$CI->session->userdata('id_rol');
	$clave = $CI->session->userdata('nombre_conexion') . '|' . $CI->session->userdata('bd_name') . '|' . $idRol;
	$guardado = $CI->session->userdata('nombre_rol_web');
	if (is_array($guardado) && isset($guardado['clave']) && $guardado['clave'] === $clave) return (string)$guardado['nombre'];
	if ($idRol <= 0) return '';
	try {
		$CI->load->helper('tenant');
		$db = get_tenant_db($CI);
		$r = $db->query('SELECT nombre_rol FROM rol WHERE id_rol = ?', array($idRol));
		if (!$r) return '';
		$f = $r->row();
		$nombre = $f ? trim((string)$f->nombre_rol) : '';
		$CI->session->set_userdata('nombre_rol_web', array('clave' => $clave, 'nombre' => $nombre));
		return $nombre;
	} catch (Throwable $e) {
		log_message('error', 'nombre_rol_web: no se pudo leer el rol: ' . $e->getMessage());
		return '';
	}
}

/**
 * Clave anti-CSRF de la sesión. La página la manda en cada POST (cabecera X-CSRF-Token o campo csrf_web, lo agrega solo
 * el script de menuTop) y hooks/Permisos.php la compara: una página de otro sitio no la conoce, así que no puede hacer
 * acciones en nombre del usuario aunque el navegador mande la cookie de sesión.
 */
function csrf_web_token($CI)
{
	$t = (string)$CI->session->userdata('csrf_web');
	if (strlen($t) !== 64) {
		$t = bin2hex(random_bytes(32));
		$CI->session->set_userdata('csrf_web', $t);
	}
	return $t;
}

/**
 * v1.29.0: una opción de la tabla configuracion (ej. usar_cocina_web) para decidir qué se muestra en el menú.
 * Se lee una vez por petición; si la columna todavía no existe (falta la migración) devuelve null, sin error.
 */
function opcion_config_web($CI, $columna)
{
	static $cache = array();
	if (!array_key_exists($columna, $cache)) {
		$cache[$columna] = null;
		try {
			$CI->load->helper('tenant');
			$r = get_tenant_db($CI)->query('SELECT to_jsonb(c) ->> ? AS v FROM configuracion c LIMIT 1', array((string)$columna));
			$f = $r ? $r->row() : null;
			$cache[$columna] = $f ? $f->v : null;
		} catch (Throwable $e) {
			$cache[$columna] = null;
		}
	}
	return $cache[$columna];
}

/** ¿Está encendida esa casilla de Configuraciones? (true / 't' / 'true') */
function opcion_config_activa($CI, $columna)
{
	return in_array(strtolower((string)opcion_config_web($CI, $columna)), array('t', 'true', '1'), true);
}


/**
 * v1.65.0: módulos que se encienden con una casilla de Configuraciones > Cocina y reservas.
 * controlador en minúsculas => array(columna de configuracion, nombre para el aviso).
 */
function modulos_con_casilla()
{
	return array(
		'integraciones' => array('usar_integraciones_web', 'El tótem'),   // no usar_totem_web: esa es "Tótem: venta y carta" de Integraciones
		'auditoriatotem' => array('usar_integraciones_web', 'El tótem'),
		'monitorcocina' => array('usar_monitor_cocina_web', 'El monitor de cocina'),
	);
}

/**
 * v1.65.0: aviso si el módulo está apagado en Configuraciones; null si se puede usar. Lo usan el menú y hooks/Permisos.php.
 * Sin la columna (falta la migración) no se esconde: queda como antes de la casilla.
 */
function modulo_apagado($CI, $modulo)
{
	$m = modulos_con_casilla();
	$clave = strtolower((string)$modulo);
	if (!isset($m[$clave])) return null;
	if (opcion_config_web($CI, $m[$clave][0]) === null || opcion_config_activa($CI, $m[$clave][0])) return null;
	return $m[$clave][1] . ' está desactivado. Actívalo en Configuraciones > Cocina y reservas.';
}
