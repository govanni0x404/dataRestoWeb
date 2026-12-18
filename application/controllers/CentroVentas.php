<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * v1.126.0: Consultas > Ventas (reemplaza Consolidado de ventas, Ventas por tipo de documento, por horario y por familia,
 * Ventas por producto, Venta de productos mensuales, Ventas mensuales, Propinas por garzón y Detalle de ventas).
 *  - Agrupado: un filtro, "Agrupar por" y una tabla con gráfico; clic en una fila abre sus ventas y clic en una venta,
 *    su detalle (ventanas una sobre otra).
 *  - Venta por venta: todas las ventas del período, paginadas en el servidor (un año entero no se manda de una vez), con
 *    su detalle y el cambio de forma de pago de Detalle de ventas.
 * Permisos (hooks/Permisos.php deja entrar si el rol tiene alguna pestaña): cada agrupación y cada acción piden el
 * permiso de la pantalla de antes que la mostraba.
 */
class CentroVentas extends CI_Controller
{
	/** Agrupación => pantallas de antes que la mostraban (basta una). */
	private static $permisoAgrupacion = array(
		'resumen' => array('ConsolidadoVentas', 'VentasMensualesTotalizadas'),
		'dia' => array('VentasMensualesTotalizadas', 'ConsolidadoVentas'),
		'mes' => array('VentasMensualesTotalizadas', 'ConsolidadoVentas'),
		'hora' => array('ConsolidadoVentas'),
		'dia_semana' => array('ConsolidadoVentas', 'VentasMensualesTotalizadas'),
		'documento' => array('ConsolidadoVentas'),
		'forma_pago' => array('ConsolidadoVentas'),
		'familia' => array('ConsolidadoVentas', 'VentasPorProducto'),
		'producto' => array('VentasPorProducto', 'ResumenVentasProductosMes'),
		'producto_mes' => array('ResumenVentasProductosMes', 'VentasPorProducto'),
		'garzon' => array('PropinasPorGarzon'),
		'cajero' => array('ConsolidadoVentas'),
		'caja' => array('ConsolidadoVentas'),
		'canal' => array('ConsolidadoVentas'),
	);

	function __construct()
	{
		parent::__construct();
		$this->load->model('MventasCentro');
		$this->load->helper(array('permisos_web', 'centros'));
	}

	/** Agrupaciones que el rol puede ver: clave => nombre. */
	private function agrupacionesPermitidas()
	{
		$res = array();
		foreach (MventasCentro::agrupaciones() as $k => $a) {
			if (centros_algun_modulo($this, self::$permisoAgrupacion[$k])) $res[$k] = $a[0];
		}
		return $res;
	}

	private function puedeListado()
	{
		return permiso_web($this, 'DetalleOperaciones');
	}

	private function negar($msg = 'No tienes permiso para esta consulta.')
	{
		set_status_header(403);
		$this->json(array('error' => $msg));
	}

	private function json($d)
	{
		$this->output->set_content_type('application/json')->set_output(json_encode($d));
	}

	/** Filtros: de POST (consultas) o GET (descargas). */
	private function filtrosPedidos()
	{
		$in = $this->input->method() === 'post' ? $this->input->post() : $this->input->get();
		return $this->MventasCentro->filtros(is_array($in) ? $in : array());
	}

	private function pagina($vista, $activa)
	{
		$data = array(
			'agrupaciones' => $this->agrupacionesPermitidas(),
			'puedeListado' => $this->puedeListado(),
			'catalogos' => $this->MventasCentro->catalogos(),
		);
		$this->load->view('menuTop.php');
		$this->load->view('centros/pestanas', array('centro' => 'ventas', 'activa' => $activa));
		$this->load->view('centroVentas/filtros', $data + array('activa' => $activa));
		$this->load->view('centroVentas/' . $vista, $data);
		$this->load->view('centroVentas/venta_modal', $data);
		$this->load->view('menuFooter.php');
		$this->load->view('centroVentas/js', $data + array('activa' => $activa));
	}

	public function index()
	{
		if (!$this->agrupacionesPermitidas()) {
			if ($this->puedeListado()) redirect(site_url('CentroVentas/listado'));
			show_error('No tienes permiso para esta consulta.', 403);
		}
		$this->pagina('agrupado', 'agrupado');
	}

	public function listado()
	{
		if (!$this->puedeListado()) show_error('No tienes permiso para esta consulta.', 403);
		$this->pagina('listado', 'listado');
	}

	/** JSON del agrupado. */
	public function datos()
	{
		$permitidas = $this->agrupacionesPermitidas();
		$agrupar = (string)$this->input->post('agrupar');
		if (!isset($permitidas[$agrupar])) return $this->negar();
		$t = microtime(true);
		$r = $this->MventasCentro->agrupado($this->filtrosPedidos(), $agrupar);
		$r['ms'] = (int)round((microtime(true) - $t) * 1000);
		$this->json($r);
	}

	/** JSON de ventas una por una (de una fila del agrupado, o el listado completo paginado). */
	public function ventas()
	{
		$agrupar = (string)$this->input->post('agrupar');
		if ($agrupar !== '' && !isset($this->agrupacionesPermitidas()[$agrupar])) return $this->negar();
		if ($agrupar === '' && !$this->puedeListado()) return $this->negar();
		$t = microtime(true);
		$r = $this->MventasCentro->ventas($this->filtrosPedidos(), $agrupar, (string)$this->input->post('clave'),
			(int)$this->input->post('inicio'), (int)$this->input->post('cantidad') ?: 50, (string)$this->input->post('buscar'));
		$r['ms'] = (int)round((microtime(true) - $t) * 1000);
		$this->json($r);
	}

	/** Detalle de una venta: productos y pagos (como Detalle de ventas). */
	public function venta()
	{
		if (!$this->agrupacionesPermitidas() && !$this->puedeListado()) return $this->negar();
		$id = (int)$this->input->post('id_venta');
		$this->load->model('MdetalleOperaciones');
		$lineas = $this->MdetalleOperaciones->ResumenDetalleOperaciones($id)['aaData'];
		$pagos = $this->MdetalleOperaciones->DetalleFormaDePagoVenta($id);
		if (!$lineas && !$pagos) { set_status_header(404); return $this->json(array('error' => 'La venta no existe o es de otra sucursal.')); }
		$this->json(array('lineas' => $lineas, 'pagos' => $pagos, 'puede_cambiar_pago' => $this->puedeListado()));
	}

	/** Cambiar la forma de pago de un pago (lo que hacía Detalle de ventas, con sus mismas reglas). */
	public function cambiarPago()
	{
		if (!$this->puedeListado()) return $this->negar();
		$id = (int)$this->input->post('id_venta');
		$idFpago = (int)$this->input->post('id_fpago');
		if ($id <= 0 || $idFpago <= 0) { set_status_header(400); return $this->json(array('error' => 'Faltan la venta o la nueva forma de pago.')); }
		$this->load->model('MdetalleOperaciones');
		$r = $this->MdetalleOperaciones->actualizarFormaDePagoVenta($id, (int)$this->input->post('id_pventa'), $idFpago, (int)$this->session->userdata('id_rol'));
		if (isset($r['error'])) { set_status_header(409); return $this->json(array('error' => $r['error'])); }
		$this->json(array('ok' => true));
	}

	/**
	 * Excel (CSV que abre Excel) de las ventas una por una con los filtros, sin límite de filas: se escribe por partes
	 * para no cargar un año entero en memoria.
	 */
	public function excel()
	{
		if (!$this->puedeListado()) show_error('No tienes permiso para esta consulta.', 403);
		$f = $this->filtrosPedidos();
		while (ob_get_level()) ob_end_clean();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="ventas_' . $f['desde'] . '_a_' . $f['hasta'] . '.csv"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");   // UTF-8 para Excel
		fputcsv($out, array('N° venta', 'Fecha', 'Documento', 'Folio', 'Caja', 'Cajero', 'Garzón', 'Formas de pago', 'Propina', 'Total'), ';');
		@set_time_limit(600);
		$cursor = null;
		do {
			list($filas, $cursor) = $this->MventasCentro->lote($f, $cursor, 5000);
			foreach ($filas as $v) {
				fputcsv($out, array($v['id_venta'], $v['fecha'], $v['documento'], $v['folio'], $v['caja'], $v['cajero'], $v['garzon'], $v['formas_pago'], $v['propina'], $v['total']), ';');
			}
			flush();
		} while ($cursor);
		fclose($out);
		exit;
	}
}
