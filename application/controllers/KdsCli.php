<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 04-12-2026: envío de comandas al monitor de cocina desde la consola (ver libraries/Kds_resto.php).
 *
 *   php index.php KdsCli trabajar          recorre cada 3 s, durante 55 s, las bases con el monitor activo
 *   php index.php KdsCli una <srv> <base>  una pasada para una base (pruebas)
 *   php index.php KdsCli estado            bases y vínculos
 *
 * Cron (cPanel), cada minuto:  * * * * * cd /ruta/DataRestoWeb && php index.php KdsCli trabajar >> application/logs/kds.log 2>&1
 * Las credenciales de las bases salen del entorno (MIPDV_DB_<SERVIDOR>_*): en la consola hay que exportarlas igual que
 * para "despliegue esquema" (migrations/LEEME_RESTO.md). Un candado evita dos procesos a la vez.
 * Así llegan al monitor las comandas del POS de escritorio y de la app de garzones, que no pasan por la caja web.
 */
class KdsCli extends CI_Controller
{
	public function __construct()
	{
		parent::__construct();
		if (!is_cli()) show_404();
		$this->load->library('ConexionesTenant');
		$this->load->library('Kds_resto');
	}

	public function trabajar($segundos = 55, $intervalo = 3)
	{
		$segundos = max(5, min(300, (int)$segundos));
		$intervalo = max(1, min(30, (int)$intervalo));
		$h = @fopen(APPPATH . 'cache/kds_cli.lock', 'c');
		if (!$h || !flock($h, LOCK_EX | LOCK_NB)) {
			echo date('c') . " KdsCli: ya hay otro proceso trabajando\n";
			return;
		}
		$fin = time() + $segundos;
		try {
			do {
				$inicio = microtime(true);
				foreach ($this->kds_resto->bases() as $k) $this->pasada($k, false);
				$dormir = $intervalo - (microtime(true) - $inicio);
				if ($dormir > 0) usleep((int)($dormir * 1000000));
			} while (time() + $intervalo <= $fin);
		} finally {
			flock($h, LOCK_UN);
			fclose($h);
		}
	}

	public function una($srv = '', $bd = '')
	{
		$this->pasada($srv . '|' . $bd, true);
	}

	public function estado()
	{
		foreach ($this->kds_resto->bases() as $k) {
			list($srv, $bd) = explode('|', $k, 2) + array('', '');
			$db = $this->conexionestenant->conectar($srv, $bd, array('db_debug' => FALSE));
			echo $k . ': ' . (($db && !empty($db->conn_id)) ? '' : "sin conexión\n");
			if (!$db || empty($db->conn_id)) continue;
			foreach ($this->kds_resto->configuraciones($db) as $c) {
				echo "\n  sucursal " . $c['id_sucursal'] . ': ' . ($c['activo'] ? 'activo' : 'pausado') . ' · ' . $c['local'] . ' · último envío ' . ($c['ultimo_ok'] ?: '-')
					. ($c['ultimo_error'] !== '' ? ' · último error ' . $c['ultimo_error_en'] . ': ' . $c['ultimo_error'] : '');
			}
			echo "\n";
		}
	}

	private function pasada($k, $siempre)
	{
		list($srv, $bd) = explode('|', $k, 2) + array('', '');
		try {
			$db = $this->conexionestenant->conectar($srv, $bd, array('db_debug' => FALSE));
			if (!$db || empty($db->conn_id)) {
				echo date('c') . " $k: sin conexión a la base\n";
				return;
			}
			$r = $this->kds_resto->trabajar($db);
			if ($siempre || !empty($r['recolectadas']) || !empty($r['enviadas']) || !empty($r['errores'])) {
				echo date('c') . " $k: cambios " . (int)($r['recolectadas'] ?? 0) . ', enviadas ' . (int)($r['enviadas'] ?? 0) . ', errores ' . (int)($r['errores'] ?? 0)
					. (!empty($r['ocupado']) ? ' (otro proceso la estaba enviando)' : '') . "\n";
			}
		} catch (Throwable $e) {
			log_message('error', '[KDS][cli] ' . $k . ': ' . $e->getMessage());
			echo date('c') . " $k: error " . $e->getMessage() . "\n";
		}
	}
}
