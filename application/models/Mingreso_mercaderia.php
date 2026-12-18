<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.122.0 (pedido del usuario): Caja > Opciones > Mercadería. El cajero ingresa la mercadería que llega (insumos y
 * cantidades) y el stock sube al tiro; puede imprimir un comprobante del ingreso.
 *
 * Se graba como una ENTRADA DE BODEGA normal (esbodega + detalle_esbodega + stock_insumo), con la misma regla que
 * Bodega > Entrada de bodega (helpers/movimiento_bodega_helper.php: todo o nada, kardex y costo promedio). Solo agrega
 * esbodega.id_caja_web (la caja desde la que se hizo) para listar los ingresos del turno y reimprimirlos.
 */
class Mingreso_mercaderia extends CI_Model
{
	/** Máximo de líneas por ingreso (una factura grande cabe de sobra). */
	const MAX_LINEAS = 200;

	private function conexion()
	{
		$this->load->helper(array('tenant', 'sucursal_empresa'));
		$db = get_tenant_db($this);
		$db->db_debug = FALSE;
		return $db;
	}

	/** ¿La base ya tiene esbodega.id_caja_web (migración 20261227100000)? */
	private function conCaja($db)
	{
		return $db->field_exists('id_caja_web', 'esbodega');
	}

	/** Bodegas que puede usar la Caja: las de su sucursal y las centrales (con una sola sucursal, todas). */
	public function bodegas($db = null)
	{
		$db = $db ?: $this->conexion();
		$r = $db->query('SELECT b.id_bodega, trim(b.nombre_bodega) AS nombre FROM bodega b WHERE 1 = 1' . bodega_filtro_sql($db, 'b')
			. ' ORDER BY b.nombre_bodega, b.id_bodega');
		return $r ? array_map(function ($b) { return array('id' => (int)$b->id_bodega, 'nombre' => $b->nombre); }, $r->result()) : array();
	}

	/**
	 * Lo que necesita la ventana: bodegas, la bodega elegida (la pedida, o la de la caja), los insumos con su stock en
	 * esa bodega y los ingresos de este turno. $opciones = Mcaja::opciones().
	 */
	public function datos($caja, $idBodega, $opciones)
	{
		$db = $this->conexion();
		$bodegas = $this->bodegas($db);
		$ids = array_column($bodegas, 'id');
		if (!in_array((int)$idBodega, $ids, true)) {
			// La de la caja (Control de cajas), si no la de venta de la sucursal o la de Configuraciones, si no la primera
			$idBodega = 0;
			foreach (array('id_bodega_caja', 'id_bodega_venta_sucursal', 'id_bodega_venta') as $k) {
				if (!empty($opciones[$k]) && in_array((int)$opciones[$k], $ids, true)) { $idBodega = (int)$opciones[$k]; break; }
			}
			if (!$idBodega && $ids) $idBodega = $ids[0];
		}
		return array(
			'bodegas' => $bodegas,
			'id_bodega' => (int)$idBodega,
			'insumos' => $idBodega ? $this->insumos($db, $idBodega) : array(),
			'ingresos' => $this->ingresosCaja($db, (int)$caja->id_caja),
		);
	}

	/** Insumos vigentes con su unidad de inventario, código de barras y stock en la bodega. */
	private function insumos($db, $idBodega)
	{
		$r = $db->query("SELECT i.id_insumo, trim(i.nombre_insumo) AS nombre, trim(COALESCE(i.cbarra, '')) AS cbarra,
				COALESCE(u.nombre_umedida, '') AS umedida, trim(COALESCE(g.nombre_grupo_insumo, '')) AS grupo,
				COALESCE((SELECT trunc(round(sum(s.saldo)::numeric, 9), 3) FROM stock_insumo s WHERE s.id_insumo = i.id_insumo AND s.id_bodega = ?), 0) AS stock
			FROM insumo i
			LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_inventario
			LEFT JOIN grupo_insumo g ON g.id_grupo_insumo = i.id_grupo_insumo
			WHERE i.vigente IS NOT FALSE
			ORDER BY i.nombre_insumo, i.id_insumo", array((int)$idBodega));
		if (!$r) return array();
		return array_map(function ($i) {
			return array('id' => (int)$i->id_insumo, 'nombre' => $i->nombre, 'cbarra' => $i->cbarra, 'umedida' => trim($i->umedida), 'grupo' => $i->grupo, 'stock' => (float)$i->stock);
		}, $r->result());
	}

	/** Ingresos hechos desde esta caja (los más nuevos primero). */
	private function ingresosCaja($db, $idCaja)
	{
		if (!$this->conCaja($db)) return array();
		// v1.123.0: con los nombres de los insumos (para la tarjeta de cada ingreso) y quién lo recibió
		$r = $db->query("SELECT e.id_esbodega, to_char(e.fecha_transaccion, 'DD/MM HH24:MI') AS hora, to_char(e.fecha_transaccion, 'HH24:MI') AS solo_hora,
				trim(b.nombre_bodega) AS bodega, COALESCE(e.observaciones, '') AS observaciones, count(d.id_detalle_esbodega) AS lineas,
				string_agg(trim(i.nombre_insumo), ', ' ORDER BY d.id_detalle_esbodega) AS insumos, trim(COALESCE(u.nombre_usuario, '')) AS usuario
			FROM esbodega e
			JOIN bodega b ON b.id_bodega = e.id_bodega
			LEFT JOIN detalle_esbodega d ON d.id_esbodega = e.id_esbodega
			LEFT JOIN insumo i ON i.id_insumo = d.id_insumo
			LEFT JOIN usuario u ON u.id_usuario = e.id_usuario
			WHERE e.id_caja_web = ? AND e.entrada_a_bodega IS TRUE
			GROUP BY e.id_esbodega, e.fecha_transaccion, b.nombre_bodega, e.observaciones, u.nombre_usuario
			HAVING count(d.id_detalle_esbodega) > 0
			ORDER BY e.id_esbodega DESC LIMIT 50", array((int)$idCaja));
		if (!$r) return array();
		return array_map(function ($e) {
			return array('id' => (int)$e->id_esbodega, 'hora' => $e->hora, 'solo_hora' => $e->solo_hora, 'bodega' => $e->bodega,
				'nota' => self::notaDe($e->observaciones), 'lineas' => (int)$e->lineas, 'insumos' => (string)$e->insumos, 'usuario' => $e->usuario);
		}, $r->result());
	}

	/**
	 * v1.122.2: unidad abreviada para la pantalla y el comprobante (KILOGRAMO = kg). Las que no se conocen quedan como
	 * están. La misma tabla está en js/19_ingreso_mercaderia.php (mercUnidadCorta).
	 */
	public static function unidadCorta($nombre)
	{
		$n = trim((string)$nombre);
		$t = array('KILOGRAMO' => 'kg', 'KILOGRAMOS' => 'kg', 'KILO' => 'kg', 'KILOS' => 'kg', 'KG' => 'kg', 'GRAMO' => 'g', 'GRAMOS' => 'g', 'GR' => 'g',
			'LITRO' => 'L', 'LITROS' => 'L', 'LT' => 'L', 'MILILITRO' => 'ml', 'MILILITROS' => 'ml', 'ML' => 'ml', 'CC' => 'cc',
			'UNIDAD' => 'un', 'UNIDADES' => 'un', 'UN' => 'un', 'UND' => 'un');
		$k = mb_strtoupper($n, 'UTF-8');
		return isset($t[$k]) ? $t[$k] : $n;
	}

	/** El texto que escribió el cajero, sin el prefijo "Ingreso de mercadería - Caja N° X". */
	private static function notaDe($obs)
	{
		$obs = trim((string)$obs);
		return trim(preg_replace('/^Ingreso de mercader[ií]a - Caja N° \d+\.?\s*/u', '', $obs));
	}

	/**
	 * Graba el ingreso. $lineas = [{id_insumo, cantidad}] (cantidad con punto decimal). Devuelve {id, lineas}.
	 * Lanza Exception con un mensaje para el cajero si algo no cuadra (no se graba nada).
	 */
	public function grabar($caja, $idUsuario, $idBodega, $nota, $lineas)
	{
		$db = $this->conexion();
		$idBodega = (int)$idBodega;
		if ($idBodega <= 0 || !in_array($idBodega, array_column($this->bodegas($db), 'id'), true)) {
			throw new Exception('Elige la bodega a la que llegó la mercadería', 422);
		}
		if (!is_array($lineas) || !$lineas) throw new Exception('Agrega al menos un insumo con la cantidad que llegó', 422);
		if (count($lineas) > self::MAX_LINEAS) throw new Exception('Son demasiados insumos en un solo ingreso (máximo ' . self::MAX_LINEAS . ')', 422);
		$detalle = array();
		foreach (array_values($lineas) as $l) {
			if (!is_array($l)) throw new Exception('Línea inválida', 422);
			// La pantalla manda punto decimal, sin separador de miles
			$detalle[] = array('id_insumo' => (int)($l['id_insumo'] ?? 0), 'cantidad' => round((float)($l['cantidad'] ?? 0), 3));
		}
		$nota = mb_substr(trim(preg_replace('/\s+/u', ' ', (string)$nota)), 0, 200);
		$cabecera = array(
			'folio' => 0,
			'fecha' => date('Y-m-d'),
			'id_bodega' => $idBodega,
			'entrada_a_bodega' => true,
			'id_usuario' => (int)$idUsuario,
			'observaciones' => mb_substr('Ingreso de mercadería - Caja N° ' . (int)$caja->id_caja . ($nota !== '' ? '. ' . $nota : ''), 0, 1000),
		);
		if ($this->conCaja($db)) $cabecera['id_caja_web'] = (int)$caja->id_caja;
		if (!$db->insert('esbodega', $cabecera)) throw new Exception('No se pudo grabar el ingreso. Intenta de nuevo.', 500);
		$fila = $db->query("SELECT CURRVAL('esbodega_id_esbodega_seq'::regclass) AS id")->row();
		$id = $fila ? (int)$fila->id : 0;
		if ($id <= 0) throw new Exception('No se pudo grabar el ingreso. Intenta de nuevo.', 500);

		// La misma regla que Bodega > Entrada de bodega: revisa todo antes y graba todo o nada (si falla, borra la cabecera)
		$this->load->helper(array('movimiento_bodega', 'kardex'));
		$this->load->model('MentradaBodega');
		$modelo = $this->MentradaBodega;
		$r = movimiento_bodega_grabar($db, 'entrada', $id, $idBodega, $detalle, (int)$idUsuario, function ($miData, $stock) use ($modelo) {
			return $modelo->grabarDetalleEntradaBodega($miData, $stock);
		});
		if (isset($r['error'])) throw new Exception($r['error'], 422);
		return array('id' => $id, 'lineas' => count($detalle));
	}

	/**
	 * Datos del comprobante. Solo ingresos hechos desde la Caja; si $idCajaPropia > 0, solo los de esa caja (el cajero
	 * reimprime los de su turno; gerencia, cualquiera). null si no existe o no se puede ver.
	 */
	public function comprobante($id, $idCajaPropia = 0)
	{
		$db = $this->conexion();
		if (!$this->conCaja($db)) return null;
		$e = $db->query("SELECT e.id_esbodega, e.id_bodega, e.id_caja_web, trim(b.nombre_bodega) AS bodega, COALESCE(e.observaciones, '') AS observaciones,
				to_char(e.fecha_transaccion, 'DD/MM/YYYY HH24:MI') AS fecha, trim(COALESCE(u.nombre_usuario, '')) AS usuario
			FROM esbodega e
			JOIN bodega b ON b.id_bodega = e.id_bodega
			LEFT JOIN usuario u ON u.id_usuario = e.id_usuario
			WHERE e.id_esbodega = ? AND e.entrada_a_bodega IS TRUE AND e.id_caja_web IS NOT NULL", array((int)$id));
		$e = $e ? $e->row() : null;
		if (!$e || !bodega_permitida($db, (int)$e->id_bodega)) return null;
		if ($idCajaPropia > 0 && (int)$e->id_caja_web !== (int)$idCajaPropia) return null;
		$d = $db->query("SELECT trim(i.nombre_insumo) AS nombre, COALESCE(u.nombre_umedida, '') AS umedida, d.cantidad,
				d.stock_anterior, d.nuevo_stock
			FROM detalle_esbodega d
			JOIN insumo i ON i.id_insumo = d.id_insumo
			LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_inventario
			WHERE d.id_esbodega = ? ORDER BY d.id_detalle_esbodega", array((int)$id));
		$detalle = array();
		foreach ($d ? $d->result() : array() as $l) {
			$detalle[] = array('nombre' => $l->nombre, 'umedida' => trim($l->umedida), 'um_corta' => self::unidadCorta($l->umedida), 'cantidad' => (float)$l->cantidad,
				'anterior' => (float)$l->stock_anterior, 'nuevo' => (float)$l->nuevo_stock);
		}
		if (!$detalle) return null;
		$empresa = $db->query('SELECT * FROM empresa ORDER BY id_empresa LIMIT 1');
		$empresa = $empresa ? $empresa->row() : null;
		if ($empresa) $empresa = empresa_con_sucursal($empresa, sucursal_de_caja($db, (int)$e->id_caja_web));
		return array(
			'id' => (int)$e->id_esbodega,
			'id_caja' => (int)$e->id_caja_web,
			'fecha' => $e->fecha,
			'bodega' => $e->bodega,
			'usuario' => $e->usuario,
			'nota' => self::notaDe($e->observaciones),
			'detalle' => $detalle,
			'empresa' => $empresa,
		);
	}
}
