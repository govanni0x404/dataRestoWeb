<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Mmesas extends CI_Model
{
  function __construct()
  {
    parent::__construct();
  }

  public function ListadoDeMesas()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
    $this->load->helper('tenant'); $this->db = get_tenant_db($this);
      
    // 19-11-2026: el tipo de mesa y el nombre con que sale en la Caja (Mtipomesa; sin la migración, "Mesa N")
    $this->load->model('Mtipomesa');
    $conTipo = $this->Mtipomesa->conMesa();
    // 19-11-2026 (auditoría): el nombre propio del plano de la Caja manda sobre el del tipo, como en la Caja
    $conPlano = (bool)$this->db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public'
      AND table_name = 'mesa_plano' AND column_name = 'nombre'")->row();
    // v1.74.0 (multisucursal): solo las mesas de la sucursal en que se está (la de su recinto; sin recinto, donde se crearon)
    // y las de todas
    $this->load->helper('sucursal_empresa');
    $sucMesa = sucursal_mesa_sql($this->db, 'm', 'r');
    $filtroSuc = sucursal_filtro_sql($this->db, $sucMesa);
    $q = "SELECT m.id_mesa, m.disponible, m.bloqueo_caja, m.id_cotizacion, 
                 m.bloqueo_pedido, m.id_garzon, m.id_recinto, m.vigente, COALESCE(r.nombre_recinto, '') AS recinto,
                 COALESCE($sucMesa, 0) AS id_sucursal,
                 " . ($conTipo ? $this->Mtipomesa->idSql('m') . " AS id_tipo_mesa, COALESCE(tm.nombre, '') AS tipo_mesa"
                    : "0 AS id_tipo_mesa, '' AS tipo_mesa") . ", " . ($conPlano ? "COALESCE(NULLIF(trim(pl.nombre), ''), " . $this->Mtipomesa->nombreSql('m', 'tm') . ")" : $this->Mtipomesa->nombreSql('m', 'tm')) . " AS nombre_caja
          FROM mesa m
          " . $this->Mtipomesa->joinSql('m', 'tm') . "
          " . ($conPlano ? 'LEFT JOIN mesa_plano pl ON pl.id_mesa = m.id_mesa' : '') . "
          LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
          WHERE true$filtroSuc
          ORDER BY m.id_mesa ASC";

    $consulta = $this->db->query($q);
    $sampleData = $consulta->result();
    // v1.23.1: la mesa de venta directa (Configuraciones > Otros del restaurante) se destaca en el listado
    $idDirecta = 0;
    if ($this->db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = 'public'
      AND table_name = 'configuracion' AND column_name = 'id_mesa_venta_directa'")->row()) {
      $c = $this->db->query('SELECT COALESCE(id_mesa_venta_directa, 0) AS id FROM configuracion LIMIT 1')->row();
      $idDirecta = $c ? (int)$c->id : 0;
    }
    $data = array();

    foreach ($sampleData as $key) {
      array_push($data, array(
        "id_mesa" => $key->id_mesa,
        "disponible" => $key->disponible,
        "bloqueo_caja" => $key->bloqueo_caja,
        "id_cotizacion" => $key->id_cotizacion,
        "bloqueo_pedido" => $key->bloqueo_pedido,
        "id_garzon" => $key->id_garzon,
        "id_recinto" => $key->id_recinto,
        "vigente" => $key->vigente,
        "id_tipo_mesa" => (int)$key->id_tipo_mesa,
        "tipo_mesa" => (string)$key->tipo_mesa,
        "nombre_caja" => (string)$key->nombre_caja,
        "venta_directa" => $idDirecta > 0 && (int)$key->id_mesa === $idDirecta,   // v1.23.1
        "recinto" => (string)$key->recinto,   // v1.74.0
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

  const MAX_POR_VEZ = 50;
  const MAX_MESAS = 300;

  public function crearMultiplesMesas($cantidad, $idTipoElegido = 0)
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
    $this->load->helper('tenant'); $this->db = get_tenant_db($this);
    
    $resultados = array();
    $cantidad = max(1, min(self::MAX_POR_VEZ, (int)$cantidad));

    // Todo o nada, y con la tabla bloqueada para que dos pantallas a la vez no pasen el máximo
    $this->db->trans_begin();
    $this->db->query('LOCK TABLE mesa IN SHARE ROW EXCLUSIVE MODE');
    $hay = (int)$this->db->query('SELECT count(*) AS n FROM mesa')->row()->n;
    // 05-12-2026 (multisucursal): el tope es por sucursal (300 por cada sucursal de la intranet en esta base)
    $this->load->helper('sucursal_empresa');
    $maximo = self::MAX_MESAS * max(1, count(sucursales_base($this->db)));
    if ($hay + $cantidad > $maximo) {
      $this->db->trans_rollback();
      return array('error' => 'No se pueden tener más de ' . $maximo . ' mesas (hay ' . $hay . '). Reactiva mesas desactivadas en vez de crear nuevas.');
    }

    $this->load->model('Mtipomesa');
    $idTipo = $this->Mtipomesa->conMesa() ? $this->Mtipomesa->idParaGrabar($idTipoElegido) : null;   // v1.23.1: el elegido o el por defecto
    $conSucMesa = suc_columna($this->db, 'mesa', 'id_sucursal_intranet_web');
    $sucNueva = sucursal_para_nuevo($this->db);
    for ($i = 0; $i < $cantidad; $i++) {
      $data = array(
        'disponible' => true,
        'bloqueo_caja' => false,
        'id_cotizacion' => 0,
        'bloqueo_pedido' => false,
        'id_garzon' => 0,
        'id_recinto' => 0,
        'vigente' => true
      );
      // v1.22.0: las mesas nuevas nacen con el tipo por defecto ("General")
      if ($idTipo) $data['id_tipo_mesa_web'] = $idTipo;
      // v1.74.0 (multisucursal): la mesa nueva es de la sucursal en que se está
      if ($conSucMesa) $data['id_sucursal_intranet_web'] = $sucNueva;
      
      $this->db->insert('mesa', $data);
      $consulta = $this->db->query("SELECT CURRVAL('mesa_id_mesa_seq'::regclass) as id_mesa");
      $resultado = $consulta->result();
      array_push($resultados, $resultado[0]);
    }
    if ($this->db->trans_status() === FALSE) {
      $this->db->trans_rollback();
      return array('error' => 'No se pudieron crear las mesas');
    }
    $this->db->trans_commit();

    return array(
      'success' => true,
      'cantidad_creada' => $cantidad,
      'mesas' => $resultados
    );
  }

  public function editarMesa($id, $data)
  {
      if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
          redirect(base_url());
      }
      //$this->load->helper('tenant'); $this->db = get_tenant_db($this);
      $this->load->helper('tenant'); $this->db = get_tenant_db($this);
      
      $this->db->where('id_mesa', $id);
      $exists = $this->db->get('mesa');
      
      if ($exists->num_rows() > 0) {
          // v1.74.0 (multisucursal): una mesa de otra sucursal no se cambia desde esta
          if (!$this->deEstaSucursal(array((int)$id))) {
              return array('error' => 'La mesa ' . (int)$id . ' es de otra sucursal. Cámbiate a esa sucursal en el menú para editarla.');
          }
          // 14-11-2026: una mesa con pedido abierto no se desactiva (el pedido quedaba sin mesa visible)
          $m = $exists->row();
          $ocupada = (int)($m->id_cotizacion ?? 0) > 0 || (isset($m->disponible) && ($m->disponible === 'f' || $m->disponible === false));
          if (isset($data['vigente']) && $data['vigente'] === false && $ocupada) {
              return array('error' => 'La mesa ' . (int)$id . ' tiene un pedido abierto: ciérrala o cóbrala antes de desactivarla');
          }
          $this->db->where('id_mesa', $id);
          $this->db->update('mesa', $data);
          
          // Verificar si se actualizó
          if ($this->db->affected_rows() > 0) {
              error_log('Mesa actualizada correctamente. ID: ' . $id);
          } else {
              error_log('No se actualizó ninguna fila. ID: ' . $id);
          }
      } else {
          error_log('Mesa no encontrada. ID: ' . $id);
      }
      
      $consulta = $this->db->query("SELECT " . (int)$id . " as id_mesa");
      return $consulta->result();
  }

  /** v1.21.0: pone el mismo tipo de mesa (0 = sin tipo) a varias mesas, todo o nada. */
  public function cambiarTipo(array $ids, $idTipo)
  {
    $this->load->helper('tenant'); $this->db = get_tenant_db($this);
    $ids = array_map('intval', $ids);
    if (!$this->deEstaSucursal($ids)) return array('error' => 'Hay mesas de otra sucursal. Recarga la página.');   // v1.74.0
    $this->db->trans_begin();
    $this->db->where_in('id_mesa', $ids);
    $this->load->model('Mtipomesa');
    $this->db->update('mesa', array('id_tipo_mesa_web' => $this->Mtipomesa->idParaGrabar($idTipo)));   // v1.22.0: 0 = el por defecto
    $n = $this->db->affected_rows();
    if ($this->db->trans_status() === FALSE) {
      $this->db->trans_rollback();
      return array('error' => 'No se pudieron cambiar las mesas');
    }
    $this->db->trans_commit();
    return array('ok' => true, 'cambiadas' => (int)$n);
  }

  /** v1.74.0 (multisucursal): ¿son todas estas mesas de la sucursal en que se está (o de todas)? Con una sola sucursal, sí. */
  private function deEstaSucursal(array $ids)
  {
    $this->load->helper('sucursal_empresa');
    $ids = array_values(array_filter(array_map('intval', $ids), function ($x) { return $x > 0; }));
    if (!$ids) return true;
    $f = sucursal_filtro_sql($this->db, sucursal_mesa_sql($this->db, 'm', 'r'));
    if ($f === '') return true;
    $n = (int)$this->db->query('SELECT count(*) AS n FROM mesa m LEFT JOIN recinto r ON r.id_recinto = m.id_recinto
      WHERE m.id_mesa IN (' . implode(',', $ids) . ')' . $f)->row()->n;
    return $n === count(array_unique($ids));
  }
}
