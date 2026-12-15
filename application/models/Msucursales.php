<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Configuraciones > Sucursales (multisucursal, 05-12-2026). Las sucursales vienen de la intranet (empresa_sucursal): aquí
 * no se crean ni se borran. Por cada sucursal se elige su bodega de venta, de compra y de merma, su lista de precios y la
 * impresora de la caja (sucursal_config_web, migración 20261205100000; 0 = la de Configuraciones), y a qué sucursal
 * pertenece cada recinto y cada bodega (vacío = de todas / central). También numera las mesas desde 1 en cada sucursal
 * (mesa.numero_web). Con una sola sucursal la pestaña no se muestra y nada de esto se usa.
 */
class Msucursales extends CI_Model
{
	/** Campos de sucursal_config_web que se eligen en la pantalla => qué tabla valida el valor. */
	private $campos = array(
		'id_bodega_venta' => 'bodega',
		'id_bodega_compra' => 'bodega',
		'id_bodega_merma' => 'bodega',
		'id_lprecio' => 'lprecio',
		'id_dimpresion_caja' => 'dimpresion',
	);

	private function conexion()
	{
		$this->load->helper(array('tenant', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		if (es_multisucursal($db) && !puede_ver_todas_sucursales($db)) throw new Exception('Solo gerencia y los administradores de la empresa administran la configuración entre sucursales.', 403);
		$db->db_debug = FALSE;
		return $db;
	}

	private function q($db, $sql, $binds = array())
	{
		$r = $db->query($sql, $binds);
		if ($r === false) {
			$e = $db->error();
			log_message('error', 'Msucursales: ' . (isset($e['message']) ? $e['message'] : '') . ' | ' . preg_replace('/\s+/', ' ', $sql));
			throw new Exception('No se pudo completar la operación en la base de datos', 500);
		}
		return $r;
	}

	/** ¿Está la migración 20261205100000? */
	public function disponible($db = null)
	{
		$db = $db ?: $this->conexion();
		return suc_columna($db, 'sucursal_config_web', 'id_sucursal_intranet') && suc_columna($db, 'bodega', 'id_sucursal_intranet_web')
			&& suc_columna($db, 'recinto', 'id_sucursal_intranet_web');
	}

	/** Todo lo que muestra la pestaña. */
	public function datos()
	{
		$db = $this->conexion();
		$suc = sucursales_base($db);
		$res = array('multisucursal' => count($suc) > 1, 'disponible' => $this->disponible($db), 'sucursales' => array(),
			'bodegas' => array(), 'recintos' => array(), 'listas' => array(), 'destinos' => array(), 'avisos' => array(), 'numeradas' => false);
		if (!$res['disponible']) return $res;

		$bodegas = $this->q($db, 'SELECT id_bodega, nombre_bodega, COALESCE(id_sucursal_intranet_web, 0) AS s FROM bodega ORDER BY nombre_bodega, id_bodega')->result();
		foreach ($bodegas as $b) $res['bodegas'][] = array('id' => (int)$b->id_bodega, 'nombre' => (string)$b->nombre_bodega, 'id_sucursal' => (int)$b->s);
		$mesas = suc_columna($db, 'mesa', 'id_recinto')
			? '(SELECT count(*) FROM mesa m WHERE m.id_recinto = r.id_recinto AND m.vigente IS NOT FALSE)' : '0';
		foreach ($this->q($db, "SELECT r.id_recinto, r.nombre_recinto, (r.vigente IS NOT FALSE) AS vigente, COALESCE(r.id_sucursal_intranet_web, 0) AS s,
				$mesas AS mesas FROM recinto r ORDER BY (r.vigente IS NOT FALSE) DESC, r.nombre_recinto, r.id_recinto")->result() as $r) {
			$res['recintos'][] = array('id' => (int)$r->id_recinto, 'nombre' => (string)$r->nombre_recinto, 'vigente' => $r->vigente === 't' || $r->vigente === true,
				'id_sucursal' => (int)$r->s, 'mesas' => (int)$r->mesas);
		}
		foreach ($this->q($db, 'SELECT id_lprecio, nombre_lprecio FROM lprecio ORDER BY nombre_lprecio, id_lprecio')->result() as $l) {
			$res['listas'][] = array('id' => (int)$l->id_lprecio, 'nombre' => (string)$l->nombre_lprecio);
		}
		foreach ($this->q($db, 'SELECT id_dimpresion, nombre_dimpresion FROM dimpresion ORDER BY nombre_dimpresion, id_dimpresion')->result() as $d) {
			$res['destinos'][] = array('id' => (int)$d->id_dimpresion, 'nombre' => (string)$d->nombre_dimpresion);
		}
		$cajas = array();
		if (suc_columna($db, 'control_caja', 'id_control_caja_web')) {
			$s = control_caja_sucursal_sql($db, 'cc');
			foreach ($this->q($db, "SELECT COALESCE($s, 0) AS s, count(*) AS n FROM control_caja cc
					WHERE cc.vigente IS NOT FALSE AND COALESCE(cc.id_control_caja_web, 0) > 0 GROUP BY 1")->result() as $f) $cajas[(int)$f->s] = (int)$f->n;
		}
		$config = array();
		foreach ($this->q($db, 'SELECT * FROM sucursal_config_web')->result() as $c) $config[(int)$c->id_sucursal_intranet] = $c;
		$cfgGeneral = $this->q($db, 'SELECT * FROM configuracion LIMIT 1')->row();

		foreach ($suc as $id => $nombre) {
			$c = isset($config[$id]) ? $config[$id] : null;
			$fila = array('id' => (int)$id, 'nombre' => $nombre, 'cajas' => isset($cajas[$id]) ? $cajas[$id] : 0,
				'recintos' => 0, 'bodegas' => 0);
			foreach ($this->campos as $campo => $tabla) $fila[$campo] = $c ? (int)$c->$campo : 0;
			foreach ($res['recintos'] as $r) if ($r['vigente'] && $r['id_sucursal'] === (int)$id) $fila['recintos']++;
			foreach ($res['bodegas'] as $b) if ($b['id_sucursal'] === (int)$id) $fila['bodegas']++;
			$res['sucursales'][] = $fila;
		}
		$res['general'] = array(
			'id_bodega_venta' => $cfgGeneral && isset($cfgGeneral->id_bodega_venta) ? (int)$cfgGeneral->id_bodega_venta : 0,
			'id_bodega_compra' => $cfgGeneral && isset($cfgGeneral->id_bodega_compra) ? (int)$cfgGeneral->id_bodega_compra : 0,
			'id_bodega_merma' => $cfgGeneral && isset($cfgGeneral->id_bodega_merma_inventario) ? (int)$cfgGeneral->id_bodega_merma_inventario : 0,
			'id_lprecio' => $cfgGeneral && isset($cfgGeneral->id_lpreciopublico) ? (int)$cfgGeneral->id_lpreciopublico : 0,
		);
		if (suc_columna($db, 'mesa', 'numero_web')) {
			$res['numeradas'] = (bool)$this->q($db, 'SELECT 1 FROM mesa WHERE numero_web IS NOT NULL LIMIT 1')->row();
		}
		$res['impresoras'] = $this->impresoras($db, $suc);
		$res['equivalentes'] = $this->equivalentes($db, $suc, $res['bodegas']);
		$res['usuarios'] = array();   // La sucursal de las cuentas web la determina la intranet.
		$res['avisos'] = $this->avisos($res);
		return $res;
	}

	/**
	 * 05-12-2026 (decisión 3): por cada sucursal, las bodegas de OTRA sucursal que usa la carta (productos y agregados) o
	 * que ya tienen equivalente, con la bodega de esta sucursal que las reemplaza (0 = la de venta de la sucursal).
	 */
	private function equivalentes($db, $suc, $bodegas)
	{
		if (!suc_columna($db, 'bodega_equivalente_web', 'id_bodega_sucursal')) return array();
		$de = array();
		$nombre = array();
		foreach ($bodegas as $b) { $de[$b['id']] = $b['id_sucursal']; $nombre[$b['id']] = $b['nombre']; }
		$usadas = array();
		$fuentes = array('SELECT DISTINCT id_bodega AS b FROM producto WHERE COALESCE(id_bodega, 0) > 0');
		if (suc_columna($db, 'agregado', 'id_bodega')) $fuentes[] = 'SELECT DISTINCT id_bodega FROM agregado WHERE COALESCE(id_bodega, 0) > 0';
		$fuentes[] = 'SELECT DISTINCT id_bodega FROM bodega_equivalente_web';
		foreach ($this->q($db, implode(' UNION ', $fuentes))->result() as $f) $usadas[(int)$f->b] = true;
		$guardado = array();
		foreach ($this->q($db, 'SELECT id_bodega, id_sucursal_intranet, COALESCE(id_bodega_sucursal, 0) AS e FROM bodega_equivalente_web')->result() as $f) {
			$guardado[(int)$f->id_bodega . ':' . (int)$f->id_sucursal_intranet] = (int)$f->e;
		}
		$res = array();
		foreach ($suc as $idS => $nomS) {
			foreach ($bodegas as $b) {
				$idB = $b['id'];
				if (!isset($usadas[$idB]) || $b['id_sucursal'] <= 0 || $b['id_sucursal'] === (int)$idS) continue;
				$k = $idB . ':' . (int)$idS;
				$res[] = array('id_sucursal' => (int)$idS, 'sucursal' => $nomS, 'id_bodega' => $idB, 'bodega' => $b['nombre'],
					'de' => nombre_sucursal_base($db, $b['id_sucursal']) ?: 'otra sucursal', 'id_bodega_sucursal' => isset($guardado[$k]) ? $guardado[$k] : 0);
			}
		}
		return $res;
	}

	/** 05-12-2026 (decisión 4): usuarios vigentes con las sucursales asignadas en DataRestoWeb y si ven todas. */
	private function usuarios($db)
	{
		if (!suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet')) return array();
		$this->load->helper('permisos_web');
		$permiso = permisos_web_tabla($db)
			? " OR EXISTS (SELECT 1 FROM permiso_web pw WHERE pw.id_rol = u.id_rol AND lower(trim(pw.modulo)) = 'todaslassucursales' AND pw.autoriza IS TRUE)" : '';
		$vig = suc_columna($db, 'usuario', 'vigente') ? 'WHERE u.vigente IS NOT FALSE' : '';
		$admin = suc_columna($db, 'usuario', 'esadmin') ? 'u.esadmin IS TRUE OR ' : '';
		$asignadas = array();
		foreach ($this->q($db, 'SELECT id_usuario, id_sucursal_intranet FROM usuario_sucursal_web')->result() as $f) {
			$asignadas[(int)$f->id_usuario][] = (int)$f->id_sucursal_intranet;
		}
		$res = array();
		foreach ($this->q($db, "SELECT u.id_usuario, COALESCE(u.nombre_usuario, '') AS nombre, COALESCE(r.nombre_rol, '') AS rol,
				(u.id_rol = 1 OR {$admin}r.nombre_rol ILIKE '%ADMIN%' OR r.nombre_rol ILIKE '%GERENCIA%'$permiso) AS todas
			FROM usuario u LEFT JOIN rol r ON r.id_rol = u.id_rol $vig ORDER BY u.nombre_usuario, u.id_usuario")->result() as $u) {
			$res[] = array('id' => (int)$u->id_usuario, 'nombre' => (string)$u->nombre . ((string)$u->rol !== '' ? ' (' . $u->rol . ')' : ''),
				'todas' => $u->todas === 't' || $u->todas === true,
				'sucursales' => isset($asignadas[(int)$u->id_usuario]) ? $asignadas[(int)$u->id_usuario] : array());
		}
		return $res;
	}

	/** 05-12-2026 (decisión 4): asigna o quita una sucursal a un usuario. */
	public function guardarUsuarioSucursal($idUsuario, $idSucursal, $asignar, $idUsuarioModifica)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		if (!suc_columna($db, 'usuario_sucursal_web', 'id_sucursal_intranet')) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		$idSucursal = $this->sucursalValida($db, $idSucursal, false);
		$idUsuario = (int)$idUsuario;
		if (!$this->q($db, 'SELECT 1 FROM usuario WHERE id_usuario = ?', array($idUsuario))->row()) throw new Exception('El usuario ya no existe. Recarga la página.', 404);
		if ($asignar) {
			$this->q($db, 'INSERT INTO usuario_sucursal_web (id_usuario, id_sucursal_intranet, id_usuario_modifica, fecha_modificacion) VALUES (?, ?, ?, now())
				ON CONFLICT (id_usuario, id_sucursal_intranet) DO NOTHING', array($idUsuario, $idSucursal, (int)$idUsuarioModifica));
		} else {
			$this->q($db, 'DELETE FROM usuario_sucursal_web WHERE id_usuario = ? AND id_sucursal_intranet = ?', array($idUsuario, $idSucursal));
		}
		log_message('info', "[SUCURSALES] usuario $idUsuario: sucursal $idSucursal " . ($asignar ? 'asignada' : 'quitada') . " por usuario $idUsuarioModifica");
		return $this->datos();
	}

	/**
	 * 05-12-2026 (decisión 3): en la sucursal $idSucursal, lo de la bodega $idBodega (de otra sucursal) sale de
	 * $idBodegaSucursal (de esta sucursal o central). 0 = quitar (la bodega de venta de la sucursal).
	 */
	public function guardarEquivalente($idBodega, $idSucursal, $idBodegaSucursal, $idUsuario)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		if (!suc_columna($db, 'bodega_equivalente_web', 'id_bodega_sucursal')) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		$idSucursal = $this->sucursalValida($db, $idSucursal, false);
		$idBodega = (int)$idBodega;
		$idBodegaSucursal = (int)$idBodegaSucursal;
		$mapa = bodegas_por_sucursal($db);
		if (!isset($mapa[$idBodega])) throw new Exception('La bodega ya no existe. Recarga la página.', 404);
		if ($mapa[$idBodega] === 0 || $mapa[$idBodega] === $idSucursal) throw new Exception('Esa bodega ya es de esta sucursal o central: no necesita equivalente', 400);
		if ($idBodegaSucursal > 0) {
			if (!isset($mapa[$idBodegaSucursal])) throw new Exception('La bodega elegida ya no existe. Recarga la página.', 404);
			if ($mapa[$idBodegaSucursal] > 0 && $mapa[$idBodegaSucursal] !== $idSucursal) throw new Exception('Elige una bodega de esta sucursal o una central', 400);
			$this->q($db, 'INSERT INTO bodega_equivalente_web (id_bodega, id_sucursal_intranet, id_bodega_sucursal, id_usuario, fecha_modificacion) VALUES (?, ?, ?, ?, now())
				ON CONFLICT (id_bodega, id_sucursal_intranet) DO UPDATE SET id_bodega_sucursal = EXCLUDED.id_bodega_sucursal, id_usuario = EXCLUDED.id_usuario, fecha_modificacion = now()',
				array($idBodega, $idSucursal, $idBodegaSucursal, (int)$idUsuario));
		} else {
			$this->q($db, 'DELETE FROM bodega_equivalente_web WHERE id_bodega = ? AND id_sucursal_intranet = ?', array($idBodega, $idSucursal));
		}
		log_message('info', "[SUCURSALES] sucursal $idSucursal: bodega $idBodega sale de $idBodegaSucursal por usuario $idUsuario");
		return $this->datos();
	}

	/**
	 * 05-12-2026 (decisión 1): recintos sin sucursal => la sucursal de sus pedidos del último año (la grabada en el pedido o
	 * la de la caja que lo cobró), si una sucursal tiene al menos 3 pedidos y el 90%. Lo mismo que hizo la migración
	 * 20261205120000, para cuando llega otra sucursal o se agregan recintos.
	 */
	public function asociarRecintosPorUso()
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		$partes = array();
		if (suc_columna($db, 'cotizacion', 'id_sucursal_intranet_web')) $partes[] = 'NULLIF(c.id_sucursal_intranet_web, 0)';
		$caja = sucursal_de_id_caja_sql($db, 'c.id_caja');
		if ($caja !== 'NULL') $partes[] = "NULLIF($caja, 0)";
		$asignados = 0;
		if ($partes) {
			$ids = implode(', ', array_map('intval', array_keys(sucursales_base($db))));
			$r = $this->q($db, "WITH uso AS (
					SELECT m.id_recinto, COALESCE(" . implode(', ', $partes) . ") AS s, count(*) AS n
					FROM cotizacion c JOIN mesa m ON m.id_mesa = c.id_mesa
					WHERE c.id_mesa > 0 AND c.fecha >= current_date - 365
					GROUP BY 1, 2
				), conocido AS (
					SELECT * FROM uso WHERE s IN ($ids)
				), total AS (
					SELECT id_recinto, sum(n) AS n FROM conocido GROUP BY 1
				), mejor AS (
					SELECT DISTINCT ON (id_recinto) id_recinto, s, n FROM conocido ORDER BY id_recinto, n DESC, s
				)
				UPDATE recinto r SET id_sucursal_intranet_web = mejor.s
				FROM mejor JOIN total ON total.id_recinto = mejor.id_recinto
				WHERE r.id_recinto = mejor.id_recinto AND COALESCE(r.id_sucursal_intranet_web, 0) = 0
					AND mejor.n >= 3 AND mejor.n >= 0.9 * total.n
				RETURNING r.id_recinto, mejor.s");
			foreach ($r->result() as $f) {
				$asignados++;
				log_message('info', "[SUCURSALES] recinto {$f->id_recinto} => sucursal {$f->s} (por sus pedidos)");
			}
		}
		return $this->datos() + array('asignados' => $asignados);
	}

	const SALE_EN = array('papel', 'monitor', 'ambos', 'ninguno');

	/**
	 * Impresoras por sucursal: por cada destino y sucursal, lo propio (dimpresion_sucursal_web) y lo del destino (para
	 * mostrarlo como "como el destino"). Vacío = como el destino.
	 */
	private function impresoras($db, $suc)
	{
		if (!suc_columna($db, 'dimpresion_sucursal_web', 'sale_en')) return array();
		$sin = suc_columna($db, 'dimpresion', 'sin_impresion') ? 'COALESCE(d.sin_impresion, false)' : 'false';
		$kds = suc_columna($db, 'dimpresion', 'kds_activo_web') ? 'COALESCE(d.kds_activo_web, false)' : 'false';
		$propio = array();
		foreach ($this->q($db, 'SELECT * FROM dimpresion_sucursal_web')->result() as $p) $propio[(int)$p->id_dimpresion . ':' . (int)$p->id_sucursal_intranet] = $p;
		$res = array();
		foreach ($this->q($db, "SELECT d.id_dimpresion, d.nombre_dimpresion, COALESCE(d.ruta_windows, '') AS ruta, COALESCE(d.ip, '') AS ip,
				COALESCE(d.puerto::text, '') AS puerto, $sin AS sin, $kds AS kds FROM dimpresion d ORDER BY d.nombre_dimpresion, d.id_dimpresion")->result() as $d) {
			$b = function ($v) { return $v === true || $v === 't'; };
			$sinImp = $b($d->sin) || stripos(trim((string)$d->nombre_dimpresion), 'SIN IMPRES') === 0;
			$saleEn = $b($d->kds) ? ($sinImp ? 'monitor' : 'ambos') : ($sinImp ? 'ninguno' : 'papel');
			foreach ($suc as $idS => $nombreS) {
				$p = isset($propio[(int)$d->id_dimpresion . ':' . (int)$idS]) ? $propio[(int)$d->id_dimpresion . ':' . (int)$idS] : null;
				$res[] = array('id_dimpresion' => (int)$d->id_dimpresion, 'destino' => (string)$d->nombre_dimpresion, 'id_sucursal' => (int)$idS,
					'sucursal' => $nombreS, 'base' => array('ruta' => (string)$d->ruta, 'ip' => (string)$d->ip, 'puerto' => (int)$d->puerto, 'sale_en' => $saleEn),
					'ruta' => $p ? (string)$p->ruta_windows : '', 'ip' => $p ? (string)$p->ip : '', 'puerto' => $p ? (int)$p->puerto : 0,
					'sale_en' => $p ? (string)$p->sale_en : '');
			}
		}
		return $res;
	}

	/** Guarda lo propio de un destino en una sucursal; todo vacío = como el destino (se borra la fila). */
	public function guardarImpresora($idDimpresion, $idSucursal, $ruta, $ip, $puerto, $saleEn)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		if (!suc_columna($db, 'dimpresion_sucursal_web', 'sale_en')) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		$idSucursal = $this->sucursalValida($db, $idSucursal, false);
		$idDimpresion = (int)$idDimpresion;
		if (!$this->q($db, 'SELECT 1 FROM dimpresion WHERE id_dimpresion = ?', array($idDimpresion))->row()) throw new Exception('El destino ya no existe. Recarga la página.', 404);
		$ruta = mb_substr(trim((string)$ruta), 0, 250);
		$ip = trim((string)$ip);
		if ($ip !== '' && !filter_var($ip, FILTER_VALIDATE_IP) && !preg_match('/^[A-Za-z0-9.-]{1,60}$/', $ip)) throw new Exception('La IP no es válida', 400);
		$puerto = (int)$puerto;
		if ($puerto < 0 || $puerto > 65535) throw new Exception('El puerto debe ser entre 1 y 65535', 400);
		$saleEn = trim((string)$saleEn);
		if ($saleEn !== '' && !in_array($saleEn, self::SALE_EN, true)) throw new Exception('Elige dónde sale', 400);
		if ($ruta === '' && $ip === '' && $puerto === 0 && $saleEn === '') {
			$this->q($db, 'DELETE FROM dimpresion_sucursal_web WHERE id_dimpresion = ? AND id_sucursal_intranet = ?', array($idDimpresion, $idSucursal));
		} else {
			$this->q($db, 'INSERT INTO dimpresion_sucursal_web (id_dimpresion, id_sucursal_intranet, ruta_windows, ip, puerto, sale_en, fecha_modificacion)
				VALUES (?, ?, ?, ?, ?, ?, now())
				ON CONFLICT (id_dimpresion, id_sucursal_intranet) DO UPDATE SET ruta_windows = EXCLUDED.ruta_windows, ip = EXCLUDED.ip,
					puerto = EXCLUDED.puerto, sale_en = EXCLUDED.sale_en, fecha_modificacion = now()',
				array($idDimpresion, $idSucursal, $ruta !== '' ? $ruta : null, $ip !== '' ? $ip : null, $puerto > 0 ? $puerto : null, $saleEn !== '' ? $saleEn : null));
		}
		log_message('info', "[SUCURSALES] destino $idDimpresion en sucursal $idSucursal: ruta '$ruta' ip '$ip' puerto $puerto sale_en '$saleEn'");
		return $this->datos();
	}

	/** Lo que falta configurar para que cada sucursal trabaje con lo suyo. */
	private function avisos($d)
	{
		$av = array();
		if (!$d['multisucursal']) return $av;
		$sinSuc = array();
		foreach ($d['recintos'] as $r) if ($r['vigente'] && $r['id_sucursal'] === 0 && $r['mesas'] > 0) $sinSuc[] = $r['nombre'];
		if ($sinSuc) $av[] = 'Recintos con mesas sin sucursal (se ven en todas las sucursales): ' . implode(', ', $sinSuc) . '.';
		$conBodegaPropia = false;
		foreach ($d['bodegas'] as $b) if ($b['id_sucursal'] > 0) $conBodegaPropia = true;
		foreach ($d['sucursales'] as $s) {
			if ($conBodegaPropia && $s['id_bodega_venta'] <= 0) {
				$av[] = $s['nombre'] . ': sin bodega de venta. Lo que vende con productos de bodegas de otra sucursal descuenta de esa bodega, como antes.';
			}
			if ($s['cajas'] === 0) $av[] = $s['nombre'] . ': no tiene cajas de DataRestoWeb en la intranet (Herramientas > Control de cajas).';
		}
		return $av;
	}

	/** Valor de un campo de la configuración de una sucursal (0 = el de Configuraciones). */
	public function guardarConfig($idSucursal, $campo, $valor, $idUsuario)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		$idSucursal = $this->sucursalValida($db, $idSucursal, false);
		if (!isset($this->campos[$campo])) throw new Exception('Campo desconocido', 400);
		$valor = (int)$valor;
		if ($valor > 0) {
			$tabla = $this->campos[$campo];
			$pk = 'id_' . $tabla;
			if (!$this->q($db, "SELECT 1 FROM $tabla WHERE $pk = ?", array($valor))->row()) throw new Exception('Lo elegido ya no existe. Recarga la página.', 404);
			if ($tabla === 'bodega') {
				$mapa = bodegas_por_sucursal($db);
				$de = isset($mapa[$valor]) ? $mapa[$valor] : 0;
				if ($de > 0 && $de !== $idSucursal) throw new Exception('Esa bodega es de otra sucursal: elige una de esta sucursal o una central', 400);
			}
		}
		$this->q($db, "INSERT INTO sucursal_config_web (id_sucursal_intranet, $campo, id_usuario, fecha_modificacion) VALUES (?, ?, ?, now())
			ON CONFLICT (id_sucursal_intranet) DO UPDATE SET $campo = EXCLUDED.$campo, id_usuario = EXCLUDED.id_usuario, fecha_modificacion = now()",
			array($idSucursal, $valor > 0 ? $valor : null, (int)$idUsuario));
		log_message('info', "[SUCURSALES] sucursal $idSucursal: $campo = $valor por usuario $idUsuario");
		return $this->datos();
	}

	/** Recinto => sucursal (0 = de todas). Es la misma columna que usa el monitor de cocina. */
	public function asignarRecinto($idRecinto, $idSucursal)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		$idSucursal = $this->sucursalValida($db, $idSucursal, true);
		$this->q($db, 'UPDATE recinto SET id_sucursal_intranet_web = ? WHERE id_recinto = ?', array($idSucursal > 0 ? $idSucursal : null, (int)$idRecinto));
		if ($db->affected_rows() < 1) throw new Exception('El recinto ya no existe. Recarga la página.', 404);
		log_message('info', "[SUCURSALES] recinto $idRecinto => sucursal $idSucursal");
		return $this->datos();
	}

	/**
	 * Bodega => sucursal (0 = central). No se deja si la bodega es la de venta, compra o merma de OTRA sucursal, ni si es
	 * la bodega de una caja de otra sucursal (Control de cajas): quedaría descontando de un local que no es el suyo.
	 */
	public function asignarBodega($idBodega, $idSucursal)
	{
		$db = $this->conexion();
		$this->exigirMulti($db);
		$idSucursal = $this->sucursalValida($db, $idSucursal, true);
		$idBodega = (int)$idBodega;
		if (!$this->q($db, 'SELECT 1 FROM bodega WHERE id_bodega = ?', array($idBodega))->row()) throw new Exception('La bodega ya no existe. Recarga la página.', 404);
		if ($idSucursal > 0) {
			$otra = $this->q($db, 'SELECT id_sucursal_intranet FROM sucursal_config_web WHERE id_sucursal_intranet <> ?
				AND ? IN (COALESCE(id_bodega_venta, 0), COALESCE(id_bodega_compra, 0), COALESCE(id_bodega_merma, 0)) LIMIT 1', array($idSucursal, $idBodega))->row();
			if ($otra) throw new Exception('Esa bodega está elegida en la configuración de ' . (nombre_sucursal_base($db, (int)$otra->id_sucursal_intranet) ?: 'otra sucursal') . '. Cámbiala allá primero.', 409);
			if (suc_columna($db, 'control_caja', 'id_bodega')) {
				$s = control_caja_sucursal_sql($db, 'cc');
				$caja = $this->q($db, "SELECT COALESCE(cc.nombre_caja, 'Caja ' || cc.caja_n) AS n FROM control_caja cc
					WHERE cc.vigente IS NOT FALSE AND cc.id_bodega = ? AND COALESCE($s, 0) > 0 AND COALESCE($s, 0) <> ? LIMIT 1", array($idBodega, $idSucursal))->row();
				if ($caja) throw new Exception('Esa bodega es la de la caja "' . $caja->n . '" de otra sucursal (Herramientas > Control de cajas). Cámbiala allá primero.', 409);
			}
		}
		$this->q($db, 'UPDATE bodega SET id_sucursal_intranet_web = ? WHERE id_bodega = ?', array($idSucursal > 0 ? $idSucursal : null, $idBodega));
		log_message('info', "[SUCURSALES] bodega $idBodega => sucursal $idSucursal");
		return $this->datos();
	}

	/**
	 * Numerar las mesas desde 1 en cada sucursal (mesa.numero_web), por recinto y número de siempre; $quitar = volver al
	 * número de siempre (id_mesa). Para numerar, todo recinto vigente con mesas tiene que tener sucursal: si no, dos mesas
	 * de un local podrían verse con el mismo número.
	 */
	public function numerarMesas($quitar)
	{
		$db = $this->conexion();
		if (!suc_columna($db, 'mesa', 'numero_web')) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		if ($quitar) {
			$this->q($db, 'UPDATE mesa SET numero_web = NULL WHERE numero_web IS NOT NULL');
			log_message('info', '[SUCURSALES] mesas: numeración de siempre');
			return $this->datos();
		}
		$this->exigirMulti($db);
		$sinSuc = $this->q($db, "SELECT string_agg(DISTINCT r.nombre_recinto, ', ') AS n FROM mesa m JOIN recinto r ON r.id_recinto = m.id_recinto
			WHERE m.vigente IS NOT FALSE AND r.vigente IS NOT FALSE AND COALESCE(r.id_sucursal_intranet_web, 0) = 0")->row();
		if ($sinSuc && trim((string)$sinSuc->n) !== '') {
			throw new Exception('Primero elige la sucursal de estos recintos: ' . $sinSuc->n, 409);
		}
		$db->trans_begin();
		try {
			$this->q($db, 'LOCK TABLE mesa IN SHARE ROW EXCLUSIVE MODE');
			$this->q($db, 'UPDATE mesa SET numero_web = NULL WHERE numero_web IS NOT NULL');
			$this->q($db, 'UPDATE mesa m SET numero_web = x.n FROM (
					SELECT m2.id_mesa, row_number() OVER (PARTITION BY r.id_sucursal_intranet_web ORDER BY r.id_recinto, m2.id_mesa) AS n
					FROM mesa m2 JOIN recinto r ON r.id_recinto = m2.id_recinto
					WHERE m2.vigente IS NOT FALSE AND r.vigente IS NOT FALSE AND COALESCE(r.id_sucursal_intranet_web, 0) > 0
				) x WHERE x.id_mesa = m.id_mesa');
			$db->trans_commit();
		} catch (Exception $e) {
			$db->trans_rollback();
			throw $e;
		}
		log_message('info', '[SUCURSALES] mesas numeradas desde 1 en cada sucursal');
		return $this->datos();
	}

	private function exigirMulti($db)
	{
		if (!$this->disponible($db)) throw new Exception('Falta actualizar la base (migración de sucursales). Avísale a Datamaule.', 409);
		if (!es_multisucursal($db)) throw new Exception('Esta empresa tiene una sola sucursal en la intranet', 409);
	}

	private function sucursalValida($db, $idSucursal, $permiteCero)
	{
		$idSucursal = (int)$idSucursal;
		if ($idSucursal === 0 && $permiteCero) return 0;
		if (nombre_sucursal_base($db, $idSucursal) === '') {
			throw new Exception('Esa sucursal no es de esta empresa o ya no está vigente. Actualiza las sucursales desde la intranet (Datos de la Empresa).', 400);
		}
		return $idSucursal;
	}
}
