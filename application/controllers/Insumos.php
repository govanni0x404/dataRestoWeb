<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Insumos extends CI_Controller
{
	function __construct()
	{
		parent::__construct();
		$this->load->model(array('Minsumos'));
	}

	public function index()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}

		$data = array(
			'nombreUsuario' => $this->session->userdata('nombre_usuario'),
		);
		$this->load->view('menuTop.php', $data);
				$this->load->view('insumos/insumos.php');
				$this->load->view('menuFooter.php');
				$this->load->view('insumos/modalInsumos.php');
				$this->load->view('insumos/js.php');
				$this->load->view('produccion/modalProduccion.php');
/*
		if ($this->session->userdata('nombre_usuario')) {
			if ($this->session->userdata('id_rol') == 1) {
				$this->load->view('menuTop.php', $data);
				$this->load->view('insumos/insumos.php');
				$this->load->view('menuFooter.php');
				$this->load->view('insumos/modalInsumos.php');
				$this->load->view('insumos/js.php');
			} else {
				redirect(base_url());
			}
		}*/
	}

	public function listadoInsumos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->listadoInsumos());
	}

	public function llenarCboGrupoInsumo()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->llenarCboGrupoInsumo());
	}

	public function llenarCboImpto()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->llenarCboImpto());
	}

	public function llenarCboUnMedida()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->llenarCboUnMedida());
	}

	public function llenarCboRecetaProduccion()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->llenarCboRecetaProduccion($id));
	}

	public function getSiguienteInsumo()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->getSiguienteInsumo());
	}

	public function grabarInsumo()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$d = $this->input->post('prod');
		$id = intval($d['id_insumo']);
		$miData = array(
			'cbarra' => $d['cbarra'],
			'nombre_insumo' => $d['nombre_insumo'],
			'id_grupo_insumo' => $d['id_grupo_insumo'],
			'id_impto_iva' => $d['id_impto_iva'],
			'id_impto_adicional' => $d['id_impto_adicional'],
			'umedida_inventario' => $d['umedida_inventario'],
			'id_umedida_inventario' => $d['id_umedida_inventario'],
			'umedida_receta' => $d['umedida_receta'],
			'id_umedida_receta' => $d['id_umedida_receta'],
			'costo_neto_ppp' => $d['costo_neto_ppp'],
			'costo_bruto_ppp' => $d['costo_bruto_ppp'],
			'precio_ucompra' => $d['precio_ucompra'],
			'observaciones' => $d['observaciones'],
			'inventario_cierre_turno' => $d['inv_cierre']
		);
		// 14-11-2026: la unidad de receta divide el costo en el trigger de compras (costo_pp = costo/umedida_receta);
		// con 0 cualquier compra de este insumo (si está en una receta) daba "division by zero".
		$umr = str_replace(',', '.', trim((string)($d['umedida_receta'] ?? '')));
		if (!is_numeric($umr) || (float)$umr <= 0) {
			echo json_encode(array('success' => false, 'status' => 'error', 'msg' => 'La unidad de receta debe ser mayor que 0'));
			return;
		}
		$miData['umedida_receta'] = $umr;
		// v1.24.1: la unidad de inventario multiplica lo que descuenta cada venta (trigger f_addconsolidado): con 0 las
		// ventas de productos con este insumo en su receta no bajaban el stock, sin ningún aviso
		$umi = str_replace(',', '.', trim((string)($d['umedida_inventario'] ?? '')));
		if (!is_numeric($umi) || (float)$umi <= 0) {
			echo json_encode(array('success' => false, 'status' => 'error', 'msg' => 'La unidad de inventario debe ser mayor que 0'));
			return;
		}
		$miData['umedida_inventario'] = $umi;
		// v1.34.0 (pedido del usuario: "si dice 1 kg, se sabe que son 1000 gr"): si las dos unidades tienen equivalencia
		// (KILOGRAMO y GRAMO, LITRO y MILILITRO), la medida de receta sale de ella y no de lo que se escribió a mano.
		$this->load->model('MuMedida');
		$eInv = $this->MuMedida->equivalenciaDe((int)($d['id_umedida_inventario'] ?? 0));
		$eRec = $this->MuMedida->equivalenciaDe((int)($d['id_umedida_receta'] ?? 0));
		if ($eInv && $eRec && $eInv[0] === $eRec[0]) {
			$calc = round((float)$umi * $eInv[1] / $eRec[1], 2);   // la columna guarda 2 decimales
			if ($calc < 0.01) {
				echo json_encode(array('success' => false, 'status' => 'error',
					'msg' => 'La unidad de receta es más grande que la de inventario (ej. inventario en GRAMO y receta en KILOGRAMO): usa en la receta la unidad más chica'));
				return;
			}
			$miData['umedida_receta'] = $calc;
		}
		// v1.27.0: stock mínimo para el aviso de la Caja. Solo si viene (otras pantallas también graban insumos) y si la
		// migración 20261121120000 ya creó la columna
		if (array_key_exists('stock_minimo', $d)) {
			$min = str_replace(',', '.', trim((string)$d['stock_minimo']));
			if ($min !== '' && (!is_numeric($min) || (float)$min < 0)) {
				echo json_encode(array('success' => false, 'status' => 'error', 'msg' => 'El stock mínimo debe ser un número mayor o igual a 0'));
				return;
			}
			$this->load->helper('tenant');
			if (get_tenant_db($this)->field_exists('stock_minimo_web', 'insumo')) $miData['stock_minimo_web'] = $min === '' ? 0 : (float)$min;
		}
		// v1.19.1: código de barras repetido = aviso claro (antes: error de la base "insumo_cbarra_key")
		$this->load->helper('tenant');
		$dup = get_tenant_db($this)->query('SELECT nombre_insumo FROM insumo WHERE trim(cbarra) = trim(?) AND id_insumo <> ? LIMIT 1',
			array((string)$miData['cbarra'], $id))->row();
		if ($dup) {
			echo json_encode(array('success' => false, 'status' => 'error', 'msg' => 'El código ' . $miData['cbarra'] . ' ya lo usa el insumo "' . $dup->nombre_insumo . '"'));
			return;
		}
		// v1.64.0: al modificar, un costo que no se tocó en la ficha no se graba: así no se pisa el costo promedio que dejó
		// una compra o una producción hecha mientras la ficha estaba abierta. Si se escribió otro costo, se graba ese.
		if ($id > 0) {
			foreach (array('costo_neto_ppp' => 'costo_neto_abierto', 'costo_bruto_ppp' => 'costo_bruto_abierto', 'precio_ucompra' => 'precio_ucompra_abierto') as $campo => $abierto) {
				if (isset($d[$abierto]) && (string)$d[$abierto] !== '' && is_numeric($d[$abierto]) && is_numeric($miData[$campo])
					&& round((float)$d[$abierto], 6) === round((float)$miData[$campo], 6)) {
					unset($miData[$campo]);
				}
			}
		}
		$r = $this->Minsumos->grabarInsumo($id, $miData);
		// Una sola respuesta JSON: antes se imprimían dos objetos seguidos (JSON inválido). El modelo devuelve
		// un arreglo de filas ([{id_insumo}]), por eso el id se lee de la primera fila.
		$idGrabado = (is_array($r) && isset($r[0]->id_insumo)) ? $r[0]->id_insumo : null;
		if ($idGrabado !== null) {
			echo json_encode(array(
				'success' => true,
				'status' => 'success',
				'id_insumo' => $idGrabado,
				'message' => 'Insumo grabado exitosamente',
				'msg' => 'Insumo grabado correctamente'
			));
		} else {
			echo json_encode(array('success' => false, 'status' => 'error', 'msg' => 'Error al grabar insumo'));
		}
	}

	public function buscarInsumo()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}

		$cbarra = $this->input->post('cbarra');
		echo json_encode($this->Minsumos->buscarInsumo($cbarra));
	}

	public function listadoStockInsumo()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->listadoStockInsumo($id));
	}

	public function listadoHistoricoCompras()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->listadoHistoricoCompras($id));
	}

	public function listadoInsumosReceta()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->listadoInsumosReceta($id));
	}

	public function listadoInsumoProduccion()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->listadoInsumoProduccion($id));
	}

	public function listadoRecetas()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->listadoRecetas($id));
	}

	public function ListarInsumos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		echo json_encode($this->Minsumos->ListarInsumos());
	}

	public function ObtenerDatosInsumos()
	{
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$id = $this->input->post('id_insumo');
		echo json_encode($this->Minsumos->ObtenerDatosInsumos($id));
	}
    public function ObtenerUnidadMedida()
    {
        if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
            redirect(base_url());
        }
        $id_insumo = $this->input->post('id_insumo');
        $unidad = $this->Minsumos->obtenerUnidadMedidaPorId($id_insumo);
        
        echo json_encode($unidad);
    }
}