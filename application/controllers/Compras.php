<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Compras extends CI_Controller
{
  function __construct()
  {
    parent::__construct();
    $this->load->model(array('Mcompra'));
  }

  public function index()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    $data = array(
      'nombreUsuario' => $this->session->userdata('nombre_usuario'),
      'idDocCompra' => $this->documentoCompraDefecto(),
      'valoresNeto' => $this->valoresNetoDefecto(),   // v1.119.0
    );
    $data += $this->bodegasCompra();   // 05-12-2026 (multisucursal)
    $this->load->view('menuTop.php', $data);
    // La vista va antes del pie (como en Mesas o Productos) para quedar dentro del área de contenido
    $this->load->view('compras/compras.php', $data);
    $this->load->view('menuFooter.php');
    // v1.20.1: nuevo proveedor e insumos traen su JavaScript: van después del pie, donde ya está cargado jQuery
    // (antes los cargaba compras.php antes del pie y el navegador daba "$ is not defined")
    $this->load->view('proveedor/jsNuevoProveedor.php');
    $this->load->view('insumos/js.php');
    $this->load->view('insumos/modalInsumos.php');
    $this->load->view('compras/funciones.php');
    $this->load->view('compras/js.php', $data);
  }

  /**
   * v1.24.19: graba la compra completa (cabecera + líneas) en una sola petición y transacción (Mcompra::grabarCompraCompleta).
   * POST: compra[id_proveedor, id_tdocumento, numero_documento, fecha (DD-MM-YYYY o YYYY-MM-DD)], detalle[] = {id_insumo,
   * cantidad, bruto_unitario, bruto_total}. Responde {ok, id_compra, total} o {error}.
   */
  public function grabarCompraCompleta()
  {
    header('Content-Type: application/json');
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      set_status_header(401);
      echo json_encode(['error' => 'Tu sesión expiró: vuelve a entrar']);
      return;
    }
    $err = function ($m, $codigo = 400) { set_status_header($codigo); echo json_encode(['error' => $m]); };
    $c = $this->input->post('compra');
    $d = $this->input->post('detalle');
    if (!is_array($c) || !is_array($d) || !$d) { $err('Faltan datos de la compra o no tiene productos'); return; }

    $this->load->helper('tenant');
    $db = get_tenant_db($this);
    $db->db_debug = FALSE;
    $idProveedor = (int)($c['id_proveedor'] ?? 0);
    if ($idProveedor <= 0 || !$db->query('SELECT 1 FROM proveedor WHERE id_proveedor = ?', array($idProveedor))->row()) { $err('Elige el proveedor'); return; }
    $idDoc = (int)($c['id_tdocumento'] ?? 0);
    if ($idDoc <= 0 || !$db->query('SELECT 1 FROM tdocumento WHERE id_tdocumento = ? AND para_compra IS TRUE', array($idDoc))->row()) { $err('Elige un documento de compra válido'); return; }
    // Folio: número entero mayor que 0 (solo dígitos: "12.5" o "F-12" no son folios)
    $folio = preg_replace('/\s+/', '', trim((string)($c['numero_documento'] ?? '')));
    if (!preg_match('/^\d{1,15}$/', $folio) || (float)$folio <= 0) { $err('El folio debe ser un número entero mayor que 0'); return; }
    $fecha = trim((string)($c['fecha'] ?? ''));
    if (preg_match('/^(\d{2})[-\/](\d{2})[-\/](\d{4})$/', $fecha, $m)) $fecha = "$m[3]-$m[2]-$m[1]";
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fecha, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) { $err('La fecha de la compra no es válida'); return; }
    if (strtotime($fecha) > strtotime('+1 day')) { $err('La fecha de la compra no puede ser futura'); return; }

    $bloqueo = $this->recetasQueBloqueanCompras();
    if ($bloqueo !== '') { $err($bloqueo, 409); return; }

    $lineas = array();
    foreach (array_values($d) as $n => $v) {
      $fila = $n + 1;
      $idInsumo = (int)($v['id_insumo'] ?? 0);
      $cant = round($this->numeroDesdeTexto($v['cantidad'] ?? 0), 2);
      // v1.119.0: la línea viene con valores netos (sin IVA) o con IVA, según lo que eligió el usuario en la pantalla
      $neto = ($v['valores'] ?? '') === 'neto';
      $unit = round($this->numeroDesdeTexto($v[$neto ? 'neto_unitario' : 'bruto_unitario'] ?? 0), 2);
      $tot = round($this->numeroDesdeTexto($v[$neto ? 'neto_total' : 'bruto_total'] ?? 0), 2);
      if ($idInsumo <= 0 || !$db->query('SELECT 1 FROM insumo WHERE id_insumo = ?', array($idInsumo))->row()) { $err("Línea $fila: el insumo no existe"); return; }
      if ($cant <= 0) { $err("Línea $fila: la cantidad debe ser mayor que 0"); return; }
      if ($unit < 0 || $tot < 0) { $err("Línea $fila: el precio no puede ser negativo"); return; }
      // El total de la línea manda (es el de la factura): sin total se calcula; si no calza con cantidad x unitario,
      // el unitario se recalcula desde el total (3 x 333 = 999 con factura de $1.000 → unitario 333,33)
      if ($tot <= 0) $tot = round($cant * $unit, 2);
      elseif (abs($tot - round($cant * $unit, 2)) >= 0.01 && abs($tot - round($cant * round($tot / $cant, 2), 2)) < abs($tot - round($cant * $unit, 2))) $unit = round($tot / $cant, 2);
      if ($neto) {
        // El servidor pasa el neto a valor con IVA con los impuestos del insumo (IVA + adicional): se graba con IVA, como siempre
        $f = 1 + $this->Mcompra->impuestosInsumo($db, $idInsumo) / 100;
        $unit = round($unit * $f, 2);
        $tot = round($tot * $f, 2);
      }
      if ($cant >= 100000000 || $unit >= 100000000 || $tot >= 100000000) { $err("Línea $fila: el número es demasiado grande"); return; }
      $lineas[] = array('id_insumo' => $idInsumo, 'cantidad' => $cant, 'bruto_unitario' => $unit, 'bruto_total' => $tot);
    }

    $nivel = error_reporting(0);   // un error de la base no sale como página HTML: se responde el mensaje
    $r = $this->Mcompra->grabarCompraCompleta(array('id_proveedor' => $idProveedor, 'id_tdocumento' => $idDoc,
      'numero_documento' => (float)$folio, 'fecha' => $fecha,
      'id_bodega' => (int)($c['id_bodega'] ?? 0)),   // 05-12-2026 (multisucursal): 0 = la de compras de la sucursal o de Configuraciones
      $lineas, (int)$this->session->userdata('id_usuario'));
    error_reporting($nivel);
    if (isset($r['error'])) set_status_header(isset($r['code']) ? 409 : 400);
    echo json_encode($r);
  }

  /**
   * 05-12-2026 (multisucursal): con varias sucursales, la compra elige su bodega (las de la sucursal de trabajo y las
   * centrales), por defecto la de compras de la sucursal (Configuraciones > Sucursales) o la de Configuraciones. Con una
   * sola sucursal no se muestra nada y la compra entra a la bodega de compras de siempre.
   */
  private function bodegasCompra()
  {
    $this->load->helper(array('tenant', 'sucursal_empresa'));
    $db = get_tenant_db($this);
    if (!es_multisucursal($db) || !suc_columna($db, 'compra', 'id_bodega_web')) return array('bodegasCompra' => array(), 'idBodegaCompra' => 0);
    $lista = $db->query('SELECT b.id_bodega, b.nombre_bodega, COALESCE(b.id_sucursal_intranet_web, 0) AS s FROM bodega b WHERE 1 = 1'
      . bodega_filtro_sql($db, 'b') . ' ORDER BY b.nombre_bodega')->result_array();
    $cfg = sucursal_config($db, sucursal_trabajo($db));
    $defecto = $cfg['id_bodega_compra'];
    if ($defecto <= 0) {
      $g = $db->query('SELECT COALESCE(id_bodega_compra, 0) AS b FROM configuracion LIMIT 1')->row();
      $defecto = $g ? (int)$g->b : 0;
    }
    if (!in_array($defecto, array_map('intval', array_column($lista, 'id_bodega')), true)) $defecto = $lista ? (int)$lista[0]['id_bodega'] : 0;
    return array('bodegasCompra' => $lista, 'idBodegaCompra' => $defecto, 'sucursalCompra' => nombre_sucursal_base($db, sucursal_trabajo($db)));
  }

  public function ListadoTipoDeDocumento()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) == 0) {
      redirect(base_url());
    }
    echo json_encode($this->Mcompra->ListadoTipoDeDocumento());
  }

  public function verificarSiExisteLaCompra()
  {
    if (strlen((string)$this->session->userdata('nombre_usuario')) > 0) {
      $d = $this->input->post('midata');
      
      if (empty($d)) {
        echo json_encode(['error' => 'No se recibieron datos']);
        return;
      }
      
      // Normalizar tipos: un id vacío o un folio no numérico hacían fallar la consulta en Postgres
      $idProveedor = (int)($d['id_proveedor'] ?? 0);
      $idTdocumento = (int)($d['id_tdocumento'] ?? 0);
      $numero_documento = is_numeric($d['numero_documento'] ?? null) ? (float)$d['numero_documento'] : 0;
      
      echo json_encode($this->Mcompra->verificarSiExisteLaCompra($idProveedor, $idTdocumento, $numero_documento));
    }
  }

  /**
   * Convierte a número lo que manda la vista. Acepta "1234.5" (formato de los input number, sin miles),
   * "1,234.5" y también el formato chileno "1.234,5" o "1.234.567".
   */
  /** '' si se puede comprar; si no, el mensaje con las recetas/insumos que tienen rendimiento o unidad de receta en 0. */
  private function recetasQueBloqueanCompras()
  {
    $this->load->helper('tenant');
    $db = get_tenant_db($this);
    $nombres = array();
    try {
      $q = $db->query("SELECT nombre_receta FROM receta WHERE COALESCE(rendimiento, 0) <= 0 ORDER BY 1 LIMIT 10");
      if ($q) foreach ($q->result() as $f) $nombres[] = 'receta "' . trim((string)$f->nombre_receta) . '" (rendimiento 0)';
      $q = $db->query("SELECT i.nombre_insumo FROM insumo i
                        WHERE COALESCE(i.umedida_receta, 0) <= 0
                          AND EXISTS (SELECT 1 FROM detalle_receta dr WHERE dr.id_insumo = i.id_insumo)
                        ORDER BY 1 LIMIT 10");
      if ($q) foreach ($q->result() as $f) $nombres[] = 'insumo "' . trim((string)$f->nombre_insumo) . '" (unidad de receta 0)';
    } catch (Throwable $e) {
      log_message('error', 'recetasQueBloqueanCompras: ' . $e->getMessage());
      return '';
    }
    if (!$nombres) return '';
    return 'No se puede grabar la compra: corrija primero ' . implode(', ', $nombres) . '.';
  }

  private function numeroDesdeTexto($valor)
  {
    $t = trim((string)$valor);
    if (strpos($t, ',') !== false && strpos($t, '.') !== false && strrpos($t, ',') < strrpos($t, '.')) {
      $t = str_replace(',', '', $t); // "1,234.5": la coma es separador de miles
    } elseif (strpos($t, ',') !== false) {
      $t = str_replace(',', '.', str_replace('.', '', $t)); // "1.234,5": formato chileno
    } elseif (substr_count($t, '.') > 1) {
      $t = str_replace('.', '', $t); // "1.234.567": solo separadores de miles
    }
    return (float)$t;
  }

  /** Documento de compra por defecto: Configuraciones > Valores por defecto > Documento de compra (0 = ninguno). */
  /** v1.119.0: ¿Compras viene con valores netos? (Configuraciones > Valores por defecto > Compras; sin la columna, con IVA) */
  private function valoresNetoDefecto()
  {
    try {
      $this->load->helper('tenant');
      $db = get_tenant_db($this);
      if (!$db->field_exists('compra_valores_neto_web', 'configuracion')) return false;
      $r = $db->query('SELECT COALESCE(compra_valores_neto_web, 0) AS n FROM configuracion LIMIT 1')->row();
      return $r && (int)$r->n === 1;
    } catch (Throwable $e) {
      log_message('error', 'Compras::valoresNetoDefecto: ' . $e->getMessage());
      return false;
    }
  }

  private function documentoCompraDefecto()
  {
    try {
      $this->load->helper('tenant');
      $db = get_tenant_db($this);
      if (!$db->field_exists('id_tdocumento_compra', 'configuracion')) return 0;
      $r = $db->query('SELECT COALESCE(id_tdocumento_compra, 0) AS id FROM configuracion LIMIT 1')->row();
      return $r ? (int)$r->id : 0;
    } catch (Throwable $e) {
      log_message('error', 'Compras::documentoCompraDefecto: ' . $e->getMessage() . ' en ' . basename($e->getFile()) . ':' . $e->getLine());   // v1.80.0
      return 0;
    }
  }
}