<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mrecintos extends CI_Model
{
  function __construct()
  {
    parent::__construct();
  }

  public function ListadoDeRecintos()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $this->load->helper('tenant'); $this->db = get_tenant_db($this);
    // v1.74.0 (multisucursal): solo los recintos de la sucursal en que se está y los de todas (sin sucursal)
    $this->load->helper('sucursal_empresa');
    $conSuc = suc_columna($this->db, 'recinto', 'id_sucursal_intranet_web');
    $filtro = $conSuc ? sucursal_filtro_sql($this->db, 'r.id_sucursal_intranet_web') : '';
    $q = "SELECT r.id_recinto, r.nombre_recinto, r.vigente, r.id_dimpresion, d.nombre_dimpresion,
      " . ($conSuc ? 'COALESCE(r.id_sucursal_intranet_web, 0)' : '0') . " AS id_sucursal from recinto r 
    left join dimpresion d on r.id_dimpresion=d.id_dimpresion
    where true$filtro
    order by r.id_recinto asc";

    $consulta = $this->db->query($q);
    $sampleData = $consulta->result();
    $data = array();

    foreach ($sampleData as $key) {
      array_push($data, array(
        "id_recinto" => $key->id_recinto,
        "nombre_recinto" => $key->nombre_recinto,
        "vigente" => ($key->vigente == 't' ? 'SI' : 'NO'),
        "nombre_dimpresion" => $key->nombre_dimpresion,
        // Para marcar el destino actual al editar el recinto
        "id_dimpresion" => $key->id_dimpresion,
        "sucursal" => (int)$key->id_sucursal > 0 ? (nombre_sucursal_base($this->db, (int)$key->id_sucursal) ?: 'Sucursal ' . (int)$key->id_sucursal) : 'Todas',
      ));
    }
    $results = array(
      "sEcho" => 1,
      "iTotalRecords" => count($data),
      "iTotalDisplayRecords" => count($data),
      "aaData" => $data
    );

    return $results;
  }

  public function grabarNuevoRecinto($id, $data)
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url()); //redireccionar al login
    }
    $this->load->helper('tenant'); $this->db = get_tenant_db($this);
    $this->load->helper('sucursal_empresa');
    $conSuc = suc_columna($this->db, 'recinto', 'id_sucursal_intranet_web');
    if ($id) {
      // v1.74.0 (multisucursal): un recinto de otra sucursal no se cambia desde esta
      $f = $conSuc ? sucursal_filtro_sql($this->db, 'r.id_sucursal_intranet_web') : '';
      if ($f !== '' && !$this->db->query("SELECT 1 FROM recinto r WHERE r.id_recinto = ?$f", array((int)$id))->row()) {
        set_status_header(409);
        return array('error' => 'Ese recinto es de otra sucursal. Cámbiate a esa sucursal en el menú para editarlo.');
      }
      $this->db->where('id_recinto', $id);
      $this->db->update('recinto', $data);
      // 16-11-2026 (QA): si no se actualizó ninguna fila el registro no existe: error (404) y no "éxito"
      if ($this->db->affected_rows() < 1) {
      	set_status_header(404);
      	return array('error' => 'El registro ya no existe (pudo haberlo borrado otra persona). Recarga la página.');
      }
      $consulta = $this->db->query("select " . (int)$id . " as id_recinto");
    } else {
      // v1.74.0 (multisucursal): el recinto nuevo es de la sucursal en que se está (con una sola sucursal, de todas)
      if ($conSuc) $data['id_sucursal_intranet_web'] = sucursal_para_nuevo($this->db);
      $this->db->insert('recinto', $data);
      $consulta = $this->db->query("SELECT CURRVAL('recinto_id_recinto_seq'::regclass) as id_recinto");
    }
    return $consulta->result();
  }

  public function obtenerUltimoDestinoImpresion()
  {
      $this->load->helper('tenant'); $this->db = get_tenant_db($this);

      return $this->db
          ->select('id_dimpresion')
          ->from('dimpresion') // 👈 TABLA CORRECTA
          ->order_by('id_dimpresion', 'DESC')
          ->limit(1)
          ->get()
          ->row();
  }
}