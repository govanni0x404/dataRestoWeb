<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026 (fase 2 del plan "DataRestoWeb + Tótem + Monitor de cocina"): comandas de DataRestoWeb hacia el monitor
 * de cocina (KDS, appMonitorCocinaKDs) y estados de vuelta.
 *
 * Recolector: lee lo mismo que la pantalla Cocina (Mcocina::pendientes): líneas enviadas a cocina de mesas, delivery y
 * venta directa, vengan de la caja web, la app de garzones, el POS de escritorio o el tótem. Así no hay que enganchar
 * cada lugar que graba pedidos. Una comanda (mesa + hora de envío, o una venta directa) = un pedido en el KDS.
 *   - Va al KDS solo la línea cuyo destino de impresión tiene kds_activo_web (o su segundo destino), con la estación
 *     del destino (kds_estacion_web).
 *   - El vínculo con el KDS es por sucursal (kds_config_web): la de la caja de la venta, o la del recinto de la mesa;
 *     si no hay vínculo para esa sucursal, el de toda la base (sucursal 0). Cada vínculo elige sus canales.
 *   - Cambios: línea anulada → PUT con las vigentes (el KDS marca QUITADO); comanda sin líneas o venta anulada →
 *     cancelled; mesa cobrada → delivered (sale del monitor, como sale de la pantalla Cocina).
 * Cola: kds_comanda_web (accion crear/actualizar/anular/entregar, estado pendiente/enviada/error/cerrada) y
 * kds_linea_web. Despachador con reintentos (15 s a 1 h, hasta 24 h). Lo corre KdsCli cada 3 s y la caja al grabar.
 * Webhook (ApiKds): ítem listo → cocina_listo_web; en preparación → cocina_toma_web; re-llamado → se borra el listo.
 *
 * Nada aquí cambia cómo se graban los pedidos ni las ventas. Sin las migraciones 20261204040000-20261204042000,
 * disponible() = false y no se hace nada.
 */
class Kds_resto
{
	const HORAS = 6;
	const TZ = 'America/Santiago';
	const MAX_HORAS_REINTENTO = 24;
	const PAUSA_TRAS_ERROR = 60;   // s: el envío inmediato de la caja no insiste si el KDS falló hace menos de esto
	const LIMITE_DESPACHO = 40;
	const ESPERA_ENTREGA = 60;   // s: una venta del tótem espera su pedido enlazado (servir o llevar) antes de ir a la cocina
	const SALE_EN = array('papel', 'monitor', 'ambos', 'ninguno');

	/** @var CI_Controller */
	private $CI;
	/** @var Kds_core */
	public $core;
	private $cols = array();

	public function __construct()
	{
		$this->CI =& get_instance();
		$this->CI->load->helper('integracion');
		if (!class_exists('Kds_core', false)) require_once APPPATH . 'libraries/Kds_core.php';
		$this->core = new Kds_core();
	}

	// =====================================================================
	// Disponibilidad y configuración
	// =====================================================================

	/** ¿Corrieron las migraciones de la fase 2 en esta base? */
	public function disponible($db)
	{
		$c = $this->columnas($db, array('kds_config_web', 'kds_comanda_web', 'kds_linea_web', 'kds_webhook_recibido_web', 'dimpresion'));
		return isset($c['kds_config_web']['activo_desde'], $c['kds_comanda_web']['enviada'], $c['kds_linea_web'], $c['kds_webhook_recibido_web'],
			$c['dimpresion']['kds_activo_web']);
	}

	/** Vínculos por sucursal, sin claves. */
	public function configuraciones($db)
	{
		if (!$this->disponible($db)) return array();
		$res = array();
		foreach ($db->query("SELECT id_kds_config, id_sucursal_intranet, activo, url_api, clave_ultimos4, (clave_cifrada IS NOT NULL) AS con_clave,
				local_nombre, local_codigo, canal_mesas, canal_directa, canal_delivery, canal_totem, estaciones::text AS estaciones,
				to_char(vinculado AT TIME ZONE '" . self::TZ . "', 'DD-MM-YYYY HH24:MI') AS vinculado,
				to_char(ultimo_ok AT TIME ZONE '" . self::TZ . "', 'DD-MM-YYYY HH24:MI:SS') AS ultimo_ok, COALESCE(ultimo_error, '') AS ultimo_error,
				to_char(ultimo_error_en AT TIME ZONE '" . self::TZ . "', 'DD-MM-YYYY HH24:MI:SS') AS ultimo_error_en,
				(ultimo_error_en IS NOT NULL AND (ultimo_ok IS NULL OR ultimo_error_en > ultimo_ok)) AS error_vigente
			FROM kds_config_web ORDER BY id_sucursal_intranet")->result() as $r) {
			$est = json_decode((string)$r->estaciones, true);
			$res[] = array('id' => (int)$r->id_kds_config, 'id_sucursal' => (int)$r->id_sucursal_intranet, 'activo' => $this->bool($r->activo),
				'vinculado' => $this->bool($r->con_clave), 'url' => preg_replace('#/api/v1/?$#', '', (string)$r->url_api),
				'clave' => $this->bool($r->con_clave) ? 'kds_…' . $r->clave_ultimos4 : '', 'local' => (string)$r->local_nombre,
				'local_codigo' => (string)$r->local_codigo,
				'canales' => array('mesas' => $this->bool($r->canal_mesas), 'directa' => $this->bool($r->canal_directa),
					'delivery' => $this->bool($r->canal_delivery), 'totem' => $this->bool($r->canal_totem)),
				'estaciones' => is_array($est) ? $est : array(), 'vinculado_en' => (string)$r->vinculado,
				'ultimo_ok' => (string)$r->ultimo_ok, 'ultimo_error' => (string)$r->ultimo_error, 'ultimo_error_en' => (string)$r->ultimo_error_en,
				'error_vigente' => $this->bool($r->error_vigente));
		}
		return $res;
	}

	/**
	 * Canjea el código del admin del KDS para una sucursal (0 = toda la base). Guarda clave y secreto cifrados.
	 * $urlBase: dirección pública de DataRestoWeb (base_url()), a la que el KDS manda los estados.
	 */
	public function vincular($db, $srv, $bd, $idSucursal, $urlKds, $codigo, $urlBase, $etiqueta, $idUsuario)
	{
		$this->exigir($db);
		if (integracion_secreto() === null || integracion_cifrador() === null) {
			throw new Exception('Falta configurar RESTO_INTEGRACION_SECRET y RESTO_INTEGRACION_KEY en el servidor. Avísale a Datamaule.', 503);
		}
		$urlKds = trim((string)$urlKds);
		if (!preg_match('#^https?://[^\s/]+#i', $urlKds)) throw new Exception('Escribe la dirección del monitor de cocina (por ejemplo, https://kds.datamaule.cl)', 400);
		if (!preg_match('/^[A-Za-z0-9]{3}[\s\-]?[A-Za-z0-9]{3}$/', trim((string)$codigo))) throw new Exception('El código tiene 6 caracteres', 400);
		$q = $db->query("INSERT INTO kds_config_web (id_sucursal_intranet) VALUES (?) ON CONFLICT (id_sucursal_intranet)
			DO UPDATE SET id_sucursal_intranet = EXCLUDED.id_sucursal_intranet RETURNING id_kds_config", array((int)$idSucursal));
		$fila = $q ? $q->row() : null;
		if (!$fila) throw new Exception('No se pudo preparar el vínculo', 500);
		$id = (int)$fila->id_kds_config;
		$webhook = rtrim($urlBase, '/') . '/index.php/ApiKds/webhook/' . $id . '/' . integracion_localizador($srv, $bd, 'kds|' . $id);
		try {
			$j = $this->core->vincular($urlKds, $codigo, $webhook, $etiqueta);
		} catch (RuntimeException $e) {
			throw new Exception($e->getMessage(), 422);
		}
		if (empty($j['api_key']) || empty($j['webhook_secret']) || empty($j['api_base'])) throw new Exception('El KDS respondió sin clave', 502);
		$est = array();
		foreach (isset($j['stations']) && is_array($j['stations']) ? $j['stations'] : array() as $s) {
			if (isset($s['code'])) $est[] = array('code' => mb_substr((string)$s['code'], 0, 10), 'name' => mb_substr((string)($s['name'] ?? $s['code']), 0, 60));
		}
		$db->query("UPDATE kds_config_web SET url_api = ?, clave_cifrada = ?, clave_ultimos4 = ?, secreto_webhook_cifrado = ?, local_nombre = ?,
				local_codigo = ?, estaciones = ?::jsonb, activo = true, vinculado = now(), activo_desde = now(), vinculado_por = ?,
				ultimo_error = NULL, ultimo_error_en = NULL
			WHERE id_kds_config = ?",
			array(mb_substr((string)$j['api_base'], 0, 200), integracion_cifrar($j['api_key']), substr((string)$j['api_key'], -4),
				integracion_cifrar($j['webhook_secret']), mb_substr((string)($j['location']['name'] ?? ''), 0, 80),
				mb_substr((string)($j['location']['code'] ?? ''), 0, 40), json_encode($est, JSON_UNESCAPED_UNICODE), (int)$idUsuario, $id));
		$this->recordarBase($srv, $bd, true);
		return array('id' => $id, 'local' => (string)($j['location']['name'] ?? ''), 'estaciones' => $est);
	}

	/** Vuelve a leer las estaciones del KDS (GET /context). */
	public function actualizarEstaciones($db, $idSucursal)
	{
		$c = $this->configPorSucursal($db, $idSucursal, true);
		if (!$c) throw new Exception('Esa sucursal no está vinculada al monitor de cocina', 404);
		$r = $this->core->contexto($c['url_api'], $c['clave']);
		if (!$r['ok']) throw new Exception('El monitor de cocina no respondió: ' . $r['error'], 502);
		$est = array();
		foreach (isset($r['json']['stations']) && is_array($r['json']['stations']) ? $r['json']['stations'] : array() as $s) {
			if (isset($s['code'])) $est[] = array('code' => mb_substr((string)$s['code'], 0, 10), 'name' => mb_substr((string)($s['name'] ?? $s['code']), 0, 60));
		}
		$db->query('UPDATE kds_config_web SET estaciones = ?::jsonb, ultimo_ok = now() WHERE id_kds_config = ?', array(json_encode($est, JSON_UNESCAPED_UNICODE), $c['id']));
		return $est;
	}

	/** Activa o pausa un vínculo y elige sus canales. Al activar, solo van comandas desde ese momento. */
	public function guardar($db, $srv, $bd, $idSucursal, $activo, array $canales)
	{
		$this->exigir($db);
		$c = $this->configPorSucursal($db, $idSucursal, false);
		if (!$c) throw new Exception('Esa sucursal no está vinculada al monitor de cocina', 404);
		$antes = $c['activo'];
		$db->query('UPDATE kds_config_web SET activo = ?, canal_mesas = ?, canal_directa = ?, canal_delivery = ?, canal_totem = ?'
			. ($activo && !$antes ? ', activo_desde = now()' : '') . ' WHERE id_kds_config = ?',
			array((bool)$activo, !empty($canales['mesas']), !empty($canales['directa']), !empty($canales['delivery']), !empty($canales['totem']), $c['id']));
		$this->recordarBase($srv, $bd, $this->hayActivos($db));
		return true;
	}

	/** Quita el vínculo (borra la clave y el secreto). El KDS deja de recibir de esta sucursal. */
	public function desvincular($db, $srv, $bd, $idSucursal)
	{
		$this->exigir($db);
		$db->query("UPDATE kds_config_web SET activo = false, clave_cifrada = NULL, secreto_webhook_cifrado = NULL, clave_ultimos4 = ''
			WHERE id_sucursal_intranet = ?", array((int)$idSucursal));
		$this->recordarBase($srv, $bd, $this->hayActivos($db));
		return $db->affected_rows();
	}

	/** Destinos de impresión con su "Sale en" (papel, monitor, ambos o ninguno) y su estación. */
	public function destinos($db)
	{
		if (!$this->disponible($db)) return array();
		$c = $this->columnas($db, array('dimpresion'));
		$sin = isset($c['dimpresion']['sin_impresion']) ? 'COALESCE(sin_impresion, false)' : 'false';
		$res = array();
		foreach ($db->query("SELECT id_dimpresion, nombre_dimpresion, ($sin) AS sin_impresion, COALESCE(kds_activo_web, false) AS kds,
				COALESCE(kds_estacion_web, '') AS estacion FROM dimpresion ORDER BY nombre_dimpresion")->result() as $r) {
			$kds = $this->bool($r->kds);
			$sinImp = $this->bool($r->sin_impresion) || stripos(trim((string)$r->nombre_dimpresion), 'SIN IMPRES') === 0;
			$res[] = array('id' => (int)$r->id_dimpresion, 'nombre' => (string)$r->nombre_dimpresion, 'estacion' => (string)$r->estacion,
				'sale_en' => $kds ? ($sinImp ? 'monitor' : 'ambos') : ($sinImp ? 'ninguno' : 'papel'),
				'sin_impresion_columna' => isset($c['dimpresion']['sin_impresion']));
		}
		return $res;
	}

	/**
	 * "Sale en" de un destino. Monitor = kds_activo_web + sin_impresion (nadie la imprime); ambos = kds_activo_web y
	 * sin_impresion apagada; papel = como siempre; ninguno = sin_impresion sin monitor (lo que antes era "sin impresión").
	 */
	public function guardarDestino($db, $idDestino, $saleEn, $estacion)
	{
		$this->exigir($db);
		if (!in_array($saleEn, self::SALE_EN, true)) throw new Exception('Elige dónde sale el destino', 400);
		$estacion = strtoupper(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$estacion));
		$c = $this->columnas($db, array('dimpresion'));
		$kds = in_array($saleEn, array('monitor', 'ambos'), true);
		$sinImp = in_array($saleEn, array('monitor', 'ninguno'), true);
		if ($sinImp && !isset($c['dimpresion']['sin_impresion'])) throw new Exception('Esta base no tiene la casilla "sin impresión" en los destinos', 409);
		$set = 'kds_activo_web = ?, kds_estacion_web = ?' . (isset($c['dimpresion']['sin_impresion']) ? ', sin_impresion = ?' : '');
		$b = array($kds, $estacion === '' ? null : mb_substr($estacion, 0, 10));
		if (isset($c['dimpresion']['sin_impresion'])) $b[] = $sinImp;
		$b[] = (int)$idDestino;
		$db->query("UPDATE dimpresion SET $set WHERE id_dimpresion = ?", $b);
		if (!$db->affected_rows()) throw new Exception('El destino no existe', 404);
		return true;
	}

	/** Recintos con su sucursal (para saber a qué monitor van las mesas). */
	public function recintos($db)
	{
		$c = $this->columnas($db, array('recinto'));
		if (!isset($c['recinto']['id_sucursal_intranet_web'])) return array();
		$res = array();
		foreach ($db->query('SELECT id_recinto, nombre_recinto, COALESCE(id_sucursal_intranet_web, 0) AS id_sucursal FROM recinto ORDER BY nombre_recinto')->result() as $r) {
			$res[] = array('id' => (int)$r->id_recinto, 'nombre' => (string)$r->nombre_recinto, 'id_sucursal' => (int)$r->id_sucursal);
		}
		return $res;
	}

	public function guardarRecinto($db, $idRecinto, $idSucursal)
	{
		$this->exigir($db);
		$db->query('UPDATE recinto SET id_sucursal_intranet_web = ? WHERE id_recinto = ?', array((int)$idSucursal > 0 ? (int)$idSucursal : null, (int)$idRecinto));
		return $db->affected_rows();
	}

	/**
	 * 05-12-2026: pedidos pendientes en el monitor de cocina, para la Caja (pestaña "Cocina" de la venta directa y botón
	 * "Cocina" de Mesas). Solo los del vínculo que usa la sucursal de la caja (misma regla que recolectar) y solo si ese
	 * vínculo está activo con el canal: si no, activo = false y la Caja no muestra nada.
	 * Pendiente = por enviar, enviado o con error; ni entregado ni anulado (en el KDS o en la Caja), de las últimas HORAS.
	 * estado: error | enviando | recibido | programado | preparando | listo. El de cada producto viene de los avisos del KDS
	 * (cocina_toma_web / cocina_listo_web): si todos están listos, el pedido está listo aunque el KDS no lo haya cerrado.
	 * @return array directa y mesas: {activo, pedidos, listos}
	 */
	public function pedidosCaja($db, $idSucursal)
	{
		$res = array();
		foreach (array('directa', 'mesas') as $tipo) $res[$tipo] = array('activo' => false, 'pedidos' => array(), 'listos' => 0);
		if (!$this->disponible($db)) return $res;
		$configs = $this->configsActivas($db);
		$suc = max(0, (int)$idSucursal);
		$cfg = isset($configs[$suc]) ? $configs[$suc] : (isset($configs[0]) ? $configs[0] : null);
		if (!$cfg && $suc === 0 && !isset($configs[0])) {
			$unica = $this->sucursalUnica($db);
			if ($unica > 0 && isset($configs[$unica])) $cfg = $configs[$unica];
		}
		if (!$cfg) return $res;
		$canales = array('directa' => array(), 'mesas' => array());
		if ($cfg['canales']['directa']) $canales['directa'][] = 'pos';
		if ($cfg['canales']['totem']) $canales['directa'][] = 'totem';
		if ($cfg['canales']['mesas']) $canales['mesas'][] = 'table';
		$todos = array_merge($canales['directa'], $canales['mesas']);
		foreach ($canales as $tipo => $lista) $res[$tipo]['activo'] = !empty($lista);
		if (!$todos) return $res;

		// 05-12-2026: para servir o para llevar (pedido del tótem enlazado a la venta); la venta directa de la caja no lo tiene
		$tp = $this->columnas($db, array('totem_pedido_web'));
		$entrega = isset($tp['totem_pedido_web']['cuerpo'], $tp['totem_pedido_web']['id_venta'])
			? "(SELECT COALESCE(tp.cuerpo->>'entrega', '') FROM totem_pedido_web tp WHERE k.origen = 'v' AND tp.id_venta = k.grupo ORDER BY tp.creado DESC LIMIT 1)" : "''";
		$filas = $db->query("SELECT k.id_kds_comanda, k.origen, k.grupo, k.canal, k.estado, k.enviada, COALESCE(k.kds_estado, '') AS kds_estado,
				COALESCE(k.ultimo_error, '') AS error, k.cuerpo::text AS cuerpo, COALESCE(c.id_mesa, 0) AS id_mesa, COALESCE($entrega, '') AS entrega,
				to_char(k.creado AT TIME ZONE '" . self::TZ . "', 'HH24:MI') AS hora, GREATEST(0, EXTRACT(EPOCH FROM (now() - k.creado)))::bigint AS segundos
			FROM kds_comanda_web k
			LEFT JOIN cotizacion c ON k.origen = 'c' AND c.id_cotizacion = k.grupo
			WHERE k.id_sucursal_intranet = ? AND k.estado <> 'cerrada' AND k.accion IN ('crear', 'actualizar')
				AND COALESCE(k.kds_estado, '') NOT IN ('delivered', 'cancelled')
				AND k.creado > now() - interval '" . (int)self::HORAS . " hours'
				AND k.canal IN ('" . implode("', '", $todos) . "')
			ORDER BY k.id_kds_comanda
			LIMIT 120", array((int)$cfg['id_sucursal']))->result();
		if (!$filas) return $res;

		// Estado de cada producto (avisos del KDS o pantalla Cocina): origen:id_detalle => listo | preparando
		$lineas = array();
		$cocina = $this->columnas($db, array('cocina_listo_web', 'cocina_toma_web'));
		if ($cocina) {
			$ids = array();
			foreach ($filas as $f) $ids[] = (int)$f->id_kds_comanda;
			$listo = isset($cocina['cocina_listo_web']) ? '(cl.id_detalle IS NOT NULL)' : 'false';
			$toma = isset($cocina['cocina_toma_web']) ? '(ct.id_detalle IS NOT NULL)' : 'false';
			$sql = "SELECT l.origen, l.id_detalle, $listo AS listo, $toma AS toma FROM kds_linea_web l"
				. (isset($cocina['cocina_listo_web']) ? ' LEFT JOIN cocina_listo_web cl ON cl.origen = l.origen AND cl.id_detalle = l.id_detalle' : '')
				. (isset($cocina['cocina_toma_web']) ? ' LEFT JOIN cocina_toma_web ct ON ct.origen = l.origen AND ct.id_detalle = l.id_detalle' : '')
				. ' WHERE l.id_kds_comanda IN (' . implode(',', $ids) . ')';
			foreach ($db->query($sql)->result() as $l) {
				$lineas[$l->origen . ':' . (int)$l->id_detalle] = $this->bool($l->listo) ? 'listo' : ($this->bool($l->toma) ? 'preparando' : '');
			}
		}

		$orden = array('listo' => 0, 'error' => 1, 'preparando' => 2, 'recibido' => 3, 'programado' => 4, 'enviando' => 5);
		foreach ($filas as $f) {
			$tipo = $f->canal === 'table' ? 'mesas' : 'directa';
			if (!in_array($f->canal, $canales[$tipo], true)) continue;
			$cuerpo = json_decode((string)$f->cuerpo, true);
			$items = array();
			$nListos = $nTrabajo = 0;
			foreach (isset($cuerpo['items']) && is_array($cuerpo['items']) ? $cuerpo['items'] : array() as $it) {
				$est = '';
				if (preg_match('/^([cv]):(\d+)/', (string)($it['line_id'] ?? ''), $m) && isset($lineas[$m[1] . ':' . $m[2]])) $est = $lineas[$m[1] . ':' . $m[2]];
				if ($est === 'listo') $nListos++;
				if ($est !== '') $nTrabajo++;
				$extra = array();
				foreach (isset($it['modifiers']) && is_array($it['modifiers']) ? $it['modifiers'] : array() as $mo) {
					if (isset($mo['name']) && trim((string)$mo['name']) !== '') $extra[] = trim((string)$mo['name']);
				}
				$items[] = array('nombre' => (string)($it['name'] ?? ''), 'cantidad' => (float)($it['quantity'] ?? 0), 'extra' => implode(', ', $extra),
					'nota' => (string)($it['notes'] ?? ''), 'estado' => $est);
			}
			if ($f->estado === 'error') {
				$estado = 'error';
			} elseif (!$this->bool($f->enviada)) {
				$estado = 'enviando';
			} else {
				$map = array('scheduled' => 'programado', 'preparing' => 'preparando', 'ready' => 'listo');
				$estado = isset($map[$f->kds_estado]) ? $map[$f->kds_estado] : 'recibido';
				if ($items && $nListos === count($items)) $estado = 'listo';
				elseif (in_array($estado, array('recibido', 'programado'), true) && $nTrabajo > 0) $estado = 'preparando';
			}
			if ($estado === 'listo') {
				foreach ($items as $i => $it) $items[$i]['estado'] = 'listo';
				$res[$tipo]['listos']++;
			}
			$res[$tipo]['pedidos'][] = array('id' => (int)$f->id_kds_comanda, 'numero' => (string)($cuerpo['display_number'] ?? ''),
				'id_mesa' => (int)$f->id_mesa, 'canal' => (string)$f->canal, 'hora' => (string)$f->hora, 'segundos' => (int)$f->segundos,
				'estado' => $estado, 'error' => $estado === 'error' ? mb_substr((string)$f->error, 0, 200) : '', 'items' => $items,
				'entrega' => in_array((string)$f->entrega, array('servir', 'llevar'), true) ? (string)$f->entrega : '');
		}
		// Primero lo que hay que entregar (listos), después los con error y el resto por orden de llegada
		foreach ($res as $tipo => $r) {
			usort($res[$tipo]['pedidos'], function ($a, $b) use ($orden) {
				return ($orden[$a['estado']] <=> $orden[$b['estado']]) ?: ($a['id'] <=> $b['id']);
			});
		}
		return $res;
	}

	/** Últimas comandas enviadas o por enviar (bitácora de la pantalla). */
	public function bitacora($db, $limite = 60)
	{
		if (!$this->disponible($db)) return array();
		$res = array();
		foreach ($db->query("SELECT id_kds_comanda, external_id, id_sucursal_intranet, canal, accion, estado, intentos, COALESCE(ultimo_error, '') AS error,
				COALESCE(kds_estado, '') AS kds_estado, cuerpo->>'display_number' AS numero, jsonb_array_length(COALESCE(cuerpo->'items', '[]'::jsonb)) AS items,
				to_char(creado AT TIME ZONE '" . self::TZ . "', 'DD-MM HH24:MI:SS') AS creado,
				to_char(actualizado AT TIME ZONE '" . self::TZ . "', 'DD-MM HH24:MI:SS') AS actualizado
			FROM kds_comanda_web ORDER BY id_kds_comanda DESC LIMIT " . (int)$limite)->result() as $r) {
			$res[] = array('id' => (int)$r->id_kds_comanda, 'external_id' => (string)$r->external_id, 'id_sucursal' => (int)$r->id_sucursal_intranet,
				'canal' => (string)$r->canal, 'accion' => (string)$r->accion, 'estado' => (string)$r->estado, 'intentos' => (int)$r->intentos,
				'error' => (string)$r->error, 'kds_estado' => (string)$r->kds_estado, 'numero' => (string)$r->numero, 'items' => (int)$r->items,
				'creado' => (string)$r->creado, 'actualizado' => (string)$r->actualizado);
		}
		return $res;
	}

	/** "Reintentar" de la bitácora: una comanda en error vuelve a la cola. */
	public function reintentar($db, $idComanda)
	{
		$this->exigir($db);
		$db->query("UPDATE kds_comanda_web SET estado = 'pendiente', intentos = 0, proximo_intento = now(), actualizado = now()
			WHERE id_kds_comanda = ? AND estado = 'error'", array((int)$idComanda));
		return $db->affected_rows();
	}

	// =====================================================================
	// Recolector y despachador
	// =====================================================================

	/**
	 * Recolecta y envía. $rapido = true desde la caja (tiempo límite corto y sin insistir si el KDS falló hace poco).
	 * @return array recolectadas (cambios en la cola), enviadas, errores
	 */
	public function trabajar($db, $rapido = false)
	{
		if (!$this->disponible($db)) return array('recolectadas' => 0, 'enviadas' => 0, 'errores' => 0);
		$lock = $db->query("SELECT pg_try_advisory_lock(hashtext('kds_resto_trabajar')) AS ok")->row();
		if (!$lock || !$this->bool($lock->ok)) return array('recolectadas' => 0, 'enviadas' => 0, 'errores' => 0, 'ocupado' => true);
		try {
			$n = $this->recolectar($db);
			$r = $this->despachar($db, $rapido);
			return array('recolectadas' => $n) + $r;
		} finally {
			$db->query("SELECT pg_advisory_unlock(hashtext('kds_resto_trabajar'))");
		}
	}

	/** Pasa a la cola los cambios desde la última vez. Devuelve cuántas comandas cambiaron. */
	public function recolectar($db)
	{
		$configs = $this->configsActivas($db);
		if (!$configs) return 0;
		$desde = null;
		foreach ($configs as $c) if ($desde === null || $c['activo_desde'] < $desde) $desde = $c['activo_desde'];
		$desde = max($desde, time() - self::HORAS * 3600);
		$destinos = $this->mapaDestinos($db);
		$porSucursal = $this->destinosPorSucursal($db);   // 05-12-2026 (multisucursal): "Sale en" propio de una sucursal
		// 04-12-2026: venta o mesa sin sucursal (caja que no está en Control de cajas, recinto sin sucursal) y sin vínculo de
		// "Toda la empresa": si la empresa tiene UNA sola sucursal, va al vínculo de esa sucursal
		$unica = isset($configs[0]) ? 0 : $this->sucursalUnica($db);

		// 1) Lo que la cocina debe ver ahora, agrupado en comandas
		$actuales = array();
		$todas = $this->lineas($db, $desde);
		// 05-12-2026 (combos y tamaños): los agregados (VARIOS) de un producto que salen en el mismo destino que el producto
		// van como modificadores del producto («Proteínas: Pollo»), no como platos aparte. Con destino propio siguen aparte,
		// con «Para: <producto>».
		$porFila = array();
		foreach ($todas as $l) $porFila[$l->origen . ':' . (int)$l->id] = $l;
		$hijos = array();    // fila del producto => [modificadores]
		$plegados = array(); // filas que van dentro de su producto
		foreach ($todas as $l) {
			$padre = isset($l->padre_ag) ? (int)$l->padre_ag : 0;
			$kp = $l->origen . ':' . $padre;
			if ($padre <= 0 || !isset($porFila[$kp])) continue;
			$p = $porFila[$kp];
			if ((int)$l->grupo === (int)$p->grupo && (int)$l->envio === (int)$p->envio
				&& (int)$l->id_sucursal === (int)$p->id_sucursal && (int)$l->destino === (int)$p->destino
				&& (int)$l->destino2 === (int)$p->destino2) {
				$nom = trim((string)$l->nombre);
				$nota = trim((string)$l->nota);
				$hijos[$kp][] = array('name' => mb_substr((trim((string)$l->cat_ag) !== '' ? trim((string)$l->cat_ag) . ': ' : '') . $nom
					. ($nota !== '' ? ' (' . $nota . ')' : ''), 0, 120), 'kind' => 'add');
				$plegados[$l->origen . ':' . (int)$l->id] = true;
			} else {
				$l->para = trim((string)$p->nombre);
			}
		}
		foreach ($todas as $l) {
			$cfg = isset($configs[(int)$l->id_sucursal]) ? $configs[(int)$l->id_sucursal] : (isset($configs[0]) ? $configs[0] : null);
			if (!$cfg && (int)$l->id_sucursal === 0 && $unica > 0 && isset($configs[$unica])) $cfg = $configs[$unica];
			if (!$cfg) continue;
			$canal = $this->canal($l);
			if (!$cfg['canales'][$this->canalConfig($canal)]) continue;
			// 05-12-2026: venta del tótem recién grabada y todavía sin su pedido enlazado (se enlaza apenas termina de registrarse):
			// se espera hasta un minuto para mandarle a la cocina si es para servir o para llevar. Después va igual, como antes.
			if ($canal === 'totem' && $l->entrega === null && (int)$l->envio > time() - self::ESPERA_ENTREGA) continue;
			$fila = $l->origen . ':' . (int)$l->id;
			$items = isset($plegados[$fila]) ? array() : $this->itemsDeLinea($l, $destinos, $porSucursal, isset($hijos[$fila]) ? $hijos[$fila] : array());
			$clave = $l->origen === 'c' ? 'c:' . (int)$l->grupo . ':' . (int)$l->envio : 'v:' . (int)$l->grupo;
			if (!$items) {
				// El agregado plegado igual queda anotado en la comanda de su producto (estados y anulaciones)
				if (isset($plegados[$fila]) && isset($actuales[$clave])) $actuales[$clave]['lineas'][] = array($l->origen, (int)$l->id);
				continue;
			}
			if (!isset($actuales[$clave])) {
				$actuales[$clave] = array('clave' => $clave, 'origen' => $l->origen, 'grupo' => (int)$l->grupo, 'canal' => $canal,
					'id_sucursal' => (int)$cfg['id_sucursal'], 'primera' => $l, 'items' => array(), 'lineas' => array());
			}
			$actuales[$clave]['items'] = array_merge($actuales[$clave]['items'], $items);
			$actuales[$clave]['lineas'][] = array($l->origen, (int)$l->id);
		}

		// 2) Lo que ya está en la cola o en el KDS (comandas abiertas de las últimas horas)
		$abiertas = array();
		foreach ($db->query("SELECT id_kds_comanda, clave, external_id, origen, grupo, accion, estado, huella, enviada, EXTRACT(EPOCH FROM creado)::bigint AS creado
			FROM kds_comanda_web WHERE estado <> 'cerrada'")->result() as $k) {
			$abiertas[$k->clave] = $k;
		}

		$cambios = 0;
		foreach ($actuales as $clave => $a) {
			$cuerpo = $this->cuerpo($a);
			$datosHuella = array($cuerpo['display_number'], $cuerpo['items'], $cuerpo['notes'] ?? '', $cuerpo['customer_name'] ?? '');
			if ($a['canal'] === 'totem' && $cuerpo['fulfillment'] === 'dine_in') $datosHuella[] = $cuerpo['fulfillment'];
			$huella = sha1(json_encode($datosHuella, JSON_UNESCAPED_UNICODE));
			$k = isset($abiertas[$clave]) ? $abiertas[$clave] : null;
			if (!$k) {
				$existe = $db->query('SELECT id_kds_comanda, estado FROM kds_comanda_web WHERE clave = ?', array($clave))->row();
				if ($existe) continue;   // cerrada antes (entregada, anulada o vieja): no se reabre
				$id = $db->query("INSERT INTO kds_comanda_web (clave, external_id, id_sucursal_intranet, origen, grupo, canal, accion, cuerpo, huella)
					VALUES (?, ?, ?, ?, ?, ?, 'crear', ?::jsonb, ?) ON CONFLICT (clave) DO NOTHING RETURNING id_kds_comanda",
					array($clave, $cuerpo['external_id'], $a['id_sucursal'], $a['origen'], $a['grupo'], $a['canal'], json_encode($cuerpo, JSON_UNESCAPED_UNICODE), $huella))->row();
				if (!$id) continue;
				$this->anotarLineas($db, (int)$id->id_kds_comanda, $a['lineas']);
				$cambios++;
				continue;
			}
			unset($abiertas[$clave]);
			$this->anotarLineas($db, (int)$k->id_kds_comanda, $a['lineas']);
			if ($k->huella === $huella && !in_array($k->accion, array('anular', 'entregar'), true)) continue;
			// Cambió (líneas agregadas o anuladas): si aún no llegó al KDS se sigue creando; si llegó, se reemplaza
			$accion = $this->bool($k->enviada) ? 'actualizar' : 'crear';
			$db->query("UPDATE kds_comanda_web SET cuerpo = ?::jsonb, huella = ?, accion = ?, estado = 'pendiente', intentos = 0, proximo_intento = now(),
					ultimo_error = NULL, actualizado = now() WHERE id_kds_comanda = ?",
				array(json_encode($cuerpo, JSON_UNESCAPED_UNICODE), $huella, $accion, (int)$k->id_kds_comanda));
			$cambios++;
		}

		// 3) Las abiertas que ya no están: anuladas, mesa cobrada o fuera de la ventana de horas
		foreach ($abiertas as $k) {
			if (in_array($k->accion, array('anular', 'entregar'), true)) continue;   // ya en camino
			if ((int)$k->creado < time() - self::HORAS * 3600 || !$this->bool($k->enviada)) {
				$db->query("UPDATE kds_comanda_web SET estado = 'cerrada', actualizado = now() WHERE id_kds_comanda = ?", array((int)$k->id_kds_comanda));
				continue;
			}
			$accion = $this->motivoSalida($db, $k);
			$db->query("UPDATE kds_comanda_web SET accion = ?, estado = 'pendiente', intentos = 0, proximo_intento = now(), ultimo_error = NULL, actualizado = now()
				WHERE id_kds_comanda = ?", array($accion, (int)$k->id_kds_comanda));
			$cambios++;
		}
		return $cambios;
	}

	/** Envía lo pendiente de la cola. */
	public function despachar($db, $rapido = false)
	{
		$configs = $this->configsActivas($db, true);
		$res = array('enviadas' => 0, 'errores' => 0);
		if (!$configs) return $res;
		$timeout = $rapido ? Kds_core::TIMEOUT_RAPIDO : Kds_core::TIMEOUT_NORMAL;
		$pausadas = array();
		$filas = $db->query("SELECT id_kds_comanda, external_id, id_sucursal_intranet, accion, cuerpo::text AS cuerpo, huella, intentos, enviada,
				EXTRACT(EPOCH FROM creado)::bigint AS creado
			FROM kds_comanda_web WHERE estado = 'pendiente' AND proximo_intento <= now() ORDER BY id_kds_comanda LIMIT " . (int)self::LIMITE_DESPACHO)->result();
		foreach ($filas as $k) {
			$suc = (int)$k->id_sucursal_intranet;
			$cfg = isset($configs[$suc]) ? $configs[$suc] : (isset($configs[0]) ? $configs[0] : null);
			if (!$cfg || isset($pausadas[$cfg['id']])) continue;
			if ($rapido && $cfg['error_reciente']) continue;
			$cuerpo = json_decode((string)$k->cuerpo, true);
			$r = $this->enviarUna($db, $cfg, $k, is_array($cuerpo) ? $cuerpo : array(), $timeout);
			if ($r['ok']) {
				$res['enviadas']++;
				$db->query('UPDATE kds_config_web SET ultimo_ok = now() WHERE id_kds_config = ?', array($cfg['id']));
				continue;
			}
			$res['errores']++;
			$db->query('UPDATE kds_config_web SET ultimo_error = ?, ultimo_error_en = now() WHERE id_kds_config = ?', array(mb_substr((string)$r['error'], 0, 300), $cfg['id']));
			$vieja = (int)$k->creado < time() - self::MAX_HORAS_REINTENTO * 3600;
			if ($r['permanente'] || $vieja) {
				$db->query("UPDATE kds_comanda_web SET estado = 'error', ultimo_error = ?, intentos = intentos + 1, actualizado = now() WHERE id_kds_comanda = ?",
					array(mb_substr((string)$r['error'], 0, 500), (int)$k->id_kds_comanda));
			} else {
				$espera = Kds_core::espera((int)$k->intentos + 1);
				$db->query("UPDATE kds_comanda_web SET intentos = intentos + 1, proximo_intento = now() + (? || ' seconds')::interval, ultimo_error = ?,
					actualizado = now() WHERE id_kds_comanda = ?", array($espera, mb_substr((string)$r['error'], 0, 500), (int)$k->id_kds_comanda));
				if ((int)$r['status'] === 0) $pausadas[$cfg['id']] = true;   // sin conexión: el resto de esa sucursal espera
			}
		}
		return $res;
	}

	// =====================================================================
	// Webhook del KDS (ApiKds)
	// =====================================================================

	/**
	 * Aplica un evento del KDS. Verifica la firma con el secreto de ese vínculo y no aplica dos veces la misma entrega.
	 * @throws Exception 401 firma inválida, 404 vínculo inexistente
	 */
	public function recibir($db, $idConfig, $cuerpo, $firma, $entrega, $evento)
	{
		$this->exigir($db);
		$c = $db->query('SELECT id_kds_config, id_sucursal_intranet, secreto_webhook_cifrado FROM kds_config_web WHERE id_kds_config = ?', array((int)$idConfig))->row();
		if (!$c || $c->secreto_webhook_cifrado === null) throw new Exception('Vínculo no encontrado', 404);
		if (!Kds_core::verificarFirma(integracion_descifrar($c->secreto_webhook_cifrado), (string)$cuerpo, (string)$firma)) {
			throw new Exception('Firma inválida', 401);
		}
		$entrega = mb_substr(trim((string)$entrega), 0, 80);
		// v1.64.0: marcar la entrega como recibida y aplicar el estado van en una sola transacción. Antes se marcaba primero:
		// si lo demás fallaba, el reintento del KDS respondía "repetido" y el estado se perdía.
		$db->trans_begin();
		try {
			$r = $this->recibirAplicar($db, $c, $cuerpo, $entrega, $evento);
			if ($db->trans_status() === false) throw new Exception('No se pudo guardar el aviso del monitor de cocina', 500);
			$db->trans_commit();
		} catch (Throwable $e) {
			$db->trans_rollback();
			throw $e;
		}
		// Limpieza: lo de más de 3 días ya no sirve para evitar repetidos
		if (mt_rand(1, 50) === 1) $db->query("DELETE FROM kds_webhook_recibido_web WHERE recibido < now() - interval '3 days'");
		return $r;
	}

	/** v1.64.0: lo que hacía recibir() después de verificar la firma; corre dentro de su transacción. */
	private function recibirAplicar($db, $c, $cuerpo, $entrega, $evento)
	{
		if ($entrega !== '') {
			$db->query('INSERT INTO kds_webhook_recibido_web (id_entrega, evento) VALUES (?, ?) ON CONFLICT DO NOTHING', array($entrega, mb_substr((string)$evento, 0, 40)));
			if (!$db->affected_rows()) return array('repetido' => true);
		}
		$j = json_decode((string)$cuerpo, true);
		$tipo = isset($j['type']) ? (string)$j['type'] : (string)$evento;
		$d = isset($j['data']) && is_array($j['data']) ? $j['data'] : array();
		$ext = isset($d['external_id']) ? (string)$d['external_id'] : '';
		$k = $ext !== '' ? $db->query('SELECT id_kds_comanda, origen, id_sucursal_intranet FROM kds_comanda_web WHERE external_id = ?', array($ext))->row() : null;
		if (!$k) return array('aplicado' => false, 'motivo' => 'comanda desconocida');
		// 05-12-2026: el aviso vale solo para las comandas de la sucursal de ESE vínculo (cada sucursal tiene su KDS y su
		// webhook). La comanda guarda la sucursal del vínculo con que se envió (recolectar), así que deben coincidir.
		if ((int)$k->id_sucursal_intranet !== (int)$c->id_sucursal_intranet) return array('aplicado' => false, 'motivo' => 'comanda de otra sucursal');
		$lineas = array();
		if ($tipo === 'order.item_status_changed') {
			if (preg_match('/^([cv]):(\d+)/', (string)($d['line_id'] ?? ''), $m)) $lineas[] = array($m[1], (int)$m[2]);
		} else {
			foreach ($db->query('SELECT origen, id_detalle FROM kds_linea_web WHERE id_kds_comanda = ?', array((int)$k->id_kds_comanda))->result() as $l) {
				$lineas[] = array((string)$l->origen, (int)$l->id_detalle);
			}
		}
		$estado = (string)($d['status'] ?? '');
		$hayCocina = $this->columnas($db, array('cocina_listo_web', 'cocina_toma_web'));
		$listo = isset($hayCocina['cocina_listo_web']);
		$toma = isset($hayCocina['cocina_toma_web']);
		foreach ($lineas as $l) {
			if (($tipo === 'order.item_status_changed' && $estado === 'done') || ($tipo === 'order.status_changed' && in_array($estado, array('ready', 'delivered'), true))) {
				if ($listo) $db->query('INSERT INTO cocina_listo_web (origen, id_detalle, id_usuario) VALUES (?, ?, 0) ON CONFLICT DO NOTHING', $l);
			} elseif (($tipo === 'order.item_status_changed' && $estado === 'pending') || $tipo === 'order.recalled') {
				if ($listo) $db->query('DELETE FROM cocina_listo_web WHERE origen = ? AND id_detalle = ?', $l);
			} elseif ($estado === 'preparing' && $toma) {
				$db->query("INSERT INTO cocina_toma_web (origen, id_detalle, id_usuario, nombre) VALUES (?, ?, 0, 'Monitor de cocina')
					ON CONFLICT (origen, id_detalle) DO NOTHING", $l);
			}
		}
		if ($tipo === 'order.status_changed' && $estado !== '') {
			$db->query('UPDATE kds_comanda_web SET kds_estado = ?, actualizado = now() WHERE id_kds_comanda = ?', array(mb_substr($estado, 0, 12), (int)$k->id_kds_comanda));
		}
		return array('aplicado' => true, 'evento' => $tipo, 'lineas' => count($lineas), 'id_kds_comanda' => (int)$k->id_kds_comanda, 'estado' => $estado);
	}

	// =====================================================================
	// Bases con el monitor activo (para KdsCli, que no tiene sesión)
	// =====================================================================

	/** application/cache/kds_bases.php: "servidor|base" => true de las bases con algún vínculo activo. */
	public function bases()
	{
		$f = APPPATH . 'cache/kds_bases.php';
		$d = is_file($f) ? @include $f : array();
		return is_array($d) ? array_keys($d) : array();
	}

	public function recordarBase($srv, $bd, $activa)
	{
		$f = APPPATH . 'cache/kds_bases.php';
		$h = @fopen($f . '.lock', 'c');
		if ($h) @flock($h, LOCK_EX);
		try {
			$d = is_file($f) ? @include $f : array();
			if (!is_array($d)) $d = array();
			$k = $srv . '|' . $bd;
			if ($activa) $d[$k] = true; else unset($d[$k]);
			$php = "<?php\n// Generado por Kds_resto (bases con el monitor de cocina activo). No editar a mano.\n"
				. "defined('BASEPATH') or exit('No direct script access allowed');\nreturn " . var_export($d, true) . ";\n";
			$tmp = $f . '.' . getmypid() . '.tmp';
			if (@file_put_contents($tmp, $php) === false || !@rename($tmp, $f)) {
				@unlink($tmp);
				log_message('error', '[KDS] No se pudo escribir ' . $f);
			}
			if (function_exists('opcache_invalidate')) @opcache_invalidate($f, true);
		} finally {
			if ($h) { @flock($h, LOCK_UN); @fclose($h); }
		}
	}

	// =====================================================================
	// Internas
	// =====================================================================

	private function exigir($db)
	{
		if (!$this->disponible($db)) throw new Exception('Falta actualizar la base (migraciones del monitor de cocina). Recarga la página en un momento.', 409);
	}

	private function hayActivos($db)
	{
		$r = $db->query('SELECT count(*) AS n FROM kds_config_web WHERE activo IS TRUE AND clave_cifrada IS NOT NULL')->row();
		return $r && (int)$r->n > 0;
	}

	/** Vínculos activos por sucursal. Con $conClave, descifra la clave (solo para enviar). */
	private function configsActivas($db, $conClave = false)
	{
		$res = array();
		foreach ($db->query("SELECT id_kds_config, id_sucursal_intranet, url_api, clave_cifrada, canal_mesas, canal_directa, canal_delivery, canal_totem,
				EXTRACT(EPOCH FROM COALESCE(activo_desde, vinculado, now()))::bigint AS desde,
				(ultimo_error_en IS NOT NULL AND ultimo_error_en > now() - interval '" . (int)self::PAUSA_TRAS_ERROR . " seconds'
					AND (ultimo_ok IS NULL OR ultimo_ok < ultimo_error_en)) AS error_reciente
			FROM kds_config_web WHERE activo IS TRUE AND clave_cifrada IS NOT NULL AND url_api <> ''")->result() as $r) {
			$c = array('id' => (int)$r->id_kds_config, 'id_sucursal' => (int)$r->id_sucursal_intranet, 'url_api' => (string)$r->url_api,
				'activo_desde' => (int)$r->desde, 'error_reciente' => $this->bool($r->error_reciente),
				'canales' => array('mesas' => $this->bool($r->canal_mesas), 'directa' => $this->bool($r->canal_directa),
					'delivery' => $this->bool($r->canal_delivery), 'totem' => $this->bool($r->canal_totem)));
			if ($conClave) {
				$c['clave'] = integracion_descifrar($r->clave_cifrada);
				if ($c['clave'] === '') continue;
			}
			$res[(int)$r->id_sucursal_intranet] = $c;
		}
		return $res;
	}

	private function configPorSucursal($db, $idSucursal, $conClave)
	{
		$r = $db->query('SELECT id_kds_config, activo, url_api, clave_cifrada FROM kds_config_web WHERE id_sucursal_intranet = ?', array((int)$idSucursal))->row();
		if (!$r) return null;
		$c = array('id' => (int)$r->id_kds_config, 'activo' => $this->bool($r->activo), 'url_api' => (string)$r->url_api);
		if ($conClave) {
			$c['clave'] = integracion_descifrar($r->clave_cifrada);
			if ($c['clave'] === '' || $c['url_api'] === '') return null;
		}
		return $c;
	}

	/**
	 * 04-12-2026: id de la sucursal de la intranet si la empresa tiene una sola (empresa_sucursal vigente, de Configuraciones
	 * > Datos de la Empresa / Control de cajas); 0 si tiene varias, ninguna o la base no tiene la tabla.
	 */
	private function sucursalUnica($db)
	{
		$c = $this->columnas($db, array('empresa_sucursal'));
		if (!isset($c['empresa_sucursal']['id_sucursal_intranet'])) return 0;
		$vig = isset($c['empresa_sucursal']['vigente']) ? ' AND vigente IS NOT FALSE' : '';
		$r = $db->query("SELECT DISTINCT id_sucursal_intranet AS id FROM empresa_sucursal WHERE COALESCE(id_sucursal_intranet, 0) > 0$vig LIMIT 2");
		$filas = $r ? $r->result() : array();
		return count($filas) === 1 ? (int)$filas[0]->id : 0;
	}

	/** id_dimpresion => [kds, estacion] */
	private function mapaDestinos($db)
	{
		$m = array();
		foreach ($db->query("SELECT id_dimpresion, COALESCE(kds_activo_web, false) AS kds, COALESCE(kds_estacion_web, '') AS estacion FROM dimpresion")->result() as $r) {
			$m[(int)$r->id_dimpresion] = array('kds' => $this->bool($r->kds), 'estacion' => (string)$r->estacion);
		}
		return $m;
	}

	/** Las líneas que la cocina debe ver (mismos filtros que Mcocina::pendientes), con lo necesario para el KDS. */
	private function lineas($db, $desde)
	{
		$c = $this->columnas($db, array('producto', 'cotizacion', 'detalle_cotizacion', 'detalle_venta', 'venta', 'recinto', 'caja', 'control_caja', 'mesa', 'mesa_plano', 'tipo_mesa_web',
			'totem_pedido_web', 'detalle_agregado_web', 'detalle_promo_web', 'categoria_agregado_web'));
		$db->query('SET TIME ZONE ' . $db->escape(self::TZ));
		$desdeTxt = date('Y-m-d H:i:s', $desde);
		$dest2 = isset($c['producto']['id_dimpresion2_web']) ? 'COALESCE(p.id_dimpresion2_web, 0)' : '0';
		$sinPromoC = isset($c['detalle_cotizacion']['es_promo_web']) ? ' AND d.es_promo_web IS NOT TRUE AND d.es_promo_sushi_web IS NOT TRUE' : '';
		$sinPromoV = isset($c['detalle_venta']['es_promo_web']) ? ' AND dv.es_promo_web IS NOT TRUE AND dv.es_promo_sushi_web IS NOT TRUE' : '';
		// Sucursal: la de la caja (control de cajas) o, en mesas, la del recinto
		$sucCaja = '0';
		$joinCajaC = $joinCajaV = '';
		if (isset($c['caja']['id_control_caja'], $c['control_caja'])) {
			$col = isset($c['control_caja']['id_sucursal_intranet']) ? 'COALESCE(cc.id_sucursal_intranet, cc.id_sucursal)' : 'cc.id_sucursal';
			$sucCaja = "COALESCE($col, 0)";
			$joinCajaC = ' LEFT JOIN caja cj ON cj.id_caja = c.id_caja LEFT JOIN control_caja cc ON cc.id_control_caja = cj.id_control_caja';
			$joinCajaV = ' LEFT JOIN caja cj ON cj.id_caja = v.id_caja LEFT JOIN control_caja cc ON cc.id_control_caja = cj.id_control_caja';
		}
		$sucRecinto = isset($c['recinto']['id_sucursal_intranet_web']) ? 'NULLIF(r.id_sucursal_intranet_web, 0)' : 'NULL';
		// 04-12-2026: sucursal donde se tomó el pedido (la de la caja o, sin caja, la del usuario o garzón; migración 20261204230000)
		$sucPedido = isset($c['cotizacion']['id_sucursal_intranet_web']) ? 'NULLIF(c.id_sucursal_intranet_web, 0)' : 'NULL';
		// Nombre de la mesa como en la Caja: el del plano o "Mesa <prefijo del tipo><número>"
		$joinMesa = '';
		// 05-12-2026 (multisucursal): el número de la mesa en su sucursal (mesa.numero_web) o, sin él, el id como siempre
		$numMesa = isset($c['mesa']['numero_web']) ? 'COALESCE(m.numero_web, m.id_mesa)' : 'm.id_mesa';
		$nombreMesa = "('Mesa ' || $numMesa)";
		if (isset($c['mesa']['id_tipo_mesa_web'], $c['tipo_mesa_web'])) {
			$defecto = isset($c['tipo_mesa_web']['por_defecto']) ? '(SELECT id_tipo_mesa_web FROM tipo_mesa_web WHERE por_defecto IS TRUE ORDER BY id_tipo_mesa_web LIMIT 1)' : 'NULL';
			$joinMesa .= " LEFT JOIN tipo_mesa_web tmw ON tmw.id_tipo_mesa_web = COALESCE(m.id_tipo_mesa_web, $defecto)";
			$esp = isset($c['tipo_mesa_web']['espacio']) ? "CASE WHEN tmw.espacio IS TRUE THEN ' ' ELSE '' END" : "''";
			$nombreMesa = "('Mesa ' || CASE WHEN COALESCE(trim(tmw.prefijo), '') = '' THEN '' ELSE trim(tmw.prefijo) || $esp END || $numMesa)";
		}
		if (isset($c['mesa_plano']['nombre'])) {
			$joinMesa .= ' LEFT JOIN mesa_plano pl ON pl.id_mesa = m.id_mesa';
			$nombreMesa = "COALESCE(NULLIF(trim(pl.nombre), ''), $nombreMesa)";
		}
		$retira = isset($c['venta']['nombre_retira']) ? "COALESCE(v.nombre_retira, '')" : "''";
		$numero = isset($c['venta']['numero_atencion_web']) ? "COALESCE(v.numero_atencion_web, '')" : "''";
		$origenV = isset($c['venta']['origen_web']) ? "COALESCE(v.origen_web, '')" : "''";
		// 05-12-2026: para servir o para llevar, del pedido del tótem enlazado a la venta (totem_pedido_web.id_venta).
		// NULL: ninguno enlazado (venta de la caja, o del tótem recién grabada: el enlace se graba justo después)
		$entregaV = isset($c['totem_pedido_web']['cuerpo'], $c['totem_pedido_web']['id_venta'])
			? "(SELECT COALESCE(tp.cuerpo->>'entrega', '') FROM totem_pedido_web tp WHERE tp.id_venta = v.id_venta ORDER BY tp.creado DESC LIMIT 1)" : "''";
		$agregado = "COALESCE((SELECT pa.nombre_producto FROM producto pa WHERE pa.id_producto = %s.id_agregado AND %s.id_agregado > 0), '')";
		// 05-12-2026 (combos y tamaños): para la cocina, los agregados (VARIOS) de un producto van como modificadores de ese
		// producto con el nombre de su categoría («Proteínas: Pollo»), y lo de una promo o menú dice de qué promo es.
		//  - padre_ag: la fila del producto del que esta fila es agregado (detalle_agregado_web); 0 = no es agregado de nadie
		//  - cat_ag / cat_ag1: la categoría de esta fila (si es agregado) / del agregado en la misma fila (id_agregado)
		//  - de_promo: el nombre de la promo o menú del que esta fila es parte
		$conCat = isset($c['categoria_agregado_web'], $c['producto']['id_categoria_agregado_web']);
		$catDe = function ($col) use ($conCat) {
			return $conCat ? "COALESCE((SELECT ca.nombre FROM producto pc JOIN categoria_agregado_web ca ON ca.id_categoria_agregado = pc.id_categoria_agregado_web
				AND ca.eliminado IS NOT TRUE WHERE pc.id_producto = $col), '')" : "''";
		};
		$conUnion = isset($c['detalle_agregado_web']['id_detalle_cotizacion_agregado'], $c['detalle_agregado_web']['id_detalle_venta_agregado']);
		$padreC = $conUnion ? "COALESCE((SELECT x.id_detalle_cotizacion FROM detalle_agregado_web x WHERE x.id_detalle_cotizacion_agregado = d.id_detalle_cotizacion LIMIT 1), 0)" : '0';
		$padreV = $conUnion ? "COALESCE((SELECT x.id_detalle_venta FROM detalle_agregado_web x WHERE x.id_detalle_venta_agregado = dv.id_detalle_venta LIMIT 1), 0)" : '0';
		$conPromo = isset($c['detalle_promo_web']['id_detalle_cotizacion_producto'], $c['detalle_promo_web']['id_detalle_venta_producto']);
		$menuC = isset($c['detalle_cotizacion']['id_menu'], $c['detalle_cotizacion']['es_detalle_menu'])
			? "(SELECT pm.nombre_producto FROM detalle_cotizacion h JOIN producto pm ON pm.id_producto = h.id_producto
				WHERE d.es_detalle_menu IS TRUE AND h.id_detalle_cotizacion = d.id_menu
				AND h.id_cotizacion = d.id_cotizacion AND h.es_menu IS TRUE)" : 'NULL';
		// v1.76.0: la promo del producto está en la columna id_detalle_promo_padre_web de la misma fila (migración 20261213100000)
		$porColumna = isset($c['detalle_cotizacion']['id_detalle_promo_padre_web'], $c['detalle_venta']['id_detalle_promo_padre_web']);
		$promoC = $porColumna ? "COALESCE((SELECT pp.nombre_producto FROM detalle_cotizacion x JOIN producto pp ON pp.id_producto = x.id_producto
			WHERE x.id_detalle_cotizacion = d.id_detalle_promo_padre_web AND d.es_detalle_promo_sushi_web IS NOT TRUE), $menuC, '')"
			: ($conPromo ? "COALESCE((SELECT pp.nombre_producto FROM detalle_promo_web x JOIN producto pp ON pp.id_producto = x.id_producto_promo
			WHERE x.id_detalle_cotizacion_producto = d.id_detalle_cotizacion LIMIT 1), $menuC, '')" : "COALESCE($menuC, '')");
		// Venta directa: el menú es la fila «es_menu» anterior más cercana de la misma venta (se graban en orden: el menú y sus productos)
		$menuV = isset($c['detalle_venta']['es_detalle_menu'], $c['detalle_venta']['es_menu'])
			? "(SELECT pm.nombre_producto FROM detalle_venta mv JOIN producto pm ON pm.id_producto = mv.id_producto WHERE dv.es_detalle_menu IS TRUE
				AND mv.id_venta = dv.id_venta AND mv.es_menu IS TRUE AND mv.id_detalle_venta < dv.id_detalle_venta ORDER BY mv.id_detalle_venta DESC LIMIT 1)" : 'NULL';
		$promoV = $porColumna ? "COALESCE((SELECT pp.nombre_producto FROM detalle_venta x JOIN producto pp ON pp.id_producto = x.id_producto
			WHERE x.id_detalle_venta = dv.id_detalle_promo_padre_web AND dv.es_detalle_promo_sushi_web IS NOT TRUE), $menuV, '')"
			: ($conPromo ? "COALESCE((SELECT pp.nombre_producto FROM detalle_promo_web x JOIN producto pp ON pp.id_producto = x.id_producto_promo
			WHERE x.id_detalle_venta_producto = dv.id_detalle_venta LIMIT 1), $menuV, '')" : "COALESCE($menuV, '')");
		$envioC = $this->epochSql($db, 'detalle_cotizacion', 'fecha_hora_impresion', 'd');
		$envioV = $this->epochSql($db, 'venta', 'fecha_transaccion', 'v');

		$mesas = $db->query("SELECT 'c' AS origen, d.id_detalle_cotizacion AS id, d.id_cotizacion AS grupo,
				$envioC AS envio, d.cantidad, d.id_producto, p.nombre_producto AS nombre,
				COALESCE(fa.nombre_familia, '') AS familia, COALESCE(d.mensaje, '') AS nota, " . sprintf($agregado, 'd', 'd') . " AS agregado,
				$padreC AS padre_ag, " . $catDe('d.id_producto') . " AS cat_ag, " . $catDe('d.id_agregado') . " AS cat_ag1, $promoC AS de_promo,
				COALESCE(NULLIF(d.id_dimpresion, 0), NULLIF(p.id_dimpresion, 0), NULLIF(fa.id_dimpresion, 0), 0) AS destino, $dest2 AS destino2,
				COALESCE(c.id_mesa, 0) AS id_mesa, COALESCE(c.esdelivery, false) AS delivery, COALESCE(r.nombre_recinto, '') AS recinto,
				COALESCE($sucRecinto, NULLIF($sucCaja, 0), $sucPedido, 0) AS id_sucursal, COALESCE($nombreMesa, '') AS nombre_mesa, COALESCE(u.nombre_usuario, '') AS garzon,
				COALESCE(c.observaciones_generales, '') AS mensaje, '' AS retira, 0 AS folio, '' AS numero, '' AS origen_venta, '' AS entrega
			FROM detalle_cotizacion d
			JOIN cotizacion c ON c.id_cotizacion = d.id_cotizacion
			JOIN producto p ON p.id_producto = d.id_producto
			LEFT JOIN familia fa ON fa.id_familia = p.id_familia
			LEFT JOIN mesa m ON m.id_mesa = c.id_mesa
			LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
			$joinMesa $joinCajaC
			LEFT JOIN usuario u ON u.id_usuario = d.id_garzon
			WHERE d.fecha_hora_impresion >= ? AND d.vigente IS NOT FALSE AND d.esanulado IS NOT TRUE AND d.eseliminado IS NOT TRUE
				AND c.esanulado IS NOT TRUE AND c.eseliminado IS NOT TRUE AND (c.pagado IS NOT TRUE OR c.esdelivery IS TRUE)
				AND d.es_menu IS NOT TRUE AND d.imprimir IS NOT FALSE $sinPromoC
			ORDER BY d.fecha_hora_impresion, d.id_detalle_cotizacion", array($desdeTxt));
		$directas = $db->query("SELECT 'v' AS origen, dv.id_detalle_venta AS id, v.id_venta AS grupo,
				$envioV AS envio, dv.cantidad, dv.id_producto, p.nombre_producto AS nombre,
				COALESCE(fa.nombre_familia, '') AS familia, '' AS nota, " . sprintf($agregado, 'dv', 'dv') . " AS agregado,
				$padreV AS padre_ag, " . $catDe('dv.id_producto') . " AS cat_ag, " . $catDe('dv.id_agregado') . " AS cat_ag1, $promoV AS de_promo,
				COALESCE(NULLIF(p.id_dimpresion, 0), NULLIF(fa.id_dimpresion, 0), 0) AS destino, $dest2 AS destino2,
				0 AS id_mesa, false AS delivery, '' AS recinto, $sucCaja AS id_sucursal, '' AS nombre_mesa, '' AS garzon,
				COALESCE(v.mensaje_pedido, '') AS mensaje, $retira AS retira, COALESCE(v.folio, 0) AS folio, $numero AS numero, $origenV AS origen_venta,
				$entregaV AS entrega
			FROM detalle_venta dv
			JOIN venta v ON v.id_venta = dv.id_venta
			JOIN producto p ON p.id_producto = dv.id_producto
			LEFT JOIN familia fa ON fa.id_familia = p.id_familia
			$joinCajaV
			WHERE v.fecha_transaccion >= ? AND COALESCE(v.venta_directa, false) AND COALESCE(v.id_mesa, 0) = 0
				AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%' AND dv.es_menu IS NOT TRUE $sinPromoV
			ORDER BY v.fecha_transaccion, dv.id_detalle_venta", array($desdeTxt));
		if ($mesas === false || $directas === false) {
			$e = $db->error();
			throw new Exception('Kds_resto: no se pudieron leer las comandas: ' . (is_array($e) ? ($e['message'] ?? '') : ''), 500);
		}
		return array_merge($mesas->result(), $directas->result());
	}

	/**
	 * Segundos Unix de una fecha. Las columnas sin zona horaria guardan la hora de Chile (las graba la caja con
	 * SET TIME ZONE America/Santiago): EXTRACT(EPOCH) las tomaría como UTC y la hora quedaría corrida.
	 */
	private function epochSql($db, $tabla, $columna, $alias)
	{
		static $tipos = array();
		$k = spl_object_hash($db) . "|$tabla|$columna";
		if (!isset($tipos[$k])) {
			$r = $db->query("SELECT data_type FROM information_schema.columns WHERE table_schema = 'public' AND table_name = ? AND column_name = ?",
				array($tabla, $columna))->row();
			$tipos[$k] = $r ? (string)$r->data_type : '';
		}
		return $tipos[$k] === 'timestamp without time zone'
			? "EXTRACT(EPOCH FROM ($alias.$columna AT TIME ZONE '" . self::TZ . "'))::bigint"
			: "EXTRACT(EPOCH FROM $alias.$columna)::bigint";
	}

	private function canal($l)
	{
		if ($l->origen === 'c') return $this->bool($l->delivery) ? 'delivery' : 'table';
		return $l->origen_venta === 'totem' ? 'totem' : 'pos';
	}

	private function canalConfig($canal)
	{
		$m = array('table' => 'mesas', 'delivery' => 'delivery', 'totem' => 'totem', 'pos' => 'directa');
		return $m[$canal];
	}

	/**
	 * 05-12-2026 (multisucursal): "id_dimpresion:id_sucursal" => va al monitor (true/false), de Configuraciones > Sucursales >
	 * Impresoras por sucursal (dimpresion_sucursal_web.sale_en). Sin fila, el destino como está.
	 */
	private function destinosPorSucursal($db)
	{
		$c = $this->columnas($db, array('dimpresion_sucursal_web'));
		if (!isset($c['dimpresion_sucursal_web']['sale_en'])) return array();
		$m = array();
		foreach ($db->query("SELECT id_dimpresion, id_sucursal_intranet, sale_en FROM dimpresion_sucursal_web WHERE COALESCE(sale_en, '') <> ''")->result() as $r) {
			$m[(int)$r->id_dimpresion . ':' . (int)$r->id_sucursal_intranet] = in_array($r->sale_en, array('monitor', 'ambos'), true);
		}
		return $m;
	}

	/** Ítems del KDS de una línea: uno por cada destino con monitor (el principal y el segundo, si es otro). */
	private function itemsDeLinea($l, $destinos, $porSucursal = array(), $extraMods = array())
	{
		$items = array();
		$vistos = array();
		foreach (array((int)$l->destino, (int)$l->destino2) as $i => $d) {
			if ($d <= 0 || isset($vistos[$d])) continue;
			// 05-12-2026: el "Sale en" de la sucursal de la línea manda sobre el del destino
			$clave = $d . ':' . (int)$l->id_sucursal;
			$alMonitor = isset($porSucursal[$clave]) ? $porSucursal[$clave] : !empty($destinos[$d]['kds']);
			if (!$alMonitor || !isset($destinos[$d])) continue;
			$vistos[$d] = true;
			$it = array('line_id' => $l->origen . ':' . (int)$l->id . ($i ? ':2' : ''), 'name' => mb_substr(trim((string)$l->nombre), 0, 160),
				'quantity' => round((float)$l->cantidad, 3));
			if ($it['quantity'] <= 0) continue;
			if ((string)$l->familia !== '') $it['category'] = mb_substr((string)$l->familia, 0, 80);
			if ($destinos[$d]['estacion'] !== '') $it['station'] = mb_substr($destinos[$d]['estacion'], 0, 10);
			// 05-12-2026: con el nombre de su categoría si tiene («Bebida: Coca-Cola»), y los agregados VARIOS de esta fila
			$mods = array();
			if (trim((string)$l->agregado) !== '') {
				$cat1 = isset($l->cat_ag1) ? trim((string)$l->cat_ag1) : '';
				$mods[] = array('name' => mb_substr(($cat1 !== '' ? $cat1 . ': ' : '') . trim((string)$l->agregado), 0, 120), 'kind' => 'add');
			}
			foreach ($extraMods as $m) $mods[] = $m;
			if ($mods) $it['modifiers'] = $mods;
			// 05-12-2026: de qué promo o menú es (combos), o para qué producto es el agregado que sale en otro destino
			$notas = array();
			if (isset($l->de_promo) && trim((string)$l->de_promo) !== '') $notas[] = 'Promo: ' . trim((string)$l->de_promo);
			if (!empty($l->para)) $notas[] = 'Para: ' . $l->para;
			if (trim((string)$l->nota) !== '') $notas[] = trim((string)$l->nota);
			if ($notas) $it['notes'] = mb_substr(implode(' · ', $notas), 0, 300);
			$items[] = $it;
		}
		return $items;
	}

	/** Cuerpo de POST /orders (o PUT) para una comanda. */
	private function cuerpo(array $a)
	{
		$l = $a['primera'];
		$grupo = (int)$a['grupo'];
		if ($a['origen'] === 'c') {
			$ext = 'resto-c-' . $grupo . '-' . (int)$l->envio;
			$mesa = trim((string)$l->nombre_mesa);
			$numero = $this->bool($l->delivery) ? 'Delivery ' . $grupo : ((int)$l->id_mesa ? ($mesa !== '' ? $mesa : 'Mesa ' . (int)$l->id_mesa) : 'Pedido ' . $grupo);
		} else {
			$ext = 'resto-v-' . $grupo;
			$num = trim((string)$l->numero);
			$folio = (int)$l->folio;
			$numero = $num !== '' ? ($folio > 0 ? $num . ' · F' . $folio : $num) : ($folio > 0 ? 'N° ' . $folio : 'Venta ' . $grupo);
		}
		$o = array(
			'external_id' => $ext,
			'display_number' => mb_substr($numero, 0, 20),
			'channel' => $a['canal'],
			// 05-12-2026: el pedido del tótem «para servir» va como servir aquí; lo demás, como antes
			'fulfillment' => $a['canal'] === 'table' || ($a['origen'] === 'v' && (string)$l->entrega === 'servir') ? 'dine_in'
				: ($a['canal'] === 'delivery' ? 'delivery' : 'takeaway'),
			'placed_at' => date('c', (int)$l->envio),
			'payment_status' => $a['canal'] === 'table' ? 'not_applicable' : 'paid',
			'items' => array_values($a['items']),
			'metadata' => array('sistema' => 'DataRestoWeb', 'origen' => $a['origen'], 'grupo' => $grupo),
		);
		if ($a['canal'] === 'table' && trim((string)$l->nombre_mesa) !== '') $o['table'] = mb_substr(trim((string)$l->nombre_mesa), 0, 20);
		if (trim((string)$l->retira) !== '') $o['customer_name'] = mb_substr(trim((string)$l->retira), 0, 60);
		$nota = trim(preg_replace('/^ANULADA.*$/', '', (string)$l->mensaje));
		if ($nota !== '') $o['notes'] = mb_substr($nota, 0, 500);
		if (trim((string)$l->garzon) !== '') $o['metadata']['garzon'] = mb_substr(trim((string)$l->garzon), 0, 60);
		if (trim((string)$l->recinto) !== '') $o['metadata']['recinto'] = mb_substr(trim((string)$l->recinto), 0, 60);
		if ((int)$l->folio > 0) $o['metadata']['folio'] = (int)$l->folio;
		return $o;
	}

	/** Por qué salió una comanda abierta: la mesa se cobró (entregar) o se anuló (anular). */
	private function motivoSalida($db, $k)
	{
		if ($k->origen === 'c') {
			$c = $db->query('SELECT (pagado IS TRUE AND esdelivery IS NOT TRUE AND esanulado IS NOT TRUE AND eseliminado IS NOT TRUE) AS cobrada
				FROM cotizacion WHERE id_cotizacion = ?', array((int)$k->grupo))->row();
			return $c && $this->bool($c->cobrada) ? 'entregar' : 'anular';
		}
		return 'anular';
	}

	private function anotarLineas($db, $idComanda, array $lineas)
	{
		foreach ($lineas as $l) {
			$db->query('INSERT INTO kds_linea_web (origen, id_detalle, id_kds_comanda) VALUES (?, ?, ?) ON CONFLICT DO NOTHING', array($l[0], $l[1], $idComanda));
		}
	}

	/** Una fila de la cola al KDS. Cierra o deja enviada según la acción. */
	private function enviarUna($db, array $cfg, $k, array $cuerpo, $timeout)
	{
		$ext = (string)$k->external_id;
		$accion = (string)$k->accion;
		if ($accion === 'actualizar' && !$this->bool($k->enviada)) $accion = 'crear';
		if ($accion === 'crear') {
			$idem = 'r-' . substr(md5((string)$db->hostname . '|' . (string)$db->database), 0, 10) . '-' . $ext . '-' . substr((string)$k->huella, 0, 8);
			$r = $this->core->crear($cfg['url_api'], $cfg['clave'], $cuerpo, substr(preg_replace('/[^A-Za-z0-9._:-]/', '-', $idem), 0, 64), $timeout);
			if (!$r['ok'] && in_array($r['codigo'], array('duplicate_external_id', 'idempotency_mismatch'), true)) {
				$r = $this->core->reemplazar($cfg['url_api'], $cfg['clave'], $ext, $cuerpo, $timeout);   // ya estaba: se reemplaza
			}
			$fin = 'enviada';
		} elseif ($accion === 'actualizar') {
			$r = $this->core->reemplazar($cfg['url_api'], $cfg['clave'], $ext, $cuerpo, $timeout);
			if (!$r['ok'] && $r['codigo'] === 'order_closed') $r = array('ok' => true) + $r;   // ya entregada o anulada en el KDS
			$fin = 'enviada';
		} else {
			$estado = $accion === 'entregar' ? 'delivered' : 'cancelled';
			$r = $this->core->estado($cfg['url_api'], $cfg['clave'], $ext, $estado, $accion === 'entregar' ? 'Mesa cobrada en DataRestoWeb' : 'Anulada en DataRestoWeb', $timeout);
			if (!$r['ok'] && in_array((int)$r['status'], array(404, 409), true)) $r = array('ok' => true) + $r;   // no existe o ya cerrada
			$fin = 'cerrada';
		}
		if ($r['ok']) {
			$kid = isset($r['json']['id']) ? mb_substr((string)$r['json']['id'], 0, 40) : null;
			$db->query("UPDATE kds_comanda_web SET estado = ?, enviada = true, kds_id = COALESCE(?, kds_id), ultimo_error = NULL, actualizado = now()
				WHERE id_kds_comanda = ?", array($fin, $kid, (int)$k->id_kds_comanda));
		}
		return $r;
	}

	private function columnas($db, array $tablas)
	{
		$k = spl_object_hash($db);
		$falta = array();
		foreach ($tablas as $t) if (!isset($this->cols[$k][$t])) $falta[] = $t;
		if ($falta) {
			foreach ($falta as $t) $this->cols[$k][$t] = null;
			$q = $db->query("SELECT table_name, column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name IN ?", array($falta));
			foreach ($q ? $q->result() : array() as $r) $this->cols[$k][$r->table_name][$r->column_name] = true;
		}
		$res = array();
		foreach ($tablas as $t) if (!empty($this->cols[$k][$t])) $res[$t] = $this->cols[$k][$t];
		return $res;
	}

	/** Olvida las columnas leídas (después de migrar en el mismo proceso). */
	public function olvidarColumnas()
	{
		$this->cols = array();
	}

	private function bool($v)
	{
		return $v === true || $v === 't' || $v === 1 || $v === '1';
	}
}
