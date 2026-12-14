<?php
defined('BASEPATH') or exit('No direct script access allowed');

class MsalidaBodega extends CI_Model
{
  function __construct()
  {
    parent::__construct();
  }
  public function obtenerStockActualPorBodega($idInsumo,$idBodega)
  {
		if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
			redirect(base_url()); //redireccionar al login
		}
		$this->load->helper('tenant'); $this->db = get_tenant_db($this);
    // v1.89.1 (pedido del usuario: "al seleccionar un insumo, no trae la unidad de medida"): parte del insumo, así la
    // unidad llega aunque falte elegir la bodega o el insumo no tenga fila de stock en ella (el stock queda en 0)
    // v1.91.0: también el costo neto promedio por unidad de inventario (para mostrar la entrada/salida valorizada)
    $q = "SELECT round(COALESCE(s.saldo, 0)::numeric, 3) AS saldo, COALESCE(u.nombre_umedida, '') AS nombre_umedida,
      COALESCE(i.costo_neto_ppp, 0) AS costo_unitario
    FROM insumo i
    LEFT JOIN stock_insumo s ON s.id_insumo = i.id_insumo AND s.id_bodega = ?
    LEFT JOIN umedida u ON u.id_umedida = i.id_umedida_inventario
    WHERE i.id_insumo = ? LIMIT 1";
    $consulta = $this->db->query($q, array((int)$idBodega, (int)$idInsumo));
    return $consulta->result();
  }

  
  public function grabarSalidaBodega($data)
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
		$this->load->helper('tenant'); $this->db = get_tenant_db($this);
    $this->db->insert('esbodega', $data);
    $consulta = $this->db->query("SELECT CURRVAL('esbodega_id_esbodega_seq'::regclass) as id_esbodega");
    return $consulta->result();
  }

  public function grabarDetalleSalidaBodega($data, $dataUpdateStock)
  {
      if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
          redirect(base_url());
      }
      $this->load->helper('tenant'); $this->db = get_tenant_db($this);
      
      $this->db->insert('detalle_esbodega', $data);
      $consulta = $this->db->query("SELECT CURRVAL('detalle_esbodega_id_detalle_esbodega_seq'::regclass) as id_detalle_esbodega");

      // Se actualiza igual que los triggers de la BD (compras, ventas, producción): cantidad_salida y saldo = entrada - salida.
      // Antes solo se fijaba 'saldo' y el siguiente trigger lo recalculaba desde entrada/salida, perdiendo este movimiento.
      $cant = (float)$dataUpdateStock['cantidad'];
      // v1.64.0: COALESCE (una cantidad NULL dejaba el saldo vacío) y una sola fila (con filas repetidas se restaba dos veces)
      $this->db->query("UPDATE stock_insumo SET cantidad_salida = COALESCE(cantidad_salida, 0) + ?, saldo = COALESCE(cantidad_entrada, 0) - (COALESCE(cantidad_salida, 0) + ?)
        WHERE id_stock_insumo = (SELECT min(id_stock_insumo) FROM stock_insumo WHERE id_insumo = ? AND id_bodega = ?)",
        array($cant, $cant, (int)$dataUpdateStock['id_insumo'], (int)$dataUpdateStock['id_bodega_stock']));

      // Si el insumo aún no tiene fila de stock en esa bodega se crea (antes el movimiento no quedaba en el stock)
      if ($this->db->affected_rows() == 0) {
        $this->db->insert('stock_insumo', array(
          'id_insumo' => (int)$dataUpdateStock['id_insumo'],
          'id_bodega' => (int)$dataUpdateStock['id_bodega_stock'],
          'cantidad_entrada' => 0, 'cantidad_salida' => $cant, 'saldo' => -$cant,
        ));
      }

      return $consulta->result();
  }
      
}