<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 10-12-2026: reintento automático de los documentos electrónicos que no tomaron folio (pendientes de envío al SII).
 *
 *   php index.php DteCli reintentar                     todas las empresas del diccionario local de conexiones
 *   php index.php DteCli reintentar <servidor> <base>   solo esa base
 *   php index.php DteCli estado [servidor] [base]       ver lo pendiente y cuándo toca, sin enviar nada
 *
 * Cron cada 10 minutos, con las mismas variables que la web (RESTO_ENV_FILE, ver index.php). Por ejemplo:
 *   0,10,20,30,40,50 * * * * cd /ruta/appRestoWeb && RESTO_ENV_FILE=/ruta/dataresto.env.php php index.php DteCli reintentar >> application/logs/dte_cli.log 2>&1
 *
 * Qué reintenta: ventas de la Caja web (nombre_computador CAJA WEB) con documento electrónico, sin folio y sin anular,
 * de las últimas 72 horas y con más de 3 minutos (la Caja ya intentó al cobrar). Espera creciente según los intentos
 * fallidos de dte_envio_web: 5, 10, 20, 40 y 80 minutos, y después cada 2 horas. Hasta 20 por base en cada pasada.
 *
 * Usa Mcaja::reenviarDte, con el mismo candado que el botón "Reenviar" de la Caja: nunca se envía dos veces a la vez.
 * El proveedor reconoce el reintento de la misma venta (mismo número interno) y devuelve el mismo documento
 * ("duplicado" con timbre, Mdte::emitirVenta). Cada intento queda en dte_envio_web con origen 'automatico' (la Caja lo
 * muestra en Ventas > Ver envíos como "Reintento automático").
 *
 * No hace nada en una base sin la migración 20261202150000 (dte_envio_web) o sin facturación electrónica configurada.
 * Solo consola: por HTTP responde 404.
 */
class DteCli extends CI_Controller
{
	const HORAS = 72;
	const MINUTOS_MINIMO = 3;
	const POR_BASE = 20;

	private $fallos = 0;

	public function __construct()
	{
		parent::__construct();
		if (!is_cli()) {
			show_404();
			exit(1);
		}
		$this->load->library('ConexionesTenant');
		$this->load->model('Mcaja');
		$this->load->model('Mdte');
	}

	public function index()
	{
		$this->linea('Reintento automático de documentos electrónicos pendientes');
		$this->linea('  php index.php DteCli reintentar [servidor] [base]   enviar lo que toca');
		$this->linea('  php index.php DteCli estado [servidor] [base]       ver lo pendiente, sin enviar');
	}

	public function reintentar($servidor = '', $base = '')
	{
		$h = @fopen(APPPATH . 'cache/dte_cli.lock', 'c');
		if (!$h || !flock($h, LOCK_EX | LOCK_NB)) {
			$this->linea(date('c') . ' DteCli: ya hay otro proceso reintentando');
			return;
		}
		try {
			$this->recorrer((string)$servidor, (string)$base, false);
		} finally {
			flock($h, LOCK_UN);
			fclose($h);
		}
		exit($this->fallos ? 1 : 0);
	}

	public function estado($servidor = '', $base = '')
	{
		$this->recorrer((string)$servidor, (string)$base, true);
	}

	/** Minutos de espera después de $fallos intentos fallidos: 0, 5, 10, 20, 40, 80 y luego 120. */
	public static function espera($fallos)
	{
		$fallos = (int)$fallos;
		if ($fallos <= 0) return 0;
		return (int)min(120, 5 * pow(2, $fallos - 1));
	}

	private function recorrer($servidor, $base, $simular)
	{
		$empresas = $this->empresas($servidor, $base);
		if (!$empresas) {
			$this->linea('No hay empresas: nadie ha entrado desde este servidor todavía. Usa: php index.php DteCli ' . ($simular ? 'estado' : 'reintentar') . ' <servidor> <base>');
			return;
		}
		foreach ($empresas as $e) {
			$etiqueta = $e['srv'] . '/' . $e['bd'];
			try {
				$db = @$this->conexionestenant->conectar($e['srv'], $e['bd'], array('db_debug' => false));
			} catch (Throwable $ex) {
				$db = null;
			}
			if (!$db || !$db->conn_id) {
				$this->fallos++;
				$this->linea(date('c') . " $etiqueta: sin conexión a la base");
				continue;
			}
			try {
				$this->base($db, $etiqueta, $simular);
			} catch (Throwable $ex) {
				$this->fallos++;
				log_message('error', '[DTE][cli] ' . $etiqueta . ': ' . $ex->getMessage());
				$this->linea(date('c') . " $etiqueta: error " . $ex->getMessage());
			}
			$this->dbmanager->close($e['srv'], $e['bd']);
		}
	}

	private function base($db, $etiqueta, $simular)
	{
		$db->db_debug = false;
		$t = $db->query("SELECT to_regclass('public.dte_envio_web') IS NOT NULL AS hay")->row();
		if (!$t || !($t->hay === 't' || $t->hay === true)) {
			if ($simular) $this->linea("$etiqueta: falta la migración de documentos pendientes (dte_envio_web)");
			return;
		}
		$pendientes = $this->pendientes($db);
		if (!$pendientes) {
			if ($simular) $this->linea("$etiqueta: sin documentos pendientes");
			return;
		}
		if (!$this->Mdte->configuracion($db)) {
			$this->linea(date('c') . " $etiqueta: " . count($pendientes) . ' pendiente(s), pero la emisión electrónica no está configurada');
			return;
		}

		$toca = array();
		foreach ($pendientes as $p) {
			$espera = self::espera($p->fallos);
			$p->falta = $p->minutos === null ? 0 : max(0, (int)ceil($espera - (float)$p->minutos));
			if ($p->falta === 0) $toca[] = $p;
		}
		if ($simular) {
			$this->linea(sprintf('%s: %d pendiente(s), %d para reintentar ahora', $etiqueta, count($pendientes), count($toca)));
			foreach ($pendientes as $p) {
				$this->linea(sprintf('   venta %d · %s · %d intento(s) fallido(s) · %s', (int)$p->id_venta, $p->documento, (int)$p->fallos,
					$p->falta === 0 ? 'toca ahora' : 'en ' . $p->falta . ' min'));
			}
			return;
		}

		$ok = 0;
		$mal = 0;
		foreach (array_slice($toca, 0, self::POR_BASE) as $p) {
			try {
				$r = $this->Mcaja->reenviarDte((int)$p->id_venta, $db, 'automatico');
				$ok++;
				$this->linea(sprintf('%s %s: venta %d emitida, folio %d', date('c'), $etiqueta, (int)$p->id_venta, (int)($r['folio'] ?? 0)));
			} catch (Throwable $ex) {
				// 409 = ya emitida, anulada o enviándose desde la Caja en este momento: no es un fallo
				if ((int)$ex->getCode() === 409) continue;
				$mal++;
				$this->linea(sprintf('%s %s: venta %d sin emitir (%s)', date('c'), $etiqueta, (int)$p->id_venta, $ex->getMessage()));
			}
		}
		if ($ok || $mal) {
			$this->linea(sprintf('%s %s: %d emitida(s), %d sin emitir, %d esperando su turno', date('c'), $etiqueta, $ok, $mal, count($pendientes) - count($toca)));
		}
	}

	/** Documentos de la Caja web sin folio, sin anular, de las últimas HORAS horas, con sus intentos fallidos. */
	private function pendientes($db)
	{
		$en = implode(', ', array_map('intval', Mcaja::COD_SII_ELECTRONICOS));
		$r = $db->query("SELECT v.id_venta, td.nombre_tdocumento AS documento, COALESCE(n.fallos, 0) AS fallos,
				CASE WHEN n.ultimo IS NULL THEN NULL ELSE EXTRACT(EPOCH FROM (now() - n.ultimo)) / 60 END AS minutos
			FROM venta v
			JOIN tdocumento td ON td.id_tdocumento = v.id_tdocumento
			LEFT JOIN LATERAL (SELECT count(*) FILTER (WHERE e.ok IS NOT TRUE) AS fallos, max(e.fecha) AS ultimo
				FROM dte_envio_web e WHERE e.id_venta = v.id_venta) n ON true
			WHERE v.nombre_computador = ? AND COALESCE(td.cod_sii, 0) IN ($en) AND COALESCE(v.folio_dte, 0) = 0
				AND COALESCE(v.mensaje_pedido, '') NOT LIKE 'ANULADA%'
				AND v.fecha_transaccion >= now() - make_interval(hours => ?)
				AND v.fecha_transaccion <= now() - make_interval(mins => ?)
			ORDER BY v.id_venta
			LIMIT 500", array(Mcaja::COMPUTADOR, self::HORAS, self::MINUTOS_MINIMO));
		if ($r === false) {
			$err = $db->error();
			throw new RuntimeException('no se pudieron leer los pendientes: ' . (is_array($err) ? $err['message'] : ''));
		}
		return $r->result();
	}

	/** Pares servidor/base: los dados, o los del diccionario local (se llena con cada login), sin repetir. */
	private function empresas($servidor, $base)
	{
		if ($servidor !== '' && $base !== '') return array(array('srv' => $servidor, 'bd' => $base));
		$lista = array();
		foreach ($this->conexionestenant->todas() as $par) {
			if (!is_array($par) || !isset($par['srv'], $par['bd'])) continue;
			if ($servidor !== '' && $par['srv'] !== $servidor) continue;
			$lista[$par['srv'] . '|' . $par['bd']] = array('srv' => (string)$par['srv'], 'bd' => (string)$par['bd']);
		}
		ksort($lista);
		return array_values($lista);
	}

	private function linea($texto)
	{
		fwrite(STDOUT, $texto . PHP_EOL);
	}
}
